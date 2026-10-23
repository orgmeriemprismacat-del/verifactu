# UC-002 — Composició candidata PAY de 1.004 rutes, sense cutover

> **ADDENDA VIGENT · 23/10/2026:** aquesta fotografia de **1.004** rutes queda **SUPERADA** en la candidata #1218 pel guard `Uc002ManualReceiptReplayIdentity` del replay de rebuts externs. Ara el manifest PAY té **1.005 rutes SIF úniques**, amb **20/20 dependències UC-002 declarades** (commit `6678a166948f5d8a4265742203c41b370d45ce10`; blob `e172603e5217350fd0ee04374a6d3056b2fb3b93`). El front #903 i `main` no absorbeixen aquest manifest. El preflight compost comprova el guard abans de la reclamació d'àlies. Les **26/26 proves PHP nadiues** de la identitat de replay han passat, però les proves MySQL/HTTP continuen pendents. [Dossier del nou guard](2026-10-23-manual-receipt-replay-origin.md). **NO-GO inalterat.**


**Data:** 23/10/2026 · **Branca exclusiva de composició:** PR #1218 `integration/uc002-903-1167-1214-snapshot-20261021` · **main de referència:** `cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`. **NO-GO / DRAFT**. La PR #903 conserva la implementació de cobrament i no és propietària d'aquest commit del manifest. No s'ha canviat cap flag, endpoint ni entorn.

## Canvi de codi real de la composició

El manifest compartit de la candidata `sif/config/pay-domain-deployment.json` tenia 985 entrades `sifFiles`, totes úniques; no enumerava les 19 dependències UC-002. A la **branca #1218 exclusivament**, s'han afegit aquestes 19 rutes existents i verificades al repositori, mantenint les 985 originals en el mateix ordre, els altres camps del JSON, i sense suprimir cap ruta. El manifest resultant conté **1.004 `sifFiles` úniques**. Git blob resultant: `974d166c58d5dd7289201b538bda5b61b4fe451a`, commit `f650dea7c0a02287cfc945c245b1603712a05767`.

El checker UC-002 `run-uc002-release-contract-no-db.php` utilitza l'inventari central `Uc002PayRuntimeInventory::PATHS` de 19 fitxers i pot comprovar **presència de font i declaració al manifest**. També s'ha publicat a #1218 `sif/tests/run-uc002-composed-release-preflight-no-db.php`, blob `dadd29666b33edb30eaa59d77b377cb62101fdb2`. És un preflight PHP purament de lectura: si hi ha una discrepància, informa `NO_GO` i retorna error; si tots els controls estàtics passen, informa `STATIC_CANDIDATE_REQUIRES_RUNTIME` amb `production_authorized=false`, `deploy_allowed=false`, `verified_at_runtime=false`, `mysql_tested=false` i `http_tested=false`. No escriu, no obre cap connexió econòmica i no habilita els 503.

S'han afegit els dos preflights SQL de només lectura, per executar **a phpMyAdmin DEV a cada BD separada**, sense cap mutació:
- `sif/database/diagnostics/UC002_SIF_PROJECTION_PREFLIGHT_READ_ONLY.sql` (blob `dcf5770d81e944134fb974d217e8fe72fb2f0e11`), per a motor, columnes, imports, claus i índexs del ledger SIF.
- `web/database/diagnostics/UC002_WEB_PROJECTION_PREFLIGHT_READ_ONLY.sql` (blob `dfa3407267b17dc71dc8eeb3939f1182f05ed74b`), per al model de `inscripcions`, motor, `IDPAG`, `PAGAMENT`, `A_PAGAR`, `INSC CURS` i `DATA PAG`.

## Controls verificats en aquesta revisió

**11/11 predicats estàtics sobre els blobs reals de GitHub**: manifest total 1.004, unicitat 1.004, inventari 19, 19 declarades, guard ACK tipificat, verificació del mètode/referència/banc persistent, guard de tots els CHARGE de la factura, postcondició `DATA PAG`, snapshot SIF abans dels UPDATE WEB, HTTP POST de cobrament 503 i dos GET legacy 410. No són 11 proves PHP/SQL E2E; són comprovacions de composició textual, directes contra la branca.

**Proves anteriors executades en aïllament**: 17/17 del guard `DATA PAG`; 18/18 del compositor i 10/10 de la CLI, amb PHP 8.4, però **no s'ha executat la suite PHP completa de `run-uc002-web-projection-offline.php`** al nou HEAD ni el preflight compost sota PHP natiu en aquest tall. Aquest entorn no disposa de PDO MySQL ni del checkout complet muntat. No traslladar els PASS de classes pures a validació transaccional.

## Allò que falta per certificar el desenvolupament i l'activació

**Desenvolupament font del cobrament ordinari sobre F1/A existent:** existeix en #903 i està compost a #1218 amb idempotència, lots per matrícula, ACK, verificació d'origen, origen bancari, projector WEB, inspecció de recuperació, data i guards. L'inventari PAY d'aquesta candidata ja no presenta el bloqueig de 19 fitxers absents.

**Validació real pendent i bloquejant:** execució de tota la suite PHP en checkout complet; lectura de les dues metadades DEV via phpMyAdmin i contrast de DDL/privilegis; MySQL8/InnoDB en dues sessions, CHARGE idempotent i prova d'ACK perdut amb COMMIT SIF confirmat; projecció WEB després del COMMIT amb rollback i recuperació postcommit; HTTP HMAC+CSRF+ACL i navegador; muntatge i revisió del paquet PAY final i autorització fiscal/operativa. El preflight SQL mostra estructura, però no verifica una transacció ni autoritza el writer.

**Fronteres inalterades:** `main` sense merge, no deploy/FTP/DDL, no correus, no cobrament, no flags ON, 503 predispatch per cobrament/lectures i 410 per als mutadors GET. Primera factura F1 UC-023, reassignacions i «Passar pagaments» tenen altres responsables. `SAVE_SEND` de notes continua retingut fins a decisió de destinatari/template, independent de l'ACK ordinari.

**Estat correcte:** desenvolupament de cobrament ordinari avançat i compost en branca; **UC-002 global NO-GO i verificació en entorn no acreditada**.
