> **Ampliació de la frontera WEB → PAY (14/11/2026, UC-1764):** el WEB conserva dades acadèmiques, curs i import; el PAY/SIF és propietari del control OTP, de les tres taules `payment_access_*`, de les sessions i de l'SMTP sota demanda. Intranet s'hi comunica només per API signada. La **UI de pagament mostra curs i fracció sense nom/DNI/correu**; després del codi, PAY mostra i confirma fiscalitat completa abans de Redsys. No hi ha migracions WEB/INTRA d'aquest mòdul ni nou worker. L'OTP està **en branca**, inicialment CURS/DEV. [Contracte integració](../03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md) · [UML](../04-casos-us/UC-014/21-uml-acces-codi-temporal-2026-11-14.md). La sessió OTP `PRISMA_PAY_ACCESS` requereix prova amb les cookies per vista `pay_access_*` del fix 431, que es retiren després de llegir l'AJAX, sense rutes noves; cap GO de desplegament queda implícit.

> **Actualització de layout WEB-DEV · PR #1439 (30/10/2026):** les instruccions
> antigues de copiar WEB directament a `htdocs/` queden **SUPERADES** per la
> [migració física public/app/vendor](../07-operacio-i-desplegaments/WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30.md). El builder FTP canònic
> selecciona `htdocs/public/` com a DocumentRoot WEB; les fonts reals viuen a
> `web/public/`, `web/app/` i `web/vendor/`. El checkout PAY privat conserva el seu
> contracte. SIF ja està instal·lat: no se'n demana reinstal·lació ni nova pujada.
> La validació local de codi no resol els recursos absents de #688 ni acredita
> hosting/E2E; els recomptes i pendents datats següents són històrics.

# Separació de confirmacions i pagaments WWW → PAY

Canvi implementat al repositori el 11/10/2026. **No desplegat ni validat al hosting.**
Destí de desplegament indicat en aquesta tasca: **pay-dev.prisma.cat**, mitjançant
FileZilla o un client equivalent. [Procediment DEV](../07-operacio-i-desplegaments/DESPLEGAMENT-PAY-DEV-2026-10-11.md).
El trasllat de domini no activa els flags de cobrament SIF ni altera bases de dades,
claus de xifrat, tokens, DS_ORDER o secrets Redsys.

## Arquitectura i fitxers

WWW conserva continguts, selecció i inscripcions. PAY rep confirmacions, preparació
del cobrament, notificacions i retorns. L'API i el worker SIF conserven els seus
punts d'entrada, autenticació, signatures i idempotència.

La responsable ha confirmat també **WEB-DEV → PAY-DEV**. La revisió posterior
amplia el canvi als recursos i enllaços WEB de les pàgines adaptades: peticions
d'inscripció, capçalera/peu, imatges, CSS, JS, enllaços de correu i retorns usen el
WEB del mateix entorn, a través de `PrismaPayUrls::webBase()/webUrl()` en PHP i
`PrismaPay.webUrl()` en JS. Les rutes transaccionals continuen usant `url()` de PAY.
El helper `prisma-pay.js` és codi propi creat per aquesta tasca. No és una
dependència externa ni un fitxer procedent de la còpia històrica.

