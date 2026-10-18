# UC-128 / UC-087 · Integració selectiva de confirmació fiscal WEB/PAY → SIF (18/10/2026)

> **ESTAT: IMPLEMENTAT EN CANDIDATA, NO A MAIN.** Aquesta és la **primera part** de la reconciliació de la PR propietària #945; **no** s'ha fusionat ni desplegat. CAP activació d'IDOtro, dades reals, Redsys, migració de BD, FTP o canvi de flags. Les proves de checkout complet/entorn resten expressament ajornades. PACK continua **fora d'aquest lot** per dependència de #1006.

## Baselines, decisions i propietat

- **Main de partida:** `05c581e17400cd6b28d122080385e503c733accb`. La comparació amb el main anterior `b1b9acfac895a47557c546e4523c90d322a1cde6` mostrava canvis només d'UC-052 i **cap solapament** amb els 18 fitxers promocionats. Branca `integration/uc087-uc128-webpay-confirm-20261018`, commit inicial `ac939d34ff4b0a6f54b0b893ca0c92e57fac319d`.
- **Font propietària:** #945 HEAD `d3bfd5e2901d7a975c376725ac19451e324ae1c2`. Les 11 peces executables i els 7 runners de la primera promoció s'han copiat **per blob Git exactament**, no reescrits ni desenvolupats sobre `codi-drive/` o `original/`. #945 continua **OPEN/DRAFT**, sense rebase ni edició de la seva branca.
- **Decisions:** `DEC-UC087-DADES-FACTURACIO-2026-10-16-01` (**ACORDADA PARCIALMENT**, ja a main) i `DEC-UC128-MINIM-2026-10-16-01` (**ACORDADA únicament per prioritzar dades fiscals mínimes, postals avançades ajornades**, incorporada en aquesta candidata i indexada sense esborrar l'històric).
- **Main existent:** UC087 SIF mapper/guards congelació **integrats #1146**; UC069 SIF/HMAC/operador **integrats #1125 però 7 rutes HTTP continuen 503**. Aquest lot no els substitueix.
- **Fora d'abast:** #1006 confirmador PACK, #928 PDF/QR, #880 rectificacions, #856 F-01 multireceptor, #976 manifest PAY i UC019 preus/ofertes ja a main. No duplicar els seus fitxers. Les velles fitxes UC128 de `documentacio-pendent-validacio/` conserven l'històric; l'obligació universal de normalitzador postal queda **SUPERADA PARCIALMENT PER DEC-UC128-MINIM**, no els requisits fiscals.

## Recorregut que sí es consolida

1. **WEB/PAY CURS, GRUP, REGAL**: tres formularis `web/pagina_confirmar_facturacio_automatic.php`, `...grup.php`, `...regal.php` conserven context/checkout signat i prèviament aprovat. Tipen `billing_csrf` abans del confirmador, exigeixen hexadecimal canònic de 64 caràcters, rebutgen `array` per identitat/pagador/document i preserven l'escapament HTML. El formulari mostra `id_type` i `id_country` condicionals sense inferir document del país de domicili. Província no buida quan `country=ES`.
2. **Sessió / CSRF / nonce**: `web/inc/CourseBillingConfirmation.php`, `GroupBillingConfirmation.php`, `GiftBillingConfirmation.php` han estat promocionats de #945. Error fiscal corregible **només després** de sessió vàlida, CSRF, abast i caducitat; retorn 422 editable sense nonce. Context obsolet, desautoritzat o mal tipat **409**, sense escapar-se a via 422. `requireConfirmed` i els reintents preserven el snapshot immutable; no substitueixen el `DS_ORDER` ni la prova d'oferta UC019.
3. **Classificació fiscal condicional al servidor WEB/PAY**: `web/inc/FiscalRecipientIdentification.php` invoca tres còpies byte-identiques al SIF de `web/inc/uc087/` (catàleg AEAT, frontera d'identificació i `SifException`). WEB no depèn del filesystem PAY/SIF, que es desplega en un host separat. `NIF` espanyol amb domicili FR és legalment un supòsit possible quan el tipus es declara expressament; `IDOtro` tipus 02–06 manté el gate **OFF** fins a decisió fiscal.
4. **SIF revalida després del transport signat**: `sif/src/Service/CourseBillingConfirmationPolicy.php` de #945 normalitza país, tipus i emissors explícits, compara província ES, presència Unicode XML 1.0 sense `mbstring` i pagador separat. Política `GroupBillingConfirmationPolicy`/`GiftBillingConfirmationPolicy`/`PackBillingConfirmationPolicy` ja present a main hi delega; el client HMAC/Redsys existent segueix autoritatiu. `InvoicePayloadValidator`/freeze/mapper de #1146 continuen sent l'última barrera per a factures noves.
5. **Errors i recuperació**: document absent o ambigu 422, IDOtro OFF 409, CSRF o abast invàlids 409; una confirmació legítima obsoleta exigeix corregir/reconfirmar, sense reassignar fiscalment un cobrament ja creat. Factura immutable i rectificació posterior per #880. No es genera un cobrament ni factura en aquest pas de captura per si mateix.

## Fitxers promocionats exactament

| Tipus | Paths | Estat |
| --- | --- | --- |
| Revalidació SIF | `sif/src/Service/CourseBillingConfirmationPolicy.php` | **Promogut des de #945**, blob `e648ec6c54c94e5810fbf4bb643f94fb985dd0b9` |
| WEB confirmadors | `web/inc/CourseBillingConfirmation.php`, `GroupBillingConfirmation.php`, `GiftBillingConfirmation.php` | **Promoguts**, blobs `4330b159`, `a8ef424a`, `ad8ad82f` |
| Identitat WEB (dependències pròpies) | `web/inc/FiscalRecipientIdentification.php`, `web/inc/uc087/{AeatRecipientCountryCatalog,FiscalRecipientIdentificationBoundary,SifException}.php` | **Promoguts**. Tres dependències pures idèntiques a SIF #1063 |
| Formularis | `web/pagina_confirmar_facturacio_{automatic,grup,regal}.php` | **Promoguts** amb CSRF tipat i UI sense JS inline |
| Regressions SIF | `sif/tests/run-uc128-fiscal-address-pure.php`, `run-uc128-delegated-fiscal-address-pure.php` | **Promogudes**, runners disponibles però encara NO EXECUTATS sobre HEAD conjunt |
| Regressions WEB | `web/tests/uc014_group_billing_confirmation_test.php`, `uc017_gift_billing_confirmation_test.php`, `uc087_checkout_identity_test.php`, `uc128_billing_minimum_test.php`, `uc128_pay_session_smoke_no_db.php` | **Promogudes**, runners disponibles però encara NO EXECUTATS sobre checkout íntegre |
| Prova d'integració acotada i CI | `web/tests/uc087_uc128_three_checkout_static.cjs`, `.github/workflows/uc087-uc128-webpay-capture-no-db.yml` | Nou contracte estàtic **3 pàgines**, unitats natives preparades per PHP 8.2/8.4 |

## Límits de la promoció i configuració

- **PACK és una dependència separada real**, no només una prova pendent. `web/inc/PackBillingConfirmation.php` al main actual normalitza dades abans de validar sessió/CSRF. La correcció és del propietari #1006; **no promovem la pàgina PACK de #945**, no obrim una ruta ni presentem PACK com a segur/complet. `sif/src/Service/PackBillingConfirmationPolicy` continua delegant en el contracte compartit SIF, però això no substitueix el guard de captura WEB.
- **Manifest WEB/PAY:** `sif/config/pay-domain-deployment.json` de main ja inclou els tres formularis i el SIF `CourseBillingConfirmationPolicy`, però no inclou les noves dependències WEB `inc/FiscalRecipientIdentification.php` i `inc/uc087/*` a `webFiles` ni `webRuntimeFiles`. El manifest és propietat de #976; cal reconciliar-lo allà **abans de preparar cap paquet**, sense modificar-lo en aquesta integració.
- No hi ha autorització fiscal internacional per encendre `SIF_UC087_IDOTRO_ISSUANCE_ENABLED`, ni política completa de NIF censal, tipus 07, CP no-ES, N factures/1 CHARGE o dades postals automàtiques. **PENDENT VALIDACIÓ FISCAL**.
- La verificació MySQL/concurrència, HMAC/HTTP, Redsys, PDF/QR, XML AEAT, SMTP i DEV/PRE/PROD és **NO EXECUTADA / AJORNADA expressament**. Una comprovació de fonts no equival a un E2E, i `steps=[]` del CI no prova un FAIL funcional. No atribuir aquí els PASS històrics del propietari #945 al nou HEAD.

**Sortida d'aquest lot:** primera consolidació de codi CURS/GRUP/REGAL SIF↔WEB preparada en branca, amb dependències explícites i seguiment; no es dona UC-087 global per acabada, no es fa merge, DDL, FTP, deploy ni activació de flags.
