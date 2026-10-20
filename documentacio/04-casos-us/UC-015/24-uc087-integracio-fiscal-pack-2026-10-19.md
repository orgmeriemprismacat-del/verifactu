# UC-015 / UC-087 — consolidació fiscal PACK del 19/10/2026


## Verificació preparada a CI, no executada (19/10/2026)

S'han ampliat dos workflows del front PACK propietari, sense modificar la política fiscal ni habilitar flags:

- `.github/workflows/uc015-pack-billing-session-isolation.yml@9068029ed384382005c53b0a8007273975a27ff9`: inclou en el filtre de canvis la pantalla, el helper UC087, la política signada, els manifests i els nous tests. Quan l'execució sigui possible, farà `node --check` i `node web/tests/uc087_pack_fiscal_screen_wiring_no_db.cjs`, més `php -l` i `php sif/tests/run-uc087-pack-signed-boundary-no-db.php` amb dades sintètiques.
- `.github/workflows/uc015-pack-verified-return.yml@43aa417924e22ef9c990da419b5e5c3c11234a90`: afegeix el preflight estàtic del manifest reconciliat `sif/tests/run-uc015-pack-manifest-parity-main-no-db.cjs` al filtre i als passos amb `node --check`.

**Resultat efectivament observat:** 10/10 comprovacions **estàtiques de fitxers i ordre del cablejat** PASS; cap un d'aquests tests PHP/Node s'ha executat en aquesta sessió. Els workflows de GitHub Actions de la PR reconciliada mostren `failure`, però els jobs consultats de SIF checks i manifest tenen **zero passos executats**, i no permeten inferir un error de codi ni una validació superada. Causa externa d'execució per diagnosticar.

**Criteri d'integració:** PR #1006 reconciliada a Git (`0 behind, mergeable=true`) però resta **DRAFT/NO-GO de merge** fins que CI sigui executiu i es pugui verificar el recorregut complet amb dades sintètiques en entorns autoritzats. No activar Redsys, AEAT, IDOtro ni pagaments productius per aquest canvi.

## ESTAT CANÒNIC POSTRECONCILIACIÓ (19/10/2026 21:50 Madrid)

**Git reconciliat, codi encara NO integrat a main.** La branca #1006 és ara `b724686056b91f1e0af7d9787d6050950a9d0b5c`, després del merge commit `abd48e838c49b8e3c1e22fa552e9a7cbea0862f3` (pares: owner `b0b729f33cb04b3d2ed8c50ba04a9814e44893f3` i `main@2e896a69ed75921cf65d157b1264f8590341eec5`). **0 commits behind, 48 ahead, mergeable=true; DRAFT.** Les fotografies de 302 behind / mergeable=false que apareixen més avall són **HISTÒRIQUES / SUPERADES** en l'estat Git, no en verificació funcional.

**Contrast complet, no parcial:** arbre Git recursiu 19.966 fitxers blob; comparar `base..owner` amb `main` i l'arbre de merge detecta exactament 111 modificacions històriques del front, de les quals 21 ja són idèntiques a main, 88 són deltes propis i 2 són els manifests conciliats. **0 paths/SHAs inesperats**, cap fitxer aliè perdut. L'únic commit posterior a la conciliació (`b724686`) actualitza el dossier de procedència.

**CI sobre `b724686`: BLOQUEJAT / NO PROVAT.** Workflows GitHub Actions en estat `failure`, però almenys els jobs `UC087 WEB PAY manifest composition offline / manifest-no-db` i `SIF checks / php-and-sif-tests` informen **0 steps**: no hi ha evidència d'assericions PHP, Node ni E2E executades. No atribuir aquestes fallades a lògica fiscal ni marcar proves PASS. No s'ha establert la causa infraestructural exacta; cal diagnosticar-la abans d'autoritzar el merge. No s'executen proves externes, AEAT, Redsys ni hosting.

**Decisió d'integració:** tot i ser GitHub-mergeable, **NO-GO de merge de #1006 a main** mentre els checks no arrenquin, el checkout no s'hagi verificat i les dependències fiscals/multireceptor continuïn pendents. `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` segueix OFF; no canvis de flags/DDL/FTP/deploy. La #1179 conserva separadament guards de F1/F2 i regressions no executades.

---


## Reconciliació efectiva amb main — 19/10/2026

