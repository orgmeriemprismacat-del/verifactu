# INTRANET · PHP 8.5 lot 8 — objectes legacy i configuració del hosting

Candidata #2168. Objectiu: conservar PHP 8.4/8.5, sense activació ni desplegament.

## Canvis acotats
- Intranet/IntranetProva: declarar public mixed $dept sense inicialitzar. La propietat pública manté la mateixa clau històrica en objectes serialitzats; si no s'ha utilitzat el setter, no s'afegeix cap valor serialitzat. No renombrar private $depart ni modificar el setter o les consultes.
- Date/Text: declarar public mixed $xxx sense inicialitzar, conservar la clau pública històrica i fer que getXXX retorni la propietat escrita pel setter (o null). Correcció de discrepància de majúscules preexistent; canvia el retorn del placeholder quan estava assignat, no els mètodes de data/text funcionals.
- Constructors Intranet/IntranetProva: entrada existent és Usuari serialitzat. Reutilitzar SifAuthenticatedActor::fromSerializedSession (màxim 65536 bytes, max_depth 64, Usuari/Text allowlist i arrel Usuari, error 401). No acceptar dades que abans podien generar objectes arbitraris o fallar tard. No substitueix verificació de credencials o autorització del bootstrap.
- IntranetDevAccess: segona lectura després de configOk passa pel mateix lector restringit. No canviar cookie, RBAC, TTL, refresc de rols, sessió de BD ni login. Google setGoogleClient queda ajornat.
- Cerca indexada de constructors/setDepartament/getXXX/setXXX sense resultats, però índex no concloent; inspecció directa de les classes i proves UC069 existents (algunes amb dobles). Revisió de tots els consumidors i prova de sessió real encara pendents.
- Test CLI test-php85-legacy-objects.php: 33 comprovacions sintètiques sobre les classes canòniques (26 constructors/dept, 1 hook no permès, 6 placeholders). No cridar DB/SMTP/Google. Execució completa pendent. Prova aïllada local del patró public mixed sense inicialitzar sota PHP 8.4.24: conserva clau pública anterior i omet la propietat no inicialitzada de serialize; no és prova de totes les classes.

## Checklist hosting, només intranet-dev

1. Confirmar PHP 8.5 en el domini al panell de hosting; no modificar PHP global, WEB, PAY/SIF, Moodle ni portals. Conservar configuració PHP 8.4 anterior per rollback.
2. Anotar extensions (curl, mysqli, pdo_mysql, openssl, fileinfo, mbstring, dom, session; també GD/zip/intl/xml segons funcionalitats) i versions de vendor; no suposar paritat entre CLI i FPM. Executar check-php85-runtime-dependencies.php per CLI si disponible; per FTP-only demanar verificació al proveïdor/panell, mai publicar phpinfo ni scripts QA.
3. Revisar límits existents memory_limit, max_execution_time, post_max_size, upload_max_filesize; no imposar valors nous sense comprovar fitxers reals. post_max_size ha de permetre l'upload i metadades. Revisar E_ALL amb display_errors desactivat i log_errors actiu en l'entorn web, log privat sense dades fiscals/secrets. No desactivar avisos per ocultar incompatibilitats.
4. Cookies DEV actuals: secure/httponly/strict mode/only cookies/SameSite segons bootstrap; verificar al navegador i provar una sessió existent i una nova, expiració i revocació. No modificar session.save_path, serialize_handler ni nom de sessió sense pla de migració.
5. Revisar OPcache i validació de timestamps amb FTP; si cal invalidació, coordinar amb hosting i equip DEV. PHP 8.5 elimina disable_classes; revisar si el proveïdor encara depèn d'aquest ajust, no substituir per relaxació de controls. Mantenir restriccions DocumentRoot i .htaccess.
6. El preflight existent ara mostra SAPI i una allowlist de valors INI informatius CLI, sense mostrar fitxer de secrets, paths de sessió o valors de credencials. L'exit code no acredita FPM ni configura res.
7. Validació final: checkout complet PHP 8.4 i 8.5 amb E_ALL, scanner i PHPCompatibility; login/session/RBAC; BD real DEV; PDF immutable SIF i SMTP sintètic; regressió funcional. No consultar Actions. No desplegar mentre l'equip treballi o sense autorització específica.

Fonts: https://www.php.net/manual/en/migration82.deprecated.php · https://www.php.net/manual/en/migration85.php · https://www.php.net/manual/en/function.unserialize.php.

NO-GO merge i desplegament fins acreditar proves.
