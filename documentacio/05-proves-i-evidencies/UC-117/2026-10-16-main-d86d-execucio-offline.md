# UC-117 · Evidència offline nova sobre main d86d i candidat #953 (16/10/2026)

**Baseline examinat:** `main d86dbe48e24dc3156296b071f99cc0354ad4f418`. **PHP CLI:** 8.4.24; **Node:** v22.16.0. Reexecució en directori local aïllat a partir de codi text del connector GitHub. **Cada fitxer PHP/JS emprat es va contrastar amb `git hash-object` i el blob exacte del repositori; cap BD real, SMTP ni HTTP.** El test de l'endpoint crea subprocessos PHP amb connector sintètic, no accedeix al servidor.

## Resultats executats ara

| Comprovació / ordre lògica | Origen i blobs verificats | Resultat |
| --- | --- | --- |
| `php web/tests/uc117_personal_promotion_preview_test.php` | main: helper `4920c1e78f6022916cca0e6afdea6553ae3a1a31`, test `ba8a570812faac3139dfdcd49acaf700b8203920` | **PASS 27/27**: titular, cursos, edició, ús, acumulació, imports, modes, veredicte SQL i privacitat |
| `php web/tests/uc117_personal_preview_endpoint_simulated_test.php` | main: endpoint `38688a5f45cf5749a903896f2632a24bad4c7697`, helper anterior, test `8733eeaa821dd6d973b9c2690df6334d0968f4a8` | **PASS 8/8**, connector de prova i subprocessos `php -n`; GET, POST, codis absents/duplicats, validacions i veredicte |
| `php web/tests/uc117_personal_timestamp_contract_test.php [checkout-root]` | main: test `80f80104a50800f6dcd97c81d731ea9ec98de924` + helper `4920c1e7...` | **PASS**: timestamp UTC futur denegat |
| `php web/tests/uc117_meeting_promotion_preview_test.php` | **#953, NO main**: helper `341fb01574170b2dfed72e61010948508168ccde`, test `b5a375bbc18cfa182fb4fd785f5899e9275ce9ce` | **PASS 10/10**, valoracions pures; no confirma integració de l'endpoint |
| `php -l` dels set fitxers PHP precedents | Quatre PHP base de main (helper, test, endpoint, test endpoint), UTC main i dos PHP #953 | **PASS 7/7** |
| `node --check` del diagnòstic de nova PR #943 | test publicat amb blob `273aabf6d2b2a96ec7a740f31bbaeba34c07abe2` (local exactament idèntic) | **PASS** sintaxi Node |
| Diagnòstic Node amb fixture *vulnerable* vs fixture *blindada* | Mateix test exacte #943; les fixtures es creen localment i NO provenen del writer real | **PASS 4/4** fixtures del detector; fixture vulnerable dona **FAIL previst**, fixture blindada dona **PASS** |
| Inspecció sobre els writers reals del codi GitHub | main `1ed5040aa695d1c281ead8975a10d17ba2aa89f5`; #943 `e07c92e348e414e16296e76194e1a8450722facd`; #978 `afe03c12a5557740f4ddc6cf031fed64441282cc` | **FAIL / GAP** per manca de guarda general personal + trobades quan pricing OFF. Aquesta comprovació sobre fonts reals es va fer amb la mateixa regla del detector en V8, **no executant Node sobre el checkout complet** |
| Inventari estàtic de 15 condicions de main | Fitxers del writer, helpers, JS, previews, manifest i lector SIF | **11 PASS ESTÀTIC / 4 GAP**: trobades no integrades, `LIKE`, claim sense relectura sota lock, promoció amb pricing OFF |

**Precisió:** `PASS 27/27`, `8/8`, UTC i `10/10` són execucions PHP actuals de còpies bit a bit idèntiques als blobs. El `10/10` de trobades **és d'una branca pendent**, no de main. Els tests de l'endpoint són subprocessos PHP amb adaptador simulat, no HTTP real. Les comprovacions Node de fonts reals es limiten a inspecció estàtica. El FAIL del bypass és intencionadament visible per impedir GO prematur; no s'ha corregit aquí perquè #978 n'és el front propietari.

## Encara NO EXECUTAT

No s'ha executat el `enviarInscripcio.php` real amb mysqli/BD, connexió ni motor InnoDB, cap dues sessions, ni navegador, cache/rate limiting, SMTP, Redsys, factura, AEAT, HTML públic, staging de domini, E2E, migracions, flag ni desplegament. No s'ha llegit informació real d'alumnes, codis reals o secrets. La imatge PHP CLI d'aquest entorn no té extensió `mysqli`/PDO MySQL disponible; no és vàlid fingir el funcionament de les proves que ho requereixen. Les comprovacions compartides d'UC-107 que s'havien ajornat es mantenen ajornades.

**Dependències:** writer i test final de denegació del legacy en #978 ([incidència concreta](https://github.com/orgmeriemprismacat-del/verifactu/pull/978#issuecomment-6217383765)); #967 row lock, #953 `trobades`, reconciliació del manifest #967/#976. Sense implementació competidora ni aprovació de regla comercial nova.