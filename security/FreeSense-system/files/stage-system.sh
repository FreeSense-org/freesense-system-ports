#!/bin/sh
# SPDX-License-Identifier: Apache-2.0
# Copyright (c) 2026 The FreeSense Project.
# Install the admitted files with their package modes into the port staging tree.
set -eu
source_root=${1:?source tree required}
stage_root=${2:?staging tree required}
manifest=${3:?package manifest required}

case "$stage_root" in
	/|'') exit 1 ;;
esac

while IFS= read -r entry || [ -n "$entry" ]; do
	mode=0644
	case "$entry" in
		''|'@comment '*) continue ;;
		'@('*)
			attributes=${entry%%) *}
			entry=${entry#*) }
			case "$attributes" in
				'@(root,wheel,'*|'@(,,'*) mode=${attributes##*,} ;;
				*) echo "Unsupported ownership in $attributes" >&2; exit 1 ;;
			esac
			;;
		@*) echo "Unsupported manifest directive $entry" >&2; exit 1 ;;
	esac
	case "$mode" in
		444|0444|644|0644|555|0555|755|0755|600|0600) ;;
		*) echo "Unsupported file mode $mode" >&2; exit 1 ;;
	esac
	case "$entry" in
		/*) installed=$entry ;;
		'%%DATADIR%%/'*) installed=/usr/local/share/FreeSense/${entry#*/} ;;
		*) installed=/usr/local/$entry ;;
	esac
	case "$installed/" in
		*/../*|*/./*|*//*|*\\*) echo "Invalid install path $installed" >&2; exit 1 ;;
	esac
	install -d -m 0755 "$stage_root${installed%/*}"
	install -m "$mode" "$source_root$installed" "$stage_root$installed"
done < "$manifest"
