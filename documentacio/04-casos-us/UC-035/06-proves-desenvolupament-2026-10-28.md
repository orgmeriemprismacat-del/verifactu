# UC-035 v2 · Proves executades i preparació posterior

> **HISTÒRIC v2:** els 827 PASS següents corresponen a les fonts publicades a `9fd69e3260cf097bd7bc4fd3d909aff67f48db13`. **SUPERADA PARCIALMENT PER** [les proves de compleció](08-proves-complecio-2026-10-28.md) qualsevol atribució d'aquest recompte a les fonts posteriors. Els logs i hashes originals es conserven.

**Tall de fonts:** main `ebc252d5fbe687741405b14262c1feddb821b272`; partida de #1394 `03deeb92c473021d39c308dbf15e8e8676f65928`. Els SHA-256 i blobs de les 40 fonts pròpies/configuració/proves actuals estan fixats al [manifest de resultats v2](../../05-proves-i-evidencies/UC-035/2026-10-28-v2-resultats.json). La [nota de publicació](05-publicacio-desenvolupament-2026-10-28.md) identifica els commits efectivament publicats.

## 1. Execucions funcionals locals

**827 PASS / 0 FAIL en 12 suites pròpies.** Els modes que incorporen fixtures ja inclouen els casos bàsics; no es compten dues vegades. Aquests resultats són del codi actual, amb comprovació dels hashes de les fonts assajades. No són una afirmació de MySQL/hosting o de CI remota.

| Suite | Resultat | Què executa |
| --- | ---: | --- |
| Projector v1 | 35 PASS | Projector real, hashes locals/Huella, identitat, correlació i redacció; sense BD |
| Servei, snapshot i HMAC | 78 PASS | PHP/PDO SQLite, journal real de prova, fallades SQL/ACK/commit i regressions v1 |
| Frontera HTTP PAY | 19 PASS | Endpoint i loader reals en loopback, config sentinel; sense BD |
| Input i cursors | 93 PASS | Gramàtica, Unicode, rangs, exactitud d'IDs, HMAC, binding, manipulació i caducitat |
| Cadena i evidència | 35 PASS | Scan real amb SQLite, lots, corrupció llunyana, recompte, cap, errors i dades tècniques limitades |
| Workspace v2 | 78 PASS | Cinc operacions i handler HMAC real amb SQLite, paginació gran, export i fallades de traça |
| Fronteres Intranet | 61 PASS | Gate, UUID, URL i CSRF |
| Gramàtica Intranet v2 | 56 PASS | Normalitzador independent alineat amb el backend, camps/operacions tancats |
| Client Intranet | 33 PASS | Wrapper real amb transport doble; inclou 17 DTO reals del servei |
| UI v1 de compatibilitat | 40 PASS | JS real amb DOM/fetch dobles; inclou 6 DTO reals del projector |
| Workspace UI v2 | 87 PASS | JS/WebCrypto reals amb DOM/fetch dobles; inclou 17 DTO reals del servei |
| HTTP Intranet i descoberta | 212 PASS | Pàgina, bridge, client i landing reals en loopback; identitat/transport substituïts |

Runtime local: PHP **8.3.6**, PDO SQLite **3.45.1** i Node **24.22.1**. Les fixtures creen taules sintètiques en memòria; **no executen migracions d'aplicació ni connecten a BD operativa**. Els sockets loopback requereixen l'execució autoritzada fora del sandbox de xarxa; no impliquen cap servei extern.

Les proves de volum recorren **1.203 registres en 13 pàgines** i **2.002 cues / 5.002 intents d'un registre en 51 pàgines**, comprovant omissions/duplicats i límits. Hi ha casos de dos IDs adjacents superiors a 2^53 i extrems INT64; els IDs del navegador continuen sent strings. Les ordres/claus zero o negatives persistides es travessen per claus internes signades i es projecten com a anomalies, sense desaparèixer d'una història declarada completa.

El scan global detecta corrupció d'una altra factura no veïna, salts, identitat falsa, cap incorrecte i recompte divergent. Pot retornar `complete=true/status=FAIL` després d'acabar, o `complete=false/status=FAIL` si no és exhaustiu. El consumidor preserva el diagnòstic i rebutja qualsevol PASS parcial. El registre d'exportació identifica bytes reals, hash, actor, motiu, selecció i criteris; una fallada d'auditoria o de commit impedeix el fitxer.

### Ordres reproduïbles

Des de l'arrel del repositori, amb un PHP que disposi de PDO SQLite, DOM/XML i les extensions utilitzades pel nucli:

```bash
php sif/tests/run-uc035-projector-no-db.php
php sif/tests/run-uc035-read-service-sqlite.php
php sif/tests/run-uc035-http-boundary-no-db.php
php sif/tests/run-uc035-input-cursor-no-db.php
php sif/tests/run-uc035-chain-evidence-sqlite.php
php sif/tests/run-uc035-workspace-sqlite.php
php sif/tests/export-uc035-projector-ui-fixtures.php > /tmp/uc035-projector-fixtures.json
php sif/tests/export-uc035-workspace-ui-fixtures.php > /tmp/uc035-workspace-fixtures.json
php intranet/tests/run-uc035-channel-no-db.php
php intranet/tests/run-uc035-request-contract-no-db.php
php intranet/tests/run-uc035-client-contract-no-db.php /tmp/uc035-workspace-fixtures.json
node intranet/tests/run-uc035-browser-contract-no-db.cjs /tmp/uc035-projector-fixtures.json
node intranet/tests/run-uc035-workspace-contract-no-db.cjs /tmp/uc035-workspace-fixtures.json
python3 intranet/tests/test_uc035_channel_http.py --php /ruta/al/php
python3 sif/tests/check-uc035-package.py
```

Els cursors de les fixtures són sintètics i tenen caducitat; l'exportador els regenera. Les rutes `/tmp` són només exemples de fixtures locals, no paths d'evidència operativa ni de desplegament.

## 2. Revisió estàtica executada

**PASS de sintaxi:** 29 PHP, 5 JavaScript/CJS, 2 Python i 2 JSON. **PASS del checker de paquet en mode estricte, amb bytes reals:** preserva les 1.291 entrades originals i el seu ordre, comprova 12 addicions exactes i la resta del manifest intacta, 27 fonts de la dependència SIF invocada i 15 dependències Intranet coincidents amb els blobs canònics.

El checkout inicial era parcial. Les nou dependències llegades absents s'han llegit del mateix main fixat, sense executar-les, i coincideixen byte a byte amb els blobs revisats. No són noves promocions ni canvis publicables, i no s'han copiat fitxers de paràmetres/INI privats. El mode alternatiu del checker amb metadata auditada no s'utilitza per afirmar aquest PASS estricte.

La descoberta també passa el control de procedència: retirant només les cinc línies UC035, `intranet/sif-registres-aeat.php` torna exactament al blob `ba3d92dca986b129b70c18ad0686f61e68f3addf` compartit per main i #995. El runtime/gate UC009 restant no s'ha alterat. Tres controls negatius de revisió rebutgen reordenació d'entrades antigues, retirada d'un path UC035 i alteració del runtime compartit.

Aquest checker és una comprovació de fonts/dependències i inventari, no una prova d'Apache, credencials o serveis reals. Les dependències XML de mètodes no invocats de `RecordFactory` no es presenten com a executades per la crida pura a `identity`.

## 3. FAIL reproduïts i corregits en aquest lot

| Defecte real | Correcció i prova |
| --- | --- |
| Filtre `to=9999-12-31` avançava a l'any 10000 i retornava buit | Límit inclusiu dins del domini DATETIME; regressió PASS |
| Ordre de cua >INT64 o FK nul·la d'intent produïen indisponibilitat de tot el detall | Vinculació invalidada amb marcador, preservant la resta; regressions PASS |
| Audit d'export comptava zero registres i no distingia la posició de pàgina | Recompte de selecció, IDs exactes, after/anchor i digest de query; comprovats primera/segona pàgina |
| Primer rang `>0` amagava registres/cues/intents amb claus no positives | Primera pàgina sense aquest tall; continuacions signades internes i diagnòstic, també amb límit 1 |
| UI v1 acceptava el cap com a Number i podia arrodonir-lo | Validació estricta de cadenes decimals; regressió >2^53 |
| UI v2 rebutjava el diagnòstic d'un scan global incomplet | Accepta només FAIL/incomplet i ho etiqueta; PASS parcial continua rebutjat |
| Text del filtre atribuïa Europe/Madrid al DATETIME persistent sense prova | Contracte/etiqueta `STORED_DATETIME_NO_OFFSET`; consultes amb hora desada, instant de consulta separat |

La primera execució numerada del workspace era **57 PASS / 2 FAIL**; es conserva el seu log. Les dues omissions amb claus no positives es van reproduir després en sondes ad hoc, conservades separadament. Les 17 regressions afegides es van executar després dels fixes i no s'han inventat com un run anterior fallit. Resultat final del workspace: **78 PASS / 0 FAIL**.

