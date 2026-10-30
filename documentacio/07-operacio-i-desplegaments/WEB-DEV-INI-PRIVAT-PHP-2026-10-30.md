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

La limitació inicial a set claus queda **SUPERADA** per la correcció posterior
«vale pero falten parametres en el runtime». El catàleg dels 895 fitxers revisats
identifica 117 noms de configuració; la plantilla i la llista finita del
bootstrap cobreixen exactament aquests noms, incloses les lectures dinàmiques.
No es tracta d'un import genèric dels prefixos `SIF_*` o `WEB_*`.

El bootstrap exigeix WEB-DEV, `development` i `web_dev`. Només les set claus
bàsiques són globalment obligatòries; les opcionals absents queden absents,
incloent els defaults aprovats ON a DEV de preus i saldo simulat. Valida tot el
conjunt present abans d'importar-lo, conserva els bytes i la prioritat del procés
existent, i no canvia els guards de cada consumidor. No escriu fitxers, consulta
BD, envia correu o activa cap funcionalitat durant la càrrega.

La plantilla afegeix orígens DEV de PAY, gateway sandbox i `WEB_DEV_SMTP_MODE=mock`
com a configuració explícita bàsica. Els secrets d'API/HMAC, actors/rols i gates
opcionals queden comentats fins a ús autoritzat. SMTP mock només afecta el
wrapper que el consumeix; `Mail` usa `mb_send_mail` i les credencials dels altres
wrappers arriben pels constructors/dades revisades, sense nous paràmetres SMTP
universals inventats. El campus, PAY i els workers CLI mantenen la configuració pròpia.
Els errors públics no inclouen valors privats. La capçalera
`X-Prisma-Runtime-Error` conté només un codi constant de diagnòstic, sense paths
ni credencials; el bootstrap no escriu logs o fitxers.

## Instal·lació amb FileZilla

No reinstal·lar els paquets WEB/SIF ni substituir la configuració de PAY.

Els [fitxers font i la taula de noms/destins](../../web/config/hosting/README.md)
es poden descarregar directament de GitHub amb **Download raw file**.
L'INI font i el ZIP actual no contenen token real: cal generar-lo privadament.
Les versions inicials de ZIP amb token aportat queden superades.

1. Guardar una còpia de l'INI WEB i de qualsevol `.user.ini` existent en una
   ubicació privada. Conservar els valors reals fora del repositori i del xat.
2. Pujar `web-dev-runtime-bootstrap.php` amb el nom
   `web-runtime-bootstrap.php` a
   `/furanet/sites/web-dev.prisma.cat/web/htdocs/private/config/`.
3. Preparar `runtime-secrets.ini` en aquella mateixa carpeta a partir de
   l'exemple WEB, copiant les credencials WEB existents als seus camps correctes.
   Omplir les set claus bàsiques i només els grups opcionals que s'hagin de fer
   servir, seguint-ne el contracte. No descomentar tots els gates ni copiar el
   runtime complet de PAY. Generar el token de preflight privadament, sense
   enganxar-lo al xat o a l'URL. El bootstrap complet s'ha de pujar abans de l'INI
   ampliat; el bootstrap antic rebutjaria les noves claus.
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
912/912 comprovacions PHP i 249/249 PHP-CGI en 34 peticions, incloent descoberta
real de `.user.ini`, plantilla completa, arrel, AJAX i formulari real de preflight
sense adaptador BD. Les 77 comprovacions del catàleg contrasten les 117 claus
amb les fonts revisades i la llista del bootstrap, sense faltants ni extres.
La revisió independent repeteix les comprovacions i no detecta bloqueigs.
Les regles Apache no canvien en aquesta ampliació: es conserva l'evidència
anterior de 3.403 assercions i 58 comprovacions estàtiques, sobre els mateixos bytes.
Els errors d'INI també es proven amb `display_errors` i `log_errors` activats,
sense exposar els marcadors privats sintètics.

```sh
php web/tests/web-dev-private-runtime-bootstrap-no-db.php
PHP_CGI_BINARY=/usr/bin/php-cgi8.4 node web/tests/web-dev-private-runtime-bootstrap-cgi-no-db.cjs
node web/tests/public-htaccess-docroot-no-db.cjs
node web/tests/web-runtime-parameter-catalog-no-db.cjs
node web/tools/inspect-web-runtime-parameters.cjs
```

La prova CGI usa la imatge local de proves indicada al seu script amb Docker i
`--network none`; no baixa imatges ni utilitza credencials reals. El bootstrap,
les aplicacions WEB, els vendors i el runtime PAY conserven la separació definida.

No s'ha llegit l'INI real del hosting, importat cap secret real, desplegat cap
configuració, executat SQL real, enviat correu o activat flags. L'aplicació efectiva
de `.user.ini` al hosting i el POST del preflight queden separats de les proves
locals i de la presència del codi.
