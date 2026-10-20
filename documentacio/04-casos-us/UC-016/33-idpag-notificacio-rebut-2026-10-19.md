# UC-016 — Identitat literal de GRUP fins al productor del rebut (19/10/2026)

**Baseline de contrast:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`; propietària #976, integradora #1099. DRAFT, sense merge, enviament SMTP, migracions o desplegament.

## Problema i correcció

El productor SIF `GroupPaymentNotificationService::buildMessage()` comprovava el `IDPAG` congelat i el `IDPAG` del `payment_transaction` amb casts a `int`, i `assertFrozenSourceReady()` només utilitzava `ctype_digit` més cast; per exemple, `0880` i `880` podien semblar la mateixa obligació. El primer cobrament i la intenció ja tenen un validador literal, i l'outbox no pot relaxar aquesta garantia quan decideix el receptor del correu.

**Implementació:** `sif/src/Service/GroupPaymentNotificationService.php@a2cbb54ed93a1f5647e680fb03bbcd0a054337f1`. Es centralitza la validació d'un únic `IDPAG` PHP int positiu o decimal ASCII canònic exactament reversible, i s'utilitza en `assertFrozenSourceReady()` i `buildMessage()` per confrontar el snapshot, `confirmed_group_scope` i el CHARGE SIF. Tipus mixtos, booleans, floats, exponents, zeros inicials i overflow són 422, abans de construir una notificació. No es canvia el mailer, la hash del correu, la consulta del ledger, `RECEIPT_ONLY`, la idempotència per `DS_ORDER`, ni l'accés a factures dels alumnes.

## Proves i límits

La prova propietària existent `sif/tests/run-group-receipt-outbox-pure.php@5ccead3d86c0b4ac6ea0cfc531e08f3a0d821f65` incorpora 23 vectors (1 equivalència canònica i 22 denegacions de camps snapshot/CHARGE) sense base de dades ni servidor de correu. Es connecta al workflow GRUP no-DB existent.

**PHP 8.4.24 executat localment sobre reproducció fidel del parser pur:** lint PASS, **13/13 PASS** tant amb `php` com amb `php -n`. El runner Git de `buildMessage()` amb les dependències completes no s'ha executat localment; no existeix evidència de correu lliurat, MySQL concurrent o test d'HMAC/entorn. [Evidència versionada](../../05-proves-i-evidencies/UC-016/2026-10-19-outbox-idpag-literal.json).

**Estat:** canvi executable preparat en branca; la UC-016 completa continua **PARCIAL / NO-GO** i amb decisions multireceptor/descompte/fraccionament pendents. El bridge fiscal compartit PACK/GRUP pertany a un altre front i no es modifica en aquest lot.
