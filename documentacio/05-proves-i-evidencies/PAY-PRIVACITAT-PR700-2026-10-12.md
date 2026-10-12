# PAY PR #700 — comprovació posterior del 12/10/2026

## Abast i origen

- Branca: `fix/pay-privacy-666-678-reconciled-2026-10-12`.
- Contrastos de contingut a GitHub: 18/18 plantilles canòniques amb vendors
  locals i sense els literals de GTM/GA4/Google Ads/CDN coneguts. És revisió
  estàtica de codi; no prova xarxa dinàmica ni tots els recursos AJAX.
- Tres consumidors AJAX heretats de taller, bescanvi i PACK/GRUP utilitzen ara
  `LegacyPaymentToken::decode()` en lloc de desxifrar abans de la MAC.
- Resposta HTML del bescanvi: codi regal i correu escapen entitats HTML.

## PHP local executat

Entorn: PHP 8.4.24 CLI, dades **exclusivament sintètiques**.

- `web/inc/LegacyPaymentToken.php` reproduït byte a byte des de GitHub:
  `git hash-object` = `f1732d7394f522e6dfbc6a3deae3ec14471d15da`,
  mateix blob que la branca.
- `php -l` sobre aquest fitxer: **PASS**.
- Criptograma de prova AES-128-CBC/sha256 amb un identificador fictici:
  decodificació correcta i rebuig de HMAC manipulada: **PASS**.
- **Risc confirmat:** modificant només l'IV, mantenint el ciphertext i la HMAC,
  un plaintext sintètic `12345` podia esdevenir `22345` sense fallada de
  la HMAC. No és un token real i no s'ha consultat cap identificador real.
  Això és inherent al format legacy on la HMAC no cobreix l'IV.

## Pendent abans de GO

- Executar `php web/tests/pay_legacy_token_consumers_test.php` **sobre la
  release completa** i PHP lint dels tres AJAX, més tota la suite PAY/WEB;
  el resultat de la fixture local no es pot atribuir a aquestes suites.
- Executar amb Chromium/Firefox/mòbil a PAY de DEV/PRE i contrastar HAR,
  `Referer`, `Cache-Control`, cookies, CSP efectiva, SVG, modal i tots els
  AJAX. GitHub Actions no ha aportat steps/logs de proves completades.
- Acreditar el SHA desplegat. El dossier
  `documentacio/05-proves-i-evidencies/HOSTING-DEV-PRE-2026-10-12/auditoria.json`
  de `main` identifica `deployed_sha=null` i desplegament parcial: no
  permet atribuir proves HTTPS al codi d'aquesta PR.
