# UC-007 · Auditoria i consolidació de consulta i documents — 14/10/2026

## 1. Abast, tall i criteri vigent

Encàrrec nou d'auditoria: consulta interna d'una factura, cerca per receptor/participant/relació/UUID, família fiscal i descàrrega UC-080; inclou les dependències de lectura UC-001, UC-002, UC-004, UC-005/074 i UC-055/078, no la implementació dels seus emissors o workers. **No és una certificació de tota la intranet, del fallback històric complet ni dels portals UC-102/126.**

`main` revisat i reconsultat: **78e6878c15b86092f80fc294c69df74a97a77d6c**, arbre **b67889ed369c932ac3bc1830112b423cca759050**. Les dues fonts PHP modificades i les dependències executades s'han reconstruït a partir del connector i contrastat amb els SHA de blob Git; no hi ha checkout complet ni connexió als servidors.

Consultats AGENTS, els apartats pertinents del registre canònic, el protocol **DEC-GOV-2026-10-11-01**, README de repositori/documentació/intranet/SIF, configuració d'entorns i plantilla de PR. Consultada també **DEC-INTRANET-CODI-COMPLET-2026-10-14-01** a #843, head `8489d15f885dc17a0d3e16dc3b6da3d1369de8b0`: acord documentat en branca, encara no integrat. No se'n copia la modificació d'AGENTS/registre, propietat d'un altre front.

Regla conservada: el SIF és autoritat fiscal; la consulta no emet, rectifica, cobra ni regenera documents. FULL/MINIMAL deriva dels rols autenticats al servidor. Una cerca fallida no és prova d'absència de factura. La descàrrega exigeix autorització, custòdia privada i hash coherent; l'auditoria d'accés és un efecte permès, diferent d'una escriptura fiscal. Aquest lot aplica aquestes fronteres existents, no aprova una regla comercial/fiscal nova.

## 2. Implementació integrada, branca i fonts

| Peça | Tall i estat verificat | Tractament |
| --- | --- | --- |
| #822, unió consulta/sessió/PDF | Head `727fdab89f820796c3479daea627d61f4104cc33`; merge `fbc71c1bfe1163e832554ed49f8be50552ae08b2`; fusionada | Conservar main; no repetir #645/#696/#816 |
| #219, font històrica | `76b56becc96be1188cefa5aae77256a5b5f7f654`; tancada sense fusió global | Port mínim de PrivateDocumentStore; no absorbir 59 fitxers ni restaurar rutes antigues |
| Canvis d'aquest lot | Branca `audit/uc007-read-boundary-consolidation-20261014` | Dos PHP de runtime, un runner, dossier/índex/manifest/evidència; no són main per haver-se publicat |
| #715 | Seguiment obert | No es tanca: el lot no absorbeix tots els deltes històrics |
| Scripts operatius històrics | `sif/scripts/preflight-invoice-query.php` i `sif/scripts/cleanup-internal-api-requests.php`: 404 al SHA fixat | Absents en aquestes rutes, no prova d'absència de tota verificació o anti-replay. Promoció/substitució pendent de determinar |

**SUPERADA PER aquest tall, amb abast limitat:** les seccions d'estat de README/00/01/02 del dossier de 09/10 que presentaven els proxies, la paginació autoritzada o la família fiscal com a pendents de portar; i l'estat candidat de la nota de consolidació del 13/10, avui integrada per #822. No es reescriuen aquests antecedents ni es converteixen els seus tests històrics en proves actuals. L'UML antic és una font, no la fotografia operativa actual.

## 3. Recorregut real revisat

### Entrada i identitat

`intranet/alumnes-factura.php` aplica `Uc001InvoicePageCutoverGate`, GET-only i sessió/permís de lectura. El guard exigeix inventari, JS i tombstones fixats, flags explícits i aprovacions de blobs de sessió. UC-005 és una capacitat opcional: consultar no exigeix permís de rectificar ni crear un token CSRF de rectificació. El JS fixat és `38787edc91fa63657fc6f551d97f86b452448188` i no es modifica.

