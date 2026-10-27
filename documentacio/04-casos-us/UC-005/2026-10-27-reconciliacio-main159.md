# UC-005 — composició amb main159 i correccions als fronts propietaris

27/10/2026, Europe/Madrid. **IMPLEMENTAT i PROVAT LOCALMENT en composició selectiva; aquest lot NO està integrat a main ni desplegat.** Les quatre PR font continuen essent les propietàries. No s'ha creat cap implementació paral·lela ni s'han fusionat branques.

## Abast i fonts fixades

Instrucció explícita de la responsable: continuar la implementació UC-005, reconciliar amb el main real, preservar altres fronts i publicar els commits necessaris, sense merge/main/deploy/FTP/migracions/activacions. [Registre d'autorització](../../../00-control/01-governanca/DEC-UC005-CONSOLIDACIO-2026-10-27-01.md). Decisions UC074 `DEC-UC074-IMPLEMENTACIO-CIRCUIT-2026-10-26-02` i `DEC-UC074-FUSIO-2026-10-26-03` consultades a main; decisió de rols `DEC-UC074-APROVACIO-ROLS-2026-10-24-01` consultada també a #1296, on continua documentada separadament.

| Font revisada abans de modificar | SHA |
|---|---|
| main remot, Git fetch i API branches/main coincidents | `1597450897953a9b8f4252aebec943292a21376b` |
| composició històrica, només comparació | `46da43261aa29de0360ac4d99bf7830c6a7c5e6a` |
| #880 imports, identitat, línies i data original | `b3ad8d3b3ca2a1f13737737a92035287fd67de3a` |
| #1296 productor, aprovació i snapshot | `e5992523ef683db85e42c3a3536e7f810aca0bca` |
| #1322 command i proves UC005 | `49629f02b29b005a7d012e84ce04bb918919811f` |
| #1333 consumidor compartit | `c02b8b17a078137bd58e4ca317ad1b5bc8ff3c4d` |
| #1313 productor NO_FISCAL_EFFECT, dependència de procedència | `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2` |
| #1316 aprovació registral / UC076, dependència de procedència | `8e888c791caeab0a881b5202a217b3f07411905b` |
| #1332, ja fusionada, composició UC075/076 preservada | `ac732830f48b24f04998842b5e7638e1eba2d8fd` |

S'han llegit AGENTS, README del repo/documentació/SIF/Intranet, registre/protocol, dossiers UC005/074, descripcions i comentaris de les PR. No s'han heretat els PASS de main46. Els fitxers de la nova composició i els seus blobs són a [l'evidència](../../05-proves-i-evidencies/UC-005/2026-10-27-main159/README.md).

La llista de fitxers de PR s'ha consultat amb l'eina paginada i contrastat amb objectes Git locals complets, merge-base i arbres exactes. #880/#1296/#1322: 33/48/97 paths en ambdues consultes. #1333: l'API retorna 96 paths, mentre el three-dot local amb main159 té 45; s'han inspeccionat els 51 paths addicionals, sense usar el recompte de l'API com a delta executable. No hi ha truncament per un compare de 300 fitxers: la matriu inclou la unió de 274 registres PR/path i en distingeix l'origen.

## Què era a main i què necessita aquest lot

| Peça | Estat a main159 i decisió de composició |
|---|---|
| Imports decimals exactes i identificació immutable original | Ja integrats majoritàriament; es preserven els guards actuals. No es torna a copiar el conjunt de #880. |
| Data d'operació original | Delta de #880 encara necessari: `FechaOperacion` immutable, o data d'expedició original si s'omet; divergència amb `DATA_OPERACIO` bloquejada. |
| Línies fiscals i normalització | Delta de proxy/normalització/aprovació de #880/#1296, amb tipus exactes i línies aprovades. Un float natiu no es converteix a string per dissimular-lo. |
| Snapshot executable, proposta específica i context aprovat | Encara en #1296; es manté el contracte de proposta manual comuna ja existent a main. |
| Projecció tipada NO_FISCAL_EFFECT | Ja és a main i es conserva juntament amb les ampliacions de lectura de #1296. No s'hi força una estructura R. |
| Font revisada sota lock | El servei d'aprovació alternatiu ja ho comprovava. S'ha preservat la seva prova MySQL definida, que la candidata antiga eliminava. Defecte nou confirmat al caller comú UC005: faltava traspassar l'empremta revisada a `approveRectification`; ara es comprova abans d'aprovar sota lock. |
| PDF canònic únic | Delta #1322: es retorna el job de l'emissor; cap segon generador, ni encolament XML/QR sense consumidor. |
| UC075/076 comuns i font congelada de subsanació | Ja integrats; `FiscalSubsanationFrozenInvoiceSource`, aprovacions registrals i recuperació es preserven. Només es modifica la crida UC005 de l'executor compartit. |
| Selecció per reprendre aprovacions UC074 | Candidata #1333 reconciliada amb main: un formulari actiu, selector explícit i retorn al comú sense crear cas ni reemetre. |
| Navegació amb execució incerta | Es conserven guards de main, fonts de dirty separades i entrada UC076. S'hi reconcilia el guard del cas recuperat i `beforeunload`; un canvi d'esborrany no esborra la incertesa. |
| CLI de preview | La candidata #880 perdia `PaymentCliReportAudit::start` de main. Es preserva exactament el fitxer de main, sense retirar auditoria ni reactivar la via sense classificació. |

**SUPERADA PER aquest tall** la conclusió que la composició main46 acredita main159. **SUPERADA PARCIALMENT** qualsevol afirmació històrica que la falta de matriu jurídica automàtica bloqueja tota revisió manual: main ja admet fets i justificació jurídica explícits, R1/R3/R4 i diferències/substitució validades al servidor. No s'afegeix cap heurística causa→R. Fonts/polítiques insuficients romanen en revisió; els supòsits reals continuen **PENDENT VALIDACIÓ FISCAL**.

## Recorregut executable i consumidors efectius

1. `intranet/factura-tractament.php` autoritza lectura, prepara ACL/CSRF amb els gates existents i carrega assets versionats. Conserva CSP `form-action 'self'` i entrada UC076 de main. No activa cap configuració.
2. Lectura: `sifTractamentFactura.php` i `invoice-treatment-review.js`. Comú: `invoice-fiscal-case.js` → `sifCasFiscal.php` → `/api/factures/classify-correction.php`, actions `propose_case`, `confirm_case`, `case_status`. Actor/rols procedeixen del servidor, propòsit CSRF i origen es comproven al canal, HMAC al SIF.
3. `FiscalCorrectionCaseSource` + `FiscalCorrectionClassifier::proposeRectification` congelen font i payload executables. `FiscalCorrectionCaseService` conserva proposta, confirmació, estat i recuperació sobre el magatzem canònic d'audit. La confirmació revalida permisos, font i política.
4. La sortida UC005 del `FiscalCorrectionCaseExecutor` conserva la referència `UC074:<case_uuid>` i passa l'empremta del cas al productor. `approveRectification` compara la font rellegida sota `FOR UPDATE`; el resolver exigeix política, entorn i snapshot aprovats. Preview i confirm comparteixen el fingerprint.
5. `RectificationCommandService` → `ManualRectificationService` → `InvoiceService` → snapshot/mapper/RecordFactory. Numeració, factura R, registre/cadena, vincle amb l'original, cua fiscal, job PDF i audit terminal romanen al graf transaccional canònic. La data és la de l'operació original. La R no ordena cap refund, saldo o baixa acadèmica.
6. Alternativa específica: selector «Reprendre una rectificació ja aprovada» → `invoice-treatment-workflow.js` → `sifTractamentFacturaAccio.php` → `rectify.php`: context aprovat o proposta específica, aprovació, preview, confirm i status. Els IDs executables i el snapshot els conserva el servidor; el navegador no construeix l'emissió.
7. ACK perdut: es conserva el mateix cas/event, s'impedeix neteja/canvi/entrada UC076/sortida mentre és incert i es consulta status. La recuperació retorna el resultat correlacionat sense tornar a confirmar ni canviar la referència per esquivar idempotència. Els canvis de política posteriors no converteixen una recuperació de resultat ja existent en una emissió nova.

Errors: font/política/snapshot divergents409; imports inexactes422; cos sobredimensionat413; ACL/gates denegats403. La prova d'audit terminal fallit verifica el camí de rollback en la fixture, sense atribuir-li durabilitat MySQL. Documents/AEAT continuen als consumidors canònics existents; no es declara PDF final ni enviament AEAT real.

## Defecte nou i contraprova

`FiscalCorrectionCaseExecutor::rectify` comprovava un `fresh` vàlid, però feia una segona transacció d'aprovació sense `expected_source_fingerprint`. Una substitució de font entre les dues lectures podia generar una aprovació d'una font que la persona no havia revisat. La contraprova amb els serveis reals i SQL modelat observava escriptures d'aprovació: 39 PASS /1 FAIL. Ara només la branca RECTIFICATION transmet l'empremta; el productor valida també el tipus/format sense coercions. Resultat40/40 i zero escriptures en aquesta contraprova. No és una prova de concurrència MySQL.

Propietat: correcció al mateix #1296 del productor UC074/UC005, incloent l'adaptador estrictament necessari de main i la seva prova. Les sortides UC075/076 del fitxer compartit es conserven byte a byte respecte de main159. #1322 manté command/evidència; #1333, pantalla/consumidors; #880, builder/proxy/CLI. No s'ha importat cap branca en bloc.

## Proves i procedència

**PASS: 43 runners locals finals; 0 FAIL funcionals finals.** Confirmació amb emissor/mapper reals i SQL modelat: 183 comprovacions; executor comú 40; proposta/font 37; snapshot d'aprovació13; comú Chromium 16 grups; consumidor específic Chromium 24 comprovacions. No sumar-los com a tests únics. La resta i les ordres exactes consten a `final-results.json`.

Hi ha una passada de42/43 perquè la fixture HTTP UC076 tenia una finestra d'arrencada de 2 s menor que el wrapper Docker. La mateixa prova sense canvis de runtime passa dins el contenidor `--network none` amb Python/PHP locals. Es conserva el resultat inicial i la recuperació; no s'ha relaxat el test ni s'ha diagnosticat com a defecte de producte. La contraprova Chromium amb assets de main159 falla perquè hi havia dos formularis actius; els assets reconciliats passen.

Fonts PHP registrades amb `get_included_files` i blobs Git; es distingeixen runtime i fixtures.55 fitxers `sif/src` carregats al confirm,51 idèntics a main i 4 deltes necessaris; 112 `sif/src` a la unió de suites,105 idèntics a main i 7 deltes explícits. Els manifests no són un paquet de release ni pins d'activació.

Contrast de noms/rutes amb `codi-drive/` i `original/`: el proxy té homòleg Drive, els nous components de circuit no. El proxy és una adaptació del destí canònic amb auth/HMAC/guards actuals, no una promoció del writer antic. Procedència, blobs, dependències, acció i evidència a `provenance.json`. Cap modificació dels dos orígens ni recuperació de secrets/writers retirats.

## Pendents i configuració posterior

- Integració selectiva dels fronts i conflictes documentals/històrics de les PR, pendent d'autorització de merge. El contingut provat és la composició de main159 amb els paths/blobs fixats; cada branca antiga per separat no és una release autònoma.
- Configuració efectiva de l'entorn, URL PAY/HMAC fixes, sessió i pins de bootstrap/context revisats, rols/scopes/ACL, policy version, gates i esquema existent: verificar després de pujar el codi. No s'ha canviat cap valor efectiu ni pin.
- Preparar factures/aprovacions **sintètiques** amb dades fiscals completes, línies mixtes i casos R1/R3/R4 I/S; repetir el camí HTTP+BD, locks/concurrència/constraints/durabilitat/ACK-crash, PDF/QR i cues. Previews vells poden requerir regeneració. No fer backfill fiscal ni crear una referència nova per reemetre.
- **NO EXECUTAT/AJORNAT:** MySQL real, migracions/truncats, hosting/login/RBAC reals, HMAC/TLS entre servidors, PDF final/QR òptic, AEAT/SMTP/banc, gate global i desplegament. `TestDatabase::fresh` NO executat. Les proves MySQL definides només s'han preservat i lintat.
- Causes/fonts sense evidència suficient, classificació automàtica general, UC004 i processos/comunicacions d'origen romanen al seu abast i propietari. No es desenvolupa cap altra UC en aquest lot.

CI remota i publicació s'acrediten després dels commits amb els SHA finals; cap PASS local substitueix CI. **UC-005 global no declarada acabada; main i hosting no actualitzats.**

## Addenda — resolucions de conflicte concretes preparades

Les PR encara consten `mergeable=false`. La inspecció per path identifica 17 conflictes de three-way, inclosos runtime/proves. No s'han deixat com una instrucció genèrica: `integration-resolutions.json` de l'evidència selecciona els blobs exactes ja reconciliats/provats per a cada fitxer. El registre de decisions i README compartits tenen un patch additiu preparat contra main159, comprovat amb `git apply --check`, sense aplicar-lo a main. Aquesta composició i recepta són preparació local/revisable; fer efectiu el merge continua fora de l'autorització.
