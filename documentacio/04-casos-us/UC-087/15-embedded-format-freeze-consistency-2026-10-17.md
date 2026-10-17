# UC-087 · Rebuig de controls de format incrustats abans del freeze

**17/10/2026 · IMPLEMENTAT EN CANDIDATA #942; no integrat ni desplegat.**

## Situació revisada
- `main` consultat en iniciar aquest lot: `e61fb18b00840cf59219fb6d20077e73304e186c`; decisions i guard canònic #1063/#1065 ja s'han publicat selectivament, però `FiscalSnapshotFactory` i `InvoicePayloadValidator` de #942 segueixen amb deltes no fusionats.
- #942: branca `audit/uc087-foreign-recipient-boundary-20261016`; no confondre el contracte pur de `main` amb totes les comprovacions de registre/issuer.
- Dossiers 00–14 i `AGENTS.md`/protocol revisats. Política internacional IDOtro 02–06/tipus 07, NIF censal i CP no-ES continuen pendents; flag d'emissió OFF.

## Defecte i correcció
La comprovació XML 1.0 pura `FiscalTextXmlGuard::hasMeaningfulXmlCharacters()` garantia caràcters XML legals i text significatiu, però un camp amb lletres visibles i `U+200B`, `U+202E` o `U+FEFF` **incrustats** encara era considerat vàlid. Són controls de format `Cf` que poden ocultar o invertir una identitat encara que XML 1.0 en permeti la codificació. La confirmació fiscal de l'operador #944 ja els veta. La corecció canònica afegeix `preg_match('/\\p{Cf}/u', value) !== 1` al guard de text de #942, que ja és consumit tant per `InvoicePayloadValidator` com per `FiscalSnapshotFactory`. No es modifica cap snapshot preexistent, ni es normalitzen noms a cegues.

**Codi publicat:**
- `sif/src/Service/FiscalTextXmlGuard.php`: commit `746bf121673e7cbc9994a4aa2dfa806510127a4b`, Git blob **e909bb94bb1af4f41c6726bfd42cf699ac527ef8**.
- `sif/tests/run-uc087-xml-text-pure.php`: commit `8b5eba6ed33eaef8255a1b506aefac4742577c34`, Git blob **3912793070469d7ad69f14ad0f2d30a0a9aaf316**. Total **35** casos preparats: 32 anteriors + 3 incrustats.
- `sif/tests/run-uc087-issuance-boundaries-no-db.php`: commit `0c728641cfb7e52d1c9d6f99990fb21f6990a03a`, Git blob **cd21fd33c7a719f6d72d6605bc800451f3eeca18**; 18 comprovacions afegides sobre nom/adreça/CP/ciutat/província i validador nominal. **NO EXECUTAT** el runner complet amb totes les classes.

## Execució i limitacions
**Executat realment (PHP CLI 8.4.24):** fitxer `FiscalTextXmlGuard.php` copiat byte-idèntic de GitHub i verificat amb `git hash-object` contra blob e909bb94; `php -l` PASS; prova focal **4/4 PASS** sobre dos noms legítims i dos amb U+200B/U+202E. El runner publicat de 35 casos té el seu SHA verificat a GitHub, però **no s'ha executat íntegrament** en aquesta sessió; no atribuir-li un PASS. Les proves prèvies 32/32 pertanyen als blobs antics i **no es transfereixen** al guard nou.

**Encara pendent:** runners integrats SIF/WEB/PAY, autoload complet, CI remota acreditada, XML/XSD, host DEV/PRE, MySQL/locks, Redsys, PDFs/QR, SMTP/AEAT. Cap merge, deploy, FTP, DDL ni activació d'IDOtro.

**Estat:** SUPERADA PARCIALMENT la divergència de `Cf` incrustat entre el nucli i l'operador; la UC-087 global continua PARCIAL/NO-GO.
