# UC-007 — Lot 7: context de consulta SIF sense objecte Intranet (10/10/2026)

**Estat: DRAFT / NO MERGE / NO CUTOVER / NO DEPLOY.** No canvia cap endpoint ni cap ruta existent. És una preparació independent del codi d'altres UC.

## Problema contrastat

La còpia desenvolupada `codi-drive/intranet-actual/LegacyInvoiceReadContext.php` (blob `9aa7ac23ae848ec992e417392b457e4f33f58067`) fa `chdir()`, obre un `ob_start()` sense `finally`, deserialitza `$_SESSION['usuari']` i `$_SESSION['intranet']` sense llista de classes i fa `require_once Intranet.php`, fitxer de més d'1,4 MB. Aquest contracte és útil per als modals històrics que criden mètodes de `Intranet`, però **no és necessari** per consultar el SIF.

En particular, `codi-drive/intranet-actual/ajax/alumnes/sifFactures.php` i `sifDocument.php` només usen la classe de context per obtenir l'usuari i per tornar-lo a serialitzar. El seu client SIF requereix actor i rols; no cal reconstruir l'objecte `Intranet`. La manca de `Intranet.php` a `intranet/` no ha de forçar una còpia massiva de la classe per als endpoints de lectura.

## Candidat nou

`intranet/SifInvoiceReadContext.php`, blob Git **`6598bf6093dac65652117597b7228df0fd4982e8`**.

- `authenticate('/alumnes/factura/')` valida exactament la ruta admesa. No permet seleccionar una altra política des de la petició.
- Abans d'utilitzar l'actor comprova la presència del bootstrap `intranet/inc/comprovarSessio.php` (PR [#409](https://github.com/orgmeriemprismacat-del/verifactu/pull/409), **encara en esborrany**). Si falta, retorna **503**: el context no s'activa parcialment.
- Inclou el bootstrap en una funció, exigeix `$configOk === true`, i tanca amb `finally` els buffers oberts durant la revalidació.
- Deserialitza `Usuari` amb allowlist `['Usuari', 'Text']`, o accepta la instància de `Usuari` de sessió si el bootstrap ja l'ha resolta.
- Aplica `LegacyInvoiceReadAuthorization::assertCanView` — helper integrat a main — i retorna **només** `[actorId, roles]` via `SifAuthenticatedActor::fromUser`, ja compartit. No fa servir `Intranet.php`, no altera el directori de treball ni retorna un objecte `Intranet`. **El bootstrap sí reescriu `$_SESSION['usuari']` per actualitzar-ne els rols vigents**; això no equival a una mutació de factura.
- Sense `persist()`: és el bootstrap el responsable de serialitzar rols vigents; no cal reserialitzar un objecte de gestió cada cop que es fa una lectura.

**Compte:** la classe no comprova per si sola permisos per factura individual ni HMAC entre intranet i SIF. Els han de fer el `SifInternalApiClient` i la política SIF `canView/project`. Les peticions navegador han de continuar exigint POST, sessió i protecció d'origen/CSRF segons l'acció. `LegacyInvoiceReadContext` segueix pendent d'auditar per als modals històrics; **no** se substitueix globalment.

## Proves locals executades

- Font de classe `6598bf6093dac65652117597b7228df0fd4982e8` i test `intranet/tests/test-uc007-read-context.php` **`f169dfbf682486d40ca2753808bdbeedfdb781d1`**: comprovació exacta amb `git hash-object` de l'entorn local i blobs Git publicats a la branca.
- `php -l` als dos fitxers: **PASS** amb PHP CLI 8.4.24.
- Test PHP amb còpia exacta de la classe a un directori temporal, `LegacyInvoiceReadAuthorization` i `SifAuthenticatedActor` simulats, bootstrap simulat i sessió simulada: **8/8 PASS, 0 FAIL**. Inclou revocació del rol ADMIN, refresc repetit, autenticació fallida, sessió corrupta, excepció backend, rols sense accés, ruta no autoritzada i bootstrap absent. També verifica que no s'emet text d'error i que la pila de buffers queda intacta.
- Comanda del repositori: `bash intranet/tests/run-uc007-read-context.sh`.

**No executat:** bootstrap real de PR #409 amb les classes reals i MySQL, verificació d'integritat del format criptogràfic a Apache, HTTP, cookies, opció feature activada, HMAC SIF, política per factura, descàrrega d'arxius, PREPROD, CI del HEAD, navegació d'alumnes i AL-16/17/18. La prova de fixture **no** acredita aquestes operacions.

## Matriu i dependències

| Acció | Implementació | Estat |
|---|---|---|
| Revalidar sessió i rol amb BD | `intranet/inc/comprovarSessio.php` en PR #409 | DRAFT, no disponible a main |
| Comprovar permís de menú | `intranet/LegacyInvoiceReadAuthorization.php` | Integrat a main; prova amb DB fake |
| Extreure actor SIF de lectura | `intranet/SifInvoiceReadContext.php` (aquesta PR) | En branca i provat amb fakes |
| Cercar/veure per UUID o inscripció | `codi-drive/intranet-actual/ajax/alumnes/sifFactures.php` | No migrat |
| Descarregar document UC-080 | `codi-drive/intranet-actual/ajax/alumnes/sifDocument.php` | No migrat |
| Consultar modals legacy amb Intranet.php | `LegacyInvoiceReadContext.php` de codi-drive | No migrat, reavaluar per separat |
| Paginació i família rectificativa | PR #321 | DRAFT, manca revisió |
| Política FULL/MINIMAL i dossier | PR #301 | DRAFT, manca revisió |

**Decisió:** deixar aquesta PR en esborrany fins a una integració real de sessió, permisos, actors i endpoints. No copiar `Intranet.php` complet ni migrar `original/`, `codi-drive/` o `sif/`. Cal revisar coordinadament UC-001/005/042/080 abans del cutover.


## Integració de codi inactiu a `main` (11/10/2026)

El helper `SifInvoiceReadContext` i les seves proves poden residir a `main` **sense que cap endpoint els invoqui**. El bootstrap `intranet/inc/comprovarSessio.php` encara no està integrat: `authenticate()` comprova `is_file()` i retorna error 503 de forma fail-closed. No s'autoritza la substitució dels handlers legacy ni el tall de sessió. Abans de connectar-lo, cal integrar i provar el bootstrap #409 i fer proves HTTP de permisos, sessions, cookies, CSRF i revalidació real.
