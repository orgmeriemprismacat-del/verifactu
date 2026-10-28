# UC-090 — Consentiment familiar autèntic per cada pagador, 28/10/2026

**Branca:** PR [#1295](https://github.com/orgmeriemprismacat-del/verifactu/pull/1295), HEAD de documentació anterior `15f0c24334aac22f6137f34641ab104578b13166`. **Desenvolupament global encara pendent.** Cap SQL, flags, diners, AEAT, SMTP o desplegament executats. No és una aprovació fiscal nova; s'aplica DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.

## Font contractual i pagadors separats

Els contractes familiar/PACK/GRUP conserven el preu original i les correccions fiscals independents de cada F1. La selecció dels lots per pagador es guarda en `uc090_family_payer_allocation`, i la PK de `uc090_family_payer_lot_reservation.UUID_MOVEMENT` impedeix reservar un mateix origen a dos expedients. El pagador es verifica amb el certificat del rebut original i la persona autoritzada del portal via `LateDiscountPayerIdentity`; una adreça fiscal, el beneficiari del curs o una declaració de Secretaria no suplanten l'amo dels diners.

El nou `LateDiscountFamilyPayerChoiceJournal` registra separadament un mandat per original payer i una elecció immutable `REFUND` / `CREDIT_BALANCE`. El CASE_ID és `UC090.FAMILY.` més el SHA-256 de la petició i clau del pagador, i així l'elecció d'una empresa o persona no es confon amb un altre titular. El mandat conté identitat verificable, prova privada, data de caducitat, fingerprints de contracte i de lots, import en cèntims i dades de l'autorització sense mostrar NIF/compte al client. `LateDiscountFamilyPayerLiveSourceGuard` bloqueja i revisa de nou el rebut confirmat, propietat verificada, línia fiscal, moneda, reversions i procedència no consumida abans de donar a triar; genera un certificat intern de lots exactes amb `financial_effect_authorized=false` i `settlement_ready=false`.

El consentiment al campus preserva els bytes de la prova (identitat, mandat, opció, REQUEST_ID, termes, origen i hash dels lots) i rebutja canvis de request/opció, expiració, revocació, identitat aliena o prova modificada. Un consentiment enregistrat continua consultable sense exigir que el rebut romangui disponible després d'una sortida legítima, però la identitat i la custòdia immutable es continuen comprovant.

## Productors i entorns

- `sif/public/api/late-discount/family-payer.php`: API de campus amb HMAC independent del personal, només `view` / `choose`; servidor comprova origen Moodle, principal i mandat verificat. Mai rep imports, compte ni clau de pagador del navegador.
- `intranet-alumne/inc/CampusUC090PayerClient.php`: tria una ruta HMAC diferent per al prefix de cas `UC090.FAMILY.`, sense alterar la ruta F1 directa; la pàgina i sessió de l'alumne ja exigeixen sesskey/Origin.
- `sif/src/Service/LateDiscountFamilyPayerAllocationApplication.php`: `mandate-open/status` amb una autorització d'operador per cas `UC090_AUTHORIZE_PAYER` i les mateixes reserves; el justificant s'emmagatzema privat abans de fer visible el mandat.
- `intranet/uc090-mandat-pagador-familia.php`: una pantalla per mandat per pagador, amb CSRF, confirmació, revisió de representació, fitxer privat i consulta de l'estat; no pot registrar la tria a nom del client.
- `sif/database/migrations/2026_10_28_000110_uc090_family_payer_consent.sql`: DDL additiva preparada, desactivada i no aplicada. `sif/config/uc090-fiscal.env.example` estableix `SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED=0` i rols independents.

## Proves i incerteses

S'han executat les 20 comprovacions del runner exactament versionat `LateDiscountFamilyPayerLiveSourceGuardFakePdoTest.php`, 0 errors, i lint PHP de servei/runner; hashes de blob idèntics a GitHub. Tres comprovacions locals addicionals verifiquen HMAC de la ruta familiar del signer real. Aquests tests no executen el journal complet, els endpoints HTTP ni MySQL 8. La prova `LateDiscountFamilyPayerChoiceJournalFakePdoTest.php` està **versionada però no executada** en aquesta sessió. No s'ha executat cap moviment real, ni s'ha emès factura, crèdit, REFUND o correu.

## Codi absent (no reclassificar com a QA)

1. **Liquidació de saldo familiar:** el resolver UC029 actual rebutja F1 compartides; cal contracte d'efecte a cada titular, amb N factures i consum exacte dels `UUID_MOVEMENT` seleccionats, no FIFO, idempotència, outbox i terminal.
2. **REFUND real per pagador familiar:** només amb certificat extern independent d'haver retornat efectivament l'import al titular, registrada via UC028 amb la procedència exacta; el servei actual és per F1 directa i no es pot utilitzar directament en N:M.
3. **Resultat notificable i recuperable per cada pagador:** la família necessita el seu outbox/certificat terminal. La reconciliació SMTP existent del camí directe no és automàticament la d'una família.
4. **Reconciliació amb main actual** i controls transversals de mutacions de fons. No fusionar la PR draft sense contrast de tots els blocs concurrents.

QA de migracions, HMAC, concurrència MySQL, DEV/host i E2E està separada a [#1403](https://github.com/orgmeriemprismacat-del/verifactu/issues/1403). Sense cap activació ni autorització econòmica.


## Addenda de protecció de consentiment (mateix 28/10)

`LateDiscountFamilyPayerLiveSourceGuard::inspect()` construeix el certificat dels `UUID_MOVEMENT`, `UUID_PAYMENT`, F1/línia i cèntims exactes, amb fingerprint immutable. S'inclou al mandat i al document de consentiment; les noves respostes comproven la coincidència de la font bancària i la mateixa versió d'aquest certificat. Les relectures del consentiment ja enregistrat comproven l'identificador de transport, l'actor, el mandat original, la moneda i els hash de custòdia. Un reintent de Secretaria no pot considerar confirmada la tria si no hi ha consentiment privat verificat, encara que l'estat de la fila sigui `CHOICE_RECORDED_PENDING_SETTLEMENT`.

Regressió de fonts exactes: **20/20 PASS** PHP 8.4.24 amb PDO simulat, hashes de GitHub comprovats. La nova prova del journal inclou una alteració del hash del mandat seguida de recàlcul del hash JSON; està **versionada però no executada**. No afirmar aprovació de MySQL/HTTP o de l'executor monetari per aquestes comprovacions. Ni merge ni DDL/flags activats.
