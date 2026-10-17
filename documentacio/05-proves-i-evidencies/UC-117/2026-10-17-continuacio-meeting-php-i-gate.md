# UC-117 — Continuació executable: endpoint trobades i detector de bypass (17/10/2026)

**Àmbit:** regressions sense xarxa, sense BDs reals, sense correus, sense TPV ni AEAT. No s'ha fet merge, desplegament, FTP, DDL ni activació de flags.

## Fonts exactes i procedència

- `main` inicial de la revalidació: `89859625f94629c56d83649cf7c62358a962f22d` (17/10/2026, reconsultat).
- Candidat preview trobades a **PR #953** HEAD `05c1c6d63a9de8eed5f6d9bf06c60136e50485fd`: `web/ajax/obtenirCodisPromo.php` blob `c368bf203cb1010e42bfb2b25737bca24477fd34` i `web/inc/MeetingPromotionPreview.php` blob `341fb01574170b2dfed72e61010948508168ccde`. **NO integrats a main.**
- `main` preview personal: `web/inc/PersonalPromotionPreview.php` blob `4920c1e78f6022916cca0e6afdea6553ae3a1a31`; test `web/tests/uc117_personal_promotion_preview_test.php` blob `ba8a570812faac3139dfdcd49acaf700b8203920`. **Ja integrats.**
- Test nou independent d'aquesta PR #943: `web/tests/uc117_meeting_preview_endpoint_simulated_test.php`, blob `1debe779d87a80cf93589acca7ba3e4bed17ff14`.
- Test estàtic corregit de #943: `web/tests/uc117_promo_pricing_off_static_contract_test.cjs`, blob `672a47888e422600d2b054c7f19551ff0a356ea2`.
- Writers reconsultats des del connector GitHub: `main:web/ajax/enviarInscripcio.php` blob `981782d947158257a7cc5eabaa5846b4dd2311a0` i **#978** blob `0eb6bcfba681e8500dd04aeef5cf55e56ea05675`. El segon és en branca; no és codi main.

## Proves realment executades

Entorn de treball efímer: PHP CLI **8.4.24**, Node **22.16.0**. Es van reconstruir localment els fitxers textuals exactes de GitHub; `git hash-object` va coincidir amb els blobs identificats abans de l'execució. Dades fictícies, connector mysqli substituït aïlladament en un subprocessos `php -n`, sense carregar l'accés real a la BD.

| Prova / ordre | Resultat | Què cobreix |
| --- | --- | --- |
| `php -n web/tests/uc117_meeting_preview_endpoint_simulated_test.php <checkout-amb-#953>` | **10/10 PASS** | PHP real de l'endpoint #953, sentència SELECT i bind exactes, validació d'entrades, filtratge sintètic, codis vàlids/expirats/inactius, comes, error de lectura 500 sense payload |
| `php -n web/tests/uc117_personal_promotion_preview_test.php` | **27/27 PASS** | Helper main real, titular, període segons veredicte BD simulat, valor, privadesa |
| `php -n -l` dels dos helpers, endpoint de trobades, test personal i nou test | **5/5 PASS** | Sintaxi PHP |
| `node --check web/tests/uc117_promo_pricing_off_static_contract_test.cjs` | **PASS** | Sintaxi Node |
| `node web/tests/uc117_promo_pricing_off_static_contract_test.cjs <fixture-vulnerable>` | **7/7 fixtures PASS**, diagnòstic final **FAIL esperat** (`exit=1`) | El test distingeix bypass abans del bloc AP del simple retorn HTTP 409 |
| `node web/tests/uc117_promo_pricing_off_static_contract_test.cjs <fixture-protegida>` | **7/7 fixtures PASS**, contracte final **PASS** (`exit=0`) | Denegació real de codis personal i trobades abans d'IDPAG |
| Execució de la mateixa lògica de detecció estàtica sobre els **dos writers recuperats de GitHub** | **FAIL/GAP als dos** | No es veu una guarda general de `promocioAplicada` i `promocioATrobadaplicada` quan el pricing autoritatiu és OFF. **No és la CLI Node sobre un checkout complet** |

