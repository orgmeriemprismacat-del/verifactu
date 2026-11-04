> **UC-106/34 · IDENTIFICACIÓ ORIGINAL AUTOMÀTICA (17/10/2026):** per acord exprés la matrícula és visible automàticament al Moodle autenticat amb `$USER->username` igual al `WEB.inscripcions.USUARI` numèric literal, sense alta, confirmació o revocació de cap `VERIFIED` per Secretaria. `Uc106VerifiedCampusAccess` conserva nom d'adaptador per compatibilitat però **no consulta cap taula de vinculació**. Per pagar: la mateixa matrícula/IDPAG i controls de saldo; per UC107: confirmació V2 amb revalidació original sota lock/auditoria, sense duplicar matrícula. [Decisió](../00-control/01-governanca/DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02.md) i [dossier](../documentacio/04-casos-us/UC-106/34-identificacio-automatica-original-2026-10-17.md). **SUPERADES PER aquest tall** les notes històriques sobre 'vinculació manual pendent' de sota; host/MySQL/Moodle/TPV/E2E no verificats ni desplegats.

> **UC-106/33c · Quatre guards PHP a MAIN (17/10/2026):** [#1124](https://github.com/orgmeriemprismacat-del/verifactu/pull/1124), merge `d5ebdc7d5f488fa60d816cbabbca93e0ca8a0946`: no permet includes de PHP privat redirigits al portal públic amb symlink individual. **84/84 proves natives offline PASS** i **19/19 controls estàtics**, no pas E2E/hosting. [Dossier](../documentacio/04-casos-us/UC-106/33-symlink-php-privat-i-preflight-secretaria-2026-10-17.md) · [evidència](../documentacio/05-proves-i-evidencies/UC-106/2026-10-17-private-php-targets-secretary-preflight.json). **SUPERADA PARCIALMENT** l'anterior «en branca», no els pendents de `VERIFIED`, esquema/grants, SMTP, Redsys, AEAT i activació. UC106 PARCIAL/NO-GO operatiu.

> **UC-106/33b · Dependències privades del portal (17/10/2026):** els PHP privats es validen amb realpath individual abans de cada inclòs, inclosos symlinks cap a PHP públic. Prova executada: **36/36 PASS sobre quatre PHP reals en subprocessos GET/POST amb sentinella**, més **48/48 PASS** del preflight de Secretaria; [dossier i limitacions](../documentacio/04-casos-us/UC-106/33-symlink-php-privat-i-preflight-secretaria-2026-10-17.md). **SUPERADA PARCIALMENT** la nota històrica «quatre rutes no executades» per aquesta regressió concreta. Testos complets previs del portal no reexecutats al nou HEAD; cap Moodle real, DDL, flags o desplegament.

> **UC-106/33 · Ruta de Moodle i fitxers privats (17/10/2026):** tres punts d'entrada del portal comproven ara amb `realpath()` **cada PHP del pont WEB**, per evitar symlinks individuals des de la carpeta privada cap al DocumentRoot públic. Les fixtures de portal i Secretaria inclouen sentinella de no execució de PHP públic, però la reexecució nativa dels nous blobs resta **NO EXECUTADA**; el contracte revisat estàticament ha passat i el preflight de Secretaria ha passat **48/48 proves PHP**. [Dossier i límits](../documentacio/04-casos-us/UC-106/33-symlink-php-privat-i-preflight-secretaria-2026-10-17.md). Manté `VERIFIED`, IDPAG original, UC107 per flag i el NO-GO del hosting real.

> **UC-106/31b · RUTES DE PAGAMENT A MAIN (17/10/2026):** [#1101](https://github.com/orgmeriemprismacat-del/verifactu/pull/1101) integrada (`894048e330ef52a3c5ddf67d2ec327b930ec3685`): `pagaments-cursos.php`, `ajax/cursos/obtenirUrlPagament.php` i `contextPagament.php` mantenen `GET`/`Sec-Fetch-Site` abans de carregar Moodle, rebutgen codi privat dins del directori públic i retornen errors genèrics sense fatal si falta el helper. **186 PASS offline** (PHP real + Node sobre SHA verificats); [dossier](../documentacio/04-casos-us/UC-106/31-public-endpoints-and-legacy-collisions-2026-10-17.md). **SUPERADA PER aquesta nota** l'estat anterior de #1101 pendent d'integració. No implica desplegament, DDL/grants ni comprovació de comptes `VERIFIED` reals: **NO-GO operatiu**.

> **UC-106/31 · TRES RUTES PORTAL PROTEGIDES (17/10/2026):** la [PR #1101](https://github.com/orgmeriemprismacat-del/verifactu/pull/1101) posa el control GET/origen abans del PHP Moodle, captura falta/ParseError del helper amb 503 neutre i prohibeix l'arrel WEB privada dins del portal, fins i tot amb symlink. La pàgina, l'AJAX del token i el context de PAY mantenen la sessió Moodle i el binding `VERIFIED` del servidor; cap fallback DNI/username ni generador antic. **152/152 PASS** PHP natiu sintètic + **34/34 PASS** Node sobre fonts reals, amb [evidència](../documentacio/05-proves-i-evidencies/UC-106/2026-10-17-three-portal-entrypoints-native.json) i [dossier UC106/31](../documentacio/04-casos-us/UC-106/31-public-endpoints-and-legacy-collisions-2026-10-17.md). Proves de host/DB/Moodle/Redsys no executades, sense desplegament ni flags. Aquest lot amplia les fronteres de les PR #1054/#1082 ja integrades a main, no les duplica.

> **UC-106/30 · INTEGRADA EN CODI (17/10/2026):** shell Moodle no productiu GET-only, codis 401/405/503, helper PHP absent/malmès en fail-closed **ja a `main` per #1082** (`50a6bb36ba83bcb502d83543143d02de9527d5bb`). El lector SIF d'estat CURS/USOC també a `main` per #1019 (`8d903b28153c158827b72cdb220baea7fa833452`). **SUPERADA PER aquesta nota** la descripció #1082 DRAFT / #1019 en branca als antecedents. L'algoritme original ja relacionava el username Moodle amb `WEB.USUARI`; ara el portal modern exigeix una vinculació individual `VERIFIED` més segura. [Auditoria original](../documentacio/04-casos-us/UC-106/29-contrast-identitat-original-i-vinculacio-2026-10-17.md) i [estat postmerge i pendents](../documentacio/04-casos-us/UC-106/30-estat-postmerge-original-status-i-bloquejos-2026-10-17.md). Cap DDL/aprovació de vinculacions, ni entorn o E2E verificats. **NO-GO de desplegament; UC106 parcial.**

> **UC-106/28 · Shell Moodle actual (17/10/2026):** [#1082 DRAFT](https://github.com/orgmeriemprismacat-del/verifactu/pull/1082) preserva GET, 401 principal denegat, 405 no-GET i 503 infraestructura, i gestiona l'absència o la corrupció del helper PHP amb 503 genèric i ajuda de Secretaria. **171/171 PASS offline sobre codi exacte amb PHP real i Moodle simulat:** 25 assertions PHP + 146 assertions Python de subprocessos PHP; [evidència](../documentacio/05-proves-i-evidencies/UC-106/2026-10-17-shell-http-native-171-pass.json). Workflow ampliat però CI verda no acreditada; [dossier UC106/28](../documentacio/04-casos-us/UC-106/18-reauditoria-postmerge-2026-10-17.md). **SUPERADA PER AQUESTA NOTA** la xifra històrica 159 i 165 o la qualificació «PHP pendent» només per a aquestes proves. #1054/#1055 ja integrades a main; entorn real, dades de vinculació, PAY/SIF/Redsys i E2E pendents. No hi ha merge, migració, flags ni desplegament de #1082.

> **UC-106/27 · Estat actual del canal (17/10/2026):** #1054 i #1055 **ja integrades a main**, sense validació física. [#1082 DRAFT](https://github.com/orgmeriemprismacat-del/verifactu/pull/1082) conté la separació 401 principal denegat, 405 no GET abans de carregar Moodle i 503 infraestructura amb ajuda de Secretaria, així com tests i manifest v9. **Proves locals executades sobre el PHP real verificat per SHA:** 25/25 asserts PHP del helper i 134/134 comprovacions Python dels subprocessos PHP del shell; [evidència 159 PASS](../documentacio/05-proves-i-evidencies/UC-106/2026-10-17-shell-http-native-159-pass.json). Workflow UC106 ampliat amb ambdós tests, però **CI verda no acreditada**. **SUPERADA PER aquesta nota** la qualificació anterior de «proves PHP del nou delta pendents» només en l'abast offline; sessions, esquemes/vinculacions WEB reals, pagaments i E2E encara NO EXECUTATS. Sense canvis de BD/hosting, flags o desplegament.

> **UC-106/26 · CANAL postmerge (17/10/2026):** #1054 està **MERGED** (HEAD `28fe95fb93d046206df76573545a9a17b5224999`; merge `144ca013190ee80222461b051d64a0a5ffa791b0`), de manera que el shell i assets revisats són codi de main, **no prova de hosting**. **SUPERADA PER aquest estat** la qualificació d'«en branca #1054» de les notes històriques. La nova [#1082 DRAFT](https://github.com/orgmeriemprismacat-del/verifactu/pull/1082) només conté el delta posterior d'HTTP GET/401/405/503 i les seves regressions/manifest v9: 401 per Moodle que denega el principal (login); 405 abans de Moodle si mètode diferent de GET (sense login); 503 per manca de config, host/origen incoherent o `SIF_ENV` invàlid (missatge neutre i contacte de Secretaria, sense bucles). PROD i el seu include/session JS legacy es preserven. [Dossier UC106/26](../documentacio/04-casos-us/UC-106/18-reauditoria-postmerge-2026-10-17.md) · [evidència 24/24 V8](../documentacio/05-proves-i-evidencies/UC-106/2026-10-17-shell-http-postmerge-source-contract.json). **NO** autoritza migracions, flags, autenticació real ni desplegament; les proves PHP/HTTP/BD continuen pendents.

> **UC-106/24 (PR #1054, pendent d'integració):** `meus-cursos.php` ja no necessita el `inc/comprovarSessio.php` històric ni objectes PHP serialitzats en DEV/PRE/TEST: autentica directament Moodle amb el helper `inc/Uc106StudentShellAuth.php` i dona accés al pagament UC106 canònic. PROD conserva el codi llegat i els scripts originals quan la configuració és coherent. Preflight adaptat als dos modes. **55 shell + 64 política + 24 carpetes + 65 identitat + 22 render = 230/230 PHP PASS**, amb fixtures sense serveis. [Dossier](../documentacio/04-casos-us/UC-106/18-reauditoria-postmerge-2026-10-17.md).

> **UC-106/23 — completitud de recursos de la pantalla (PR #1054, 17/10/2026):** incorporats a `intranet-alumne/css/` els estils del `meus-cursos.php`, la variable importada `variables.css` i la foto original, sense JS/endpoint legacy. `general.css` només canvia l'enllaç fix a la foto del campus productiu per una URL same-origin. El manifest i el preflight exigeixen els nou recursos. **173/173 comprovacions PHP offline natives PASS; 91/91 estructurals V8; `node --check` PASS** de la suite CSS que queda preparada per executar-se íntegrament. Ni desplegat ni autoritzat per GO. [Dossier](../documentacio/04-casos-us/UC-106/18-reauditoria-postmerge-2026-10-17.md).

> **UC-106/22 · estat a la PR #1054 (pendent integrar):** ja hi ha guard **runtime** d'aïllament campus/PAY, que rebutja `SIF_ENV=production ` i URL Moodle no canònica abans de carregar el config. El preflight CLI també denega un HMAC UC107 només d'espais. **168/168 proves PHP natives sintètiques PASS, 7 lints i 83/83 contractes CJS V8 estructurals PASS.** No s'han verificat Moodle/WEB/PAY reals, dades vinculades ni desplegament. [Dossier](../documentacio/04-casos-us/UC-106/18-reauditoria-postmerge-2026-10-17.md).

> **UC-106/21 (PR #1054, no fusionada):** afegit el guard runtime de Moodle `CampusPaymentSession::open()`: bloqueja la combinació campus productiu amb PAY DEV/TEST/PRE o viceversa abans de carregar `config.php`, exigeix `SIF_ENV` literal i valida origen/host HTTPS sense àlies. Evita que l'antic `trim(SIF_ENV)` del generador PAY es converteixi en un bypass (`production `). **65/65 test PHP natiu**, conjunt offline 167/167 PASS, UC106 V8 81/81 i UC107 V8 64/64; **no és E2E ni hosting validat**. [Dossier](../documentacio/04-casos-us/UC-106/18-reauditoria-postmerge-2026-10-17.md).

> **UC-106/20 (PR #1054, NO FUSIONADA, 17/10/2026):** el client UC107 de `pagaments-cursos.php` només es carrega amb flag i sesskey vàlid. El preflight `scripts/uc106-runtime-preflight.php` ara valida també el `../config.php` del shell, el seu include `inc/comprovarSessio.php` i la coherència amb `PRISMA_CAMPUS_CONFIG_FILE`; en PROD exigeix `js/general.js` i `js/meus-cursos.js` perquè el site antic els executa, però DEV/PRE no els carrega. **PHP sintètic 58+22+22 PASS** i V8 estructural 75 PASS; cap verificació Moodle/BD/HTTP ni desplegament. [Dossier detallat](../documentacio/04-casos-us/UC-106/18-reauditoria-postmerge-2026-10-17.md).

# Portal de l'alumne · Increment UC-106

> **Tall UC-106 del 17/10/2026 (PR #1054, EN BRANCA — NO desplegat):** `meus-cursos.php` incorpora la navegació HTML autenticada al pagament perquè el JavaScript legacy no sigui imprescindible; el loader denega els scripts antics amb URLs fixes PROD en DEV/PRE/TEST. `pagaments-cursos.php` ja admet la recuperació V2 amb username Moodle diferent del `WEB.USUARI` numèric, després de la integració segura d'UC107 #1053 a main. **Aquests deltes nous no són a main fins a un merge expressament autoritzat.**

> **Preflight privat UC106 (mateixa PR):** `php intranet-alumne/scripts/uc106-runtime-preflight.php` (només CLI, cap HTTP ni escriptura). Comprova entorn, lectura del codi privat, config Moodle, WEB DB declarada, claus i fitxers, i retorna JSON amb `OFFLINE_CONFIG_ONLY`; codi de sortida 0 si coherent o 2 si incomplet. No imprimirà secrets ni consultarà dades alumnes. El test pur `php -n intranet-alumne/tests/uc106_runtime_preflight_test.php` ha passat **52/52** amb PHP 8.4.24 i dades sintètiques. **No autoritza per si mateix cap DDL, vinculació, flag ni desplegament.** [Dossier UC-106/18](../documentacio/04-casos-us/UC-106/18-reauditoria-postmerge-2026-10-17.md).

> **SUPERADA PER aquestes notes, només a la branca #1054:** la suposició dels apartats històrics següents que `meus-cursos.php` no és codi canònic o que `Moodle.username` ha de coincidir amb `WEB.USUARI` per presentar la recuperació V2. El llistat complet legacy en entorns no productius, l'aplicació del DDL de binding, les verificacions humanes i les proves físiques segueixen PENDENTS.


> **UC-106 · Codi d'identitat a main** per PR [#1048](https://github.com/orgmeriemprismacat-del/verifactu/pull/1048), merge `1d8538ad50af6da47e3db4f64a36acf041528d50`. La vinculació aprovada a una matrícula és **imprescindible** per a l'autoservei. La migració, el procediment de verificació dels comptes i l'aplicació en servidor continuen **PENDENTS**; sense taula/vinculació la pantalla denega l'accés, no prova que el compte no tingui cursos. [UC-106/17](../documentacio/04-casos-us/UC-106/17-contracte-vinculacio-moodle-web-2026-10-17.md).



> **Identitat UC-106 (17/10/2026):** el codi del portal consulta `Uc106VerifiedCampusAccess` per `CampusPaymentSession::principal()`, que recull de la sessió real l'**origen HTTPS i l'ID estable Moodle**. Només permet veure o pagar **matrícules vinculades individualment amb estat VERIFIED, prova registrada i instantànies ID/IDPAG/USUARI idèntiques a WEB**. `WEB.USUARI` **no és** el Moodle user ID, i el username tampoc no és una prova d'identitat per si sol. [UC-106/17](../documentacio/04-casos-us/UC-106/17-contracte-vinculacio-moodle-web-2026-10-17.md). La migració de la taula i la revisió humana de comptes estan PENDENTS; cap vinculació real aprovada ni desplegada. Un campus sense la taula/vinculació falla tancat, sense fallback. Secretaria continua amb la seva autorització separada.



## UC-107 · Recuperar una confirmació segura (integrat a main, no activat)

La responsable ha aprovat que els comprovants històrics es recuperin amb **nou enllaç V2 des del portal autenticat o amb ajuda de secretaria**, no descodificant V1. La recuperació la signa **WEB exclusivament amb la clau local params.keyEncriptar**; Moodle i Intranet només disposen de secrets HMAC diferents per canal. La sessió Moodle i el POST sesskey, així com el rol/CSRF de secretaria, són obligatoris. La pantalla pagaments-cursos.php ara prepara una acció «Obtenir confirmació segura» per matrícula individual activa 0/1, fins i tot sense import pendent. ajax/cursos/obtenirUrlConfirmacio.php revalida sessió, titular USUARI exacte, ID original, unicitat IDPAG i scope CURS/TALLER; js/course-confirmation.js redirigeix a PAY només amb fragment V2. La secretaria té el seu controlador independent amb rol/CSRF/auditoria. [Decisió](../00-control/01-governanca/DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03.md) · [Dossier](../documentacio/04-casos-us/UC-107/16-recuperacio-confirmacio-portal-secretaria-2026-10-16.md).

**NO ACTIVAT / NO DESPLEGAT:** nou manifest config/uc107-confirmation-recovery.json; requeriments WEB/PAY de clau V2 protegida, flag OFF, hosts/grants, taula d'auditoria additiva per secretaria encara sense aplicar, navegació del campus real i proves diferides. El secret mestre V2 no es distribueix; cal validar vhosts, credencials HMAC, relació real Moodle/WEB, la DDL i els grants abans del GO. La pàgina meus-cursos.php canònica ja està disponible al main actual i es connecta selectivament a la nova navegació. El codi de pagament UC-106, els seus imports, saldo, tokens i guards no s'han alterat.

> **Estat UC-106 dels dos layouts (16/10/2026):** `meus-cursos.php` ja està promocionat selectivament al codi canònic amb `js/course-payment.js`, recursos del mateix origen i comprovació de sessió llegat preservada; [auditoria i proves UC-106/16](../documentacio/04-casos-us/UC-106/16-dues-pantalles-canoniques-2026-10-16.md). **SUPERADA PER aquest canvi** la frase històrica «no s'han promogut». És una integració de fitxer en el repositori, **no** una aplicació Moodle autònoma, ni cap desplegament, prova de servidor o activació. `meus-cursos.js`, `general.js`, `config.php`, `comprovarSessio.php` i els seus AJAX són dependències existents del hosting no certificades aquí; especialment, les URLs dins del JS llegat encara han de passar el tall d'entorn abans de DEV/PRE. Per a la prova executable: `python3 intranet-alumne/tests/course_payment_canonical_layout_test.py`.



Canal parcial: aquest lot implementa la consulta dels cursos i l'accés al pagament de **CURS individual**. No és la promoció en bloc del campus ni substitueix certificats, aula oberta, dades personals o altres apartats originals.

## Entrades i autenticació

- `pagaments-cursos.php`: pantalla autònoma dels cursos del compte actual, inclosos els acabats encara pendents; no filtra per data de finalització.
- `ajax/cursos/obtenirUrlPagament.php`: GET `idPag`, resposta JSON `{ok,url}`. Revalida sessió actual del campus i titularitat a WEB. Ignora username, DNI, tipusInsc i imports del navegador. No accepta una sessió serialitzada com a prova d'identitat.
- `js/course-payment.js`: client de la pantalla i adaptador per als botons CURS originals `.payInsc` (`pay-IDPAG-I/R`). Resol l'origen PAY des de l'atribut del servidor o, quan falta al portal antic, des de `ajax/cursos/contextPagament.php`, amb sessió actual. Atura només el consumidor antic de CURS; G/P/T i altres tipus conserven els seus handlers.
- El mateix script afegeix «Pagaments dels meus cursos» al contingut del portal quan l'AJAX el carrega; no necessita escriure el menú de BD. L'adaptador de secretaria `../intranet/js/uc106-course-payment-navigation.js` incorpora una acció al modal d'inscripció amb la seva ID actual.

La pàgina original `meus-cursos.php` i el menú complet **no s'han promogut**; el punt d'entrada executable d'aquest increment és `pagaments-cursos.php`. L'adaptació de navegació està implementada, i els dos deltes mínims d'inclusió d'script són `integration/uc106-meus-cursos.patch` i `../intranet/integration/uc106-consulta-alumne.patch`. S'han provat sobre còpies temporals dels blobs revisats. **No s'han aplicat a les pàgines dels canals o del hosting.** Verificar el hash exacte de la pàgina instal·lada abans d'integrar-los; conservar les seves millores si difereix. [Traça del nou increment](../documentacio/04-casos-us/UC-106/08-navegacio-i-edicio-cursos-2026-10-16.md).

El llistat mostra curs, edició i ID de matrícula, i indica «Sense import pendent» quan correspon. No atribueix un cobrament bancari ni una factura a aquest simple saldo acadèmic.

## Configuració externa necessària

- `SIF_ENV`: el mateix entorn que WEB/PAY. No s'ha inventat un campus DEV o PRE; cal acreditar-ne la instància real.
- `PRISMA_CAMPUS_CONFIG_FILE`: camí absolut del `config.php` del campus corresponent, fora del repositori. Ha de proporcionar la sessió Moodle actual, `$USER`, `$CFG`, `isloggedin()` i `isguestuser()`.
- `PRISMA_CAMPUS_EXPECTED_ORIGIN`: origen HTTPS exacte, sense camí ni barra final; ha de coincidir amb `$CFG->wwwroot` i el host de la petició.
- `PRISMA_COURSE_ACCESS_CODE_ROOT`: directori privat amb les dependències canòniques declarades a `config/uc106-channel-module.json`, inclòs `PrismaWebLayout.php` per als includes del codi reubicat. No cal copiar la WEB completa al campus. La còpia privada ha de ser localment llegible pel PHP del campus, fora del seu DocumentRoot; la seva configuració de BD pot apuntar al servidor WEB del mateix entorn.
- `WEB_DB_HOST`, `WEB_DB_NAME`, `WEB_DB_USER`, `WEB_DB_PASSWORD`, `WEB_DB_PORT`: credencial de lectura WEB del mateix entorn. El codi només executa SELECT; verificar els grants reals separadament. PHP amb mysqli, ctype i hash/HMAC.
- `UC014_COURSE_CHECKOUT_HMAC_SECRET`: secret existent del token de CURS, compartit de forma privada amb PAY; mínim 32 caràcters. No es copia cap secret al repositori ni se'n genera un d'operatiu.

Sense configuració/dependències coherents es retorna 503 genèric. No s'han configurat valors ni activat flags.

### Compatibilitat de la titulació UC111 amb el layout WEB privat (30/10/2026)

`titulacio-docent-novell.php` i `ajax/cursos/enviarTitulacioNovell.php` reutilitzen
`PrismaWebLayout` per resoldre els mateixos fitxers lògics del component privat,
tant sota `app/` com en la projecció privada plana. Cada helper i classe es
valida amb `realpath`; un fitxer que resolgui dins del portal, dins del
`DOCUMENT_ROOT` efectiu o fora del component privat es rebutja abans d'obrir
Moodle o la BD. En la petició AJAX, `PrismaPayUrls` es carrega abans de
`CampusPaymentSession::principal()`, també en un procés PHP nou.

El mínim UC111 privat és `PrismaWebLayout.php`, `CourseCheckoutToken.php` i
`inc/{ExistingCoursePaymentAccess,Uc106VerifiedCampusAccess,PrismaPayUrls,
WebDatabaseConfig,Uc111PortalEvidencePrivateClient,Uc111PortalEvidenceSignedProtocol}.php`.
És un component petit amb els bytes canònics; no una segona WEB ni un segon router.
El paquet WEB públic exclou expressament `CourseCheckoutToken.php`; per tant,
el seu arbre generat **no** acredita aquest component privat del campus. La
projecció PAY privada ja conté aquests fitxers, però no se n'ordena cap còpia o
reinstal·lació al hosting. Les proves de layout canònic fan servir les fonts
privades revisades, i no demostren un desplegament efectiu del component.

La ruta instal·lada del portal conserva el prefix de navegació existent
`/intranet-alumnes/`; el nom de carpeta Git continua sent `intranet-alumne/`.
WEB només ofereix l'enllaç `titulacio-docent-novell.php` quan el flag UC111 ja
està habilitat i l'origen de campus configurat és coherent amb l'entorn. Sense
aquesta configuració es mostra la instrucció de contactar amb Secretaria,
sense enviar el navegador de DEV/PRE al campus de producció.

Les portes operatives de campus, WEB i PAY continuen OFF per defecte. La retirada
de l'upload públic legacy no activa custòdia, elegibilitat, notificacions o drets.

## Contracte de pagament

USUARI ve exclusivament de l'usuari autenticat del campus. El nom d'usuari es compara amb USUARI sense convertir-lo a float; si les dades no acrediten la correspondència exacta, no hi ha fallback cap a DNI, correu o una altra matrícula.

**Esquema d'origen:** els dos DDL WEB versionats declaren `inscripcions.usuari INT`; el writer ordinari en deriva el valor dels dígits del document. Aquesta implementació no presumeix que un `username` alfanumèric tingui correspondència amb aquest enter i no el converteix automàticament. La consulta MySQL podria fer coerció implícita, però el resultat es filtra per identitat literal. El tipus físic i els comptes de prova s'han de contrastar a DEV/PRE amb els quatre SELECT de [UC-106/12](../documentacio/04-casos-us/UC-106/12-contracte-usuari-moodle-web-2026-10-16.md) abans d'habilitar la via. No es fa cap lectura de dades reals ni canvi d'esquema en aquest lot.

Només s'emet accés per una matrícula individual activa 0/1/M amb deute positiu, IDPAG únic en tots els estats i afiliació USOC validada si correspon. G/P/T no passen per aquesta entrada: resten als fronts dels seus productes, sense aplicar-los indegudament la unicitat individual.

Es reutilitza `CourseCheckoutToken` amb la seva signatura, ID d'inscripció i TTL preexistent de 30 minuts. L'enllaç és `https://pay-ENTORN.prisma.cat/pagament/#v1.…`; el fragment es consumeix pel mecanisme privat existent de PAY. Per regenerar-lo, cal tornar a validar sessió i matrícula. La matrícula no caduca ni es recrea. No es crea DS_ORDER, intenció, cobrament, factura, notificació o escriptura fiscal.

**Dependència obligatòria #1004:** selector PAY amb suport d'aquest token, publicat al mateix front propietari. Sense aquest consumidor integrat, el nou enllaç no s'ha de posar en servei. #998 conté els productors; #990, els writers/rebuts/journal. [Dossier UC-106](../documentacio/04-casos-us/UC-106/07-acces-portal-secretaria-2026-10-16.md).

## Proves locals

```sh
php -n intranet-alumne/tests/course_payment_portal_test.php
php -n intranet-alumne/tests/course_payment_owner_type_pure_test.php
php intranet-alumne/tests/course_payment_runtime_test.php
php intranet-alumne/tests/course_payment_secretary_runtime_test.php
python3 intranet-alumne/tests/course_payment_sql_test.py
node intranet-alumne/tests/course_payment_browser_test.cjs
node intranet-alumne/tests/course_payment_navigation_test.cjs
python3 intranet-alumne/tests/course_payment_integration_patch_test.py
```

S'executen classes, AJAX, pàgina i JavaScript reals, amb adaptadors d'identitat/DB/DOM on s'indica. El runner de runtime carrega ctype explícitament amb `php -n`. La prova SQL usa SQLite sintètic, no MySQL. Autenticació real, dades, HTTP/navegador, SMTP, Redsys i E2E continuen ajornats fins al final. Sense merge, FTP, desplegament o migracions.
