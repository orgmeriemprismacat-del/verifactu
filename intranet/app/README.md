# Intranet app/ — PHP privat

El DocumentRoot previst és exclusivament `intranet/public/`. Les classes de `app/`, inclòs el login DEV i `app/inc/comprovarSessio.php`, no s'han de servir com a fitxers HTTP.

El shell recuperat del ZIP parcial continua a `app/`. Els 7 homònims PHP que també existien a l'arrel (`ConnexioIntranet`, `ConnexioWeb`, `IntranetIdentityEnvironment`, `InvoiceReadDatabaseConnection`, `LegacyInvoiceReadAuthorization`, `Text`, `Usuari`) s'han reconciliat: **la classe només es declara a `app/`**, i la ruta de l'arrel és un pont `require_once` temporal. `inc/comprovarSessio.php` de l'arrel es limita a fer `require` (sense `_once`) d'`app/inc/comprovarSessio.php` perquè cada consulta revalidi la sessió. Els ponts es retiraran únicament en migrar les UCs i els tests legacy que els invoquen.

`IntranetDevAccess::scope()` conserva els checks estrictes en format privat V2 (rutes relatives a `htdocs/`). El manifest real de `private/config` i les imatges de `private/media` NO figuren al repositori. La còpia del shell a Git és de revisió i no es pot desplegar sense el manifest versionat aprovat, les imatges privades i les comprovacions HTTP/autenticació.

Vegeu `../tools/dev-shell-migration/README.md` i `../public/README.md`.

**Pins pendents després del canvi:** el manifest privat `PRISMA_INTRA_DEV_ACCESS_V2` protegeix fitxers d'`app/` i s'ha de tornar a aprovar amb els SHA-256 reals del desplegament; la cadena `SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256` també canvia. El pin `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB` continua referint-se a `intranet/inc/comprovarSessio.php` (pont d'entrada), mentre que `sourceDigest()` cobreix el bootstrap canònic de `app/inc/`. No regenerar ni acceptar pins automàticament.

Proves offline proposades: `php intranet/tests/test-private-class-reconciliation.php` i `php intranet/tests/test-uc007-session-bootstrap.php`. La prova HTTP, la sessió real, Apache i MySQL continuen pendents; **NO-GO**.

## On és el codi de les pantalles d'INTRANET-DEV (07/11/2026)

**Els monòlits originals existeixen i NO són buits:**
- `app/Intranet.php`: classe `Intranet`, inclou `mostrarPage()` i els
  mètodes `__mostrarPage_*`, `__mostrarInput()`, `mostrarSelect()`
  i `obtenirLabel()` originals (uns 39.800 rengles).
- `app/IntranetProva.php`: classe `IntranetProva`, variant de proves
  amb els mateixos patrons (uns 38.900 rengles).
- `intranet/Intranet.php` i `intranet/IntranetProva.php` (arrel del repo)
  són **ponts privats** `require_once` que apunten a `app/`.
- `codi-drive/intranet-actual/` guarda còpies històriques per contrast,
  no fonts a desplegar.

**La ruta HTTP actual del host DEV no passa per `mostrarPage()`:**
`public/index.php` arrenca `IntranetDevAccess.php` (login/session),
`IntranetDevHome.php` dibuixa la capçalera, menú i les pantalles
que ja han estat reconciliades. Les altres pantalles migrades tenen
passarel·les fixes a `public/` amb codi privat a `app/pages/`.

**Developer → Gestionar accessos** utilitza la ruta
`/developer/gestionar-accessos/` (rewrite Apache a
`public/gestionar-accessos.php`) i té el controlador
`app/pages/gestionar-accessos.php`. La vista ara utilitza els
patrons visuals comprovats de l'original, `card-blau`, `apartat`,
`titol-apartat`, `form-group/field-wrap/form-control`,
`label lightBlue` i `boto-blau`. Es carrega `public/css/forms.min.css`
només en aquest apartat; `public/css/gestionar-accessos.css` es limita
a ajustar-lo. Els selectors reals són `<select>` accessibles, en lloc
de reactivar el desplegable custom antic.

**No incloure els monòlits en un endpoint privilegiat** per reutilitzar
la presentació: els dos fitxers contenen també lògica de negoci antiga
que s'ha de conciliar i provar apartat a apartat. El mapeig de codi
i les garanties d'autorització són independents del look-and-feel.
