# WEB-DEV: vincular l'INI privat amb PHP

La responsable confirma que WEB-DEV ja és al hosting, que ha pujat
`runtime-secrets.ini` a `private/config/` i que encara no l'ha vinculat a PHP.
El DocumentRoot comunicat és
`/furanet/sites/web-dev.prisma.cat/web/htdocs/public`.

La comprovació GET de `/ajax/dev-course-preflight.php` retorna el 404 i les
capçaleres exactes del guard d'entorn/host, abans de consultar la BD. El JS públic
`prisma-pay.js` respon 200 amb els bytes de Git. Això acredita presència del
codi comprovat, sense acreditar que les variables PHP, l'INI o la BD siguin correctes.

## Causa i correcció preparada

WEB llegeix `getenv()` i no carrega automàticament un INI privat. El carregador
de SIF és propi de PAY i només importa claus `SIF_*`; no s'ha de copiar ni ampliar
per importar tota la configuració WEB.

Es prepara un bootstrap privat de WEB, configurat explícitament amb
`auto_prepend_file` a `public/.user.ini`. PHP el carrega abans de les pàgines,
també sota `ajax/`. Les aplicacions continuen llegint les seves variables amb
`getenv()`: no es modifica `PrismaWebLayout`, ni el CWD, `include_path`, les
variables de servidor o el runtime de PAY. Aquest és un canvi de configuració
d'arrencada explícita del hosting, no un carregador implícit afegit a l'aplicació.

El bootstrap només admet les set claus de
`web/config/hosting/web-dev-runtime-secrets.example.ini`. Exigeix WEB-DEV,
`development` i `web_dev`; valida el conjunt abans d'importar-lo i conserva la
prioritat de les variables ja presents al procés PHP. No importa flags, SMTP,
Redsys, AEAT o secrets d'altres aplicacions. No escriu fitxers ni consulta la BD.
Els errors públics no inclouen valors privats. La capçalera
`X-Prisma-Runtime-Error` conté només un codi constant de diagnòstic, sense paths
ni credencials; el bootstrap no escriu logs o fitxers.

## Instal·lació amb FileZilla

No reinstal·lar els paquets WEB/SIF ni substituir la configuració de PAY.

Els [fitxers font i la taula de noms/destins](../../web/config/hosting/README.md)
es poden descarregar directament de GitHub amb **Download raw file**.
L'INI font no conté token real: cal generar-lo privadament. El token aportat
pel ZIP preparat separadament només existeix en aquell ZIP, mai a Git.

1. Guardar una còpia de l'INI WEB i de qualsevol `.user.ini` existent en una
   ubicació privada. Conservar els valors reals fora del repositori i del xat.
2. Pujar `web-dev-runtime-bootstrap.php` amb el nom
   `web-runtime-bootstrap.php` a
   `/furanet/sites/web-dev.prisma.cat/web/htdocs/private/config/`.
3. Preparar `runtime-secrets.ini` en aquella mateixa carpeta a partir de
   l'exemple WEB, copiant les credencials WEB existents als seus camps correctes.
   Només conté les set claus indicades. Les claus de PAY no configuren WEB.
   El paquet de configuració aporta un token de preflight nou al seu exemple
   privat; no cal enganxar-lo al xat ni posar-lo a l'URL.
4. Donar permisos `0600` a l'INI i al bootstrap privat, amb lectura per a l'usuari
   PHP. Els directoris no poden tenir escriptura de grup/altres; el DocumentRoot
   ha de continuar sent `htdocs/public/`, sense symlinks al camí privat.
5. Integrar **al final** la directiva de `web-dev.user.ini.example` a
   `htdocs/public/.user.ini`, preservant les directives que ja hi hagués.
   Activar la visualització de fitxers ocults a FileZilla. Els noms `.example`
   no activen cap configuració per si sols.
6. Reiniciar el procés PHP des del panell si és possible. Si el hosting fa cache
   de `.user.ini`, el valor habitual és de fins a 300 segons; això és configuració
   del servidor, no un termini que acrediti per si sol que s'ha aplicat.

Aquesta via `.user.ini` requereix PHP CGI/FPM. PHP CLI continua necessitant el
seu entorn habitual: no consumeix aquests fitxers de directori automàticament.

No substituir un `auto_prepend_file` existent que tingui una altra funció sense
reconciliar aquesta dependència. La responsable ha comunicat que encara no havia
configurat cap carregador per a aquest INI.

Amb 503 del bootstrap, consultar el codi de la capçalera de diagnòstic i revisar
la sintaxi, els camps pendents, el path i els permisos. Si PHP no pot obrir el
fitxer d'`auto_prepend_file`, cal corregir aquesta ubicació/lectura abans
d'activar-la. Per revertir la directiva nova, recuperar la còpia prèvia de
`.user.ini` i refrescar el procés PHP.

## Comprovació posterior

Obrir `https://web-dev.prisma.cat/ajax/dev-course-preflight.php`. El GET correcte
mostra el formulari sense consultar la BD. El POST amb el token privat executa
només lectura: connectivitat, metadades i estat d'IDPAG; no reserva números ni
crea alumnes, cobraments o factures. No enviar el token a la URL.

Conservar el JSON del resultat del POST, sense secrets, per comprovar cada gate.
Un HTTP 200 o un gate de pujada no acrediten que tot el circuit d'inscripció,
pagament, SMTP o UC-014 estigui validat. Retirar l'endpoint temporal en acabar
l'acceptació, segons el seu contracte existent.

## Recursos nous i execució pública

`main@92f6d7568` afegeix recursos públics i vuit PHP que no formaven part del
paquet revisat. Els generadors de sitemap escriuen fitxers sense autenticació;
es prepara el seu bloqueig HTTP i el dels PHP de fonts, mantenint els fonts
binaris i els XML públics. No s'executen aquests generadors com a diagnòstic ni
s'incorporen automàticament els 5.785 fitxers al manifest de release.

## Estats

[Evidència local amb hashes](../05-proves-i-evidencies/WEB-DEV-2026-10-30/private-runtime-config-validation.json):
455/455 comprovacions PHP i 117/117 PHP-CGI en 20 peticions, incloent descoberta
real de `.user.ini`, arrel, AJAX i formulari real de preflight sense adaptador BD.
La revisió independent repeteix les comprovacions i no detecta bloqueigs.
Apache/TLS passa 3.403 assercions, amb 58 comprovacions estàtiques de les regles.
Els errors d'INI també es proven amb `display_errors` i `log_errors` activats,
sense exposar els marcadors privats sintètics.

```sh
php web/tests/web-dev-private-runtime-bootstrap-no-db.php
PHP_CGI_BINARY=/usr/bin/php-cgi8.4 node web/tests/web-dev-private-runtime-bootstrap-cgi-no-db.cjs
node web/tests/public-htaccess-docroot-no-db.cjs
```

La prova CGI usa la imatge local de proves indicada al seu script amb Docker i
`--network none`; no baixa imatges ni utilitza credencials reals. El bootstrap,
les aplicacions WEB, els vendors i el runtime PAY conserven la separació definida.

No s'ha llegit l'INI real del hosting, importat cap secret real, desplegat cap
configuració, executat SQL real, enviat correu o activat flags. L'aplicació efectiva
de `.user.ini` al hosting i el POST del preflight queden separats de les proves
locals i de la presència del codi.
