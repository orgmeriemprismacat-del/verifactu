# Separació de confirmacions i pagaments WWW → PAY

Canvi implementat al repositori el 11/10/2026. **No desplegat ni validat al hosting.**
El trasllat de domini no activa els flags de cobrament SIF ni altera bases de dades,
claus de xifrat, tokens, DS_ORDER o secrets Redsys.

## Arquitectura i fitxers

WWW conserva continguts, selecció i inscripcions. PAY rep confirmacions, preparació
del cobrament, notificacions i retorns. L'API i el worker SIF conserven els seus
punts d'entrada, autenticació, signatures i idempotència.

En PAY es conserva el DocumentRoot físic **public/** del SIF. No s'exposa l'arrel
del repositori ni es copia tota la web dins public:

- [public/.htaccess](../../sif/public/.htaccess): HTTPS, no-store, X-Robots-Tag,
  protecció de fitxers i encaminament.
- [public/pay-web.php](../../sif/public/pay-web.php): executa únicament els punts
  d'entrada del [mapa de rutes](../../sif/config/pay-web-routes.php), des d'un
  runtime privat indicat per SIF_PAY_WEB_ROOT. Preserva cos POST, query i URI.
  Les dependències relatives ./ i ../ es resolen des del directori de cada handler.
- [PrismaPayUrls.php](../../web/inc/PrismaPayUrls.php) i
  [prisma-pay.js](../../web/js1619773569/prisma-pay.js):
  URLs directes per entorn; un entorn desconegut falla sense enviar res a producció.
- [regles WWW](../../web/pay-redirects.htaccess): integrades també al .htaccess
  de web-actual, abans de la canonicalització i del router públic.

Les adaptacions modificades al commit de web-actual s'han promogut a
[web/](../../web/README.md) (productors públics) i
[sif/checkout-legacy/](../../sif/checkout-legacy/README.md) (handlers PAY privats).
Això encara requereix preparar les releases completes de cada entorn. La carpeta codi-drive continua sent una font de contrast i **no és un
paquet per pujar sencer**. No es modifica original/ ni les còpies datades/Prova.
La release privada de checkout ha de contenir les dependències de la web real
(classes, templates, configuració de BD i secrets); el preflight de rutes no
substitueix la verificació d'aquestes dependències.

## Cobertura de rutes

| Flux | Ruta PAY | Handler existent |
| --- | --- | --- |
| Curs / afiliats | /confirmacio/{key}, /pagament/{key}, /efectPagAuto | confirmacio_inscripcio, pagament, efectuar_pagament automatic |
| Pack | /packs/confirmacio/{key}, /pagaments/{key}, /efectPagGrupsAuto | confirmacio_grup, pagament_grup, efectuar_pagament_grup automatic |
| Grup / descompte | /descompte-amic/confirmacio/{key}, /descompte-curs-grup/confirmacio/{key} | pagina_confirmacio_descompte_grup.php |
| Taller | /tallers/confirmacio/{key}, /tallers/efectuarPagament | handlers taller automatic |
| Regal | /regal/confirmacio/{key}, /regal/pagament/{key}, /regal/efectuarPagament | handlers regal automatic |
| Bescanvi | /bescanvia/confirmacio/{key} | pagina_confirmacio_bescanvia.php |
| Tastet | /tastets/confirmacio/{key} | pagina_confirmacio_tastets_automatic.php |

{key} representa el sufix opac existent, que pot incloure slug i segments del
token. No es canvia el format ni el secret. Els AJAX amb keyEncr codifiquen +, / i =
en transportar-lo al query-string. L'overlay UC-108 continua enviant token al cos.
Els AJAX de les pàgines transaccionals passen a same-origin PAY; no cal CORS o
cookies amb Domain=.prisma.cat. La subscripció al butlletí queda a la web pública.

Els nous formularis van directament a PAY. Només navegació GET/HEAD antiga usa 302.
Les notificacions i POST ja iniciats a WWW continuen executant el handler antic.
No s'aplica cap 301/302 genèric als POST, tampoc a la canonicalització del domini.
En PAY, un POST per HTTP es rebutja amb 400: Redsys s'ha de configurar amb HTTPS.

El pack té un tractament específic: el POST a PAY desa la cookie host-only,
Secure, HttpOnly, SameSite=Strict i fa PRG 303 dins PAY. Un formulari antic que
encara publica a WWW rep un formulari de traspàs del token cap a PAY, amb botó
de continuació si JavaScript està desactivat. Així no es perd el token en una
redirecció ni es comparteix la cookie entre dominis.

## URLs Redsys identificades al codi

| Flux de codi | MerchantURL nou | Retorn OK/KO |
| --- | --- | --- |
| Curs llegat | PAY /realitzaPagamentAutomatic.php | PAY /respostaOkPagamentAutomatic.php i respostaKoPagamentAutomatic.php |
| Grup llegat | PAY /realitzaPagamentGrupAutomatic.php + query existent | mateix retorn automatic |
| Taller llegat | PAY /realitzaPagamentTallerAutomatic.php + query existent | mateix retorn automatic |
| Regal llegat | PAY /realitzaPagamentRegalAutomatic.php | PAY /respostaOkPagamentRegal.php i respostaKoPagamentRegal.php |
| Pack i grup amb cutover SIF | SIF_REDSYS_CALLBACK_URL | retorn configurat del flux |
| Candidats SIF curs/regal | configuració i gates ja existents | configuració del candidat |

Aquestes són les URLs **del codi inspeccionat**, no una lectura de la configuració
actual de la passarel·la o del hosting. La creació d'intencions utilitza
SIF_REDSYS_INTENT_API_URL (pack), SifRedsysGroupIntentClient (grup), i els clients
específics dels candidats curs/regal. La conciliació continua als serveis/scripts
SIF existents; el canvi de domini no crea un segon registre econòmic.

L'endpoint SIF directe és /api/redsys/callback.php, sense passar per WWW.
GET retorna 405; POST vàlid retorna el JSON existent amb HTTP 200, duplicate,
ds_order i estat de cua. La signatura es valida abans de persistir. Conflictes,
payload invàlid o errors d'infraestructura retornen el codi 4xx/5xx existent,
mai un 200 simulat. El worker fa el processament fiscal després del commit de cua.

**No redirigir callbacks antics al SIF:** una ordre legacy pot no tenir intenció
SIF. Cal drenar les operacions iniciades i conciliar per DS_ORDER/IDPAG abans de
retirar els handlers legacy. Els flags CUTOVER_ENABLED/LEGACY_DRAIN_CONFIRMED
conserven els seus contractes. Canviar el domini no certifica la idempotència
dels callbacks legacy de taller/grup ni elimina els seus paràmetres històrics.

La regressió MySQL ha detectat i corregit el reintent inicial de grup: la primera
factura desa reference/notes explícitament nuls al payload del cobrament; el reintent
ara reprodueix aquest payload. Les quotes posteriors conserven els seus hashes
existents. No es relaxa la comparació de payload ni es canvia una clau idempotent.

## Configuració i ordre de desplegament

1. Incorporar les adaptacions de fonts canòniques `web/` a la release WWW,
   i les de `sif/checkout-legacy/` al runtime privat de checkout de PAY.
   Distribuir els helpers compartits segons el README de l'overlay.
   No copiar ni sobreescriure secrets o dumps.
2. Configurar SIF_ENV explícitament també als processos web i de correu:
   development → pay-dev; test → pay-test; preproduction → pay-pre;
   production → pay. WEB no té un entorn TEST oficial independent.
3. Configurar SIF_PAY_WEB_ROOT amb ruta absoluta fora de public/.
   En el runtime-secrets.ini privat SIF només es carreguen variables SIF_*.
   REDSYS_* i WEB_ALLOWED_ORIGINS, si s'usen, s'han de configurar al procés PHP.
4. Per PRE, configurar SIF_REDSYS_CALLBACK_URL amb
   https://pay-pre.prisma.cat/api/redsys/callback.php. En PROD, l'equivalent PAY.
   Els clients interns signats han d'usar el path real /api/... de l'arrel plana.
   SIF_GIFT_CHECKOUT_URL, si el cutover ja està validat, ha d'usar el mateix
   origen PAY i el handler/regles del candidat desplegat.
5. Validar Apache, PHP, DNS i certificat. [Plantilla de vhost](../../sif/config/apache-pay-vhost.example.conf).
   Requereix mod_rewrite, mod_headers, AllowOverride FileInfo Options i
   AllowEncodedSlashes NoDecode també a WWW per claus amb %2F.
   Amb proxy TLS, el vhost ha d'establir HTTPS a partir d'un proxy de confiança;
   el codi no confia en un X-Forwarded-Proto arbitrari.
6. Desplegar i validar PAY primer, amb els dos dominis apuntant a les mateixes
   dades de negoci i claus de l'entorn. No usar una BD buida com a substitut de
   gestio ni modificar factures en aquest canvi.
7. Publicar el helper i els bundles versionats, formularis i correus de WWW.
   Activar les regles GET/HEAD 302 després que PAY respongui correctament.
8. Comprovar la matriu d'acceptació PRE; després fer l'activació productiva.
   Revisar HSTS només després d'haver validat HTTPS complet.

No hi ha credencials ni canal de desplegament al servidor en aquesta tasca.
No s'ha modificat DNS, Apache remot, Redsys, ni cap BD real.

## Verificació reproduïble

Resultat local d'aquest canvi: **103 passed, 0 failed** a la suite PHP/MySQL;
frontend PAY i transport HTTP correctes; regressió UC-108 **11/11**.
PHP 8.4.22, MySQL 8.0.40. S'han corregit també dos casts legacy (real) a (float)
al callback de grup per compatibilitat amb aquest runtime PHP.
La [configuració d'exemple](../../sif/config/pay-domain.runtime-secrets.example.ini)
no conté secrets ni activa el cutover.

- php sif/tests/run-pay-domain-tests.php: rutes, entorns, signatures i fronteres.
- php sif/tests/run-pay-domain-tests.php --mysql: només amb SIF_ENV=test i una
  BD local sif_test* prescindible. Reinicialitza les taules de test.
- node web/tests/pay_domain_frontend_test.cjs: destins directes, ordre de scripts,
  caché de bundles i POST de pack.
- PHP_BINARY=/ruta/php node web/tests/pay_domain_http_test.cjs: HTTP PHP real
  amb handlers sintètics; preserva bytes POST/query, cookie i relay del pack real,
  errors, HEAD i bloqueig de rutes. No executa Apache ni Redsys.
- node web/tests/uc108_frontend_contract_test.js: regressió del transport tastets.
- php sif/scripts/preflight-pay-domain.php: només fitxers/variables; no acredita
  disponibilitat de BD, DNS, TLS, Apache, sandbox Redsys o producció.

Les proves MySQL utilitzen instància aïllada local: 127.0.0.1:3311,
sif_test_pay_domain, amb dades sintètiques. No s'envien correus o cobraments reals.

Abans del GO cal conservar evidència PRE de curs complet/parcial, pack, grup,
taller, regal, bescanvi i tastet; OK/KO, callback directe/duplicat/tardà, refresc i
reintent; correus, enllaços WWW/PAY, tokens/query, cap factura/cobrament duplicat.
També HTTP 404 per Prova, .env, .log, .sql i backups, i headers no-store/noindex
en respostes 2xx, 3xx, 4xx i 5xx reals d'Apache.

Rollback de domini: restaurar els bundles/formularis/URLs anteriors i retirar
les regles WWW 302. **Mantenir PAY i els seus callbacks operatius** per les ordres
creades durant la migració. No revertir dades fiscals, reiniciar DS_ORDER ni
alternar arbitràriament els flags de cutover.

Referència Apache per preservació de query, escapament i finalització de rewrites:
[RewriteRule flags](https://httpd.apache.org/docs/2.4/rewrite/flags.html).

## Revisió i promoció del codi — 11/10/2026

L'últim parell de commits `626221bd` i `ef4d4b35` havia modificat
61 fitxers a `codi-drive/web-actual/`. El lot de promoció canònica
trasllada 24 a `web/` i 35 a `sif/checkout-legacy/`, sense canviar els
blobs d'origen. Per completar totes les rutes del mapa PAY s'han afegit
16 entrypoints legacy addicionals: 4 retorns Redsys i 12 AJAX,
que no havien canviat en aquells commits però que el router necessita.

No s'ha copiat el `.htaccess` legacy perquè existeixen els fitxers de
configuració canònics `web/pay-redirects.htaccess` i
`sif/public/.htaccess`. No s'ha reemplaçat
`web/js1619773569/mostrarInscripcionsTastets.min.js`, que ja tenia
correccions pròpies de UC-108 i generava la nova URL PAY.

**No hi ha canvis de fitxers a `intranet/` en aquests commits.**
Les confirmacions i pagaments originats des de la intranet necessiten
separadament la revisió dels seus adaptadors, però no s'han inferit
aquí noves modificacions per aquella aplicació.

### Punt de desplegament pendent

L'overlay conté punts d'entrada i scripts transaccionals, **no totes**
les classes, plantilles, fulls d'estil i connectors del runtime legacy.
Cal preparar i auditar aquest runtime privat complet abans de configurar
`SIF_PAY_WEB_ROOT`. Ni la presència del router ni els tests purs
autoritzen desplegar a `pay.prisma.cat`, apagar callbacks antics o
activar facturació automàtica.

Les proves es mantenen ara contra les fonts canòniques i ja no contra
`codi-drive`: `sif/tests/Unit/PayWebRouterTest.php`,
`sif/tests/Unit/PrismaPayUrlsTest.php`,
`web/tests/pay_domain_frontend_test.cjs` i
`web/tests/pay_domain_http_test.cjs`.

### Correccions de contracte detectades en reubicar els fitxers

- `sif/checkout-legacy/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js`
  utilitza la versió canònica de `web/`, sense `keyEncr` a la query;
  `sif/checkout-legacy/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php`
  rep el token només de `$_POST`. El router exigeix POST per aquest AJAX.
- `web/inc/PublicWebMutationAuthorization.php` inclou per defecte
  same-origin específic per `web-dev.prisma.cat` i `web-pre.prisma.cat`.
  No accepta WWW productiu per defecte en aquestes webs.
- 72 dels 75 fitxers promocionats mantenen SHA original; 3 tenen
  aquestes correccions intencionades. Aquesta xifra és només de
  **codi reubicat**, no de dependències PHP completes del runtime.
- Proves actualitzades: UC-108 frontend, contracte HTTP, router i
  autorització AJAX, sempre contra fonts canòniques.


## Lliurament de runtime privat i activació segura (continuació 11/10/2026)

La promoció de codi inclou ara el directori
[`web/checkout-support/`](../../web/checkout-support/) amb 35 fitxers
de suport PHP i 43 fragments utilitzats per `Template.php`.
Aquestes dependències **no** es copien a `sif/public/`.

El nou muntador [`stage-pay-checkout.php`](../../sif/scripts/stage-pay-checkout.php)
utilitza només fonts canòniques de `web/` i `sif/checkout-legacy/`.
Genera en un directori privat i nou un **overlay parcial de 134 fitxers únics**
i `.pay-stage-manifest.json` amb SHA-256 per cada fitxer.
No copia configuracions de BD, credencials, dades ni `codi-drive`.

Les pàgines PAY ja no consulten `buscarMetaTags.php` ni
`buscarMetaTagsStmt.php`: les 14 pàgines de confirmació/pagament/checkout
carreguen metadades estàtiques amb `noindex`; això elimina una
dependència de consulta SEO legacy del domini transaccional.

**Control d'activació nou:** `SIF_PAY_WEB_ROUTER_ENABLED=0` per defecte.
Encara que existeixin els handlers, `sif/public/pay-web.php`
no els executa sense activació expressa i manifest del runtime.
Això és independent del callback SIF natiu i dels flags de cutover Redsys.

[`preflight-pay-domain.php`](../../sif/scripts/preflight-pay-domain.php)
comprova ara també els fitxers de negoci mínims, les extensions
`mysqli` i `openssl`, les empremtes del staging i la presència
privada de `parametres_connexio.php` amb permisos restrictius.
Aquest últim fitxer **no es versiona** i s'ha de configurar únicament
a l'entorn corresponent. No s'ha introduït cap secret al Git.

Proves/versionat: `web/tests/pay_domain_source_contract_test.cjs` i
workflow `.github/workflows/pay-domain-tests.yml` inclouen validació
del muntatge i el rebuig esperat de preflight sense secrets.

**Estat verificat:** la correspondència de les 49 rutes amb fonts
canòniques ja s'ha comprovat mitjançant GitHub. Els canvis nous de
muntatge, proves i preflight requereixen encara l'execució de PHP/Node
sobre una còpia de la PR i E2E en PAY-DEV/PRE. Cap desplegament
real, canvi de DNS, migració de BD ni autorització productiva.

### Auditoria reforçada del paquet candidat

El control inicial del muntador detectava erròniament com a col·lisió que
`/descompte-amic/confirmacio` i
`/descompte-curs-grup/confirmacio` compartissin el mateix PHP.
S'ha corregit: es tolera la mateixa parella destí/font, però es bloqueja
una col·lisió de fonts diferents. Això fa **50 handlers i assets físics per
51 entrades de rutes**, 3 fitxers auxiliars i 78 PHP de suport
(35 classes/clients i 43 plantilles): **134 fitxers únics**.

El router HTTP comprova ara SHA-256 del controlador d'entrada contra
`.pay-stage-manifest.json` abans d'executar-lo. El preflight exigeix
empremtes correctes per tots els fitxers del manifest. En aquest lot
s'ha afegit l'auditoria `sif/scripts/audit-pay-runtime-includes.php`,
que analitza imports literals sense executar PHP i nega el preflight
si hi ha absències. Els imports dinàmics continuen pendents de proves.

Dependències directes de `Curs.php` promocionades:
`Imatge.php`, `Perfil.php`, `Video.php`. La dependència dels packs
`EdicioPack.php -> Info.php` s'ha **eliminat del flux PAY**:
`PagamentGrupAutomatic.php` consulta ara `c.NOM_CURS` i `a.URL`
amb un JOIN `curs + informacio + amigable` i construeix un
`PayPackEditionSummary` immutable per a la presentació de les
dades. La classe original `EdicioPack.php` es preserva a
`web/legacy-content/` i no s'inclou en el paquet PAY.

**Encara cal validar packs E2E** en BD real i provar que cap
registre admès pel checkout antic té URL o nom incomplets.
La decisió de cobrament i l'import continuen a `PackPaymentGate`,
no al nou objecte de presentació. L'escàner PHP reconeix també
`__DIR__` i `dirname(__DIR__)`; els imports dinàmics sense resoldre
són bloquejants al preflight.

El muntador accepta tant camins absoluts Linux com Windows en PHP
CLI natiu, fora del repositori i amb directori pare existent.
Les proves versionades comproven integritat, duplicats d'àlies,
denegació de sobrescriptura, manca de configuració privada i imports.

**Verificació honesta:** aquests canvis s'han revisat com a codi font
al repositori i s'han afegit proves executables, però no consta
execució d'aquest lot en un checkout local complet ni en PAY-DEV/PRE.
El preflight no substitueix el control d'accés, CSRF, idempotència ni
la validació bancària/fiscal real.


### Control addicional dels scripts de les pàgines PAY

S'han copiat els blobs originals de `lazysizes.min.js` i
`obrirTancar.min.js` a `web/js1619773569/` i el checkout
ja els demana a PAY, amb rutes explícites i manifest SHA-256.
El total del staging passa de 129 a **134 fitxers únics**.

Un nou gate `remote_scripts_absent` examina els `src`
literals dels scripts de les pàgines transaccionals. Es manté
**NO-GO** mentre hi hagi càrregues de jQuery/Bootstrap per CDN,
Font Awesome extern o qualsevol altre script remot que pugui
llegir tokens de confirmació. És una inspecció estàtica;
les inclusions JavaScript construïdes en temps d'execució
no queden acreditades i caldrà provar-les en DEV/PRE.

### Optimització de dependències frontals i Font Awesome (11/10)

S'han mantingut les biblioteques jQuery 3.5.1 i Bootstrap 4.5.0,
ja que el codi WEB/PAY en depèn. El preflight autoritza només les
URLs CDN exactes existents i un Kit Font Awesome de PrisMa,
i bloqueja altres scripts remots, duplicats del Kit i CSS antic
`font-awesome-prisma.min.css` injectat als HTML revisats.

Les 14 pàgines transaccionals i quatre retorns Redsys inclouen
un únic `https://kit.fontawesome.com/4243633f4a.js` amb `defer`.
**No consta verificació de la versió real del Kit:** s'ha de
configurar a Font Awesome 7.3.1, habilitar compatibilitat v4/v5
i verificar icones (incloses les que arriben per AJAX) abans
de registrar `SIF_PAY_FONTAWESOME_V7_KIT_VERIFIED=1` a PRE.

Els quatre retorns també han deixat d'importar GA/GTM i JS
transaccional de WWW. Els tres scripts propis de retorn estan
promocionats a `sif/checkout-legacy/js1619773569/`, carreguen
capçal/peu AJAX de PAY i no injecten el CSS Font Awesome antic.
Resultat: **134 fitxers únics al manifest** de la distribució
i 54 entrades de rutes, de les quals 53 destins són únics.

L'actualització de les pàgines públiques WWW, que encara tenen
un full històric barrejat Font Awesome 4.7/5.x, queda separada
del tall de domini PAY. El Kit no s'ha modificat al panell
extern i no s'ha executat una prova visual/browser sobre
l'entorn real.

### Decisió de Font Awesome en PAY (11/10/2026)

El Kit correcte comunicat per al SIF és `4243633f4a`, carregat
una sola vegada per pàgina PAY. Seleccionar al seu panell la
tecnologia **Web Fonts + CSS**, Font Awesome 7.x i la compatibilitat
v4/v5; l'script incorporat al repositori no configura el mode remot.
La versió de jQuery 3.5.1 i Bootstrap 4.5.0 es manté per compatibilitat.
Comprovar capçaleres AJAX, icones `fab`, regles `::before`,
seguretat dels scripts tercers i rendiment de fonts abans de GO.
WWW continua pendent d'inventari i migració del CSS legacy;
no s'ha canviat el Kit SaaS ni desplegat aquest canvi.
