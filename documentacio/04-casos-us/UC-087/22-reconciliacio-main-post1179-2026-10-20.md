# UC-087/22 — Reconciliació de main després de #1179 (20/10/2026)

**Tall verificat:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` (GitHub, 20/10/2026); `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`. Protocol `PROTOCOL-DECISIONS-2026-10-11.md@cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`, registre canònic i `DEC-UC087-DADES-FACTURACIO-2026-10-16-01` revisats. Aquest dossier **SUPERa PARCIALMENT**, només quant a *estat d'integració*, les capçaleres de `README.md` i UC-087/21 que deixaven #1179 en branca. No substitueix la seva traça, els blobs històrics ni les proves associades.

## Estat real de la integració

- **#1179 fusionada**: `ef588de92df445457fbe045758e20d40e88de737` → merge `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` (20/10 03:49:53 UTC). El commit integrat porta guards de `FiscalSnapshotFactory` i `InvoicePayloadValidator`, el runner central ampliat, cinc deltes CURS/GRUP/REGAL de #945, dos tests nous WEB/SIF i el workflow de verificació. **Ja no són implementació només en branca**.
- Ja a `main`: nucli pur #1063, regles #1065, fiscal AEAT #1146, dossier #1149, UC069 bloquejada #1125, confirmació CURS/GRUP/REGAL #1160, manifest #1166, PDF/QR #1170, rectificació amb receptor original #1172 i lectura/descàrrega #1177.
- **#942** tancada sense merge (fonts fiscals promocionades selectivament). **#945** oberta/DRAFT: només resta el seu lot no integrat; no substituir les millores de main. **#1006** oberta/DRAFT, propietària exclusiva de la pantalla, sessió/nonce i retorn PACK; al tall `head cde54dca58a8d6228811422c0f30f4f57b3b3e12`, `mergeable=true` segons GitHub, **NO fusionada**. **#856** oberta/DRAFT, propietària del multireceptor F-01; cap GO fiscal ni d'executor.
- **UC-087 global: codi central integrat, cobertura operativa PARCIAL / NO-GO.** No afirmar configuració real, publicació de la release, verificació fiscal ni execució de tests ajornats.

## Recorregut verificat per lectura de codi

1. **Captura:** PAY `sif/public/pay-web.php` → `PayWebRouter` → `sif/config/pay-web-routes.php` → POST `confirmarFacturacioAuto`, `confirmarFacturacioGrup` i `confirmarFacturacioRegal`; WEB `CourseBillingConfirmation`, `GroupBillingConfirmation` i `GiftBillingConfirmation` comproven la confirmació de dades, CSRF, token, sessió i nonce per les rutes corresponents. `FiscalRecipientIdentification` WEB manté còpies pures per canal, no un `require` cross-host.
2. **Traspàs / preflight:** policy SIF `CourseBillingConfirmationPolicy` revalida `billing`, pagador declarat separat, país de domicili diferent d'`id_type/id_country`. **Nom del receptor fiscal màxim 120 Unicode** a WEB, policy signada i HTML CURS/GRUP/REGAL; **pagador fins a 150** és un camp diferent. El valor inicial `ES` no infereix nacionalitat o tipus documental.
3. **Emissió:** `InvoicePayloadValidator::validate` rebutja classificació no canònica i postal/Unicode defectuós abans del camí de transacció ordinari; `InvoiceService` → `InvoiceRepository::createInvoiceGraph` → `FiscalSnapshotFactory::freeze` → `RegistrationSnapshot::invoice` → `FiscalMapper`. La comprovació fiscal de registre precedeix `RegistrationSnapshot::previous(PDO)`; `factura`, `factura_linia`, `factura_registres`, `fiscal_chain_state` i `fiscal_queue` són escriptures del SIF, no SQL legacy recuperable de `codi-drive`.
4. **Documents / recuperació:** `VerifactuFiscalPdfRenderer` contrasta identitat contra el snapshot AEAT, genera PDF/QR; `FiscalDocumentJobProcessor`, `document_job`, custòdia immutable i lector/descàrrega signats tenen tractament i reintents diferenciats. La rectificativa conserva receptor original o correcció expressa. Cua AEAT i notificacions són posteriors, **no** autoritzen modificar una factura ja emesa.
5. **Errors:** dades editables invàlides `422` amb nova confirmació vàlida; receptor congelat divergent o `IDOtro` desactivat `409`, tractament/conciliació sense escriptura fiscal antiga; 7 entrades UC069 `503` i tombstone legacy `410` preservats. `F2` continua sense exigir domicili complet però un nom informat no supera 120; `F1/R1/R3/R4` tenen guàrdies completes. No s'han executat HTTP, concurrència o PDFs reals.

## Matriu de procedència i acció

| Fitxer / lot | Estat en aquest tall | Acció |
| --- | --- | --- |
| `sif/src/Service/FiscalRecipientIdentificationBoundary.php` ↔ `web/inc/uc087/FiscalRecipientIdentificationBoundary.php`, catàleg AEAT i `SifException` equivalents | **Ja consolidat**; blobs parells idèntics, no dependència entre servidors | Preservar |
| `FiscalMapper.php@bbed967d`, `RegistrationSnapshot.php@add111be`, `sif/src/Service/FiscalTextXmlGuard.php@e909bb9` | **Adaptat / integrat** per #1146, amb UC069 intacte | No revertir des de #942 |
| `FiscalSnapshotFactory.php@c70f29b`, `InvoicePayloadValidator.php@2cc4823` | **Adaptat / integrat** per #1179; guard pre-PDO i paritat AEAT/PDF | No duplicar |
| `web/inc/CourseBillingConfirmation.php@b36e5a8`, `CourseBillingConfirmationPolicy.php@31f6d2c`, 3 pantalles | **Promocionat i integrat** per #1179 des de #945; límit 120 | Preservar límit pagador 150 |
| `web/pagina_confirmar_facturacio_pack.php@4d517d6`, `web/inc/PackBillingConfirmation.php@ef5c78e` | **Pendent de promoció** des de #1006; codi antic `main` no té recuperació 422 ni transport documental complet | Només PR propietària #1006 |
| `PackMultiRecipientFrozenRecipientGuard`, `PackMultiRecipientLockedCoverageRepository` | **En branca** #856; F-01 fa fail-closed | No activar, ni crear competidor |
| `codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php@ac472b2` → `web/realitzaPagamentAutomatic.php@25dec43` i REGAL `@6277446` → `@d4dad40` | **Adaptat** per gates i compatibilitat; no equiparar diferència a defecte | No promocionar fiscalitat antiga |
| GRUP `codi-drive/.../realitzaPagamentGrupAutomatic.php@1bf5776`, `original/web/...@4e78c6f` → `web/...@240bb67` | **Substituït** per verificació/revisió | No restaurar writers històrics |
| `original/web/pagina_confirmacio_inscripcio_automatic.php@63dd6b3` → `web/...@8aeea6f` | **Adaptat** | Mantenir WEB actual |
| Resta del legacy i possibles consumidors de `Service/AeatFiscalMapper` | **Pendent de determinar** fora de la ruta principal auditada | No fer eliminacions especulatives |

Les classificacions són puntuals per rutes/SHAs revisats; cap promoció en bloc d'`original` ni `codi-drive`. La mateixa cadena fiscal no té equivalent canònic en aquests orígens.

## Inspecció estàtica executada en aquesta passada

Inspecció programàtica de fonts GitHub **al SHA fixat**, sense checkout PHP complet: **17/17 comprovacions estàtiques PASS**, separades en **13 invariants presents** (ordre validador/freeze/registre, excepció F2, 120/150, HTML, paritat) i **4 reproduccions de mancança PACK** (POST sense `billing_id_type/id_country`, normalització anterior a CSRF de la funció `confirm`, absència de `422` i `maxlength` general de 180). **PASS d'una reproducció de defecte no significa PASS funcional de PACK.** Les cinc mancances funcionals detallades a UC-087/19 continuen al codi PACK de `main`; el propietari treballa a #1006. Cap `FAIL` d'execució PHP perquè **no s'ha executat PHP**. Evidència estructurada: `documentacio/05-proves-i-evidencies/UC-087/2026-10-20-post1179-main-static.json`.

**NO EXECUTAT / ajornat expressament:** runner SIF `run-uc087-issuance-boundaries-no-db.php`, tests PHP/Node `uc087_aeat_name_120_*`, suites completes de checkout, GitHub Actions amb passos reals, MySQL8 i rollback/idempotència, HTTP/TLS/CSRF/HMAC i host, Redsys/worker, fitxer PDF físic/QR/ACL, AEAT/XSD i SMTP. Resultats antics continuen essent evidència del seu SHA, no del nou main.

## Decisions i límits de lliurament

`DEC-UC087-DADES-FACTURACIO-2026-10-16-01` roman **ACORDADA PARCIALMENT**: país `ES` per defecte editable, receptor real separat de pagador, document i domicili independents. **PENDENT VALIDACIÓ FISCAL**: elegibilitat de `IDOtro`, tipus 07, NIF censal, CP no-ES i N receptors/1 CHARGE. `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` continua OFF; cap política nova. La geonormalització postal avançada d'UC128 i proves d'entorn ajornades es mantenen ajornades.

**Seguiment:** [issue #1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150), [PR propietària PACK #1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), [multireceptor #856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856). Aquesta passada només publica reconciliació i precisió documental; no exigeix ni autoritza merge, deploy, FTP, DDL, dades reals, activació de flags ni proves amb efectes.


## Segona passada · runner executable preparat i dependència F2 (20/10/2026)

**Test nou de regressió estàtica**: `sif/tests/run-uc087-postmerge-contract-static.cjs` (blob `6106ee6caf837fd96b3b5be91fc0e811bb10148d`), **fitxer propi de #1192**, no toca els runners/guards compartits amb #945. Exercita 15 invariants contra fonts canòniques completes del checkout: paritat WEB/SIF, validador abans de transacció, freeze/registre abans de cadena, Unicode 120 receptor i 150 pagador, formularis, flag IDOtro exacte, XML i PDF immutable. Invocació prevista quan s'aixequi l'ajornament operatiu: `node sif/tests/run-uc087-postmerge-contract-static.cjs`. No s'ha modificat cap workflow ni s'han activat suites ajornades.

**Execució estàtica efectiva i acotada:** s'ha executat **el codi JavaScript exacte del runner** en un V8 aïllat, amb les tres funcions Node `fs/path/assert` substituïdes per dobles de només lectura alimentats per **18 blobs exactes de `main@0e2d556e`**. Resultat **15/15 PASS, 0 FAIL**; compilació sintàctica V8 PASS. No és `node` natiu, ni un checkout complet, ni proves PHP/SQL/HTTP. Evidència: [JSON de runner i límits](../../05-proves-i-evidencies/UC-087/2026-10-20-post1179-v8-gitblob-runner.json). Les 17 inspeccions anteriors són un conjunt diferent; no atribuir a PHP els 32 PASS estàtics.

**Pendent nou identificat, propietari #945, sense implementació competidora:** `FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration()` sobre **F2 preconstruït** comprova longitud 120 d'un `billing.name` existent però no `FiscalTextXmlGuard::hasMeaningfulXmlCharacters()`; la via directa `RegistrationSnapshot::invoice()` passa després a `previous(PDO)`. El validador d'entrada ordinari `InvoicePayloadValidator` sí valida aquest nom, de manera que el possible bypass és **concretament per snapshots directes**, no una emissió real demostrada. Afegir proves negatives de nom F2 U+FFFE/espais Unicode/tipus incorrecte i PDO tripwire **abans** de tocar el guard. Preservar l'excepció F2 sense domicili i el nom vàlid 120. Fitxers i prova traslladats a [#945, comentari 6285121304](https://github.com/orgmeriemprismacat-del/verifactu/pull/945#issuecomment-6285121304); #945 segueix modificant factory/validator/runner, així que **no s'ha creat cap canvi de producció rival a #1192**. Estat: **PENDENT DE CONFIRMACIÓ FUNCIONAL I CORRECCIÓ DEL PROPIETARI**.

**Abast final d'aquesta branca:** documentació actualitzada, runner estàtic nou, evidències reproduïbles i dependències assignades. El codi de producció central de #1179 ja és main; PACK #1006 i multireceptor #856 segueixen DRAFT. **No és GO per integrar globalment UC087, validar fiscalitat internacional ni desplegar.**


## Tercera passada — prova negativa de la prova estàtica (20/10/2026)

La branca publica **`sif/tests/run-uc087-postmerge-contract-selftest.cjs@7188345dc57f0df77fcc5a20676bc1d65d55bf14`** per verificar que el runner independent detecti regressions, i no només que accepti el `main` conegut. No modifica cap font de producció ni els runners centrals propietaris #945. El self-test executa la prova base de 15 invariants i **8 mutacions efímeres només en memòria**, sense escriure cap fitxer: ruptura de paritat WEB/SIF, eliminació del preguard a validador, absència de preguard a registre, pèrdua del límit F2, relaxació 120/150, canvi del gate IDOtro OFF i desaparició de la comprovació d'identitat PDF. La mutació del gate IDOtro altera les **dues còpies** WEB/SIF conjuntament per mantenir la paritat i obligar a comprovar el gate concret.

**Evidència de la passada:** [2026-10-20-post1179-mutants-v8.json](../../05-proves-i-evidencies/UC-087/2026-10-20-post1179-mutants-v8.json) — **9/9 PASS** (base + 8 mutacions detectades) amb JS exacte executat sota V8 aïllat i lectures en memòria de fonts GitHub exactes. El primer control de mutació va detectar un problema en el propi test (paritat saltava abans del gate específic), corregit i reexecutat amb totes les mutacions PASS. També s'ha corregit la verificació de missatges d'excepció entre realms de `vm` per compatibilitat futura amb Node.

**No confondre:** aquesta execució **no és Node natiu sobre un checkout complet**, ni PHP, MySQL, HTTP, Redsys, PDF físic o AEAT. Les proves ajornades romanen ajornades. Quan s'autoritzi la fase nativa, executar en un checkout complet i sense efectes:

```bash
node sif/tests/run-uc087-postmerge-contract-static.cjs
node sif/tests/run-uc087-postmerge-contract-selftest.cjs
```

Amb això queden disponibles tant el control positiu com el control negatiu dels invariants a la PR de reconciliació. L'UC global no és una implementació tancada sense #945, #1006, #856 i verificació fiscal/d'entorn.


## Quarta passada — cobertura de mutacions de tots els invariants (20/10/2026)

**Implementació publicada a la mateixa PR #1192, sense codi runtime nou:** `sif/tests/run-uc087-postmerge-contract-selftest.cjs` s'ha ampliat de 8 a **15 mutants negatius** (un per cadascuna de les 15 assercions del runner `run-uc087-postmerge-contract-static.cjs`). Commit `f262afa5bb0c1550d483180a6f47300715fbe7b7`; blob `52a2adc7ff8908fc3f67778db13fea07e5c8acd4`. Els set controls addicionals cobreixen paritat del catàleg de països XSD, paritat de `SifException`, validació abans de transacció a `InvoiceService`, guard abans de freeze, `FiscalMapper` 120 Unicode, `maxlength` fiscal GRUP i rebuig dels controls Unicode `Cf` de l'XML. Cada mutant apunta a una asserció diferent; el mutant d'IDOtro canvia dues còpies pures alhora per evitar un positiu espuri de paritat.

**Prova realment executada en aquesta passada:** el JavaScript exacte d'ambdós fitxers de test s'ha executat amb l'avaluador V8 aïllat contra **20 continguts GitHub reals** (18 PHP de `main@0e2d556e` + 2 JS de #1192); els equivalents de `node:fs`, `node:path`, `node:assert/strict` i `node:vm` s'han proveït en memòria, només lectura. Resultat **16/16 PASS: 1 baseline + 15 mutants negatius detectats, 0 FAIL**. Evidència nova immutable d'aquesta passada: [2026-10-20-post1179-15-mutants-v8-20261020.json](../../05-proves-i-evidencies/UC-087/2026-10-20-post1179-15-mutants-v8-20261020.json). Els **9/9 PASS V8** documentats a la tercera passada continuen essent històrics del blob anterior; no se sumen ni es presenten com a PHP.

**Limitacions i portes intactes:** aquest resultat **no és una execució Node nativa** ni un checkout complet; els dobles no reprodueixen necessàriament la semàntica de timeout de `node:vm`. Tampoc són proves PHP, DB, HTTP, Redsys, PDF/QR ni AEAT. Les proves natives i d'entorn expressament ajornades a [#1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150) **continuen NO EXECUTADES**. El possible F2 preconstruït amb XML invàlid continua com a defecte pendent del propietari **#945**, PACK com a **#1006** i multireceptor com a **#856**: cap fitxer de producció rival, cap política fiscal nova. La branca #1192 queda **implementada pel que fa al seu lot autònom** (documentació + proves estàtiques positives/negatives) i **NO-GO global d'UC087**, sense merge, desplegament ni activacions.


## Cinquena passada — tres camins d'emissió fiscal i cobertura negativa completa (20/10/2026)

**Defecte del runner de regressió detectat i corregit en aquesta branca, no del runtime:** l'assercció genèrica de validació prèvia a transacció només comprovava la primera ocurrència textual d'`InvoiceService::issueInvoice`. Això deixava fora la via `issueCourseInstallmentInvoice` i la validació del payload de factura nova al `settleSharedConfirmedReceipt`; una regressió en aquests mètodes podia escapar del test. S'ha acotat la cerca per mètode i s'han afegit dos invariants nous, amb dues mutacions negatives específiques en el `InvoiceService.php` real. El control compartit comprova l'ordre respecte de seqüència i `createInvoiceGraph`, **no afirma que no hi hagi lectures o locks de BD previs**.

- **Implementació Git publicada:** commit [`86836f00e9b3481d9ce7a259698b931369c46581`](https://github.com/orgmeriemprismacat-del/verifactu/commit/86836f00e9b3481d9ce7a259698b931369c46581) sobre #1192. Runners de branca `run-uc087-postmerge-contract-static.cjs@e87de0c5b9c33ec257675e85e3ff386090f4e627` (**17 invariants**) i `run-uc087-postmerge-contract-selftest.cjs@f5d63020a76b971c71848ae09d9381b953c5d584` (**17 mutants**).
- **Execució real i delimitada:** codi exacte dels dos runners sota avaluador **V8 aïllat** amb dobles exclusivament de lectura per a `fs/path/assert/vm`; **20 textos i SHA Git exactes** extrets del repositori (18 PHP de `main@0e2d556e`, 2 JS de la branca). **18/18 PASS = 1 baseline + 17 mutants interceptats; 0 FAIL.** Evidència i inventari SHA a [2026-10-20-post1179-17-invariants-v8-shas.json](../../05-proves-i-evidencies/UC-087/2026-10-20-post1179-17-invariants-v8-shas.json).
- **Històric:** 15/15 runner V8 i 16/16 selftest V8 de les passades anteriors continuen com a evidència immutable dels seus blobs, **SUPERATS** únicament en cobertura estàtica pel nou runner; cap dada del HEAD anterior es reetiqueta com a PHP natiu ni E2E.
- **NO EXECUTAT / ajornat expressament:** Node CLI en checkout complet, PHP, PDO/MySQL8, concurrència, HTTP/TLS/HMAC/CSRF, Redsys, AEAT/XSD, PDF/QR físic, SMTP, DEV/PRE i desplegament. Els dobles V8 no són una execució de `node:vm` real ni asseguren semàntica completa del PHP. L'issue [#1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150) continua intacte.
- **Propietats i pendents:** guard de nom F2 preconstruït #945, pantalla/nonce/422 PACK #1006, multireceptor #856 i criteris fiscals IDOtro/07/NIF censal/CP no-ES encara no integrats o no aprovats. No crear implementacions rivals ni aixecar flags. **La implementació de la branca #1192 dins el seu abast queda coberta, no l'UC-087 global.** No merge, FTP, DDL, pagament ni activació.


## Sisena passada — eliminar falsos PASS de guards PHP comentats (20/10/2026)

**Debilitat real del test estàtic, no error fiscal PHP demostrat:** buscar amb `includes()/indexOf()` permetria donar per existent un guard retirat funcionalment però conservat com a comentari de font. La regressió **no podia provar execució PHP** i aquesta limitació era especialment important a l'entrada `InvoiceService::issueInvoice`, l'excepció F2 de `FiscalSnapshotFactory` i el control Unicode `Cf` de `FiscalTextXmlGuard`.

**Implementat en aquesta mateixa branca sense tocar runtime:** [commit `7054a7b826f29854341280527cefa3bf704c5910`](https://github.com/orgmeriemprismacat-del/verifactu/commit/7054a7b826f29854341280527cefa3bf704c5910) afegeix un filtre lèxic `activePhp()` al runner: ignora comentaris PHP `//`, `#`, `/* ... */` sense esborrar les cadenes entre cometes necessàries per als missatges i regex. La paritat de les tres còpies pures WEB/SIF continua comparant **blobs crus**, no text filtrat. L'autoprova afegeix **3 mutants de comentari** als 17 originals, sense crear 3 invariants nous ni declarar que això sigui un parser PHP general. Blobs nous: runner `12d8df6c7d4d490f394a5fa554a6f07ce3d6cbbf`; autoprova `787680e2f5b9d9254382ecf34a7bf9980817d59a`.

