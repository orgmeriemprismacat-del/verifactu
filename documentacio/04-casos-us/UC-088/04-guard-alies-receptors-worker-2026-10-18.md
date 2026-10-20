# UC-088 — Enduriment d'àlies fiscals explícits al worker PACK/GRUP (18/10/2026)


> **CONCILIACIÓ SELECTIVA SOBRE MAIN VIGENT (18/10/2026):** `main@ad46034fa540eb50013149d2db46b833623e7eac`. La PR #1144 s'ha reconstruït amb `git tree` nou i un únic pare `main`, sense merge ni canvi del contingut funcional; commit inicial reconciliat `b4116f2e47ef44cbbaf1ce460397d0d122893591`. 4 paths originals, blobs preservats; classe d6c11a759b994f9cf1f86080b8769db68f48c124; prova 356335c038d4ed272079ca945c3d98cc3e98710c. L'HEAD previ ha quedat preservat en una branca `archive/` específica. El compare posterior a la reconstrucció era **1 commit davant / 0 darrere** i cap path aliè. Aquesta anotació **SUPERADA PARCIALMENT** les bases històriques citades més avall, que es conserven com a procedència. Ni aquests commits ni la reconciliació acrediten la suite PHP completa, MySQL/REDSYS/AEAT/SMTP/HTTP ni desplegament; la UC-088 multireceptor continua NO-GO.

**Base revisada:** `main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`. **Canvi funcional acotat:** evitar que el worker monoreceptor descarti sense error un mapa explícit de receptors fiscals simplement perquè apareix amb un àlies alternatiu o dins `confirmed_billing`. **Estat:** candidat en branca, **no integrat**, cap cutover ni suport N F1/1 CHARGE.

## Decisions i contracte vigent

- [Registre canònic](../../../00-control/01-governanca/registre-decisions.md) i [DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01](../../../00-control/01-governanca/DECISIONS-UC088-PERIMETRE-MULTIRECEPTOR-2026-10-16.md): un sol CHARGE / UUID_PAYMENT pot cobrir N factures legítimes, sense duplicació, **PENDENT VALIDACIÓ FISCAL**. L'executor N noves F1/1 CHARGE no està acreditat. Cal decidir i verificar receptor fiscal per inscripció; no deduir-lo de l'alumne, el responsable o qui paga.
- [DEC-UC088-DESCOMPTE-AMICS-APARCAT](../../../00-control/01-governanca/DECISIONS-UC088-PERIMETRE-MULTIRECEPTOR-2026-10-16.md): no tocar `web/DescompteAmic.php` ni reactivar la PR #948. Llibres històrics d'altra societat: UC-098 preservada, sense comercialització actual.
- **SUPERADA PARCIALMENT per #962:** abans no es refusaven els mapes fiscals plurals explícits al worker. #962 ja és **integrada a main**; aquesta correcció amplia només la cobertura dels seus àlies, sense substituir-la ni habilitar multireceptor.
- **SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01:** la regla històrica general de factura única per IDPAG; el nombre de CHARGE no decideix el nombre de factures.

## Reproducció real i delta

La classe `sif/src/Service/SharedSingleRecipientWorkerBoundary.php` de main, blob `9bf79b82509a9b90c4a197288946e04593359bdd`, es va reproduir localment amb **git hash-object idèntic**. Acceptava, per exemple, `snapshot['recipients']` i `snapshot['confirmed_billing']['billing_by_inscription']`, perquè la seva llista d'àlies no incloïa els noms d'entrada de la política PACK en draft #856, ni inspeccionava `confirmed_billing` com a possible contenidor plural. Reproducció: `php sif/tests/run-uc088-worker-recipient-aliases-no-db.php` amb classe original => **FAIL** en `PACK/root/recipients`; execució aturada a la primera asserció negativa.

