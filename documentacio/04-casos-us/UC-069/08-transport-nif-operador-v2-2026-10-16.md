# UC-087 / UC-069 · Transport HMAC de document fiscal declarat (front propietari #852)

**Data:** 16/10/2026. **Main auditat:** `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`. PR propietària #852 en branca `feat/f03-school-assumption-atomic-guard-20261014`, sense integració a `main`. Aquesta peça és exclusivament el client privat INTRANET→PAY/SIF, no la captura UI o el writer fiscal de #944.

## Contracte implementat i límits

- `intranet/SifInternalApiClient.php` manté HMAC d'HTTP: mètode, ruta, timestamp, request ID, actor i rols, SHA-256 del JSON i secret configurat fora de Git. El context `UC004-V2` incorpora el nou camp **opcional** `billing_document`, només si l'operador l'ha declarat per aquella proposta fiscal. `UC004_RECIPIENT_CONTEXT_VERSION=2` acredita que el client transporta el número, perquè l'antic client de versió 1 podia perdre'l silenciosament.
- Validació abans de signar: cadena UTF-8, 1–20 caràcters, sense blancs-only, caràcters invisibles `Cf`, controls, XML prohibit ni etiquetes HTML; `NIF` canònic ES de nou caràcters, `IDOtro` conserva majúscules/minúscules i puntuació. El flag fiscal internacional **no** es modifica ni s'aprova el tractament documental 02..06/07.
- Un `billing_document` materialment diferent exigeix **nova previsualització** i fingerprint recalculat pel servidor #944. La font `OPERATOR_DECLARED` i els altres camps `billing_country`, `billing_id_type`, `billing_id_country` es mantenen a la mateixa sol·licitud signada; no s'actualitza `entitats`, no s'infereix receptor de l'alumne.
- El dispatcher de la PR #944 només accepta aquest camp si la capacitat del signador és `>=2` (degradació → 503) i el receptor SIF prohibeix l'override en `UC004-V1` encara que estigui signat. Es manté el `503` de tall de les entrades INTRANET, sense activar-les.

## Codi, proves i procedència

| Element | SHA/estat |
| --- | --- |
| `intranet/SifInternalApiClient.php` | commit **e1b223df439243030f00c8cf22d784fca954d7c8**, blob **8e77a0c90dbe308dbbb56850b8e119f7aa2ef5d7**, **implementat en #852** |
| `intranet/tests/test-uc069-signed-context.php` | commit **3af178e9fbcb225fe8f88140194448e214993717**, blob **84f1ca8c3e80ec2afd667e57b81b1d4592cf6630**: 3 proves noves de JSON signat i denegació abans d'HTTP |

**Revisió estàtica de les fonts:** codi signador conserva la verificació HMAC prèvia i accepta el document nou; els literals `UC004-V2` i les validacions de país/document segueixen presents. **NO EXECUTAT aquest HEAD:** test PHP de signatura amb wrapper HTTPS, HMAC real fins al receptor, composer/CLI de la branca completa, MySQL, navegadors, AEAT i hosting. No atribuir PASS als tests només publicats.

**Proves executades d'altres fronts, sense sumar-les com a E2E:** #944 normalitzador SIF del document, codi de mètode exacte i dependències auxiliars simulades, 22/22 PHP local; comprovacions estàtiques JS de #944 15 PASS. Aquest resultat **no** acredita signatura real de #852.

**SUPERADA PARCIALMENT** la limitació «captura d'operador sense número explícit», únicament com a codi de branques #944/#852 i sense migració ni activació. Internacional NO-GO, gate IDOtro OFF; dependències #942/#945/#880/#928/#856 i aprovació fiscal continuen pendents.
