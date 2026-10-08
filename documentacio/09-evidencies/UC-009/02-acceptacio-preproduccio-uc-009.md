# UC-009 · Protocol d'acceptació de preproducció

**Data de preparació:** 2026-10-08  
**Objectiu:** obtenir l'evidència necessària per passar de `IMPLEMENTAT / PRE PENDENT` a `ACCEPTAT EN PREPRODUCCIÓ` sense obrir producció.

> No copiar en aquest document contrasenyes, secrets HMAC, certificat P12/PFX, XML complets amb dades personals ni paths sensibles que no siguin necessaris.

## 1. Prerequisit CI

Abans d'acceptació formal del tall:
- [ ] GitHub Actions torna a assignar runner;
- [ ] `UC-009 AEAT audit` executa passos reals i acaba SUCCESS;
- [ ] `SIF PHP MySQL tests` acaba SUCCESS;
- [ ] `SIF checks` acaba SUCCESS;
- [ ] el run inclou `AeatReleaseGateTest`;
- [ ] passa `testWorkerPersistsConfiguredAeatTargetEnvironmentOnSubmissionAttempt`;
- [ ] passa `testProductionEvidenceRequiresReleaseIdMatchWithAttemptLedger`;
- [ ] passa `testRuntimeEnvironmentTemplatesContainRequiredAeatIdentityAndCanonicalEndpoints`.

**Evidència:** URL/ID dels runs + SHA exacte del HEAD.

## 2. Desplegament SIF PRE

- [ ] backup/config snapshot abans de canvis;
- [ ] codi desplegat correspon al SHA aprovat;
- [ ] executar migracions SIF pendents;
- [ ] `2026_10_08_000001_add_aeat_attempt_release_id.sql` aplicada;
- [ ] ledger `sif_schema_migration` coherent;
- [ ] cap migració versionada alterada després d'aplicar-se.

Comprovació obligatòria:

```text
php sif/scripts/preflight-aeat-worker.php
```

Esperat:
- `schema.ready=true`;
- cap `SIF_SCHEMA_NOT_READY`;
- `ready_to_send=true` només si configuració, BD, schema, abast F3 i alertes operatives donen GO final;
- cap error de connexió DB.

**Evidència a conservar:** timestamp UTC, SHA de release, sortida JSON redactada i resultat del preflight.

## 3. Configuració AEAT TEST

En PRE:
- [ ] `SIF_ENV=preproduction`;
- [ ] `SIF_AEAT_MODE=test`;
- [ ] endpoint exactament `SoapTransport::TEST_ENDPOINT`;
- [ ] `SIF_ISSUER_NIF` i `SIF_ISSUER_NAME` configurats;
- [ ] productor SIF configurat;
- [ ] system name/id/version/installation id configurats;
- [ ] certificat fora de repo/webroot;
- [ ] directori d'evidència fora de repo/webroot;
- [ ] certificat i evidence root no són symlink;
- [ ] permisos filesystem sense accés per `others`;
- [ ] preflight retorna `certificate_usable=true`;
- [ ] preflight retorna `evidence_directory_private=true`.

**No conservar:** password del certificat ni contingut P12/PFX.

## 4. Panell intranet i menú

Executar primer:

```text
php codi-drive/intranet-actual/preflight-sif-registres-aeat-menu.php
```

Després:
- [ ] identificar el pare Facturació real;
- [ ] alta idempotent de `/sif-registres-aeat.php`;
- [ ] `SIF_AEAT_READ_ROLES` coherent a intranet i SIF;
- [ ] `SIF_AEAT_RECONCILE_ROLES` restringit;
- [ ] usuari sense READ → HTTP 403 abans de renderitzar;
- [ ] usuari READ → pot consultar però no veu accions de conciliació;
- [ ] usuari READ+RECONCILE → pot veure accions només quan la capability backend és true.

**Evidència:** captura/registre dels tres perfils sense dades personals innecessàries.

## 5. Contracte del panell

Validar a PRE:
- [ ] summary;
- [ ] list sense filtre;
- [ ] list amb STATUS;
- [ ] detail;
- [ ] intents;
- [ ] cada intent mostra `ENVIRONMENT`;
- [ ] en TEST, `ENVIRONMENT=preproduction` i `RELEASE_ID` buit;
- [ ] el panell no exposa `RELEASE_GATE_FILE`, XML ni àncores privades;
- [ ] incidències;
- [ ] preflight;
- [ ] preflight mostra `schema_ready=true`;
- [ ] preflight mostra `declared_invoice_scope_valid=true`;
- [ ] checks no aplicables a TEST es mostren com `N/A`, no com `REJECTED`;
- [ ] cap `PAYLOAD_JSON`, XML fiscal, secret HMAC o path privat al browser;
- [ ] SENT i ESTAT_AEAT es mostren separadament;
- [ ] assets/AJAX same-origin;
- [ ] cap crida accidental a producció.

## 6. Cas REVIEW amb resultat terminal ja persistent

