# DEC-SIF-ESCRIPTORS-DEDICATS-2026-12-25-01

**ACORDADA expressament per Meriem el 25/12/2026:** «doncs acaba d'aïllar tots els escriptors directes pendents i completa els comptes dedicats per a les altes de matrícules, canvis acadèmics i descomptes. integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.»

Motiu: reduir el privilegi dels escriptors WEB/PAY/Intranet sense canviar les regles de negoci ni el mode fiscal. Abast: connexions delimitades, comptes per perfil, IDPAG separat, prova de grants i plantilles PRE/PROD. Alternativa descartada: donar DML global als comptes compartits o habilitar flags per tal de provar. Conserva les decisions #2241/#2242. [Contracte, límits i seguiment](../../sif/database/permissions/dedicated-web-writers.md).

Estat: codi preparat; qualificació MySQL/HTTP i desplegament NV, permisos reals no aplicats. No-go operatiu; cap activació ni ampliació dels gates existents. No es declara eliminat tot escriptor antic.

**SUPERADA PARCIALMENT PER** [DEC-INTRA-UC071-WEB-REUSE-2026-12-30-01](DEC-INTRA-UC071-WEB-REUSE-2026-12-30-01.md): només compte exclusiu i grants físics exactes del perfil COURSE_CHANGE_INTRA, en DEV. Resta vigent la resta d'escriptors, gates, IDPAG i proteccions.


**SUPERADA PARCIALMENT TAMBÉ PER** [DEC-WEB-ENROLLMENT-EXISTING-ACCOUNT-2026-12-30-01](DEC-WEB-ENROLLMENT-EXISTING-ACCOUNT-2026-12-30-01.md), només l'exclusivitat dels cinc perfils acadèmics al layout WEB DEV; es manté la qualificació original, els controls lògics i els propietaris fiscals. No equival a aïllament físic del compte reutilitzat.

**SUPERADA PARCIALMENT TAMBÉ PER** [DEC-INTRA-CERTIFICATE-WEB-REUSE-2026-12-30-01](DEC-INTRA-CERTIFICATE-WEB-REUSE-2026-12-30-01.md): reutilització del compte WEB canònic només per CERTIFICATE d'INTRA DEV. Sessió privada, SQL CAS OBS CERT i EXPLAIN exactes; no aïllament físic. PRE/PROD i la resta de propietaris i gates intactes.


**SUPERADA PARCIALMENT TAMBÉ PER** [DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01](DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01.md), només els camps administratius d'AL-002/003/004/009 en INTRA DEV amb els gates, SQL CAS, EXPLAIN i journal obligatori. Resta de propietaris i entorns intactes.
