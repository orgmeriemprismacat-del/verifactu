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
