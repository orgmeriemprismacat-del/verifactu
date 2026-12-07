# UC-035 · Desenvolupament del canal intern de consulta fiscal

> **Lot v2 conservat · SUPERADA PARCIALMENT PER** [la compleció amb auditor temporal](07-acces-auditor-i-complecio-2026-10-28.md) l'afirmació de dependència UC045/059 absent. Les regles de consulta segueixen vigents amb aquella ampliació de scope, traça, identitat i manifest revalidat. Les proves v2 pertanyen a `9fd69e3260cf097bd7bc4fd3d909aff67f48db13`; les fonts finals tenen [proves pròpies](08-proves-complecio-2026-10-28.md).

**Data:** 28/10/2026, Europe/Madrid. **Main revisat:** `ebc252d5fbe687741405b14262c1feddb821b272`. **Branca:** `audit/uc035-consulta-fiscal-20261028`, PR #1394. **Punt de partida publicat:** `03deeb92c473021d39c308dbf15e8e8676f65928` (primer codi: `33586683f87909274945c70abdd9b36b75d4806b`). L'estat remot efectiu, els commits nous i CI es fixen a la nota de publicació; cap afirmació d'aquest document equival a merge.

**Encàrrec:** [EXEC-UC035-DESENVOLUPAMENT-2026-10-28-02](../../../00-control/01-governanca/EXEC-UC035-DESENVOLUPAMENT-2026-10-28-02.md). Aquest lot desenvolupa els buits del primer lliurament, no es limita a canviar-ne l'etiqueta. **SUPERADA PARCIALMENT PER aquest document** la limitació del [contracte v1 històric](00-contracte-v1-historic-2026-10-28.md) quant a cerca, detall, paginació, verificació global, exportació, manifest i descoberta. Es conserven les proves originals amb els seus hashes.

## 1. Contracte revalidat i límit de l'estat

La font específica d'UC035 demana consulta per identitat de factura o registre, història fiscal, continuïtat de cadena, estat AEAT individual, camps autoritzats i traça d'accés. Els procediments §3.10.3 concreten període, estat AEAT, número i UUID; el panell §3.3/§3.7 exigeix detall tècnic/exportació i actor, instant, criteris, fitxer i hash. La política de seguretat §10 exigeix motiu, interval, tipus de dades i responsable autoritzador.

| Font revalidada a main | Blob |
| --- | --- |
| `documentacio-pendent-validacio/07-uml-integrat/uc-035-consultar-registre-cadena-estat-aeat.md` | `98e329ecec36c99c3040d537247e66e1e740373f` abans de les notes històriques de #1394 |
| `documentacio-pendent-validacio/03-canvis-pendents/10-procediments-intranet-ecommerce.md` | `5140f8c4599db5f632b09dd9d68cc6a30159474e` |
| `documentacio-pendent-validacio/04-estat-final/25-panell-sif-pay-prisma.md` | `f6b3e530eb316d0f6bfead10800dbc83144910e6` |
| `documentacio-pendent-validacio/05-governanca-operacio/21-seguretat-permisos-accessos.md` | `bef470424ce9a429def998236f1263997d322787` |
| `documentacio-pendent-validacio/07-uml-integrat/uc-059-concedir-caducar-revocar-acces-auditor.md` | `0e13dab2dc4010c314b4e58f332402d27107d316` |

El recorregut executable és **Intranet interna autoritzada → bridge propi → API interna PAY → lectura/auditoria → Intranet**. Es completa aquest desenvolupament amb proves locals. La concessió temporal i restringida d'accés a un auditor extern segueix sent una dependència de codi/decisió d'UC045/059, que a main és disseny; no es reclassifica com a mera comprovació d'entorn. Un rol de lectura, un UUID o un grant PDF UC080 no satisfan aquella concessió. L'endpoint no accepta ni inventa grants del navegador i denega l'accés sense abast intern explícit.