L'enduriment manté el mateix mètode `assertSupported`, els errors 409 previs i les rutes monoreceptor. Una llista única cobreix claus explícites antigues i àlies `recipients`, `pack_recipients`, `group_recipients`, `fiscal_recipients`, `billing_by_inscription`, `recipient_by_inscription` a tres ubicacions: arrel, `confirmed_pack_scope` o `confirmed_group_scope`, i `confirmed_billing`. Cap heurística dedueix receptors; no altera dades, invoices ni intents.

**Entrades i errors:** callback Redsys verificat → intent i snapshot SIF → `SharedReceiptWorkerBridge::settle` → guard abans de `InvoiceService::settleSharedConfirmedReceipt`. Un mapa explícit no suportat causa **409** sense executar settlement fiscal/econòmic. Si Redsys ja ha confirmat el cobrament bancari, ha de quedar traça per conciliació, **sense segon CHARGE** ni factura errònia; el comportament de cua/ACK real resta pendent de prova. Import invàlid o estructura malformed manté la seva política de validació anterior, no s'inventa un estat nou.

**Persistència / consumidors:** cap escriptura d'aquest canvi. Quan el flux suportat continua, segueix utilitzant `factura`, `factura_linia`, `factura_registres`, `payment_transaction`, `payment_allocation`, `fiscal_queue`, `SIF.fact_rels`, documents i projecció/outbox `WEB.fact_rels` amb els seus guards. Reintents postcommit de WEB/PDF/QR/AEAT/SMTP no tornen a facturar ni cobrar. La capacitat de fer N F1 i verificar visibilitat per receptor **no** prové d'aquest canvi.

## Matriu de consolidació (revisada per aquest delta)

| Peça | Estat a la base | Acció |
| --- | --- | --- |
| `SharedSingleRecipientWorkerBoundary.php` | Integrada via #962 (blob anterior indicat) | **Adaptat** en aquesta branca: només alias fail-closed |
| `SharedReceiptWorkerBridge.php` | Integrada a main; invoca guard abans del settlement | **Ja consolidat**, sense edició |
| `SharedReceiptFiscalDocumentReader.php` i `SharedReceiptFiscalDocuments.php` | Integrades via #962 | **Ja consolidat**, no són executor N F1 |
| `PackMultiRecipientReceiptPartitionPlanner.php` | Integrat via #806, només planner | **Ja consolidat com a planner** |
| `PackBillingConfirmationPolicy.php` | Main no conté tots els guards del draft #856 | **Pendent de promoció al front #856/#1099**; no duplicat aquí |
| `web/DescompteAmic.php` | Codi canònic existent; PR #948 oberta i aparcada | **Pendent de determinar / aparcat**, no tocar |
| `sif/tests/run-uc088-multiconcept-contract-no-db.php` i dossier 00 | Només PR #932 | **Pendent de promoció** al seu front; no reimplementar |
| Dossier UC-088/02 i #961 | Dossier en PR #961, decisions ja conciliades a main per #1065 | **Pendent de reconciliació documental** sense duplicar |
| Executor N F1/1 CHARGE, consentiment individual i fiscalitat | No acreditats a main | **Funcionalitat absent/pèndent d'integració**; no activar |

`original/` i `codi-drive/` són fonts de contrast i **no són objecte de promoció** en aquest delta defensiu nou; la matriu d'origen comercial de l'auditoria #932 és històrica i cal revalidar SHA abans d'utilitzar-la per incorporar altres fitxers.

## Contrast WEB actual versus codi-drive i original (SHA reconsultats a main)

No es promocionen fitxers WEB en aquest lot: l'entrada comercial PACK/GRUP és propietat d'altres fronts; amics continua aparcat. La comparació de fonts s'ha refet a `main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6` sense donar per correcte o incorrecte un fitxer només per diferència de blob:

