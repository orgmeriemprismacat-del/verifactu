# UC-007 — auditoria i consolidació del 28/10/2026

> **POSTMERGE VIGENT · 28/10/2026:** [DESENVOLUPAMENT COMPLET a main del recorregut intern F01–F07/AL16–AL18 DEV/TEST](2026-10-28-integracio-main.md), integrat per #1395 a `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f` i verificat després de la fusió. **SUPERADA PARCIALMENT PER aquesta addenda** la fotografia anterior de candidata o main pendent. Es conserven els SHA, fragments, procedència i resultats següents; no s'han reexecutat proves en la integració. #444/#1376/#696 i els límits d'entorn/desplegament continuen vigents.

> **SUPERADA PARCIALMENT PER [la continuació de compleció](2026-10-28-desenvolupament-complet.md):** els pendents UC007-DEP-01..05, disponibilitat CREATED, entrada de matrícula, preflight Intranet i lectura transitiva limitada tenen resolució concreta a la candidata #1395. Aquest tall inicial es conserva amb els seus SHA, resultats i límits; no descriu el HEAD posterior. Main continua pendent d'integració autoritzada i els ajornaments no queden superats.

## Resultat i abast

**UC-007 continua oberta.** Aquest lot corregeix la validació dels criteris de cerca, evita exposar missatges interns d'error de consulta i promociona, amb adaptacions, el preflight pendent de la font #219. La resta del recorregut es revalida contra codi, no contra els estats d'informes antics. Els defectes dels fitxers que també figuren en altres PR es documenten amb propietari i prova; no es crea una implementació competidora.

Abast: consulta interna de factures, cerca per identificador/receptor/participant, família fiscal, projecció FULL/MINIMAL, fallback de lectura històrica i consum dels documents UC-078/080. UC-001 aporta pantalla/sessió/llegat; UC-002 aporta consumidors de consulta; UC-004/005/074 i UC-049 apareixen com a capacitats separades. No es desenvolupa aquí emissió, rectificació, cobrament, missatgeria, portal extern ni migració històrica.

**Base revisada:** `main@ebc252d5fbe687741405b14262c1feddb821b272`, arbre `60d4e64bfb154c302c0308201e93bf0f9b494949`. S'ha preparat una mostra local de fonts verificada per SHA de blob, no un checkout complet del repositori. Els SHA de fitxers, fonts i PR són als manifests d'aquest dossier. Els resultats antics no es presenten com execucions noves.

Branca de lliurament: `audit/uc007-consolidacio-20261028`. El commit/PR efectius s'identifiquen a GitHub; la mera presència d'aquest document en una branca no acredita integració a main. **Sense merge, desplegament, FTP, DDL, modificació de dades ni activació de flags/pins.**

## Governança consultada i regla vigent

S'han consultat AGENTS, README general/documentació/aplicacions, registre de decisions, protocol DEC-GOV-2026-10-11-01, entorns SIF i plantilla de PR. Aplicació de:

- [DEC-UC001-INSC-FACTREL-2026-10-18-01](../../../00-control/01-governanca/DEC-UC001-INSC-FACTREL-2026-10-18-01.md), ampliada per [DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02](../../../00-control/01-governanca/DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md): NULL/zero/buit emmagatzemats són absència històrica; un argument d'API que exigeix ID positiu es valida separadament. Els IDs desbordats no són vàlids.
- [DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01](../../../00-control/01-governanca/DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01.md): consulta immutable i propietat dels altres circuits fiscals/acadèmics.
- [DEC-UC080-INTEGRACIO-MAIN-2026-10-27-03](../../../00-control/01-governanca/DEC-UC080-INTEGRACIO-MAIN-2026-10-27-03.md), [#1376](https://github.com/orgmeriemprismacat-del/verifactu/issues/1376), [#444](https://github.com/orgmeriemprismacat-del/verifactu/issues/444) i crash [#696](https://github.com/orgmeriemprismacat-del/verifactu/issues/696): verificacions expressament ajornades, inclosos runners/lint documentals i el runner de relacions legacy.
- [Registre de l'encàrrec d'aquest lot](../../../00-control/01-governanca/EXEC-UC007-AUDITORIA-CONSOLIDACIO-2026-10-28-01.md): correcció tècnica del contracte existent, sense nova regla fiscal ni permís d'activació.

El SIF conserva l'autoritat fiscal. Consultar no emet, cobra, rectifica, regenera un PDF ni modifica una inscripció. FULL/MINIMAL s'obté dels rols autenticats al servidor. Una fallada de cerca no prova absència de factura. Els efectes de seguretat identificats són el claim anti-replay i el journal d'accés documental, separats de les escriptures fiscals.

## Integrat, en branca i realment absent

La [matriu de dependències](2026-10-28-dependencies.json) conserva caps, estats, merges i comparacions exactes. S'han inspeccionat les llistes de fitxers de **192 PR obertes**, en tres consultes acotades per dates. És una fotografia datada, no un bloqueig permanent de propietat.

| Font | Estat reconsultat | Conclusió per al recorregut |
|---|---|---|
| #822 | MERGED, `fbc71c1bfe1163e832554ed49f8be50552ae08b2` | Consulta/famílies/sessió ja incorporades; no repetir #645/#816 |
| #939 | MERGED, `185da4b8fea1d680ebc603ff665e6b5c47ddecc5` | Guard i consulta legacy integrats selectivament |
| #1015 | OPEN, cap `1847417fe144002f20b3663faa9e6f18da462470` | El guard és idèntic a main; OPEN no significa codi absent. QA a #444 |
| #876 | CLOSED sense merge global, cap `c66b915bb428015c4d911475480b60a45ce53aec` | Proxy idèntic a main via #939; lector privat portat per #1177 |
| #1177 | MERGED, `1a584036647f73aec9477973264df85e5ef63125` | Proteccions de custòdia incorporades i posteriorment ampliades |
| #1362 / #1369 | MERGED, `b97250c3007ea6686fef71985165450e91dea53e` / `3b9dadb5014a99cb8006ab7ed13ee553b8e04c01` | PDF fiscal, accés intern signat i auditoria durable integrats |
| #1363 | OPEN, cap `f6791954ce8ded382a159e2a067692da4cf8bf96` | Runtime/tests selectivament a main via #1369; no duplicar JS/accés documental |
| #1373 / #1377 | MERGED, `39901472e3092d98e775ed0377c510d1c5bb7c55` / `5e5a7f90c21bed9f7ed574969fbda4fc57389e81` | Evolució UC-080 integrada; QA ajornada a #1376 |
| #945 | OPEN, cap `ce882f3f826b84686841c83fdaaac63c1d7ad331` | Inclou proxy/JS/lector legacy. Proxy i lector ja idèntics a main; es conserva propietat formal |
| #1296 / #1316 | OPEN; caps al manifest | QueryService i client compartit tenen altres fronts. Cap canvi en aquests fitxers |
| #219 | CLOSED sense merge global, cap `76b56becc96be1188cefa5aae77256a5b5f7f654` | Font històrica de ports selectius; no s'importa la branca sencera |

Al tall base, `sif/scripts/preflight-invoice-query.php`, `sif/scripts/cleanup-internal-api-requests.php` i `intranet/preflight-uc007-invoice-query.php` són absents a aquestes rutes exactes. El primer es promociona adaptat en aquest lot. La [reconciliació completa de les 59 entrades de #219](2026-10-28-font219-reconciliacio.md) separa deltes integrats, substituïts, adaptats aquí i encara pendents; [#715](https://github.com/orgmeriemprismacat-del/verifactu/issues/715) continua oberta. El cleanup de nonces i el diagnòstic conjunt d'Intranet no es donen per resolts: una ruta absent no implica que tots els controls equivalents siguin absents.

El validador, l'endpoint `query.php` i els nous fitxers del preflight no estan coberts per les PR obertes inspeccionades. No es toquen `sifFactures.php`, el JavaScript, el guard de relacions, el client compartit, QueryService ni els fitxers documentals UC-080.

## Recorregut actual revalidat

### Entrada, identitat i cerca

1. `intranet/alumnes-factura.php` exigeix `Uc001InvoicePageCutoverGate`, dependències, flags, pins, GET i permís de consulta. UC-005/049 són capacitats independents; no s'activen per consultar.
2. `js/alumnes-factura.js` carrega `ajax/mostrarMain.php`, renderer acotat de `Uc001InvoicePageView`. La primera cerca té generació/abort per descartar respostes obsoletes.
3. `ajax/alumnes/sifFactures.php` rep POST JSON, exigeix flag exacte, mateix origen, límit de cos, `Uc001ReadChannelGate` i `SifInvoiceReadContext`. Actor/rols provenen de sessió revalidada, no del JSON. El gate actual admet PRE/PROD amb identitat d'entorn preparada i PAY coherent; la limitació antiga a DEV/TEST ja no descriu tot main.
4. `SifInternalApiClient` signa mètode, ruta, instant, request ID, actor, rols i hash del cos. `sif/public/api/factures/query.php` autentica amb `InternalApiAuthenticator` i reclama el request ID amb `InternalApiRequestRepository`.
5. `InvoiceQueryGateway` resol FULL/MINIMAL; `InvoiceQueryService` invoca el validador abans del repositori. La cerca aplica visibilitat/projecció abans de comptar el límit i `has_more`, amb lectura per lots i OFFSET. No s'ha executat aquí la consistència concurrent ni el cost d'escaneig.
6. El repositori resol ancestres i família fiscal transitiva amb conjunt de visitats. El detall reuneix factura, línies, relacions, rectificatives, pagaments, registre fiscal, decisió fiscal consultable i metadades documentals; no reescriu `fact_rels`.
7. Per participant, el proxy cerca receptor SIF i identitats WEB; les fallades/incompletes no es converteixen en buit. La fusió valida l'envelope, deduplica UUID i conserva límit/truncament. Per inscripció, zero/una/múltiples factures produeixen NO_SIF/VIEW/selector, sense escollir una factura arbitrària.

**Entrada adjacent «Consulta alumne»:** `intranet/alumnes-mostrar-alumne.php` referencia sempre `js/alumnes-mostrar-alumne.js` i, amb `SIF_UC042_ECONOMIC_UI_ENABLED=1`, `js/alumnes-mostrar-alumne-economica-sif.js`. Tots dos assets són absents de l'arbre canònic complet del tall base. El primer té front obert #1130; la pàgina és compartida amb #1167/#945/#1098/#1113/#1114. L'asset econòmic no té coincidència exacta en les 192 PR, però depèn d'aquesta pàgina i del contracte UC-042/080: no es crea una UI paral·lela aquí. Aquesta absència no es trasllada a la pàgina autònoma UC-007, que té el seu propi JS.

### Lectura històrica

Després d'una cerca SIF satisfactòria buida, o de la desactivació explícita prevista al client, el navegador pot entrar al fallback. **Un error SIF no n'és l'autorització.** Els wrappers actuals criden `Uc001LegacyLookupEndpoint`, `Uc001LegacyInvoiceLookup` i `Uc001LegacyInvoiceDetail`: POST, FULL local, SELECT preparats i connexions WEB/GESTIO separades. El defecte d'ordenació de múltiples candidats figura més avall.

També existeix el circuit documental canònic:

`Uc001InvoicePageView → factures-historiques.php → js/uc001-historical-documents.js → ajax/alumnes/sifDocumentsHistorics.php → Uc001HistoricalDocumentRuntime/Reader → clients SIF`.

El lector exigeix número complet únic, UUID coherent, `is_historical=true`, `HISTORICAL/NO_VERIFACTU/MIGRACIO`, i torna a consultar factura/document en descarregar. El lector històric encara enumera CREATED/READY/ARCHIVED; **la frontera autoritativa UC-080 només serveix READY/ARCHIVED**. CREATED no queda habilitat pel lector antic: la incoherència de disponibilitat resta amb el front documental compartit. Cap d'aquests punts acredita que totes les factures històriques estiguin migrades i custodiades.

### Documents, persistència i notificacions

`sifDocument.php → SifInternalDocumentClient → /api/documents/download.php → InvoiceDocumentAccessService → PrivateDocumentStore`.

L'accés intern exigeix FULL, factura/document vinculat, PDF fiscal i READY/ARCHIVED. Es comproven arrel privada, symlinks, contenció, mida, hash i estructura PDF (`%PDF-` i `%%EOF`). El journal conegut d'accés ha de ser durable abans d'alliberar bytes. Els intents sense factura resolta es registren separadament a `sif_audit_event`; la identitat entrant s'atribueix després d'HMAC vàlid. El claim anti-replay rebutja transacció propietària, errors SQL i duplicat.

La consulta usa `factura`, `factura_linia`, `fact_rels`, `factura_rectificacio`, `payment_transaction`, `payment_allocation`, `factura_registres`, `sif_audit_event`, `factura_documents` i `document_job`. `internal_api_request` és la persistència de seguretat; `fiscal_document_access` pertany al journal UC-080. WEB aporta identitat d'inscripció; GESTIO, dades històriques. No es pressuposa un JOIN físic entre hosts.

UC-007 no crea correus de cobrament ni jobs de generació documental. La composició UC-049 a la pantalla i els workers de notificació són dependències amb contracte propi. No s'han enviat SMTP, AEAT o Redsys.

### Errors i recuperació

| Condició | Comportament i límit |
|---|---|
| Sessió/permís/configuració no preparada | 401/403/503 segons frontera; cap fallback que esquivi l'ACL |
| Criteri de cerca invàlid | 422 abans de consultar el repositori; es corregeix l'entrada i es repeteix la lectura |
| Excepció de servidor/configuració/BD a l'endpoint de consulta | En aquest lot es preserva l'estat HTTP vàlid i es retorna missatge genèric; només `SifException` 4xx conserva el missatge de domini. No s'exposen SQL, secrets o camins |
| Error upstream o envelope de cerca incomplet | 502 al proxy; no es transforma en NO_SIF |
| Cerca per inscripció truncada | 422 per acotar; zero/una/múltiples es mantenen diferenciades |
| PDF absent/no autoritzat/no íntegre/no disponible | 404/403/409/503 segons causa; no regeneració automàtica ni nova factura |
| ACK de lectura perdut | Nova lectura amb request ID HMAC nou; no es reemet ni es cobra |
| Desajust de dades històriques o metadades | Diagnòstic/recuperació al circuit propietari; la consulta no repara dades fiscals |

## Codi consolidat en aquest lot

### Validació exacta de criteris

El validador de main acceptava booleans/floats com IDs, convertia arrays textuals amb warnings i saturava decimals superiors a `PHP_INT_MAX`. Per exemple `source_ids:[true]` acabava buscant ID 1. La prova nova executada sobre el blob base reprodueix el problema.

`InvoiceQueryCriteriaValidator` valida tipus i rang **abans** de convertir:

- IDs: enter positiu o cadena decimal positiva dins del rang representable. Zeros inicials compatibles; sense signes, exponents, floats ni coercions d'objectes.
- `source_ids`: llista, amb parella `source_type`; es conserva deduplicació, ordre i màxim de 200 IDs diferents.
- Textos: cadenes UTF-8 vàlides, sense controls C0/DEL, abans del trim; es mantenen límits, majúscules/minúscules i espais exteriors ordinaris.
- NULL/buit opcionals mantenen l'omissió existent. El zero passat com ID d'API continua invàlid; no es canvia la semàntica del zero emmagatzemat al llegat.

La prova amb PDO sentinella executa el servei i el repositori reals fins a la frontera: entrades invàlides generen 422 amb zero consultes; una entrada vàlida arriba al prepare sintètic. No és una prova amb MySQL.

### Errors interns redactats

Font: `sif/public/api/factures/query.php` de #219, blob `87207710c3c956633bb011b28359edc0f53d48b3`. El blob canònic base `79d590f4ead2f0105e973d3e38b0e92744a2fe30` delegava totes les excepcions al helper genèric, que retornava `getMessage()` també per errors de servidor. La comparació de font ha permès recuperar aquest delta sense revertir la resta de l'endpoint.

El catch adaptat conserva els codis HTTP 400–599 i mapeja els altres a 500, com el helper vigent. Només els errors de domini `SifException` 4xx conserven missatge; els 5xx i qualsevol tipus inesperat retornen `SIF invoice query failed`. Una excepció inesperada amb codi 403 també es redacta. No es canvien el helper compartit, HMAC, nonces, headers o consultes.

El runner nou executa còpies byte-idèntiques de l'endpoint amb `JsonResponse` i `SifException` reals. Configuració/factory sintètiques provoquen els errors, sense connexió PDO ni xarxa. També comprova GET/PUT/HEAD → 405 abans de carregar configuració. Baseline: 8 PASS / 9 FAIL; candidata: 17 PASS / 0 FAIL. És un defecte exercitat per nou variants negatives, no nou defectes independents ni una prova d'HTTP real.

### Preflight promogut i adaptat

Font: `sif/scripts/preflight-invoice-query.php` de #219, blob `46aacbff6d6db60a1e55dcf83942c28a26223595`. Destí canònic igual, amb `InvoiceQueryReadinessInspector` i runner nou.

L'inspector optatiu comprova configuració de consulta, runtime, PDO, columnes consumides i índex únic complet de REQUEST_ID. Només consulta `information_schema`; no llegeix factures de negoci, no reclama nonces ni llegeix bytes de documents. La factory canònica inicialitza el charset de la connexió amb SET NAMES, sense escriptura persistent.

S'eliminen requisits històrics que ja no corresponen: retenció configurada absent del config actual, FULL obligatori quan MINIMAL-only és vàlid, permisos d'escriptura/custòdia documental i versions fixes d'assets. La configuració de path/key es contrasta amb el contracte actual, sense imposar el path per defecte ni una allowlist nova de noms de clau. No s'imprimeixen secrets, rols, DSN, camins privats ni excepcions crues.

`--help` i arguments invàlids es resolen abans de carregar configuració/BD. Exit 0 significa prerequisits inventariats, 1 incomplet/no disponible i 2 arguments invàlids. `safe_to_deploy=false` sempre. La correspondència HMAC entre hosts, l'autenticació efectiva, les dades i la custòdia no queden comprovades per aquest preflight.

## Procedència i classificació

La [matriu de fitxers](2026-10-28-manifest.json) conserva fonts, SHA i profunditat de revisió. La submatriu de procedència de canal cobreix 55 paths: 30 ja consolidats, 18 adaptats, 3 substituïts i 4 amb revisió transitiva limitada. No converteix diferències de contingut en defectes.

Separadament, les [59 entrades de la font #219](2026-10-28-font219-reconciliacio.json) es comparen una a una amb main i el manifest històric. Es registren també documents conservats com antecedents, contractes retirats i substitucions parcials. La igualtat del nombre d'entrades acredita cobertura del mapatge, no completitud funcional de la UC ni absorció íntegra de #219.

| Conjunt | Classificació i acció |
|---|---|
| Pàgina, JS, proxys, sessió i connexions canòniques | ADAPTATS; preservar guards, rutes locals, FULL/MINIMAL i separació WEB/GESTIO. Cap còpia del canal de codi-drive |
| Dependències de la pantalla | 44 obligatòries i 2 opcionals UC-005 presents a l'arbre. JA CONSOLIDADES per presència; això no és execució del gate |
| `guardarDadesFactura_Factures.php`, `anularFactura_Factures.php`, `descarregaFactura.php` | SUBSTITUÏTS per tombstones 410 o 405/410 i circuits SIF. Original feia writers/GET o Dompdf; no es restaura |
| `InvoiceQueryCriteriaValidator.php` | ADAPTAT sobre el blob canònic, sense regressió de ports anteriors |
| Redacció d'errors de `query.php` | PENDENT DE PROMOCIÓ al tall base → ADAPTADA EN AQUESTA BRANCA des de #219, amb el contracte HTTP actual |
| Preflight SIF de #219 | PENDENT DE PROMOCIÓ al tall base → ADAPTAT EN AQUESTA BRANCA |
| Cleanup de nonces / preflight Intranet antic | PENDENT DE DETERMINAR promoció/substitució completa, propietat i retenció; no necessaris per executar la cerca ordinària |
| Clients compartits i capacitats UC-005/049 | JA CONSOLIDATS en les parts de lectura examinades; revisió integral fora d'aquest lot |
| `Intranet.php` | PENDENT DE DETERMINAR completitud transitiva: dependència de context, monòlit de 1.495.831 bytes, blob `0d6b91ef0951d6eb0a6877965343b5a526ac960f`. No s'afirma lectura integral |

La lectura per Contents del monòlit va retornar contingut buit per la mida; això **no** prova que el fitxer sigui buit. Els adaptadors de cerca actuals ja eviten els writers del monòlit. No es modifica `original/` ni `codi-drive/`; no es promociona documentació antiga sense revalidar.

## Defectes de fronts compartits: pendents de codi, no de QA

El [detall de proves estàtiques](2026-10-28-defectes-compartits.md) fixa funcions, fragments, SHA i condicions. Cap dels fitxers següents ha estat modificat en aquest lot.

| ID | Defecte / evidència | Dependència |
|---|---|---|
| UC007-DEP-01 | `view_by_enrollment` converteix l'ID a int sense límit abans de signar-lo. El validador SIF ja no pot recuperar l'ID original perdut | Proxy `sifFactures.php`, #945 |
| UC007-DEP-02 | Diversos candidats legacy: JS envia `asc='asc'`; lector exigeix longitud 1 i `0/1`; 422 abans de SELECT | JS + `Uc001LegacyInvoiceLookup`, #945/#1363 |
| UC007-DEP-03 | MINIMAL conserva estats textuals però elimina booleans que usa el renderer; mostra anticipada «No» i pot etiquetar històrica/rectificativa com «Normal» | JS i contracte de projecció, #945/#1363 |
| UC007-DEP-04 | Generació/abort existeix a les primeres cerques, però no es propaga a detall i AJAX secundaris; una resposta antiga pot substituir la selecció vigent | JS, #945/#1363; cursa encara no executada |
| UC007-DEP-05 | `view` no valida envelope mínim ni UUID esperat com `search`; acceptaria un HTTP 200 malformat/discordant | Proxy/client/JS compartits; condició negativa, no prova que el productor normal l'emeti |

A més, CREATED encara anunciat al lector històric no equival a document servible per UC-080; cal reconciliar aquesta disponibilitat al front documental. Els dos assets absents de «Consulta alumne» queden vinculats als seus fronts, amb SHA i prova d'absència a la reconciliació de #219. `Uc007IntranetBoundaryTest` i `StudentEconomicMostrarAlumneBoundaryTest` encara llegeixen `codi-drive`; no són evidència d'existència dels assets canònics ni s'han executat. No s'afegeix un endpoint o wrapper alternatiu per esquivar la propietat dels fitxers. La revisió d'aquests defectes ha de preservar les evolucions de main posteriors a les fonts antigues.

La subsecció UC-007 de `sif/config/README.md` es corregeix en aquest mateix lot: proxy OFF amb HTTP 200/FEATURE_DISABLED, pàgina no preparada amb 503, descàrrega desactivada amb 503 i guard legacy que no admet bypass amb OFF. L'antic ordre d'activació es conserva marcat **SUPERAT com a procediment suficient**, perquè no inclou tots els pins/guards/autoritzacions. No s'han revalidat ni modificat les altres seccions de configuració.

## Proves d'aquest lliurament

Evidència nova: [resultats i SHA](../../05-proves-i-evidencies/UC-007/2026-10-28/results.json), [baseline del validador](../../05-proves-i-evidencies/UC-007/2026-10-28/criteria-baseline.log) i [candidata](../../05-proves-i-evidencies/UC-007/2026-10-28/criteria-candidate.log).

| Àmbit | Resultat | Interpretació |
|---|---|---|
| 16 tests de criteris sobre el validador original de main | 8 PASS / 8 FAIL esperats | Reproducció del defecte amb la prova nova; no és execució d'una suite històrica |
| Mateixos 16 tests sobre la correcció | 16 PASS / 0 FAIL | Validació pura i frontera de servei amb PDO sentinella |
| Preflight nou, configuració/metadata/CLI amb doubles | 48 PASS / 0 FAIL | Proves sintètiques, cap MySQL ni config real |
| Errors de consulta sobre l'endpoint original de main | 8 PASS / 9 FAIL esperats | Un defecte d'exposició de missatges, nou variants negatives |
| Mateixos casos sobre el catch corregit | 17 PASS / 0 FAIL | Endpoint/helper reals en fixture CLI aïllada; sense HTTP/HMAC real |
| Lint dels vuit PHP nous/modificats | 8 PASS / 0 FAIL | Exclusivament aquest lot; cap lint UC-080 ajornat |
| Comparació de blobs, inventari i dependències | PASS estàtic dins la mostra i els límits declarats | No certifica tota la intranet ni desplegament |
| Runners relacions legacy #444; UC-080 i regressions documentals #1376; crash #696 | NO EXECUTAT — AJORNAT EXPRESSAMENT | Es respecten els ajornaments, també quan inclouen proves locals |
| MySQL real, HTTP/HMAC, navegador, SMTP/AEAT/Redsys, hosting | NO EXECUTAT | Dades/configuració i acceptació posteriors |

Ordres reproduïbles dels tests nous (PHP amb mbstring i PDO):

    php sif/tests/run-uc007-query-criteria-no-db.php
    php sif/tests/run-uc007-query-preflight-no-db.php
    php sif/tests/run-uc007-query-errors-no-db.php

La prova de criteris compta mètodes de test, amb múltiples assertions i casos interns. El runtime usat és PHP 8.3.6 de 64 bits. No té pdo_mysql: el runner de preflight ho reconeix i no declara preparació efectiva de MySQL. No s'ha executat la suite global ni s'ha creat/migrat una BD.

**CI ajornada en publicar:** `sif-tests.yml` (blob `4c820ce676275c9299f24c7da3a4c30148d638c5`) i `sif-checks.yml` (`2b90d14b826359a2cbd2e6da7ca54bd8cac7f0c5`) reaccionen a `pull_request` amb `sif/**`, sense excloure drafts, i executarien la suite general; el segon també faria lint de tot SIF. Per respectar #444/#1376, el commit de lliurament porta `[skip ci]`. Els workflows no es modifiquen, no es llancen manualment i no se'n declara PASS. Aquesta marca suprimeix els triggers push/pull_request segons el [contracte de GitHub](https://docs.github.com/en/actions/how-tos/manage-workflow-runs/skip-workflow-runs); no cobreix altres tipus d'esdeveniment, ni equival a superar checks requerits. La PR continua draft i sense autorització de merge.

## Pendents, configuració i proves posteriors

**Codi/integració:** UC007-DEP-01..05, disponibilitat històrica CREATED, assets de Consulta alumne i proves que encara apunten a codi-drive, deltes no absorbits de #219/#715, retenció/neteja de nonces si es promou l'eina, i integració d'aquest lot quan s'autoritzi. Les quatre plantilles de configuració existeixen però encara difereixen dels exemples #219; no es copia una variable de retenció sense runtime vigent. El monòlit i la resta dels canals no es declaren auditats integralment. No hi ha una nova decisió fiscal pendent per corregir el validador o els missatges d'error; la política de retenció i les decisions dels circuits externs mantenen els seus propietaris.

**Configuració posterior:** mateix entorn INTRANET/PAY, URL i path signat coincidents, claus HMAC privades, mapatge dels rols reals i conjunts FULL/MINIMAL disjunts, aprovacions de blobs de sessió i credencials de lectura WEB/GESTIO separades. No s'ha inspeccionat ni canviat l'estat real dels flags al hosting: no s'activa cap flag o pin en aquest lot. Verificar PDO/MySQL, esquema, índex de request ID, rellotges/TLS i custòdia privada sense versionar secrets. El preflight no canvia cap d'aquests valors.

**Dades/postpujada:** relacions NULL/zero/buit/positives d'acord amb #444; originals i rectificatives encadenades/ramificades, múltiples factures per matrícula, receptor/participant compartits, factura abans del pagament, saldo/pagaments posteriors i coherència de documents/estats. Les comprovacions de dades no s'han substituït per fixtures.

**Proves d'entorn:** sessió/rol revocat, ACL FULL/MINIMAL, HMAC vàlid/invàlid/replay, errors de transport i ACK, paginació i visibilitat sota concurrència, múltiples candidats històrics, selecció ràpida al navegador, denegacions documentals i journal durable. Executar les verificacions ajornades quan correspongui segons #444/#1376/#696 i registrar SHA/entorn/resultats. Merge, migració, FTP, desplegament i activació requereixen autorització expressa.

## Vigència dels antecedents

**SUPERADA PARCIALMENT PER aquest dossier** la fotografia de 09–18/10 sobre integració de consulta, sessió, família fiscal, entorns i disponibilitat documental. Es conserven íntegres README/00/01/02, manifests, UML i proves històriques com a antecedents datats. No es promociona tot l'UML antic ni s'hereten els seus PASS. Les decisions de negoci vigents i els ajornaments expressos no queden superats.

**DOCUMENTAT:** aquest dossier i manifests. **IMPLEMENTAT EN BRANCA:** validació de criteris, redacció d'errors i preflight d'aquest lot. **INTEGRAT A MAIN:** només les peces prèvies identificades; aquest lot no fusionat. **PROVAT:** exclusivament proves noves indicades. **VERIFICAT AL HOSTING / DESPLEGAT:** no. El final de l'auditoria no és el tancament de la UC.
