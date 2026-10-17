# UC-069 · Identitat de sessió i deserialització controlada dels cinc AJAX

**17/10/2026 · IMPLEMENTAT A LA BRANCA PROPIETÀRIA #944 / NO-GO.** Main fixat en l'inici d'aquest delta: `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. No s'activa cap ruta: el flag literal `SIF_UC004_INTRANET_HTTP_ENABLED` continua **OFF** a falta de configuració autoritzada i el 503 encara es retorna abans de la sessió. Sense merge, deploy, FTP, dades, DDL, claus ni activació.

## Defecte i traça real

Els cinc endpoints AJAX de la UC004 utilitzaven `unserialize` directe sobre els valors de sessió `usuari` i `intranet`, o bé `allowed_classes=true`. En un objecte serialitzat amb una classe aliena, aquesta representació podia executar mètodes de deserialització no restringits. No consta cap explotació i les rutes actuals estaven protegides pel 503. **Problema de correcció addicional:** `Intranet::consultaRolsUsuari()` determina els rols segons el seu camp privat `usuari`, no necessàriament el mateix usuari validat per `inc/comprovarSessio.php`. Sense contrast d'identitat la sessió era potencialment inconsistent abans de decidir el rol fiscal.

## Correcció executiva publicada

- Nou `intranet/SifUc004SessionContext.php`, blob **`a11664e2af4f69dcdc96d7d862468b40e1bb25cf`**: classes principals exactes `Usuari` i `Intranet`; llista permesa de subobjectes `Usuari/Text` i `Intranet/Usuari/Text/Date`; màxim 2 MiB i 64 nivells de deserialització.
- Comprova amb `ReflectionProperty` que l'usuari intern d'Intranet sigui realment `Usuari`, i que els identificadors textuals de l'usuari autenticat i intern coincideixin mitjançant `hash_equals`; malformat, absent, tipus desconegut o actor discrepant → **401** abans del servei fiscal.
- El lector d'autorització existent `SifInvoiceBeforePaymentAccess::resolve` manté la consulta de permisos; el lector nou **no** concedeix accés per si mateix ni relaxa rols.
- Els endpoints que tenien `unserialize` directe ara fan `SifUc004SessionContext::decode($_SESSION)`. En les sessions `intranet` originalment serialitzades com a **text**, preserven el text original i no reserialitzen objectes incomplets (p. ex. classes legacy que no són necessàries per al rol), evitant corrompre el graf de sessió del portal.
- Els cinc punts afectats són `sifFacturaAbansPagar.php`, `sifFacturaAbansPagarToken.php`, `sifFacturaAbansPagarEntitats.php`, `sifFacturaAbansPagarDocument.php`, i `mostrarInformacioInscripcio_generaFactura.php`. Els fluxos fiscals `original/` i `codi-drive/` no s'han tocat.

## Proves executades, no executades i compatibilitat

**PHP 8.4.24 -n** sobre el helper **exacte** (hash Git verificat), amb dobles sintètics mínims dels tipus legacy: **19/19 PASS**, 0 FAIL. Cobertura: cadena i objecte serialitzat, identitat coherent, actor discrepant, principal absent, valor invàlid, subclasses, mida excessiva, classe desconeguda amb `__wakeup` (sense executar-lo), `Date` legítim i cinc comprovacions de contracte estàtic de connexió. Fitxer de regressió publicat `intranet/tests/test-uc069-session-context-no-db.php`, blob **`12237326763ddca11d4cc85b8ed9008040225d19`**, igual al runner local reexecutat. Dos PHP lint PASS. Els cinc fitxers HTTP **publicats** han estat rellegits individualment a GitHub: absència de `unserialize(`, ús del helper i preservació d'INTRANET serialitzada **5/5 PASS estàtics**. Les cinc rutes del test PHP local són reproduccions mínimes del contracte, **no són** les rutes completes executades.

**Encara NO EXECUTAT:** `php -n intranet/tests/test-uc069-session-context-no-db.php` en checkout complet del GitHub, prova integrada de sessió legacy real/rol, HTTP amb flag ON, CSRF real, HMAC/TLS, MySQL, PDF/QR/AEAT, SMTP, Redsys o entorns DEV/PRE/PROD. És especialment important validar una sessió INTRANET autoritzada després de publicació coordinada per confirmar que el `Usuari` intern d'Intranet coincideix amb l'usuari actual i que les classes auxiliars inertes no són utilitzades per altres funcionalitats de la pàgina. Qualsevol discrepància denega 401 en lloc de degradar el requisit.

### Estat, decisions i criteri de tancament

El workflow `.github/workflows/uc069-confirmation-pure.yml` inclou lint + runner nou; encara **no hi ha PASS remot del HEAD acreditat**. #852 conserva l'emissor central i el signador HMAC (fallback TEST HTTP corregit); #942/#945 són propietaris de la identificació UC087/128, #871 de precisió monetària, #856 del multireceptor i #1006 de la sessió PACK. No copiar ni fusionar aquests fronts sense reconciliació.

Aquesta correcció deixa **SUPERADA PARCIALMENT** la qüestió de deserialització no restringida als cinc endpoints; no equival a aprovar completament UC069, variants fiscals, polítiques NIF/IDOtro, proves d'entorn ni desplegament. **UC-069 global PARCIAL / NO-GO**, flags intactes.