La descàrrega implementada és una **exportació de la consulta/pàgina seleccionada**. Conté el detall i transport paginats que declara, sense fingir una exportació completa de totes les pàgines. El paquet fiscal complet per període, la custòdia privada, documents i el cicle de descàrrega són UC037/084. Aquesta distinció és visible a l'UI, al fitxer i a l'auditoria.

## 2. Matriu de cobertura del desenvolupament

| Requisit del recorregut | Implementació i criteri verificable |
| --- | --- |
| Cerca per UUID, ID, número, període i estat | `FiscalAuditInput` i repositori v2; SQL parametritzat, criteris combinables, número exacte, dates inclusives de `factura_registres.DATE_CREATED` |
| Estat del registre, no resum de factura | Filtre `r.ESTAT_AEAT`; la presentació manté separats factura, cobrament, transport i resultat individual |
| Història ALTA/ANULACIO/SUBSANACIO | Pàgines ordenades per ordre fiscal global, continuació autenticada; cap límit total de 1.000 a la UI v2 |
| Detall inequívoc | ID decimal canònic, factura real, digest i predecessor, resposta individual i snapshot tècnic sanejat |
| Col·leccions grans | Cues i intents tenen cursors independents per ID; la prova supera 2.000 cues i 5.000 intents d'un sol registre |
| Corrupció de vinculacions | `BOUND`, `OTHER_RECORD`, `INVALID`; una referència impossible no s'atribueix al registre obert ni desapareix silenciosament |
| Integritat local i Huella | Reutilitza el projector, `HashCalculator`, `RecordHash` i `RecordFactory::identity`; no hi ha un segon algorisme fiscal |
| Cadena global exhaustiva | Lots de 200 en una sola transacció; comprova recompte, ordre, identitat, digest, predecessor i cap de totes les files |
| Evidència tècnica | Camps congelats autoritzats, SHA256 dels bytes JSON/XML persistits, presència i límits explícits; sense XML cru ni regeneració |
| Exportació de consulta | JSON del servidor, motiu obligatori, selecció exacta, responsable, rol, instant, bytes/hash, auditoria confirmada abans de la resposta |
| Autorització interna | Sessió/menú/rol existents + intersecció explícita amb `SIF_UC035_INTERNAL_READ_ROLES`; buits deneguen |
| Auditoria i fallades | HMAC/claim durable; una transacció per consulta; relectura exacta del journal d'accés i commit confirmat |
| Recuperació | Reconsulta amb requestId nou; cursor invàlid/vençut o ancoratge canviat exigeix reinici; cap retry AEAT implícit |
| Descoberta | Entrada del menú existent, landing UC035 autoritzada i enllaç a la nova pàgina, sense executar el panell UC009 |
| Paquet | Unió additiva de 12 paths al manifest PAY; dependències SIF i Intranet identificades, font canònica, cap runtime en codi-drive |

No es creen factures, assentaments, pagaments, rectificatives, anul·lacions, subsanacions, incidents, outbox o correus. Una comprovació d'integritat no és certificació externa de la cadena ni recepció AEAT. Les decisions vigents de retry, REVIEW/HOLD i DEAD_LETTER romanen als executors UC054/077.

## 3. Rutes efectives

| Entrada/component | Comportament |
| --- | --- |
| `GET /sif-registres-aeat.php` | El gate UC009 anterior es conserva. Si UC035 està explícitament habilitat en DEV/TEST, el helper propi comprova el mateix menú/sessió/rol i presenta només un enllaç de consulta |
| `GET /sif-registre-fiscal.php` | Pàgina v2 amb cerca, història, registre, cadena i exportació. Gate abans de sessió; deep links per UUID o registre |
| `intranet/js/sif-fiscal-workspace.js` | Únic consumidor carregat per la pàgina actual; rebuig de respostes fora de contracte, IDs exactes, cancel·lació i descàrrega validada |
| `POST /ajax/sif/sifFiscalAudit.php` | Same-origin, JSON, sessió, grant canònic, CSRF, allowlist d'operacions/camps; actor/rols/URL/ruta exclusivament del servidor |
| `SifFiscalAuditClient::request()` | v2 sobre el transport HMAC existent, ruta fixa, timeout màxim canònic de 30 s; `query()` conserva la v1 |
| `POST /api/fiscal-records/query.php` | Loader privat, flag/entorn, cos màxim 8.192 bytes, HMAC i claim antireplay abans d'entrar al servei |
| `FiscalAuditReadService::read()` | Frontera comuna d'autorització, scope intern, snapshot, journal i commit; també protegeix la compatibilitat v1 |
| `FiscalAuditWorkspaceService` | Orquestració de les cinc operacions, continuacions, selecció i exportació |
| `FiscalAuditWorkspaceRepository` | Només SELECT, keyset i màxim 101 files per lectura de pàgina; no OFFSET ni arrodoniment de BIGINT |
| `FiscalAuditChainVerifier` | Scan complet dins del snapshot del caller; cap resposta parcial etiquetada PASS |

