# UC-087 · Evidència d'XML 1.0 segur per text fiscal obligatori

**Data:** 17/10/2026 · PHP CLI 8.4.24, Linux local, sense DB ni xarxa.

| Font executable publicada i executada | Git blob SHA-1 (GitHub i `git hash-object` local coincideixen) |
|---|---|
| `sif/src/Service/FiscalTextXmlGuard.php` | `c1ef7bff110ba6864bebb650fbf64ee992d69808` |
| `sif/tests/run-uc087-xml-text-pure.php` | `099d37fcc2adde301bd2cba5e727c953734f3b96` |

**PASS executat:** sintaxi PHP dels dos fitxers sense errors; `php sif/tests/run-uc087-xml-text-pure.php` **32/32 PASS**, i `php -n sif/tests/run-uc087-xml-text-pure.php` **32/32 PASS**. 11 casos positius de camps obligatoris: lletres/accents, àrab, ciríl·lic, marques combinants, caràcters escapables XML (`<`, `&`), espais vàlids dins de text i CP. 14 casos negatius de camps obligatoris: `null`, valor no-string, buit, espais Unicode, només formats invisibles, NUL, U+0001, U+000B, U+FFFE, U+FFFF, UTF-8 incomplet i surrogate invàlid.

**Control negatiu real:** amb la comprovació anterior `preg_match('/[^\\p{Z}\\p{C}]/u')`, `Jo\\x00an`, `Jo\\x01an` i `Jo\\u{FFFE}an` eren acceptats com a text significatiu; amb la condició completa ara no ho són.

**Cobertura integrada versionada però NO EXECUTADA:** 38 assertions afegides a `run-uc087-issuance-boundaries-no-db.php`, classe Factory blob `ec5b8077e965a429ffd598f34ef25affef16d850` i validador blob `5291d8e23962342192dd4bfdc43650e323e74e7f`. La mera presència del codi i del workflow de GitHub no implica que el runner de l'arbre complet hagi passat. No s'han executat XML/XSD, AEAT, PDF real, MySQL, Redsys ni HTTP.


**Extensió comprovada:** tres casos positius de província estrangera opcional (null, buit, `Île-de-France`) i quatre negatius (NBSP, zero-width, NUL incrustat, U+FFFE incrustat), amb `FiscalTextXmlGuard::isAbsentOrMeaningful` real. Total de la prova pura actual: **32/32 PASS**, dues invocacions PHP (normal i sense mbstring) i dos lints. L'antic nom d'aquest fitxer d'evidència conserva `25-pass` com a referència històrica, però el contingut registra el recompte vigent amb blobs actuals; no inferir 25+32 proves diferents.
