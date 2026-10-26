# UC-054 — Gate dels paràmetres explícits del worker AEAT (20/10/2026)

> **SUPERADA PER la consolidació a #1147@2284616b149b5d39158bc9c4eb7bab12f6e55dbd:** la validació autoritativa dels tres paràmetres de reintent s'ha implementat a `sif/config/sif.php` amb `$positiveAeatRetrySetting` i el runner `run-uc054-retry-config-no-db.php`. Per evitar dues polítiques de parseig, el guard auxiliar `aeat_worker_limits_valid`, el mètode `configuredWorkerLimitsValid` i el runner `run-uc054-worker-config-no-db.php` s'han retirat del **codi candidat actual** en una reversió selectiva sense reescriure l'històric. La nota següent documenta només la fotografia anterior; **no descriu el codi executable vigent de la PR**.

**Estat de lliurament:** desenvolupat a la candidata [PR #1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147), **no integrat a main**. Base de la candidata revisada: `13bf9b02fce19aa467d36ea47db3c90f9c550ae0`. Main consultat: `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Aquesta correcció no adopta ni supera la proposta `PROP-UC054-QUEUE-HEAD-2026-10-18-01` sobre DEAD_LETTER fora del capçal: **continua pendent de ratificació**.

## Defecte i conseqüència

`sif/config/sif.php` construeix els tres límits AEAT com `(int)(getenv('SIF_AEAT_…') ?: default)`. En PHP la cadena explícita `'0'` és falsy, i per tant `SIF_AEAT_MAX_ATTEMPTS=0` es converteix silenciosament en `max_attempts=3`. El mateix patró afecta `SIF_AEAT_BASE_RETRY_SECONDS` (60 per defecte) i `SIF_AEAT_MAX_RETRY_SECONDS` (3600 per defecte). Un valor negatiu o decimal també es podria convertir en un nombre no previst.

Com que `run-aeat-worker.php` utilitza `AeatPreflight::check()` per decidir si pot construir `SoapTransport`, la correcció segura és **un check requerit dins d'aquest mateix preflight**, no una segona ruta de claim o un canvi del codi fiscal.

## Implementació acotada

- `sif/src/Service/AeatQueueOperationalAlerts.php::configuredWorkerLimitsValid`: revisa el **valor explícit cru** de cadascuna de les tres variables d'entorn contra el valor efectiu del config, el tipus enter positiu i `max_retry_seconds >= base_retry_seconds`. Reutilitza `positiveThreshold` per rebutjar zero explícit, buit, decimal, negatiu i overflow; si la variable és absent, accepta els valors per defecte o valors injectats vàlids.
- `sif/src/Service/AeatPreflight.php::check`: incorpora `aeat_worker_limits_valid` al conjunt de checks **requerits**. El resultat és només un booleà: no exposa secrets, contingut d'INI, contrasenyes o certificats.
- `sif/scripts/run-aeat-worker.php`: **sense canvis**. La comprovació `$preflight['ready']` ja impedeix construir `SoapTransport` quan falla un check requerit. També afecta el diagnòstic read-only de `sif/scripts/preflight-aeat-worker.php` i l'acció `preflight` de `sif/public/api/aeat/operations.php`, que ja comparteixen `AeatPreflight`.
- `sif/config/sif.php`: **sense canvis**. No endureix globalment totes les rutes econòmiques que carreguen aquesta configuració compartida, ni trenca processos que no envien AEAT. La lectura implícita de `'0'` es detecta i bloqueja als accessos de worker que fan el preflight.

**Límit explícit:** la validació del valor cru queda garantida als **entrypoints que utilitzen `AeatPreflight`**. La creació programàtica directa de `SerialWorker` que no executi preflight és una dependència d'UC-009/UC-077, no s'ha modificat el processador ni el transport en aquesta UC. Només un entorn provat pot acreditar la configuració efectiva de hosting.

## Tests i evidència

- Nou runner pur `sif/tests/run-uc054-worker-config-no-db.php`: **19/19 PASS** PHP 8.4.24 amb les dues fonts Git byte-exact; valors per defecte, zeros explícits, decimals, negatius, overflow, retards iguals, retards invertits i discrepància entre env i config. Restaura les variables d'entorn després de cada execució.
- Regressió anterior `run-uc054-attempt-budget-gap-no-db.php`: **9/9 PASS** sobre la nova política byte-exact. Total de tests locals executats sobre el nou blob: **28/28 PASS**; PHP lint dels quatre fitxers materialitzats: **4/4 PASS**. Vegeu [evidència del tall](../../05-proves-i-evidencies/UC-054/2026-10-20-worker-config-guard-offline.json).
- `sif/tests/Unit/AeatPreflightTest.php`: test d'integració de checks locals escrit, **NO EXECUTAT** sobre checkout complet. `AeatWorkerPreflightScriptTest.php`: contracte de font reforçat, inclosa la seqüència preflight → guard → transport, verificat estàticament sobre blobs Git però **NO EXECUTAT** amb el runner PHP complet. Workflow `.github/workflows/uc054-queue-preflight.yml` actualitzat amb el test pur i lint.
- Els **83/83 PASS** de la passada anterior continuen atribuïts al seu SHA antic; no es presenten com 83 tests reexecutats sobre aquesta versió. No hi ha MySQL, HTTP, API autenticada, concurrència, SOAP, certificat, AEAT TEST/PROD ni SMTP en aquest lot.

## Històric i dependències

Aquesta addenda **SUPERa PARCIALMENT** l'afirmació anterior segons la qual "tots els valors invàlids de `max_attempts` fallen tancat": abans un zero explícit desapareixia a `sif.php`. Ara els entrypoints que passen per `AeatPreflight` ho rebutgen. Es conserven els documents i SHA anteriors com a fotografia històrica.

La resolució fiscal de `REVIEW`, `DEAD_LETTER` i HOLD no canvia. `FiscalQueueProcessor::recoverStaleLocks` amb rellotge PHP continua assignat a UC-077/#922. La interfície i el bridge d'intranet segueixen en **HTTP 503**, sota #975/#995/#1147. La decisió sobre DEAD_LETTER no situat al capçal queda **PENDENT DE RATIFICACIÓ**.

**Estat:** DOCUMENTAT i CODIFICAT en branca; PROVAT només subconjunt offline declarat; VERIFICACIÓ D'ENTORN NO; DESPLEGAMENT NO; **NO-GO PRE/PROD**. Cap merge, FTP, DDL, flags, migració, SOAP ni accés a secrets.

## Conciliació amb l'últim HEAD del front integrador

Abans de publicar, #1147 ha avançat de `13bf9b02fce19aa467d36ea47db3c90f9c550ae0` a `409e07fe0da80ddd32d59bf188e0ad404a0497a1` (set commits i tres rutes UC-009: manifest de procedència, revalidació de main i checker de release). **Cap ruta solapa els deu fitxers d'aquesta correcció UC-054.** El lot de codi/documentació s'aplica per SHA de blob damunt d'aquest nou HEAD, preservant explícitament els canvis d'UC-009; no és un merge ni una restauració de la integradora anterior.
