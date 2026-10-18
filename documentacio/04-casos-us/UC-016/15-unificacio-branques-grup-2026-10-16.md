# UC-016 · Integració selectiva de branques GRUP (16/10/2026)

**Base immutable revisada:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`.  
**Branca:** `integration/uc016-grup-unificat-20261016`.  
**Abast:** GRUP ordinari d'un receptor fiscal compatible: WEB/PAY, imports, pagador declarat abans de Redsys, rebut SIF atòmic, productor d'outbox i documentació.  
**No és un merge a main ni un GO de desplegament**. La comprovació de `main` i CI s'ha de repetir just abans de qualsevol autorització de merge.

## Regles i dependències aprovades

- `AGENTS.md`, DEC-GOV-2026-10-11-01: una PR o un dossier no acrediten runtime desplegat.
- DEC-SIF-2026-10-12: cèntims exactes, sense arrodoniments ni floats abans de la frontera fiscal.
- DEC-FRAC-2026-10-11-01..06 i DEC-INT-PACK-GRUP-2026-10-12-01: facturar cobertura real (prèvia/nova/mixta); un CHARGE per DS_ORDER, N assignacions i fons. **Factura única general per IDPAG (#240) SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01**. Es conserva factura comuna quan realment hi ha un sol receptor i cobertura legítima.
- DEC-PAY-BILLING-CONFIRM-2026-10-12-01 i DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01: distingir responsable de grup, pagador declarat, destinatari fiscal i titularitat verificada dels diners. No declarar `PROVIDER_VERIFIED` per una declaració PAY.
- Cap nova decisió funcional o fiscal introduïda per l'unificador. No reactivar callbacks V1 o vies d'escriptura fiscal legacy.

## Fonts fixades i resultat de la reconciliació

| Procedència | HEAD origen | Delta promogut |
| --- | --- | --- |
| #872 · imports fiscals GRUP | `753e44b60d529dc941f855e95509c139f7bc2db3` | Builder, runner, workflow, dossier 13 i evidència JSON. No modifica altres serveis. |
| #964 · WEB/PAY/snapshot | `1abf0c9d854a5081244fc7762741f1a946c79734` | 2 runtimes, 2 runners, CI i dossier/evidència. Tests locals executats; no E2E. |
| #899 · pagador PAY pre-cobrament | `389b28aabfac7bf73a3e223b7c324ab48db8a330` | Guard, classificador i resolver compartits; proves unitàries/integ., runner i workflow. El fitxer manifest s'adapta additivament a main. |
| #858 · fitxa canònica | `a6332e656a874ba7ebbecdda4968b66717e61e97` | Fitxa funcional amb regla SUPERADA PER i antecedent complet conservat. |
| #862 · productor rebut GRUP | `a876f93e44c43fbddb2c61458db3963ba12c49db` | **Únic** GroupPaymentNotificationService + guard del scope abans de Redsys, worker, runner i dossier 12. Manifest/worker rebasats manualment sobre main. |
| #882 · productor alternatiu | `2eadce6db2aa0f5c8c7e531a8e16fb552a156231` | **Només** la regressió estructural de cablejat, adaptada al contracte #862; **no** copiar 4 runtimes duplicats. |

Aquestes PR d'origen **romanen independents**; no s'han fusionat, reescrit ni tancat. No absorbir històrics en bloc.

## Conflictes resolts

### #862 ↔ #882: només un productor de notificacions

El codi de #862 s'ha triat per les garanties addicionals explícites: la validació de `confirmed_group_scope` amb les inscripcions **abans** d'obrir Redsys, i l'admissió prudent de la factura posteriorment `RECTIFIED` només en **replay** del CHARGE original. Ambdues PR compartien:
- `sif/src/Service/GroupPaymentNotificationService.php`
- `sif/src/Service/RedsysGroupInvoiceService.php`
- `sif/src/Service/RedsysGroupPaymentIntentService.php`
- `sif/scripts/process-redsys-callback-queue.php`

La prova `sif/tests/Contract/group-receipt-outbox-wiring-no-db.php` de #882 s'ha mantingut **adaptada** als noms/guards actuals de #862; no s'ha declarat PASS sense executar-la. No s'ha creat una segona classe, worker ni correu.

L'unificador també endureix els imports de `GroupPaymentNotificationService`: UUID hexadecimals amb format complet, límit estricte de cèntims amb `DecimalAmount`, suma protegida contra desbordament/rang i regressions negatives al runner pur. Abans existia el patró no limitat `[0-9]*` i el cast a `int` en imports; una cadena sintètica molt llarga podia desbordar abans de la comprovació fiscal. És una millora del contracte, **no prova de corrupció de cobraments bancaris reals**.

### Main actual ↔ manifest i worker

- `sif/scripts/process-redsys-callback-queue.php` conserva el contingut actual de main (blob `a0f2101ac95b373853a44537ad1767923b3b91b1`); només s'ha adaptat la construcció del handler GRUP per injectar el productor únic. Blob unificat `17cc36476afbdb97685502893b78b419cbc07ad3`.
- `sif/config/pay-domain-deployment.json` conserva el manifest llarg de main (blob `9a98b9ca1954be7e94ac27c76c20ec0620cd7940`) i hi afegeix **exactament una vegada** `GroupPaymentNotificationService.php` i `SharedDeclaredPayerIdentityPolicy.php`. Blob unificat `fddca6ce22f46de94861a63626bdbde157ec5d98`; JSON comprovat estructuralment.
- La resta de paths importats no havien canviat a main entre la base de cada PR i el SHA fixat de main. No s'han recuperat scripts antics ni creat DDL nou.

## Recorregut i recuperació després d'unificar

1. WEB conserva `GroupCheckoutToken`, scope autoritatiu, confirmació fiscal, HMAC i petició privada `SifRedsysGroupIntentClient`. Si cURL no es configura o la resposta de SIF no quadra al cèntim (total/pagat/pendent/import), no es prepara Redsys.
2. `LegacyGroupSnapshotRepository` llegeix `inscripcions`, `respGrups` i `curs`, valida l'import actual abans de SQL i manté el snapshot. `LegacyGroupInvoicePayloadBuilder` rebutja imports de línia/subcèntims abans d'emetre.
3. `RedsysGroupPaymentIntentService` comprova el pagador declarat classificable com PERSON/ENTITY per `SharedDeclaredPayerIdentityPolicy` a través del gate compartit; comprova després contacte, IDPAG i les inscripcions congelades. Diferències bloquegen l'obertura del banc.
4. El callback/worker signat de main continua validant DS_ORDER i estat, i `SharedReceiptWorkerBridge` manté settlement fiscal atòmic DEV/TEST amb `InvoiceService`. Un rebut, un CHARGE, N assignacions a factures reals; cap emissió repetida en replay.
5. Dins la mateixa transacció es construeix l'outbox `GROUP_RECEIPT_CONFIRMED` per `RESPONSABLE_GRUP`, hash de correu, `RECEIPT_ONLY` i `uuid_factura=null` (pot cobrir N factures). El mateix DS_ORDER reusa la clau de notificació; fallada d'invariants provoca rollback.
6. Projecció WEB postcommit i escriptor durable `WEB.fact_rels`: #838 ja fusionada a main, sense cutover/flags validats; en cas d'error no es genera nova factura/CHARGE.
7. El **consumer SMTP de GROUP_RECEIPT_CONFIRMED no està acreditat**: #902 cobreix PACK/REGAL, no aquesta plantilla, i la #841 antiga va tancar sense fusió. L'outbox existent no equival a correu enviat ni a PDF/QR disponible.

## Tests i estats separats

- **PASS executat en aquesta integració**: `php -n web/tests/uc016_group_intent_curl_no_network.php` **20/20** i `php sif/tests/run-uc016-group-snapshot-money-no-db.php` **20/20**, PHP 8.4.24. Identitat exacta Git blob del runtime/runner respectius, que són els mateixos a la branca unificada.
- **PASS històric d'origen**: #872 documenta 181/181 sobre els seus blobs; #899 documenta execucions pures sobre el seu tall. **No** compten com a reexecució de la branca unificada.
- **NO EXECUTAT aquí**: runner pur #862 ampliat, runner de cablejat adaptat #882, runner #899 i suite completa SIF/MySQL, dos workers, Redsys sandbox, HTTP/navegador, SMTP, AEAT i PDF/QR.
- **Workflow nou**: `.github/workflows/uc016-grup-integracio-pura.yml` prepara lint i proves pures per CI. Qualsevol FAIL remot amb `steps=[]` i log no disponible és evidència **inconcloent**, no un FAIL atribuïble a PHP.
- **Proves d'entorn expressament ajornades**: es respecta l'ajornament; abans de qualsevol GO, MySQL8 aïllada, 80+120 sobre factura 200, fraccions 50+40, mixt 30+20, replay mateix DS_ORDER, concurrència amb dues connexions, timeout/postcommit, QR/PDF i consumidor SMTP amb fake i hash de destinatari.

## Pendents que no s'han absorbit

- #902: consumidor privat actual PACK/REGAL, sense GRUP. Requereix PR coordinada per la plantilla `GROUP_RECEIPT_CONFIRMED`, preflight abans de claim, propietat única del correu i recuperació conservadora de SENDING.
- #856: frontera fiscal multi-receptor, **no** executor N F1 / 1 CHARGE; mantenir REVIEW/fail-closed.
- #852: assumpció excepcional de deute GRUP per una escola (UC-006), diferent d'un GRUP ordinari.
- #954: enllaços gp2 d'alta/convocatòria, diferent de la consolidació del rebut.
- UC-016a/b: afegir/treure participants **després** d'emetre. No declarats executables per la presència de planners.
- **Preu i descompte**: el lector SIF de GRUP consumeix `A_PAGAR` però no incorpora import brut/descompte per participant. Cal definir/confirmar una font congelada abans d'afirmar que la factura preserva descompte i procedència. No recalcular retrospectivament a partir de `descomptes_grup` actuals; possible PENDENT VALIDACIÓ FISCAL.
- La migració històrica WEB.fact_rels del dump del 13/10 i el writer de **noves** dades són problemes separats; no presentar el dump com a absent.

## Estats i autoritzacions

**DOCUMENTAT:** sí, traça i font per PR.  
**IMPLEMENTAT:** sí, **en branca unificada**, no integrat a main.  
**PROVAT:** només les proves locals indicades; integració i MySQL NO EXECUTAT.  
**VERIFICAT:** revisió estàtica de SHAs/rutes/manifest. Sense navegador o CI amb passos acreditats.  
**DESPLEGAT:** NO.

**UC-016: NO TANCADA. NO-GO PRE/PROD.** Aquesta branca és una candidata de revisió, no una ordre de merge. Sense migracions, dades reals, FTP, flags, AEAT o SMTP.


## Continuació 18/10/2026 — contracte monetari del callback, propietari #976

La branca propietària #976 incorpora ara `sif/src/Service/RedsysGroupInvoiceService.php@ed1e41362ee3a4993b22715b4661c35218a92e25` (commit `a7eab839695941f65a47d146bd5a9a69f5ff390b`), que substitueix `number_format((float) ...)` per un contracte decimal canònic positiu de dos decimals amb `DecimalAmount`. Es rebutgen coma, exponent, subcèntims, floats, zeros, negatius i camps absents abans de tractar una notificació com a import fiscal. Es promociona **literalment** de #1051 el runner `sif/tests/run-uc016-group-callback-exact-money-no-db.php@2d56ce07f2e4fdade8214145fe33684b881d4a4a`, connectat a la CI focal `uc016-grup-integracio-pura.yml`.

**Precisió sobre main:** aquest blob de #976 **no es pot copiar directament** com a implementació canònica: li falta `GroupSchoolPayerTakeoverGuard` incorporat a main posteriorment. La candidata integradora #1099 ha adaptat la correcció monetària **sobre el blob actual de main** a `sif/src/Service/RedsysGroupInvoiceService.php@814d867ecf62365b326a947ae2d983e9d914c476` (commit `707e897f6202e2dfcfab933bd4584085383c5cf3`), conservant aquesta protecció escolar. Per tant, la **ruta d'integració preferent és #1099**, no un cherry-pick global de #976. Aquest dossier deixa traçable la procedència sense duplicar serveis.

**Proves:** vectors monetaris purs en PHP 8.4 reconstruint fidelment el mètode i el parser, `23/23 PASS` tant amb PHP habitual com amb `php -n`; **el runner del checkout complet i PHP del servei real NO EXECUTATS**, igual que MySQL, banca, SMTP, AEAT i E2E. No implica fusió, deploy o activació. **UC-016 PARCIAL / NO-GO**.
