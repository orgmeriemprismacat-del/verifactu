# EXEC-AEAT-OPERATIONAL-READINESS-2026-11-12-04

**Data:** 12/11/2026. **Estat:** AUTORITZADA PREPARACIÓ DEL CODI / NO-GO DESPLEGAMENT O ENVIAMENT SENSE PROVES.

## Decisió

La responsable vol poder executar el worker AEAT sense haver de resoldre prèviament les **85 migracions de l'històric de SIF** ni crear noves bases de dades. En lloc de relaxar `MigrationRunner::inspect()` o mantenir una llista excepcional de migracions, es crea un inspector independent: `AeatOperationalReadinessInspector`.

La responsabilitat de `MigrationRunner::inspect()` és auditar **migracions, hashes, seed i esquema global**. La responsabilitat de `AeatOperationalReadinessInspector` és validar **la integritat del contracte que realment consumeix el worker AEAT**: tipus, claus, relacions, cadena fiscal completa i consistència dels estats operatius. La implementació no consulta les taules de registre de migracions i no exigeix UC010 per validar factures ja emeses.

Aquesta separació no canvia `SerialWorker`, `FiscalQueueProcessor`, `SoapTransport`, el certificat/endpoint, la cua, la idempotència, el registre d'intents pre-SOAP, la custòdia d'evidències ni el `REVIEW` en resultats incerts.

## Compatibilitat i límits

- **DEV/AEAT TEST:** el worker i el preflight utilitzen `AeatOperationalReadinessInspector`. No criden `MigrationRunner::inspect()` ni fan whitelist de les 85/87 SQL. Sense crear BD.
- **PRE/PROD:** es conserva temporalment com a **segon control** l'auditoria global històrica, fins que es revisi separadament la política de desplegament. Producció continua exigint `AeatReleaseGate`.
- Un preflight DEV preparat s'identifica `AEAT_OPERATIONAL_READY_NO_SEND`; no declara `schema_ready=true` ni `migration_audit_checked=true`.
- Cap enviament a DEV sense el flag independent `SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED=1`, comprovat també al CLI canònic.
- **Pendent:** PHP lint, regressions PHP, preflight de lectura a Comvive i validació de cadena. Cap flag, DDL, seed, root, canvi de dades, enviament SOAP o merge executat en aquest canvi.
- Les migracions de DEV pendents i els 16 triggers UC010 es continuen resolent amb el seu procediment separat. L'AEAT operatiu no certifica la conformitat completa del SIF.

**Documentació vigent:** `documentacio/07-operacio-i-desplegaments/PAY-DEV-AEAT-OPERATIONAL-READINESS-2026-11-12.md`.

**Decisió anterior superada:** `EXEC-AEAT-DEV-KNOWN-DRIFT-TEST-2026-11-12-03` (llista de 87 fonts; no desplegada), conservada només per traçabilitat.
