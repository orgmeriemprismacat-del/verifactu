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
