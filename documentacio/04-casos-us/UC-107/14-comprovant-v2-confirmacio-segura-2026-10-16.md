# UC-107 · Comprovant V2, privadesa del retorn PAY i compatibilitat de V1

**Candidat de codi i documentació 16/10/2026 · cap desplegament, migració ni flag.**
Font de treball: main després de la integració coordinada [#1008](https://github.com/orgmeriemprismacat-del/verifactu/pull/1008), merge `1253b53091fbee6b62f107f80cffe83199d0d39b`.
La [PR #1007](https://github.com/orgmeriemprismacat-del/verifactu/pull/1007) contenia la correcció mysqli, però tenia un gate de seguretat V1 pendent. Aquest lot reprodueix exactament la correcció i hi afegeix l'emissió/consum V2; no declara retroactivament segura la V1.

## Frontera real implementada en aquesta candidata

1. Els POST canònics `web/ajax/enviarInscripcio.php`, `enviarInscripcioAfiliat.php` i `enviarInscripcioTaller.php` continuen persistint l'alta i el rebut `COMMITTED` en la mateixa transacció InnoDB; no hi ha cap nova emissió de factura aquí.
2. `web/inc/Uc107EnrollmentReceipt.php` emet `uc107v2.<base64url>` per als nous rebuts CURS, USOC i TALLER a través de `web/inc/Uc107ConfirmationTokenV2.php`: AES-256-GCM, IV de 12 bytes, tag de 16, clau HKDF-SHA256 derivada de la clau servidor existent i AAD de domini i **scope COURSE/TALLER**. CURS i USOC usen COURSE; un token de curs no es pot reinterpretar a TALLER.
3. El comprovant d'un reintent verificat conserva el token original desat a `uc107_enrollment_receipt.RETURN_TOKEN`; només s'accepta si el tag AEAD és correcte i l'ID coincideix amb la matrícula persistent. Un token històric V1 al rebut obliga a revisió, no es reconstrueix una prova criptogràfica que no existeix.
4. Els tres bundles WEB redirigeixen a `https://pay-<entorn>.prisma.cat/confirmacio/#<token>` o `/tallers/confirmacio/#<token>`, amb **fragment**, no `/confirmacio/<slug>/<bearer>`. `pay-browser-privacy.js` transforma el fragment en POST mateixa origen, cookie de vista privada `PayBrowserAccess` i redirecció que elimina el secret de la URL. La versió de caché puja a `pay-5-uc107-aead-fragment`.
5. Els lectors `web/ajax/mostrar_confirmacio_inscripcio_automatic.php` i `mostrar_confirmacio_taller_automatic.php` conserven el transport privat, el lookup `inscripcions.IDPAG` i els consumidors `Pagament*Curs/TallerAutomatic`. Reparen `mysqli_stmt->num_rows` (propietat) i `bind_param('i')` (ID enter), però **únicament interpreten el token AEAD V2** abans del SELECT. Fallada de token = HTTP 400 i missatge genèric; fallada BD = 503. No mostren IDPAG/nom a tercers.
6. `LegacyPaymentToken.php` roman intacte per als altres consumidors llegats; **aquests dos endpoints no l'invoquen**. Ni es restableixen les rutes `_antic`, ni es copien `original/` i `codi-drive/`.

## Seguretat i política d'enllaços històrics

**Problema verificat estàticament:** V1 combinava AES-128-CBC amb HMAC-SHA256 del **ciphertext sol**, no de l'IV. Un IV alterat podia canviar l'identificador desxifrat sense invalidar el MAC. No es pot recuperar la integritat d'una V1 antiga sense una prova addicional del titular.

Per tant, **decisió tècnica de seguretat fail-closed candidata:** els dos lectors CURS/TALLER rebutgen V1; no s'hi crea un fallback insegur. Per als enllaços històrics cal reemissió verificada per secretaria o una via autenticada del portal de l'alumne quan estigui validada. **PENDENT VALIDACIÓ OPERATIVA** abans del futur desplegament: confirmar l'impacte real dels enllaços antics i el procés segur de reemissió, sense assumir que les tres vies existents de pagament estan funcionalment verificades per aquest patch. No s'envia cap email real ni es generen claus noves aquí.

La reexpedició d'un link no és una matrícula nova: ha de recuperar la inscripció/IDPAG originals amb permís i evidència, sense nou efecte bancari, SMTP cec o factura. No implementar-ho mitjançant comparació de DNI de navegador o retorn de dades personals per GET.

## Procedència i proves preparades

- `#1007`: lectors corregits, model de prova `web/tests/uc107_confirmation_reader_mysqli_contract_test.cjs` i dossier [12](12-confirmacio-legacy-mysqli-2026-10-16.md); **SUPERADA PARCIALMENT PER aquesta implementació V2** l'objecció de no autenticar l'IV per als *nous* tokens.
- `#1008`: altes, journal, rebut original i clients que ara es lliguen a la nova emissió, sense alterar la regla DNI/CURS/ANY/MES 0/1.
- Test nou `web/tests/uc107_confirmation_token_v2_no_db_test.php`: emissió/validació sintètica, modificacions de IV/tag/ciphertext, clau errònia, scope erroni, V1 refusada, ID límit. **Preparat, NO EXECUTAT per ajornament**.
- Test `web/tests/uc107_confirmation_reader_mysqli_contract_test.cjs`: consumidors, `num_rows`, integer bind i contracte V2. **Preparat, NO EXECUTAT**.
- Test `web/tests/uc107_confirmation_fragment_contract_test.cjs`: tres formularis, fragment PAY, transport privat i caché. **Preparat, NO EXECUTAT**.
- Cap `php -l`, MySQL, HTTP real, navegadors, correus, Redsys, AEAT, E2E ni CI verificats en aquest lot. Continuen **ajornades expressament** les 17 `UC107-FIN-01..17`.

**Límit funcional:** el codi de generació/lectura segura queda candidat per fusionar. L'accés als comprovants històrics V1 és deliberadament denegat per seguretat fins a validar una recuperació autenticada. REGAL/AMICS continuen fronts aparcats. UC-107 global = codi consolidable; no equival a proves finals, migracions, cutover ni GO.


## Precisió funcional posterior — 16/10/2026

**SUPERADA PARCIALMENT PER**
[DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03](../../../00-control/01-governanca/DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03.md)
la incògnita de **quina via** ha d'utilitzar un alumne amb un
enllaç V1 històric: l'accés es farà des del portal Moodle autenticat
o amb una sol·licitud a secretaria després de verificar la identitat.
Es crea un comprovant **nou V2** de la matrícula original, no es
desxifra V1, no es produeix una altra alta i no es facturen imports.
La implementació candidata i els pendents d'entorn/secret/auditoria
es descriuen al dossier UC-107/16. **No se supera** la restricció de
no acceptar V1 als lectors nous, ni s'activen flags, migracions o
desplegaments per haver acordat aquest canal.
