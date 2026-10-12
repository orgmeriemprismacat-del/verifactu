# Bloquejos de codi reparats — continuació 12/10/2026

DEC-PR-HYGIENE-2026-10-12-01, encàrrec de Meriem continuat amb CONTINUA. Base main 07d060cd6e47a56bca0bc4ca341936259296e9cd.

## Reparacions a les candidates
### #234
ACTOR_ID vinculat al repositori i als replays ADD/REMOVE; actor diferent rebutjat. beginStep només reutilitza passos COMPLETED; IN_PROGRESS/FAILED/altres inacabats retornen conflicte per reconciliació, no tornen a executar efectes desconeguts. Reserva inicial amb INSERT/unique de migració existent conservada. 4 lint dels fitxers canviats i 10 proves pures dels mètodes reals amb PDO fixture PASS; també fingerprint dependent lint PASS. Cap alta/baixa/factura. Resta gateway, executor canònic REMOVE, concurrència MySQL i reconciliador supervisat; no s'afirma recuperació automàtica completa.
Dossier propi versionat a la branca: 00-control/04-auditories/2026-10-12-pr-234-reparacio-bloqueig.md.

### #320
Reconciliat expectedSchema i inspect amb els blocs canònics de main per TPV: baseline setembre, tipus/nullabilitat, FKs i índexs. Es conserven lock/guards/seed ledger del candidat UC010. Lint PASS i 7 casos sobre runner real amb metadades PDO fixtures PASS; cap DDL. Resta reconciliació versionservice/config/12 SQL/historial físic/quiescència/MySQL.
Dossier propi versionat a la branca: 00-control/04-auditories/2026-10-12-pr-320-reparacio-bloqueig.md.

### #331
Client amb host exacte segons SIF_ENV, path exacte respecte signedPath, URL sense userinfo/query/fragment ni port HTTPS alternatiu, secret mínim 32 bytes. HTTP loopback només DEV/TEST amb flag exacta 1; entorn absent desconegut falla tancat. Redirect/TLS existents preservats. 2 lint i 17 proves de constructor PASS en PHP 8.3.6, cap HTTP/AEAT. Resta panell/rols/sessió/overlay/E2E.
Dossier propi versionat a la branca: 00-control/04-auditories/2026-10-12-pr-331-reparacio-bloqueig.md.

### #474
Reconciliat expectedSchema i inspect amb els blocs canònics de main per TPV: baseline setembre, tipus/nullabilitat, FKs i índexs. Es conserva el gate UC011 de migració candidat. Lint PASS i 7 casos sobre runner real amb metadades PDO fixtures PASS; cap DDL/import. Resta unicitat física, preflight històric i suite MySQL.
Dossier propi versionat a la branca: 00-control/04-auditories/2026-10-12-pr-474-reparacio-bloqueig.md.

### #759
Inspector SELECT-only compartit entre preflight i repositori: rebutja índex compost, columna no generated i CASE incorrecta. Preflight distingeix esquema absent (migració pendent) d'esquema parcial/invàlid (reconciliació necessària). Replays REQUESTED i markCommitted no poden saltar el guard; els COMPLETED es poden llegir. 4 lint i 14 casos de política/replay PASS en PHP 8.3.6 + PDO fixtures. MySQL/cursa/DDL/escriptors aturats continuen pendents; migració font immutable.
Dossier propi versionat a la branca: 00-control/04-auditories/2026-10-12-pr-759-reparacio-bloqueig.md.


## Integració acotada UC009
En aquest lot només el client AEAT corregit i el seu runner pur passen a main com a component preparatori. Cap pàgina/AJAX, sessió, rol de reconcile, menú o configuració d'entorn activada. #331 continua oberta per l'overlay complet. TLS/redirects existents preservats; prova 17 PASS sense request HTTP.
Les altres quatre reparacions es mantenen a les seves candidates: no són encara codi integrat ni migració aplicada. Els serveis/SQL compartits no es copien en bloc.

## Blobs verificats
- #234 sif/src/Repository/GroupParticipantChangeExecutionRepository.php: b19fa88ebe5e9c54b4d5435098d0c34dfc736701, igual al contingut preparat.
- #234 sif/src/Service/GroupParticipantAdditionCoordinator.php: 90a27504c61455de83d52755bdd23280815e6507, igual al contingut preparat.
- #234 sif/src/Service/GroupParticipantRemovalCoordinator.php: a111a25a38d0a4e0c8ca4345d6c51ed918cc4fba, igual al contingut preparat.
- #234 sif/tests/run-uc016-actor-step-pure.php: 9be6a7548638f10bddc8a0db209edbd1e5f4f2ac, igual al contingut preparat.
- #320 sif/src/Database/MigrationRunner.php: 6421479bc1b646df6cd89bbefa5328947d8461cc, igual al contingut preparat.
- #320 sif/tests/run-migration-tpv-contract-pure.php: d6d164fe424917fd35e326c97db1958489bb2179, igual al contingut preparat.
- #331 intranet/SifInternalAeatClient.php: f2f4923f4712184a82bd7f3a22aac42d89b4ebc5, igual al contingut preparat.
- #331 intranet/tests/run-uc009-client-boundary-pure.php: 9b8d65e26744b7f137cb9440a785694fff83c753, igual al contingut preparat.
- #331 .github/workflows/uc-009-intranet-overlay.yml: eaeb2e1d25caee9578b5b9a40b01b166f4b2e2a6, igual al contingut preparat.
- #474 sif/src/Database/MigrationRunner.php: abe3f1556c4fb8dbd98efe520c4f583944fe0f8c, igual al contingut preparat.
- #474 sif/tests/run-migration-tpv-contract-pure.php: d6d164fe424917fd35e326c97db1958489bb2179, igual al contingut preparat.
- #759 sif/src/Database/UsocValidationSerializationSchemaInspector.php: eb3ff7d99d1f0b78b2d50ae355d2a2e6cfd99f75, igual al contingut preparat.
- #759 sif/src/Repository/UsocValidationDecisionRepository.php: b8417dedc08b14491e154e6e6e9fe71f7d7f2c9c, igual al contingut preparat.
- #759 sif/scripts/preflight-usoc-validation-serialization.php: f3ae1d34b7c4d2f4f5921d2dc79af860e01c1e5c, igual al contingut preparat.
- #759 sif/tests/run-uc019-serialization-policy-pure.php: 6caeb577de1ebc81b66aa49c8031a6ba6bb4b5b8, igual al contingut preparat.

## Pendents que no desapareixen
#223 reconciliador fiscal, #271 navegador GP2/TTL/cutoff, #390 journal/transport, #501 port fiscal preservant InvoiceService actual, #645 repositori de lectura actual, #637 replay de denegació reclassificada. Mantenir candidates actives i fonts preservades; no tancar per antiguitat.
MySQL/HTTP/navegador/FTP/AEAT/SMTP/E2E i desplegament no s'han executat en aquesta continuació. Proves locals no són GO de PRE/PROD.
