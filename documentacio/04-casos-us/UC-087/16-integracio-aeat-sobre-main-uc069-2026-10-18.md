> **POSTMERGE (18/10/2026, VIGENT):** la **PR #1146 està FUSIONADA** a `main` amb merge commit `f6bb6fc926494f4ce4bb77bff9c37a749f186116`. Aquesta confirmació **SUPERADA PER #1146** només les expressions històriques «codi SIF en branca / pendent de merge» d'aquest dossier; **NO** supera els guards IDOtro OFF, la decisió fiscal parcial, les dependències propietàries ni les verificacions diferides. La #942 origen de codi es va tancar sense merge després de contrastar 8/8 PHP runtime i 7/7 runners contra main (13 blobs idèntics, 2 adaptats amb fallback Unicode UC069); la seva documentació històrica es conserva. Continua **UC-087 GLOBAL PARCIAL / NO-GO d'activació**, set endpoints UC069 a 503 i sense deploy/BD/flags. Vegeu l'[índex viu](README.md).

> **REVALIDACIÓ FINAL DE BRANCA (18/10/2026):** `main@055e37d75ff5981290f998a5560f0a9eaeb0a670` incorpora els canvis d'UC-051 posteriors al tall de base d'aquest dossier. La branca es reconcilia amb **merge commit `915ba19c99fca19602af302f34ecfcfc11ae9e77`** (dos pares: candidat UC087 i `main`) després de comprovar que **40 fitxers de main** i els **16 d'UC087** tenen **0 paths en solapament**; s'han preservat els 16 blobs. GitHub compara la PR amb main com **19 commits ahead / 0 behind** i només 16 fitxers d'UC087. Reexecutats localment els runners purs Git blob exactes amb PHP 8.4.24 `-n`: **35/35 XML**, **16/16 Unicode**, **4/4 lint** (autoload, guard, dos runners); són proves parcials, no equivalen a executar mapper/registre sobre checkout íntegre. Els 503 i IDOtro OFF es mantenen; **proves d'entorn i suite nativa completa ajornades expressament**. Aquesta revalidació no autoritza desplegament ni flags i no substitueix els SHAs històrics que segueixen.

# UC-087/16 · Integració selectiva del runtime fiscal sobre UC-069 ja integrada (18/10/2026)

> **ESTAT D'AQUEST LOT: CODI SIF RECONCILIAT EN BRANCA; NO FUSIONAT / NO-GO D'ACTIVACIÓ.** No equival a UC-087 sencera acabada: PAY, PDF, rectificació i identificació internacional continuen sota propietaris o decisions pendents. La verificació de checkout complet i d'entorns es manté expressament ajornada. No s'han executat migracions, flags, FTP, desplegaments, AEAT ni pagaments.

## 1. SHA, decisions i dependències

- **Base canònica:** `main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`. Conté UC-069 fusionada per **#1125**, merge `569ab4a566a066a446ffef265636c451f74da4ee`, i el dossier postmerge de #1136. Això **SUPERa PARCIALMENT** les referències històriques a UC-069 «només en #1067/#1073/#1083».
- **Propietari UC-087:** PR #942, HEAD revisat `6850eb349c9c1f521920d765205ebb3fbd6adce9`; origen selectiu dels guards i runners, sense fer rebase ni modificar la branca original.
- **Nucli pur #1063 i decisió #1065:** **ja a main** abans del lot; no s'han duplicat `FiscalRecipientIdentificationBoundary`, catàleg de països, diagnòstic NIF ni els seus runners bàsics.
- **Dependències no promocionades per aquest lot:** #945 UC-128 WEB/PAY i formularis, #928 UC-078 PDF/QR/custòdia, #880 UC-005 rectificatives, #856 F-01 PACK/GRUP, #976 manifest de release PAY. UC-069 operadora és **codi a main però les 7 rutes HTTP continuen 503**, amb seguiment de verificacions ajornades a #1134.
- **Decisió canònica:** `DEC-UC087-DADES-FACTURACIO-2026-10-16-01` (**ACORDADA PARCIALMENT**). Domicili amb país ES inicial modificable; el **tipus de document i el seu país són independents del domicili**. País FR amb NIF espanyol declarat no s'etiqueta automàticament com IDOtro. No inferir tipus del document, pagador o alumne. **IDOtro OFF per defecte en codi; cap activació o estat d'host verificat.** Tipus 07, cens NIF, CP no-ES, elegibilitat internacional i multireceptor **PENDENT VALIDACIÓ FISCAL / DECISIÓ**.
- Protocol consultat: `AGENTS.md`, registre de decisions, protocol del 11/10, README SIF/tests, dossier #942 i docs UC069 postmerge. No es substitueix cap acord per inferència.

## 2. Fitxers de runtime adaptats o promoguts