| Ruta lògica | Blob main | Blob codi-drive/web-actual | Blob original/web | Classificació |
| --- | --- | --- | --- | --- |
| `InscripcioPack.php` | `c284326a8d59775164d160f4b88a4c425c82a88d` | `b9d0109c7c5c33aabe83dedcaa5eb984253bd9bc` | `57089a8f5691e0bfda19f39b210418f98fa55bb6` | **Adaptat / correcció preservada en main**; el dossier #932 de base antiga que el qualificava byte-idèntic queda **SUPERAT PARCIALMENT** |
| `DescompteAmic.php` | `08d418174fa679128184131cafb177442ccc2a90` | `1bf9e269c8edbce60cc9cc66a0a98b96fd454b68` | `295a83edd8331ea769379c3656175f9d3cadc749` | **Adaptat** (helper PAY segons entorn); variant **APARCADA** amb #948 propietària |
| `PagamentGrupAutomatic.php` | `b872b28974cddc3c6609f8f414ebb28f756a04b1` | `36f0ad92ccf587dec0a110ab2d97939cc81dc803` | `172d1d17260c03b54bf2672a00388373ad4d46d0` | **Adaptat / cutover pendent segons altres fronts**; preservar `PrismaPayUrls` |

**Comprovació específica `InscripcioPack.php`:** a la línia 32, `main` usa `$stm->num_rows` mentre `codi-drive` usa `$stm->num_rows()`. `web/ConnexioBBDD_PreparedStatment.php` (blob `42776e8d4d7967203fdb254c3fdbac3ec254749d`) retorna exactament l'objecte `mysqli_stmt` rebut de `mysqli::prepare()`. El contracte mysqli exposa `num_rows` com a propietat. Per tant, la versió de `main` no s'ha de substituir per la variant de `codi-drive`; cap funcionalitat nova de UC-088 s'infereix d'aquesta diferència. El constructor s'ha examinat estàticament; **no hi ha prova MySQL real**.

Altres canvis d'estat des del dossier #932 històric: `LegacyGroupInvoicePayloadBuilder.php` actualment és blob `22727831112120f49338ba61912cb7c153b2a315` a main (no el blob que cita aquell dossier); #872 manté una PR oberta i no s'ha assumit que el seu delta concret hi sigui. Els PR #838 (writer WEB.fact_rels), #835 (CURS) i #862 (outbox GRUP) consten ara **fusionats**, mentre #882, #856 i #1099 segueixen candidats. El fet que una PR antiga indiqui «pendent de promoció» no reverteix una integració ja acreditada, ni un merge equival a desplegament.

## Actualització de reauditoria i proves — 18/10/2026 (vigent)

**Relectura posterior:** `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`; la classe a main continua blob `9bf79b82509a9b90c4a197288946e04593359bdd` i el workflow és `0ca345c545d2d9a50f91fbab94b4a5293cbbf36d`. Els fronts #856 i #1099 segueixen en DRAFT i no són propietaris de `SharedSingleRecipientWorkerBoundary.php`. L'antic tall de main `6d7e5b11` es conserva com a procedència, no com a HEAD actual.

**Nou defecte reproduït a la continuació:** el guard inicial de la PR #1144 detectava mapes plurals a l'arrel, scope i `confirmed_billing`, però no els mateixos àlies dins `items[*]` o `items[*].inscription`. El test nou incorpora dues ubicacions, PACK i GRUP, sense desactivar cap control anterior. El guard conserva la detecció de les tres claus singulars fiscals històriques i hi uneix els tretze àlies explícits. No inspecciona ni altera camps acadèmics arbitraris.

**SUPERADA PARCIALMENT** l'afirmació del primer tall de la #1144 de només 80 comprovacions: la suite focal actual és de **132 assercions**. Evidència reproduïble en PHP 8.4.24 amb quatre fitxers copiats byte a byte des dels blobs GitHub del lot: `src/autoload.php@90a70691`, `SifException.php@666b776e`, el guard i el runner nous, tots amb `git hash-object` idèntic a GitHub. **132/132 PASS**, `php -l` dels quatre PASS. Executat també el runner històric complet `run-uc088-worker-single-recipient-boundary-no-db.php@0ce791f4` amb els mateixos fitxers reals: **33/33 PASS**, lint PASS. És execució real d'un subset de dependències exactes, **no** una acreditació del checkout sencer, MySQL, Redsys, AEAT, SMTP ni hosting.

