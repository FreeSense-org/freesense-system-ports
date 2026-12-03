"""The System port against the code: PHP extensions, package names and versions."""
# Copyright (c) 2026 The FreeSense Project. SPDX-License-Identifier: Apache-2.0

import json
from pathlib import Path
import re
import unittest

PORTS = Path(__file__).resolve().parents[1]
SYSTEM_SOURCE = PORTS.parent / "freesense/src/usr/local"
# What shows that code needs an extension. openssl is part of php86 itself, but the port names it all the same.
USES = {
    "ctype": r"\bctype_[a-z]+\s*\(",
    "curl": r"\bcurl_[a-z_]+\s*\(",
    "dom": r"\bDOM(Document|Element|XPath|Node)\b",
    "filter": r"\bfilter_(var|input)\w*\s*\(",
    "intl": r"\bidn_to_(ascii|utf8)\s*\(",
    "ldap": r"\bldap_[a-z_]+\s*\(",
    "openssl": r"\bopenssl_[a-z0-9_]+\s*\(",
    "pcntl": r"\bpcntl_\w+\s*\(|\bSIG(HUP|INT|QUIT|KILL|TERM|USR1|USR2|ALRM|CHLD|PIPE)\b(?=\s*[,)\]])",
    "posix": r"\bposix_[a-z_]+\s*\(",
    "sodium": r"\bsodium_[a-z0-9_]+\s*\(",
    "sqlite3": r"\bSQLite3\b",
}


def makefile(origin: str) -> dict[str, str]:
    text = (PORTS / origin / "Makefile").read_text(encoding="utf-8").replace("\\\n", " ")
    values: dict[str, str] = {}
    for name, operator, value in re.findall(r"^([A-Z_]+)[ \t]*([+?]?)=(.*)$", text, re.M):
        value = " ".join(value.split("#", 1)[0].split())
        values[name] = f"{values[name]} {value}" if operator == "+" and name in values else value
    return values


class SystemPortTest(unittest.TestCase):
    def setUp(self) -> None:
        self.system = makefile("security/FreeSense-system")
        self.native = makefile("sysutils/FreeSense-native")

    def test_every_called_extension_is_declared(self) -> None:
        declared = set(self.system["USE_PHP"].split())
        used: dict[str, str] = {}
        for path in SYSTEM_SOURCE.rglob("*"):
            if not path.is_file() or "assets" in path.parts:
                continue
            text = path.read_text(encoding="utf-8", errors="replace")
            if "<?php" not in text:
                continue
            code = re.sub(r"/\*.*?\*/|^\s*//[^\n]*", "", text, flags=re.S | re.M)
            for extension, pattern in USES.items():
                if re.search(pattern, code):
                    used.setdefault(extension, path.relative_to(SYSTEM_SOURCE).as_posix())
        self.assertGreaterEqual(set(used), {"posix", "pcntl", "sqlite3", "dom"}, "the scan finds the known calls")
        self.assertEqual({}, {name: where for name, where in used.items() if name not in declared})

    def test_one_package_name(self) -> None:
        name = self.system["PORTNAME"]
        installer = (SYSTEM_SOURCE / "FreeSense/lib/Installer/PackageInstaller.php").read_text(encoding="utf-8")
        update = (SYSTEM_SOURCE / "FreeSense/lib/System/Update/SystemUpdate.php").read_text(encoding="utf-8")
        self.assertEqual("FreeSense-system", name)
        self.assertRegex(installer, rf"DEFAULT_PACKAGES = \[[^\]]*'{name}'\]")
        self.assertIn(f"PACKAGE = '{name}';", update)
        self.assertNotIn("FreeSense-php86", installer)
        self.assertNotIn("CONFLICTS_INSTALL", self.system, "a pattern over its own name conflicts with nothing else")

    def test_versions(self) -> None:
        for port in (self.system, self.native):
            self.assertEqual("${FREESENSE_VERSION}", port["DISTVERSION"])
            self.assertEqual("2.0", port["FREESENSE_PACKAGE_TRAIN"])
        self.assertIn("FreeSense-native=${FREESENSE_VERSION}:sysutils/FreeSense-native", self.system["RUN_DEPENDS"])
        abi = makefile("sysutils/FreeSense-platform-abi")
        self.assertEqual("${FREESENSE_PACKAGE_TRAIN}.0", abi["DISTVERSION"], "Optional Packages depend on the train, not a build")


class BaseAbiTest(unittest.TestCase):
    """The Base ABI counter: marker port, the set, and who depends on it (freesense-os-base/build/layers.json)."""

    LOCK = json.loads((PORTS.parent / "freesense-os-base/build/lock.json").read_text(encoding="utf-8"))

    def test_the_marker_port_carries_the_counter_as_its_version(self) -> None:
        marker = makefile("sysutils/FreeSense-base-abi")
        self.assertEqual("FreeSense-base-abi", marker["PORTNAME"])
        self.assertEqual("${FREESENSE_BASE_ABI}", marker["DISTVERSION"])
        self.assertEqual(str(self.LOCK["base_abi"]), marker["FREESENSE_BASE_ABI"], "the default is the lock's counter")

    def test_every_compiled_system_package_and_the_set_require_the_counter(self) -> None:
        dependency = "FreeSense-base-abi=${FREESENSE_BASE_ABI}:sysutils/FreeSense-base-abi"
        for origin in ("security/FreeSense-system", "sysutils/FreeSense-native", "sysutils/FreeSense-system-set"):
            port = makefile(origin)
            self.assertIn(dependency, port["RUN_DEPENDS"], origin)
            self.assertEqual(str(self.LOCK["base_abi"]), port["FREESENSE_BASE_ABI"], origin)

    def test_the_system_set_pins_the_system_packages_of_one_build(self) -> None:
        port = makefile("sysutils/FreeSense-system-set")
        self.assertEqual("${FREESENSE_VERSION}", port["DISTVERSION"])
        for pin in ("FreeSense-system=${FREESENSE_VERSION}:security/FreeSense-system",
                    "FreeSense-native=${FREESENSE_VERSION}:sysutils/FreeSense-native",
                    "FreeSense-platform-abi=${FREESENSE_PACKAGE_TRAIN}.0:sysutils/FreeSense-platform-abi"):
            self.assertIn(pin, port["RUN_DEPENDS"])

    def test_the_build_script_passes_the_counter_and_builds_the_marker_first_and_the_set_last(self) -> None:
        script = (PORTS / "build-packages.sh").read_text(encoding="utf-8")
        self.assertIn('FREESENSE_BASE_ABI="$base_abi"', script)
        self.assertIn("getopts p:d:o:v:a:w:s:l option", script)
        self.assertIn("origins=$abi_marker", script)
        self.assertIn('origins="$origins $system $system_set"', script)

    def test_every_port_has_a_layer_in_the_rule_table(self) -> None:
        rules = json.loads((PORTS.parent / "freesense-os-base/build/layers.json").read_text(encoding="utf-8"))
        named = {rule["name"]: rule["layer"] for rule in rules["rules"] if "name" in rule}
        for makefile_path in sorted(PORTS.glob("*/*/Makefile")):
            name = makefile(makefile_path.parent.relative_to(PORTS).as_posix())["PORTNAME"]
            self.assertIn(name, named, f"{name} has no rule in build/layers.json")
        self.assertEqual("base", named["FreeSense-base-abi"])


if __name__ == "__main__":
    unittest.main()
