# UC-069 · Controls invisibles dins del receptor fiscal congelat

**17/10/2026 · Implementat en PR #944, no integrat ni activat.** Main revisat `489c2bcff4a1dae1b95c369c171e817f199a1142`. No s'ha aprovat cap règim fiscal ni un document internacional.

## Defecte i reproducció

La frontera `InvoiceBeforePaymentFiscalConfirmation::fromPreview` només comprovava que nom, NIF, adreça, ciutat, CP i província ES tinguessin **algun** caràcter visible. Així, `text+U+200B/U+FEFF/U+202E` o un salt de línia barrejat amb dades visibles superava aquesta comprovació de la confirmació final. L'error és sintètic i no acredita cap factura real incorrecta.

La correcció `ab54f43b310db33fab53725c91a4e90dbb7583b1` (`sif/src/Service/InvoiceBeforePaymentFiscalConfirmation.php`, blob antic `688275023643acfe3f191aaae71b54af56bd22a3`, nou `0da652bd4700ca4e7f926503b1632475b1fc38cd`) impedeix `Cf` Unicode i controls `C0/DEL` dins dels sis camps obligatoris, preservant noms i adreces catalanes accentuades.

## Proves executades amb fonts byte a byte

Amb PHP 8.4.24 `-n`, `git hash-object` ha verificat els fitxers antic i nou **exactes** i `SifException` exacta `666b776e462322f5112b52908a178e9a026cc979`. S'ha executat el mètode **real** de confirmació sobre una proposta ES/NIF sintètica, hash amb canonicalització equivalent i amb un doble mínim per a la comprovació posterior `InvoiceBeforePaymentRecipientInput::assertConfirmed`:

- **Anterior:** 24 entrades invàlides acceptades indegudament; test negatiu 2 PASS / 24 FAIL, exit 1.
- **Corregit:** **26 PASS / 0 FAIL**, exit 0; sis camps per quatre seqüències més dos positius.
- **PHP lint de la classe corregida:** PASS.

[Manifest JSON de resultats i límits](../../05-proves-i-evidencies/UC-069/2026-10-17-format-invisible-26-pass.json). El runner **existent del repositori** `sif/tests/run-uc069-confirmation-no-db.php` s'ha ampliat a **16 grups de comprovacions** (blob `8446d3d83fe8e13484bb13d96d8ef31bc2089c10`, commit `b37193b5b729ef26d6203c06a34929b37cebfaea`), però **NO s'ha executat la suite oficial completa**. No convertir el resultat focal en un PASS de HMAC/HTTP/MySQL.

## Integració en curs

A `main` ja són **merged** #871 (imports UC004), #1063 (nucli pur UC087) i #1065 (decisions UC069/087/088). El registre de decisions de #944 i main ha estat contrastat i té el mateix blob `1d524fe2f35e9ee732654266e356f7df650265e0` al tall. La candidata **#1064** transporta selectivament el client signat HMAC de #852; cal integrar-la amb el receptor V2 de #944, no substituir el client amb una còpia F-03.

Resta pendent la integració selectiva de #944 amb main/#1064 i la consolidació de fonts de #945. El multireceptor #856 no té executor fiscal plural complet; la decisió fiscal internacional/IDOtro continua pendent i OFF. Les entrades INTRANET UC004 tenen flag de publicació OFF. **NO-GO UC069 global**, sense merge, deploy, DDL, FTP ni activació en aquest increment.