**Aquesta secció SUPERa les fotografies històriques de 302 commits behind, mergeable=false i manifest SIF incomplet que figuren més avall al dossier.** S'han comparat les 3 instantànies de l'arbre Git complet: base comuna `2257d198e81bf408697a80a2d7fa8530ca269153`, main `2e896a69ed75921cf65d157b1264f8590341eec5` i PACK owner `b0b729f33cb04b3d2ed8c50ba04a9814e44893f3`. **111 fitxers propietaris diferents de la base**: 88 exclusius PACK, 21 amb blob ja idèntic a main, 2 manifests divergents però **conciliats selectivament** (`sif/config/pay-domain-deployment.json` i `sif/config/pay-web-dependencies.json`). No hi havia cap eliminació de fitxer atribuïble al propietari.

S'ha construït sobre l'arbre exacte del main `12cc1e74e4843dcc7f6fd946b56f555fb83e7342` un arbre Git de fusió `dc06b05825fb0eacf21e5a86c4b440e0a5ecfc03`: 90 blobs candidats per canvis PACK no coincidents; es preserven els altres fitxers de main **sense substitució**. La comparació postconstrucció de **tots els fitxers blob** ha verificat **111/111 canvis propietaris preservats, 0 pèrdues de main fora del delta, 0 fitxers inesperats i 0 truncaments**. El merge commit real `abd48e838c49b8e3c1e22fa552e9a7cbea0862f3` té dos pares (HEAD owner anterior, main exacte), s'ha actualitzat la branca PACK sense `force` i amb verificació del HEAD esperat.

**Estat Git verificat immediatament després:** #1006 `mergeable=true`, **0 behind**, 47 commits ahead, 90 fitxers al diff respecte de main. **Això és un merge de main CAP A LA BRANCA #1006; NO és un merge de #1006 cap a main.** La PR continua en DRAFT per decisions de verificació i operació; no es pot declarar integrada, provada ni desplegada. La PR #1179 és una altra candidata independent.

**Controls automàtics:** després de la reconciliació GitHub ha generat workflows de PR que mostren estat `failure`, però els jobs consultats (UC-015 PACK billing session isolation, UC-015 PACK verified return, UC087 fiscal mapper integration offline, PAY domain boundary i UC-015 SIF pack checks) tenen **0 passos (`steps=[]`) i no tenen runner assignat**. Es tracta de **CI no executada** segons les evidències consultades; no és un resultat funcional PASS ni es pot atribuir un error de PHP a aquest estat. **No s'ha llançat manualment cap suite** ni executat PHP, Node, MySQL, Redsys, AEAT, HTTP, navegador o E2E en aquesta sessió.

**Decisió de fusió a main:** **ENCARA NO PROCEDENT.** És codi que governa pagaments i facturació, amb 90 fitxers de delta, camps i callbacks nous, i no hi ha proves natives reproduïbles completades al HEAD reconciliat. Mantenir-lo en DRAFT/NO-GO, completar verificació offline i d'entorn en fase autoritzada, consultar decisions fiscals pendents, i només llavors proposar el merge de #1006 a main. Cap DDL/FTP/deploy/flags/producció.



**Estat: IMPLEMENTAT EN BRANCA #1006 / NO INTEGRAT A MAIN / NO PROVAT NATIVAMENT / NO DESPLEGAT.** Base principal contrastada: main 2e896a69ed75921cf65d157b1264f8590341eec5. Font propietària de pantalla #945, HEAD 23902df5ad53ba7a24cdbb60f2a638305459caaf, blob daa7bdfb8f7c3777da582cc6c270361de382e48f. Branca PACK #1006 iniciada per aquesta conciliació a 28e236bfa70359691fd664d2da8196ad9a838f68.

## Decisió i abast

DEC-UC087-DADES-FACTURACIO-2026-10-16-01, DEC-UC128-MINIM-2026-10-16-01 i DEC-PAY-BILLING-CONFIRM-2026-10-12-01. El país postal ES és editable i independent del tipus de document; el pagador declarat no és el receptor fiscal. IDOtro continua OFF; no s'han aprovat tipus internacionals ni multireceptor. La longitud de NombreRazon fiscal AEAT és de 120 caràcters Unicode, separada dels 150 del nom del pagador declarat.

## Promoció selectiva executable a la branca propietària

