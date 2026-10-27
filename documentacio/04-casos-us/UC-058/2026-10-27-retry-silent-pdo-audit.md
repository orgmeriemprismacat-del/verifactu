# UC-058 — Reintent pre-SMTP i conciliació: errors PDO silenciosos (27/10/2026)

**Estat:** increment de codi publicat a la candidata conjunta [PR #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331). No integrat a `main`. No modifica pagaments, factures, SMTP ni l'autorització dels modes de recuperació.

## Defecte corregit

En `NotificationPreSendRetryService::requeue()`, la consulta `COUNT(*)` dels intents anteriors feia `(int) $statement->fetchColumn()`. Si PDO retornava `false`, la conversió obtenia **0** i autoritzava un reintent sense haver acreditat que l'historial fos segur. A més, s'ignorava el resultat d'`execute()` del `UPDATE notification_delivery_attempt` que escriu l'auditoria: un error silenciós podia permetre reactivar `FAILED -> PENDING` sense constància de l'operador i motiu.

El canvi exigeix:
- `execute() === true` per a les consultes de control, l'escriptura d'auditoria i el reset.
- Resultat del `COUNT(*)` **exactament** `0` (enter o cadena PDO). `false`, `null`, valors desconeguts i comptatges positius bloquegen el reintent.
- **Una fila** modificada a l'auditoria, abans de posar la notificació en `PENDING`. Si falla, es reverteix la transacció i no es retorna cap èxit.
- La conciliació manual d'acceptació SMTP comprova també el retorn de tots els `execute()`, inclosos els `UPDATE` d'intent i outbox, a més dels `rowCount()` existents.

Es manté la distinció `FAILED` acreditat abans d'SMTP vs. `SENDING` ambigu; **mai no es reintenta SMTP automàticament**. Els guards previs de BEGIN/COMMIT incerts continuen intactes.

## Proves executades i límits

- `SIF_ENV=local php sif/tests/run-uc058-operator-transaction-fences-no-db.php`: **24/24 PASS** amb PHP 8.4.24 i classes reals, PDO simulat. Inclou errors silenciosos d'historial, `fetchColumn=false`, auditoria no escrita, `rowCount=0`, actualitzacions fallides, a més de BEGIN/COMMIT incerts.
- `SIF_ENV=local php sif/tests/run-uc058-cli-operator-safety-no-db.php`: **18/18 PASS**, sense connexions ni enviaments. Prova CLI aïllada; la dependència del predicat UUID s'ha substituït per un doble mínim local.
- **3 mutacions negatives comprovades:** reintroduir la conversió `(int) false`, ometre el control de l'ACK d'auditoria o ignorar el resultat de l'UPDATE d'SMTP fa fallar el nou test.
- `php -l` de les dues classes i el test: correcte. Els blobs GitHub de les tres fonts s'han contrastat amb `git hash-object` de les còpies executades.
- El gate `sif/tests/run-uc058-implementation-offline.php` conserva **17 suites**; no s'ha executat sobre un checkout complet. [Evidència detallada](../../05-proves-i-evidencies/UC-058/2026-10-27-retry-silent-pdo-audit-regression.json).

**NO VERIFICAT:** MySQL8/locks, SMTP/QA, HTTP, concurrència, Redsys, E2E/DEV o builder PAY; acceptació conjunta [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) ajornada. **DRAFT / NO-GO** per merge, FTP, DDL i flags ON. Sense tocar `main` ni les PR d'altres responsables.
