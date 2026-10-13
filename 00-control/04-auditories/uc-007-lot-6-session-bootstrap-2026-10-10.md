# UC-007 · Lot 6 — candidatura de `comprovarSessio.php` (10/10/2026)

**Estat: DESENVOLUPAT EN BRANCA, NO INTEGRAT, NO DEPLOY, NO CUTOVER.** Aquesta és una PR **DRAFT**. La revalidació de l'actor i el mecanisme criptogràfic llegat afecten tota la intranet; no donar-la per entregable a partir d'un test CLI.

## 1. Fonts contrastades i versions

| Origen | Ruta | Blob | Conclusions |
|---|---|---|---|
| ORIGINAL | `original/intranet/inc/comprovarSessio.php` | `4077aeff9d2a63a5071a579abe7ef59434b66728` | `unserialize()` sense allowlist, ús de `LIKE ?`, comparació `==`, `setRols` acumulatiu i extracció de tag sense verificar |
| Desenvolupat | `codi-drive/intranet-actual/inc/comprovarSessio.php` | `43cd0fe69ff80a89de3120091bf1a60dc82538d5` | Actualitza rols amb `replaceRols`; la resta de riscos encara presents |
| FINAL candidat (en aquesta PR) | `intranet/inc/comprovarSessio.php` | `eb46b40b68933e7075e4faa90396fb220721f916` | Valida tipus/classes de sessió, consulta exacta d'usuari, unicitat de files, HMAC llegat, comparació constant-time, substitució de rols després de credencials vàlides i tancament de BD fins i tot en errors |
| Model d'usuari existent | `intranet/Usuari.php` | `1b24e7839b3950be3ec9449f7a32bfa79a143e91` | Ja integrat, té `replaceRols`; no es duplica ni es modifica |
| Model web antic | `original/intranet/Intranet.php` | `1d7ffcab5eaf13231f262520d7f75ad6979cbf13` | Conté l'escriptor AES-128-CBC, confirmat a línies 30892–30897 |
| Model web actual de contrast | `codi-drive/intranet-actual/Intranet.php` | `daf685915414f923cec6becf07a20b127d52ee2f` | Mateix format de xifrat, línies 31167–31172 |

**Contracte històric confirmat al codi escriptor:** `base64(IV || HMAC_SHA256(ciphertext, keyEncriptar) || AES_128_CBC_ciphertext)`. No és correcte inventar un nou tag ni afirmar que la convenció és desconeguda. La candidata verifica el HMAC amb `hash_equals` **abans del desxifrat** i compara els dos valors desxifrats amb `hash_equals`.

**Límit criptogràfic important:** el format existent protegeix el `ciphertext`, però el càlcul històric del HMAC **no cobreix l'IV**. Per tant, aquesta correcció és compatible, però **no constitueix una modernització criptogràfica completa**: resta definir una migració autenticada de credencials/sessions, gestió de claus i política de compatibilitat.

## 2. Decisions funcionals implementades

- Session bootstrap inactiu: el nou `intranet/inc/comprovarSessio.php` no és consumit per cap endpoint nou d'aquest lot. Les còpies `original/` i `codi-drive/` es mantenen intactes.
- `session_start` només si encara no hi ha sessió activa.
- Deserialització restringida a `Usuari` i `Text`, amb comprovació d'objectes i interfícies abans de cridar mètodes.
- SQL amb `WHERE USUARI = ?` parametritzat, en comptes de `LIKE ?`; es rebutgen resultats amb zero o múltiples files de clau o usuari.
- Base64 estricta, longitud mínima i `HMAC-SHA256` llegat verificat en ambdós blobs; contrasenyes desxifrades comparades en temps constant.
- Només en cas d'èxit, `replaceRols($currentRoles)`, `setMenuExt()` i `serialize()`; `$configOk` es fixa a `true` al final, i els errors fan fallar en tancat.
- `finally` tanca connexions/consultes disponibles. Sense mostrar missatges que exposin credencials.

## 3. Proves i evidència exacta

- Candidat a GitHub: blob **`eb46b40b68933e7075e4faa90396fb220721f916`**.
- Test a GitHub: `intranet/tests/test-uc007-session-bootstrap.php`, blob **`1844804d5163ef0f4859ea320fd15705d497e95e`**. Runner `intranet/tests/run-uc007-session-bootstrap.sh`.
- **Executat localment amb PHP CLI 8.4.24:** `php -l` dels dos fitxers, sense errors de sintaxi; **16/16 verificacions PASS, 0 FAIL**, fent executar els mateixos bytes del candidat amb connexions SQL simulades i un model d'`Usuari` reduït en la fixture local. Els SHA Git de candidat i test del workspace coincideixen exactament amb els blobs publicats a la branca.
- El test en GitHub carrega el **`intranet/Usuari.php` real del checkout**, però **aquesta configuració exacta amb la classe real no s'ha executat localment en aquesta sessió**, perquè el checkout complet no és disponible al runtime. Cal executar `bash intranet/tests/run-uc007-session-bootstrap.sh` dins del repo complet o CI abans del merge.
- Casos: credencials vàlides i rol revocat, denegació de `ADMIN`, SQL exacte, cleanup, revocació total, contrasenya incorrecta, sessió no serialitzable, registres duplicats, clau absent, fallada de BD, base64 malformada, HMAC manipulat i sessió absent.
- **No executat:** MySQL real, sessions PHP d'Apache/nginx, cookies, política de rotació de claus, dues sessions concurrents, prova de canvis de contrasenya, browser HTTP, PREPROD, revisió completa de `Intranet.php`, auditoria externa de criptografia o CI d'aquest HEAD.

## 4. Gates que bloquegen el merge i el cutover

1. Proves exactes amb `intranet/Usuari.php` real i `ConnexioWeb/ConnexioIntranet` en MySQL controlat; revocació de rol i canvi de contrasenya durant una sessió.
2. Confirmar el format de dades de credencials existent i que totes les emissions actuals (inclosa la pantalla de login) utilitzen el HMAC descrit. Provar mostres **no sensibles** de fixtures, no credencials reals.
3. Estudiar la cobertura insuficient de l'IV dins l'HMAC llegat i acordar migració autenticada. No declarar complet el hardening criptogràfic.
4. Revisar semàntica de `session_start`, `$configOk`, `include` vs `require_once` i permisos d'usuaris sense rols a les pantalles existents.
5. Endurir `LegacyInvoiceReadContext::open/persist` (buffers i deserialització) i integrar **tota** la cadena de dependències, no només aquesta peça.
6. Revalidar col·lisions amb UC-001/005/042/080, executar gate de `intranet/tests/Uc007ReadContextCutoverGate.php` i E2E F01–F07, AL-16/17/18.
7. Les PR **#301** (dossier/guard rols) i **#321** (paginació/rectificatives) segueixen aïllades i no s'han fusionat en aquest lot.

**Decisió d'auditoria:** candidat registrat amb proves limitades; **DRAFT / NO MERGE / NO DEPLOY** fins que es compleixin els gates.
