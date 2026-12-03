# SPDX-License-Identifier: Apache-2.0
# Copyright (c) 2026 The FreeSense Project.

PORTNAME=	FreeSense-system-set
# The same build version as FreeSense-system: the set pins exactly the System packages of one build.
FREESENSE_PACKAGE_TRAIN?=	2.0
FREESENSE_VERSION?=	${FREESENSE_PACKAGE_TRAIN}.0.a.0
FREESENSE_BASE_ABI?=	1
DISTVERSION=	${FREESENSE_VERSION}
CATEGORIES=	sysutils
DISTFILES=

MAINTAINER=	dev@freesense.org
COMMENT=	Pins the FreeSense System packages of one build to the Base ABI they were built for
WWW=		https://freesense.org/
LICENSE=	APACHE20

# Exact versions of the System layer's packages, and the Base ABI they were built against.
RUN_DEPENDS=	FreeSense-base-abi=${FREESENSE_BASE_ABI}:sysutils/FreeSense-base-abi \
		FreeSense-platform-abi=${FREESENSE_PACKAGE_TRAIN}.0:sysutils/FreeSense-platform-abi \
		FreeSense-native=${FREESENSE_VERSION}:sysutils/FreeSense-native \
		FreeSense-system=${FREESENSE_VERSION}:security/FreeSense-system

NO_ARCH=	yes
NO_BUILD=	yes
NO_CONFIGURE=	yes
NO_MTREE=	yes
PLIST_FILES=	share/FreeSense/system-set

do-install:
	${MKDIR} ${STAGEDIR}${PREFIX}/share/FreeSense
	${ECHO_CMD} "version ${FREESENSE_VERSION:Q}" > ${STAGEDIR}${PREFIX}/share/FreeSense/system-set
	${ECHO_CMD} "base-abi ${FREESENSE_BASE_ABI:Q}" >> ${STAGEDIR}${PREFIX}/share/FreeSense/system-set

.include <bsd.port.mk>
