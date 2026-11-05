# Intranet app/ — PHP privat

El DocumentRoot previst és exclusivament `intranet/public/`. Les classes de `app/`, inclòs el login DEV i `app/inc/comprovarSessio.php`, no s'han de servir com a fitxers HTTP.

El shell recuperat del ZIP parcial continua a `app/`. Els 7 homònims PHP que també existien a l'arrel (`ConnexioIntranet`, `ConnexioWeb`, `IntranetIdentityEnvironment`, `InvoiceReadDatabaseConnection`, `LegacyInvoiceReadAuthorization`, `Text`, `Usuari`) s'han reconciliat: **la classe només es declara a `app/`**, i la ruta de l'arrel és un pont `require_once` temporal. `inc/comprovarSessio.php` de l'arrel es limita a fer `require` (sense `_once`) d'`app/inc/comprovarSessio.php` perquè cada consulta revalidi la sessió. Els ponts es retiraran únicament en migrar les UCs i els tests legacy que els invoquen.

`IntranetDevAccess::scope()` conserva els checks estrictes en format privat V2 (rutes relatives a `htdocs/`). El manifest real de `private/config` i les imatges de `private/media` NO figuren al repositori. La còpia del shell a Git és de revisió i no es pot desplegar sense el manifest versionat aprovat, les imatges privades i les comprovacions HTTP/autenticació.

Vegeu `../tools/dev-shell-migration/README.md` i `../public/README.md`.

**Pins pendents després del canvi:** el manifest privat `PRISMA_INTRA_DEV_ACCESS_V2` protegeix fitxers d'`app/` i s'ha de tornar a aprovar amb els SHA-256 reals del desplegament; la cadena `SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256` també canvia. El pin `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB` continua referint-se a `intranet/inc/comprovarSessio.php` (pont d'entrada), mentre que `sourceDigest()` cobreix el bootstrap canònic de `app/inc/`. No regenerar ni acceptar pins automàticament.

Proves offline proposades: `php intranet/tests/test-private-class-reconciliation.php` i `php intranet/tests/test-uc007-session-bootstrap.php`. La prova HTTP, la sessió real, Apache i MySQL continuen pendents; **NO-GO**.
