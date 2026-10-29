# UC-054 — Conciliació final: configuració AEAT amb una sola font de veritat (20/10/2026)

**Arbre revisat:** PR [#1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147) `835a01e6b865db4ef6f64711a0575710f01710ee` (OPEN/DRAFT, no fusionada); main `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Aquesta nota complementa la [regla central de reintents](2026-10-20-validacio-configuracio-reintents.md); no aprova la proposta `PROP-UC054-QUEUE-HEAD-2026-10-18-01`.

## Decisió de consolidació tècnica

En la mateixa branca hi havia una protecció addicional desenvolupada a `AeatQueueOperationalAlerts::configuredWorkerLimitsValid` i a `AeatPreflight::check`. Un altre front va implementar després un parser estricte a `sif/config/sif.php` i el runner `run-uc054-retry-config-no-db.php`. La segona implementació és l'**única font de veritat del runtime vigent**: valida zero explícit, buit, negatiu, decimal, overflow i backoff invertit mentre carrega el config, **abans de connexió, worker o transport**. Per preservar la coherència, un commit posterior ha revertit selectivament el helper del preflight i la prova duplicada, sense cap force-push, merge ni modificació de l'altre front. El guard històric es conserva en els commits i dossiers amb `SUPERADA PER`.

La peça nova que es conserva de l'auditoria és el **contracte de font** a `sif/tests/Integration/AeatWorkerPreflightScriptTest.php`: el worker ha de verificar prerequisits abans de crear `SoapTransport`, i `sif/config/sif.php` no pot retornar al fallback silenciós. El workflow UC-054 conserva la suite pròpia i el runner real de configuració del front integrador.

## Executat i no executat

Amb PHP 8.4.24 i sense xarxa, BD o dades reals:

- **PASS 9/9**: regressió `run-uc054-attempt-budget-gap-no-db.php` sobre el blob exacte `AeatQueueOperationalAlerts.php@8e2e91957c0331562014dbe771dcd1f8f1352c86`, `git hash-object` verificat.
- **PASS 16/16 (abast parcial)**: escenaris de la funció de parseig extreta *byte a byte* de `config/sif.php@ae3d16d0f5bc04b4183c2995b427e7efa8118896`, fingerprint FNV-1a 32 `99ba837a` (618 bytes), amb control de backoff. **No equival a executar el carregador sencer**, ni el runner versionat de 16 casos.
- **PASS 2/2**: `php -l` dels fitxers exactes de la política i del runner d'intents.
- **CODIFICAT / NO EXECUTAT:** runner complet `sif/tests/run-uc054-retry-config-no-db.php` sobre `sif/config/sif.php`; contracte PHP CLI/worker sobre checkout íntegre; MySQL/locks, AEAT TEST, HTTP autenticat, SMTP i hosting.

Les [evidències d'aquest tall](../../05-proves-i-evidencies/UC-054/2026-10-20-postreconciliacio-parser-unic.json) separen el parser extret del carregador complet. Els 19 PASS del guard ja retirat són històrics, **no PASS del codi vigent**. Els PASS d'altres SHA no es reciclen com a CI validada.

## Dependències i límits

El manifest PAY de #1147 continua declarant `config/sif.php` i `src/Service/AeatQueueOperationalAlerts.php`; cap fitxer nou d'aplicació és necessari per al gate. El panell i bridge AEAT conserven **503** i necessiten el front UI/rols; `FiscalQueueProcessor::recoverStaleLocks` amb rellotge PHP/MySQL és del front UC-077/#922; la classificació fiscal de `DEAD_LETTER` darrere el capçal continua pendent de ratificació. El worker no s'ha modificat, no s'ha fet segon SOAP i no s'ha creat cap reintent automàtic.

**Estat:** desenvolupament candidat en #1147 amb una única política central; proves parcials offline; **no integrat a main, no verificat al hosting i no desplegat**. **NO-GO PRE/PROD**, cap FTP, DDL, flags, certificat, secrets, enviament AEAT ni merge.