El JS carrega `/ajax/mostrarMain.php`, envia cerques POST JSON a `/ajax/alumnes/sifFactures.php`, i obre el detall amb `action=view`. La lectura del JS és parcial i focalitzada en aquestes funcions; no s'ha executat al navegador ni revisat tot el seu codi llegat. La resposta d'error SIF es mostra com a error; només una cerca buida satisfactòria o `FEATURE_DISABLED` pot derivar al fallback llegat. Les respostes de cerca obsoletes s'ignoren mitjançant generació/abort en el tram revisat; no s'extrapola aquesta garantia a tots els AJAX de detall/llegat.

El proxy exigeix flag exacte `1`, POST, mateix origen, `Uc001ReadChannelGate`, destí SIF aprovat i `SifInvoiceReadContext`. Aquest últim recarrega el bootstrap de sessió i valida actor/permís; no confia en un scope rebut del navegador. Els guards actuals restringeixen el canal a development/test, amb HTTPS a pay-dev o HTTP local de test explícit. Sense aprovacions/configuració, 503; flag UC-007 apagat, `FEATURE_DISABLED` sense executar el servei.

### Cerca i detall

`SifInternalApiClient` signa mètode, ruta, temps, request id, actor, rols i hash del cos. `/api/factures/query.php` autentica amb `InternalApiAuthenticator` i reclama l'identificador anti-replay, després resol el scope via `InvoiceQueryGateway`/`InternalInvoiceScopeResolver`. L'authenticator ha estat llegit; el detall intern del repositori de claims i la prova HTTP/BD queden pendents.

`InvoiceQueryService` obté candidats de `InvoiceReadRepository`, aplica autorització/projecció **abans** de comptar la pàgina i calcular `has_more`. El bucle per lots i l'OFFSET existeixen; no se'n certifica cost o consistència concurrent. El repositori resol ancestres i família fiscal transitiva amb conjunt de visitats, sense reescriure `fact_rels`. Manté `latestPdfStatus()` i `findReconciliationPayments()`; no es reintrodueix el repositori antic de #219.

Cerca de participant: el proxy consulta el receptor fiscal al SIF i, per DNI/correu, les inscripcions WEB mitjançant `ConnexioWeb`/`InvoiceReadDatabaseConnection` (SELECT preparat, AND si hi ha ambdues identitats, límit 201); després consulta `SOURCE_TYPE=INSCRIPCIO` al SIF. Deduplica per UUID i conserva ordenació, límit i `has_more`. `view_by_enrollment` diferencia 0 (`NO_SIF`), 1 (`VIEW`) i N (`MULTIPLE`); truncament conegut produeix 422 i demana acotar/revisar, no escull una factura arbitrària.

Persistència consultada: `factura`, `factura_linia`, `fact_rels`, `factura_rectificacio`, `payment_transaction`, `payment_allocation`, `factura_registres`, `sif_audit_event`, `factura_documents`, `document_job`; WEB `inscripcions` només per identitat. FULL mostra la projecció completa; MINIMAL conserva identificadors/estats però no imports, receptor, línies, pagaments ni documents. L'accés extern no queda validat pel scope intern global.

### Documents i notificacions

`/ajax/alumnes/sifDocument.php` fa POST autenticat al client documental i `/api/documents/download.php`. `ResolvedDocumentAuthorizationPolicy` exigeix FULL; MINIMAL no pot descarregar bytes. `InvoiceDocumentAccessService` verifica factura/document/policy, permet els estats previstos pel seu codi (`CREATED`, `READY`, `ARCHIVED`), llegeix custòdia i registra ALLOWED o FAILED/DENIED. No confondre aquesta llista amb el READY estricte del consumer de notificacions proposat a #841.

`PrivateDocumentStore` verifica arrel privada, realpath, contenció, fitxer llegible, mida i SHA-256. Una absència o estat no disponible no encola ni genera PDF. `latestPdfStatus` retorna estat del job, o READY per PDF custodiat sense job, o NOT_ENQUEUED; no duplica un document immutable.

El proxy documental ja rebutja bytes buits, mida excessiva i tipus MIME inesperat, i saneja el nom de fitxer. La correcció d'aquest lot es fa també al lector SIF per evitar un fals ALLOWED/OK intern. La integració completa de `SifInternalDocumentClient`, el transport HTTP i la persistència real de l'auditoria no han estat executades.

