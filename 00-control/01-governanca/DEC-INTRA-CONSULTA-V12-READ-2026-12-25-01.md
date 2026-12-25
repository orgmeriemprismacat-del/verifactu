# DEC-INTRA-CONSULTA-V12-READ-2026-12-25-01 — Recuperació de Consulta alumne V12

**ACORDADA · 25/12/2026 · Meriem**, conversa de correcció DEV: recuperar la connexió i la maqueta V12, integrar amb main en mode transitori sense activar flags. Context: error Apache INTRA_LEGACY_DB_CREDENTIALS_NOT_SEPARATE profile=INTRA_LEGACY_WEB_DB i consulta action=page 503; la pàgina havia rendit tres entrades independents fora del mainpanel.

## Regla i abast
- Lectura de cerca, llistat, fitxa i lectors independents amb ConnexioWeb (SIF_LEGACY_DB, esquemes autoritzats). No afluixar IntranetLegacyDatabaseConfig: escriptors, autenticació, ACL, CSRF, grants i CAS existents es mantenen. No usar credencials de lectura per escriure ni obrir pas a escriptures GET.
- Portar les entrades de factures, descompte i consulta econòmica dins el context de la matrícula; enllaç d'històric secundari, targetes plegables, accions compactes i quatre pestanyes. No duplicar la cerca per document ni presentar referències històriques com a documents SIF.
- Es mantenen les línies i circuits acordats (DEC-INTRA-2006-V3-20261212-01, DEC-UC002-CONSULTA-ALUMNE-MINIMA-2026-10-23-01, DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17). Cap regla fiscal, import, disponibilitat, destinació, enviament, aprovació o flag nou.
- Alternatives descartades: llevar la separació de credencials, tornar a l'original sencer, presentar formularis de prova descontextualitzats, copiar la maqueta HTML amb dades de simulació.

Traçabilitat: AL-001/002/003/005/008/009/025; [evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-25-consulta-alumne-v12-connexio.md). Implementació de codi i proves Node locals; QA real PHP/MySQL/HTTP/ACL visual pendent. No implica autorització de desplegament o operativa.
