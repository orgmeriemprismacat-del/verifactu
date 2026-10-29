# UC-007 · implementació completada i consolidada en candidata · 28/10/2026

> **POSTMERGE VIGENT · 28/10/2026:** [DESENVOLUPAMENT COMPLET a main del recorregut intern F01–F07/AL16–AL18 DEV/TEST](2026-10-28-integracio-main.md), integrat per #1395 a `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f` i verificat després de la fusió. **SUPERADA PARCIALMENT PER aquesta addenda** la fotografia anterior de candidata o main pendent. Es conserven els SHA, fragments, procedència i resultats següents; no s'han reexecutat proves en la integració. #444/#1376/#696 i els límits d'entorn/desplegament continuen vigents.

## Resultat i criteri de tancament

**IMPLEMENTACIÓ COMPLETA EN LA CANDIDATA #1395** per al recorregut intern F01–F07 i l'entrada AL16–AL18 descrits aquí, en el destí DEV establert a AGENTS.md i amb fixtures TEST aïllades. Els cinc defectes de codi identificats a la primera auditoria estan corregits; també s'han completat l'entrada des de Consulta alumne, la disponibilitat documental històrica, el diagnòstic local i les dependències transitives examinades. No es declara complet el desenvolupament integral d'UC002, UC042, UC005, UC049 ni dels portals externs UC102/126.

**ESTAT CANÒNIC A MAIN: PENDENT D'INTEGRACIÓ.** [DEC-GOV-UC-DEV-2026-10-16-01](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md) exigeix contrastar codi i dependències integrats a un SHA de main per certificar formalment el desenvolupament acabat. La instrucció de completar la implementació no autoritza el merge prohibit expressament. La candidata conté el conjunt revisable; una PR oberta no es presenta com a implementació integrada. Les proves d'entorn ajornades no es confonen amb codi absent.