Els paths objectiu antics `GET /api/fiscal-records` o `/api/exports` no es promocionen com si fossin controladors existents. La implementació concreta aquestes lectures dins de la ruta POST interna signada. El contracte v1 `{uuid_factura}` es manté per compatibilitat i segueix acotat a 1.000/2.000/5.000; la UI operativa utilitza v2 i les seves continuacions.

### Entrades v2

```json
{"action":"search","filters":{"number":"A-2026-001","from":"2026-10-01","to":"2026-10-31","aeat_state":"REJECTED"},"limit":25}
{"action":"history","uuid_factura":"11111111-1111-4111-8111-111111111111","limit":25}
{"action":"record","record_id":"9007199254740993","limit":25}
{"action":"chain"}
{"action":"export","query":{"action":"record","record_id":"9007199254740993","limit":25},"reason":"Revisió interna de la remissió"}
```

UUID v1–5 i variant RFC normalitzats a minúscules; ID com a **string** positiva sense zeros inicials fins a `9223372036854775807`; `limit` enter 1–100, per defecte 25. Cursors opcionals (`cursor`, `queue_cursor`, `attempt_cursor`) omesos quan no existeixen, mai `null`. Desconeguts, tipus incorrectes, controls Unicode, dates inexistents/rangs inversos i motiu buit es rebutgen. El màxim `9999-12-31` té un límit inclusiu que no avança fora del domini de data SQL.

El període s'aplica literalment a la data desada a `DATE_CREATED`, un DATETIME sense offset (`STORED_DATETIME_NO_OFFSET`); no se'n converteix ni se n'inventa el fus. `ConnectionFactory` canònic no fixa la zona de la sessió SQL. La qualificació posterior ha de documentar el rellotge efectiu dels escriptors/BD. En canvi, `queried_at` és l'instant de consulta amb offset explícit Europe/Madrid, produït pel servei. No es confonen els dos conceptes.

## 4. Snapshot, paginació i integritat

Cada petició autenticada obre una transacció pròpia. A MySQL, `SET TRANSACTION ISOLATION LEVEL REPEATABLE READ` s'exigeix abans de començar. No es reaprofita una transacció del caller. Qualsevol lectura fallida, auditoria incerta o commit no confirmat impedeix retornar dades/fitxer.

La primera cerca/història ancora l'últim ordre, hash i ID fiscal. La primera pàgina no imposa un límit inferior positiu que amagui files corruptes. Les següents pàgines continuen per la parella exacta `(FISCAL_ORDER, ID)` fins a l'ancoratge; es revalida existència/identitat/hash d'aquest registre. Les cues/intents tenen límit superior d'ID propi i continuació separada, també capaç de travessar claus persistides zero/negatives. Aquestes claus només serveixen al cursor intern: el DTO les presenta com a anomalies, sense convertir-les en identitats fiscals vàlides. `anchor.valid=false` fa explícit un ancoratge malformat; els hashes que no són digests hexadecimals es redacten i es comparen internament per empremta. Cap fila anòmala s'omet d'una col·lecció declarada completa.