**Publicació / conciliació:** aquesta nota és a la mateixa branca propietària #1144. La base històrica queda conservada; la reconciliació de la PR sobre el SHA de main actual s'ha de verificar per compare abans d'integrar. No fer merge ni desplegar sense autorització.

## Proves i límits

- **PASS local PHP 8.4.24, bloc pur reproduït amb blobs exactes:** `php -l` de la classe i del nou runner; 80/80 assercions PASS després de corregir, per PACK i GRUP, tres ubicacions, tretze àlies, més rutes monoreceptor. Blob de classe corregida: `a881ae167b723668b8f64fc31e580e5ac89eaf4d`; runner: `c67643acd45f0f5dabfd01d64cf3d6f962adaf60`. Amb el blob original, regressió **FAIL** reproduïda. Sense MySQL, xarxa ni dades personals.
- Workflow actualitzat `.github/workflows/uc088-shared-worker-failclosed.yml` per lint i execució del nou runner. **CI GitHub no executat/acreditat** en aquesta anotació; no atribuir PASS als altres runners del workflow.
- **NO EXECUTAT / ajornat:** suite completa amb checkout i autoload integral de totes les dependències, MySQL i locks/concurrència, HTTP, Redsys sandbox/callback i ACK, N F1/1 CHARGE, AEAT, QR/PDF, SMTP/outbox, DEV/PRE/PROD. La prova pura no habilita cap flag.
- Cap merge, desplegament, FTP, migració de BD, activació de flags, canvi d'`original/` o `codi-drive/`. **UC-088 global encara NO-GO fiscal multireceptor**.

## Consolidació sobre main i estat del CI (18/10/2026)

- **Main exacte de reconstrucció:** `2d5d100555bb26e1e9e84a96ce5d5136bb31c919` (arbre base `431b6652aded7f5d8eea57815c1fddebeee7170e`). Quatre paths exclusivament d'aquest lot recreats amb els mateixos SHA de blob; compare inicial de la nova base: **1 commit davant / 0 darrere, sense solapaments**.
- **HEAD integrador de #1144:** `98f8ddd7300a0ab04e9111c49f49221acd1b3382`, substitut de l'antic HEAD `983c41ea1ad07ca8135b4b654fee7aac498fe7bb` que queda preservat a `archive/uc088-1144-pre-main-reconcile-20261018-983c41ea1`. No és merge amb main; no s'han perdut les modificacions d'altres UC dels 97 commits que faltaven.
- **GitHub Actions al HEAD reconciliat:** workflow `UC-088 fail-closed shared worker` [run 39084515477](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39084515477), job `uc088-worker-guard` 117548179253, conclusió de plataforma `failure`; consulta específica de passos: **0 passos**. **NO EXECUTAT el PHP a Actions / FAIL d'infraestructura**, no s'atribueix FAIL funcional. No repetir el CI com a gate sense runner.
- **L'execució PHP local exacta continua vigent** perquè els blobs guard i tests són els mateixos del HEAD reconciliat: 132+33 PASS sobre les dependències pures necessàries, i lint PASS. No són prova de MySQL/Redsys/E2E.
- **Estat:** CANDIDATA (PR DRAFT), no fusionada; UC-088 global NO-GO N-F1/1 CHARGE.

## Traça estàtica addicional del 409 al consumidor Redsys

A `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`, `sif/src/Service/RedsysCallbackWorker.php` (blob `0d87c9cdd9c360778e6c5481c5d7be4b359e51ca`) rep l'excepció que puja del processador; un `SifException` de codi **409 o 422** es considera error funcional. La branca funcional invoca `moveToIncident()` **sense esperar `maxAttempts`**, i aquesta intenta `redsys_callback_queue.STATUS=INCIDENT` via `RedsysCallbackQueueRepository::markIncident` i `openDetailedWithJournal` abans de tornar `ok=false/status=INCIDENT`. Per tant, per aquest tipus d'error no és correcte pressuposar tres reintents previs.

