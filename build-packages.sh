#!/bin/sh
# SPDX-License-Identifier: Apache-2.0
# Copyright (c) 2026 The FreeSense Project.
# Build every port of this overlay with the FreeBSD ports framework. Names, versions, dependencies, packing lists and
# scripts come from the port directories only. A new port here (for example a custom PHP extension, USES=php:ext) is
# picked up without a change to this script.
#
# usage: build-packages.sh -p PORTSDIR -l
#          print the names of the third-party packages that the ports run with, one per line
#        build-packages.sh -p PORTSDIR -d DEPSDIR -o OUTDIR [-v VERSION] [-a BASE_ABI] [-w WORKDIR] [-s SOURCE_ROOT]
#          DEPSDIR      holds the .pkg files named by -l (more files are ignored)
#          OUTDIR       receives the built .pkg files
#          VERSION      package version of FreeSense-system and FreeSense-native
#                       (default 2.0.0.a.YYYYMMDD.HHMM from SOURCE_DATE_EPOCH, else now)
#          BASE_ABI     the Base ABI counter (build/lock.json base_abi, default 1) the compiled packages are built for
#          WORKDIR      scratch space, removed first (default /tmp/freesense-ports)
#          SOURCE_ROOT  holds freesense/src and freesense-native (default: the parent of this directory)
# Runs on FreeBSD, as root. The dependencies are only registered in a scratch root under WORKDIR; the host's packages
# are neither used nor changed.
set -eu

usage() {
	sed -n 's/^# \{0,1\}//; /^usage:/,/^Runs on/p' "$0" >&2
	exit 2
}
die() {
	echo "build-packages: $*" >&2
	exit 1
}

here=$(cd "$(dirname "$0")" && pwd)
source_root=$(dirname "$here")
ports='' deps='' out='' version='' work=/tmp/freesense-ports list='' base_abi=${FREESENSE_BASE_ABI:-1}
while getopts p:d:o:v:a:w:s:l option; do
	case $option in
		p) ports=$OPTARG ;;
		d) deps=$OPTARG ;;
		o) out=$OPTARG ;;
		v) version=$OPTARG ;;
		a) base_abi=$OPTARG ;;
		w) work=$OPTARG ;;
		s) source_root=$OPTARG ;;
		l) list=yes ;;
		*) usage ;;
	esac
done
[ -n "$ports" ] && [ -f "$ports/Mk/bsd.port.mk" ] || usage
train=${FREESENSE_PACKAGE_TRAIN:-2.0}
[ -n "$version" ] || version=$train.0.a.$(date -u -r "${SOURCE_DATE_EPOCH:-$(date +%s)}" +%Y%m%d.%H%M)
case $version in
	*[!0-9a-z._]*) die "invalid version $version" ;;
esac
case $base_abi in
	'' | 0* | *[!0-9]*) die "invalid base ABI $base_abi" ;;
esac

# The Base ABI marker first: the compiled packages depend on it, so it must be registered before they are built. The
# System after the others, and its set last: the others must be registered before a dependency list can be written.
abi_marker=sysutils/FreeSense-base-abi
system=security/FreeSense-system
system_set=sysutils/FreeSense-system-set
origins=$abi_marker
for makefile in "$here"/*/*/Makefile; do
	origin=${makefile#"$here"/}
	origin=${origin%/Makefile}
	case $origin in
		"$abi_marker" | "$system" | "$system_set") ;;
		*) origins="$origins $origin" ;;
	esac
done
origins="$origins $system $system_set"

php_ext_dir=
port_make() {
	origin=$1
	shift
	make -C "$here/$origin" PORTSDIR="$ports" OVERLAYS="$here" BATCH=yes \
		FREESENSE_PACKAGE_TRAIN="$train" FREESENSE_VERSION="$version" FREESENSE_BASE_ABI="$base_abi" \
		FREESENSE_REFACTOR_SRC="$source_root/freesense/src" FREESENSE_NATIVE_SRC="$source_root/freesense-native" \
		WRKDIRPREFIX="$work/obj" PACKAGES="$work/packages" DISTDIR="$work/distfiles" PORT_DBDIR="$work/portdb" \
		${php_ext_dir:+PHP_EXT_DIR="$php_ext_dir"} "$@"
}

