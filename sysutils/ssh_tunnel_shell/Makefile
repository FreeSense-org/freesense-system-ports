# Admitted unchanged from freesense-system-ports @ cb15708 (BSD-2-Clause, see files/ssh_tunnel_shell.c).

PORTNAME=	ssh_tunnel_shell
PORTVERSION=	0.2
PORTREVISION=	2
CATEGORIES=	sysutils
MASTER_SITES=	# empty
DISTFILES=	# none
EXTRACT_ONLY=	# empty

MAINTAINER=	dev@freesense.org
COMMENT=	SSH tunnel shell

WHERE=		sbin

do-extract:
	${MKDIR} ${WRKSRC}

do-build:
	${CC} ${CFLAGS} -static -o ${WRKSRC}/${PORTNAME} ${FILESDIR}/${PORTNAME}.c

do-install:
	${INSTALL_PROGRAM} ${WRKSRC}/${PORTNAME} ${STAGEDIR}${PREFIX}/${WHERE}/

.include <bsd.port.mk>