- web/pagina_confirmar_facturacio_pack.php: del candidat #945, ara blob 7509c012d0391acb295c96a947b8bbd811f8158d, amb POST tipat id_type/id_country, resum i selector escapats, recuperació editable 422, declaració explícita del helper i maxlength 120 per al nom fiscal.
- web/inc/PackBillingConfirmation.php: blob 7ae552373cf04f981f6d4a3782d21846d178e9d5; conserva el guard CSRF/scope per IDPAG i la revocació del nonce prèvia a normalitzar, afegeix la validació server-side de 120 Unicode després del CSRF.
- web/inc/CourseBillingConfirmation.php: actualitzat byte-a-byte des del main post #1160, blob 536cd1d63a32a5682fde8887bd900735866190a7.
- web/inc/FiscalRecipientIdentification.php i tres còpies WEB de UC087 (FiscalRecipientIdentificationBoundary, AeatRecipientCountryCatalog, SifException): copiats exactament del main, blobs 2e052b4e5317d9d677f5b82fa99720d3ed908dc0, 18baaabd999c65a31ad5f10d9cb248bd982a3b3b, 9a52221e441f0cf5f36d7eec1af5ab4cbb5a2180 i 666b776e462322f5112b52908a178e9a026cc979.
- sif/src/Service/CourseBillingConfirmationPolicy.php: revalidació signada normalitzadora de main byte-a-byte, blob e648ec6c54c94e5810fbf4bb643f94fb985dd0b9, utilitzada per PackBillingConfirmationPolicy.
- sif/config/pay-domain-deployment.json i sif/config/pay-web-dependencies.json: quatre helpers UC087 nous inclosos selectivament, respectant les entrades PACK antigues. Blobs 98caac68a1eb3a649fa3cabed8da844379144e67 i 710cbd52c4cb274d137d7850b7d6404d41512142.
- Proves noves/ampliades: web/tests/uc015_pack_billing_confirmation_test.php amb 120/121 Unicode, NIF espanyol de domicili FR, IDOtro OFF i invalidació de nonce (blob 905c4954eccba45fcc733ea8a0901c0535639b7e); nou web/tests/uc087_pack_fiscal_screen_wiring_no_db.cjs amb 8 contractes estàtics (blob 9b5a63267b2cb0aa29a39f64c1bae58b0ba36451).

## Segon guard: recepció signada SIF del PACK

S'ha reforçat la mateixa PR propietària en sif/src/Service/PackBillingConfirmationPolicy.php, blob 6855ab924046afc4534f1f8bbf8898989e210b9a: després de normalitzar la confirmació signada amb CourseBillingConfirmationPolicy, compta el nom del receptor fiscal en Unicode i rebutja més de 120 (422) **abans de validar/completar el snapshot PACK**, independentment de la pantalla PAY. No restringeix el nom del pagador declarat i no activa IDOtro.

Runner pur nou sif/tests/run-uc087-pack-signed-boundary-no-db.php, blob 52cd0284e1c5a2f8f7d9f059decb87d8604f69f2: dos valors vàlids de 120 (ASCII i Unicode), dos rebutjos de 121, NIF espanyol amb domicili FR, i IDOtro OFF que ha de produir 409. Aquestes 6 assercions estan **PREPARADES, NO EXECUTADES**; el test simula el flag OFF amb restauració de l'entorn del procés només per a la fixture. S'han contrastat estàticament 14 condicions addicionals, 14/14 PASS ESTÀTICS. No confondre-les amb proves natives.

## Conciliació addicional de dependències integrades a main (19/10)

