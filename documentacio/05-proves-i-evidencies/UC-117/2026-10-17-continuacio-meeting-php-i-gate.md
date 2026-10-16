# UC-117 — Continuació executable: endpoint trobades i detector de bypass (17/10/2026)

**Àmbit:** regressions sense xarxa, sense BDs reals, sense correus, sense TPV ni AEAT. No s'ha fet merge, desplegament, FTP, DDL ni activació de flags.

## Fonts exactes i procedència

- \`main\` inicial de la revalidació: \`89859625f94629c56d83649cf7c62358a962f22d\` (17/10/2026, reconsultat).
- Candidat preview trobades a **PR #953** HEAD \`05c1c6d63a9de8eed5f6d9bf06c60136e50485fd\`: \`web/ajax/obtenirCodisPromo.php\` blob \`c368bf203cb1010e42bfb2b25737bca24477fd34\` i \`web/inc/MeetingPromotionPreview.php\` blob \`341fb01574170b2dfed72e61010948508168ccde\`. **NO integrats a main.**
- \`main\` preview personal: \`web/inc/PersonalPromotionPreview.php\` blob \`4920c1e78f6022916cca0e6afdea6553ae3a1a31\`; test \`web/tests/uc117_personal_promotion_preview_test.php\` blob \`ba8a570812faac3139dfdcd49acaf700b8203920\`. **Ja integrats.**
- Test nou independent d'aquesta PR #943: \`web/tests/uc117_meeting_preview_endpoint_simulated_test.php\`, blob \`1debe779d87a80cf93589acca7ba3e4bed17ff14\`.
- Test estàtic corregit de #943: \`web/tests/uc117_promo_pricing_off_static_contract_test.cjs\`, blob \`672a47888e422600d2b054c7f19551ff0a356ea2\`.
- Writers reconsultats des del connector GitHub: \`main:web/ajax/enviarInscripcio.php\` blob \`981782d947158257a7cc5eabaa5846b4dd2311a0\` i **#978** blob \`0eb6bcfba681e8500dd04aeef5cf55e56ea05675\`. El segon és en branca; no és codi main.

## Proves realment executades

Entorn de treball efímer: PHP CLI **8.4.24**, Node **22.16.0**. Es van reconstruir localment els fitxers textuals exactes de GitHub; \`git hash-object\` va coincidir amb els blobs identificats abans de l'execució. Dades fictícies, connector mysqli substituït aïlladament en un subprocessos \`php -n\`, sense carregar l'accés real a la BD.

| Prova / ordre | Resultat | Què cobreix |
| --- | --- | --- |
| \`php -n web/tests/uc117_meeting_preview_endpoint_simulated_test.php <checkout-amb-#953>\` | **10/10 PASS** | PHP real de l'endpoint #953, sentència SELECT i bind exactes, validació d'entrades, filtratge sintètic, codis vàlids/expirats/inactius, comes, error de lectura 500 sense payload |
| \`php -n web/tests/uc117_personal_promotion_preview_test.php\` | **27/27 PASS** | Helper main real, titular, període segons veredicte BD simulat, valor, privadesa |
| \`php -n -l\` dels dos helpers, endpoint de trobades, test personal i nou test | **5/5 PASS** | Sintaxi PHP |
| \`node --check web/tests/uc117_promo_pricing_off_static_contract_test.cjs\` | **PASS** | Sintaxi Node |
| \`node web/tests/uc117_promo_pricing_off_static_contract_test.cjs <fixture-vulnerable>\` | **7/7 fixtures PASS**, diagnòstic final **FAIL esperat** (\`exit=1\`) | El test distingeix bypass abans del bloc AP del simple retorn HTTP 409 |
| \`node web/tests/uc117_promo_pricing_off_static_contract_test.cjs <fixture-protegida>\` | **7/7 fixtures PASS**, contracte final **PASS** (\`exit=0\`) | Denegació real de codis personal i trobades abans d'IDPAG |
| Execució de la mateixa lògica de detecció estàtica sobre els **dos writers recuperats de GitHub** | **FAIL/GAP als dos** | No es veu una guarda general de \`promocioAplicada\` i \`promocioATrobadaplicada\` quan el pricing autoritatiu és OFF. **No és la CLI Node sobre un checkout complet** |

**Correcció respecte de l'històric:** després de #1013 el writer usa \`mustValidateSubmittedDiscount(pricingFromEnvironment(), ...)\`. El detector antic buscava literalment \`if (CourseRegistrationDevActivation::pricingFromEnvironment())\` i podia fallar per àncora desconeguda. El detector ara reconeix ambdues formes, però el **FAIL funcional persisteix** amb el codi del 17/10/2026. \`http_response_code(409)\` sense \`return\`, \`exit\` ni excepció no es considera bloqueig.

## Proves no executades i dependències

- **NO EXECUTAT:** SQL real MySQL 8/InnoDB, dues connexions, transaccions/canvis de dades, HTTP natiu, navegador/cache, autenticació/rate limit, SMTP, Redsys, factures, PDF/QR, AEAT, DEV/PRE/PROD i E2E.
- El test d'endpoint de trobades es publicarà a **#943** però necessita una còpia composada que contingui el codi de **#953**; executar-lo directament sobre main o #943 sense aquest helper no és una prova del candidat complet.
- La vulnerabilitat del fallback queda en **#978**, sense implementació duplicada des de #943; incidència revalidada al [comentari de la PR #978](https://github.com/orgmeriemprismacat-del/verifactu/pull/978#issuecomment-6225899197).
- Relectura sota lock i fingerprint en **#967**; composició final de manifest amb altres branques pendent. El muntatge local no equival a merge ni a release verificat.
- Es mantenen expressament ajornades les proves compartides UC-107 d'entorn. La UC-117 continua **PARCIAL / NO-GO**; cap política nova de recuperació/TTL/consum ha estat aprovada aquí.
