# UC-049 · 21 — Reforç de destinatari QA i BEGIN incert (27/10/2026)

**Estat:** implementat i versionat a la branca de la PR #1188; no fusionat a `main`, no desplegat. **DESENVOLUPAMENT COMPLET de la UC global: NO acreditat.**

## Regla aplicada

S'aplica la decisió aprovada [DEC-DEV-MAIL-REDIRECT-2026-10-26-01](../../../00-control/01-governanca/DEC-DEV-MAIL-REDIRECT-2026-10-26-01.md): en DEV, el destinatari SMTP efectiu és exclusivament la bústia QA privada; l'adreça fiscal congelada no autoritza lliurar-hi un PDF. No s'inclou cap email personal nou en el codi ni es pot indicar des del navegador.

**1. Doble protecció de destinació.** `Uc049DevQaInvoiceMailComposer::prepare()` continua contrastant el correu fiscal actual amb `RECIPIENT_HASH` de l'outbox i amb l'ALTA immutable; però el camp `to` del missatge compost és `SIF_DEV_SMTP_TEST_RECIPIENT`, **no** l'adreça fiscal original. La redirecció `NotificationPhpMailerTransport` és una segona barrera independent. Si un transport es connecta incorrectament al compositor de QA, no rep una adreça de client com a destinatari. Aquest contracte no autoritza l'enviament productiu.

**2. BEGIN ambigu.** `Uc049DevQaSendService::queue()` tracta tant el `false` com una excepció de `PDO::beginTransaction()` com un error 503 i intenta tancar amb `rollBack()` qualsevol transacció oberta. El servei no encola ni autoritza SMTP després d'un BEGIN no confirmat; si no és possible el rollback, la connexió queda en estat incert i la petició falla tancada. Un COMMIT sense confirmació continua sense computar-se com a enviament segur.

## Regressions versionades

- `sif/tests/Contract/uc049-dev-qa-boundary-no-db.cjs`: exigeix `to => $qa` i prohibeix el destí `to => $email` en el compositor (contracte estructural, **no prova SMTP**).
- `sif/tests/run-uc049-dev-qa-producer-no-db.php`: fake PDO que torna `false` després d'obrir aparentment una transacció i comprova que el servei la desfà sense persistir la cua (prova nativa **escrita; execució d'aquest HEAD no acreditada**).
- `sif/tests/run-uc049-offline-suite.cjs`: ja invoca aquests dos runners i les altres comprovacions offline de la UC, però la suite completa **NO s'ha executat ni a GitHub Actions ni en checkout complet en aquesta continuació**.

## Abast i pendents

Canvis propis de la PR #1188, sense tocar `main`, UC-058, les assignacions PACK/GRUP, `original/` o `codi-drive/`. Sense FTP, migracions, activacions, SMTP real, Secrets de hosting o proves d'HTTP/MySQL.

No es pot marcar la UC global com a **DESENVOLUPAMENT COMPLET** mentre no existeixi una política aprovada i implementada d'autorització de destinataris fiscals reals, el recorregut de lliurament definitiu per als avisos/document/factura, la conciliació de dependències PACK/GRUP i la validació de codi i entorn. Les proves pendents conserven estat **NO EXECUTAT**, mai PASS assumit.
