# UC-002 — Inventari executable PAY, gate de paquet i dependències de release

**Data:** 2026-10-17 · **Candidata propietària:** [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) (DRAFT/no merge) · **Main comprovat:** `8e66340da13426a296a35e1fc04d853c82222223`.

## Defecte reproduït per lectura de manifest, no per execució d'un desplegament

El manifest de release PAY `sif/config/pay-domain-deployment.json` és compartit i propietat de la integració GRUP [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976). El seu cap revisat `a9016ff0b36c77567936f16b18006b9ff04341a5` (blob `f0b8b476ca640453ebb51fa764f85fff8e6018dd`) i el main revisat ometen exactament **13 PHP de runtime requerits pel UC-002**; 4 altres paths SIF tocats per #903 ja consten al manifest. No s'ha alterat el manifest des del front UC-002 ni s'ha deduït que un fitxer existent a Git sigui present al hosting.

### Paths requerits al manifest de PAY

```text
public/api/payments/manual-notice.php
scripts/process-uc002-manual-receipt-notice.php
scripts/queue-uc002-manual-receipt-notice.php
scripts/recover-uc002-web-payment.php
src/Domain/EnrollmentInvoiceNetCapacity.php
src/Service/ManualCourseReceiptDeliveryWorker.php
src/Service/ManualCourseReceiptMailComposer.php
src/Service/ManualCourseReceiptNoticePlan.php
src/Service/ManualCourseReceiptNoticeService.php
src/Service/OrderedEnrollmentPaymentPlan.php
src/Service/OrdinaryEnrollmentPaymentProjection.php
src/Service/Uc002ManualNoticeWebReader.php
src/Service/Uc002WebPaymentProjectionRuntime.php
```

Altres paths ja declarats al manifest: `public/api/payments/register.php`, `src/Repository/EnrollmentFundMovementRepository.php`, `src/Service/CourseLegacyPaymentSyncService.php` i `src/Service/PaymentEnrollmentFundAllocationService.php`. **No afegir-los de nou** ni sobreescriure el manifest amb un snapshot antic.

## Gate de només lectura implementat en aquesta PR

`sif/tests/run-uc002-release-contract-no-db.php` conserva el catàleg exacte dels 13 paths, llegeix `sif/config/pay-domain-deployment.json`, comprova `sifFiles` i l'existència dels sources locals, i produeix JSON sense cap write, connexió BD, SMTP, HTTP, activació de flag, generació de paquet ni mutació fiscal.

- `php sif/tests/run-uc002-release-contract-no-db.php --self-test`: sis asserts purs per a manifest complet, missing path, source absent, duplicats, format invàlid i llista buida. **6/6 PASS executats sobre una còpia amb blob SHA exactament igual a GitHub** (PHP 8.4.24); no s'ha executat la suite d'un checkout complet.
- `php sif/tests/run-uc002-release-contract-no-db.php`: `NO_GO_MANIFEST` (exit 3) si falta qualsevol dels 13; `MISSING_SOURCE` o `INVALID_MANIFEST` (exit 2) quan manca la font o l'estructura és invàlida.
- Quan és coherent, l'estat és `STATIC_CANDIDATE_REQUIRES_RUNTIME` (exit 0), amb `verified_at_runtime=false` i `production_authorized=false`. Un 0 **no** és permís d'alliberament.

Codi nou independent de #976 i dels executables que altre front està modificant a #903. La dependència exacta es notifica al fil de #976; cap canvi a `sif/config/pay-domain-deployment.json` fins a composició coordinada i autorització.

### Resultat PHP reproduït en aquesta continuació

Font `sif/tests/run-uc002-release-contract-no-db.php`, blob Git `b6c4a10ece23998760a12dfe4bfea948a7e872bd`; materialitzada temporalment i validada amb `git hash-object` (igual), PHP 8.4.24 CLI. `php -l`: **PASS**. `--self-test`: **6 PASS / 0 FAIL**. Dos escenaris addicionals amb **fitxers i manifest sintètics**: llista buida → `NO_GO_MANIFEST` (exit 3) i llista completa → `STATIC_CANDIDATE_REQUIRES_RUNTIME` (exit 0); ambdós preserven `verified_at_runtime=false` i `production_authorized=false`.