Encàrrec i límits: [EXEC-UC007-COMPLECIO-DESENVOLUPAMENT-2026-10-28-02](../../../00-control/01-governanca/EXEC-UC007-COMPLECIO-DESENVOLUPAMENT-2026-10-28-02.md). Aquest dossier **SUPERA PARCIALMENT** [l'auditoria anterior del mateix dia](2026-10-28-auditoria-consolidacio.md) només en els pendents resolts explícitament; conserva els seus SHA, FAIL de baseline i ajornaments.

## SHA, procedència i fronts

| Referència | Tall revisat / significat |
|---|---|
| Main inicial del recorregut | `ebc252d5fbe687741405b14262c1feddb821b272`, arbre `60d4e64bfb154c302c0308201e93bf0f9b494949` |
| Main reconsultat abans de publicar | `673c94ab332e6495ce823fa0c101b76b0896b46b`, arbre `cf376c31b73d6cbde0b708eda6d5b31809a7daaf`; integració UC128 d'un altre front, sense canvis als blobs runtime/dependències UC007 |
| Primer lot UC007, #1395 | `b6865276f04f3c5703e4facd71751c238e40ad02`, sense merge; criteris exactes, errors redactats i preflight SIF |
| Propietari #945 abans de la continuació | `28d16608e508342d23bc4d0dc3f2c8a7923bc52f`; preservats els deltes UC128 d'aquesta branca |
| Propietari #1363 abans de la continuació | `f6791954ce8ded382a159e2a067692da4cf8bf96`; el seu JS era idèntic al main, blob `bf2bf0c56edf8b5c0dd56fd3dae83f3185a74710` |
| Font històrica #219 | `76b56becc96be1188cefa5aae77256a5b5f7f654`; tancada sense absorció global |
| JS final | `1e76bf117b086e248a9b384dee3f0ea72a2945d1`; coincideix amb el pin del gate i el cachebuster de la pàgina |

Els commits publicats, pares i variants exactes consten al [rebut de publicació](2026-10-28-complecio-publicacio.json). La [matriu de compleció](2026-10-28-complecio-manifest.json) conserva fitxer, SHA, font, classificació, propietat i límit de revisió. Les correccions compartides s'han preparat als mateixos fronts propietaris. #1395 en consolida els blobs; les dues pàgines porten el mateix delta UC007 sobre la composició més recent de main, conservant UC049, UC002, UC087 i UC116. Les branques propietàries antigues no es certifiquen com a releases autònoms.

La reconsulta final detecta sis commits i 28 paths nous/modificats d'UC128. L'única intersecció amb el lliurament és `registre-decisions.md`: se'n preserva el contingut complet del nou main i s'hi afegeixen els dos registres UC007. No es copien els canvis de codi UC128 al diff d'aquesta PR, no es fa merge/rebase/force-push i no s'atribueixen les proves UC128 a UC007. El recorregut UC007 manté exactament els blobs provats; la candidata continua per fast-forward de `b6865276…`.

**Reconciliació documental posterior al commit de codi `19d9373c6831e745f6b4fbda46c45cb8673f82ac`:** els dos fronts havien afegit registres al final antic del mateix fitxer i GitHub encara indicava conflicte. Els dos registres UC007 es reubiquen en un bloc inicial; retirar només aquest bloc reconstrueix byte per byte el registre del main actual. La comprovació local de tres versions retorna 0 i produeix exactament la candidata, sense crear un merge de branca. El delta posterior és exclusivament documental; els 19 blobs de producte/proves/configuració i els 208 casos no canvien.

No s'ha desenvolupat dins de `codi-drive`, ni modificat `original`. Diferent de l'origen no significa incorrecte: les retirades de writers/PDF legacy i les adaptacions d'entorn, sessió, permisos i projecció es conserven. No s'han fusionat PR completes ni duplicat serveis o endpoints fiscals.

## Recorregut executable i criteri funcional

| Pas | Entrada, consumidor i resultat implementat | Evidència i límit |
|---|---|---|
| F01 · obrir consulta | `/alumnes/factura/` → `alumnes-factura.php` → gate de fitxers/pins/flags → context i permís de lectura → `ajax/mostrarMain.php` / `Uc001InvoicePageView` → JS canònic | Inventari estàtic; preflight local 41 casos. Permís real, rewrite i sessió HTTP pendents |
| F02 · cercar | `uc007SifSearch` → POST `ajax/alumnes/sifFactures.php` → actor/rols del servidor → `SifInternalApiClient` → POST HMAC `api/factures/query.php` | Criteris SIF 16 casos del primer lot i proxy 68 casos d'aquesta continuació; cap HTTP real |
| F03 · seleccionar | Resposta autoritzada amb recompte/forma validats. Matrícula: zero `NO_SIF`, una `VIEW`, diverses `MULTIPLE`; conjunt truncat → 422 per acotar | JS 55 casos i proxy 68. La selecció d'una coincidència torna a consultar `view` |
| F04 · projeccions | `InvoiceQueryService` / `InvoiceReadRepository` / `InternalInvoiceScopeResolver` i policy de visibilitat; límit sobre resultats autoritzats | Cos canònic i contractes revisats; cap ampliació de FULL/MINIMAL. Dades i MySQL ajornats |
| F05 · detall i família | UUID esperat, camps comuns i col·leccions verificats; estat fiscal/cobrament/AEAT diferenciats; relacions i rectificatives navegables | Respostes anteriors no substitueixen la selecció vigent. Cadenes/ramificacions/cicles reals pendents de l'acceptació acordada |
| F06 · disponibilitat | Metadades de documents separades de bytes; només PDF `READY/ARCHIVED` servible. El resum GESTIO és metadada, no un PDF regenerat | Regla actual UC078/080 preservada; correcció de CREATED al lector històric revisada estàticament. Prova documental preparada, NO EXECUTADA |
| F07 · document | Botó canònic → POST `ajax/alumnes/sifDocument.php` → client signat → `api/documents/download.php` → autorització UC080, custòdia/hash i journal d'accés | Implementació ja integrada a main, preservada; no execució de bytes ni regressions documentals en aquesta continuació |
| AL16 · entrada des d'alumne | `alumnes-mostrar-alumne.php` → `Uc007InvoiceEntryPageTag` i `uc007-invoice-entry.js` → `/alumnes/factura/#/enrollment/<id>` | Formulari independent del permís UC116. Si el modal de fitxa existeix, s'hi afegeix l'enllaç i es rellegeix la matrícula en clicar. 19 PHP + 25 Node |
| AL17–18 · detall/document | El fragment activa `view_by_enrollment` al mateix proxy, selector/detall i descàrrega de F03–F07 | Cap segon renderer fiscal, identitat del client o endpoint paral·lel. No necessita promocionar el monòlit JS antic de Consulta alumne |

La nova entrada admet una matrícula coneguda i aporta l'enllaç al modal quan aquest existeix. No reconstrueix la cerca acadèmica completa ni converteix els assets absents d'UC002/042 en funcionalitat integrada. El consumidor de factures d'aquest recorregut té una entrada canònica pròpia i funcional; els altres controls del monòlit mantenen el seu front.

### Identitat, persistència i dependències

La pàgina i els proxys tornen a validar sessió i permís; el navegador no defineix actor ni rols. El proxy resol la identitat de matrícula al WEB quan correspon, signa una petició interna nova i el SIF revalida HMAC, rellotge, replay i abast. MINIMAL continua sense dades fiscals privades, totals ni decisions reservades a FULL. La UI usa només camps autoritzats i mostra classificació desconeguda quan no hi ha informació suficient.

El read model consulta `factura`, `factura_linia`, `fact_rels`, `factura_rectificacio`, `payment_transaction`, `payment_allocation`, `factura_registres`, `sif_audit_event`, `factura_documents` i `document_job`. WEB aporta identitat; GESTIO, metadades històriques. No s'introdueix un JOIN físic entre servidors. La consulta no escriu estats fiscals, cobraments o acadèmics. `internal_api_request` és persistència de seguretat anti-replay; `fiscal_document_access` pertany al journal de lectura UC080.

UC007 no emet factures, no rectifica, no cobra i no genera notificacions. La pàgina conserva la composició independent UC005/UC049 existent a main, amb els seus permisos, confirmacions i endpoints. La lectura no activa aquests permisos; no s'ha enviat cap correu.

### Límits d'entorn que són de codi/contracte

La via `ConnexioGestio` / `Uc001LegacyInvoiceLookup` / `Uc001LegacyInvoiceDetail` està definida per **DEV/TEST** al README d'Intranet i al dossier UC001/32. `InvoiceReadDatabaseConnection` delega PRE/PROD a `IntranetIdentityEnvironment`, que no té mapa `SIF_LEGACY_HISTORY_DB`; aquesta via retorna 503. Ampliar-la a PRE/PROD requeriria un contracte/destí propi; no és simplement una prova pendent ni una configuració que aquest lot inventi. No afecta el DEV/TEST revisat ni el canal separat de PDF històric custodiat al SIF. [Revisió independent i SHA](../../05-proves-i-evidencies/UC-007/2026-10-28-complecio/independent-review.json).

## Defectes resolts i recuperació

| Punt de l'auditoria | Canvi concret | Resultat verificat |
|---|---|---|
| UC007-DEP-01 · ID saturat | El proxy valida enter/cadena decimal positiva i compara amb `PHP_INT_MAX` abans de convertir. JS conserva text fins al POST | Overflow, floats, booleans, arrays i formats invàlids → 422 o error local abans de consulta; IDs superiors a 2^53 conserven el text |
| UC007-DEP-02 · selector legacy | Primera petició envia `asc=1`; ordenar conserva 0/1, contracte del lector | No s'envia `asc='asc'`, que produïa 422 |
| UC007-DEP-03 · MINIMAL | Classificació derivada només dels camps ja permesos; valor desconegut explícit | Històrica/rectificativa/abans de cobrament no es presenten arbitràriament com Normal/No |
| UC007-DEP-04 · respostes antigues | Generació i abort a cerca, candidats, ordenació, llista, detall i resum. Cerca buida també invalida l'anterior | Una resposta o error tardà no substitueix una selecció posterior |
| UC007-DEP-05 · detall 200 malformat | Proxy comprova estat, `ok`, UUID, camps i col·leccions comuns FULL/MINIMAL; UI torna a validar abans de render | Forma/UUID incorrectes → error; no `VIEW` enganyós sobre 4xx/5xx ni fallback legacy |
| Cursa de Bootstrap descoberta | Cinc modals locals sense `fade`, amb transició síncrona | La resposta ràpida no perd `show` mentre s'acaba `hide`, ni deixa loading obert; reproducció negativa conservada |
| CREATED al lector històric | `Uc001HistoricalDocumentReader` només anuncia `READY/ARCHIVED` | Metadada creada no equival a bytes disponibles. Prova nova preparada, execució ajornada |
| Entrada AL16 absent | Tag + adapter acotats des de Consulta alumne, fragment de matrícula i resolució al controller comú | No cal el bundle antic amb mutadors retirats; no es concedeix cap ACL a partir de l'ID |
| Inventari incomplet | Gate afegeix `IntranetProva.php` i `LegacyConnexioWeb.php`; nou preflight registra els dos imports de composició UC049 | 46 dependències de gate, 48 amb UC005; check separat de composició. Cap constructor legacy ni connexió en el preflight |

**Error i recuperació:** els criteris invàlids es corregeixen i es repeteix la consulta; els 401/403 requereixen sessió/permís vàlids; una absència SIF vàlida pot iniciar el lector històric autoritzat, però un 4xx/5xx, un envelope incomplet o `FEATURE_DISABLED` no ho fan. El resultat de matrícula buit mostra absència i l'enllaç a l'històric canònic. Una lectura amb resposta perduda es repeteix amb request ID nou, sense nova emissió/cobrament. Les denegacions documentals romanen al circuit UC080; cap regeneració automàtica.

## Consolidació de fonts i dependències

La matriu utilitza **JA CONSOLIDAT, ADAPTAT, PENDENT DE PROMOCIÓ, SUBSTITUÏT i PENDENT DE DETERMINAR**, amb qualificació de branca o main separada. L'anterior matriu de 59 entrades de #219 es conserva; no s'infereix absorció global del nombre de files.

- El preflight Intranet antic `cab95eb2e969b246bd4e360a7ee87030c16c0000` s'adapta als gates actuals. El nou CLI no carrega secrets privats, no autentica i no obre BD/xarxa; només usa l'entorn del procés i fitxers locals.
- `sif/config/environments/uc007-query.runtime.example.ini` substitueix semànticament les addicions de consulta dels quatre exemples de #219. Flags OFF, rols/pins buits i placeholders; no s'editen els quatre fitxers del front #995 ni s'afegeix una variable inert de retenció.
- La part de factures del consumidor antic de Consulta alumne queda substituïda per l'entrada acotada. No es promocionen els bundles complets ni els seus altres mutadors/dependències.
- `Uc007IntranetBoundaryTest` continua apuntant a `codi-drive` i continua inclòs al glob del harness antic. És un antecedent de font, no una prova del consumidor canònic. La cobertura nova canònica és als runners d'aquesta continuació; no s'ha atribuït PASS a aquell test ni s'ha retirat silenciosament del harness.
- Els tombstones `guardarDadesFactura_Factures.php`, `anularFactura_Factures.php` i `descarregaFactura.php` es conserven. S'ha retirat codi mort del controller que apuntava al generador PDF retirat; el consumidor UC080 i les funcions UC005 es preserven.
- Els blobs grans d'`Intranet.php`, `IntranetProva.php` i `LegacyConnexioWeb.php` s'han pogut llegir per Git Data. Revisats imports, absència dels hooks màgics inspeccionats i càrrega del context; no es certifica tot el monòlit. **SUPERADA PARCIALMENT** la limitació anterior de no haver recuperat el cos gran per Contents.

La retenció/neteja de nonces i els altres deltes de #715 mantenen contracte propi; no són una manca per executar F01–F07/AL16–18 i no es donen per implementats ni tancats. Les regles NULL/zero/buit/positives del llegat es conserven segons DEC-UC001-INSC-FACTREL i DEC-UC001-FACTREL-COMPARTIDA; no es confonen amb l'ID positiu de l'API.

## Proves executades, preparades i ajornades

[Resultats, ordres i hashes](../../05-proves-i-evidencies/UC-007/2026-10-28-complecio/results.json) i [guia de reproducció](../../05-proves-i-evidencies/UC-007/2026-10-28-complecio/README.md).

| Grup | Resultat d'aquesta continuació | Què acredita |
|---|---|---|
| Proxy canònic | **68 PASS / 0 FAIL** | Endpoint exacte amb auth/client/input sintètics, captura de criteris/UUID/actor/rols, sense HTTP ni SQL |
| UI de consulta | **55 PASS / 0 FAIL** | Controller complet en Node VM, DOM/jQuery/AJAX sintètics i model de transicions Bootstrap; no navegador real |
| Adapter d'entrada alumne | **25 PASS / 0 FAIL** | IDs com a text, formulari, modal reutilitzat, click vigent i rutes fixes |
| Tag PHP d'entrada | **19 PASS / 0 FAIL** | Flags literals, composició i independència UC116, sense sessió ni BD |
| Preflight Intranet | **41 PASS / 0 FAIL** | Gates reals amb fixtures locals, checks de composició, errors redactats, cap include privat/SQL/xarxa |
| Sintaxi del lot executable | **9 PHP + 3 Node PASS** | Només fitxers de consulta/entrada/preflight indicats a l'evidència; cap lint documental ajornat |
| Lector documental històric i regressió nova | **NO EXECUTAT — AJORNAT** | Canvi i prova preparats; revisió estàtica, cap lint ni lectura de bytes |
| Dos tests antics de comptatge del gate | **NO EXECUTAT — AJORNAT** | Recompte 44/46 adaptat a 46/48, pin llegit del gate; baseline exacte verificat |
| Suites globals, #444, #1376 i crash #696 | **NO EXECUTAT — AJORNAT EXPRESSAMENT** | Cap execució indirecta per CI; commits de lliurament amb `[skip ci]` |
| MySQL, sessió/HTTP/HMAC/TLS reals, navegador, SMTP/AEAT/Redsys i hosting | **NO EXECUTAT** | Configuració, dades i acceptació posteriors |

**Total nou: 208 casos PASS / 0 FAIL**, amb granularitat de casos pròpia de cada runner. Les reproduccions negatives no s'esborren: proxy baseline 46 PASS/22 FAIL; UI baseline 10 PASS/45 FAIL; JS corregit amb markup antic `fade`, 52 PASS/3 FAIL. Aquests FAIL són variants de defectes i funcionalitat nova, no 70 defectes independents. El primer lot conserva els seus **16 + 48 + 17** casos i 8 lints PHP al mateix blob; no s'han reexecutat en aquesta continuació ni se sumen com si fossin proves noves.

PHP emprat: 8.3.6, 64 bits, sense pdo_mysql; Node 24.22.1. La revisió independent diferencia estàtica d'execució. El preflight pot retornar exit 0 amb prerequisits locals, però **sempre `safe_to_deploy=false`**; no aprova pins, flags, rols o release. Les observacions d'origen no afegeixen una política d'accés paral·lela.

## Rutes i preparació posterior

Les rutes browser són `/alumnes/factura/`, `/alumnes/mostrar-alumne/` i l'històric existent `/factures-historiques.php`. Els fragments `#/uuid/<uuid>` i `#/enrollment/<decimal>` els processa el JS; no són paràmetres enviats al servidor en carregar la pàgina. El proxy de consulta és `POST /ajax/alumnes/sifFactures.php`; les lectures GESTIO de detall/resum conserven el seu GET autoritzat de metadades. La descàrrega usa el POST de UC080.

[`intranet/uc007-apache-routes.example.conf`](../../../intranet/uc007-apache-routes.example.conf) és només el fragment de dos rewrites per integrar a la configuració Apache existent. No és un virtual host complet ni una política d'accés a directoris privats; no s'ha instal·lat, activat ni provat a Apache. El CLI local no comprova rewrites ni equivalència entre variables CLI i PHP HTTP.

Abans de l'acceptació d'entorn cal verificar la configuració privada de cada host, URL/path signat coherents, claus HMAC independents, clock/TLS, rols reals FULL/MINIMAL disjunts, pins de release explícits, permisos de menú i revocació. WEB, INTRANET i HISTORY necessiten destinacions/credencials de lectura correctes; no s'hereta el password fiscal. Esquema/índex de replay, dades de relacions antigues, múltiples factures, família fiscal, totals/pagaments i custòdia documental continuen requerint les comprovacions acordades.

Quan s'autoritzi, executar les suites i proves ajornades sobre el SHA integrat, incloses revocació, respostes tardanes en navegador, HMAC/replay/ACK, absència i integritat de documents i journal durable. Aquest document no autoritza merge, FTP, desplegament, migracions, modificacions de dades, flags/pins reals ni comunicacions.

**Pendents dins del perímetre:** integració autoritzada del conjunt a main i comprovació del SHA resultant; configuració/dades i verificacions expressament ajornades. **Cap defecte de codi funcional identificat resta obert en la candidata dins del DEV/TEST i el recorregut declarats.** PRE/PROD HISTORY, cleanup/retenció, altres controls d'UC002/042 i grants externs UC102/126 conserven el seu abast propi i no es requalifiquen.