Els registres afegits després del límit superior no s'insereixen dins aquella navegació. El cursor HMAC, amb domini `uc035.cursor.v1`, venç al cap de 900 s i està vinculat a actor, rols, entorn, scope, operació, col·lecció, filtres i límit; no és una autorització. Els paràmetres BIGINT de selectors i continuacions es converteixen explícitament amb `CAST(? AS SIGNED)`: no es depèn d'una conversió implícita string/nombre que pugui perdre precisió. És una mesura de codi revisada contra la documentació primària [MySQL 8.0, conversió de tipus](https://dev.mysql.com/doc/refman/8.0/en/type-conversion.html) i [CAST](https://dev.mysql.com/doc/refman/8.0/en/cast-functions.html); no substitueix una prova executada en MySQL.

**Els estats AEAT i de transport són vius entre peticions.** L'ancoratge fiscal no congela canvis de resposta/retry. Cada pàgina porta instant, abast, límit i indicador de continuació. Un filtre AEAT pot tenir resultats diferents si l'estat canvia; una nova consulta inicia un nou tall. No es promet un snapshot transaccional únic entre peticions. La UI no acumula pàgines per afirmar que ha verificat tota la cadena.

La verificació `chain` fa el contrari: recorre tots els registres dins d'**una sola transacció**, per lots interns de 200. Llegeix cap/últim/recompte al mateix snapshot, comprova ordre global des d'1, digest congelat, identitat real de factura, predecessor real, Huella quan disponible, recompte final i cap. Una factura corrupta no adjacent a la seleccionada també fa fallar la comprovació. No fa reparacions.

| Indicador | Significat exacte |
| --- | --- |
| `PAGE_AND_GLOBAL_NEIGHBOURS` | Història d'una pàgina i predecessors globals; `full_chain_verified=false` |
| `RECORD_AND_GLOBAL_NEIGHBOURS` | Registre individual i predecessor; `full_chain_verified=false` |
| `GLOBAL_SNAPSHOT`, `complete=true`, `status=PASS` | Scan exhaustiu satisfactori; únic cas `full_chain_verified=true` |
| `GLOBAL_SNAPSHOT`, `complete=true`, `status=FAIL` | Scan complet que ha detectat anomalies; no integritat verificada |
| `complete=false` | Scan no exhaustiu/keys inconsistents; mai PASS global |
| `NOT_APPLICABLE` | Cadena buida amb cap coherent; no s'inventa verificació de registres inexistents |

Els errors globals retenen com a màxim 100 mostres `{code,fiscal_order}` i un recompte total exacte; `issues_truncated` és explícit. No inclouen UUID/número/identitat d'altres factures. La manca del snapshot AEAT històric és `NOT_AVAILABLE`, avís que limita aquella comprovació; no equival a acceptació. Els digests del mateix magatzem no detecten una substitució coherent de tota la font ni són una prova externa.

## 5. Detall, transport i evidències

La factura es projecta amb UUID, número i els tres estats persistits. Cada registre conserva el seu estat/resposta, hashes, dates, quatre comprovacions d'integritat i avisos. Una rectificativa amb UUID propi es consulta separadament, sense agrupar per número llegat o relació comercial.

Les pàgines de transport tenen abast **factura**, explícit a l'UI. Per poder veure cues malformades/intents orfes, no s'oculten abans de projectar-los. `BOUND` exigeix UUID+ordre+payload complet i vincle coherent intent→registre→cua. `OTHER_RECORD` pertany a un altre registre de la mateixa factura; no s'atribueix al que està obert. `INVALID` conserva un marcador: ID només si és decimal canònic positiu, `null` si és invàlid, sense fer passar una resposta aliena per pròpia. JSON trencat, ordre fora d'INT64 i FK d'intent nul·la són casos coberts.

`FiscalAuditEvidenceProjector` mostra metadades del snapshot i imports exactes disponibles, sense recalcular-los ni arrodonir floats. Els hashes de `PAYLOAD_JSON` i `AEAT_RESPONSE_JSON` són dels **bytes retornats per PDO**; MySQL JSON pot normalitzar-ne la representació. No són `HASH_FACT` ni la Huella AEAT. L'evidència XML prové exclusivament de `factura_registres.XML_PAYLOAD`, columna del DDL canònic; s'indica presència, bytes i SHA256 amb `verified=false`. No es reconstrueix XML ni es llegeixen fitxers privats d'`EvidenceStore`.

No s'exposen NIF, noms, contactes, participants, tokens, XML/JSON cru, paths privats o errors lliures. Les fonts retornades poden ser `NOT_READ`, `ABSENT`, `RECORDED` o `INVALID`. Una empremta de bytes persistits no acredita enviament, custòdia completa o recepció AEAT.

## 6. Exportació amb traça abans del lliurament

L'operador selecciona una consulta/pàgina i introdueix un motiu de 1–240 caràcters. El servidor **torna a autoritzar i llegir** aquella consulta; la descàrrega pot reflectir un estat AEAT més recent que la pantalla. El fitxer JSON versionat `uc035.export.v1` inclou només la projecció autoritzada, scope `SELECTED_QUERY_PAGE`, criteris, selecció exacta i metadades del responsable/rol/instant/request.

La selecció inclou IDs de registres/cues/intents, ordre anterior de pàgina, ancoratge i indicadors de continuació. El hash del query normalitzat distingeix continuacions sense conservar el token. Els cursors s'eliminen del fitxer i de les metadades d'auditoria. No s'elimina l'avís de dades pendents d'altres pàgines.

Es calculen filename segur (`uc035-<request UUID>.json`), nombre de bytes i SHA256 del contingut exacte UTF-8. `EXPORT_FISCAL_QUERY` registra aquests valors, motiu, criteris, selecció, responsable i rol. `authorized_by` és l'operador intern amb permís explícit que autoritza la seva exportació; no s'inventa un segon aprovador. El journal es rellegeix semànticament, incloent objectes JSON reordenats per MySQL, i es confirma el commit abans de lliurar `content`.

El navegador verifica versió, correlació de consulta, metadades, bytes i SHA256 abans de generar el Blob. Un canvi de consulta, tancament, cancel·lació o resposta tardana invalida també la descàrrega. Si falla la lectura, l'auditoria, el commit o la validació del fitxer, no es lliura un arxiu aparentment vàlid. No hi ha custòdia d'export UC037/084 ni enviament per correu implícit.

## 7. Errors i recuperació

| Error | Efecte i recuperació |
| --- | --- |
| Flag OFF, entorn diferent, paquet/loader incomplet | 503 genèric abans de dades. Revisar només en l'entorn autoritzat |
| Sessió/menú/rol o scope intern absent | 401/403; cap grant creat. Rellegir sessió/permisos o configurar la llista interna explícita |
| Same-origin/CSRF | 403 al bridge abans de PAY; renovar la pàgina/sessió |
| Mètode/content type/cos | 405/415/413; límit v2 8.192 bytes; la petició v1 segueix limitada a 1.024 |
| Input/cursor malformat, fora d'abast o vençut | 422 auditat al servei; iniciar nova consulta, sense ampliar abast |
| Ancoratge fiscal desaparegut o canviat | 409 `STALE_QUERY` auditat; començar un tall nou |
| Registre/factura absent | 404 auditat, diferent de cerca vàlida sense resultats |
| Dades corruptes però lectura fiable | Diagnòstic FAIL/INVALID; no reparació ni acceptació inventada |
| SQL/claim/auditoria/commit fallit o incert | 503, sense dades ni fitxer parcial |
| Timeout/resposta perduda | Reconsulta explícita amb requestId nou; pot existir una traça anterior confirmada, però no cap escriptura fiscal duplicada |
| Resposta antiga | Ignorada per generació de consulta/AbortController; no reobre detall ni dispara descàrrega |

La UI té etiquetes, missatges d'estat, focus i taules amb abast. La verificació global mostra espera/cancel·lació, sense percentatges ficticis ni PASS abans de completar. Les proves Node són de contracte/DOM simulat; no es presenten com a navegador real.

## 8. Consolidació i altres fronts

La [matriu v2 per fitxer](../../05-proves-i-evidencies/UC-035/2026-10-28-v2-consolidacio.json) fixa 53 elements: 30 ja consolidats a main i sense canvis, 22 adaptats en la candidata i un consumidor substituït però conservat. Cada entrada separa blob de main, branca anterior, versió actual, codi-drive/original quan correspon i integració efectiva. No resta una promoció necessària des de codi-drive dins d'aquest recorregut; la integració de la candidata a main continua pendent.

La comparació amb codi-drive/original del primer lot continua vigent: no existeix allí aquest workspace v2 complet per promocionar literalment. El codi propi és una adaptació al nucli canònic; ser diferent de la font no el fa incorrecte. No s'han modificat les fonts de procedència.

- **Ja consolidats:** autenticador, journal antireplay, `SifAuditEventRepository`, hashes, actor/sessió/menú i transport HMAC, `InternalInvoiceScopeResolver` (blob `9b684ed9da47c893265ac65fc1ebaf107f480f27`). Es reutilitzen, sense implementació competidora.
- **Adaptats:** lector/projector/servei/handler propis de #1394 i client/bridge/pàgina; compatibilitat v1 preservada, UI v2 com a consumidor vigent.
- **Nous i pendents d'integració des de #1394:** repositori workspace, input, cursor, scope, verificació global, evidència tècnica, workspace JS, descoberta i proves.
- **Substituït com a consumidor de pàgina:** JS v1, conservat per compatibilitat/regressions; no s'esborra l'històric.
- **Dependències no implementades:** grant temporal extern UC045/059; paquet/custòdia completa UC037/084. No s'atribueixen al lector intern.

El manifest `sif/config/pay-domain-deployment.json` conserva les 1.291 entrades anteriors en el mateix ordre i tota la resta de metadades, amb 12 addicions UC035. Les PR propietàries #1099 (`701d17a22eb9cf5f3315e412dcbe052151b95132`), #1339 (`592e5dee6f3f5457bdf834d46670112eae9a34a6`) i #1298 (`6075d2e4e5e9cd04a02f7d79fefb25cc39ed3dd7`) no contenien aquests paths; no se n'importen manifestos antics.

La descoberta afegeix només el helper propi al fitxer que #995 i main comparteixen exactament (`ba3d92dca986b129b70c18ad0686f61e68f3addf`). El gate UC009 i la resta del fitxer romanen idèntics. Els dos errors de respostes tardanes del JS compartit segueixen documentats amb la sonda original i les PR propietàries #975/#995: aquest canvi no els reimplementa ni els declara corregits. La nova entrada no carrega el JS operatiu compartit.

## 9. Proves i estat posterior

Les execucions i hashes actuals es fixen a [l'evidència v2](../../05-proves-i-evidencies/UC-035/2026-10-28-v2-resultats.json). Inclou regressions del primer lot, nous contractes, servei real SQLite, HMAC, HTTP local amb dobles d'identitat/transport i DTO reals consumits pel JS. Els FAIL intermedis i les seves correccions es conserven; no es reciclen PASS del codi anterior.

No s'han executat MySQL/locking real, identitat/menú de la BD real, Apache/proxy/TLS real, navegador amb motor gràfic, AEAT, SMTP o hosting. CI remota és un estat separat i no es canvia a PASS quan no hi ha passos/logs executables. No hi ha deploy, FTP, merge, migració o activació.

La preparació posterior requereix el paquet integrat, DDL existent comprovat, permisos SELECT de les taules fiscals i INSERT+SELECT dels dos journals, menu/grants existents únics, llistes de rols explícites, URL HTTPS del mateix entorn i secrets del canal privat. L'exemple queda OFF i buit de secrets. L'entorn continua ajornat expressament fins que la responsable completi la compra, pugi el codi i faciliti l'accés. No es torna a demanar ni s'intenta aquell accés durant aquesta tasca.
