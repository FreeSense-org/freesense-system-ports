# SPDX-License-Identifier: Apache-2.0
# Copyright (c) 2026 The FreeSense Project.

PORTNAME=	FreeSense-base-abi
# The counter lives in freesense-os-base/build/lock.json (base_abi); build-packages.sh -a passes it. The package is not
# built here for the System but belongs to the Base layer: its version is the value every compiled System package was
# built against (build/layers.json, build/layers.py).
FREESENSE_BASE_ABI?=	1
DISTVERSION=	${FREESENSE_BASE_ABI}
CATEGORIES=	sysutils
DISTFILES=

MAINTAINER=	dev@freesense.org
COMMENT=	Base ABI marker of the FreeSense Base layer
WWW=		https://freesense.org/
LICENSE=	APACHE20

NO_ARCH=	yes
NO_BUILD=	yes
NO_CONFIGURE=	yes
NO_MTREE=	yes
PLIST_FILES=	share/FreeSense/base-abi

.include <bsd.port.pre.mk>

.if empty(FREESENSE_BASE_ABI:M[1-9]*) || !empty(FREESENSE_BASE_ABI:M*[^0-9]*)
IGNORE=		FREESENSE_BASE_ABI must be a positive integer
.endif

do-install:
	${MKDIR} ${STAGEDIR}${PREFIX}/share/FreeSense
	${ECHO_CMD} ${FREESENSE_BASE_ABI:Q} > ${STAGEDIR}${PREFIX}/share/FreeSense/base-abi

.include <bsd.port.post.mk>
