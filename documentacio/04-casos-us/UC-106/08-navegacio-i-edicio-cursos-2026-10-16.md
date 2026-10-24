# UC-106 · Navegació dels canals i edició dels cursos

**Tall revisat:** main `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; #998 `15ecf72694cdd65d541381e727df53eb69111dd0`; #1004 `8bf15928394acfdef8e2aa20526dcec0435b40a8`; #996 `6d3940b0d21d2483691e1afb1ff51d27ab3b29cd`. Cap d'aquests nous deltes és integrat a main.

Regla vigent: [RAT-UC106-TRES-VIES-2026-10-16-01](05-tres-vies-acces-pagament-2026-10-16.md), DEC-UC106-2026-10-16-01 i UC-115 PAUSADA. No es crea una nova regla de negoci, TTL, baixa ni autorització fiscal.

**SUPERADA PARCIALMENT PER aquest increment** la manca d'adaptador de navegació indicada al dossier 07. L'adaptador i els dos deltes d'inclusió estan implementats i provats localment; la seva aplicació als HTML dels canals i la validació al hosting **continuen pendents**. Es conserva l'històric.

## Recorregut del portal

La ruta original és `/alumnes/meus-cursos/` (IntranetAlumne, selector de pàgina), amb `meus-cursos.php` com a font HTML. El menú es construeix consultant apartats de BD. Aquest increment afegeix el link dins del contingut de la pàgina, quan el seu AJAX l'ha carregat; no necessita una escriptura al menú.

`js/course-payment.js` observa el contenidor original i incorpora «Pagaments dels meus cursos» cap al panell ja consolidat `pagaments-cursos.php`. Detecta els botons originals CURS `pay-IDPAG-I/R`, sense convertir IDs a Number. Atura aquell click abans del handler antic; els botons G/P/T i tipus desconeguts conserven els seus handlers diferenciats. No s'ha de presentar aquesta preservació com a auditoria dels altres productes.

El HTML nou ja aporta l'origen PAY. El HTML històric no té aquest atribut: ara el client consulta `ajax/cursos/contextPagament.php`, que revalida sessió actual de campus/host/origen i retorna només l'origen PAY de SIF_ENV, sense identitat ni token ni consulta WEB. Error de sessió/configuració/origen: no es demana l'enllaç i no hi ha fallback al consumidor antic de CURS. Reintent manual torna a consultar un context fallit; tenir l'origen en memòria no substitueix la validació de titularitat de l'endpoint final.

Després es conserva el recorregut del dossier 07: sessió campus actual → USUARI del servidor → SELECT vigent → token de la mateixa matrícula → fragment/intercanvi privat PAY → selector i checkout. L'aportació nova no crea cap alta, import, correu, intenció o factura.

## Recorregut de secretaria

`intranet/js/uc106-course-payment-navigation.js` incorpora una acció al modal existent `#modalConsultaInformacio`. Llegeix `#id-insc`, que l'original genera com un div de text; també admet input. En canviar la inscripció visible actualitza la destinació; amb ID absent/malformada elimina l'acció per no mantenir la referència anterior.

Destí: `enllac-pagament-curs.php?idInsc=…`. El navegador només tria un ID candidat; la pàgina reautentica i comprova el permís actual de `/alumnes/mostrar-alumne/`, després rellegeix matrícula, deute i IDPAG. L'adaptador no envia mail ni reutilitza dades econòmiques del modal. Les accions existents del modal, incloses les d'altres productes, no es reimplementen ni s'eliminen.

## Deltes mínims per als HTML encara no promoguts

| Destí | Base revalidada | Delta |
| --- | --- | --- |
| intranet-alumne/meus-cursos.php | original i codi-drive, blob `f409d45f582c9b51a36d82caff2bc9448054084a`, idèntics | `intranet-alumne/integration/uc106-meus-cursos.patch`: una etiqueta script local |
| intranet/alumnes-mostrar-alumne.php | codi-drive, blob `83d6165b3e0fb243e475cbf5663b0dd6cc316e69` | `intranet/integration/uc106-consulta-alumne.patch`: una etiqueta script local |

L'original de secretaria és `dd97d9047081f26ce9765fc7250a6a9ff6b92b4b`; el codi-drive incorpora CSRF i clients condicionats de lifecycle. S'ha usat la base millorada per conservar-los, no s'ha restaurat l'HTML antic.

