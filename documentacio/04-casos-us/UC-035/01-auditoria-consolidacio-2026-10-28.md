# UC-035 · Auditoria i consolidació · 28/10/2026

> **HISTÒRIC DEL PRIMER LOT — SUPERADA PARCIALMENT PER** [desenvolupament v2](04-desenvolupament-canal-intern-2026-10-28.md), [proves actuals](06-proves-desenvolupament-2026-10-28.md) i [publicació actual](05-publicacio-desenvolupament-2026-10-28.md). Les execucions i SHA següents corresponen al codi v1 publicat, no substitueixen l'evidència v2.

## 1. Fonts i SHA fixats

Repositori: `orgmeriemprismacat-del/verifactu`. Main revisat i reconsultat abans de preparar publicació: **`ebc252d5fbe687741405b14262c1feddb821b272`**; arbre **`60d4e64bfb154c302c0308201e93bf0f9b494949`**. La candidata es construeix additivament sobre l'arbre remot complet, no a partir del checkout local parcial.

Llegits `AGENTS.md` (blob `8ece6077a291e927a528219a3fc70a4564fadaef`), README del repositori/documentació/SIF/Intranet, registre canònic, protocol DEC-GOV-2026-10-11-01, decisions AEAT vigents, dossiers UC009/054/077, fonts UC035 històriques i PR relacionades. No s'ha identificat una PR específica d'UC035 que ja implementi aquest lector.

| Font | SHA de blob/arbre | Ús |
| --- | --- | --- |
| Fitxa històrica `06-fitxes-funcionals/uc-035.md` | `4b040c09a25f09a3f33355009a3e843d791b4e6d` | Requisits a revalidar; no còpia íntegra al dossier vigent |
| UML històric UC035 | `98e329ecec36c99c3040d537247e66e1e740373f` | Història per factura, predecessor, estat individual, privacitat |
| `codi-drive/intranet-actual` | arbre `ad4d10cc8a926a77dc9525cd9be7248385c815ae`, 746 entrades, no truncat | Comparació del panell i dependències |
| `codi-drive/pay-prisma-cat-canvis-verifactu` | arbre `870e7309e2881571d1c51458106a05ae15d587bd` | Cap equivalent del lector SIF UC035 |
| `original/intranet` | arbre `04769250173fb788d3a49f02d05ba53cc0f352c2`, 7.070 entrades, no truncat | Cap equivalent del panell AEAT/lector nou |
| `sif/config/pay-domain-deployment.json` | `191a72fcebd2cc1257ab5bd2c2bc9bf11fd00738` | Dependència compartida; cinc paths nous encara no declarats |

`original/` i `codi-drive/` es mantenen intactes. No són dependències runtime. No s'ha comparat amb bytes realment desplegats perquè l'entorn està expressament ajornat: **ACTUAL PRODUCCIÓ, pendent de verificació**, sense equiparar-lo amb original o main.

## 2. PR relacionades: integrada no vol dir tota la branca històrica

