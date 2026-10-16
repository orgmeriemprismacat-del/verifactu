# UC-087 · Evidència local del guard final amb formats invisibles

**PHP CLI 8.4.24, prova sintètica sense BD ni xarxa (16/10/2026).**

| Codi real versionat | Git blob verificat, coincideix en el contenidor |
| --- | --- |
| `sif/src/Service/FiscalRecipientIdentificationBoundary.php` final | `18baaabd999c65a31ad5f10d9cb248bd982a3b3b` |
| `sif/tests/run-uc087-recipient-no-db.php` final | `8d42fba11a520887846b8d8b19b49cc019e26ffe` |
| Guard anterior amb només /\\S/u | `33ebfedaddca438fd23169f72bd800b370953c93` |

- **67 PASS / 0 FAIL** executant la font completa exacta del runner contra el guard exacte, més `php -l` **PASS** en ambdós fitxers.
- Control negatiu de format invisible: guard anterior → **0 rebutjos / 15 acceptacions indegudes**; guard final → **15 rebutjos / 0 acceptacions**. Cinc documents: U+200B, U+FEFF, U+202E, U+2060 i document amb U+202E inserit, tres fronteres per document.
- Els 67 inclouen 32 casos originals, 20 de blancs Unicode i 15 de formats Cf. El gate internacional es va habilitar **només com a variable temporal del procés de proves**; no s'ha habilitat a cap servidor.

**Límit tècnic:** en aquest entorn de prova només els fitxers del guard i del runner són bytes exactes de GitHub. `SifException` i `AeatRecipientCountryCatalog` són *dobles sintètics* per a codis 422/409 i països FR/DE/ES/PT/GB/QU. No presenta execució amb el catàleg/XSD oficial ni el repositori complet. També resten **NO EXECUTAT** el nou test checkout/nonce #945 i builder/rectificació #880, MySQL/PDO real, HTTP/HMAC, Redsys, PDF, QR, XML/AEAT, SMTP i entorns. El resultat de CI necessita passos/logs reals del HEAD final; no es dedueix per l'existència de workflows.


## Extensió SIF · Presència de dades obligatòries

**Classe i runner exactes de presència fiscal (PHP CLI 8.4.24):** el runner pur `sif/tests/run-uc087-unicode-presence-pure.php` actual és blob **cff14219f94232bda3a592f5ec05021a0d0cef07**, comprovat `git hash-object` contra la mateixa font PHP local. `php -l`: **PASS**. Resultat **16/16 PASS**. Inclou NBSP, U+2003, U+202F, U+200B, BOM, control bidi, barreges només invisibles, UTF-8 invàlid i casos positius amb text accentuat legítim. Les fixtures no depenen de serveis ni secrets.

**Canvis de classes SIF que encara no s'han exercitat com a classes completes:** `FiscalSnapshotFactory` blob **cf1cff249e38729f0c4c1b1f15252943580b78d8** i `InvoicePayloadValidator` blob **fc6317517de68fa3ab4564ee8762aff217ce7ac0**. El runner real de barreres s'ha ampliat en **24 assertions**, blob **a3e77706b1c5c577a8c2c8a70e3fad1c4648ce36**, però la suite amb totes les classes reals, env i autoload complets és **NO EXECUTADA** en el HEAD nou. Els 16 PASS demostren la semàntica de la regex real versionada, no la integració transaccional ni el PDF.

**Totals sense doble recompte:** 67 PASS del runner d'identificador sobre guard exacte i auxiliars doblats; 16 PASS nous de runner pur sobre regex de presència; cap recompte de PASS de #945/#880 o de proves MySQL/AEAT/entorn.