Quan el guard de `SharedReceiptWorkerBridge::settle()` retorna el 409 abans de `InvoiceService::settleSharedConfirmedReceipt`, aquest camí no crea una nova factura o CHARGE SIF. **El cobrament bancari ja confirmat no desapareix**; el cas necessita conciliació operativa autoritzada del rebut i els documents, mai una nova ordre de pagament automàtica. L'alta d'incidència pot fallar i propagar excepció: no es presumeix persistència exitosa només perquè existeix el `catch`.

**Només revisió estàtica del consumidor actual**, sense execució d'aquest worker ni MySQL. La visibilitat efectiva de l'incident a INTRANET, la política de recuperació manual i la publicació/ACK de cua no es consideren provades per aquesta inspecció; són dependències dels fronts de worker/incidències i verificacions d'entorn. Aquest lot no altera `RedsysCallbackWorker.php` ni `RedsysCallbackQueueRepository.php`.

## Dependències de titularitat aliena

#856 (consentiment PACK i guards), #1099 (integració PACK/GRUP), #932 (regressió multiconcepte), #961 (dossier i abast, decisions ja a main), #948 (amics aparcat). Cap fitxer reservat d'aquestes PR s'edita; si s'integren canvis posteriors, confrontar aquests àlies amb el snapshot real congelat sense restaurar rutes antigues.


## Reauditoria de la frontera amb PACK #1099 (19/10/2026)

**Base canònica reconsultada:** main `2e896a69ed75921cf65d157b1264f8590341eec5`; **PACK #1099** `cc51988576d526605fc10dde8fe0c9c515742c47` (DRAFT, no fusionat). `RedsysPackPaymentIntentService::assertNoUntrustedFiscalRecipients()` en aquest HEAD ja denega `billing` i `recipient` injectats dins de `snapshot.items[*]` o `snapshot.items[*].inscription`, a més dels mapes plurals. El worker de #1144 no els enumerava, de manera que si un productor futur canviava el staging podria ignorar aquestes dades explícites abans de `settleSharedConfirmedReceipt()`. **Defecte de defensa en profunditat identificat estàticament, no vulneració d'entorn demostrada.**

**Delta additiu en aquest mateix front propietari:** `SharedSingleRecipientWorkerBoundary::assertSupported()` incorpora exactament `billing` i `recipient` als camps vetats dels dos nivells de cada item. No els veta al `confirmed_billing` de l'arrel, que és la ruta monoreceptor autoritzada; tampoc interpreta aquests camps ni emet factures. `run-uc088-worker-recipient-aliases-no-db.php` afegeix **8 casos** (PACK i GRUP, camp singular `billing`/`recipient`, ubicació `item`/`inscription`) amb 409 esperat, a més dels 132 casos anteriors. Això no modifica el front #1099 ni inclou cap executor N F1/1 CHARGE.

**Proves:** registrar el resultat de la nova versió per SHA, diferenciat dels 132/132 i 33/33 executats en el tall anterior. MySQL, Redsys, flags, AEAT, SMTP, PDF i hosting continuen expressament NO EXECUTATS/AJORNATS. **SUPERADA PARCIALMENT** la llista de camps item-level descrita més amunt. Cap merge, deploy, FTP, DDL, secrets ni canvi a codi-drive/original.


## Evidència executada del delta 19/10/2026 — VIGENT