**Classificació:** adaptadors/context nous i mòdul existent **ADAPTATS/CONSOLIDATS EN BRANCA**; deltes HTML **PREPARATS, PENDENTS D'APLICAR al canal**. No es promouen en bloc les pàgines completes ni les seves altres dependències. Intranet.php continua compartit amb fronts com #999; cap canvi competidor del monòlit. El test comprova que aplicar el delta només afegeix una línia i conserva tots els bytes anteriors; un segon apply no supera el check. Contrastar sempre el hash actual abans d'una integració real, especialment si el fitxer instal·lat difereix.

Els deltes es proven **en còpies temporals**. No s'han aplicat a original/, codi-drive/, pàgines canòniques o hosting. La inclusió concreta dels adaptadors forma part del paquet d'integració a revisar, sense autorització de desplegament.

## Informació i recuperació del llistat

El lector únic `web/inc/ExistingCoursePaymentAccess.php` retorna també ANY/MES de la matrícula. La pantalla mostra curs, edició i ID, per distingir dues edicions del mateix curs. Els imports acadèmics exactes determinen una etiqueta de presentació:
- saldo pendent positiu: es pot demanar l'accés si supera també estat/tipologia/validació;
- import satisfet, excedit o curs sense import: «Sense import pendent»;
- dades econòmiques incompletes o invàlides: revisió/secretaria.

Aquesta etiqueta no certifica un settlement bancari ni cobertura fiscal. Les lectures i la regeneració continuen sense escriure. IDs superiors al límit exacte de JavaScript es conserven com a cadenes, verificats fins al token PHP.

## Proves executades

PHP 8.3.6 / Node v24 / Python 3.12; **9 runners PASS**, amb adaptadors/simulacions declarats:

| Prova | PASS | Límit |
| --- | ---: | --- |
| Nucli, sessió, titularitat, edició, saldo i precisió ID | 74 | Classes reals + mysqli sintètic |
| AJAX/context i pantalla reals | 24 | Campus/DB sintètics; context sense consultes WEB |
| Entrada de secretaria | 6 | Autorització/DB dobles; no sessió real |
| SQL de producció | 26 | SQLite sintètic, no MySQL |
| Client de pagament i privacitat PAY | 52 | DOM VM, inclou preservació G/P/T |
| Dos adaptadors de navegació | 32 | DOM/fetch sintètics, no navegador |
| Deltes HTML | 15 | Git apply/lint en còpies exactes temporals; CSRF i flags preservats |
| Selector PAY coordinat | 18 | Selector real amb DB/renderers dobles |
| Regressió USOC actual | 15 | Token actual de #1004 amb adaptadors |

Hi ha escenaris repetits entre runners; no sumar com a casos independents. Sintaxi: **12 PHP**, **4 JS**, **2 compilacions Python PASS**. [Evidència d'aquest increment](../../05-proves-i-evidencies/UC-106/2026-10-16-navigation-no-db.json). Els PASS anteriors es conserven als seus SHA i no es reetiqueten com a proves d'entorn.

**FAIL funcional encara pendent de #996:** AP reclassificat després d'USOC denegat, TIPUS_DESC=1/VALID_DESC=2. El guard WEB i el guard SIF d'aquell tall continuen exigint 1; reproducció i blobs al dossier 07. La correcció necessita la prova immutable de l'oferta i no es duplica aquí.

**NO EXECUTAT:** autenticació/rols reals, MySQL, transport HTTP, navegador, SMTP, Redsys, E2E i hosting. Es respecta l'ajornament fins al final del desenvolupament i no es repeteixen els runners UC107 diferits. No es declara CI verd.

## Estat final del lot

Codi d'adaptació i presentació **IMPLEMENTAT EN BRANCA**; deltes dels layouts **PREPARATS**. **UC-106 global PARCIAL:** aplicar/reconciliar els deltes als layouts del canal, integrar dependències #990/#1004/#983/#998 i guard AP #996, configurar privadament i passar acceptació final. Menú/campus complet i altres models no es donen per consolidats.

Cap merge, desplegament, FTP, migració de BD, dada, grant, configuració operativa o flag executats.


**Contrast estàtic amb el canònic de main:** s'ha llegit el blob complet `intranet/Intranet.php` `5fbd833c4e04922101ceb49d6df71c00b67d8d7d` i aïllat `modalConsultaInformacio_resultatCerca`. Conserva l'ID `id-insc` i el contenidor `dades-pagament` que consumeix l'adaptador nou. Això comprova el contracte de DOM al codi canònic, no només a original/drive; no executa el modal ni acredita la seva autenticació o BD. No s'ha modificat el monòlit compartit.
