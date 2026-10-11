# Checkout i confirmacions transaccionals a PAY — overlay privat

Aquest directori conté el **codi canònic candidat** de les pàgines,
AJAX, JavaScript i callbacks de transició que pertanyen a
`pay.prisma.cat`, promogut des del commit `ef4d4b35` de
`codi-drive/web-actual` el 11/10/2026.

**No és un DocumentRoot i no és una aplicació independent desplegable.**
No instal·lar directament sota `sif/public/`.
`sif/public/pay-web.php` és l'única entrada pública del checkout
legacy, i delega en `SIF_PAY_WEB_ROOT`, que ha d'estar fora de `public/`.

## Frontera canònica

| Origen font controlat | Responsabilitat |
| --- | --- |
| `web/` | Inscripció, producte, URLs de confirmació/enllaços de correu, formularis de la WEB |
| `web/inc/PrismaPayUrls.php` | Únic helper PHP d'URLs i validació d'host per entorn |
| `web/js1619773569/prisma-pay.js` | Únic helper JS d'URLs per entorn |
| `sif/checkout-legacy/` | Controllers i AJAX transaccionals **de transició** al domini PAY, retorns i drenatge legacy |
| `sif/src/`, `sif/public/api/` | SIF final: intencions, Redsys, firma, cobrament i factures |
| `intranet/` | Accions pròpies d'intranet; cap fitxer d'aquest commit s'ha de traslladar aquí |
| `codi-drive/` | Referència històrica, no origen executable del desplegament |

Es conserven les regles WWW a `web/pay-redirects.htaccess`
(com a fragment separat) i les de PAY a `sif/public/.htaccess`.
No moure ni desplegar `codi-drive/web-actual/.htaccess` com a
`.htaccess` principal.

## Contracte de preparació del runtime PAY privat

1. Disposar d'una **base legacy de checkout comprovada i sanejada** al
   directori privat de l'entorn PAY, amb `Template.php`,
   `ConnexioBBDD_PreparedStatment.php`, classes `Pagament*`,
   `inc/`, altres dependències requerides, CSS i configuració privada.
   Les dependències completes **encara no formen part d'aquest overlay**.
2. Superposar els fitxers d'aquest directori sobre el runtime privat
   respectant exactament els camins relatius.
3. Afegir només les dues dependències compartides als destins següents:
   - `web/inc/PrismaPayUrls.php` → `SIF_PAY_WEB_ROOT/inc/PrismaPayUrls.php`.
   - `web/js1619773569/prisma-pay.js` →
     `SIF_PAY_WEB_ROOT/js1619773569/prisma-pay.js`.
   - `web/inc/PublicWebMutationAuthorization.php` →
     `SIF_PAY_WEB_ROOT/inc/PublicWebMutationAuthorization.php`
     quan els AJAX del checkout requereixin el guard compartit.
   La font es manté única al repositori; aquests dos són fitxers de
   distribució, no còpies de codi font amb manteniment separat.
4. Executar `php sif/scripts/preflight-pay-domain.php` amb les
   variables d'entorn del servidor destinació. Comprovar que el
   preflight troba **tots** els handlers i les dependències carregables.
5. Verificar les rutes efectives a `pay-dev` i després `pay-pre` amb
   BD i secrets de l'entorn corresponent. No configurar PROD fins
   superar la matriu funcional E2E i l'aprovació.

**No és acceptable** fer `SIF_PAY_WEB_ROOT=codi-drive/web-actual`:
això evitaria el desplegament canònic i mantindria la dependència del
repositori històric. Tampoc apuntar PAY al DocumentRoot WWW.

## Limitacions i riscos

- Els endpoints de `realitzaPagament*.php` preservats són
  **callbacks legacy en drenatge**. No poden reemplaçar automàticament
  `/api/redsys/callback.php`: algunes comandes antigues no tenen
  `redsys_payment_intent` al SIF. No activar una segona escriptura fiscal.
- Les crides relatives `./` i `../` requereixen una distribució
  privada completa i una connexió autoritzada a BD. Aquest overlay
  no garanteix la resolució de classes, plantilles, ni secrets.
- Els POST de formularis nous han d'anar directament a PAY; no
  fer 301/302 per canviar el seu host. Tokens i cookies de PACK
  necessiten un handoff POST host-only verificat.
- Els retorns Redsys del navegador no són la confirmació del cobrament:
  l'autoritat és la notificació signada i la conciliació SIF.
- El codi encara és de transició i requereix auditoria funcional,
  de permisos, CSRF i idempotència per UC. No autoritza producció.