**Evidència:** [log local del gate (SHA, ordres i sortides)](../../05-proves-i-evidencies/2026-10-17-uc002-release-gate-local.log). No és una prova del manifest/servidor físic, ni una integració real entre les PR. No s'han executat altres suites, DDL, SMTP ni E2E.

## Limitacions i gates posteriors

La coherència estàtica del paquet és necessària però no suficient: cal conciliar #903 amb #929 (fracció), #946 (journal/WEB), #911 (reclamacions) i les rutes/codi del modal legacy #738/#751. El workspace UC-002 conserva els seus 503 incondicionals i dos GET legacy 410. Les notificacions manuals de rebut no equivalen a la funció `save-send` d'observacions/fraccions.

**NO EXECUTAT**: builder de release conjunt, PHP de checkout complet, MySQL 8, concurrència, HMAC/sessió/CSRF real, SMTP, navegador, FTP, DDL, DEV/PRE/PROD i AEAT. GitHub Actions amb jobs sense steps no acredita cap d'aquests PASS.

**Estats:** documentat i gate implementat **EN BRANCA**; inspecció de manifest main/#976 **PASS estàtic** per constatar les 13 absències; proves de runner/hosting **NO EXECUTAT**. UC-002 **PARCIAL / NO-GO**, sense merge o desplegament. No es considera integrada cap PR només perquè la seva fitxa estigui completa.

## Addenda 18/10/2026: 14 paths de runtime (SUPERADA PER)

El dossier i les proves del 17/10 acreditaven correctament **13 absències** en aquell tall. Amb la correcció de la vulnerabilitat de ruta fiscal ordinària, #903 incorpora **`src/Service/Uc002ManualInvoiceScopeGuard.php`** al callback de `public/api/payments/register.php`. Per tant, el conjunt actual és de **14 fitxers PAY exigits**, no 13; l'antic recompte queda **SUPERAT PER aquesta addenda**, però se'n conserva l'evidència històrica. El gate `sif/tests/run-uc002-release-contract-no-db.php` ha actualitzat la llista i el seu self-test a 14; **NO s'ha tornat a executar el self-test del gate de 14** en aquest checkout. El manifest compartit de #976 encara necessita composició del seu front.

El nou servei i la prova `sif/tests/run-uc002-manual-fiscal-scope-no-db.php` s'han executat localment com a blobs Git exactes: **22 PASS / 0 FAIL**, sense MySQL. [Detall de la barrera de família fiscal](2026-10-18-guarda-familia-fiscal-general.md). No atribuir aquest PASS als 14 paths del manifest ni al builder de release.

## Verificació posterior del gate de 14 fitxers — 18/10/2026

**SUPERADA PER aquesta evidència la frase anterior «self-test 14 no executat».** S'ha copiat exactament el blob Git `1269e44c3b5465e093460cd275389677ccab4039` a un directori aïllat i `git hash-object` l'ha confirmat. PHP 8.4.24: `php -l` PASS, `--self-test` **6/6 PASS**. S'han executat també dues fixtures sintètiques: 14 fonts fictícies sense entrades al manifest → `NO_GO_MANIFEST`, exit 3; el mateix manifest amb 14 entrades → `STATIC_CANDIDATE_REQUIRES_RUNTIME`, exit 0. Cap de les dues no posa `production_authorized=true`.

[Evidència nativa del gate 14](../../05-proves-i-evidencies/UC-002/2026-10-18-release-gate-14-local.log). Aquest resultat **no** substitueix l'execució del builder #976 ni cap prova d'entorn, MySQL, HMAC, SMTP o deploy. El manifest compartit continua inalterat.
