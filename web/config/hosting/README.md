# Fitxers de configuració per a WEB-DEV

Aquests són els **noms al repositori**, diferents dels noms finals al hosting.
Els tres fitxers formen part de la PR #1442; encara no són a `main` fins a fusió.

| Fitxer del repositori | Destí al hosting |
| --- | --- |
| [web-dev-runtime-bootstrap.php](web-dev-runtime-bootstrap.php) | `htdocs/private/config/web-runtime-bootstrap.php` |
| [web-dev-runtime-secrets.example.ini](web-dev-runtime-secrets.example.ini) | Completar privadament i desar com `htdocs/private/config/runtime-secrets.ini` |
| [web-dev.user.ini.example](web-dev.user.ini.example) | Integrar la directiva a `htdocs/public/.user.ini` al final |
| [public/.htaccess](../../public/.htaccess) | `htdocs/public/.htaccess`, conservant una còpia de l'anterior |

Per descarregar un fitxer des de GitHub, obrir-lo i prémer **Download raw file**
(icona de baixada). Si es desa amb el nom de plantilla, canviar-lo segons la
taula. També es pot obrir **Raw** i desar el fitxer; evitar que l'editor afegeixi
una extensió `.txt` als noms finals PHP/INI.

L'INI del repositori és una plantilla **sense credencials ni token real**.
Completar els tres valors de connexió WEB i substituir
`<GENERAR_TOKEN_PRIVAT_32_A_256_CARACTERS>` per un token privat aleatori; per
exemple, 64 caràcters alfanumèrics generats amb el gestor de contrasenyes.
Conservar aquest valor fora del xat i de Git. Els marcadors de la plantilla
es rebutgen: no serveixen com a configuració operativa.

El ZIP preparat separadament té noms de desplegament i un token generat
privadament. Aquesta diferència no s'aplica als fitxers font de GitHub.

La carpeta privada absoluta confirmada és
`/furanet/sites/web-dev.prisma.cat/web/htdocs/private/config/` i el DocumentRoot
continua sent `/furanet/sites/web-dev.prisma.cat/web/htdocs/public`.
Instal·lar primer el bootstrap i l'INI completat, amb permisos `0600` i lectura
per a PHP. Activar la directiva de `.user.ini` **al final**, preservant les
directives anteriors. Els noms `.example` no s'activen automàticament.

No pujar aquests fitxers a PAY. El procediment complet, les comprovacions i la
reversió són a [WEB-DEV: vincular l'INI privat amb PHP](../../../documentacio/07-operacio-i-desplegaments/WEB-DEV-INI-PRIVAT-PHP-2026-10-30.md).