El risc de conversió implícita BIGINT/string a MySQL s'ha resolt en el codi amb `CAST(? AS SIGNED)` i lectura de documentació primària. No es declara una reproducció en MySQL: la comprovació executada d'exactitud és PHP/SQLite, amb la prova del motor real explícitament pendent.

## 4. FAIL d'altres fronts i CI

Les dues races del panell operatiu compartit, reproduïdes al primer lot, continuen com a **FAIL conegut d'un altre front** amb fitxer, sonda i PR propietària #975/#995. No s'han corregit amb una implementació competidora. El nou workspace i la landing no executen aquell JS; els seus controls de respostes obsoletes sí passen.

**CI remota es consulta i es registra separadament** a la nota de publicació. Els jobs anteriors retornaven `failure` sense passos disponibles i el log consultat era inaccessible. Això no acredita ni una fallada funcional reproduïda d'UC035 ni un PASS de CI. No s'han modificat workflows, proteccions o regles per evitar el gate.

## 5. NO EXECUTAT i comprovacions expressament ajornades

| Comprovació | Estat/límit |
| --- | --- |
| MySQL real: SQL, aïllament, col·lació, plans i locks | NO EXECUTAT; SQLite no acredita el motor MySQL |
| Identitat/sessió/rols/menú reals | NO EXECUTAT; HTTP usa dobles, malgrat validar el codi real del bridge/pàgina |
| Navegador amb motor gràfic | NO EXECUTAT; Playwright està disponible però no el binari del navegador. DOM/fetch dobles no són renderització real |
| Apache, routing, HTTPS/proxy i timeout de hosting | NO EXECUTAT / AJORNAT |
| AEAT o SMTP | NO EXECUTAT; cap operació d'aquests serveis forma part de la lectura |
| Merge, desplegament, FTP, migracions de BD, grants i flags | NO EXECUTAT; sense autorització expressa per fer-los |
| Auditor temporal UC059 | **Dependència de CODI absent**, no una comprovació d'entorn |
| Export/custòdia completa UC037/084 | Fora del recorregut d'export de consulta; no es declara implementada |

Es conserva l'ordre expressa de completar la compra, pujada del codi per la responsable i accés posterior. No es demanen credencials ni s'intenta executar l'entorn ajornat.

## 6. Configuració/dades a qualificar posteriorment

L'exemple `intranet/config/uc035-fiscal-audit.env.example` és inert, flag **0** i rols/secrets buits. No és la configuració efectiva ni s'ha carregat al hosting.

1. **Paquet i entorn:** integrar el canvi revisat i validar el paquet complet. PAY usa `SIF_ENV=development`, `sif/public/` com a `htdocs/public/`, amb `src/config` fora del DocumentRoot. No usar l'àlies `dev` com a prova de bootstrap complet: el gate inicial l'admet però la frontera canònica de configuració requereix l'entorn vigent.
2. **Identitat:** menú únic `/sif-registres-aeat.php`, sessió refrescada i rols existents; `SIF_AEAT_READ_ROLES` a Intranet/PAY i intersecció interna `SIF_UC035_INTERNAL_READ_ROLES` a PAY. Buit denega. No posar-hi un auditor temporal per evitar UC059.
3. **Transport:** URL HTTPS del mateix entorn, `/api/fiscal-records/query.php`, key ID i secret privats del canal HMAC; rellotges coherents. Els errors de replay/timeout recuperen amb petició nova.
4. **BD:** columnes del DDL existent, inclòs XML_PAYLOAD; SELECT de les cinc taules fiscals i INSERT+SELECT de journals. No s'han afegit migracions ni concedit escriptura fiscal. Comprovar el fus real dels escriptors/BD i la interpretació literal del DATETIME.
5. **Dades de qualificació:** factura ordinària i històrica, registres intercalats d'altres factures, acceptació/rebuig/error, cua sense intent, intents incerts/incoherents, cap desfasat i volum paginat. Usar primer fixtures autoritzades, sense provocar escriptures o enviaments per llegir.
6. **Acceptació d'entorn:** verificar denegacions, headers, sessió/CSRF, audit durable, permisos, errors genèrics, temps màxim i cancel·lació de descàrregues. Registrar separadament el resultat i el SHA desplegat quan s'autoritzi.

La qualificació posterior no converteix automàticament les dependències d'altres UC en funcionalitats implementades. Aquest lliurament deixa complet el desenvolupament intern amb el seu contracte i les seves proves, mantenint visibles aquelles dependències.
