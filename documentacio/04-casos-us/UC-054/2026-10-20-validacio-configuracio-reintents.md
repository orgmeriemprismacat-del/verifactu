# UC-054 — Configuració de reintents fail-closed

**Data:** 20/10/2026. **Baseline contrastat:** main `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, candidata #1147 abans de la correcció `7498361a354fbd8b09feeaee946158e41cd9c31c`. **Canvi de desenvolupament en branca, pendent de merge i verificació integral.**

## Defecte i regla

A `sif/config/sif.php`, el patró històric `(int) (getenv('SIF_AEAT_MAX_ATTEMPTS') ?: 3)` tractava un valor explícit `0` com una absència i aplicava `3`. Els camps `SIF_AEAT_BASE_RETRY_SECONDS` i `SIF_AEAT_MAX_RETRY_SECONDS` presentaven la mateixa conversió silenciosa. Això podia fer divergir la configuració declarada i la política d'enviament, malgrat el preflight estricte UC-054 dels llindars 1/100/900.

**Regla implementada en la configuració comuna worker/CLI/API:** si falta la variable, usar el valor per defecte conegut (3, 60, 3600); si està definida, exigir un enter decimal estrictament positiu dins del rang PHP. Un valor buit, zero, negatiu, decimal, no numèric o desbordat provoca excepció genèrica *abans de qualsevol accés a BD o transport*. Permetre zeros inicials vàlids, sense convertir-los a octal. Exigir `max_retry_seconds >= base_retry_seconds`, com ja fa `FiscalQueueProcessor`.

La validació és de **configuració local**, no canvia `SerialWorker`, `FiscalQueueProcessor`, el nombre d'intents persistits, els estats fiscals, els llindars de DEAD_LETTER ni el control de flux. No autoritza cap nou reintent ni envio. La proposta `PROP-UC054-QUEUE-HEAD-2026-10-18-01` continua **PENDENT DE RATIFICACIÓ**, independent d'aquest sanejament.

## Dependències, proves i límits

- Fitxer de codi: `sif/config/sif.php`; consumidors existents: `sif/scripts/run-aeat-worker.php`, `sif/scripts/preflight-aeat-worker.php` i `sif/public/api/aeat/operations.php`, tots carreguen aquest fitxer; no hi ha una segona política alternativa.
- Regressió nova `sif/tests/run-uc054-retry-config-no-db.php`: 16 casos per valors absents, explícits vàlids/invalids, overflow i intervals invertits; prova el carregador real amb `SIF_ENV=local` i ruta de secrets intencionadament inexistent. No obre connexions, ni fa peticions, ni escriu fitxers.
- Workflow existent `.github/workflows/uc054-queue-preflight.yml`: inclou path, lint i execució del runner. Els altres contractes UC-054/UC-009 no es reemplacen.
- El manifest PAY de #1147 ja inclou `config/sif.php` i la política UC-054: el canvi no crea una classe runtime ni altera el nombre d'entrades.
- **Proves executades:** no atribuir PASS al test nou fins que s'executi sobre els seus blobs exactes. Les proves anteriors de 83/83 PASS són evidència independent i del HEAD anterior.
- **Pendent:** execució completa sobre HEAD compost, tests MySQL/concurrència, HTTP/rols, host, AEAT TEST, SMTP, release i E2E. Actions amb `steps=[]` no acredita tests.
- Sense merge, DDL, migració, secrets, flags, FTP, SOAP o desplegament. **NO-GO PRE/PROD**.

**SUPERADA PER aquesta nota** l'acceptació implícita de `SIF_AEAT_MAX_ATTEMPTS=0` com a configuració per defecte; no es modifica l'històric.


**Addenda de retorn de diagnòstic del CLI (20/10/2026):** la validació d'intents i reintents anterior pot llançar una excepció durant la càrrega de `config/sif.php`. Aquesta fallada ha de retornar un JSON de preflight redactat; veure [contracte de bootstrap fail-closed](2026-10-20-preflight-cli-config-fail-closed.md). És un canvi de presentació d'errors, no una relaxació de la validació ni un permís d'enviament.
