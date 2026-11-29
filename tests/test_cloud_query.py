"""The datasource query of the cloud image: what reaches `freesense-cloud provision`."""
# Copyright (c) 2026 The FreeSense Project. SPDX-License-Identifier: Apache-2.0

import gzip
import importlib.util
from pathlib import Path
import sys
from types import SimpleNamespace
import unittest
import unittest.mock

PORT = Path(__file__).resolve().parents[1] / "sysutils/FreeSense-cloud-init"
SPEC = importlib.util.spec_from_file_location("freesense_cloud_query", PORT / "files/freesense_cloud_query.py")
QUERY = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(QUERY)


class CloudQueryTest(unittest.TestCase):
    def test_selected_user_data_keys_and_network_are_merged(self) -> None:
        seen = []

        def parse(text):
            seen.append(text)
            return {"hostname": "edge", "ssh_authorized_keys": ["k"], "runcmd": ["rm -rf /"], "freesense": {}}

        text = "#cloud-config\nssh_authorized_keys:\n  - k\n"
        result = QUERY.document({"v1": {}}, text, {"version": 2}, parse)
        self.assertEqual(seen, [text])
        self.assertEqual(result, {"declaresKeys": True, "query": {"v1": {}, "hostname": "edge", "ssh_authorized_keys": ["k"],
                                                                "freesense": {}, "network": {"version": 2}}})

    def test_scripts_and_hidden_user_data_are_not_parsed(self) -> None:
        fail = lambda text: self.fail("not cloud-config")
        self.assertEqual({"query": {}, "declaresKeys": False}, QUERY.document({}, "#!/bin/sh\necho", None, fail))
        for hidden in (None, "", "redacted", "ci-b64-abc"):
            self.assertIsNone(QUERY.usable(hidden))
        with self.assertRaises(ValueError):
            QUERY.document({}, "#cloud-config\n- a", None, lambda text: ["a"])

    def test_the_port_runs_with_the_interpreter_of_its_cloud_init_package(self) -> None:
        makefile = (PORT / "Makefile").read_text(encoding="utf-8")
        self.assertIn("py312-cloud-init>=25.2:net/cloud-init", makefile)
        # build-packages.sh builds the System last, so no port may depend on it.
        self.assertNotIn("security/FreeSense-system", makefile)
        for name in ("freesense_cloud.in", "freesense_cloud_late.in"):
            script = (PORT / "files" / name).read_text(encoding="utf-8")
            self.assertIn("python=/usr/local/bin/python3.12", script)
            # rc's PATH has no /usr/local; the query runs `cloud-init` by name.
            self.assertIn("\nPATH=/sbin:/bin:/usr/sbin:/usr/bin:/usr/local/sbin:/usr/local/bin\n", script)

    def test_every_installed_file_is_in_the_plist(self) -> None:
        makefile = (PORT / "Makefile").read_text(encoding="utf-8")
        for name in ("99-freesense.cfg", "freesense_cloud_query.py", "etc/rc.d/freesense_cloud", "etc/rc.d/freesense_cloud_late",
                     "etc/rc.d/freesense_cloud_media"):
            self.assertIn(name, makefile.split("PLIST_FILES=", 1)[1].split("do-install:", 1)[0])

    def test_user_data_comes_from_the_datasource_before_cloud_init_has_written_it(self) -> None:
        text = "#cloud-config\nfqdn: a.example.test\n"

        def decompress(data, quiet, decode):
            return gzip.decompress(data).decode() if data[:2] == b"\x1f\x8b" else data

        for raw, expected in ((gzip.compress(text.encode()), text), (text.encode(), text), (text, text), (None, None), (b"", None)):
            datasource = SimpleNamespace(network_config={"version": 2}, get_userdata_raw=lambda value=raw: value)
            stages = SimpleNamespace(Init=lambda ds_deps: SimpleNamespace(fetch=lambda existing: datasource))
            modules = {"cloudinit": SimpleNamespace(sources=SimpleNamespace(DEP_FILESYSTEM="FILESYSTEM"),
                                                    util=SimpleNamespace(decomp_gzip=decompress)),
                       "cloudinit.stages": stages}
            with unittest.mock.patch.dict(sys.modules, modules):
                found = QUERY.datasource_content()
            self.assertEqual({"version": 2}, found[0])
            self.assertEqual(expected, found[1] or None)


class StartupTest(unittest.TestCase):
    def script(self, name: str) -> str:
        return (PORT / "files" / f"{name}.in").read_text(encoding="utf-8")

    def test_cloud_init_looks_for_a_datasource_only_after_the_drives_are_there(self) -> None:
        media = self.script("freesense_cloud_media")
        self.assertIn("# BEFORE: dsidentify cloudinitlocal\n", media)
        self.assertIn('[ -n "$(/sbin/sysctl -qn vfs.root_mount_hold)" ] && [ "$waited" -lt 60 ]', media)
        self.assertIn("freesense_cloud_media", (PORT / "Makefile").read_text(encoding="utf-8").split("SUB_FILES=")[1])

    def test_secure_shell_starts_on_the_boot_that_turned_it_on(self) -> None:
        late = self.script("freesense_cloud_late")
        self.assertIn("/usr/sbin/service sshd onestatus >/dev/null 2>&1 || /usr/sbin/service sshd start", late)
        self.assertIn('"$(/usr/sbin/sysrc -qn sshd_enable 2>/dev/null)" = YES', late)


class ModuleListTest(unittest.TestCase):
    def test_cloud_init_creates_no_account_sets_no_password_and_upgrades_nothing(self):
        text = (Path(__file__).resolve().parents[1] / "sysutils/FreeSense-cloud-init/files/99-freesense.cfg").read_text(encoding="utf-8")
        lines = [line for line in text.splitlines() if line and not line.startswith("#")]
        modules = [line[4:] for line in lines if line.startswith("  - ")]
        for stage in ("cloud_init_modules:", "cloud_config_modules:", "cloud_final_modules:"):
            self.assertIn(stage, lines)
        self.assertIn("preserve_hostname: true", lines)
        for module in ("users_groups", "set_passwords", "package_update_upgrade_install", "set_hostname", "update_hostname",
                       "update_etc_hosts", "timezone"):
            self.assertNotIn(module, modules)
        for module in ("growpart", "ssh", "runcmd", "write_files", "final_message"):
            self.assertIn(module, modules)

if __name__ == "__main__":
    unittest.main()