| Path SIF | main abans | Font #942 | Resultat en aquesta branca | Tractament |
| --- | --- | --- | --- | --- |
| `src/Aeat/FiscalMapper.php` | `a0b56530be7573c3c60828609d4cdd7a4149fe36` | `fa439b16f6f47334600e64b434f3285e323334db` | `bbed967d1d79c8f3505d347ff76003a1c5c2c558` | **Adaptat**: choice `NIF/IDOtro` de #942 i fallback UTF-8 `textLength` sense `mbstring` de UC069 conservat |
| `src/Service/InvoicePayloadValidator.php` | `bbab9fe1a2c88afec1203a556309fec4547df543` | `5291d8e23962342192dd4bfdc43650e323e74e7f` | `c49d163645327701a117341fae109233e5294a93` | **Adaptat**: XML i document F1/rectificatives + validador d'actor/rol UC069 amb UTF-8 preservat |
| `src/Aeat/FiscalSnapshotFactory.php` | `e8aa13be3d2e6305a0d3a83a2daf168a0f1351bf` | `b64369875d11693a5a56f4b269a28a33b90bb892` | **idèntic a #942** | **Promogut**: presència postal PDF, província ES, XML-safe, identificació i gate abans del freeze |
| `src/Aeat/RegistrationSnapshot.php` | `5fc0cbe0eea4c299b8016778b06488e6e9514d37` | `add111be29912d637bf6a1350acb7d26f799d164` | **idèntic a #942** | **Promogut**: repeteix la mateixa barrera fiscal abans de `previous(PDO)` quan arriba un snapshot preparat |
| `src/Service/FiscalTextXmlGuard.php` | `c1ef7bff110ba6864bebb650fbf64ee992d69808` | `e909bb94bb1af4f41c6726bfd42cf699ac527ef8` | **idèntic a #942** | **Promogut**: rebutja format Unicode `Cf` incrustat, no només camps totalment invisibles |

El mapper monetari modern, cèntims exactes, E1, controls UC069 d'evidència i signatures, propietat d'InvoiceService i escriptura SIF central **no s'han substituït per versions històriques**. `original/` i `codi-drive/` no s'han modificat.

### Dependències pures prèvies, ja consolidades

`sif/src/Service/FiscalRecipientIdentificationBoundary.php@18baaabd999c65a31ad5f10d9cb248bd982a3b3b`,
`sif/src/Aeat/AeatRecipientCountryCatalog.php@9a52221e441f0cf5f36d7eec1af5ab4cbb5a2180`,
`sif/src/Service/SpanishNifControlDiagnostic.php@7c58ccee07ae73fe7e8cf7ee73f387bc2ee47113`, `sif/src/autoload.php` i XSD AEAT versionat. El diagnòstic matemàtic **no és** comprovació censal ni autoritza rebutjar automàticament qualsevol identificador que no encaixi en la família implementada.

## 3. Recorregut i recuperació

1. **Entrades ja existents:** confirmació fiscal CURS/PACK/GRUP/REGAL WEB/PAY i intranet signada. Captura condicionada `id_type/id_country` WEB/PAY és del front **#945**; no s'afirma que les seves millores siguin main. La intranet UC004-V2 és a main per #1125 però segueix tallada pels HTTP 503.
2. **Validació central:** `InvoicePayloadValidator` preserva tipus/sèrie, actor/rol/trace UC069 i imports exactes. Per F1 i rectificatives permeses comprova `FiscalRecipientIdentificationBoundary::assertReadyToIssue`; `F2` manté l'excepció explícita de classificació de destinatari.
3. **Freeze abans de les escriptures:** `InvoiceRepository::createInvoiceGraph` utilitza `FiscalSnapshotFactory::freeze`; per factura completa exigeix nom/adreça/CP/ciutat/país tècnicament representables, província ES present i província no-ES opcional però segura quan es declara. No assigna per inferència valors acadèmics. Exigeix NIF/IDOtro classificat; el gate bloqueja IDOtro sense autorització.
4. **Última barrera abans de la cadena fiscal:** `RegistrationSnapshot::invoice` revalida també snapshots preconstruïts **abans** del SELECT de cadena `factura_registres`; `FiscalMapper` mapeja `Destinatarios.IDDestinatario.NIF` o choice `IDOtro`, sense alterar el càlcul de cents ni l'UTF-8/UC069. `RecordFactory/XmlCodec` i la persistència SIF existent generen registre, cadena, factura, línies i `fiscal_queue` dins el contracte transaccional preexistent.
5. **Documents i notificacions:** el PDF/QR de destinatari utilitza el snapshot immutable; les correccions de paritat/recovery de **#928** no s'han anticipat en aquest lot. Documents, cues AEAT i outbox són consumidors posteriors, no proves prèvies de legitimitat fiscal.
6. **Errors i recuperació:** 422 per identificador, text o domicili invàlids; 409 amb IDOtro desactivat o confirmació congelada divergent; 503 en endpoints UC004 no publicats. Abans de generar una nova intenció, permetre corregir/reconfirmar per la frontera propietària. Un `DS_ORDER`, pagament, factura o `fiscal_snapshot` ja congelat **no** es reescriu. Després d'emissió: rectificació/subsanació i conciliació bancària independent, mai refund/reemissió inventats.