# The names behind a port's RUN_DEPENDS: "name>=1:origin" names the package, "/path/file:category/name" the origin does.
run_dependency_names() {
	entries=$(port_make "$1" -V RUN_DEPENDS) || die "cannot read RUN_DEPENDS of $1"
	for entry in $entries; do
		left=${entry%%:*}
		case $left in
			*[\<\>=]*) echo "${left%%[<>=]*}" ;;
			*)
				right=${entry#*:}
				right=${right##*/}
				echo "${right%%@*}"
				;;
		esac
	done
}

own=
for origin in $origins; do
	ignore=$(port_make "$origin" -V IGNORE)
	[ -z "$ignore" ] || die "$origin is ignored: $ignore"
	own="$own $(port_make "$origin" -V PKGBASE)"
done
third_party=$(for origin in $origins; do run_dependency_names "$origin"; done | sort -u | while read -r name; do
	case " $own " in
		*" $name "*) ;;
		*) echo "$name" ;;
	esac
done)
if [ -n "$list" ]; then
	echo "$third_party"
	exit 0
fi

[ -n "$out" ] && [ -d "$deps" ] || usage
[ -f "$source_root/freesense/src/usr/local/FreeSense/autoload.php" ] || die "no System source under $source_root"
case $work in
	/*/?*) ;;
	*) die "WORKDIR must be an absolute directory below another one" ;;
esac
[ ! -d "$work" ] || chflags -R noschg "$work"
rm -rf "$work"
# The framework writes into the port directory when PACKAGES does not exist.
mkdir -p "$work/root" "$work/packages" "$out"
pkg=$(command -v pkg-static || command -v pkg) || die "pkg is required"
export IGNORE_OSVERSION=yes ASSUME_ALWAYS_YES=yes

# The ports framework writes a package's dependency list from what the package database holds. Give it a database of its
# own that holds exactly DEPSDIR's packages, so the host's installed versions never reach a manifest.
for file in "$deps"/*.pkg; do
	echo "$("$pkg" query -F "$file" %n) $file"
done > "$work/available"
# Each file is added from a directory of its own: -M then records it without its dependencies and base libraries (pkg only
# reports them), instead of pulling more packages from beside the file.
register() {
	rm -rf "$work/add"
	mkdir "$work/add"
	cp "$1" "$work/add/"
	"$pkg" -r "$work/root" add -I -M "$work/add/${1##*/}" > "$work/register.log" 2>&1 ||
		{ cat "$work/register.log" >&2; die "cannot register $1"; }
}
for name in $third_party; do
	file=$(awk -v name="$name" '$1 == name { print $2; exit }' "$work/available")
	[ -n "$file" ] || die "$name is not in $deps"
	register "$file"
done
extension=$("$pkg" -r "$work/root" query %Fp php86-posix | grep '/posix\.so$') || die "php86-posix has no posix.so"
extension=${extension%/posix.so}
php_ext_dir=${extension##*/}

cat > "$work/pkg-bin" <<EOF
#!/bin/sh
case \$1 in
	info|query|which) exec $pkg -o PKG_DBDIR=$work/root/var/db/pkg "\$@" ;;
	*) exec $pkg "\$@" ;;
esac
EOF
chmod 0755 "$work/pkg-bin"

for origin in $origins; do
	name=$(port_make "$origin" -V PKGNAME)
	echo "build-packages: $origin -> $name"
	port_make "$origin" NO_DEPENDS=yes PKG_BIN="$work/pkg-bin" package > "$work/$name.log" 2>&1 ||
		{ tail -30 "$work/$name.log" >&2; die "$origin failed (log: $work/$name.log)"; }
	file=$work/packages/All/$name.pkg
	[ -f "$file" ] || die "$origin made no $file"
	# The framework only warns about a dependency it cannot find and leaves it out; that must stop the build.
	have=$("$pkg" query -F "$file" %dn)
	for dependency in $(run_dependency_names "$origin"); do
		echo "$have" | grep -qxF "$dependency" || die "$name lacks the dependency $dependency"
	done
	register "$file"
	cp "$file" "$out/"
done
echo PACKAGES-READY
