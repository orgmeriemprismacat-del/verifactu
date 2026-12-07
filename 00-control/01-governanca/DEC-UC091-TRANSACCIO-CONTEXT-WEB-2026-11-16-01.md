# DEC-UC091-TRANSACCIO-CONTEXT-WEB-2026-11-16-01

**Data i estat:** 16/11/2026; **ACORDADA expressament per la responsable** en demanar corregir la causa del MySQL 1142 i integrar el canvi.  
**Abast:** WEB GRUP, UC-118/UC-091, gestor `ConnexioBBDDSTMT`. Cap canvi fiscal, de tarifes, d'autenticació, Redsys, SMTP ni UC-107.

## Problema i causa

`POST /ajax/enviaDades_DescompteGrup.php`, traça `7779618c4de8`, retorna 503 amb `UC118_GROUP_SQL_FAILURE stage=UC091_STAGE errno=1142 sqlstate=42000`. La preparació de `Uc091GroupTierQuoteReader.php:39` consulta `performance_schema.events_transactions_current`, que el compte WEB_ENV_USER ordinari no pot llegir. Aquesta restricció és independent dels permisos legítims sobre les taules de `web_dev`.

## Regla acordada

1. No exigir **root** ni cap `GRANT` a `performance_schema`. S'abandona l'alternativa inicial d'ampliar permisos. No afegir `ENV`; `WEB_RUNTIME_SECRETS_LOADED` és un indicador intern posat pel carregador.
2. Mantenir `SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ`, `beginTransaction()` i un sol `commitTransaction()` o `rollbackTransaction()` dins del writer GRUP. Passar **el mateix objecte gestor** a `Uc091GroupTierQuoteReader` i `Uc091GroupTierQuoteJournal` mitjançant els adaptadors UC-118/091.
3. `ConnexioBBDDSTMT::assertActiveGroupTransaction()` exigeix un `beginTransaction()` no tancat, identitat exacta del `mysqli` i del `thread_id`, i `@@SESSION.transaction_isolation=REPEATABLE-READ`. La variable de sessió sola **no prova** activitat; per això és obligatori el control del cicle de vida PHP.
4. Sense propietari vàlid, connexió canviada, transacció tancada o RR incorrecte, fallar tancat; conservar consentiment GET→POST, HMAC, oferta immutable, `FOR SHARE` / `FOR UPDATE`, idempotència, `IDPAG`, `UC107` i no SMTP pre-COMMIT.
5. Preservar la resposta diferenciada `UC107_GROUP_PENDING_RECONCILIATION` per rebuts previs amb estat no terminal. No autoritzar reintents de POST en casos dubtosos.

## Alternatives i garanties

**Descartades:** lectura privilegiada `performance_schema`; eliminar tots els controls transaccionals; donar per activa una transacció només per `@@autocommit` o `@@SESSION.transaction_isolation`; rescatar automàticament rebuts UC107 pendents. El control de l'estat actiu és local al gestor; tots els COMMIT/ROLLBACK/reconnexions del writer han de passar-hi per no deixar el flag desincronitzat.

**Traçabilitat:** PR #1855, `web/app/ConnexioBBDD_PreparedStatment.php`, `web/app/DescompteGrup.php`, `web/app/inc/Uc091GroupTier{QuoteReader,QuoteJournal,EnrollmentBridge}.php`, `web/app/inc/Uc118Uc091GroupHandoff.php`, endpoint AJAX, proves `web/tests/uc091_managed_web_transaction_no_db.php` i regressions UC091/118. [Runbook](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-GRUP-503-2026-11-14.md).

**Estat independent:** decisió aprovada, codi redactat i 27 comprovacions estàtiques passades; PHP natiu, MySQL8/WEB-DEV, HTTP, FTP, SMTP i E2E **pendents**. Integració a `main` només després de confirmar el merge SHA; no equival a desplegament físic a Comvive.