## 4. Proves incorporades i executades

| Prova | Fitxer font en integració | Estat d'aquest lot |
| --- | --- | --- |
| XML 1.0 / Unicode i Cf | `sif/tests/run-uc087-xml-text-pure.php@3912793070469d7ad69f14ad0f2d30a0a9aaf316` | **35/35 PASS**, PHP 8.4.24 `-n`, fitxers exactes verificats amb `git hash-object`, checkout parcial sense xarxa/BD |
| Presència Unicode | `sif/tests/run-uc087-unicode-presence-pure.php@cff14219f94232bda3a592f5ec05021a0d0cef07` | **16/16 PASS**, PHP 8.4.24 `-n`, hash exacte |
| Lint de `autoload.php`, guard XML i dos runners purs | 4 fitxers reconstruïts exactament de Git blob | **4/4 PASS**, no lint de tot el runtime nou |
| Mapper AEAT / XmlCodec XSD | `sif/tests/run-uc087-aeat-mapper-no-db.php@bdad10345d2e72ff8771928a0354e5b7f8e8a1f2` | **NO EXECUTAT** en checkout complet; runner original promogut de #942 |
| Validació, freeze i registre abans de PDO | `sif/tests/run-uc087-issuance-boundaries-no-db.php@cd21fd33c7a719f6d72d6605bc800451f3eeca18` | **NO EXECUTAT** en checkout complet; runner original promogut de #942 |
| Contractes purs previs, tests SIF de regressió i UC069 | Main #1063 / #1125 | **NO REEXECUTATS en aquest lot**; no heretar PASS antics al HEAD actual |
| MySQL, Redis/Redsys, HTTP/TLS/HMAC, PDF/QR, XML AEAT E2E, SMTP, DEV/PRE/PROD | Entorn/operació | **NO EXECUTAT · AJORNAT**, sense considerar-ho FAIL de codi |

[Evidència JSON d'aquest lot: 51/51 proves PHP pures, 4/4 lint selectius i 16/16 contractes estàtics](../../05-proves-i-evidencies/UC-087/2026-10-18-integracio-main-uc069-evidencia.json). Els 51 PASS provenen de dues suites diferents sobre blobs exactes en checkout parcial, no del mapper/registre complet.

També es versiona `.github/workflows/uc087-fiscal-mapper-integration-offline.yml` per executar després 8.2/8.4, lint selectiu, purs `-n`, mapper XSD i barrera de registre amb PDO sense BD. **Un CI amb steps buits no acredita PASS ni FAIL PHP.**

La prova anterior de #1110 i el dossier 13 de #1063 s'incorporen íntegrament en aquesta PR; el seu relat de UC069 «en branques» queda **SUPERAT PER #1125**, no les evidències històriques datades. No es promocionen els dossiers antics 00–15 de #942 en bloc.

## 5. Pendents que no autoritzen bloquejar aquesta promoció acotada

- **#945**: captura/confirmació PAY i sessió amb `id_type/id_country`, `province` ES i recuperació (inclou CSP/nonce i pagador separat); integrar al seu front, no reimplementar.
- **#928**: documents PDF/QR, custòdia i paritat amb XML; no tocar renderer des d'aquesta PR.
- **#880**: lectura de la identificació de factura original i rectificatives; no substituir builder des d'aquesta PR.
- **#856** i UC088: consentiment per inscripció, executor fiscal N factures/1 CHARGE i política; conservar fail-closed.
- **#976**: manifest de publicació PAY, incloses dependències de UC069; codi a Git no acredita paquet executable al hosting.
- **PENDENT VALIDACIÓ FISCAL:** internacional IDOtro, tipus 07, NIF censal, CP no-ES i règim aplicable, sense obrir el gate.
- **Verificacions ajornades**: suite de checkout complet, dades/configuració/entorns, Redsys, AEAT, SMTP, PDF/QR, XSD integral, concurrència/rollback. Marcar clarament com NO EXECUTAT fins a la fase acordada.

**Resultat d'aquesta integració:** runtime central UC-087 amb UC069 preservat + regressions públiques + traça de procedència/documentació, preparats per revisar en PR DRAFT. **Ni merge ni desplegament autoritzats. UC-087 GLOBAL segueix PARCIAL / NO-GO.**
