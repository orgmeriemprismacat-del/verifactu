# Fitxers de configuració per a WEB-DEV

Aquests són els **noms al repositori**, diferents dels noms finals al hosting.
Els fitxers formen part de la PR #1442; encara no són a `main` fins a fusió.

La plantilla completa documenta **117 paràmetres** consumits pel codi revisat.
El bootstrap admet les mateixes 117 claus; només les set bàsiques continuen
sent obligatòries. **Actualitzar primer el bootstrap i després l'INI**: el
bootstrap antic, limitat a set claus, rebutja els paràmetres addicionals.

| Fitxer del repositori | Destí al hosting |
| --- | --- |
| [web-dev-runtime-bootstrap.php](web-dev-runtime-bootstrap.php) | `htdocs/private/config/web-runtime-bootstrap.php` |
| [web-dev-runtime-secrets.example.ini](web-dev-runtime-secrets.example.ini) | Completar privadament i desar com `htdocs/private/config/runtime-secrets.ini` |
| [web-dev.user.ini.example](web-dev.user.ini.example) | Integrar la directiva a `htdocs/public/.user.ini` al final |
| [public/.htaccess](../../public/.htaccess) | `htdocs/public/.htaccess`, conservant una còpia de l'anterior |
| [web-dev-runtime-diagnostic.php](web-dev-runtime-diagnostic.php) | Només diagnòstic temporal manual: `htdocs/public/ajax/dev-runtime-status.php` |

Si la directiva de `.user.ini` és correcta però el preflight continua retornant
`Not found`, primer cal verificar la configuració **efectiva** de PHP.
El diagnòstic temporal funciona encara que no hi hagi `SIF_ENV`: informa del
SAPI, ús de `.user.ini`, prepend efectiu, presència d'un `.user.ini` a `ajax/`,
bootstrap observat i presència de les set variables bàsiques. Només retorna
booleans i valors públics de PHP, sense secrets, continguts INI o paths privats.
No carrega manualment el bootstrap, modifica configuració ni consulta la BD.
La seva publicació és manual i s'ha de retirar quan es resolgui la incidència.

Obrir `https://web-dev.prisma.cat/ajax/dev-runtime-status.php` i conservar el JSON
del diagnòstic abans de continuar amb el preflight. `READY_FOR_PREFLIGHT` només
acredita les comprovacions d'arrencada descrites, no la connexió amb la BD.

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

L'INI agrupa API WEB→PAY, HMAC de checkout, Redsys sandbox i compatibilitat,
correu DEV, continguts, promocions, Carnet Jove, campus, recuperació i UC116.
Els secrets i gates opcionals estan comentats; no cal emplenar-los tots ni
descomentar-los per carregar la WEB. Les claus presents es validen abans
d'importar-les i les absents no reben valors nous. Es conserven els defaults
aprovats de preus autoritatius i preview de saldo simulat a DEV.

`WEB_DEV_SMTP_MODE="mock"` afecta el wrapper SMTP que el consumeix; no configura
un SMTP universal ni intercepta `Mail::sendMessage()`/`mb_send_mail()`.
Les credencials dels wrappers existents provenen dels seus arguments/dades
revisades. Els noms de SIF que només pertanyen al servidor PAY no s'importen
indiscriminadament i aquest INI no configura el campus ni els workers CLI.

El ZIP actual i les fonts GitHub són plantilles sense secrets ni token real.
Les versions inicials que aportaven un token generat queden superades per
aquest lliurable. El [catàleg de fonts i consumidors](web-dev-runtime-parameters.json)
i l'inspector `web/tools/inspect-web-runtime-parameters.cjs` acrediten la cobertura.

La carpeta privada absoluta confirmada és
`/furanet/sites/web-dev.prisma.cat/web/htdocs/private/config/` i el DocumentRoot
continua sent `/furanet/sites/web-dev.prisma.cat/web/htdocs/public`.
Instal·lar primer el bootstrap i l'INI completat, amb permisos `0600` i lectura
per a PHP. Activar la directiva de `.user.ini` **al final**, preservant les
directives anteriors. Els noms `.example` no s'activen automàticament.

No pujar aquests fitxers a PAY. El procediment complet, les comprovacions i la
reversió són a [WEB-DEV: vincular l'INI privat amb PHP](../../../documentacio/07-operacio-i-desplegaments/WEB-DEV-INI-PRIVAT-PHP-2026-10-30.md).