UC-007 no crea avisos de pagament. #841 és un consumidor privat separat de `notification_outbox`, encara en branca; #862 aporta el productor GRUP d'un altre recorregut. No es duplica el consumer, no s'envia SMTP i no es declara «notificacions completes» per haver corregit la lectura de bytes.

## 4. Defectes reproduïts i consolidació executada

| Defecte | Reproducció sobre main | Correcció a la branca |
| --- | --- | --- |
| D1 · Document buit acceptat al SIF | Fitxer buit amb SHA-256 del buit: `readVerified` retorna 0 bytes. Estàticament, el servei d'accés arribaria a ALLOWED/OK; el proxy navegador ja ho rebutjava | Port exacte del blob `e63dc9b99e47132b35905ef5a51bb93eb1bac6f5` de #219: mida <= 0 retorna 503. Mateixes proteccions de main, sense tocar auditoria o generador |
| D2 · Cerca incompleta convertida en buit/NO_SIF | `mergeInvoiceSearchResponses` transforma `HTTP 200, ok=false` sense resultats en `ok=true, count=0`. El camí d'inscripció també substituïa resultats absents per [] | `assertUc007InvoiceSearchResponse` abans de resoldre inscripció, en cerca directa i en cada resposta fusionada: 200, ok=true, llista, count coherent, has_more booleà i UUID no buit/no duplicat. Errors 4xx/5xx conserven el mapatge; contracte invàlid produeix 502 |
| D3 · Lectura WEB fallida interpretada com a parcial vàlida | Statement simulat retorna ID 42 i després false: main retorna [42] com si fos EOF | Diferenciar false de null, comprovar execute/store_result/bind_result, rebutjar 503 i tancar statement amb finally; conservar límit 201/422 i consulta preparada |

D2/D3 són adaptacions del proxy **canònic**, no un segon client o lector. `SifInternalApiClient.php` queda intacte perquè el modifica #852. No s'han canviat SQL, permisos, emissió, cobraments, flags, pins, `original/`, `codi-drive/` ni destinacions de desplegament. El nombre de proves negatives no és el nombre de defectes independents.

## 5. Inventari de consolidació i límits

El [manifest](2026-10-14-auditoria-manifest.json) fixa els blobs llegits i la profunditat de revisió. Classificació per al recorregut, no certificació de tota la carpeta:

| Fitxer o conjunt necessari | Classificació | Acció / límit |
| --- | --- | --- |
| `intranet/ajax/alumnes/sifFactures.php` | ADAPTAT | Còpia `codi-drive/intranet-actual/ajax/alumnes/sifFactures.php` revisada completa; conserva strict flags, guards, sessió lleugera, límit del cos/tipus de main. Afegeix D2/D3 |
| `intranet/ajax/alumnes/sifDocument.php` | JA CONSOLIDAT / ADAPTAT | Contrast complet amb la còpia homònima codi-drive: la canònica és més estricta en sessió, ID, MIME i bytes. No sobreescriure-la |
| `sif/src/Service/PrivateDocumentStore.php` | PENDENT DE PROMOCIÓ → ADAPTAT EN BRANCA | D1 portat de #219, blob exacte. Dependència SifException ja integrada |
| APIs SIF query/download, QueryService, ReadRepository, scope/visibility/document policies, DocumentAccessService | JA CONSOLIDATS | Lectura estàtica; proves d'integració no executades. Es conserven les millores actuals |
| `SifInvoiceReadContext`, `Uc001ReadChannelGate`, `Uc001InvoicePageCutoverGate`, `ConnexioWeb`, `InvoiceReadDatabaseConnection` | JA CONSOLIDATS | Codi revisat; aprovacions, permisos i sessions reals encara no verificats |
| `alumnes-factura.php` i `js/alumnes-factura.js` | JA CONSOLIDATS; VERIFICACIÓ PARCIAL | Pàgina llegida completa; JS focalitzat. Es reutilitza l'inventari existent del gate; no inventar un segon paquet ni declarar tot l’inventari de recursos verificat |
| `SifInternalApiClient.php` | JA CONSOLIDAT / ADAPTAT | Constructor i transport de consulta llegits; mètodes d'altres UC fora d'abast. No tocar pel front #852 |
| `InternalApiAuthenticator.php` | JA CONSOLIDAT | Codi llegit, nonce claim existent. No s'ha executat autenticació completa |
| `SifInternalDocumentClient`, gateway, bootstrap/ACL i repositoris de claims/auditoria | PENDENT DE DETERMINAR COMPLETITUD TRANSITIVA | Wiring localitzat; no s'ha contrastat cada cos ni la seva execució en aquest lot. No es classifiquen com a absents |
| Fallback llegat, `mostrarMain`, menús/CSS/altres AJAX i AL-16/17/18 | PENDENT DE DETERMINAR COMPLETITUD TRANSITIVA | Rutes/dependències identificades al JS/gate, no auditades en bloc. Mutadors fiscals retirats no són candidats a restaurar |
| Scripts preflight/cleanup històrics | PENDENT DE DETERMINAR substitució/promoció | Absència exacta de les dues rutes verificada; existeix gate de preflight de pàgina. Cal contrastar comportament, retenció i impacte abans de portar scripts |
| Històric `original/` i fitxes/UML anteriors | CONSERVAT / no promocionat | No cal recuperar-lo per als dos deltes canònics; no s'ha revalidat tot original ni traslladat documentació antiga |

