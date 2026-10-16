# UC-087 · Identificadors invisibles: implementació coordinada i traça exacta

**16/10/2026 · IMPLEMENTAT EN CANDIDATES / NO-GO global.** Continuació del dossier [06](06-presencia-utf8-i-estat-main-2026-10-16.md), sense barrejar codi de branca amb main ni activar l'emissió internacional.

## SHA i autoritat

- `main` llegit i fixat: **23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c**.
- #942 estava a **d9e56b664961bf33c0839943b0dd269a28196b65** en iniciar aquest lot. La PR continua draft i divergida del main; no s'ha fusionat ni rebasat.
- Codi canònic: `sif/src/Service/FiscalRecipientIdentificationBoundary.php` de #942, **blob 33ebfedaddca438fd23169f72bd800b370953c93** publicat per `265f680300c7955d6552e39ed9ee016f1c8d14a5`. Abans era **b83f70603bc935ead72e357b34b1b40fb2ab7f5b**.
- Les còpies que requereixen els dos servidors i el builder de rectificatives tenen **el mateix blob 33ebfed...**, comprovat després de cada escriptura:
  - #945 `sif/src/Service/FiscalRecipientIdentificationBoundary.php` — `153929fb24fcaebc90579969ff166af69e3ccd9b`.
  - #945 `web/inc/uc087/FiscalRecipientIdentificationBoundary.php` — `eff55b7389fc22a39b3233f5d95f423377832242`.
  - #880 `sif/src/Service/FiscalRecipientIdentificationBoundary.php` — `c6c3707d28ef35bf364b19849d0fdb9f150e09b2`.
- `AeatRecipientCountryCatalog` també es manté idèntic entre #942/#945/#880 (blob **9a52221e441f0cf5f36d7eec1af5ab4cbb5a2180**). No es reinstaura cap font `original/` o `codi-drive/`, que resten comparatives històriques.

## Incidència resolta (SUPERADA PER aquest lot)

La barrera anterior verificava `trim()` ASCII, rang de caràcters XML i llargada, i podia acceptar un document **IDOtro format exclusivament per espais Unicode** si el flag hipotètic era ON. El test negatiu amb l'antic blob reproduïa l'acceptació. El nou `toAeatIdentifier` exigeix `preg_match('/\\S/u', $document) === 1` **abans del gate i de generar XML**. Evita documents en blanc amb U+00A0, U+2003, U+202F i barreja amb blancs ASCII; preserva passaports amb accents, majúscules/minúscules, guions i altres separadors legítims. No infereix `id_type` del país del domicili ni modifica dades fiscals congelades.

- #942 `sif/tests/run-uc087-recipient-no-db.php`: **20 assertions afegides** per document buit en NIF/IDOtro, normalització de checkout, emissió i flag sintètic ON, commit `6cecdceb59f70fb9999d4789c31c1e8e050a7934`, blob **2c3b1e33fb42076dbdb5411185678f620a18246b**.
- #945 `web/tests/uc087_checkout_identity_test.php`: **12 assertions noves** en confirmador WEB, política SIF i entrada real del servei d'intenció amb PDO tripwire, commit `62b48c710be0756014b2c97bb293236764d6fe40`. Còpies compartides idèntiques: no existeix un segon validador.
- #880 `sif/tests/run-uc087-rectification-identity-no-db.php`: **8 assertions noves** de classificació immutabilitzada i correcció per substitució; commit `225470804dbef8f46abe8e1062cb98a1377ed570`. Respecta imports i originals.
- Els workflows de #945 i #880 han rebut lint explícit dels fitxers afectats: `811cb079b358fa4789748017817460984a9cfa93`, `9e5a34c920696d572b389f729403d19553452139`.

Això **SUPERADA PARCIALMENT** la nota `UC087-IDOTRO-WHITESPACE-01 pendent` del dossier 06: el defecte de codi i la divergència entre còpies són resolts en cadascuna de les PR propietàries. Resten pendents **integració coherent** i execució de les proves completes/entorn; no afirmar que main és correcte encara.

