# UC-117 — Privacitat de la consulta de codi personal (16/10/2026)

**Baseline:** `main ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`. **No fusionat, no desplegat.**

## Defecte i abast

`web/ajax/obtenirDadesPromo.php` acceptava GET `promo,codi` i retornava un registre delimitat per `|` que incloïa el DNI associat al codi, encara que el sol·licitant no hagués acreditat aquest document. `web/js1619773569/mostrarInscripcions.min.js` en mostrava el payload i el DNI al `console.log`. Això és una frontera de privacitat diferent del validador final de preu d'UC-014 i de l'emissió/consum general de drets UC-117.

## Canvi en branca

- Endpoint **POST-only**, sense caché, amb longitud i format acotats; el curs, les hores, l'edició i el document es reben al cos. Els errors de titular, estat, dates, curs o edició retornen una mateixa resposta `0`, no el detall del titular.
- `web/inc/PersonalPromotionPreview.php` aplica en servidor la coincidència del titular quan la promoció és personal, el curs/hores, l'edició, vigència, ús i acumulació. La resposta vàlida conserva onze camps per compatibilitat amb la previsualització: **el quart camp (antic DNI) sempre és buit**.
- El JS envia el context amb POST i deixa d'escriure payload i DNI a consola. `validacionsCodiPromocional` pot continuar mostrant una oferta previsualitzada; **no és autorització ni consum**. L'alta final exigeix `CourseRegistrationPriceGuard` i `CourseRegistrationPromotionGuard` quan s'activa el camí autoritatiu.
- La consulta selecciona exactament un registre de codi. Si és inexistent, duplicat o il·legible, resposta neutra. No hi ha escriptures, reserves, factures ni nous correus.
- `Cache-Control: no-store` i supressió de GET redueixen la difusió accidental del codi i la identitat, però **no** substitueixen controls de taxa ni autenticació d'altres APIs.

## Fitxers i procedència

| Fitxer | Estat |
| --- | --- |
| `web/ajax/obtenirDadesPromo.php` | Adaptat del blob `be54e211f7f05af64d3de3232140925b7af00d61`; no copiar `codi-drive`. |
| `web/js1619773569/mostrarInscripcions.min.js` | Adaptat del blob `62beec20edb7009eecb86b5b1288e2287a032c94`; preservades validacions comercials del navegador per UI. |
| `web/inc/PersonalPromotionPreview.php` | Nou helper de preview; no genera dret. |
| `web/tests/uc117_personal_promotion_preview_test.php` | Nova prova pura de 12 casos. |