Preparar un cas controlat i no productiu:
- [ ] queue en `REVIEW`;
- [ ] intent terminal conserva `ENVIRONMENT=preproduction` i `RELEASE_ID=NULL`;
- [ ] `EVIDENCE_ID`, `EVIDENCE_RESPONSE_SHA256` i HTTP 200 estan ancorats abans de conciliar;
- [ ] `RESPONSE_JSON` conté el mateix evidence id/hash/HTTP;
- [ ] últim attempt terminal compatible;
- [ ] usuari READ+RECONCILE;
- [ ] executar `reconcile`;
- [ ] no hi ha segon SOAP;
- [ ] queue passa al resultat esperat;
- [ ] incidència es resol;
- [ ] `operational_event` conserva actor i `ACTOR_ROLE`.

**Evidència mínima:** queue_id, attempt_uuid, estat abans/després, reason code, timestamp UTC.

## 7. Cas UNCERTAIN amb evidència privada

Preparar un cas controlat amb:
- `STATUS=UNCERTAIN`;
- `EVIDENCE_ID` estructurat;
- request/response íntegres;
- resposta HTTP 200 ancorada;
- request hash coincident amb snapshot immutable.

Validacions:
- [ ] mismatch attempt/factura/ordre → 409;
- [ ] mismatch ENVIRONMENT → 409;
- [ ] `ENDPOINT_CODE != AEAT_WORKER` → 409;
- [ ] mismatch endpoint/mode → 409;
- [ ] TEST amb release id no nul → 409;
- [ ] hash resposta bundle ≠ DB → 409;
- [ ] HTTP ≠ 200 → 409;
- [ ] evidència correcta → `REVIEW → SENT` sense segon SOAP.

En PRE:
- `ENVIRONMENT=preproduction`;
- `RELEASE_ID IS NULL`.

**Evidència:** IDs i hashes; no adjuntar XML complet si conté dades personals.

## 8. Enviament real AEAT TEST

Amb un únic registre controlat i aprovat:

```text
php sif/scripts/run-aeat-worker.php --send-test
```

Abans:
- [ ] preflight verd;
- [ ] head de cua conegut;
- [ ] cap REVIEW anterior bloquejant;
- [ ] registre dins l'abast declarat (sense F3 si continua vigent la decisió actual).
- [ ] confirmar que, si es força una BD amb F3, el worker bloqueja abans de `SerialWorker` i no hi ha xarxa.

Després:
- [ ] s'ha creat `aeat_submission_attempt` abans de xarxa;
- [ ] `ENVIRONMENT=preproduction`;
- [ ] `RELEASE_ID IS NULL`;
- [ ] `EVIDENCE_ID` present;
- [ ] `REQUEST_HASH` present;
- [ ] `EVIDENCE_RESPONSE_SHA256` i HTTP ancorats quan hi ha resposta;
- [ ] estat AEAT validat per `ResponseParser`;
- [ ] CSV conservat si AEAT el retorna;
- [ ] no hi ha duplicat ni segon enviament;
- [ ] bundle privat existeix i és coherent amb el ledger.

## 9. Prova de recuperació

Simular de forma controlada un `PROCESSING` stale:
- [ ] si l'últim attempt és STARTED → passa a UNCERTAIN conservant `EVIDENCE_ID`;
- [ ] queue → REVIEW;
- [ ] es crea/reutilitza incidència `AEAT_STALE_PROCESSING`;
- [ ] el worker retorna `HEAD_REQUIRES_REVIEW`;
- [ ] no s'invoca transport.

## 10. Expedient d'evidència a conservar

Per cada prova, conservar com a mínim:

| Camp | Valor |
| --- | --- |
| Data/hora UTC | |
| Entorn | preproduction |
| SHA Git | |
| SIF version | |
| queue_id | |
| UUID_FACTURA | redactar si cal |
| FISCAL_ORDER | |
| attempt_uuid | |
| ENVIRONMENT | preproduction |
| RELEASE_ID | NULL |
| EVIDENCE_ID | |
| REQUEST_HASH | |
| RESPONSE_SHA256 DB | |
| HTTP status | |
| estat attempt final | |
| estat queue final | |
| ESTAT_AEAT final | |
| CSV / response code | si existeix |
| incidència / reason code | |
| actor/rol | per conciliacions |
| run/preflight relacionat | |

## 11. Criteri GO / NO-GO

### ACCEPTAT EN PREPRODUCCIÓ

Només si:
- CI del HEAD executat i verd;
- schema gate verd;
- certificat/evidence store vàlids;
- rols i menú verificats;
- panell validat;
- REVIEW i UNCERTAIN provats;
- enviament real AEAT TEST acreditat;
- evidència custodiada.

### NO-GO

Qualsevol:
- CI no executat;
- schema/migracions incoherents;
- certificat/evidence no vàlids;
- mismatch de ledger/evidence;
- reintent cec possible;
- segon SOAP durant reconciliació;
- dubte sobre recepció remota sense REVIEW;
- dada fiscal fora d'abast;
- secrets exposats.

## 12. Producció

L'acceptació PRE **no autoritza PROD**.

Per PROD cal un expedient separat amb:
- `SIF_ENV=production`;
- `SIF_AEAT_MODE=production`;
- release gate privat aprovat;
- `SIF_AEAT_PRODUCTION_ENABLED=1`;
- `RELEASE_ID` persistit al ledger i coincident amb evidència;
- procediment de rollback/incidències;
- aprovació formal de release.

Fins llavors: **PROD = NO-GO**.