**PASS PHP 8.4.24:** runner real `sif/tests/run-uc088-worker-recipient-aliases-no-db.php` executat en un arbre local mínim amb els quatre fitxers exactes del repositori (`SharedSingleRecipientWorkerBoundary.php`, runner, `SifException.php`, `autoload.php`). Els quatre `git hash-object` coincideixen literalment amb els SHA GitHub: `9c415425e5f45e7e4fd3cb9730a46469cbbea676`, `87977c798f980ae8639a409e44dbc1cf206c93cc`, `666b776e462322f5112b52908a178e9a026cc979` i `90a706911186688d3f4e81cdcd3ef137dddadbd8`. **4/4 php -l PASS, runner 140/140 PASS (0 FAIL, exit 0)**.

**Control negatiu real:** substitució temporal únicament de la classe per l'exacte blob predecessor `d6c11a759b994f9cf1f86080b8769db68f48c124` (SHA reconstruït i verificat). Amb el mateix runner nou: **FAIL esperat**, exit 255, `PACK/item/billing: explicit singular recipient accepted`. Això acredita la regressió real corregida per a `billing`/`recipient` d'item, no una fallada de MySQL/Redsys. Restaurada la classe nova després del control.

**Evidència estructurada:** [2026-10-19-worker-singular-aliases-php84.json](../../../05-proves-i-evidencies/UC-088/2026-10-19-worker-singular-aliases-php84.json). **NO EXECUTAT:** tests integrats de la resta del checkout, SQL/locks, callback real i resultat de cua, fiscalitat i E2E. Aquest PASS és només del runner pur i de la classe exacta. Ni aquesta prova ni la presència del guard implementen N F1/1 CHARGE; la UC continua NO-GO i aquesta PR DRAFT sense merge/flags/deploy.


### Regressió existent reexecutada sobre el mateix delta (19/10/2026)

A més dels **140/140 PASS** del runner nou, s'ha reconstruït el runner preexistent `sif/tests/run-uc088-worker-single-recipient-boundary-no-db.php` sobre el mateix arbre local mínim, amb **blob Git exacte `0ce791f4089917ad3a9d1e71953d5351c0093fbe`** de main. `php -l` PASS i **33/33 PASS, exit 0**, conservant els casos monoreceptor, errors 409/422 i inscripcions anidades. **Dues suites pures executades: 173 assercions PASS en total**, amb possibles casos solapats (no són 173 escenaris independents). La classe i dependències compartides són byte-idèntiques als blobs PHP indicats en l'evidència JSON. Continua **NO EXECUTAT** el worker complet/MySQL/REDSYS/HTTP/AEAT/SMTP/hosting i, per tant, aquesta evidència no acredita el multireceptor executable ni el desplegament.


## Enduriment final del guard pur i evidència (20/10/2026 · VIGENT)

**Defecte executable reproduït:** `SharedSingleRecipientWorkerBoundary::assertSupported()` emprava `isset($snapshot['items'])` i `$inscription !== null`, de manera que `items: null` i `items[*].inscription: null` es tractaven com una absència vàlida i podien eludir la validació tipada de les dades congelades. **El control negatiu amb el blob anterior exacte** `9c415425e5f45e7e4fd3cb9730a46469cbbea676` falla a `PACK/items-null` (sortida 255). És un defecte **del guard pur**, sense evidència de cobrament fiscal real erroni.

**Correcció dins de la mateixa PR #1144, sense solapament amb #1099:** `array_key_exists('items', $snapshot)` i `array_key_exists('inscription', $item)` diferencien camp absent de camp present amb valor nul. Camps presents però nuls retornen **422** abans de `settleSharedConfirmedReceipt()`; camps legítimament omesos romanen compatibles; els mapes fiscals plurals explícits continuen retornant **409**. No s'ha alterat la política d'identitat del receptor ni habilitat un executor de diverses F1.

**SHA Git exactes del delta:** classe `4ad5a0d5d8c81117d559cb15e72971ac31a4100f`; runner nou `e469d4ce5e9df5284c02be80263ed528b4ffd68c`; runner preexistent de main `0ce791f4089917ad3a9d1e71953d5351c0093fbe`; `autoload.php` `90a706911186688d3f4e81cdcd3ef137dddadbd8`; `SifException.php` `666b776e462322f5112b52908a178e9a026cc979`.

