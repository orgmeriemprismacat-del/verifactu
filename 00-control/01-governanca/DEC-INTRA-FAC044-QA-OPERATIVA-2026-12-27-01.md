# DEC-INTRA-FAC044-QA-OPERATIVA-2026-12-27-01 — Preparació de dades de prova natives

**Data/estat:** 27/12/2026 · ACORDADA en l'abast sol·licitat per Meriem: preparar tots els expedients operatius necessaris a DEV, en mode transitori, cap flag ni simulació. La preparació no implica autorització fiscal, cobrament o retorn bancari.
**Abast:** FAC-044, UC028, UC006, UC071, UC013 i productors especialistes PACK/GRUP/USOC/REGAL, només QA DEV.

**Regla de preparació:** un lot independent de 24 matrícules impagades, ID/IDPAG naturals, tarifes d'edicions existents, amb 18 proves ordinàries i 6 d'anul·lació/canvi en una edició separada sense matrícules alienes. La divisió i quantitat concreta són una decisió tècnica de cobertura, no una regla de negoci. No modificar els expedients de consulta ni els lots previs. Si manca edició segura, preparar només el segment ordinari. Si manca esquema transaccional/seqüència/permís d'escriptura existent, usar l'alta nativa o aturar-se. Les identitats de prova fiscal s'aporten pel flux autoritzat, no s'inventen.

**Productors natius:** no escriure casos, ACL, cobraments, devolucions, documents, reserves ni ACK per SQL. Crear cada expedient amb el productor i la font acreditada corresponents; 13 escenaris especialitzats requereixen dades DEV pròpies. Si no hi ha prova real independent de retorn o incidència real de projecció, no es força el circuit. Les operacions no disponibles pels gates existents romanen bloquejades. No es modifica normativa, classificació fiscal ni cap decisió transversal.

**Alternatives descartades:** reconvertir la mostra de consulta, sembrar CHARGE/REFUND/justificants o flags; forçar una anul·lació amb tercers; copiar dades de PROD; provocar un error artificial d'ACK. Es preserven els propietaris i els controls definits a DEC-INTRA-FAC044-MODAL-QA-2026-12-27-01.

**Traçabilitat:** [matriu i scripts](../../sif/database/dev-fixtures/fac044/README-matriu-operativa-20261227.md), [inventari viu](../03-inventaris/inventari-funcional-intranet.md) i prova estàtica `sif/tests/fac044-matriu-operativa-static.py`. DOCUMENTAT i preparació IMPLEMENTADA; prova estàtica PASS; MySQL/HTTP i execució física DEV NV. Cap canvi de runtime, flags o permisos.


## Seguiment: errors reals phpMyAdmin #1267/#1172

**27/12/2026 — ACORDADA expressament per Meriem:** integrar al main la correcció SQL del lot DEV en mode transitori, cap flag i cap simulació. El preflight de l'operadora acredita InnoDB a les sis taules, autoincrement d'ID, seqüència existent i mode SQL buit. Va comunicar un error de col·lació 1267 entre unicode_ci i 0900_ai_ci, i una consulta mostrada sense el filtre ID_CURS amb LIMIT 0,25 que va produir 1172. No es pressuposa que el lot s'hagi confirmat.

**Correcció tècnica:** 10/15 consulten metadades de web_dev explícit; 15 usa utf8mb4_unicode_ci i conserva el valor previ de sql_mode, estricte exclusivament a la sessió. Comptatge d'edició i tarifa exactes, resolució escalar SET amb FOR UPDATE i validació d'identitat; també bloqueig de seqüència en subconsulta escalar. Edicions buides i confirmació desactivada per defecte. El lot i els dos únics escriptors (seqüència/inscripcions) no canvien. Alternatives descartades: LIMIT 1 per amagar duplicats, alterar col·lacions físiques, ometre precondicions o fabricar moviments.

**Evidència:** [runbook](../../sif/database/dev-fixtures/fac044/README-matriu-operativa-20261227.md), `sif/tests/fac044-matriu-operativa-static.py` PASS amb nous controls de cardinalitat, col·lació, schema i bloqueig. MySQL físic i reexecució DEV NV, cap canvi funcional de runtime ni permisos/flags. Complementa la decisió original sense modificar criteris fiscals, ni acredita la preparació d'expedients físics.