En PAY es conserva el DocumentRoot físic **public/** del SIF. No s'exposa l'arrel
del repositori ni es copia tota la web dins public:

- [public/.htaccess](../../sif/public/.htaccess): HTTPS, no-store, X-Robots-Tag,
  protecció de fitxers i encaminament.
- [public/pay-web.php](../../sif/public/pay-web.php): executa únicament els punts
  d'entrada del [mapa de rutes](../../sif/config/pay-web-routes.php), des d'un
  runtime privat indicat per SIF_PAY_WEB_ROOT. Preserva cos POST, query i URI.
  Les dependències relatives ./ i ../ es resolen des del directori de cada handler.
- [PrismaPayUrls.php](../../web/app/inc/PrismaPayUrls.php) i
  [prisma-pay.js](../../web/public/js1619773569/prisma-pay.js):
  URLs directes per entorn; un entorn desconegut falla sense enviar res a producció.
- [regles WWW](../../web/pay-redirects.htaccess): integrades també al .htaccess
  de `web/`, abans de la canonicalització i del router públic.

Les modificacions es desenvolupen a **web/** i **sif/**. Els canals interns tenen
les seves carpetes **intranet/**, **intranet-tutor/** i **intranet-alumne/**;
en aquest canvi no s'hi han trobat enllaços transaccionals que calgui modificar.
**codi-drive/** és només una referència de contrast: s'hi han desfet els canvis
de domini que s'hi havien aplicat per error. No es modifica **original/**.

`web/` conté les peces per incorporar a una release revisada, no una còpia completa
de l'aplicació antiga. **No s'ha de publicar sola ni pujar codi-drive sencer.**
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
en transportar-lo al query-string. El client UC-108 continua enviant token al cos.
El confirmador tastet de `web/ajax/` consumeix aquest POST, ignora tokens del query
i conserva la lectura dels dos formats CBC llegats; també verifica el token v2
existent vinculant-lo a la ruta. No s'emeten tokens nous ni es canvia la política
de caducitat. Les decisions i bloquejos d'alta completa UC-108 continuen pendents;
no s'ha de desplegar el frontend d'inscripció tastet fins superar el seu gate
d'integració backend, idempotència i notificacions.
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

1. Incorporar les adaptacions a la release revisada de WWW i al runtime privat de
   checkout del mateix entorn. No copiar ni sobreescriure secrets o dumps.
2. Configurar SIF_ENV explícitament també als processos web i de correu:
   development → pay-dev; test → pay-test; preproduction → pay-pre;
   production → pay. WEB no té un entorn TEST oficial independent.
   WEB resol a web-dev/web-pre/www segons l'entorn; demanar WEB a TEST es rebutja.
   El helper i els bundles nous (`?ver=2` / `?ver=pay-2`) s'han de publicar junts.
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

Hi ha una connexió PAY-DEV desada a FileZilla. La consulta FTPS s'ha aturat abans
de llistar fitxers perquè el certificat caduca el 02/10/2026 i només inclou
prisma.cat/www.prisma.cat. No s'ha omès la validació ni s'ha utilitzat FTP sense TLS.
Cal corregir el certificat o obtenir l'endpoint FTPS vàlid del hosting.
No s'ha pujat cap fitxer ni modificat DNS, Apache remot, Redsys o cap BD real.

## Verificació reproduïble

[Informe de la revisió i repetició local](../05-proves-i-evidencies/WWW-PAY-LOCAL-2026-10-11.md):
inclou comprovació de rutes, sintaxi, enllaços, restauració de la referència legacy
i neteja dels temporals. Les fonts executables continuen a `web/` i `sif/`.

Resultat local després del trasllat a les carpetes canòniques: **116 passed, 0 failed**
a la suite PHP/MySQL; **38 passed, 0 failed** a la suite sense BD;
frontend PAY i transport HTTP correctes; regressió UC-108 **11/11**.
Addicionalment: **722 assercions Apache/HTTPS correctes** amb Apache 2.4.69
portàtil i PHP FastCGI sobre loopback. S'ha corregit la redirecció HTTP→HTTPS
de PAY perquè preservi el path codificat original (`THE_REQUEST`) i la query.
Les proves cobreixen el `.htaccess` complet de WWW i PAY; no es redueixen a
simular les regles amb expressions regulars.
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
  errors, HEAD i bloqueig de rutes. Executa també el confirmador tastet real amb
  dobles de BD/renderitzat: POST vàlid, token amb ruta incorrecta, GET rebutjat i
  token exclusivament al query rebutjat. No executa Apache ni Redsys.
- node web/tests/uc108_frontend_contract_test.js: regressió del transport tastets.
- node web/tests/pay_domain_release_test.cjs: verifica els 169 fitxers del paquet
  contra els SHA-256 de les fonts, les destinacions exclusives de DEV i el rebuig
  d'un checkout incomplet. No consulta el servidor ni certifica codi de dependències.
- php sif/scripts/preflight-pay-domain.php: només fitxers/variables; no acredita
  disponibilitat de BD, DNS, TLS, Apache, sandbox Redsys o producció.
  Ara rebutja també un runtime parcial sense les dependències mínimes de checkout.
  Per això apuntar-lo només a `web/` del repositori **no dona un preflight vàlid**.
- node web/tests/pay_domain_apache_test.cjs: requereix APACHE_BINARY,
  APACHE_MODULE_DIR, PHP_CGI_BINARY i OpenSSL. Crea ports loopback efímers i un
  certificat local temporal, sense instal·lar serveis ni canviar confiança TLS.
  Verifica 302 GET/HEAD per entorn, POST preservat a WWW/PAY, tokens/query,
  2xx/3xx/4xx/5xx amb headers, contingut públic i bloqueig real de fitxers existents.
  El job CI corresponent està afegit però **encara no s'ha executat en GitHub**.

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