Les diferències respecte de codi-drive són adaptacions justificades, no defectes per si soles. No es conserva una dependència runtime de codi-drive per a cap fitxer modificat.

## 6. Proves executades i reproduïbilitat

PHP CLI **8.4.24**, fonts de la mostra verificades per hash Git. Resultat complet a [results.json](../../05-proves-i-evidencies/uc007-read-boundary-20261014/results.json).

```sh
php -l intranet/ajax/alumnes/sifFactures.php
php -l sif/src/Service/PrivateDocumentStore.php
php -l sif/tests/run-uc007-read-boundary-no-db.php
php sif/tests/run-uc007-read-boundary-no-db.php
```

| Prova | Resultat d'aquesta execució | Què acredita |
| --- | --- | --- |
| Runner nou, codi corregit | **52 PASS / 0 FAIL** | Bytes temporals reals, funcions reals del proxy, doubles de statement; inclou una comprovació estàtica de wiring |
| Mateix runner sobre els dos blobs originals | **24 PASS / 28 FAIL esperats** | Regressió reproduïda; no són 28 defectes diferents ni un resultat de CI |
| `InternalInvoiceScopeResolverTest` existent, cinc mètodes | **5 PASS / 0 FAIL** | Resolver, SifException i Assert reals, tots amb blob Git exacte; sense stubs per a aquests quatre fitxers |
| Lint dels PHP modificats i fonts locals executades | **PASS** | Sintaxi de la mostra, no lint de tot el repositori |
| MySQL, suite global, HTTP/navegador, SMTP, AEAT, renderer/crash | **NO EXECUTAT** | No hi ha PASS d'entorn ni CI inferida |

Per repetir els cinc tests existents des del checkout:

```sh
php -r 'require "sif/src/Exception/SifException.php"; require "sif/src/Service/InternalInvoiceScopeResolver.php"; require "sif/tests/Support/Assert.php"; require "sif/tests/Unit/InternalInvoiceScopeResolverTest.php"; $t = new Prisma\Sif\Tests\Unit\InternalInvoiceScopeResolverTest(); foreach (get_class_methods($t) as $m) { $t->$m(); echo $m . " PASS\n"; }'
```

El runner nou és CLI, usa fitxers sintètics temporals i carrega el proxy amb el flag local apagat abans d'entrar en autenticació/connexió; restaura l'entorn local després. No carrega secrets, no accedeix a cap BD ni activa flags de servidor. El test de mysqli és un doble: no acredita els errors del driver real. La prova de wiring és estàtica, no una petició HTTP. No s'han tornat a executar ni atribuït els 24 PASS històrics del dossier #645/#696.

## 7. Altres fronts i no-duplicació

Reconsultades les PR obertes abans de publicar. Llistes de fitxers de #838/#839/#841/#852/#862 contrastades; cap propietat identificada dels dos fitxers modificats. Les PR són en branca, no integrades:

| Front | Head observat | Dependència / fitxer preservat |
| --- | --- | --- |
| #838 writer WEB–SIF | `a34ace7af463409bf9fb43616672c80bd8edb37b` | Writer/outbox de noves relacions. No es duplica; no s'atribueix al lector la feina del writer |
| #841 consumer notificacions | `44a1080dcbdb0238cd1023fb88e239b68007f40c` | Composer/worker/SMTP, no PrivateDocumentStore; prova d'integració amb D1 encara pendent |
| #852 F-03 escolar | `14a38ecf90262b98bfeb741b242d854d535b1302` | `SifInternalApiClient.php` compartit: no es modifica; regles escolars fora d'aquest lot |
| #839 callback/conciliació | `4fd16eec209efaa1d5ca98eabf0c143e1ed0a0c5` | No executar recovery ni alterar el seu journal/worker |
| #862 outbox GRUP | `a876f93e44c43fbddb2c61458db3963ba12c49db` | Nou productor separat, no és part de la consulta ni prova d'enviament |
| #843/#860 i #851/#853/#859 | Documentació transversal oberta | No es modifiquen AGENTS, registre o README globals que porten aquests fronts |

## 8. Pendents i recuperació posterior

**Codi/contrast pendent:** revisió transitiva dels wrappers compartits, del fallback llegat i AL-16/17/18; endpoints de consulta sense contracte complet validat (especialment resposta de `view`); preflight/cleanup històrics sense promoció automàtica; volum, família fiscal lateral i estabilitat OFFSET. El lector continua depenent d'una custòdia immutable; aquest port mínim no prova races de substitució/creixement del fitxer durant la lectura.

**Dades/configuració:** verificar DSN i grants de lectura real de WEB/legacy, esquema SIF i taules d'auditoria/nonce/documents, permisos de sessió i rols FULL/MINIMAL no solapats, ruta HMAC/claus sense exposar-les, aprovacions de blobs i JS, arrel privada i metadades documentals. No es prescriu reimportar el dump del 13/10: migració històrica poblada i sincronització de noves dades són qüestions diferents. Cap estat de BD live s'ha consultat aquí.

**Errors i recuperació:** 403 de scope no deriva al llegat; 404 de document no genera PDF; 409 de hash es revisa contra custòdia/metadades; 503 de mida/estat/lectura exigeix restaurar la disponibilitat de la font autoritzada i repetir només la consulta/descàrrega; error 502 de contracte no es converteix en NO_SIF; 422 de volum demana acotar. No hi ha reemissió, nou CHARGE, regeneració ni reintent SMTP des d'UC-007. La persistència de l'auditoria i els mapatges HTTP s'han de provar amb serveis reals.

**Proves d'entorn pendents:** MySQL8 aïllat, cicles i originals múltiples, límits amb files invisibles, revocació de rols, HMAC/timestamp/replay, 0/1/N resultats, errors de xarxa i statement real, logs d'accés dels documents, HTTP/bytes i navegador amb assets realment servits. E2E d'AL-16/17/18 i accés extern UC-102/126 no hereten cap PASS.

**Ajornament exprés preservat:** #696/crash PDF continua BLOQUEJAT. Primer release/config/BD DEV completa; després TEST independent i `sif_test_pdf_crash` exclusiva, migrada i buida, tokens/custòdia i absència de workers/AEAT. No usar DEV, `sif_test` compartida, PRE/PROD ni forçar emissions fiscals per generar evidència. No es desplega ni s'executa l'eina de crash en aquest lot.

## 9. Estat de lliurament

**DOCUMENTAT:** nou tall i tres correccions, inventari parcial explícit, antecedents conservats. **IMPLEMENTAT:** dos deltes runtime i un runner en branca; la consulta base ja és main. **PROVAT:** 52 nous + 5 existents locals, baseline negativa separada. **VERIFICAT:** blobs de la mostra, recorregut estàtic indicat i diff acotat; no integració completa. **DESPLEGAT:** no; no merge, FTP, migració, activació, correu ni AEAT.

**UC-007 OBERTA. NO-GO d'activació/desplegament; candidata a revisió del lot, no acceptació funcional global.** La PR i el commit publicats fixen el lliurament; les comprovacions de CI es consulten després de publicar i no s'infereixen d'aquests resultats locals.