**Revisió de manifest per conjunts, sense rebase ni merge:** el manifest de main conté 964 SIF, 124 WEB i 676 runtime WEB. El manifest propietari anterior tenia 956 SIF, 124 WEB i 677 runtime (conservant l'entrada additiva `inc/PrismaPayUrls.php`). A la branca #1006 s'han copiat, **byte-idèntics del main**, els vuit fitxers SIF que faltaven (UC069, documentació segura i quarantena Redsys):

- `src/Service/DocumentDownloadId.php@cf176e66eaf32766dbe02c658b9734b73e9cdc2e`
- `src/Service/RedsysSignedCallbackReviewService.php@14e98d9f262d1111ee537e4f27583c0ee9e58078`
- `src/Repository/InvoiceBeforePaymentFiscalConfirmationRepository.php@a9ec5a15c73132ce6278ec5548192f48fee67658`
- `src/Service/InvoiceBeforePaymentEvidenceSchemaPreflight.php@26c051dc0e8676f304b2729f819cbe3313489050`
- `src/Service/InvoiceBeforePaymentFiscalConfirmation.php@fccfa294df1a73667da7873f5b6bebe1958afe4a`
- `src/Service/InvoiceBeforePaymentFiscalConsentGate.php@34931684362d06c39f271065af90eb626f49f66d`
- `src/Service/InvoiceBeforePaymentProvinceInput.php@9980a7dd7e15931ae999e6cad2f5d572d5611483`
- `src/Service/InvoiceBeforePaymentRecipientInput.php@e0b099062de927610ecf9712731f6d4d2661aa0c`

Manifest resultants: `sif/config/pay-domain-deployment.json@1e72fcc2c21d536ae8fa005475ba7a052b8f7fbe` amb 964/124/677. `sif/config/pay-web-dependencies.json@710cbd52c4cb274d137d7850b7d6404d41512142` conserva totes les 76 dependències de main i 5 del retorn PACK. No s'ha substituït cap servei UC069 amb una implementació pròpia.

**Comparació de subarbres Git (base històrica / main / owner):** les col·lisions a `sif/src/Service`, `sif/src/Repository` i `web/inc` que afecten aquests fitxers s'han revisat i les còpies comunes promogudes tenen el **mateix blob que main**. L'endpoint Redsys `sif/public/api/redsys/callback.php@9f9f95b3a0851f1847fb673dec18ba3057570de7` i `course-intent.php@8e69e167f7a1c452c6b13c8667bc4d9889d587ce` no havien estat modificats pel propietari des de la base: s'han actualitzat byte-idèntics a main. `pack-status.php` i la lògica PACK propietària s'han preservat sense alterar.

**Nucli fiscal CANÒNIC integrat a main, ara copiat a la branca #1006 només com a dependència:** `InvoiceService.php@a00aad30f5e1f9768c989f8b39d1e9677742a80d`, `InvoicePayloadValidator.php@c49d163645327701a117341fae109233e5294a93`, `FiscalSnapshotFactory.php@b64369875d11693a5a56f4b269a28a33b90bb892`, `RegistrationSnapshot.php@add111be29912d637bf6a1350acb7d26f799d164` i `FiscalMapper.php@bbed967d1d79c8f3505d347ff76003a1c5c2c558`. El guard suplementari **de #1179 continua únicament a #1179**, no s'ha duplicat a #1006.

**Runner nou només PREPARAT:** `sif/tests/run-uc015-pack-manifest-parity-main-no-db.cjs` comprovarà l'existència dels vuit fitxers, els quatre helpers fiscals, les cinc dependències pròpies de retorn PACK i els endpoints Redsys compatibles. **NO EXECUTAT**.

**Bloqueig restant:** #1006 encara és DRAFT i GitHub marca **mergeable=false**, amb **302 commits darrere de main** i codi de múltiples UC desenvolupat posteriorment. El manifest complet en paths i alguns blobs actualitzats **no equivalen a rebase/merge del main ni a paritat de tot el codi**. Cal l'auditoria de conflictes restants, proves PHP/Node/MySQL/Redsys i revisió d'activació quan s'autoritzi. Cap desplegament ni SQL/DDL/flags.

## Resultats i NO-GO

Inspecció de continguts i ordre de codi feta: **19/19 controls ESTÀTICS PASS**. Cap PHP, Node, MySQL, Redsys, AEAT, HTTP, navegador ni E2E executat. Els 19 controls NO demostren un checkout funcional.

El diff de GitHub entre #1006 i main és DIVERGENT: **27 commits ahead / 302 commits behind**, i GitHub informa **mergeable=false** al tall revisat. La branca #1006 és anterior a main; **després de la promoció selectiva de dependències el manifest SIF ara conté 964 fitxers igual que main**. Això resol l'absència dels vuit fitxers, **no la divergència d'historial ni la fusió**. NO copiar main en bloc ni declarar la release actualitzada; cal reconciliar els deltes i repetir la inspecció de dependències. Les proves de dos IDPAG i revocació de nonce, les validacions fiscals signades, el cobrament Redsys i la custòdia continuen pendents. El cas de diversos receptors amb un càrrec correspon a #856 i decisió fiscal pendent.

La PR #1179 manté independent la implementació de guards centrals UC087; no s'ha duplicat el runtime fiscal. Cap merge, desplegament, DDL, FTP, secret o activació de flag. Seguiment d'entorn a issue #1150.
