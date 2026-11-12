# PAY-DEV — Preflight AEAT operatiu separat de l'auditoria de migracions

**Decisió del 12/11/2026 · integració operativa AEAT separada de la PR #1724 · cap enviament executat.**

## Problema i separació definitiva

El worker `run-aeat-worker.php` feia servir `MigrationRunner::inspect()` com a condició per a qualsevol enviament. Això barreja dues responsabilitats:
- **Auditoria històrica i de desplegament**: cada SQL registrada, hash i seed. Continua disponible a `MigrationRunner::inspect()` i a `comvive-sif-migration-drift-inspect.php`.
- **Contracte operatiu AEAT**: estructures i dades estrictament necessàries perquè el worker pugui processar amb integritat una factura. Ara està implementat a `src/Database/AeatOperationalReadinessInspector.php` i **no consulta ni `sif_schema_migration` ni `sif_seed_migration`**.

Les 85 migracions V3 i el seed continuen pendents de conciliació, però **no bloquegen automàticament el worker AEAT TEST de DEV**. La llista excepcional anterior de 87 SQL conegudes i la seva bandera `SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED` s'han retirat. No es creen bases noves i no es registra cap migració per equivalència.

## Què exigeix ara l'inspector operatiu

1. Connexió al nom d'esquema corresponent a l'entorn i sense transacció prèvia.
2. Taules fiscals i de cua necessàries en InnoDB, columnes i **tipus essencials**, claus úniques d'ordre fiscal i intent i relacions FK entre factura, registre, cua i intents AEAT.
3. Auditoria **GLOBAL** de tota la cadena amb `FiscalAuditChainVerifier` dins una transacció `REPEATABLE READ, READ ONLY`: seqüències, predecessors, hashes recalculats, payloads congelats, vinculació de factures i tail del singleton. Cal `PASS` complet amb 0 errors; si la cadena és buida només es permet inactivitat real sense cap element a la cua.
4. A la capa de worker i preflight es mantenen validacions del certificat i esquemes XML, mTLS i endpoint de TEST, tipus fiscal F3 absent, ordre de cua, idempotència, claim token i intent registrat abans de la crida SOAP, custòdia d'evidències i política conservadora davant respostes incertes.

**No exigim estat o triggers UC010 a l'inspector AEAT** perquè no formen part de l'enviament d'una factura existent. La seva instal·lació i la declaració responsable continuen sent tasques separades obligatòries per completar la conformitat global del SIF.

## Política per entorns

| Entorn | Inspector AEAT propi | Auditoria global de migracions addicional | Enviament |
| --- | --- | --- | --- |
| DEV / AEAT TEST | OBLIGATORI | No requerida per al worker | Desactivat fins a bandera explícita |
| TEST local | OBLIGATORI | No requerida | Segons config segura del test |
| PRE / AEAT TEST | OBLIGATORI | Continua OBLIGATÒRIA temporalment | No canvia |
| Producció | OBLIGATORI | Continua OBLIGATÒRIA temporalment | Requereix també `AeatReleaseGate` |

No s'elimina el control d'històric a PRE/PROD amb aquest canvi: és una decisió independent que requerirà proves d'integració i acceptació explícita. **La via DEV sí que deixa de consultar aquell historial.**

## Com provar-ho a PAY-DEV sense enviar a AEAT

1. Validar les fonts PHP amb `php -l` i els tests offline `sif/tests/run-aeat-operational-schema-no-db.php` i `sif/tests/run-aeat-operational-boundary-no-db.php`, a més dels tests de worker UC009/UC054. Els tests encara no estan acreditats com a executats en Comvive.
2. Desplegar coherentment la part de codi revisada a PAY-DEV, sense executar `run-migrations.php`, seed, DDL ni triggers; el manifest del worker **no inclou** les dues SQL noves de reparació de UC010/UC090. La integració del codi és independent de les SQL correctives de la PR #1724.
3. Mantenir `SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED=0`. L'execució directa de `run-aeat-worker.php --send-test` des de DEV també queda bloquejada si aquesta bandera no és exactament `1`.
4. Des de Comvive, executar `scripts/comvive-postpayment-aeat-readiness.php` sense arguments i consultar per FTP `htdocs/private/logs/postpayment-aeat-readiness-last.json` i `htdocs/private/logs/aeat-preflight-last.json`. El preflight **no envia** res.
5. El resultat positiu específic serà `AEAT_OPERATIONAL_READY_NO_SEND`, `checks.aeat_operational_ready=true`, `checks.schema_ready=false` i `migration_audit_checked=false`. `schema_ready=false` significa que la **auditoria històrica no s'ha executat** en aquesta via; no indica un error de contracte AEAT. Si la cadena o algun contracte falla, `AEAT_OPERATIONAL_AUDIT_FAILED` i **NO-GO**.
6. Després d'examinar aquest resultat, de verificar la cua i d'una aprovació de prova explícita, es podria armar temporalment `SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED=1` i executar `scripts/comvive-postpayment-aeat-test.php`. **No s'ha fet encara.** Revisar intents, evidències i cua al final, i tornar la bandera a 0.

## Estat pendent i límits

- Auditoria global de migracions i seed **no resolta**; falta registrar únicament execucions reals i verificar els efectes.
- Els 16 triggers UC010 continuen absents a DEV i s'han de reparar en un procés independent.
- L'ampliació UC087 de `NIF_CIF` està preparada però no executada.
- **Cap BD nova**, cap dades fiscals tocades, cap DDL, cap API externa contactada, cap `root`, cap enviament i cap fusió a `main`.
- **Cap test PHP ni preflight real de la nova implementació acreditats encara**: la via segueix en revisió. No confondre proves de font amb un enviament AEAT acceptat.

## Traçabilitat

Succeeix la proposta provisional de `PAY-DEV-AEAT-WORKER-KNOWN-DRIFT-TEST-2026-11-12.md`, que queda retirada de la branca per evitar executar una arquitectura obsoleta; la nova solució **no** depèn d'una llista de 87 SQL. Les evidències V3/V4/V5 de lectura continuen versionades sense alteració.