- Els helpers `PrismaPayUrls` depenen de `SIF_ENV` explícit,
  fins i tot quan la WEB genera enllaços per correu.
- Tot nou codi fiscal/monetari va a `sif/src`, no a
  `checkout-legacy/`. Aquesta carpeta s'ha de reduir a mesura que
  els serveis definitius substitueixin l'execució legacy.

## Cobertura de la migració de codi

- **24 fitxers modificats del commit** situats a `web/`.
- **35 fitxers modificats** situats en aquest overlay.
- **16 handlers addicionals** (4 retorns i 12 AJAX) provinents de
  l'última còpia legacy i necessaris pel mapa `sif/config/pay-web-routes.php`.
- `web/js1619773569/mostrarInscripcionsTastets.min.js` ja
  existia a `web/` amb la migració de l'URL i altres millores:
  preservat, no sobreescrit.
- El `.htaccess` legacy de WWW no s'ha replicat; les regles
  canòniques ja existien.
- `sif/` conserva el router i els serveis SIF ja implementats
  als commits originals; no se'n creen duplicats.
- **Cap canvi necessari a `intranet/` per aquests dos commits**.
  Integracions futures de la intranet amb PAY són un altre flux.

## Validació de fonts

```sh
php sif/tests/run-pay-domain-tests.php
node web/tests/pay_domain_frontend_test.cjs
node web/tests/pay_domain_http_test.cjs
node web/tests/uc108_frontend_contract_test.js
php sif/scripts/preflight-pay-domain.php
```

El preflight exigeix runtime i configuració; les proves pures no
proven la instal·lació FTP ni l'activació real d'Apache, MySQL i Redsys.

## Correccions detectades durant la promoció

- **UC-108 tastets**: el JS de `codi-drive/` reenviava `keyEncr`
  al query-string AJAX, però la versió canònica de `web/` ja tenia
  el contracte de token al cos POST. El JS de PAY reutilitza ara el
  blob canònic segur; el handler PAY llegeix `$_POST['keyEncr']`
  i el router rebutja GET/HEAD per aquest AJAX.
- **Autorització AJAX per entorn**: `web/inc/PublicWebMutationAuthorization.php`
  ja accepta origin propi de `web-dev` i `web-pre` en lloc de
  fallback a WWW producció; hosts desconeguts fallen sense origen.
- Les tres correccions anteriors fan que **tres dels 75 fitxers
  promocionats** difereixin intencionadament dels blobs de la còpia
  `codi-drive/`; els altres 72 es conserven byte a byte.
  `codi-drive/` no ha estat modificat.


## Muntatge reproduïble per FTP — lot posterior a la promoció

Després de la migració inicial, també s'han promocionat a
`web/checkout-support/` **35 classes/clients/guards PHP i 43 fragments
de plantilla** com a fonts úniques. Les pàgines transaccionals PAY utilitzen
ara `inc/payMeta.php` en comptes de buscar metadades a la BD de continguts.
No es copien fitxers secrets al repositori.

El muntador `sif/scripts/stage-pay-checkout.php` és executable **en un
ordinador local amb PHP 8.4**, sense SSH ni accés al servidor:

```sh
php sif/scripts/stage-pay-checkout.php --check
php sif/scripts/stage-pay-checkout.php --output=/ruta/privada/nova/pay-checkout
```

El directori de sortida no pot existir abans, ha de tenir pare existent
i ha de quedar fora del repositori/DocumentRoot. Conté **134 fitxers
controlats** (50 handlers i assets únics del mapa de 51 entrades, 3 helpers i 78 dependències) i
el manifest privat `.pay-stage-manifest.json` amb hash SHA-256 per fitxer.

**El resultat continua essent parcial:** no inclou
`parametres_connexio.php` ni credencials, bases de dades ni fitxers
d'entorn. No configurar la connexió real fins a verificar la destinació
física del document root del hosting i els permisos. No canviar les
credencials o copiar la configuració d'un entorn a un altre.

```sh
SIF_PAY_WEB_ROOT=/ruta/privada/nova/pay-checkout \
  php sif/scripts/preflight-pay-domain.php
```

El preflight verifica la presència dels 49 entrypoints, classes de
checkout essencials, manifest/hash, extensió MySQLi/OpenSSL i el fitxer
de paràmetres privats (sense mostrar-ne el contingut). **En una còpia
acabada de muntar ha de donar NO-GO**, perquè li faltarà la configuració
privada. Només després d'afegir-la i validar E2E s'ha de considerar
l'activació.