- Migrar a token autenticat amb IV, `exp`, origen/propòsit, reemissió,
  tall legacy documentat (#271). Mentre els tokens antics siguin
  acceptats, el tractament de la MAC prèvia al desxifrat **no és una
  remediació criptogràfica completa**.
- E2E Redsys/SIF/DB, idempotència, callbacks i prova de no duplicació,
  més accés/logs del primer GET amb bearer legacy.

**Resultat actual: hardening implementat en branca, prova sintètica parcial
PASS, no certificat en navegador/hosting, DRAFT i NO-GO de desplegament.**

## Continuació posterior — sincronització i proves locals

- Branca sincronitzada amb `main` commit `4871afef548e0a4d1845e0387ae8758ecf2520ce`
  mitjançant commit de merge `229841c668ddf2606e5f37dda9209b07fce16edc`,
  preservant el registre de decisions PAY i tots els canvis econòmics.
- PHP 8.4.24 local, `LegacyPaymentToken.php` amb hash Git
  `f1732d7394f522e6dfbc6a3deae3ec14471d15da`: `php -l` PASS;
  test sintètic de descodificació vàlida, MAC i ciphertext manipulats:
  PASS. Manipular un byte de l'IV canvia l'ID 12345 a 13345 tot
  mantenint la HMAC: risc de format legacy confirmat.
- Smoke local PHP 8.4: regex del nou auditor de `<link rel=stylesheet>`
  remot i `dataLayer` inline validada amb `php -l` i una mostra
  sintètica, PASS. **No** és execució del fitxer PHP complet del repositori
  ni de `PayCheckoutRemoteScriptAuditTest`.
- No hi ha Playwright instal·lat al contenidor d'aquesta revisió; no s'ha
  acreditat Chromium ni peticions HTTP del hosting. CI de GitHub mostra
  workflows en error sense evidència de passos executats.
- Regressions noves preparades al repositori; executar lint/suites completes
  i proves de navegador/Apache abans de la fusió.

## Verificació posterior a la fusió — 12/10/2026 (Work)

Aquest apartat actualitza l'estat d'integració; els apartats anteriors són evidència històrica i les mencions a DRAFT/branca pendent ja no descriuen l'estat actual de #700.

- #700 **fusionada** a main el 2026-10-12T02:26:10Z (04:26 Europe/Madrid).
  Commit de fusió: `091c5750982862c9699f5a4df77d932e7b1c302a`.
- Baseline de codi revisada: `b947a5abb0a66dd79f50bca355177828681143f0`.
- Execució local Node 24.19.0, fitxers recuperats de la baseline fixada:
  - `node web/tests/pay_privacy_course_cutover_contract_test.cjs`: **PASS**.
  - `node web/tests/pay_browser_privacy_contract_test.cjs`: **PASS**.
  - 18 pàgines canòniques, absència dels carregadors coneguts GTM/GA4/Ads/CDN,
    sintaxi dels bundles, intercanvi de fragment/neteja de query en DOM sintètic,
    manifest overlay i conservació del checkout SIF.
  - Tres vendors locals amb SHA-1 Git i SHA-256 comprovats contra el manifest.
    El vendor Font Awesome s'ha recuperat per blob perquè fetch_file retornava
    contingut buit; s'han normalitzat exclusivament salts finals afegits pel
    transport local fins recuperar els hashes exactes. No s'ha alterat codi del repo.
- Revisió estàtica: cookie host-only Secure/HttpOnly/SameSite=Strict i path AJAX
  restringit; POST amb host/origen exactes; selector view no autoritza sense
  cookie; 303 abans del render en fronteres amb bearer al path; CSP restringida
  a PAY/WEB del mateix entorn i formulari Redsys. **No és prova HTTP executada.**
- Token legacy a la baseline: `LegacyPaymentToken::decode()` autentica només
  ciphertext, sense IV ni camp exp. La cookie de sessió no imposa caducitat
  funcional ni revocació del token. El primer GET amb bearer continua exposat
  als logs previs al 303. La migració gp2/cutoff no queda resolta per #700.
- Navegador Chrome de Work: visita directa a
  `https://pay-dev.prisma.cat/pagaments/` retorna **404 Not Found**.
  No s'ha usat cap token, dada personal o pagament. No s'han provat altres
  rutes ni es dedueix que tot PAY estigui caigut. Sense pàgina canònica accessible
  ni SHA desplegat acreditat, no es poden validar cookies/CSP efectives,
  peticions AJAX, consentiment ni HAR del checkout.
- CI PAY del head #700: run `38195433274`, job `114636904360`,
  estat failure, `steps=null`, `logs_url=null`. No aporta PASS ni permet
  atribuir el failure a una regressió concreta.
- PHP CLI absent en aquest entorn: no executats els tests PHP/HTTP ni la fixture
  Playwright que requereix render PHP. La suite estàtica no els substitueix.

**Estat:** IMPLEMENTAT I INTEGRAT; PROVAT localment estàtic parcial;
VERIFICAT al hosting: pendent (ruta observada 404); DESPLEGAT: no acreditat.
NO-GO d'activació fins validar release/hosting, gp2/TTL/revocació/cutoff/logs
i navegador amb cookies/consentiment acceptats i rebutjats.