**Correcció respecte de l'històric:** després de #1013 el writer usa `mustValidateSubmittedDiscount(pricingFromEnvironment(), ...)`. El detector antic buscava literalment `if (CourseRegistrationDevActivation::pricingFromEnvironment())` i podia fallar per àncora desconeguda. El detector ara reconeix ambdues formes, però el **FAIL funcional persisteix** amb el codi del 17/10/2026. `http_response_code(409)` sense `return`, `exit` ni excepció no es considera bloqueig.

## Proves no executades i dependències

- **NO EXECUTAT:** SQL real MySQL 8/InnoDB, dues connexions, transaccions/canvis de dades, HTTP natiu, navegador/cache, autenticació/rate limit, SMTP, Redsys, factures, PDF/QR, AEAT, DEV/PRE/PROD i E2E.
- El test d'endpoint de trobades es publicarà a **#943** però necessita una còpia composada que contingui el codi de **#953**; executar-lo directament sobre main o #943 sense aquest helper no és una prova del candidat complet.
- La vulnerabilitat del fallback queda en **#978**, sense implementació duplicada des de #943; incidència revalidada al [comentari de la PR #978](https://github.com/orgmeriemprismacat-del/verifactu/pull/978#issuecomment-6225899197).
- Relectura sota lock i fingerprint en **#967**; composició final de manifest amb altres branques pendent. El muntatge local no equival a merge ni a release verificat.
- Es mantenen expressament ajornades les proves compartides UC-107 d'entorn. La UC-117 continua **PARCIAL / NO-GO**; cap política nova de recuperació/TTL/consum ha estat aprovada aquí.


## Control addicional del manifest després del merge #1041

**Nou tall de main:** `62939a416fcce1029a1275879a18b01fcc55bc5b`, manifest `ae24f6b95d7f18f3984fab3423a0aab5cda584a2`. Els manifests propietaris #967 `cd658498236ed33fcc86aa3a545c1b289d084822` i #976 `7834898f0cffdb6eb969fd3b375addb4180ac0e6` no cobreixen tots els `webFiles/webRuntimeFiles` de main. Comparació directa dels arrays JSON retornats per GitHub: #967 manca 1+4 entrades de main i afegeix 2 helpers UC-117; #976 manca 1+12 entrades i no afegeix cap ruta als dos arrays. **No** s'ha creat cap release composta ni fet merge.

**Test publicat a #943:** `web/tests/uc117_preview_release_contract_test.cjs` blob `199fab41f33aab847c309ecfc4173be3408762b0`. Ara suporta un manifest base opcional de main i conserva la comprovació de dependències d'ambdós previews; exigeix el fingerprint quan el guard el referencia i denega empaquetar l'escriptor legacy 2023 `ajax/obtenirCorreusValidsPromo.php`.

Execució Node 22.16.0 en directori sintètic:

| Escenari de test de manifest | Resultat |
| --- | --- |
| `node --check` del fitxer exacte | **PASS** |
| Fonts sintètiques + candidat additiu complet + manifest base fictici | **15 PASS / 0 FAIL**, exit 0 |
| Eliminar una dependència del base `inc/Uc107ConfirmationRecovery.php` | **14 PASS / 1 FAIL**, exit 1 esperat |
| Afegir el generador de campanya retirat al manifest | **14 PASS / 1 FAIL**, exit 1 esperat |

**Precisió:** les tres proves Node anteriors són fixtures de manifests; el diagnòstic de 5/13 rutes absents de #967/#976 sí deriva dels arrays reals de GitHub, però no s'ha executat aquesta CLI amb un paquet físic WEB/PAY ni E2E. Les incidències s'han notificat als propietaris [#967](https://github.com/orgmeriemprismacat-del/verifactu/pull/967#issuecomment-6225955284) i [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6225955799). Sense cap substitució de manifest ni validació d'entorn.


## GitHub Actions després dels commits d'aquesta continuació

Candidat #943 HEAD `7d578121dd9cb03729f5995cc46eb183d3a27e3c`. GitHub mostra **10 workflow runs de PR amb conclusió failure** i cap status combinat detallat. S'han inspeccionat els jobs `channel-scope` (117227888481), `isolated-php-checks` (117227889397) i `sif-tests` (117227888872): tots consten `failure` i la consulta de steps retorna `[]`. **No es pot atribuir el vermell a un assert ni afirmar que la suite hagi arribat a executar-se.** Les execucions CLI locals d'aquest document són proves separades i amb blobs exactes verificats. CI **NO VERIFICADA**; GO prohibit.
