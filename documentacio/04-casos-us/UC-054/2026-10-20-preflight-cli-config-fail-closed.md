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


## Captura dels avisos de lectura INI (endurança addicional)

El bootstrap intercepta temporalment els avisos PHP per evitar que `parse_ini_file` o `require` publiquin rutes privades a stderr abans de la resposta JSON. Es restaura el gestor d'errors previ en sortir del bootstrap normal. La fixture **sintètica, sense cap secret**, `sif/tests/fixtures/uc054-malformed-runtime-secrets.ini`, activa un INI malformat. El runner ha de comprovar en aquest setè cas: exit 1, JSON redactat, `ready_to_send=false`, stderr buit i cap ruta privada en la resposta. Això no altera la configuració real ni crea un fitxer privat en cap hosting.

**Estat:** prova escrita, no donar-la per executada només per publicar-la. Versions precedents del dossier i de la PR conserven la seva validesa històrica i els seus límits.


## Evidència offline executada de la resposta redactada

**PHP 8.4.24:** s'han reproduït de manera byte-exact els blobs Git `39e97bc18bb6191c318fa94a251f1a1d8006cb71` (CLI) i `65d3079d3b4aa4ea32a7d5f0d3a9e9a78ff8fe23` (runner). `git hash-object` **2/2 PASS**, `php -l` **2/2 PASS**. El runner ha executat **7/7 PASS, exit 0** amb bootstrap de prova sintètic (autoload/carregador/config simulats), però fent servir el CLI i el runner **reals** i exactes; inclou INI malformat, comprovació d'exit 1 de cada procés fill, JSON genèric, stderr buit i canary no exposat. **No és la suite 7/7 contra `sif/config/sif.php` complet** ni una prova de cert/DB/API. Aquesta execució separa explícitament aquests límits. [Manifest JSON amb hashes i metodologia](../../05-proves-i-evidencies/UC-054/2026-10-20-bootstrap-cli-redacted-local.json).

Pendents: 7/7 contra checkout complet, altres runners PHP/Node sobre HEAD compost, MySQL/locks, HTTP/HMAC/RBAC/CSRF i AEAT TEST. Cap activació o merge.
