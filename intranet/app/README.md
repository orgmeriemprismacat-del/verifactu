# Intranet app/ — PHP privat

El DocumentRoot previst és exclusivament `intranet/public/`. Les classes de `app/`, inclòs el login DEV i `app/inc/comprovarSessio.php`, no s'han de servir com a fitxers HTTP.

La càrrega del shell recuperat del ZIP parcial s'ha preparat aquí (14 classes i bootstrap de sessió). Encara hi ha classes homònimes a l'arrel `intranet/` usades per les UCs i proves actuals. **No es poden eliminar automàticament**: han de ser conciliades i els requeriments PHP adaptats abans del cutover.

`IntranetDevAccess::scope()` conserva els checks estrictes en format privat V2 (rutes relatives a `htdocs/`). El manifest real de `private/config` i les imatges de `private/media` NO figuren al repositori. La còpia del shell a Git és de revisió i no es pot desplegar sense el manifest versionat aprovat, les imatges privades i les comprovacions HTTP/autenticació.

Vegeu `../tools/dev-shell-migration/README.md` i `../public/README.md`.
