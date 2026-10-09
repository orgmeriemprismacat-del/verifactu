# UC-009 — Evidència local del preflight CLI fail-closed

Data: 2026-10-09. PR [#302](https://github.com/orgmeriemprismacat-del/verifactu/pull/302).

## Abast de l'assaig

S'ha verificat la còpia **exacta** de `sif/scripts/preflight-aeat-worker.php` de la branca #302, comparant el `git hash-object` amb el SHA del blob GitHub `e90824edf6c8d5787c58956077bd8858fcf97ae1`. També s'ha verificat la còpia exacta del test `sif/tests/Integration/AeatWorkerPreflightScriptTest.php`, SHA `228dc89ebdbe580f061924e2aa32008432904d16`.

Resultats locals observats amb PHP CLI:
- `php -l` del preflight i del seu test: **2/2 correctes**.
- Execució real del mètode `testPreflightReportsReadinessMetricsAndAlertsWithoutSending()` amb una implementació compatible de `Assert` per evitar la resta de dependències del repo: **21 comprovacions PASS**.
- Execució real del fitxer preflight original contra dobles de `ConnectionFactory`, `MigrationRunner`, `AeatPreflight`, `FiscalQueueMetricsRepository`, `InvoiceTypeCoverageAuditService` i una `PDO` inerta, en cinc escenaris (cap servidor, cap certificat, cap socket, cap SOAP):

| Escenari | Exit | `ready_to_send` | `schema_ready` | Resultat |
| --- | ---: | --- | --- | --- |
| `ALL_READY` | 0 | true | true | PASS, 6 assercions |
| `SCHEMA_MISSING` | 1 | false | false | PASS, 7 assercions; alerta `SCHEMA_NOT_READY`; cap consulta de mètriques |
| `F3_PRESENT` | 1 | false | true | PASS, 7 assercions; alerta F3 |
| `AEAT_NOT_READY` | 1 | false | true | PASS, 6 assercions |
| `DB_ERROR` | 1 | false | false | PASS, 7 assercions; error genèric i sense filtrar `SENSITIVE_ROOT_PWD` |

**Total:** cinc escenaris PASS / 33 assercions de control dinàmic; 21 assercions del contracte estàtic del test real.

## Canvis implementats a #302

1. `ready_to_send` comença en `false` i només pot esdevenir `true` quan `ok` és `true`.
2. `MigrationRunner::inspect()` revisa l'esquema complet en lectura **abans** de calcular mètriques i abast F3. No executa `migrate()`.
3. Si falten migracions/columnes, l'alerta és `SCHEMA_NOT_READY`, `schema_ready=false`, `ready_to_send=false`.
4. El diagnòstic no revela `Throwable::getMessage()`, SQL ni secrets en cas de fallada.

## Límits i gate següent

Aquesta és una **prova local de contracte i control de flux amb mocks**, no una prova d'integració MySQL real, ni certificació AEAT TEST, ni preproducció. Les GitHub Actions continuen fallant abans d'executar passos, de manera que la CI no valida encara la branca.

Cal comprovar més endavant `MigrationRunner::inspect()` contra MySQL 8 aïllat, executar la suite focalitzada completa i verificar els permisos del diagnòstic. Aquesta PR només canvia un **CLI sense enviar registres**, no toca el worker, la cua ni les API productives.

Estat: **SINTAXI VERIFICADA + PROVA HERMÈTICA PASS**, **INTEGRACIÓ MYSQL PENDENT**, **AEAT PROD NO-GO**.