## Proves realment executades i límits

- **PHP CLI 8.4.24 local: 52 PASS / 0 FAIL** amb el runner `run-uc087-recipient-no-db.php` copiat byte a byte de GitHub (Git blob **2c3b1e33...** igual) i la classe exacta de GitHub (Git blob **33ebfed...** igual). Sintaxi de tots dos PHP: PASS.
- **Límit:** en aquest entorn local, `SifException` i `AeatRecipientCountryCatalog` van ser **stubs sintètics** (codis 422/409 i subset de països ES/FR/DE/PT/GB/QU). No declarar test de l'autoload complet, del catàleg XSD íntegre o d'AEAT.
- Harness addicional aïllat: classe exacta corregida **33 PASS, 0 FAIL**. Control negatiu substituint únicament el guard pel blob antic exacte **21 PASS / 12 FAIL**; el defecte és reproduïble i el test és sensible al canvi.
- **NO EXECUTAT AQUEST LOT:** execució real del runner amb `autoload.php` i classes auxiliars completes, suite #945 WEB/PAY/nonce, suite #880 builder, mapper/XmlCodec/XSD en el HEAD actual, MySQL, HTTP/TLS/HMAC, Redsys i conciliació, PDF/QR, AEAT, SMTP, navegador/CSP i hosting. El fitxer de workflow només prepara CI. Resultats històrics dels HEAD anteriors no es transfereixen.
- CI de #880 al HEAD de regressió: diversos workflows `failure`, però jobs inspeccionats amb **steps=[]**, sense prova PHP remota acreditada. No atribuir FAIL de negoci ni PASS; consultar els HEAD finals de nou abans d'integrar.

## Recorrregut, errors i recuperació (sense habilitar internacional)

1. Formularis PAY CURS/GRUP/PACK/REGAL i confirmació de la #945 conserven `country`, `id_type`, `id_country`, nom/adreça i sessió/nonce. País de domicili fiscal i país emissor del document són independents; incompliment → **422**; no fabricar consentiment o cobrament.
2. Contracte PAY→SIF revalidat i signat, `RedsysCoursePaymentIntentService` congela `confirmed_billing`. Mateix DS_ORDER amb metadades modificades → conflicte, sense reescriptura. IDOtro amb flag real OFF continua → **409** abans de la intenció.
3. `InvoicePayloadValidator`, `FiscalSnapshotFactory`, `RegistrationSnapshot`, `FiscalMapper` i `XmlCodec` congelen, mapejen i registren només identificació compatible. Writers fiscals, imports exactes, hash, AEAT i documents no s'han modificat per aquesta correcció.
4. Rectificatives #880 recuperen choice immutable `NIF/IDOtro` del registre original; no deriven la classificació del país, no canvien el receptor en mode diferències ni alteren factures emeses. Errors postemissió segueixen UC-074/093 i conciliació sense refund fictici.
5. Documents PDF/QR, outbox i notificacions són consumidors postcommit que segueixen amb proves d'entorn pendents; no equiparar PDF existent amb emissió internacional acreditada.

## Pendents reals abans de donar UC-087 per completa

- Reconciliació selectiva de #942/#945/#880 amb main actual i les PR #944/#852/#856, **sense merge automàtic**. Una branca amb un fitxer compartit exacte no equival a circuit integrat a main.
- Política aprovada i verificació fiscal **substancial** dels identificadors (NIF/NIE/CIF), casos IDOtro 02–06 per país/tipus, tractament del tipus 07 i de les diferents variants de receptors internacionals. No inventar aprovació.
- Entrada d'operador estranger UC004 (#944/#852) i claus/agrupacions PACK/GRUP multi-receptor (#856), sense alterar les seves PR propietàries.
- Proves ajornades per la responsable en entorn amb BD, locks/replay, HMAC/TLS, Redsys, XML/AEAT, PDF/QR, SMTP i hosting. Flag internacional **OFF**; cap DDL/FTP/merge/deploy/activació.
