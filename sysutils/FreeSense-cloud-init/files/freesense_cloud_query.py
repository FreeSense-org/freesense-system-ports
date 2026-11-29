"""Collect what cloud-init knows about this instance as one JSON document for `freesense-cloud provision`."""
# Copyright (c) 2026 The FreeSense Project. SPDX-License-Identifier: Apache-2.0

import json
import re
import subprocess
import sys

# The cloud-config keys FreeSense reads from user data.
KEYS = ("hostname", "fqdn", "timezone", "ssh_authorized_keys", "freesense")
DECLARES_KEYS = re.compile(r"(?m)^\s*ssh_authorized_keys\s*:")
# What cloud-init prints instead of user data it will not show.
HIDDEN = ("redacted", "none", "null")


def usable(text: object) -> str | None:
    if not isinstance(text, str) or not text.strip():
        return None
    start = text.strip().lower()
    return None if start in HIDDEN or start.startswith("ci-b64-") else text


def document(query: dict, user_data: str | None, network: object, parse_yaml) -> dict:
    """The query with the selected user data keys and the network description at its top level."""
    result = dict(query)
    if user_data is not None and user_data.lstrip().startswith("#cloud-config"):
        configured = parse_yaml(user_data)
        if not isinstance(configured, dict):
            raise ValueError("cloud-config user data is not a mapping")
        result.update({key: configured[key] for key in KEYS if key in configured})
    if network is not None:
        result["network"] = network
    declares = user_data is not None and DECLARES_KEYS.search(user_data) is not None
    return {"query": result, "declaresKeys": declares}


def command(*arguments: str) -> str | None:
    finished = subprocess.run(["cloud-init", *arguments], check=False, capture_output=True, text=True, timeout=120)
    return finished.stdout if finished.returncode == 0 else None


def datasource_content() -> tuple[object, str | None]:
    """The network description and user data of the cached datasource.

    `query` shows no network description, and no user data before cloud-init's network stage has written it - which comes
    after the first provisioning run.
    """
    from cloudinit import sources, util
    from cloudinit.stages import Init

    datasource = Init(ds_deps=[sources.DEP_FILESYSTEM]).fetch(existing="trust")
    raw = datasource.get_userdata_raw()
    if raw:
        raw = util.decomp_gzip(raw, quiet=True, decode=True)
    if isinstance(raw, bytes):
        raw = raw.decode("utf-8", "replace")
    return datasource.network_config, raw if isinstance(raw, str) else None


def main() -> int:
    import yaml

    text = command("query", "--all")
    if text is None:
        # Not a cloud boot: there is no datasource.
        return 3
    query = json.loads(text)
    network, own = datasource_content()
    user_data = usable(own) or usable(command("query", "userdata")) or usable(query.get("userdata"))
    json.dump(document(query, user_data, network, yaml.safe_load), sys.stdout, default=str)
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except Exception as error:  # noqa: BLE001 - the datasource's content stays out of the message
        print(f"FreeSense cloud: the datasource could not be read ({type(error).__name__}).", file=sys.stderr)
        sys.exit(1)
