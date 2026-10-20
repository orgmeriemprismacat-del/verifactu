# UC-128 + UC-019 · Preservar l'oferta comercial denegada al confirmar la factura (17/10/2026)

> **VIGENT PER AQUEST DELTA de #945, sense integració a main.** **SUPERADA PARCIALMENT** la conclusió del dossier [17](17-integracio-propietaris-uc069-v2-i-multireceptor-2026-10-17.md) que tots els canvis de `main` necessaris a PAY ja estaven reconciliats. El main actual incorpora un contracte UC-019 que els dos fitxers antics de la PR #945 encara no contenien; s'ha adaptat preservant els guards UC-128.

## Tall i decisions vigents

- Repositori `orgmeriemprismacat-del/verifactu`, `main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd`. `AGENTS.md`, decisions fiscals UC-069/UC-087/UC-088 del registre canònic i `DEC-UC128-MINIM-2026-10-16-01` (encara en #945) consultades. No hi ha cap decisió comercial ni fiscal nova.
- **Regla ja integrada a main (UC-019):** una oferta USOC denegada i reclassificada com a ordinària/AP no és una inscripció pagable genèrica sense prova. Cal conservar **`REQUEST_ID`, destinatari/target i import total NET aprovat**, acceptació comercial literal `uc019_accept_offer=1` i posterior consentiment fiscal independent. El canal SIF revalida l'oferta/estat de font; aquest front només adapta el recorregut PAY.
- **Regla UC-128:** l'actor confirma el receptor fiscal real i el pagador declarat per separat abans de crear una intenció i congelar `confirmed_billing`; correcció 422 només després de CSRF. La normalització geogràfica CP–població continua **AJORNADA EXPRESSAMENT**, i no s'ha habilitat `IDOtro`, ni la liquidació multireceptor.

## Defecte d'integració comprovat

`main:web/inc/CourseBillingConfirmation.php@23de856af9a864c81f2579adbbb9ba74b78330b5` ja afegia al hash de sessió l'identificador immutable de l'oferta de `Uc019DeniedOfferConsentPolicy::identity()`. La classe antiga en #945 només feia hash del token, IDPAG, inscripció i import parcial. Per tant, després de barrejar els canvis de la PR #945 amb main es podria perdre la revocació de consentiment davant un nou `REQUEST_ID` o import total de l'oferta. Igualment, `main:web/pagina_confirmar_facturacio_automatic.php@49c6a0af7a3216c52a5d85c2fabbd20e885a4c9e` ja exigia l'acceptació expressa del preu de l'oferta denegada, però la candidata UC128 encara no ho exigia al seu formulari fiscal.

**Fix publicat al front propietari #945, sense modificar main:**

| Fitxer | Blob nou o canònic preservat | Tractament |
| --- | --- | --- |
| `web/inc/Uc019DeniedOfferConsentPolicy.php` | `856359889f077a8bffb3c0b58ccf3fb97801b25f` | **DEPENDÈNCIA CANÒNICA COPIADA SENSE CANVIS** de main; no implementació competidora |
| `web/tests/uc019_denied_offer_consent_pure.php` | `2d402e9f00acac08fb01f282824737865cd7582d` | Prova pura canònica copiada per a la branca antiga |
| `web/inc/CourseBillingConfirmation.php` | `2ff40c8d4a6a53f6bdf665c6a8a0a29c0d6e9069` | **ADAPTAT:** conserva literalment el `key()` de main i els guards fiscals UC128; computa la clau comercial **abans** d'obrir sessió a begin/confirm/requireConfirmed |
| `web/pagina_confirmar_facturacio_automatic.php` | `79712789ef3007d31dc7a03f41e154ce09e1f599` | **ADAPTAT:** torna a mostrar la casella/NET explícit de main i exigeix `assertConfirmed` abans de confirmar factura, sense perdre edició UC128 |
| `web/tests/uc128_pay_session_smoke_no_db.php` | `92054047822841ed77614cc0d13698cfd02fd49e` | **AMPLIAT**, 29 comprovacions esperades (incloses denegacions i sessions sense bloqueig) |
| `web/tests/uc128_form_recovery_test.py` | `483b9541f81e961db051320f30e01349b1b59ab5` | **AMPLIAT**, 226 comprovacions esperades (218 anteriors + 8 comprovacions d’oferta denegada) |
| `.github/workflows/uc128-minimum-fiscal-address.yml` | `a24bfbcdceff11dad2bc6fc7c0c7999499d74f51` | Inclou la dependència i la prova pura UC019 a PHP 8.2/8.4, sense connexió externa |

La precomputació de la clau és necessària: `Uc019DeniedOfferConsentPolicy::identity` pot rebutjar evidència incoherent. Si es calculava la clau després de `session_start()`, l'excepció podia deixar una sessió PHP activa fins al final de la petició. Ara el rebuig comercial es produeix abans d'adquirir aquest bloqueig; no canvia el material del hash ni relaxa el CSRF.

## Recorregut de recuperació preservat

1. WEB/PAY rellegeix inscripció, estat de denegació, preu i `uc019_denied_offer` des d'una font autoritativa. Un POST del navegador no pot fabricar aquesta prova.
2. PAY obre consentiment de facturació només amb token comercial, pagador tipat i oferta aprovada. La sessió queda vinculada a `REQUEST_ID`, target i NET total. Una nova decisió sobre la denegació obliga a començar una confirmació nova.
3. A la pantalla CURS, la casella comercial és literal i diferenciada del receptor fiscal. Si falta o és un valor no canònic, **409 sense nonce**. Amb acceptació comercial expressa, un camp fiscal incorrecte i CSRF vàlid dona **422 editable**, sense nonce.
4. La re-renderització 422 torna a demanar acceptació del preu: no conserva un checkbox marcat a partir del POST anterior; la persona ha de confirmar-lo de nou. Sense aquesta acceptació no passa al pagament.
5. Canvi de `REQUEST_ID` o NET abans de congelar: la clau de sessió comercial no coincideix i es refusa el CSRF o nonce anterior. Després d'una intenció `PENDING`, cap mutació del `DS_ORDER`, `confirmed_billing` ni `declared_payer`; SIF ha de classificar conciliació. Després d'emetre factura, correccions només via UC-120/074/005, mai UPDATE fiscal.
6. `main:sif/src/Service/RedsysCoursePaymentIntentService.php@debecacd26c09614a96fe161a466c3406722da5b` ja conté les comprovacions UC-019 amb prova d'oferta/comptabilitat. **No es copia ni modifica aquest servei dins #945**: la seva versió actual de main s'ha de preservar en la futura integració.

## Proves i límits reals

- **PASS executat local, PHP CLI:** classe `Uc019DeniedOfferConsentPolicy.php` i runner `uc019_denied_offer_consent_pure.php` amb **blobs Git idèntics al main i a #945**. `php -l` de tots dos **PASS**; `php web/tests/uc019_denied_offer_consent_pure.php`: **19/19 PASS**. No utilitza xarxa ni BD.
- **PASS revisió estàtica:** `key()` de #945 és idèntic al de main, casella comercial HTML idèntica a main, `assertConfirmed` previ al consentiment fiscal, CSRF previ a normalització fiscal, comprovació Unicode, i nova regressió de 422 sense acceptació implícita. Blobs recuperats de GitHub després dels commits.
- **NO EXECUTAT al nou HEAD:** `php web/tests/uc128_pay_session_smoke_no_db.php` (**29 esperades**), `python3 web/tests/uc128_form_recovery_test.py` (**226 esperades**), escenari complet CURS/UC019 cap a SIF/worker i totes les proves MySQL/HTTP/TLS/HMAC/Redsys/AEAT/PDF/SMTP d'entorn. Les 239 comprovacions PHP pures d'un HEAD anterior són **evidència històrica**, no PASS de la sessió modificada.
- [Evidència verificable](../../05-proves-i-evidencies/UC-128/2026-10-17-uc019-denied-offer-fiscal-session-parity.json).

## Dependències per a la integració

Els dos fitxers UC019 copiats són **idèntics a main** i no s'han de comptar com un segon autor comercial quan la candidata es reconciliï amb main. Els altres fronts continuen amb les seves propietats: #1067 UC004-V2/operador, #942 identificació, #856 multireceptor sense executor, #1006 PACK i #976 GRUP. **No hi ha cap canvi a `original/` ni `codi-drive/`** ni un nou criteri fiscal internacional. La PR #945 segueix DRAFT/no fusionada i el registre compartit s'ha de contrastar contra l'últim SHA de main abans d'integrar.

**Estat:** s'ha eliminat aquest defecte d'integració de codi PAY; UC-128 mínima codificada a la candidata, encara sense integració/GO global. Sense merge, rebase, FTP, DDL, activació de flags ni desplegament.

## Addenda de compatibilitat governança i SHA actual (17/10/2026)

La branca es trobava sobre un registre de decisions anterior. **SUPERADA PARCIALMENT** la necessitat de reconciliar amb `main@489c2bc...`: s'ha reconstruït additivament sobre **`main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd`**, registre base `3bec19bac4effc3b2b12569475ad79b7a05c624a`, conservant **1.333 línies substantives de main en el mateix ordre**, zero pèrdues i **una única DEC-UC128**. Nou blob del registre candidat `929ea3ff6c808ec7b896aa3476735522839997bc`, commit `fcbc45edc117ce40e3e9b8dffb33d5b7f0abcb83`. Aquest increment és només documental, no un merge.

El workflow UC128 vigent és ara `53322a5b8c391799215d8a77f4d5ebcabbbd5f0b`, commit `e87712885ab7c1e4f1c9cfe37dade845e7dbd4f9`. A més del checker de decisions, compara byte a byte els dos fitxers canònics UC019 amb el nou `main` llegit en mode read-only; si divergeixen, **FAIL abans de PHP**, no reemplaçament silenciós de codi. [Evidència de conciliació i CI](../../05-proves-i-evidencies/UC-128/2026-10-17-uc019-main-refresh-governance.json). La CI GitHub del HEAD nou segueix **NO EXECUTADA/NO ACREDITADA**.
