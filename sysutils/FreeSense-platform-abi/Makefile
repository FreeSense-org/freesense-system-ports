# SPDX-License-Identifier: Apache-2.0
# Copyright (c) 2026 The FreeSense Project.

PORTNAME=	FreeSense-platform-abi
# The ABI of a release train, not the build version, so Optional Packages survive System updates.
FREESENSE_PACKAGE_TRAIN?=	2.0
DISTVERSION=	${FREESENSE_PACKAGE_TRAIN}.0
CATEGORIES=	sysutils
DISTFILES=

MAINTAINER=	dev@freesense.org
COMMENT=	Compatibility marker for FreeSense Optional Packages
WWW=		https://freesense.org/
LICENSE=	APACHE20

NO_ARCH=	yes
NO_BUILD=	yes
NO_CONFIGURE=	yes
NO_MTREE=	yes
PLIST_FILES=	share/FreeSense/package-abi

do-install:
	${MKDIR} ${STAGEDIR}${PREFIX}/share/FreeSense
	${ECHO_CMD} ${FREESENSE_PACKAGE_TRAIN:Q} > ${STAGEDIR}${PREFIX}/share/FreeSense/package-abi

.include <bsd.port.mk>