**PASS local PHP 8.4.24, còpia mínima amb les cinc fonts byte-idèntiques al repositori:** 5/5 `git hash-object`; 5/5 `php -l`; **148/148** en `run-uc088-worker-recipient-aliases-no-db.php` + **33/33** en `run-uc088-worker-single-recipient-boundary-no-db.php`; **181 comprovacions pures PASS, 0 FAIL**. Restaurat el blob nou després de reproduir el FAIL esperat anterior. No equival a 181 escenaris independents ni a un E2E amb serveis reals. [Evidència JSON reproduïble](../../../05-proves-i-evidencies/UC-088/2026-10-20-worker-null-scope-pure-php84.json).

**NO EXECUTAT/AJORNAT:** checkout i suite completa de la resta de l'aplicació, MySQL/concurrència, Redsys/journal/worker/ACK, HTTP, PDF/QR, AEAT, SMTP i entorns. `main` revisat al tall `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` encara no inclou aquest delta (és DRAFT). #1099 manté en branca els contractes #1164/#1174 però **no executa N noves F1 amb un CHARGE**; captura per receptor, consentiment i validació fiscal continuen pendents. **NO-GO de la UC-088 global**. Sense merge, deploy, FTP, DDL, dades reals, secrets ni flags.


## Verificació del cablejat de producció · 20/10/2026 (addenda final del lot defensiu)

Afegit `sif/tests/run-uc088-worker-boundary-wiring-static.php`, blob Git **`57d55da836336543cbef5cdad3b0f2adbbee7a22`**, i integrat al workflow `uc088-shared-worker-failclosed.yml`. Aquest runner **no requereix BD**, inspecciona el fitxer executable real de main `SharedReceiptWorkerBridge.php` (blob `372d83d28ca4d642f71b93898dc75a066ced5b85`) i comprova l'ordre de: lectura intent → decode snapshot → guard fiscal SIF → selecció receptor → settlement. Comprova també que `assertSupported` rep `$frozenSnapshot` i `SOURCE_TYPE`, que només es crida una vegada `settleSharedConfirmedReceipt`, i que `SharedReceiptFiscalDocumentReader::projectLocked` es troba al callback precommit.

**PASS PHP 8.4.24 del delta exacte (7 fitxers PHP reconstituïts i verificats per SHA Git):** 7/7 lint, runner d'àlies **148/148**, runner existent del guard **33/33**, i nou runner estàtic de cablejat **14/14**. Total **195 comprovacions PASS, 0 FAIL**. Controls negatius reproduïts: (1) classe predecessora exacta `9c415425e5f45e7e4fd3cb9730a46469cbbea676` accepta `PACK/items-null` (FAIL esperat, exit 255); (2) en eliminar temporalment el hook del bridge en una còpia de treball, el runner estàtic detecta absència del guard (FAIL esperat, exit 255). Restaurats els bytes exactes després de cadascun. Evidència [2026-10-20-worker-null-scope-pure-php84.json](../../../05-proves-i-evidencies/UC-088/2026-10-20-worker-null-scope-pure-php84.json).

**Límit:** el test de cablejat és **estàtic**, no certifica l'ordre de tots els locks de MySQL ni el resultat real de `RedsysCallbackWorker`. El runtime actual manté el monoreceptor, sense executor N F1/1 CHARGE. `#1099` i `#856` són fronts propietaris de staging/consentiment i no se n'ha duplicat cap fitxer; la decisió de com identificar/confirmar cada receptor segueix **PENDENT DE DECISIÓ** i el tractament fiscal **PENDENT VALIDACIÓ FISCAL**. Les proves MySQL, Redsys, XML/AEAT, PDF/QR, SMTP/WEB, HTTP i hosting es mantenen expressament NO EXECUTADES. **No merge, deploy, FTP, DDL, flags ni dades reals.**
