# SPDX-License-Identifier: Apache-2.0
# Copyright (c) 2026 The FreeSense Project.

PORTNAME=	FreeSense-system
# Development builds are 2.0.0.a.YYYYMMDD.HHMM (build-packages.sh): ordered by date, above 1.2, below the 2.0.0 release.
FREESENSE_PACKAGE_TRAIN?=	2.0
FREESENSE_VERSION?=	${FREESENSE_PACKAGE_TRAIN}.0.a.0
# The Base ABI this build was made against (freesense-os-base/build/lock.json base_abi, passed by build-packages.sh -a).
FREESENSE_BASE_ABI?=	1
DISTVERSION=	${FREESENSE_VERSION}
CATEGORIES=	security
DISTFILES=

MAINTAINER=	dev@freesense.org
COMMENT=	FreeSense System
WWW=		https://freesense.org/
LICENSE=	APACHE20

USES=		php:cli,flavors
FLAVORS=	php86
IGNORE_WITH_PHP=	82 83 84 85
# Every extension the System and the installer call (tests/test_ports.py compares the code with this list). All come from the
# stock php86 packages; openssl, hash and json are part of php86 itself. intl serves international domain names (as in 1.2).
USE_PHP=	ctype curl dom filter iconv intl ldap openssl pcntl posix sodium sqlite3 zlib
TEST_DEPENDS=	php86-tokenizer>=0:devel/php86-tokenizer
RUN_DEPENDS+=	FreeSense-base-abi=${FREESENSE_BASE_ABI}:sysutils/FreeSense-base-abi \
		FreeSense-platform-abi=${FREESENSE_PACKAGE_TRAIN}.0:sysutils/FreeSense-platform-abi \
		FreeSense-native=${FREESENSE_VERSION}:sysutils/FreeSense-native \
		kea>=3.2.1:net/kea \
		dpinger>=3.7:net/dpinger \
		radvd>=2.20:net/radvd \
		nginx-lite>=1.30.6:www/nginx-lite \
		fcgiwrap>=1.1.0:www/fcgiwrap
# P1 programs (base-os-full-plan.md section 2/3): WAN DHCPv6, DHCP relay, PPP, OpenVPN, IPsec, package manager.
RUN_DEPENDS+=	dhcpcd>=10.5.2:net/dhcpcd \
		isc-dhcp44-relay>=4.4.3:net/isc-dhcp44-relay \
		mpd5>=5.9:net/mpd5 \
		mobile-broadband-provider-info>=20251101:net/mobile-broadband-provider-info \
		openvpn>=2.7.9:security/openvpn \
		openvpn-auth-script>=1.0.0.3:security/openvpn-auth-script \
		strongswan>=6.1.0:security/strongswan \
		pkg>=2.9.0:ports-mgmt/pkg
# P2 programs behind pages 2.0 already has (sshguard, user shells, S.M.A.R.T., proxy ARP, LDAP shell login).
# ssh_tunnel_shell is a FreeSense port (1.2 freesense-system-ports); its 2.0 copy is admitted under sysutils/ssh_tunnel_shell.
RUN_DEPENDS+=	sshguard>=2.6.0:security/sshguard \
		scponly>=4.8:shells/scponly \
		ssh_tunnel_shell>=0.2:sysutils/ssh_tunnel_shell \
		smartmontools>=7.5:sysutils/smartmontools \
		choparp>=20150613:net-mgmt/choparp \
		pam_ldap>=186:security/pam_ldap \
		nss_ldap>=1.265:net/nss_ldap \
		pam_mkhomedir>=0.2:security/pam_mkhomedir
# Services > SNMP (base bsnmpd; its UCD and Regex modules are ports), IGMP Proxy and UPnP IGD & PCP. All are off until
# enabled. miniupnpd is our own build with pf support (custom_ports in freesense-os-base/build/lock.json).
RUN_DEPENDS+=	bsnmp-ucd>=0.4.5:net-mgmt/bsnmp-ucd \
		bsnmp-regex>=0.6:net-mgmt/bsnmp-regex \
		igmpproxy>=0.4:net/igmpproxy \
		miniupnpd>=2.3:net/miniupnpd
# Services > DNS Forwarder (dnsmasq, off until enabled) and the nsupdate of RFC 2136 Dynamic DNS clients. Wake-on-LAN and
# the other Dynamic DNS providers need no program: the System sends their packets and requests itself.
RUN_DEPENDS+=	dnsmasq>=2.90:dns/dnsmasq \
		bind-tools>=9.18:dns/bind-tools
# SSH second factor (System > User Manager > Two-Factor), loaded only by the FreeSense sshd PAM services. Apache-2.0.
RUN_DEPENDS+=	pam_google_authenticator>=1.11,1:security/pam_google_authenticator

# NAT + Proxy reflection relays (Firewall/Nat/ReflectionProxy): xinetd on loopback ports, each running the base nc.
RUN_DEPENDS+=	xinetd>=2.3:security/xinetd

NO_ARCH=	yes
NO_BUILD=	yes
NO_CONFIGURE=	yes
WRKSRC=		${WRKDIR}

.include <bsd.port.pre.mk>

# Early CPU microcode (System > Advanced > Performance) exists for amd64 only.
.if ${ARCH} == amd64
RUN_DEPENDS+=	cpu-microcode>=1.0:sysutils/cpu-microcode
.endif

.if ${PREFIX} != /usr/local
IGNORE=		requires PREFIX=/usr/local for appliance entry points
.endif

# The caller must supply the absolute path of the reviewed component's src/.
FREESENSE_REFACTOR_SRC?=
.if empty(FREESENSE_REFACTOR_SRC:M/*) || !exists(${FREESENSE_REFACTOR_SRC}/usr/local/FreeSense/autoload.php)
IGNORE=		set FREESENSE_REFACTOR_SRC to the admitted FreeSense src directory
.endif

do-install:
	${SH} ${FILESDIR}/stage-system.sh ${FREESENSE_REFACTOR_SRC:Q} ${STAGEDIR:Q} ${PLIST:Q}

.include <bsd.port.post.mk>
