# UC-087 · Evidència d'XML 1.0 segur per text fiscal obligatori

**Data:** 17/10/2026 · PHP CLI 8.4.24, Linux local, sense DB ni xarxa.

| Font executable publicada i executada | Git blob SHA-1 (GitHub i `git hash-object` local coincideixen) |
|---|---|
| `sif/src/Service/FiscalTextXmlGuard.php` | `410dc17de2c46044972b5e273413f1be8cb463d4` |
| `sif/tests/run-uc087-xml-text-pure.php` | `9c6f0f6f85f44672d3d45e51d01a5cfad811b71a` |

**PASS executat:** sintaxi PHP dels dos fitxers sense errors; `php sif/tests/run-uc087-xml-text-pure.php` **25/25 PASS**, i `php -n sif/tests/run-uc087-xml-text-pure.php` **25/25 PASS**. 11 casos positius: lletres/accents, àrab, ciríl·lic, marques combinants, caràcters escapables XML (`<`, `&`), espais vàlids dins de text i CP. 14 casos negatius: `null`, valor no-string, buit, espais Unicode, només formats invisibles, NUL, U+0001, U+000B, U+FFFE, U+FFFF, UTF-8 incomplet i surrogate invàlid.

**Control negatiu real:** amb la comprovació anterior `preg_match('/[^\\p{Z}\\p{C}]/u')`, `Jo\\x00an`, `Jo\\x01an` i `Jo\\u{FFFE}an` eren acceptats com a text significatiu; amb la condició completa ara no ho són.

**Cobertura integrada versionada però NO EXECUTADA:** 31 assertions afegides a `run-uc087-issuance-boundaries-no-db.php`, classe Factory blob `f6d576949061c72bbcfe957b138f18bc3db4a095` i validador blob `5291d8e23962342192dd4bfdc43650e323e74e7f`. La mera presència del codi i del workflow de GitHub no implica que el runner de l'arbre complet hagi passat. No s'han executat XML/XSD, AEAT, PDF real, MySQL, Redsys ni HTTP.