| PR | Estat consultat | Head SHA revisat | Àmbit |
| --- | --- | --- | --- |
| [#774](https://github.com/orgmeriemprismacat-del/verifactu/pull/774) | MERGED | `f0e9b709755663664a31832fc34153a03d2ac049` | Base històrica de consolidació; integrada |
| [#825](https://github.com/orgmeriemprismacat-del/verifactu/pull/825) | MERGED | `ff45b5ab59628eb632cc4d7572e51c9fd49b21fa` | Panell AEAT/incidències; integrada |
| [#877](https://github.com/orgmeriemprismacat-del/verifactu/pull/877) | OPEN / DRAFT | `54c9980f68500bd334650874fa40d980b0b80212` | Menú i preflight de descoberta |
| [#922](https://github.com/orgmeriemprismacat-del/verifactu/pull/922) | OPEN / DRAFT | `417c1d6b629f6e2a31476c9eacef4d209e885023` | Read-model de cua / controls del processador |
| [#924](https://github.com/orgmeriemprismacat-del/verifactu/pull/924) | OPEN / DRAFT | `c034f93a19641e6efd4a215a75f6943739363d84` | Preflight, mètriques i alerts UC054 |
| [#975](https://github.com/orgmeriemprismacat-del/verifactu/pull/975) | OPEN / DRAFT | `c0cf62d943df924ec617ea917560b1a4672a5a43` | JS del panell AEAT compartit |
| [#979](https://github.com/orgmeriemprismacat-del/verifactu/pull/979) | OPEN / DRAFT | `b62827796b52bde9549fcab215c57fbcb08f2526` | Runner i workflow UC009 |
| [#995](https://github.com/orgmeriemprismacat-del/verifactu/pull/995) | OPEN / DRAFT | `d9c956e28458d3d1eb1dbc32e26bf8f136df7161` | Accés/pàgina/bridge/client i release gate UC009 |
| [#1026](https://github.com/orgmeriemprismacat-del/verifactu/pull/1026) | OPEN / DRAFT | `d4afe520a0d1d94c94acf706d85a8989f9c1ddf9` | Conciliació de respostes/evidències |
| [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) | OPEN / DRAFT | `701d17a22eb9cf5f3315e412dcbe052151b95132` | Manifest PAY compartit (altres recorreguts) |
| [#1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147) | CLOSED, sense merge | `bd4e4aa7b4813abb16577efe1ce318e6eca958a7` | Predecessora tancada sense merge; no font integrada per si sola |
| [#1297](https://github.com/orgmeriemprismacat-del/verifactu/pull/1297) | MERGED | `147145f699cfdd7422bbfc366459c9a261995c40` | Integració selectiva UC009/054 |
| [#1298](https://github.com/orgmeriemprismacat-del/verifactu/pull/1298) | OPEN / DRAFT | `6075d2e4e5e9cd04a02f7d79fefb25cc39ed3dd7` | Manifest PAY compartit (altres recorreguts) |
| [#1327](https://github.com/orgmeriemprismacat-del/verifactu/pull/1327) | OPEN / DRAFT | `66c2e69be4d2f672b3d00c4ee0a9b93348569df3` | Recuperació amb rellotge de BD |
| [#1339](https://github.com/orgmeriemprismacat-del/verifactu/pull/1339) | OPEN / DRAFT | `592e5dee6f3f5457bdf834d46670112eae9a34a6` | Manifest PAY compartit (altres recorreguts) |
| [#1340](https://github.com/orgmeriemprismacat-del/verifactu/pull/1340) | MERGED | `0a9d71bd5d7e1178438e6d3766faa40a1248dc6d` | Integració UC077 |
| [#1347](https://github.com/orgmeriemprismacat-del/verifactu/pull/1347) | OPEN / DRAFT | `8bab8aef04e3a2e3ec83682cb7025c0cd878ed26` | Revalidació documental postmerge UC054 |

Integracions provades per metadades GitHub i arbres de main:

- #1297: merge `33f16191f1d8006c94a742e011ddd04162a02a90`.
- #1340: merge `688bbd7051c5f448f3a94c363bf317fbb64f0caa`.
- #825: merge `8680b6e9076117ca7f89568e5208657442c6087b`.
- #774: merge `c71bf635cb541924741f9a912099692a89e1c92c`.

Diverses PR històriques continuen OPEN/DRAFT malgrat que #1297/#1340 van portar deltes selectius a main. S'inspeccionen els fitxers integrats; no s'etiqueta tot el seu contingut com a absent ni s'importa la branca sencera. Les descripcions antigues que diuen «només en branca» són fotografies històriques, no l'estat del main fixat.

L'issue [#1309](https://github.com/orgmeriemprismacat-del/verifactu/issues/1309) conserva QA d'entorn/CI UC009 ajornada; [#712](https://github.com/orgmeriemprismacat-del/verifactu/issues/712) segueix el front E2E global. No s'obren incidències duplicades ni es tanquen aquestes dependències.

## 3. Recorregut integrat abans del canvi

`AeatOperationsReadRepository` i `POST /api/aeat/operations.php` aporten lectura de cua, detall per queue_id, intents/incidències, preflight i operacions autoritzades separades. Blob del repositori `f0fcbd59acc6be7048fe088743f34258ff257491`; endpoint `421261ec39f66a022d3e27702e10ef9b1d57a193`.

El panell compartit `intranet/sif-registres-aeat.php` i el bridge `intranet/ajax/sif/sifAeat.php` conserven el 503 `UC009_PANEL_PENDING_CUTOVER` abans de sessió. El seu JS preparat no converteix SENT en ACCEPTED i conserva identificadors exactes, però no llegeix tota la història fiscal per factura ni recalcula la cadena. L'existència dels repositoris de persistència no suplia aquest consumidor.

`FiscalQueueRepository::complete` de main ja aplica el comportament UC077: REJECTED → DEAD_LETTER; ACCEPTED/ACCEPTED_WITH_ERRORS → SENT. UC035 conserva també la lectura honesta de combinacions històriques SENT+REJECTED. No es restaura el comportament anterior.

## 4. Classificació i procedència per fitxer

El [manifest exhaustiu del lot](../../05-proves-i-evidencies/UC-035/2026-10-28-consolidacio.json) registra paths, hashes, origen, classificació, dependències i acció. Resum:

| Fitxers o grup coherent | Classificació | Acció |
| --- | --- | --- |
| Autenticador intern, repositoris de claim/auditoria, hash local/AEAT, RecordFactory::identity, autoload/config/connexió i DDL requerit | **Ja consolidat** | Reutilitzar main exacte; no duplicar serveis ni migracions |
| `SifAuthenticatedActor.php` i dependències idèntiques a l'origen | **Ja consolidat** | Conservar bytes canònics |
| Pàgina/JS/bridge/CSS AEAT antics, client intern, LegacyInvoiceReadContext i preflight de menú | **Adaptat** a main | Preservar controls posteriors; no restaurar codi-drive |
| 5 fonts SIF del lector UC035 i 6 fonts de la subvista Intranet | **Adaptat / implementació nova** | Omplir el buit al canal canònic reutilitzant fronteres existents |
| Còpia antiga del panell codi-drive com a candidata de release | **Substituït** pel canònic adaptat | Només procedència; cap promoció d'aquests bytes |
| Afegir els 5 paths nous a `sifFiles` del manifest PAY general | **Pendent de promoció** pel front propietari | Lliurat delta passiu específic; no segon manifest executable |
| Enllaç des del panell compartit a la nova subvista | **Pendent de promoció** pel front UC009 | No editar el panell mentre té fronts propietaris; ruta directa preparada |
| Cerca ampla, exportació i abast d'auditor extern | **Pendent de determinar** quant a contracte final; codi no implementat aquí | No simular disponibilitat ni atribuir-ho només a falta d'entorn |
| Fitxa/UML històrics UC035 | **Adaptat** documentalment | Nota de SUPERADA PARCIALMENT PER; contingut històric conservat |

**Diferent de l'origen no és incorrecte.** El client canònic valida TLS/entorn/ruta/secret de 32 bytes després de trim; el context refresca permisos i restringeix deserialització; el panell separa SENT de l'acceptació, controla BIGINT i intents ambigus. Aquestes diferències s'han mantingut. Els hashes de comparació són al manifest, no es dedueix la correcció només del diff.

Les càrregues transitives del context Intranet, inclosos Intranet/IntranetProva i les classes de connexió legacy, continuen a main. Carregar-ne definicions no implica executar-ne constructors o vies d'escriptura. No es copien fitxers privats, ni es construeix una segona sessió ni s'executa la facturació legacy.

## 5. Defectes reproduïts i corregits al codi nou

| ID | Defecte/prova | Correcció |
| --- | --- | --- |
| U35-01 | INSERT del claim ignorat amb execute=true permetia llegir; també replay ignorat amb claim preexistent | Handler comprova ACK real i contingut exacte del claim abans de llegir |
| U35-02 | INNER JOIN amagava intent orfe associat a cua de la factura | LEFT JOIN i diagnòstic ATTEMPT_BINDING_INVALID sense atribució indeguda |
| U35-03 | Secret de 32 espais acceptat; padding de clau/secret incompatible amb client existent | Normalització coherent i mínim de 32 bytes després de trim |
| U35-04 | Trigger que alterava actor/acció/factura de l'auditoria conservava UUID i permetia lliurar dades | Relectura exacta dels camps essencials i metadades, rollback/503 si divergeixen |
| U35-05 | Paquet sense autoload/JsonResponse produïa 500 buit | Bootstrap protegit i resposta 503 JSON sense dependència del helper absent |
| U35-06 | UI rebutjava també anomalies null/duplicades diagnosticades pel projector | DTO d'anomalia visible només amb FAIL; no converteix IDs a nombres |

Les reproduccions anteriors es conserven amb els SHA afectats. Les suites finals validen les correccions; això no modifica ni certifica globalment els components compartits.

## 6. Defectes/dependències que corresponen a altres fronts

### U35-D01 / U35-D02 · Respostes tardanes del panell compartit

**Fitxer:** `intranet/js/sif-registres-aeat.js`, blob main `c7514adbe24feb2bd436d0e5a59f8f2f7e624a70`. Front de fitxer: #975 i consolidació UC009/#1297; el panell/accés també es coordina amb #995.

Prova versionada: `node intranet/tests/probe-uc035-shared-panel-races.cjs`.

- Seleccionar cua 1, després 2, respondre 2 i després 1: el detall acaba mostrant la cua 1.
- Tancar el detall amb lectura pendent: la resposta tardana el reobre.

**Resultat executat: 0 PASS / 2 FAIL, exit 1.** La suite antiga passa 15/15 però no cobria aquestes carreres. La sonda és evidència de defecte conegut, no un gate verd ni prova de navegador real. No s'ha modificat el JS compartit. Cal corregir-lo al seu front i repetir la sonda; els controls del nou JS UC035 no resolen retroactivament el panell antic.

### U35-D03 · Manifest general PAY

`sif/config/pay-domain-deployment.json` és compartit amb #1099, #1339 i #1298, confirmat a les llistes de fitxers de les PR. Els cinc runtime nous no són a `sifFiles`; una release basada només en aquest inventari els ometria.

Es lliura [delta UC035](../../../sif/config/uc035-fiscal-audit-manifest-delta.json), amb paths exactes, dependències existents i estat no activable. **Cal consolidar-lo al manifest propietari i repetir l'inspector de paquet complet.** No es reescriu el manifest general, no se'n relaxa el checker i no es presenta el delta com una release autònoma.

### U35-D04 · Descoberta/autorització de canal

La subvista hereta el menú canònic `/sif-registres-aeat.php`; no s'insereix cap menú ni grant. L'enllaç de descoberta des de la pantalla compartida i la qualificació del login/menú real es coordinen amb #877/#995. El 503 d'aquella pantalla roman intacte.

### U35-D05 · Garanties dels journals compartits

Les proves U35-01/U35-04 mostren que execute=true o retornar un UUID no són, per si sols, comprovació completa de persistència/atribució. UC035 s'ha reforçat al consumidor propi; no s'ha reimplementat l'autenticador ni el repositori d'auditoria compartits. Una revisió transversal d'altres consumidors correspon al seu front i queda fora d'aquesta UC.

## 7. Canvis publicables i límits

Només es publiquen fonts noves d'UC035, tests/evidències del lot, dossier, registre d'encàrrec, índex de decisions i les dues notes de vigència històrica. Les dependències copiades a la reconstrucció local són byte-idèntiques a main i no són deltes. No s'inclouen runtimes/binàries, secrets, bases de dades, paquets temporals o tot el checkout parcial.

No s'ha fet merge, desplegament, FTP, DDL operativa, grants, enviament AEAT/SMTP, activació de flag ni modificació de PR aliena. Publicació i estat efectius es fixen a la PR d'aquest lot; els hashes de les fonts provades permeten revisar el mateix contingut independentment del commit documental.
