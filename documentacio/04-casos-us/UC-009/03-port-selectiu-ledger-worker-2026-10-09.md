# UC-009 — Port selectiu: ledger d'entorn/release i gates de worker

Data: 2026-10-09. Branca: `fix/uc-009-ledger-worker-gates-2026-10-09`. Font del port: PR [#213](https://github.com/orgmeriemprismacat-del/verifactu/pull/213), HEAD `9a583db69eeaddf02b343050e1c833fdc752df71`. Aquesta és una **candidata de codi**, NO una acceptació ni un desplegament.

## Fitxers canviats i decisions

| Grup | Fitxer | Decisió |
| --- | --- | --- |
| Migració | `sif/database/migrations/2026_10_08_000001_add_aeat_attempt_release_id.sql` | Nova additiva: `RELEASE_ID VARCHAR(128) NULL` + índex entorn/release |
| Ledger | `sif/src/Repository/AeatSubmissionAttemptRepository.php` | Constructor amb destí `preproduction/production`, release id obligatori només PROD; `begin()` persisteix els valors abans de xarxa |
| Worker | `sif/src/Aeat/SerialWorker.php` | Propaga context AEAT al repositori sense canviar els usos existents amb valors TEST per defecte |
| CLI | `sif/scripts/run-aeat-worker.php` | Resol entorn/release des del mode i `AeatReleaseGate`; comprova migracions amb `MigrationRunner::inspect()` i F3 amb `InvoiceTypeCoverageAuditService::audit()` **abans de** `SerialWorker` |
| Proves | `sif/tests/Integration/AeatWorkflowTest.php` | TEST `RELEASE_ID=NULL`, PROD guarda entorn/release amb transport sintètic, rebuig de context invàlid |
| Proves | `sif/tests/Unit/AeatIntegrityTest.php` | Validacions fail-closed del constructor d'intents |
| Proves | `sif/tests/Database/SifSchemaTest.php` | Contracte documental/migració del nou camp i índex |
| Proves | `sif/tests/Integration/AeatWorkerGateContractTest.php` | Contracte no xarxa: ordre schema → F3 → SerialWorker i propagació de release |
| Runner | `sif/tests/run-uc009-tests.php` | Inscriu el test focalitzat anterior |

**Fora d'abast:** `original/` immutable, `codi-drive/` procedència, `web/`, `intranet/`, `intranet-alumne/`, `intranet-tutor/` sense moviments. No s'ha duplicat SIF. No s'ha copiat documentació antiga a `documentacio/`.

## Dependències i compatibilitat

- `AeatReleaseGate` i `SoapTransport` ja existeixen a main. En producció, `run-aeat-worker.php` exigeix mode explícit, entorn productiu, endpoint canònic i gate aprovat. La columna `RELEASE_ID` s'ancora a l'intent.
- `MigrationRunner` ja manté un ledger de migracions i valida l'esquema amb `inspect()`. La migració s'ha d'aplicar **a preproducció** abans d'executar un worker nou; la branca no fa desplegament.
- `InvoiceTypeCoverageAuditService` ja existeix; si detecta F3 fora de l'abast declarat, el worker falla abans de processar. La política F3 és una decisió fiscal vigent del projecte, no una inferència de la prova.
- Els constructors de `SerialWorker` existents continuen disponibles amb valors per defecte TEST. **No** suposar que un test amb transport sintètic acredita un enviament AEAT real.
- La PR [#302](https://github.com/orgmeriemprismacat-del/verifactu/pull/302) tracta exclusivament la semàntica de `ready_to_send` i la redacció d'errors del preflight CLI; s'ha mantingut independent.
- La PR [#297](https://github.com/orgmeriemprismacat-del/verifactu/pull/297) inclou la matriu, la fitxa reconciliada i els UML ACTUAL/FINAL. Els documents d'aquesta PR no substitueixen aquesta auditoria.

## Límit important: reconciliació

La migració i el ledger **no tanquen** el contracte complet de conciliació. Encara cal portar selectivament de #213 (i provar) `AeatReviewReconciliationService`, `AeatEvidenceReconciliationService`, `EvidenceVerifier` i els tests de mismatch DB↔bundle. En particular, la reconciliació ha d'exigir el mateix `ENVIRONMENT`, `ENDPOINT_CODE`, endpoint canònic, mode TEST/PROD i release ancorada al ledger abans de resoldre `REVIEW`/`UNCERTAIN`.

## Evidència i criteris d'acceptació

- **Contrast real fet:** SHA/contingut GitHub dels fitxers seleccionats main/#213; blòbs portats exactament des de #213 per als fitxers comuns; comparació de diff contra main.
- **Proves PHP/MySQL executades ara:** NO; l'auditoria per connector no té evidència d'execució real. Les classes de test estan afegides, no es poden classificar com a PASS.
- **CI HEAD:** pendent de runner i proves reals; els runs històrics `steps=null` no acrediten proves.
- **Acceptació PRE:** aplicar/verificar migració en entorn aïllat; provar el gate PROD tancat, worker TEST i regressions amb MySQL; verificar schema i F3 adversarials; executar proves completes amb logs.
- **Operació AEAT TEST:** no efectuada; secrets, certificat i request/response real pendents.
- **PROD:** **NO-GO**.

Estat: **IMPLEMENTAT EN BRANCA / PROVES ESCRITES / NO PROVAT AL HEAD / NO FUSIONAT / NO DESPLEGAT**.


## Ampliació 09/10/2026: frontera de coherència entre transport i ledger

**Problema addicional detectat:** instanciar `SerialWorker` directament amb un `SoapTransport` de producció i sense informar explícitament els paràmetres d'entorn/release podia crear intents amb `ENVIRONMENT=preproduction`, tot i que el transport SOAP anés a producció. El CLI controlava el context en el camí canònic, però no el constructor compartit del worker.

**Correcció a aquesta mateixa PR:**
- `sif/src/Aeat/SoapTransport.php`: `submissionLedgerContext()` exposa únicament `environment` i `release_id` que el transport ja coneix; **no** obre xarxa ni facilita certificat o claus.
- `sif/src/Aeat/SerialWorker.php`: si rep el `SoapTransport` real, comprova `ENVIRONMENT` i `RELEASE_ID` en construir-se; el mismatch provoca `InvalidArgumentException` **abans de qualsevol query o inserció**. Els dobles de `AeatTransport` usats en tests continuen admesos.
- `sif/tests/Unit/AeatSubmissionLedgerContextTest.php`: prova pura de TEST i PROD, incloent diferents mismatches i cas vàlid, amb `PDO` inerta; els dobles de transport per reflexió **no** proven autorització ni fitxer de release, que tenen tests separats.
- `sif/tests/run-uc009-ledger-pure.php`: runner amb tres mètodes de prova sense dependència de MySQL (dos de l'anterior test i validació del constructor d'intents a `AeatIntegrityTest`).
- `sif/tests/run-uc009-tests.php`: inclou també la nova classe al runner d'integració.

**Gate:** executar `php sif/tests/run-uc009-ledger-pure.php` i `php sif/tests/run-uc009-tests.php` abans de fer merge. Les proves afegides encara **no** estan acreditades com a executades sobre el HEAD complet; GitHub Actions no ha executat passos. Sense DB, PRE, ni enviament AEAT reals. **PROD NO-GO.**


## Evidència parcial de prova aïllada (09/10/2026)

La classe de prova nova `sif/tests/Unit/AeatSubmissionLedgerContextTest.php` s'ha reconstruït **exactament** a PHP CLI local; `git hash-object` del fitxer coincideix amb el blob de la PR: `f79fe139033b8cced893c2a6449710aa01142755`. Resultats: **lint PHP correcte** i **2/2 mètodes PASS** executats contra dobles aïllats que reprodueixen el nou constructor i el getter del transport, sense BD, SOAP ni fitxers de release. També han passat **12/12 comprovacions estructurals** de les fonts recuperades directament de GitHub. Això **no és** una prova de l'objecte `SoapTransport`/ `SerialWorker` complets carregats directament del repositori i no acredita MySQL.

L'execució GitHub Actions [#37927927400](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37927927400) (`UC-009 AEAT ledger pure checks`) ha acabat amb `failure` però el job `uc009-ledger-pure` ha retornat `steps=null`; per tant **no** s'han executat ni `php -l` ni les proves de la suite d'aquell workflow. No classificar-la com a prova funcional fallida.

**Proves pendents abans de merge**: executar `php sif/tests/run-uc009-ledger-pure.php` contra les **classes completes** del HEAD, `php sif/tests/run-uc009-tests.php` amb MySQL 8 aïllat i migració `RELEASE_ID`, més verificació del gate fiscal a PRE. `PROD NO-GO`.


### Segona verificació aïllada del constructor

Afegida una validació primerenca del context **també quan s'injecta un altre `AeatTransport`**, reutilitzant el constructor pur de `AeatSubmissionAttemptRepository`; així un entorn invàlid o una release inconsistent no pot arribar ni tan sols a adquirir locks.

La versió **exacta** de `AeatSubmissionLedgerContextTest.php` (blob `f43eb97fafce842ab1b678c4f57dbe273f295c49`) s'ha reconstruït i verificat amb `git hash-object` al PHP CLI local. Sintaxi: correcta. Els **3/3 mètodes han passat** amb dobles aïllats del constructor de worker, `SoapTransport`, `AeatReleaseGate` i el validador d'intents. No s'han executat el worker complet, la base MySQL ni cap xarxa. La suite focalitzada del repositori segueix **pendent** i aquest assaig no l'ha de substituir.


### Prova de contracte de migració sense MySQL (09/10/2026)

S'ha afegit `sif/tests/Unit/AeatReleaseMigrationDeclarationTest.php`, registrat al runner PHP pur, al focalitzat i al workflow `uc-009-ledger-pure.yml`. Comprova SQL estrictament additiu, índex `(ENVIRONMENT, RELEASE_ID)` i que `MigrationRunner::expectedSchema()` projecti `RELEASE_ID` exactament una vegada conservant `ENVIRONMENT`, `ENDPOINT_CODE` i `REQUEST_HASH`.

**Evidència independent:** quatre migracions relacionades amb `aeat_submission_attempt` contrastades contra GitHub: `2026_09_15_000003_add_functional_audit_control.sql` (CREATE, 18 columnes), `2026_10_04_000033_add_aeat_attempt_evidence_id.sql` (+1), `2026_10_04_000034_anchor_aeat_evidence_response.sql` (+2), `2026_10_08_000001_add_aeat_attempt_release_id.sql` (+1). Emulació del parser d'esquema: 22 columnes i exactament un `RELEASE_ID`; no és una inspecció de la base desplegada.

La còpia local exacta de la classe PHP de prova s'ha validat amb `php -l` (**PASS**) i `git hash-object` = `120b5049264115420406ae49cb0d743fef4af0c8`, el mateix blob GitHub. **No** s'ha executat el mètode `testMigrationRunnerProjectsExactlyOneReleaseIdColumn()` sobre tots els fitxers del projecte, ni s'ha aplicat SQL MySQL 8. Falten execució de suite, migra a PRE, verificació de hash ledger i rollback operatiu.
