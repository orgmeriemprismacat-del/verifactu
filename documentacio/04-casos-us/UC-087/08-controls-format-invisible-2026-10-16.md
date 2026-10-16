# UC-087 · Control de caràcters de format invisibles i paritat WEB/SIF

**16/10/2026 · ADDENDA VIGENT al dossier 07.** Abast limitat al contracte canònic de receptor NIF/IDOtro i les còpies estrictament necessàries dels seus propietaris, sense alterar política fiscal, pagaments ni factures emeses. **UC-087 global PARCIAL / NO-GO.**

## Baseline

- Main llegit: `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`, no conté la funcionalitat internacional ni els fitxers nous del contracte UC-087.
- #942 abans d'aquesta addenda: validador blob `33ebfedaddca438fd23169f72bd800b370953c93`, amb protecció de blancs Unicode; runner blob `2c3b1e33fb42076dbdb5411185678f620a18246b` i **52/52 PASS locals** amb auxiliar de països/excepcions doblat (dossier 07).
- La regla aprovada continua sent país de domicili **ES inicial, modificable**, independent del tipus i país documental. Classificació internacional fiscal i validació substancial de NIF/NIE/CIF continuen pendents. Gate real `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` **OFF**.

## Defecte de representació verificat i corregit

Els caràcters invisibles de la categoria Unicode **Cf**, com U+200B (zero-width space), U+FEFF (BOM), U+202E (bidi override), U+2060 (word joiner), també es poden introduir dins d'un IDOtro amb caràcters visibles, i **no són blancs per /\\S/u**. L'antic guard els considerava admissibles pel rang XML i la longitud tècnica. Això és un defecte de seguretat/representació documental; corregir-lo **no aprova cap document o règim fiscal nou**.

`FiscalRecipientIdentificationBoundary::toAeatIdentifier` ara rebutja `preg_match('/\\p{Cf}/u', $document) === 1` abans de congelar/cobrar o generar registre; manté `NIF` de 9 caràcters, `IDOtro` 02..06, country XSD, longitud màxima i XML, i flag internacional real OFF. Accents, majúscules/minúscules i guions legítims continuen intactes.

- #942 fitxer canònic: commit **7c4b09bcf01186d99921838e0dbbb29b8605de85**, Git blob final **18baaabd999c65a31ad5f10d9cb248bd982a3b3b**.
- #945 SIF/Web: commits **693d8054dfd861a0f21345c8a4cfd955e180e9ed** i **d4d174144ce21b06f93c1481760f01ea4540e23b**, verificats posteriorment els dos blobs **18baa...**.
- #880 SIF: commit **798ee990036257453b3fdb05ade7e69aad828d8b**, mateix blob **18baa...**.
- Proves noves sobre el mateix contracte: #942 **+15 assertions** (commit **bcd42173fcabaa71faed83c0de104308ceabc901**); #945 **+15** (commit **0970af0fe113486c4a90fa21529675601efd0c3f**); #880 **+10** (commit **3a72f514af2bf90aa8e8baea1d33fc8d4be0d49f**). No són PR competidores; cadascuna conserva la propietat dels seus formularis i builders.

## Proves realment executades

- En PHP local CLI 8.4.24, **classe exacta** Git blob **18baaabd999c65a31ad5f10d9cb248bd982a3b3b** i **runner exacte** Git blob **8d42fba11a520887846b8d8b19b49cc019e26ffe**, reconstruïts byte a byte i verificats amb `git hash-object`.
- `php -l` de classe i runner: **PASS**.
- Runner oficial `sif/tests/run-uc087-recipient-no-db.php`: **67/67 PASS, 0 FAIL**. Depèn de dos *stubs* locals `SifException` (422/409) i `AeatRecipientCountryCatalog` (subset de països); **no és execució íntegra del repositori**, catàleg real/XSD ni tots els serveis.
- **Control negatiu exacte:** classe anterior `33ebfed...`, 15 acceptacions indegudes de 5 valors × 3 punts (toAeatIdentifier, normalizeForCheckout, assertReadyToIssue). Classe nova `18baa...`: **15 rebutjos 422, 0 acceptacions** sobre els mateixos valors.
- **NO EXECUTAT en aquest HEAD:** runner complet amb autoload i dependències reals, suites checkout #945 i rectificatives #880, mapper/XML/XSD, HTTP/BD/Redsys, PDF/QR, AEAT, SMTP, navegadors, hosting DEV/PRE/PROD. Els tests afegits a #945/#880 estan versionats, no declarats PASS.