**Verificació executada estrictament acotada:** JavaScript exacte dels runners sota V8 aïllat, amb `fs/path/assert/vm` substituïts per dobles de lectura alimentats per **20 blobs reals GitHub** (18 PHP main + 2 JS branca): **21/21 PASS** = 1 baseline amb 17 invariants + 17 mutants previs + 3 nous mutants de codi comentat. Cap prova Node nativa; no hi ha execució de PHP, BD, HTTP, PDF, Redsys, AEAT ni proves d'entorn. [Evidència JSON SHA exactes](../../05-proves-i-evidencies/UC-087/2026-10-20-post1179-comment-bypass-v8.json).

**Vigència:** els 18/18 PASS de la cinquena passada són històrics del runner anterior i queden **SUPERATS quant a cobertura del contracte estàtic**, no quant a funcionalitat. La comprovació lèxica no garanteix semàntica PHP ni substitueix el PHP CLI/Node natius expressament ajornats a #1150. Persistència fiscal, error i recuperació real, F2 owner #945, PACK owner #1006, multireceptor #856 i decisions internacionals continuen pendents, **UC-087 global NO-GO**. La branca pròpia manté zero deltes de producció, cap merge, desplegament ni activació.

## Addenda de compatibilitat amb la decisió UC-088 integrada a main (20/10/2026)

El nou [registre DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT](../../../00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md) consta a `main@829ac867d93b27bafeba83ed4f626545774589dc`. Aclareix de forma **ACORDADA FUNCIONALMENT** que cada pagament/`UUID_PAYMENT` té **un sol receptor fiscal**; quan les compres del mateix `IDPAG` requereixen receptors diferents, es fan **pagaments fraccionats per receptor**, amb `DS_ORDER`, import, evidència i assignacions independents. La interpretació històrica d'**un sol CHARGE per receptors diferents queda SUPERADA PARCIALMENT**. Les cites més amunt a «N F1/1 CHARGE pendent decisió» són una foto del SHA anterior; **no s'han d'executar ni aprovar** per al cas de diferents receptors.

En aquesta reunificació `#856` no es pot fusionar íntegrament sense revalidar el seu preflight i guard de múltiples receptors contra aquest nou contracte; la seva base està desactualitzada i el tractament fiscal de pagaments de tercers segueix pendent. `#1006` és la propietària del retorn PACK i també ha de conservar la identitat fiscal d'un únic receptor en el pas concret de pagament. Aquesta addenda només concilia documentació i **no promou runtime**, flags ni proves d'entorn.
