> **Actualització de layout WEB-DEV · PR #1439 (30/10/2026):** les instruccions
> antigues de copiar WEB directament a `htdocs/` queden **SUPERADES** per la
> [migració física public/app/vendor](WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30.md). El builder FTP canònic
> selecciona `htdocs/public/` com a DocumentRoot WEB; les fonts reals viuen a
> `web/public/`, `web/app/` i `web/vendor/`. El checkout PAY privat conserva el seu
> contracte. SIF ja està instal·lat: no se'n demana reinstal·lació ni nova pujada.
> La validació local de codi no resol els recursos absents de #688 ni acredita
> hosting/E2E; els recomptes i pendents datats següents són històrics.

> **DEPENDÈNCIES DE DESCÀRREGA SEGURA POSTMERGE (18/10/2026):** el manifest `sif/config/pay-domain-deployment.json` a `main` té **964 entrades SIF** després de [#1177](https://github.com/orgmeriemprismacat-del/verifactu/pull/1177), que afegeix únicament `src/Service/DocumentDownloadId.php` a les 963 anteriors. L'endpoint `public/api/documents/download.php` ja declarat fa **POST signat HMAC**, límit de 128 KiB abans de config/SQL, ID decimal canònic i política `FULL` amb `READY|ARCHIVED` abans de llegir bytes; `PrivateDocumentStore` comprova hash i symlinks. `webFiles=124` i `webRuntimeFiles=676` de #1166 es conserven sense noves col·lisions. Aquesta incorporació **NO ÉS PROVA de paquet produït**: abans de `--require-complete`/transferència real s'han d'executar els tests Node/PHP, inspector de fonts, ACL/HMAC al hosting, MySQL, custòdia i QR del PDF final quan es reprengui la verificació; **NO-GO de deploy/FTP/activació** fins a autorització específica. IDOtro OFF, 7 HTTP 503 UC069, cap DDL/secrets/flags. [Traça UC078/13](../04-casos-us/UC-078/13-integracio-descarrega-segura-2026-10-18.md).

> **RELEASE UC-087/128 · ESTAT POSTMERGE (18/10/2026):** `main` incorpora el codi WEB/PAY CURS/GRUP/REGAL per #1160 (`f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc`) i el manifest PAY selectiu de #976 per #1166 (`59ca8400f481ed4ab81b63da7b35fc209583ff14`). Les quatre classes `inc/FiscalRecipientIdentification.php` i `inc/uc087/{AeatRecipientCountryCatalog,FiscalRecipientIdentificationBoundary,SifException}.php` són a `webRuntimeFiles` i a l'inventari de dependències; el generador les copia tant a WEB-DEV com al checkout privat PAY. **No afegir-les també a `webFiles`**, perquè duplicaria el destí; `inc/PrismaPayUrls.php` s'ha deduplicat, mantenint el lliurament des de `webFiles`. La integració no equival a `--require-complete` executat, paquet validat, hosting verificat, migració, ni desplegament. Abans de publicar cal passar els guards de manifest, inspecció de fonts, parser PHP, preflight i les proves d'entorn quan la responsable les reprengui; fins aleshores **NO-GO d'activació/FTP, IDOtro OFF, 7 HTTP 503 UC069**, sense canviar flags.

# Release de codi WEB/PAY DEV — circuit principal

## Continuació de consolidació — 14/10/2026

**Correcció de CF-05 en branca #860; no certifica la release completa.** S'han
retirat sis marcadors de dos blocs de conflicte, conservant el text dels dos
costats. Les afirmacions de més avall («actual», «ara», recomptes, proves i
pendents) descriuen els seus snapshots del 12/10, no l'estat global del 14/10.
No restaurar fonts antigues, reobrir migracions històriques ni inferir
absències actuals a partir d'aquests recomptes.

El generador existent comprova la guia abans de crear el paquet: rebutja guia
absent, buida, no UTF-8, fora del repositori o amb marcadors de conflicte.
Copia els mateixos bytes comprovats i registra font, destí i SHA-256 a
`manifest.json.releaseGuide`, separat de la llista de fonts de codi.
També força `code_dependencies_complete=false` si qualsevol inspector acaba
amb error o senyal, encara que hagi escrit un JSON que indiqui `true`.
`codeDependenciesComplete` també exigeix que no falti cap dependència
obligatòria. No s'han relaxat els controls d'includes, frontend, secrets o entorn.

Regressió local independent, amb el generador real i fixtures sintètiques
(sense MySQL, xarxa, SMTP, Redsys ni AEAT):

```sh
node web/tests/pay_domain_release_safety_test.cjs
```

Aquesta prova no és una construcció ni una qualificació del paquet P1 complet.
La validació global sobre el checkout íntegre i la validació d'entorn continuen
separades. Evidències i límits de la continuació a
[`carpetes-finals-2026-10-14/continuacio.md`](../05-proves-i-evidencies/carpetes-finals-2026-10-14/continuacio.md).

## Antecedents del 12/10/2026 preservats

## Estat de la còpia local revisada el 12/10/2026

S'han resolt els conflictes de merge del generador de release, de les quatre
classes PHPMailer i de la seva llicència. El generador conserva la indicació
`sourceWorkingTreeModified` per identificar paquets construïts amb canvis locals.
La prova de release exigeix que el preflight del paquet superi el control
independent de scripts frontend i conserva el rebuig de dependències alterades,
absents i callbacks d'un altre entorn.
L'inspector de JavaScript usa tokens amb trams possessius per poder analitzar
bundles minificats grans sense esgotar el backtracking de PCRE. El bundle
`mostrarInscripcionsDescomptesUsoc.min.js`, sense consumidor PHP a la release i
amb tres AJAX de prova absents, queda fora del manifest del circuit principal;
el fitxer font es conserva. No s'han creat handlers de prova ni activat aquest
flux. La prova del checkout reflecteix el tall canònic ja integrat: durant el
drenatge es bloqueja, després usa la intenció SIF i només el mode legacy crea
una ordre local.

Les seccions datades següents són evidència històrica dels snapshots indicats:
els seus estats de paquet executat, frontend i recomptes no certifiquen la còpia
local actual. La cobertura de WWW completa continua pendent (29 destins PHP
absents); el paquet del circuit principal no autoritza substituir tota la WEB.
MySQL, Redsys sandbox, transferència fins a factura/PDF i hosting requereixen
evidència separada. No s'ha desplegat ni activat cap servei amb aquesta correcció.

Traça: `DEC-REL-REPAIR-2026-10-12-01` al registre de decisions.
**ESTAT VIGENT (12/10/2026): PREPARACIÓ DE FONTS, NO DESPLEGAMENT.** El manifest
SIF de la branca de reparació FTP incorpora les fonts de runtime que estaven
absents del llistat de main, i el generador rebutja nous PHP/SQL SIF no
declarats. La guia conté seccions històriques amb recomptes d'altres snapshots.
El recompte que autoritza una transferència ha de provenir del paquet REAL,
generat i verificat sobre el mateix SHA. No hi ha proves FTP, PHP/MySQL,
Redsys o E2E real executades amb aquesta correcció.

**Advertiment actual (12/10/2026):** aquesta fitxa combina evidència històrica amb revalidacions posteriors i no acredita una release FTP desplegada. El generador de l'overlay s'ha corregit en branca, però cal reconstruir i verificar tot el paquet, les dependències i les migracions abans de transferir-lo. Les passes UC-014 per FTPS i navegador són a `documentacio/04-casos-us/UC-014/09-verificacio-e2e-checkout-pay-2026-10-12.md`.

**Integració local al projecte oficial:** el codi de la release s'ha reconciliat
a `verifactu/web/` i `verifactu/sif/` sobre main `0f689afab`. El nucli fiscal
més recent es conserva i el manifest de desplegament inclou 67 migracions.
Els números i baselines següents descriuen la revisió històrica de la branca;
els resultats de la integració actual són a
[l'evidència oficial](../05-proves-i-evidencies/INTEGRACIO-WEB-PAY-OFICIAL-2026-10-12.json).

Decisió: **DEC-REL-WEBPAY-2026-10-12-01**, registrada a
[`registre-decisions.md`](../../00-control/01-governanca/registre-decisions.md).
Baseline: `main@5dd50b55f2926b7142ef2780cd04bfedf3c3749b`.

## Abast i fonts

`web/` conté el codi del catàleg de cursos, la inscripció i les dependències dels
handlers PAY. `sif/` conserva el nucli fiscal de main. El manifest
[`pay-domain-deployment.json`](../../sif/config/pay-domain-deployment.json)
enumera cada fitxer que es transfereix. Els fitxers de `codi-drive/` i `original/`
s'han contrastat i traspassat selectivament a `web/`; aquestes referències no
s'han modificat i el generador no les llegeix com a fonts de desplegament.

El paquet inclou el nucli SIF, API, workers, recursos, biblioteques i migracions
versionades, més el runtime privat de checkout i els fitxers WEB. Les migracions
**no s'executen en construir el paquet**. `sif_dev` ja té estructura: no aplicar
un bootstrap ni reexecutar migracions sense inspeccionar el ledger de l'entorn.
La carpeta `intranet/` continua amb el seu lliurament independent.

Les dependències protegides de pagament, tokens i templates es conserven
literalment; `release_protected_dependencies_test.cjs` contrasta 14 fitxers amb
la referència de main. Els callbacks existents, serveis d'emissió, cobrament,
assignació, fraccionament i rectificació no tenen canvis en aquesta PR.

## Correccions de dependències

- Classes, templates i AJAX necessaris recuperats amb origen i hashes a
  [`web-pay-dependency-inventory.json`](../../sif/config/web-pay-dependency-inventory.json).
- Connexions `ConnexioBBDD` i `ConnexioBBDDSTMT` amb configuració explícita,
  port i charset `utf8mb4`; cap fitxer antic de credencials al paquet.
- PHPMailer 7.1.1, [font oficial](https://github.com/PHPMailer/PHPMailer/releases/tag/v7.1.1),
  amb pont per als noms globals utilitzats pels wrappers existents. Fonts i
  llicència a `web/vendor/phpmailer/`. El `__autoload` PHP 5 de la referència
  no és compatible amb PHP 8.
- Dompdf 3.1.0 i les seves dependències/llicències recuperades del paquet
  versionat `original/web/regal/dompdf/`. S'utilitza per al document de regal
  existent; els serveis de PDF fiscal SIF no canvien.
- Importador Composer de Dompdf ancorat al SHA-256 del loader i de tots els
  seus fitxers; una alteració deixa el gate de dependències dinàmiques pendent.
- Recursos i AJAX de les vistes WEB recuperades usen el WEB del mateix entorn.
  S'han recuperat CSS i JS referenciats disponibles al repositori.
- `Info`/`InfoPack` usen la classe real `LlistatCursos`, amb la interfície
  esperada; `LlistatCursosProva` no existeix a la referència.
- El connector Carnet Jove evita traspassar credencials incrustades. Queda
  desactivat per defecte; activar-lo exigeix configuració HTTPS i extensió SOAP.
  Les credencials històriques exposades al repositori s'han de revisar/rotar.

## Construcció i verificació

Requisits locals: Node i PHP 8 amb les extensions documentades del projecte.
WEB necessita `mysqli`, `openssl`, `mbstring`, `dom`, `iconv` i les extensions
estàndard de hash/JSON/ctype/filter. SIF necessita també `pdo_mysql` i les
extensions dels seus preflights. No cal executar Composer: les biblioteques
de la release estan incloses i versionades.
Establir `PHP_BINARY` amb el camí del PHP CLI si no està al PATH. Des de l'arrel:

```text
node sif/scripts/build-pay-dev-overlay.cjs .codex-temp/web-pay-dev-release --require-complete
php sif/scripts/inspect-web-pay-release.php web
php sif/scripts/inspect-sif-code-release.php sif
php web/tests/release_dependency_runtime_test.php
node web/tests/release_protected_dependencies_test.cjs
node web/tests/pay_domain_release_test.cjs
```

El nom històric del generador es manté per compatibilitat. Cal un destí nou.
Amb `--require-complete`, una dependència absent o sintaxi PHP invàlida retorna
exit 1. `dependency-report.json` i `sif-code-report.json` detallen el resultat.
`manifest.json` relaciona les fonts i destinacions amb SHA-256.

`private/checkout-release/release-manifest.json` permet al preflight rebutjar
classes substituïdes per stubs, fitxers alterats o fitxers inesperats. No
substitueix la revisió de codi, la comprovació de signatures o proves E2E.
La prova executa **el preflight empaquetat**, sense dependre del checkout origen.

## Evidència local del 12/10/2026

[Resultats reproduïbles](../05-proves-i-evidencies/RELEASE-WEB-PAY-DEV-LOCAL-2026-10-12.json):
PHP 8.4.26, Node 16.16.0. `php -l`: **1.051 fitxers / 0 errors**;
sintaxi JS: **38 fitxers / 0 errors**; suite PAY sense BD: **46 PASS / 0 FAIL**;
transport HTTP: **39 renderitzats** DEV/PRE/PROD; frontend UC-108: **11/11**;
14 dependències protegides idèntiques a la referència. MIME i PDF reals
preparats localment, sense enviaments, connexions BD ni peticions externes.
La prova de release verifica **2.021 hashes** i els casos negatius de
dependències/tampering/origen incorrecte. MySQL, Apache, CI i hosting no es
consideren validats per aquests resultats.

## Destinacions i configuració pendent

| Contingut | Destinació DEV |
| --- | --- |
| `web-dev/htdocs/` | DocumentRoot WEB-DEV |
| `pay-dev/htdocs/public/` | DocumentRoot PAY-DEV `htdocs/public/` |
| `pay-dev/htdocs/src`, `config`, `scripts`, `resources`, `vendor`, `database/migrations` | Fora de `public/`, mantenint l'estructura SIF |
| `pay-dev/htdocs/private/checkout-release/` | Runtime privat PAY |
| `configuration/` | Plantilles per consultar i integrar; no substituir secrets existents |

Als processos PHP de WEB-DEV i PAY-DEV: `SIF_ENV=development` i
`WEB_DB_NAME=web_dev`, `WEB_DB_HOST`, `WEB_DB_USER`, `WEB_DB_PASSWORD`,
`WEB_DB_PORT` opcional (3306). La connexió es configura sense obrir BD al
constructor. DEV rebutja noms de BD productius. PRE usa `web_pre`.
Els tests locals només accepten fixtures `sif_legacy_test*` sobre loopback.

La càrrega privada SIF importa `SIF_*`; **no importa `WEB_*` ni `REDSYS_*`**.
Cal configurar-les al procés PHP també a PAY, que llegeix les dades de negoci
WEB. La BD fiscal usa `SIF_DB_DSN` i els secrets privats SIF existents.
No s'ha verificat connexió física, grants ni correspondència amb l'esquema DEV.
SMTP, destinataris de proves, sandbox Redsys i workers s'han de configurar i
provar al servidor abans de permetre una compra.

## Límits i gates conservats

`readyToActivate=false` i `production_authorized=false` es mantenen sempre.
El preflight encara rebutja els scripts externs dels handlers de main
(tracking/Kit antic); les decisions i verificacions de frontend són una tasca
independent. No es relaxa aquest gate per haver completat els fitxers.

UC-108: els handlers d'alta/duplicat tastet de la referència estan incomplets
i no superen el parseig PHP. Es publiquen punts 503 explícits, sense BD, correu
o alta fictícia, fins al lliurament del backend UC-108. No activar el formulari.
`pagina_tallers.php`, imatges/favicon i altres mòduls/campus fora del circuit
principal no disposen d'una release completa verificada en aquest paquet.

Resten servidor/DNS/TLS/FTPS, Apache, BD i dades sintètiques, SMTP, Redsys,
PDF fiscal/QR, cua fiscal i AEAT TEST. L'evidència local és de dependències i
transport; no acredita E2E del curs ni autoritza merge fiscal o desplegament.

## Revalidació contra el main posterior (12/10/2026) — NO-GO

**Aquesta evidència local és d'un snapshot anterior i NO és una autorització
per publicar el paquet actual.** En una comparació posterior s'ha observat:
`main=0f689afabf7056605f08e4741cbc9f880f8f0b70`,
`PR #661=b72e03780b6f0f4e7d061d5c7fce443f3f53e4bd`;
103 commits de main no incorporats en aquesta branca. Aquest resultat
descriu l'estat consultat, no fixa main per al desplegament futur.

El manifest congelat de #661 no conté dues migracions disponibles a main:
`2026_10_08_000001_add_aeat_attempt_release_id.sql` i
`2026_10_12_000005_shared_receipt_fund_ownership.sql`.
Tampoc no inclou 13 serveis SIF afegits després del baseline, entre els quals
`SharedReceiptDistributionCoordinator`,
`PaymentFundAttributionIntegrityGuard`,
`SharedInstallmentFiscalLineBuilder` i
`ConfirmedInvoicePaymentBalanceReader`; veure l'[auditoria de la PR](https://github.com/orgmeriemprismacat-del/verifactu/pull/661#issuecomment-6115640828)
per a la llista íntegra. El `FiscalQueueProcessor.php` de main ja no coincideix
literalment amb el de la branca. Tot i que alguns endpoints Redsys mostrejats
sí coincidien, no es pot donar per vigent el conjunt fiscal.

**Acció necessària abans de generar cap paquet FTP final:**
reconciliar #661 sobre una release revisada de main amb SHA fix,
preservar el WEB auditat, actualitzar tots els manifestos SIF i reconstruir de
zero el paquet amb `--require-complete`. Repetir tots els checks i els E2E
sobre l'artefacte final; els resultats antics no es transfereixen de versió.
No ejecutar SQL automàticament ni barrejar el codi fiscal antic de #661 amb
les migracions noves de main.

La configuració física PAY-DEV esperada continua sent
`/furanet/sites/pay-dev.prisma.cat/web/htdocs/public` com a DocumentRoot;
el runtime WEB PAY a `htdocs/private/checkout-release/` i la custòdia/INI
privats fora de `public/`. **La destinació WEB-DEV, permisos efectius,
connexions `web_dev`/`sif_dev`, FTPS verificat i E2E continuen pendents de
validació al hosting.** El runbook de separació documenta un problema de
certificat FTPS que s'ha de resoldre abans de transferir res. Mantenir
`readyToActivate=false`, sense desplegament, activació ni fusió de la release
antiga.


## Reconciliació executada sobre main actual (12/10/2026)

La secció anterior «Revalidació contra el main posterior» descriu un bloqueig
**ja resolt al nivell de fonts Git**, no un bloqueig vigent de sincronització:
la branca #661 ha rebut un commit de dos pares
`4239b0af5211407ab29d03867597de2768d1d1f2` que incorpora
`main@9b85019faa4f7f37d3b696c8911ec5189791eb9c`.
GitHub Compare va confirmar **0 commits behind** respecte d'aquest snapshot.
El subtree de `web/` de la PR era compatible perquè el WEB de main no
havia canviat des del baseline original. El runtime fiscal, els workers i
els endpoints SIF provenen de main, amb només les adaptacions de release
de #661 superposades. No s'ha forçat cap ref.

El manifest SIF ara conté **699 fitxers** i inclou les 2 migracions,
1 repositori i 13 serveis que faltaven. El generador defineix **2.037
còpies** al paquet final. La comprovació d'arbres Git va constatar:
- cap fitxer referenciat absent del manifest;
- cap PHP sota `sif/src/` ni SQL versionat de `sif/database/migrations/`
  del main comparat sense incloure;
- cap duplicat entre `webFiles` i `webRuntimeFiles`;
- 14 dependències WEB protegides literalment idèntiques a
  `codi-drive/web-actual/` pel seu blob Git.

**Això és una verificació estàtica de codi, NO una prova del paquet generat.**
Evidència precisa: [registre de reconciliació](../05-proves-i-evidencies/RELEASE-WEB-PAY-DEV-RECONCILIACIO-2026-10-12.json).
L'evidència original de **2.021 hashes** només aplica al snapshot antic i no
pot utilitzar-se per certificar els 2.037 fitxers nous.

El workflow PAY es va iniciar després de la reconciliació, però va fallar
amb **0 passos registrats i sense logs descarregables**. Per tant,
`php -l`, Node, la construcció real `--require-complete`, els hashes
SHA-256 de l'artefacte nou, les proves MySQL/Apache i els E2E segueixen
**PENDENTS**. No adjudicar-ho a un error de codi sense logs.

### Com generar el paquet reconstruït (encara NO executat)

Des d'una còpia local neta de la branca #661 reconciliada, amb Node i PHP,
a l'arrel del repositori:

```sh
node sif/scripts/build-pay-dev-overlay.cjs .codex-temp/web-pay-dev-release-reconciled --require-complete
node web/tests/release_protected_dependencies_test.cjs
node web/tests/pay_domain_release_test.cjs
php web/tests/release_dependency_runtime_test.php
php sif/scripts/inspect-web-pay-release.php web
php sif/scripts/inspect-sif-code-release.php sif
```

Si el destí ja existeix cal utilitzar-ne un altre de buit;
el generador rebutja sobreescriptures. Revisar `manifest.json`,
`dependency-report.json` i `sif-code-report.json` i exigir
`codeDependenciesComplete=true`, 0 fonts absents i 2.037 destinacions
amb SHA-256 verificat **sobre els bytes copiats**, no sobre la proposta.

**Abans de qualsevol FTPS real**, validar el certificat TLS de l'endpoint
Comvive, `htdocs/public/` com a DocumentRoot exclusiu de PAY-DEV, les
carpetes privades germanes, el DocumentRoot real de WEB-DEV i els permisos.
No publicar l'arrel `htdocs/` com a webroot. Comprovar el ledger de
`sif_schema_migration` i els secrets existents; no copiar-los ni
sobreescriure'ls. E2E amb dades sintètiques i flags de pagament desactivats
fins a validació expressa del cutover.

**ESTAT: branca reconciliada / paquet executat NO / desplegament NO /
PRE-PROD NO-GO / readyToActivate=false.**


## Cobertura completa de rutes WWW: gate independent (12/10/2026)

Després del merge [#661](https://github.com/orgmeriemprismacat-del/verifactu/pull/661)
a main (`dc395c3f9d6062ce7cb22f2b92643c888c2454e3`), l'auditoria estàtica
de `web/.htaccess` ha identificat **55 destins PHP diferents**, amb
**26 presents a `web/` i 29 absents**. Dels 29 absents, 27 disposen de
font a `codi-drive/web-actual/` o `original/web/` i 2
(`pagina_autor.php`, `pagina_tallers.php`) no tenen font en aquestes
referències. [Incidència #688](https://github.com/orgmeriemprismacat-del/verifactu/issues/688).

Aquest és un **gate diferent** de la integritat de les 2.037 còpies
previstes a la #661: que tots els fitxers inventariats hi siguin
**no significa** que la web sencera estigui publicada.

Preflight estàtic sense xarxa ni BD:

```sh
node web/tests/web_release_route_coverage.cjs
node web/tests/web_release_route_coverage_test.cjs
node web/tests/web_release_route_coverage.cjs --require-all-php-rewrite-targets
```

La tercera ordre retorna **exit 1** mentre falti alguna pàgina PHP
de les rutes de `web/.htaccess`, i només ha de ser obligatòria
per a una release de **WWW sencera**. La primera informa sense bloquejar
la release limitada al circuit principal i la segona comprova el parser
amb fixtures sintètiques. Fins i tot amb exit 0, cal inventariar
AJAX dinàmic, CSS, imatges, fonts/favicon, servidor, permisos, dades i E2E.

No s'han recuperat ni activat automàticament handlers legacy.
**NO-GO** de substitució completa de WWW i de desplegament FTP
fins que es resolgui #688 i els gates físics, fiscal i funcional.