## Traça d'impacte i pendents

Captura WEB/PAY #945 → consentiment + sessió/nonce → intenció signada SIF → facturació central `InvoicePayloadValidator` / `FiscalSnapshotFactory` / `RegistrationSnapshot` → mapper/XSD, documents i outbox. A #880, la correcció per substitució i la lectura de l'original immutable fan servir el mateix guard. Dades inválides → 422 abans de crear l'intent fiscal nou; IDOtro sense aprovació i flag OFF → 409; reintents amb receptor divergent → conflicte. No es reescriu el receptor d'una factura emesa o d'un intent existent.

**SUPERADA PARCIALMENT** la limitació documental dels dossiers 06/07 que acreditava només blancs Unicode i no Cf. No supera **cap** dels bloquejos globals: integració coherent #942/#945/#880 amb main, receptor d'operador internacional #944/#852, multi-receptor #856, tipus 07, NIF substantiu, matriu documental/fiscal ni verificacions d'entorn ajornades. Les vies `original/` i `codi-drive/` resten històriques i intactes. **Cap merge/rebase/deploy/FTP/DDL, cap flag real activat.**


## Addenda posterior · Dades obligatòries invisibles abans de congelar

La reauditoria ha detectat el mateix defecte de presència en la ruta **directa SIF**, fins i tot sense PAY: un `billing.name`, `billing.address`, `billing.cp`, `billing.city` o `billing.province` (per a ES) amb només U+200B/FEFF/U+202E podia superar `preg_match('/\\S/u')`. **SUPERADA PARCIALMENT** la barrera de presència del dossier 06, ara revalidada per caràcters de format no blancs.

**Canvis executius només al propietari #942:**
- `sif/src/Aeat/FiscalSnapshotFactory.php` commit **fcda9908a4627d193968581c2db786b2368fda92**, blob final **cf1cff249e38729f0c4c1b1f15252943580b78d8**: mateixa llista de camps fiscals complets, ara `preg_match('/[^\\p{Z}\\p{C}]/u', value) === 1`, i província ES amb el mateix criteri. No exigeix província ES a FR ni canvia F2, impostos o idempotència.
- `sif/src/Service/InvoicePayloadValidator.php` commit **402647764a19676a8b45bb892ccf32b441a3b629**, blob **fc6317517de68fa3ab4564ee8762aff217ce7ac0**: `name/nif` del receptor han de tenir contingut significatiu Unicode. El guard fiscal canònic encara valida NIF/IDOtro.
- `sif/tests/run-uc087-issuance-boundaries-no-db.php` commit **9b1fc32f80ac6e9bfb33ba344ffd25a5303c3392**, blob **a3e77706b1c5c577a8c2c8a70e3fad1c4648ce36**: +**24 regressions preparades** (4 patrons nous × nom/adreça/CP/ciutat, +4 noms al validador i +4 províncies ES), però runner de classe i SIF complet **NO EXECUTAT** amb l'autoload de GitHub en aquest lot.
- Runner pur existent actualitzat en la mateixa #942: `sif/tests/run-uc087-unicode-presence-pure.php`, commit **719686731ceed5cd9f0d6df96007143a83907276**, blob **cff14219f94232bda3a592f5ec05021a0d0cef07**. Codi del runner **byte-idèntic** al comprovat en PHP CLI 8.4.24, `php -l` **PASS**, **16/16 PASS**, incloent accents i un nom amb un caràcter de format però text real. Prova **de regex pura**, no del Factory/Validator complet.

Aquest lot no modifica el renderer PDF ni el seu esquema de camps, no inventa política postal, no altera factures emeses, originals, `codi-drive` o variants d'altres fronts. **67 PASS** del guard del lot anterior continuen sent un resultat separat; cap PASS del runner fiscal complet del nou HEAD. Enllaç a l'[evidència ampliada](../../05-proves-i-evidencies/UC-087/2026-10-16-format-invisible-67-pass.md). Cap merge/DDL/FTP/flag/deploy, mantenir **NO-GO**.
