# UC-007 · DESENVOLUPAMENT COMPLET integrat a main · 28/10/2026

## Certificació i abast

**DESENVOLUPAMENT COMPLET A MAIN** del recorregut intern **F01–F07 i entrada AL16–AL18**, en el destí DEV establert a AGENTS.md i amb fixtures TEST aïllades. La [PR #1395](https://github.com/orgmeriemprismacat-del/verifactu/pull/1395) està **MERGED** al commit **`94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`**, comprovat directament a GitHub i a la ref de main després de fusionar.

La revisió estàtica del recorregut, consumidors, contractes i dependències no identifica cap manca essencial de codi o integració dins d'aquest perímetre. La qualificació segueix [DEC-GOV-UC-DEV-2026-10-16-01](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md), amb autorització expressa registrada a [DEC-UC007-INTEGRACIO-MAIN-2026-10-28-01](../../../00-control/01-governanca/DEC-UC007-INTEGRACIO-MAIN-2026-10-28-01.md). No deriva de la mera finalització d'un informe ni de l'existència d'una PR oberta.

**SUPERADES PARCIALMENT PER aquest tancament** les qualificacions «candidata», «main pendent d'integració» i «sense autorització de merge» del dossier de compleció, READMEs i EXEC UC007 anteriors, només per al recorregut aquí certificat. Es conserven els documents, SHA, procedència, resultats i límits històrics. No es requalifiquen proves ajornades com a PASS.

## SHA i publicació comprovats

| Referència | SHA fixat |
|---|---|
| Base inicial de l'auditoria | `ebc252d5fbe687741405b14262c1feddb821b272` |
| Primer lot de correccions #1395 | `b6865276f04f3c5703e4facd71751c238e40ad02` |
| Compleció funcional de #1395 | `19d9373c6831e745f6b4fbda46c45cb8673f82ac` |
| Candidata revisada abans de l'autorització | `3e6faa2ccf82a7c4f35837086bf82478921c42e2` |
| Autorització publicada a #1395 | `5a366239f3bfa06236e3963d2078b38835dec529` |
| Main immediatament anterior a la fusió | `3fc0d618dd8d553dda7252dadea29c2206c19373` |
| HEAD final reconciliat de #1395 | `d527b1eae5c989a73ba259620a096620024ae342` |
| **Merge efectiu a main** | **`94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`** |
| Arbre integrat i arbre de la candidata final | `78f83eec8d2440f425e95cf14d1cb2ea16024484`, idèntics |
| Propietari #945, port selectiu | `75444187aecc57b5bd457f2aad7965d3fb16ddb2` |
| Propietari #1363, controller compartit | `fc04443264992d7aaaec2e2e81d02dee2edc1d90` |

Els pares del merge són el main `3fc0d618…` i el HEAD `d527b1ea…`. El contrast remot contra el pare de main retorna **exactament 69 paths UC007**, tots amb els blobs esperats. Cap altre fitxer del main anterior canvia per aquesta fusió.

La reconsulta concurrent ha preservat les integracions UC128 (`673c94ab…`), UC031 (`ef345ce3…` i tancament `e1a7f3bd…`) i UC053 (`3fc0d618…`). Només el registre de decisions se solapava amb el lot UC007. La reconciliació final conserva íntegrament el registre de main, blob `fb35ac0faa77776f1f7253f0470524607c42fd0f`, i hi afegeix els tres blocs UC007; el resultat al merge és `6eb29b5f1d594fbe1fef171a104949080ab607a9`. Retirar exclusivament aquells blocs reconstrueix el registre anterior byte per byte.

Les branques propietàries #945/#1363 i la font històrica #219 no s'han fusionat en bloc. El lot conserva els seus ports selectius, les adaptacions de pàgines sobre la composició recent de main i les millores prèvies. `original/` i `codi-drive/` no s'han modificat.

## Recorregut certificat

| Tram | Implementació integrada i resultat |
|---|---|
| F01–F02 · entrada i cerca | `/alumnes/factura/`, pàgina i gate canònics, context/permisos del servidor, controller JS, proxy `sifFactures.php`, client HMAC i API `query.php`; validació exacta dels criteris abans del cast |
| F03–F05 · resolució i detall | Matrícula → `NO_SIF` / `VIEW` / `MULTIPLE`; selecció autoritzada i envelope vinculat a l'UUID; projeccions FULL/MINIMAL, detall, família i rectificatives; respostes antigues no substitueixen la selecció vigent |
| F06 · disponibilitat | Metadades i bytes separats; PDF històric només disponible en `READY/ARCHIVED`; resum GESTIO autoritzat en DEV/TEST, sense regenerar documents |
| F07 · descàrrega | Proxy `sifDocument.php`, client signat i `/api/documents/download.php`; autorització interna UC080, custòdia/verificació i journal existents |
| AL16–AL18 · entrada d'alumne | Tag i adaptador propis a Consulta alumne; matrícula com a text, formulari independent d'UC116 i enllaç al modal quan existeix; fragment `/alumnes/factura/#/enrollment/<id>` reutilitza el mateix circuit de cerca, selecció, detall i document |

El [dossier de compleció](2026-10-28-desenvolupament-complet.md) conserva la traça detallada d'entrades, serveis, repositoris, taules, documents, dependències i recuperació. La consulta no introdueix escriptures fiscals o acadèmiques, cobraments ni notificacions. La persistència de seguretat anti-replay i el journal documental pertanyen als circuits existents.

Els errors de criteri es poden corregir i repetir; sessió/permisos es revaliden al servidor; 4xx/5xx, resposta incompleta o feature desactivada no es converteixen en una factura vàlida ni en fallback històric. Repetir una lectura utilitza una petició signada nova. El renderer valida la resposta actual i controla les curses de selecció/modals, sense ampliar la projecció MINIMAL.

## Consolidació i verificació estàtica després del merge

- **19/19 blobs** de la compleció coincideixen amb el lot publicat i la seva evidència.
- **119/119 entrades canòniques** del manifest coincideixen amb main; dependències necessàries presents.
- Els loaders, connexions i repositoris auxiliars examinats conserven el contracte revisat. Les dependències de gate i composició són presents; el pin JS correspon a `1e76bf117b086e248a9b384dee3f0ea72a2945d1`.
- **69/69 paths** del delta d'integració coincideixen amb la llista prevista; la resta de main queda preservada. L'arbre complet del merge és idèntic al de la candidata final reconciliada.
- Registre canònic, decisió d'autorització i documentació del lot presents al SHA integrat.

Evidència: [verificació de GitHub i paths](../../05-proves-i-evidencies/UC-007/2026-10-28-integracio-main/main-integration-verified.json), [revisió independent del runtime](../../05-proves-i-evidencies/UC-007/2026-10-28-integracio-main/runtime-review.json) i [preservació de main i registre](../../05-proves-i-evidencies/UC-007/2026-10-28-integracio-main/preservation-review.json).

La [matriu de compleció](2026-10-28-complecio-manifest.json) i el [rebut de publicació](2026-10-28-complecio-publicacio.json) conserven les seves fotografies de branca. Aquesta addenda acredita la promoció efectiva dels blobs a main; no es reescriu la història dels manifests. Els `PENDENT DE DETERMINAR` d'equivalència global de monòlits/clients o de fonts fora del recorregut no s'han transformat en funcionalitats certificades. No queda cap promoció essencial pendent dins del recorregut declarat.

## PASS / FAIL / NO EXECUTAT

| Evidència | Estat | Abast real |
|---|---|---|
| Recorregut i integració al SHA de main | **PASS — revisió estàtica** | Contractes, dependències, blobs, pares/arbre, preservació de fronts i registre |
| Proves de compleció ja executades | **208 PASS / 0 FAIL** | Proxy 68, UI 55, entrada Node 25, tag PHP 19, preflight Intranet 41; dobles i fixtures locals, sobre els blobs publicats |
| Sintaxi de la compleció | **PASS històric** | 9 PHP + 3 Node del lot executable; 2 PHP addicionals de variants de pàgines propietàries, segons evidència |
| Primer lot | **81 PASS històrics** | 16 + 48 + 17 casos i 8 lints PHP; es mantenen vinculats al seu tall |
| Noves execucions en la integració | **NO EXECUTAT** | Aquesta revisió només comprova codi i metadades; no ha reexecutat els runners |
| Lector documental històric, regressions i dos comptatges antics del gate | **NO EXECUTAT / AJORNAT** | Canvis/proves preparats, inclòs el lint expressament ajornat |
| Suites globals, #444, #1376 i crash PDF #696 | **NO EXECUTAT / AJORNAT** | Commit d'integració amb `[skip ci]`; cap CI PASS atribuït |
| MySQL, navegador/sessió/HTTP/HMAC/TLS reals i hosting | **NO EXECUTAT** | Acceptació d'entorn posterior |

Els FAIL reproduïts a la baseline continuen a l'evidència de compleció: proxy 22 FAIL, UI 45 FAIL i variant de markup antic 3 FAIL. Corresponen a reproduccions anteriors corregides, no a fallades noves de main ni a 70 defectes independents. Els PASS previs no es presenten com una execució sobre el commit de merge. [Resultats i ordres originals](../../05-proves-i-evidencies/UC-007/2026-10-28-complecio/results.json).

## Límits de codi i treball posterior

**Cap pendent de codi o integració essencial identificat dins F01–F07/AL16–AL18 interns DEV/TEST.** Continuen separats els fronts següents:

- **HISTORY GESTIO PRE/PROD:** falta un contracte/mapatge d'entorn per aquesta via; és una limitació de codi/contracte fora del perímetre certificat, no una mera falta de prova. No afecta el canal separat de PDF històric custodiat al SIF.
- **UC002/042 generals:** la cerca acadèmica i altres controls de Consulta alumne mantenen el seu front. L'entrada UC007 per matrícula sí que està integrada.
- **UC005/049 i UC102/126:** la pàgina conserva composicions independents; no es certifiquen els altres casos ni permisos externs per aquesta lectura interna.
- **#715:** retenció/cleanup de nonces i absorció global de fonts mantenen contracte propi; no es tanca per aquest port selectiu.

Abans d'una validació d'entorn cal disposar de configuració privada real del mateix entorn, orígens WEB/PAY/INTRANET, credencials HMAC, rols autoritzats, esquemes i dades de prova, pins de release revisats i rutes Apache efectives. Les plantilles versionades conserven flags OFF i placeholders; no s'han instal·lat. Els preflights són diagnòstics, amb `safe_to_deploy=false`, i no concedeixen autorització d'activació.

La verificació posterior ha de cobrir sessió i ACL, cerca i FULL/MINIMAL amb dades reals de l'entorn, matrícula sense/amb/diverses factures, errors i recuperació, família fiscal, històric DEV/TEST, descàrrega/custòdia/journal i les incidències ajornades #444/#1376/#696, seguint les seves autoritzacions pròpies. No s'ha executat cap migració, DDL, FTP, desplegament, canvi de dades, activació de flags/pins d'entorn, SMTP, Redsys ni AEAT.

**Estats finals del lot:** DOCUMENTAT i IMPLEMENTAT A MAIN; VERIFICAT estàticament al SHA fixat; PROVAT només segons les evidències locals prèvies especificades; ENTORN pendent; DESPLEGAT: NO. El tancament documental posterior és només documentació i conserva aquest mateix codi certificat.
