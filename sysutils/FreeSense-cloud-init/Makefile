# Copyright (c) 2026 The FreeSense Project. SPDX-License-Identifier: Apache-2.0

PORTNAME=	FreeSense-cloud-init
DISTVERSION=	2.0.0
CATEGORIES=	sysutils
DISTFILES=

MAINTAINER=	dev@freesense.org
COMMENT=	First boot of FreeSense cloud images from cloud-init datasources
LICENSE=	APACHE20

# The cloud image installs this beside FreeSense-system. It is no dependency here: the System port is built last.
# The FreeBSD package of the default Python; it brings Python and PyYAML, which the datasource query runs with.
RUN_DEPENDS=	py312-cloud-init>=25.2:net/cloud-init

NO_ARCH=	yes
NO_BUILD=	yes
NO_MTREE=	yes
WRKSRC=		${WRKDIR}

SUB_FILES=	freesense_cloud freesense_cloud_late freesense_cloud_media

PLIST_FILES=	etc/cloud/cloud.cfg.d/99-freesense.cfg \
		"@(root,wheel,0555) etc/rc.d/freesense_cloud" \
		"@(root,wheel,0555) etc/rc.d/freesense_cloud_late" \
		"@(root,wheel,0555) etc/rc.d/freesense_cloud_media" \
		share/FreeSense-cloud-init/freesense_cloud_query.py

do-install:
	${MKDIR} ${STAGEDIR}${PREFIX}/etc/cloud/cloud.cfg.d ${STAGEDIR}${PREFIX}/etc/rc.d \
		${STAGEDIR}${PREFIX}/share/FreeSense-cloud-init
	${INSTALL_DATA} ${FILESDIR}/99-freesense.cfg ${STAGEDIR}${PREFIX}/etc/cloud/cloud.cfg.d/
	${INSTALL_SCRIPT} ${WRKDIR}/freesense_cloud ${WRKDIR}/freesense_cloud_late ${WRKDIR}/freesense_cloud_media \
		${STAGEDIR}${PREFIX}/etc/rc.d/
	${INSTALL_DATA} ${FILESDIR}/freesense_cloud_query.py ${STAGEDIR}${PREFIX}/share/FreeSense-cloud-init/

.include <bsd.port.mk>
