# UC-069 · Enduriment del guard de consentiment fiscal en entorn TEST HTTP

**17/10/2026 — IMPLEMENTAT I PROVAT FOCALMENT A LA BRANCA #944, NO INTEGRAT.** Main de revisió: `89859625f94629c56d83649cf7c62358a962f22d`. PR #944: `audit/uc069-snapshot-fiscal-20261016`, OPEN/DRAFT. Dependència propietària #852: `5d5b88abf0efa89c3bd4d91d3b03f8b2c88a09fa`. Sense merge, desplegament, FTP, migració, activació ni dades reals.

## Defecte reproduït abans de corregir

La política de `sif/src/Service/InvoiceBeforePaymentFiscalConsentGate.php` **permetia un `confirmationWriter=null` amb `SIF_ENV=test/testing` independentment de `PHP_SAPI`**. En el projecte, `test` també és un entorn HTTP `pay-test.prisma.cat` amb BD `sif_test`, no només una prova aïllada. Per tant, aquesta excepció de compatibilitat podia ometre la postcondició d'evidència `billing_profile_history + sif_audit_event` en un procés HTTP si la resta d'autoritzacions permetien arribar al servei. No consta factura indeguda ni cap exploitació amb dades reals.

**Reproducció local controlada:** classes exactes GitHub, PHP **8.4.24** i `php -S 127.0.0.1` amb router sintètic sense DB, sessió, HMAC, emissió ni configuració real: `SIF_ENV=test`, es crida `assertCanIssue(null, 'test')`. Abans: **HTTP 200** amb `PHP_SAPI=cli-server`. Després: **HTTP 403** amb el mateix router i procés. És una prova de la branca de consentiment, **no** prova HTTP/TLS/HMAC de negoci.

## Correcció integrada només en la PR propietària

