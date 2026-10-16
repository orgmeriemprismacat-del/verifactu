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
