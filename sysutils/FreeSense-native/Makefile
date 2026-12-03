# SPDX-License-Identifier: Apache-2.0
# Copyright (c) 2026 The FreeSense Project.

PORTNAME=	FreeSense-native
# The same build version as FreeSense-system, which depends on exactly this one.
FREESENSE_PACKAGE_TRAIN?=	2.0
FREESENSE_VERSION?=	${FREESENSE_PACKAGE_TRAIN}.0.a.0
# Compiled against the Base layer: the ABI counter it was built for (build-packages.sh -a).
FREESENSE_BASE_ABI?=	1
DISTVERSION=	${FREESENSE_VERSION}
CATEGORIES=	sysutils
DISTFILES=

MAINTAINER=	dev@freesense.org
COMMENT=	Read-only native system helper for the FreeSense System package
WWW=		https://freesense.org/
LICENSE=	APACHE20

RUN_DEPENDS=	FreeSense-base-abi=${FREESENSE_BASE_ABI}:sysutils/FreeSense-base-abi

NO_CONFIGURE=	yes
NO_MTREE=	yes
WRKSRC=		${WRKDIR}
PLIST_FILES=	sbin/freesense-sysinfo libexec/freesense-daemon-exec

# The caller supplies the absolute path of the reviewed freesense-native component.
FREESENSE_NATIVE_SRC?=
FREESENSE_NATIVE_UNITS=	main json sysctl facts network route route_nl process pf pf_info pf_states pf_rules pf_eth ifextra netdiag
# The system netlink headers are written for relaxed warning levels.
FREESENSE_NATIVE_WARN=	-std=gnu17 -Wall -Wextra -Wno-unused-parameter -Werror
FREESENSE_NATIVE_HARDEN=	-fstack-protector-strong -D_FORTIFY_SOURCE=2 -fPIE

.include <bsd.port.pre.mk>

.if empty(FREESENSE_NATIVE_SRC:M/*) || !exists(${FREESENSE_NATIVE_SRC}/sysinfo/main.c) || !exists(${FREESENSE_NATIVE_SRC}/daemon-exec/daemon-exec.c)
IGNORE=		set FREESENSE_NATIVE_SRC to the admitted freesense-native directory
.endif

do-build:
.for unit in ${FREESENSE_NATIVE_UNITS}
	${CC} ${CFLAGS} ${FREESENSE_NATIVE_WARN} ${FREESENSE_NATIVE_HARDEN} \
		${"${unit}" == "pf_states" || "${unit}" == "pf_rules" || "${unit}" == "route_nl":?-Wno-macro-redefined -Wno-cast-qual -Wno-cast-align -Wno-missing-variable-declarations -Wno-missing-prototypes:} \
		-I${FREESENSE_NATIVE_SRC}/sysinfo -c -o ${WRKSRC}/${unit}.o ${FREESENSE_NATIVE_SRC}/sysinfo/${unit}.c
.endfor
	${CC} ${LDFLAGS} -pie -Wl,-zrelro -Wl,-znow -o ${WRKSRC}/freesense-sysinfo \
		${FREESENSE_NATIVE_UNITS:S|$|.o|:S|^|${WRKSRC}/|} -lprocstat -lnv -lm
	${CC} ${CFLAGS} -std=gnu17 -Wall -Wextra -Werror ${FREESENSE_NATIVE_HARDEN} \
		-c -o ${WRKSRC}/daemon-exec.o ${FREESENSE_NATIVE_SRC}/daemon-exec/daemon-exec.c
	${CC} ${LDFLAGS} -pie -Wl,-zrelro -Wl,-znow -o ${WRKSRC}/freesense-daemon-exec ${WRKSRC}/daemon-exec.o

do-install:
	${MKDIR} ${STAGEDIR}${PREFIX}/sbin ${STAGEDIR}${PREFIX}/libexec
	${INSTALL_PROGRAM} ${WRKSRC}/freesense-sysinfo ${STAGEDIR}${PREFIX}/sbin/freesense-sysinfo
	${INSTALL_PROGRAM} ${WRKSRC}/freesense-daemon-exec ${STAGEDIR}${PREFIX}/libexec/freesense-daemon-exec

.include <bsd.port.post.mk>