- `sif/src/Service/InvoiceBeforePaymentFiscalConsentGate.php`: el cas sense callback només admet `test/testing` **i** `PHP_SAPI === 'cli'`. SAPI web `cli-server`, `fpm-fcgi`, `cgi-fcgi` i `apache2handler` queden fora de l'excepció. Sense escriptor/acceptació → **403** abans de crear factura. El camí amb `confirmationWriter` conserva `wrapForIssuer` i exigeix `assertRecorded` dins la transacció. Blob antic `b83948270618e2fe9e04f582e0503ea2dde533d7`; blob nou `34931684362d06c39f271065af90eb626f49f66d`; [commit `7d9cd0e`](https://github.com/orgmeriemprismacat-del/verifactu/commit/7d9cd0e124cea2332d871ce2a4cd54429846218d).
- Runner executable `sif/tests/run-uc069-sapi-consent-no-db.php`: casos de política per entorn/SAPI sintètic, `assertCanIssue` real i `wrapForIssuer` sense BD. Blob `bbcd51f9e7f677aa2e76323122f6235243e5824f`; [commit `eb03a03`](https://github.com/orgmeriemprismacat-del/verifactu/commit/eb03a03ddd0e1c78f088bbad729d3e4bb2dd2642).
- Workflow propietari `.github/workflows/uc069-confirmation-pure.yml`: path trigger, `php -l` i `php -n` per runner nou. Blob `ca27941013053b1fa973740e85655a9c986801c8`; [commit `1b0344e`](https://github.com/orgmeriemprismacat-del/verifactu/commit/1b0344e743d25e011badebf5579d7d216ea322f0).

**SUPERADA PARCIALMENT** l'antiga frase «TEST sintètic pot ometre el callback»: ara només TEST *PHP CLI*, no el servidor TEST. Es conserva el bypass dels tests CLI purs existents; els canals HTTP no estan activats.

## Comprovacions executades en aquesta represa

| Execució focal | Resultat | Límit |
| --- | --- | --- |
| Fitxer guard vell i `SifException` copiats exactament i comparats per Git blob | PASS de procedència `b8394827` i `666b776e` | Sense checkout general |
| `php -S` amb el guard original / `SIF_ENV=test` | HTTP **200**, defecte reproduït | Router sintètic de prova, no PAY real |
| `php -S` amb el guard corregit / mateix router | HTTP **403**, corregit | Sense HMAC, DB o factura |
| `php -n sif/tests/run-uc069-sapi-consent-no-db.php` | **24 PASS / 0 FAIL** | Predicat pur + controls de servei, no HTTP |
| `php -l` del guard i runner | **2 PASS** | Només sintaxi |
| Comparació de blobs GitHub ↔ fitxers locals modificats | **2/2 PASS** (`34931684` / `bbcd51f9`) | No suite total |

Evidència serialitzada: [2026-10-17-test-sapi-consent.json](../../05-proves-i-evidencies/UC-069/2026-10-17-test-sapi-consent.json). Les execucions i els SHA d'altres documents/PR són anteriors i no s'han reexecutat aquí.

## Dependència del front #852 i criteri de tancament

A `sif/src/Service/InvoiceService.php::issueInvoice` (propietat exclusiva de #852), el fallback **si `InvoiceBeforePaymentFiscalConsentGate` és absent** encara admet `SIF_ENV=test/testing` sense restringir `PHP_SAPI`. És una altra via condicional d'omissió; **no s'ha modificat aquest fitxer** per evitar un canvi competidor. [Defecte, prova i correcció indicada directament a #852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852#issuecomment-6225859520). Fins que #852 corregeixi el fallback, **NO-GO** per a l'emissió UC004 amb codi parcial. Tampoc es pot donar per resolta la UC-069 de tots els canals per aquesta millora.

La resta de dependències continuen sota #945/#942 (dades fiscals, NIF/IDOtro), #871 (precisió), #856 (multireceptor) i #885 (CURS). **NO EXECUTAT / expressament ajornat:** MySQL/nonce/locks, HTTP/TLS/HMAC d'entorn, navegador, Redsys, PDF/QR/XML/AEAT, SMTP, hosting i E2E. Cap aprovació de política fiscal internacional ni activació d'IDOtro.

## Comparació actual de la PR amb main — paths solapats

A la reconsulta `main@89859625f94629c56d83649cf7c62358a962f22d`, base de #944 `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`: s'han revisat **17 fitxers modificats per #944** contra els seus blobs a la base i a main mitjançant `fetch_file`. Els **16 paths executables/proves** revisats tenen el **mateix blob a base i a main**; el **registre compartit** `00-control/01-governanca/registre-decisions.md` sí ha avançat (base `088fe59cccbf3d1bdc1db92927956c9ff2f41dad`, main `1515b87bb4a6f8605ffb00e57e5cab240751fd62`). L'històric UC069 i les decisions més noves de main s'han de reconciliar en integrar: **no sobreescriure el fitxer canònic amb la versió antiga de la PR**. Els fitxers afegits a #944 no formen part d'aquesta comprovació de solapament. GitHub marca #944 `mergeable=false`; no atribuir totes les causes només a aquest registre sense una comprovació de merge i no fer rebase/merge sense autorització.

Aquesta paritat de blobs **és una revisió estàtica**, no una prova PHP ni un GO d'integració. El fallback de `InvoiceService.php` continua en el front #852; no hi ha implementació competidora.

## Nou prerequisit de canal detectat sense promoció insegura

El codi **després** dels `503` d'`intranet/ajax/alumnes/sifFacturaAbansPagar.php`, `sifFacturaAbansPagarEntitats.php` i `sifFacturaAbansPagarDocument.php` fa `require_once $root . '/Date.php'`. La consulta directa a `main@89859625f94629c56d83649cf7c62358a962f22d` ha retornat **404** per `intranet/Date.php`. `codi-drive/intranet-actual/Date.php` i `original/intranet/Date.php` tenen el **mateix blob** `567fc49567a90297169cca4cc81d81625e3833ca`; és una classe llegat, no una dependència fiscal canònica ni una justificació per copiar-la sense revisar els objectes de sessió. A més, els tres endpoints deserialitzen un objecte d'Intranet llegat, la compatibilitat i les classes admeses del qual **no s'han verificat exhaustivament**. `intranet/inc/comprovarSessio.php` ja restringeix la deserialització de l'usuari a `Usuari` i `Text`; això no certifica la forma de l'altre objecte.

**Classificació:** dependència concreta **PENDENT DE DETERMINAR / VALIDAR** abans de publicar el canal, no error d'una ruta actualment accessible perquè el 503 es retorna primer. Cal validar la forma serialitzada, incorporar només les classes estrictament necessàries o substituir el transport per un context d'autorització verificable; no restaurar indiscriminadament el `Date.php` antic ni habilitar els endpoints sense revisió de sessió. **NO EXECUTAT:** deserialització de sessions reals, prova integrada del canal, desplegament.

## Addenda 17/10/2026 · bloqueig central #852 resolt en la branca propietària

**SUPERADA PARCIALMENT la dependència «fallback HTTP TEST encara pendent de #852»** dels apartats anteriors: el front propietari #852 ha publicat [`b8fbd50`](https://github.com/orgmeriemprismacat-del/verifactu/commit/b8fbd50aa85f0963bfd52f6bce3eabd3f36c2234) a `sif/src/Service/InvoiceService.php` (blob `f7c940c5875113ff086f6b328ee080c10d21668e`). La via de dependència absent ara exigeix `test/testing` **i** `PHP_SAPI=cli`, no HTTP PAY-TEST. Runner ampliat i dossier específic [#852/09](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/f03-school-assumption-atomic-guard-20261014/documentacio/04-casos-us/UC-069/09-fallback-central-sapi-2026-10-17.md). **12/12 PASS** només de la funció pura reproduïda; runner complet no executat. Cap merge ni verificació HTTP integrada.
