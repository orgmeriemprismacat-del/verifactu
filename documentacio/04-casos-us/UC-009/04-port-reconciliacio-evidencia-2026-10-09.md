# UC-009 — Port de reconciliació AEAT vinculada al ledger

**Data:** 09/10/2026. **Branca:** `fix/uc-009-reconcile-evidence-release-2026-10-09`. **Base:** `fix/uc-009-ledger-worker-gates-2026-10-09` (PR #313). **Font contrastada:** PR #213, HEAD `9a583db69eeaddf02b343050e1c833fdc752df71`.

## Propòsit i contracte

Completar el bloqueig **fail-closed** de dues conciliacions d'UC-009 que, en `main`, no vinculaven explícitament totes les metadades TEST/PROD/release i les àncores de resposta a la fila persistent d'intent AEAT. Aquesta PR **no efectua cap enviament SOAP**.

### Canvis

- `sif/src/Aeat/EvidenceVerifier.php`: el parell d'evidència verificat inclou `environment`, `aeat_transport_mode`, `release_id` i `endpoint` del request original.
- `sif/src/Service/AeatEvidenceReconciliationService.php`: compara `ENVIRONMENT`, `ENDPOINT_CODE='AEAT_WORKER'`, mode i endpoint canònics TEST/PROD i `RELEASE_ID` exactament igual al bundle. Rebutja mismatch abans de completar una attempt `UNCERTAIN`.
- `sif/src/Service/AeatReviewReconciliationService.php`: exigeix entorn/canal/release coherents i evidència terminal ancorada (`EVIDENCE_ID`, `EVIDENCE_RESPONSE_SHA256`, HTTP 200 i coincidència amb `RESPONSE_JSON`) per reconciliar `REVIEW`.
- `sif/tests/Integration/AeatEvidenceReconciliationServiceTest.php`: negatives per metadata/endpoint/entorn/release incompatibles i canal adulterat.
- `sif/tests/Integration/AeatReviewReconciliationServiceTest.php`: negatives per missing anchor i context PROD invàlid; positives amb context terminal ancorat.

### Dependència de merge

Aquest canvi **requereix la migració RELEASE_ID i el contracte de worker de la PR #313**. No es pot fusionar a `main` abans de #313 (les consultes SQL de conciliació requereixen `RELEASE_ID`). La PR es proposa **stacked** contra la branca de #313 i, després del seu merge, s'haurà de tornar a apuntar a `main` només després de verificar el diff.

### Proves i controls

Els cinc fitxers procedeixen de #213 i s'han contrastat amb els blobs originals del `main` de la base. Classes de prova recuperades **sense assumir que s'han executat**. Cal executar `php sif/tests/run-uc009-tests.php` amb MySQL `sif_test*` aïllat, comprovar regressions i confirmar amb evidència que les reconciliacions no fan segon SOAP.

**Estat:** implementat en branca dependent; no hi ha proves PHP/MySQL del HEAD, ni acceptació PRE ni enviament AEAT TEST real. `PRODUCTION_READY` = **NO**.