La nova variable `SIF_PAY_WEB_ROUTER_ENABLED` és **0 per defecte**
i és independent dels `SIF_REDSYS_*_CUTOVER_ENABLED`.
El codi públic `sif/public/pay-web.php` refusa executar handlers
del checkout legacy quan aquest flag no és actiu o manca el manifest.
El SIF natiu `/api/redsys/callback.php` no depèn d'aquest flag.

Com que el hosting PAY s'administra principalment per FTP, el muntatge
es pot preparar localment i pujar al directori privat de cada entorn;
el preflight CLI local **no acredita** els permisos, TLS, MySQL ni
l'execució PHP-FPM del servidor. Cal evidència d'entorn real abans del GO.
Mantenir el callback WWW en drenatge fins a conciliar ordres pendents.

### Regressions versionades

- `node web/tests/pay_domain_source_contract_test.cjs`
- `php sif/scripts/stage-pay-checkout.php --check`
- `php sif/tests/run-pay-domain-tests.php`
- `node web/tests/pay_domain_http_test.cjs`

El workflow `pay-domain-tests.yml` inclou també un muntatge sintètic
sense secrets i exigeix que el preflight acabi en NO-GO. Si GitHub Actions
no està operatiu, cal reproduir les ordres localment; no marcar-les com
a superades sense executar-les.


### Privacitat dels tokens durant el checkout

Les 14 pàgines transaccionals mantenen la política `noindex` i la
prohibició de memòria cau. S'ha suprimit la càrrega externa
`googletagmanager.com/gtag/js` de les 13 pàgines on existia;
la pàgina de tastets ja no la carregava. Aquesta mesura limita
l'exposició de tokens d'URL als scripts d'analítica, però **encara cal
auditar totes les biblioteques JavaScript de tercers**, el `Referrer-Policy`
real al servidor i els formularis en navegadors de DEV/PRE.


### Auditoria de dependències PHP i Windows

El runtime no s'ha de considerar complet només perquè hi siguin els
controladors i els 134 fitxers del staging. El preflight consulta
`PayCheckoutIncludeAudit`, que inspecciona `include` i `require`
literals sense executar PHP. Si falta qualsevol import estàtic, dona
**NO-GO**. Els imports construïts dinàmicament queden explícitament
pendents de proves E2E; no es consideren validats per l'escàner.

```sh
php sif/scripts/audit-pay-runtime-includes.php /ruta/privada/checkout
```

La traçabilitat ha identificat dependències transitives reals:
`Curs.php` feia servir `Imatge.php`, `Perfil.php` i
`Video.php`, que també tenen font canònica a
`web/checkout-support/`. El checkout dels packs **ja no fa servir**
`EdicioPack.php -> Info.php`: `PagamentGrupAutomatic.php` ara
consulta `c.NOM_CURS` i `a.URL` a la BD web i crea un
`PayPackEditionSummary` immutable per presentar títol, URL, dates
i hores. No es confia cap import ni permís comercial a aquesta classe.
`EdicioPack.php` queda conservada a
`web/legacy-content/EdicioPack.php`, **exclosa** del paquet PAY.

Aquesta correcció elimina la dependència de continguts del resum
de packs, però **no demostra que el flux E2E funcioni**: cal validar
el JOIN contra `curs`, `informacio`, `amigable` i els registres
reals de `intra_dev`/`web` de cada entorn, els formats d'URL
i els imports amb `PackPaymentGate` i Redsys. L'escàner resol ara
també `require __DIR__ . '/fitxer.php'` i
`require dirname(__DIR__) . '/fitxer.php'`, sempre dins el root
privat. Qualsevol import calculat no resolt manté el preflight en
**NO-GO**, fins revisió.

A Windows (PHP CLI natiu), l'argument `--output` accepta una ruta
absoluta de disc, per exemple:

```powershell
php sif/scripts/stage-pay-checkout.php --output="C:\\checkout-prisma\\pay-dev-candidat"
```

El directori de sortida **no ha d'existir prèviament**; el directori
pare sí. En Linux es manté `--output=/ruta/privada/pay-dev-candidat`.
Mai no preparar la còpia dins l'arbre del repositori ni dins el
DocumentRoot públic. L'execució de l'escàner no necessita MySQL ni
credencials.

`node web/tests/pay_domain_staging_test.cjs` prova el muntatge via
un procés PHP local, les empremtes, l'àlies de rutes, la prohibició
de sobreescriptura i el preflight de denegació sense secrets.


### Comprovació de metadades dels packs a la BD WEB