**Dependències:** UC-014 (autoritat de preu; PR #874/#885 per rutes i client PAY); UC-020d (ús de codi); UC-111 (novell); UC-018 (regal prepagat). No alterar aquestes PR. L'auditoria anterior està a #943 i la previsualització `trobades` a #953. El text històric amb GET i DNI passa a **SUPERADA PER aquesta PR quan es fusioni**, però es conserva sense sobreescriure.

## Proves i límits

- Test pur: `php web/tests/uc117_personal_promotion_preview_test.php` (validesa, titular erroni, manca de document, curs/edició, ús, acumulació, caducitat, inici futur, percentatge, codi sense titular i import invàlid).
- **Proves PHP locals i MySQL/HTTP:** NO EXECUTAT. Cal provar navegador, formulari, POST directe, resposta de tretze atributs històrics, dos usuaris i log/cache sobre un entorn sintètic autoritzat. Una resposta amb dades de titular ha de fallar la verificació.
- **Risc funcional:** la validació final en el servidor de checkout només cobreix el camí autoritatiu sota els flags i les condicions actuals. No activar flags, no desplegar ni afirmar funcionalitat E2E.
- **Cicle UC-117 general:** TTL, reserva, consum després de pagament, recuperació i reversió segueixen per decidir/acreditar per tipus de dret. Aquesta PR no els implementa.

**NO-GO d'UC-117:** implementació acotada de privacitat en branca, pendent de proves i integració.


## Revalidació executable del 16/10/2026 — correcció de tipus i caché

**Main reconsultat:** `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` (després del baseline `ef5b841...`). Les modificacions directes del preview personal no consten en aquest delta de main; aquesta correcció és encara **en branca #957**.

### Error reproduït i corregit

La primera versió de `PersonalPromotionPreview::render()` feia cast de `USED`, `ACUM` i `TIPUS_CALC` a enter. Una fila sintètica amb aquests valors de text invàlid passava com si fossin zeros i retornava una previsualització promocional vàlida. **FAIL reproduït** amb PHP 8.4.24 a la primera versió (blob `616424736ebcf7ef64f7f302e44c5b6e9490b56e`). Això és un defecte defensiu del parser; no s'ha demostrat que les columnes numèriques del MySQL real continguin aquests textos.

La nova versió verifica explícitament els valors enters, valida només el camp d'import corresponent al mode i normalitza les columnes inactives de la resposta. Així també impedeix que un valor no utilitzat introdueixi el delimitador `|` al format d'onze camps.

### Caché del client

`web/pagina_inscripcions.php` carregava `mostrarInscripcions.min.js?ver=pay-2`. El canvi GET→POST al JavaScript podia no arribar a navegadors amb aquest recurs cachejat. La pàgina ara referencia `?ver=pay-3-uc117-post`. Aquest és un canvi només de cache-busting, no de política comercial.

### Proves realment executades

- **PASS 21/21 — unitàries pures**, PHP 8.4.24: `php web/tests/uc117_personal_promotion_preview_test.php`; els blobs locals contrastats bit a bit amb GitHub són `c020d784ef0fa2598b574490fd4c7d0b3feab2ce` (helper) i `8f918e9ff26e41144152b1bc8dc1fa3ca9d09e56` (test).
- **PASS 10/10 — unitàries pures** de la PR #953, en una còpia exacta dels blobs `341fb01574170b2dfed72e61010948508168ccde` i `b5a375bbc18cfa182fb4fd785f5899e9275ce9ce`; els seus commits continuen **a #953**, no a #957.
- **PASS PHP -l** dels quatre fitxers PHP base dels dos subrecorreguts, contrastats amb els blobs de GitHub.
- **PASS 5/5 — HTTP local sintètic** amb PHP `-S` i connector de prova no publicat: GET 400, POST vàlid 200 i resposta sense DNI, titular discordant 200 amb `0`, POST incomplet 400, codi inexistent 200 amb `0`; cap resposta conté el document del titular. L'endpoint és el blob `af0af649caac07f33698554308357406262caa5b`. **No equival a MySQL real, sessions, autenticació, navegador amb assets desplegats o verificació de seguretat pública.**
- **NO EXECUTAT:** MySQL/InnoDB, pagament i recuperació, PHP/MySQL del hosting, Selenium/browser real, SMTP i AEAT. Els tests només utilitzen dades fictícies; no s'ha accedit a cap BD real.

### Coordinació i no-go

- **PR #963 (UC-020 fallback Alumne PrisMa)** també modifica `web/js1619773569/mostrarInscripcions.min.js`, en hunks diferents. **Reconciliar els canvis de #957 i #963 abans de cap merge**, conservant el POST de consulta privada i el fallback a descompte AP. No copiar el JS de cap branca en bloc.
- **PR #967 (UC-020d)** treballa el claim atòmic de `CourseRegistrationPromotionGuard.php`: no tocar-lo en #957 ni concloure que aquest preview autoritzi el consum.
- El valor `document` del POST és una **declaració del formulari, NO autenticació del titular**. L'endpoint compara dades abans de retornar una oferta, però no prova identitat; cal qualificació de rate-limiting/anti-enumeració, inspecció de logs i permís públic abans d'activar-lo amb dades reals.
- Sense merge, desplegament, modificació de dades, migracions ni flags. El cicle de vida universal UC-117 continua pendent.

## Continuació d'implementació — rellotge de BD i endpoint executable (16/10/2026)

**Main revalidat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. El defecte UTC/Madrid reproduït a #943 queda corregit **en aquesta branca propietària #957**, no a main.

**SUPERADA PER aquesta secció:** la interpretació de DATAI/DATAF com a hores Madrid dins del preview. Són TIMESTAMP llegits segons el fus de sessió MySQL. La consulta calcula `CASE WHEN DATAI <= CURRENT_TIMESTAMP AND DATAF >= CURRENT_TIMESTAMP THEN 1 ELSE 0 END AS VALID_NOW`, el transmet com a dotzè valor llegit i el helper exigeix estrictament el veredicte 1. Un camp absent, nul, booleà o corrupte falla tancat. El paràmetre de rellotge PHP històric queda acceptat per compatibilitat però no autoritza ni denega una oferta de BD: la vigència depèn exclusivament del veredicte MySQL.

**Canvi de runtime:** endpoint + helper; no dades, cap escriptura, claim, factura ni correu. La resposta continua d'onze camps amb DNI buit, encara que el SELECT llegeixi dotze columnes internes.

**Proves noves realment executades (PHP 8.3.6):**
- `php web/tests/uc117_personal_promotion_preview_test.php`: **27/27 PASS**, incloent sis casos nous sobre veredicte absent/corrupte/NULL/booleà i discrepància de fus.
- `php web/tests/uc117_personal_preview_endpoint_simulated_test.php`: **8/8 PASS**, endpoint real en subprocessos, connector substituït i SELECT/bind_result verificats. GET, POST nominal, titular diferent, camp absent, codi absent/duplicat, DB fora de vigència i veredicte corrupte. **No és HTTP/MySQL real.**
- `php web/tests/uc117_personal_timestamp_contract_test.php [arrel]`: **PASS**, el timestamp futur de la sessió UTC ja no s'accepta.
- Lint dels quatre PHP runtime/helper/tests modificats o nous: **PASS**.

**Release:** el manifest únic es completa a #967 amb `inc/PersonalPromotionPreview.php` i `inc/MeetingPromotionPreview.php`. #957 conserva la propietat del preview personal; #953 conserva trobades. El candidat combinat, no una branca integrada, passa les sis comprovacions de dependències de preview. #963 comparteix JS i necessita reconciliació abans de merge.

**Pendents reals:** autenticació/anti-enumeració i observació del fus de MySQL del hosting, navegador, cache/logs, MySQL i entorn; consum/restitució del codi segons contracte de UC-117. No s'ha desplaçat cap política de negoci ni modificat el writer d'alta. UC-117 continua PARCIAL. Sense merge, desplegament, FTP, migracions, flags o correus.
