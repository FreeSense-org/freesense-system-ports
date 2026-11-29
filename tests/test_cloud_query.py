"""The datasource query of the cloud image: what reaches `freesense-cloud provision`."""
# Copyright (c) 2026 The FreeSense Project. SPDX-License-Identifier: Apache-2.0

import importlib.util
from pathlib import Path
import unittest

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
            self.assertIn("python=/usr/local/bin/python3.12", (PORT / "files" / name).read_text(encoding="utf-8"))

    def test_every_installed_file_is_in_the_plist(self) -> None:
        makefile = (PORT / "Makefile").read_text(encoding="utf-8")
        for name in ("99-freesense.cfg", "freesense_cloud_query.py", "etc/rc.d/freesense_cloud", "etc/rc.d/freesense_cloud_late"):
            self.assertIn(name, makefile.split("PLIST_FILES=", 1)[1].split("do-install:", 1)[0])



class ModuleListTest(unittest.TestCase):
    def test_cloud_init_creates_no_account_sets_no_password_and_upgrades_nothing(self):
        text = (Path(__file__).resolve().parents[1] / "sysutils/FreeSense-cloud-init/files/99-freesense.cfg").read_text(encoding="utf-8")
        lines = [line for line in text.splitlines() if line and not line.startswith("#")]
        modules = [line[4:] for line in lines if line.startswith("  - ")]
        for stage in ("cloud_init_modules:", "cloud_config_modules:", "cloud_final_modules:"):
            self.assertIn(stage, lines)
        for module in ("users_groups", "set_passwords", "package_update_upgrade_install"):
            self.assertNotIn(module, modules)
        for module in ("growpart", "ssh", "runcmd", "write_files", "final_message"):
            self.assertIn(module, modules)

if __name__ == "__main__":
    unittest.main()