Abans de provar `/packs/confirmacio` en DEV/PRE, executar la consulta
**només lectura** `web/sql/auditoria_packs_checkout_pay.sql` sobre la
base de dades WEB correcta de l'entorn (no sobre `sif_dev`,
`sif_test`, `sif_pre` o `factures`). Mostra els `IDPAG`
i cursos amb informació absent, duplicada, URL inadequada, títol
buit, dates incoherents o hores invàlides; no retorna dades personals
ni modifica registres.

A `PagamentGrupAutomatic.php` cada curs del pack ha de trobar
**exactament una fitxa activa** després del JOIN
`curs + informacio + amigable`. Per això s'utilitza
`store_result()`, es valida `num_rows === 1` i s'allibera amb
`free_result()` abans del curs següent. Si falta o sobra cap fila,
l'execució retorna `PACK_COURSE_METADATA_AMBIGUOUS` i no pot continuar
la preparació de la pantalla de cobrament.

`PayPackEditionSummaryTest.php` comprova el títol escapçat
correctament, dates, URL segura i casos invàlids. La validació SQL
real i les proves Redsys amb import/idempotència continuen pendents;
aquesta modificació no implica cap canvi de dades ni de preus.


### Dependències JavaScript i bloqueig de seguretat

Els assets estàtics `lazysizes.min.js` i `obrirTancar.min.js`
s'han promocionat a `web/js1619773569/` i es lliuren també
a `/js1619773569/` del checkout PAY privat. Els fitxers originals
continuen a `codi-drive` com a material històric, però ja no
s'han d'utilitzar com a font executable. El router verifica
els seus SHA-256 igual que els controladors.

L'auditoria `PayCheckoutRemoteScriptAudit` inspecciona
els `<script src>` literals de les pàgines del checkout
i exigeix que no executin scripts de CDN o de WWW. Les
14 pàgines encara carreguen almenys jQuery i Bootstrap des
de CDN externes i algunes inclouen Font Awesome: per això
**el preflight continua en NO-GO**. No es permet habilitar el
router només perquè els dos assets locals ja estiguin copiats.
Cal distribuir i verificar les llibreries frontals pendents
i provar els fluxos en DEV/PRE; els imports generats dinàmicament
també requereixen revisió E2E.


## jQuery, Bootstrap i migració gradual a Font Awesome 7.3.1

**No eliminar jQuery ni Bootstrap.** La web legacy encara els necessita
per AJAX, menús, `collapse`, modals i altres components. El control
`PayCheckoutRemoteScriptAudit` ja no prohibeix scripts remots per
defecte. Només permet les URLs de versió exacta verificades al codi:

- `https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js`
- `https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js`
- `https://kit.fontawesome.com/4243633f4a.js`

Una URL de tercers diferent, un canvi de versió sense revisar, una
URL `http`, un segon Kit o un fitxer antic
`font-awesome-prisma.min.css` inserit a les pàgines PAY bloqueja
el preflight. El control d'URL **no substitueix** l'auditoria de
vulnerabilitats, CSP, SRI si escau o les proves funcionals d'aquestes
versions legacy.

### Font Awesome: una sola font externa, sense repetir versions

Les 14 pàgines transaccionals han quedat amb **un sol Kit extern**
de PrisMa, carregat amb `defer`, sense copiar el JS o les fonts al
codi del checkout. El Kit és el que ja feien servir les pàgines de
cobrament; no s'ha creat cap compte ni un Kit fictici.

