# UC-054 — Fallades de configuració del preflight CLI amb resposta redactada

**Data:** 20/10/2026 · **Branca:** integradora [#1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147) · **SHA observat abans del canvi:** `fa0e6e1084d2fceb163754dd09bfbd75cc960658`. Codi només en branca, **NO integrat a main** i sense desplegament.

## Defecte i resolució

La validació estricta dels tres límits de reintent, incorporada a `sif/config/sif.php`, pot rebutjar `SIF_AEAT_MAX_ATTEMPTS`, `SIF_AEAT_BASE_RETRY_SECONDS` o `SIF_AEAT_MAX_RETRY_SECONDS` quan són explícitament invàlids. `sif/scripts/preflight-aeat-worker.php` executava `require config/sif.php` **abans** del bloc `try/catch` del diagnòstic, i una configuració incorrecta podia acabar en excepció PHP no controlada, en lloc de JSON operatiu redactat i `ready_to_send=false`.

La correcció envolta amb `try/catch (Throwable)` només el bootstrap local (autoload, càrrega de secrets privats, config i `AeatPreflight::check`). Quan falla, el CLI retorna **exit 1**, `ok=false`, `ready_to_send=false`, `checks.config_ready=false`, `checks.schema_ready=false`, `alerts=['CONFIGURATION_INVALID']`, `configuration_error=AEAT_CONFIGURATION_CHECK_FAILED` i lectura de cua nul·la. Sense excepció, traça, URL, ruta privada, valor de secret ni informació de BD. La resta del diagnòstic conserva `DATABASE_OR_SCHEMA_CHECK_FAILED` per als errors de BD/esquema/lectura operativa. `sif/public/api/aeat/operations.php` ja envolta la configuració amb el seu `try/catch` i es deixa intacte.

**No canvia el worker ni el transport, ni el límit d'intents, ni els estats fiscals, ni els permisos o la política de `DEAD_LETTER`.** La fallada és abans de qualsevol connexió o SOAP. El worker de UC-009 conserva la seva ruta pròpia; no es crea una correcció competidora.

## Proves i fonts

- `sif/tests/run-uc054-config-preflight-bootstrap-no-db.php`: sis casos invàlids amb `proc_open` del **script CLI real**, config real i secret canary, comprovant absència de stderr/dades privades, exit 1 i contracte JSON. Usa `SIF_ENV=local` i un fitxer privat intencionadament inexistent. **No connecta a MySQL, no envia SOAP, no modifica fitxers.**
- `AeatWorkerPreflightScriptTest.php`: contracte reforçat sobre posició del `try`, bootstrap abans de DB i resposta redactada.
- `.github/workflows/uc054-queue-preflight.yml`: path, `php -l` i runner específic.
- **Estat de proves nou:** només les verificacions executades i registrades als SHA corresponents poden declarar-se PASS. Test amb MySQL, certificat, HTTP/HMAC/CSRF/RBAC, worker concurrent, AEAT, notificacions i hosting **NO EXECUTATS**.
- **SUPERADA PER aquesta correcció** la possibilitat d'una excepció no controlada de configuració durant el bootstrap del preflight CLI. L'històric funcional de la UC es conserva.
- **Decisió pendent sense interpretar com a aprovada:** `PROP-UC054-QUEUE-HEAD-2026-10-18-01` sobre `DEAD_LETTER` fora del capçal.
- Sense merge, FTP, DDL, flags, secrets nous, certificat, migracions, reenviament o desplegament. **NO-GO PRE/PROD.**