La versió que serveix `kit.fontawesome.com` **no es pot deduir de
l'URL del Kit**. Per completar la migració cal anar a
[Font Awesome Kits](https://fontawesome.com/kits), obrir el Kit
`4243633f4a`, seleccionar la família de versions **7.x
(7.3.1 si continua essent la vigent)** i comprovar els dominis
permesos (WWW, PAY i els entorns DEV/PRE corresponents). Fer-ho
sobre una còpia del Kit o a PRE primer quan l'entorn ho permeti.

Per a la càrrega més lleugera, **un Kit Pro subsetted «By Icon»**
pot servir només les icones utilitzades. Les modalitats Free poden
tenir selecció limitada. Un Kit amb només una petita selecció pot
deixar icones en blanc si el capçal o peu AJAX introdueixen altres
noms: per això cal inventariar primer la WEB completa i tots els
fragments dinàmics. Per començar:

```sh
node web/tests/pay_fontawesome_inventory.cjs --json
```

Inventari inicial del capçal i peu de PAY: `bars`, `envelope`,
`exclamation-circle`, `facebook-f`, `instagram`, `key`,
`mobile-phone`, `phone`, `tiktok`, `twitter`, `user`,
`whatsapp`, `youtube`. Els noms antics `fa`/`fas`/`fab`
necessiten la compatibilitat que ofereix Font Awesome 7.

Quan s'hagin validat les icones (incloses les afegides per AJAX),
el temps de càrrega i el comportament de modals/collapse,
es pot registrar al secret privat de l'entorn:

```ini
SIF_PAY_FONTAWESOME_V7_KIT_VERIFIED="1"
```

**Risc a validar a PRE:** un script extern, encara que vingui d'una
URL permesa, s'executa al context de la pàgina PAY i podria llegir
l'URL del navegador amb un token de confirmació. `Referrer-Policy:
no-referrer` evita enviar Referer, però no impedeix aquest accés
des de JavaScript. Revisar tokens en URL i la política CSP/Network
abans de convertir l'autorització CDN en aprovació de producció.

**No activar-lo com a simulació de PASS.** Sense aquesta verificació
el preflight ha de donar NO-GO. Mantenir `SIF_PAY_WEB_ROUTER_ENABLED=0`
fins que també passin la resta de gates.

### Segona fase: WWW

`codi-drive/web-actual/css1619773569/font-awesome-prisma.min.css`
encara conté font-face de Font Awesome 4.7 i 5.x. És una còpia
històrica que ha de deixar de governar les pàgines públiques quan
la WEB canònica estigui promocionada i es coneguin tots els punts
on se l'inclou. No s'ha eliminat ni substituït aquest CSS en
producció: fer-ho abans d'inventariar les pàgines
WWW i les regles `:before` pot fer desaparèixer icones.

**Mesura de rendiment** abans/després en pàgines representatives:
sol·licituds de JS/CSS/fonts, bytes transferits, LCP, CLS, INP i
temps fins que són visibles les icones del capçal, inclosa la
càrrega AJAX del footer. No carregar dos Kits ni barrejar FA 4/5
amb FA 7; revisar a DevTools Network i Computed Fonts.

### Retorns Redsys: també són pàgines HTML del checkout

A més de les 14 pàgines de confirmació/pagament, s'han revisat
els quatre retorns del navegador de Redsys (`respostaOk*` i `respostaKo*`).
Aquests retorns tenien encara GTM/GA i JS de la WEB pública.

El codi nou conserva jQuery 3.5.1 i Bootstrap 4.5.0, elimina la càrrega
de Google Tag Manager, fa servir **un sol Kit Font Awesome extern**
amb `defer`, i carrega els scripts de retorn a `/js1619773569/`
del PAY. S'han incorporat a `sif/checkout-legacy/js1619773569/`
els tres JS necessaris. Les crides de capçal/peu AJAX s'han convertit
a rutes de PAY i se suprimeix el formulari de newsletter del footer
transaccional. El JS de retorn de regal ja no injecta
`font-awesome-prisma.min.css`.

El paquet privat arriba a **134 fitxers únics**: 53 handlers i assets
per a 54 entrades de rutes, 3 helpers i 78 PHP de suport.
La política d'assets revisa **18 HTML** (14 checkout + 4 retorns).
L'endpoint de callback fiscal SIF no s'ha alterat.

### Tecnologia del Kit SIF 4243633f4a: Web Fonts (11/10/2026)

El Kit indicat per al SIF és `4243633f4a`. **Seleccionar Web Fonts + CSS**
(no SVG + JS), versió 7.x vigent, i activar la compatibilitat de
classes i noms d'icones v4/v5. La tecnologia i versió són ajustos
del panell Font Awesome, NO paràmetres de l'script que hi ha a GitHub.

Comprovar en un navegador DEV/PRE `fa`, `fas`, `far`, `fab`,
pseudo-elements `::before` i el capçal/peu incorporats via AJAX.
Conservar jQuery 3.5.1 i Bootstrap 4.5.0. Evitar dobles Kits o estils
Font Awesome 4/5 al mateix document, i fer inventari complet de WWW
abans d'eliminar els seus CSS antics. Un Kit «By Icon» només s'ha
activar si l'inventari està complet i el compte ho permet; en cas
contrari, restringir per estils quan sigui possible.

**Sense GO automàtic:** aquest canvi no configura el Kit remot,
no executa E2E, i no habilita PAY en producció. No marcar
`SIF_PAY_FONTAWESOME_V7_KIT_VERIFIED=1` abans de validar la
configuració al panell i el render real de totes les icones.

Font Awesome **7.3.1** és la darrera release oficial verificada el
11/10/2026. En el panell del Kit, fixar aquesta versió per a les
proves DEV/PRE; no pressuposar que el Kit ja la serveix.
