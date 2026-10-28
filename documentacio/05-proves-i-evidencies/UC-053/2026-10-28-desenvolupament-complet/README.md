# UC-053 · Evidència del desenvolupament complet en candidata · 28/10/2026

**Tall històric de proves conservat.** La integració posterior de #1393 a
`main@3fc0d618dd8d553dda7252dadea29c2206c19373` es fixa a
[l'evidència d'integració](../2026-10-28-integracio-main/README.md).
Aquesta referència supera només l'estat de candidata pendent de merge;
els resultats següents continuen atribuïts al seu codi i inputs, sense reexecució.

**Resultat local final: 14 suites, 483 comprovacions PASS, 0 suites FAIL.**
Les comprovacions inclouen condicions compartides i regressions; no són 483
escenaris independents ni una certificació universal dels fluxos financers.
El detall de cada execució, el blob de cada test, la comanda i el límit de prova
consten a [validation.json](validation.json).
La [sintaxi dels 32 fitxers modificats](syntax.json) també passa.
Els blobs i SHA-256 del codi/proves es fixen a [code-manifest.json](code-manifest.json).

**Base:** `main@ebc252d5fbe687741405b14262c1feddb821b272`.
**Base final després de reconsulta:** `673c94ab332e6495ce823fa0c101b76b0896b46b`.
La [reconciliació de bases](base-reconciliation.json) acredita que el canvi
concurrent d'UC-128 no modifica cap font runtime d'UC-053 ni els blobs provats;
es preserven íntegres les noves decisions de l'altre front.
**Candidata anterior usada com a base de comparació:** `d64c3d53523eb74f05f19a2d58a314bee588acd2`.
**Pare Git efectiu de la publicació:** `673c94ab332e6495ce823fa0c101b76b0896b46b`.
**Publicació del codi comprovat:** `8c615767c5bd233db3850072ac8f6c1d7de2e90f`,
[PR #1393](https://github.com/orgmeriemprismacat-del/verifactu/pull/1393).
La [verificació de publicació](publication.json) fixa el commit del codi i
acredita la identitat de les 116 entrades del lot acumulat a GitHub. L'addendum
documental no canvia el runtime ni els tests després d'aquesta execució.
Els camps `parent_sha`/`candidate_parent_sha` dels manifests històrics identifiquen
la candidata anterior contra la qual es va calcular el delta; no són el pare
Git del commit final, que es declara separadament.

## Proves executades

| Suite | PASS | Què s'ha executat i límit |
| --- | ---: | --- |
| [Regressió canònica V2](uc053-v2-anchor.log) | 61 | Workflow real; PDO, comparador, gateway i auditoria simulats. Conserva el límit de prova del tall anterior. |
| [Productor i consumidor V3](uc053-v3.log) | 71 | Comparador, workflow, validadors, gateway i repositories reals; només PDO/storage simulat. |
| [Recuperació delegada](uc053-recovery.log) | 14 | Workflow/readers/auditoria reals; mutació UC-047 substituïda explícitament. |
| [Composició real UC-053 → UC-047](uc053-uc047-composition.log) | 17 | RecoveryService, revisions, journal, verifier i repositories reals; només PDO simulat. Grup A/B, commit parcial, RETRY i recuperació propietària. |
| [Detall WEB i econòmic](uc053-detail.log) | 66 | Lector, decimals, balanç confirmat i calculador reals; PDO simulat. |
| [Investigació i derivació](uc053-investigation.log) | 68 | Workflow, investigació, UC-086 i repositories UC-081 reals; PDO simulat. Atomicitat, resposta perduda, replay, integritat i permisos. |
| [Frontera de sessió/panell](uc053-panel-boundary.log) | 17 | 14 comprovacions natives de sessió/helper en CLI i 3 comprovacions estàtiques d'adaptadors. No és HTTP. |
| [Frontera CLI](uc053-cli-boundary.log) | 11 | Subprocessos PHP reals: denegacions abans de carregar configuració o obrir PDO. |
| [Classificador exacte #918](uc053-versioned-pure.log) | 25 | Classe pura de producció, sense DB ni xarxa. |
| [UI d'investigació](uc053-ui.log) | 80 | JavaScript real amb DOM, fetch, storage i claus simulats; no navegador. |
| [Regressió UI UC-082](uc082-ui.log) | 13 | Panell existent sense canvis, amb DOM/fetch simulats. |
| [Manifest compost](uc053-packaging.log) | 25 | Mòdul i expressió real del builder, sense generar un paquet global. |
| [Diagnòstic CSV #980](owner980.log) | 6 | Python amb fixtures sintètiques i blobs propietaris exactes. |
| [Worker/recompte #997](owner997.log) | 9 | Bucle de reporting real amb I/O simulat; cap execució contra WEB. |

Versions observades: PHP **8.3.6** amb PDO, ctype i mbstring; Node i Python
identificats exactament a `validation.json`. Cap prova d'aquesta taula necessita
credencials ni una connexió a una base de dades.

## Defectes reproduïts, revisió estàtica i procedència

El mateix probe del productor, aplicat al parent publicat `d64c3d53`, dona
**1 PASS / 5 FAIL esperats**; a la candidata dona **6 PASS / 0 FAIL**.
No s'afegeixen aquests sis checks al total de 483, perquè ja estan inclosos
a la suite V3. Vegeu [baseline-regression.json](baseline-regression.json),
[sortida anterior](baseline-red.log) i [sortida corregida](candidate-green.log).
El defecte corregit és executable: una nota històrica no podia acreditar el
resum actual ni ocultar un estat estructurat contradictori o un esquema absent.

La [clausura de runtime](runtime-manifest.json) fixa **13 fitxers declarats pel
mòdul UC-053, 67 fonts llegides i 142 dependències de classes**. La reexecució
final no troba classes, require o assets necessaris fora del manifest compost.
El manifest base de PAY (`191a72fcebd2cc1257ab5bd2c2bc9bf11fd00738`) i el mòdul
UC-091 (`08480beef08b7c39fa33a7ae0d9111fc0c2a59a3`) es conserven exactes.
El builder només incorpora la composició additiva del mòdul UC-053.

Els sis blobs promocionats dels fronts #918/#980/#997 es conserven byte a byte.
Les PR, els caps revisats i els solapaments són a [fronts-reviewed.json](fronts-reviewed.json).
Els arbres d'origen, immutables i sense truncament, i les coincidències de nom
necessàries es fixen a [origin-matches.json](origin-matches.json). Una coincidència
de nom genèric no s'interpreta com una equivalència funcional. La classificació
per fitxer és a la [matriu final 09](../../../04-casos-us/UC-053/09-matriu-consolidacio-final-2026-10-28.json).

Els [requisits abans del desenvolupament](requirements-before-completion.json)
es conserven com a tall històric. El resultat final dels 17 criteris és al
[dossier 08](../../../04-casos-us/UC-053/08-desenvolupament-complet-candidata-2026-10-28.md).
No s'ha promocionat el contracte `LEGACY_IDENTITY` de #918/#992 ni documentació
històrica sense revalidar-la.

## NO EXECUTAT i comprovacions posteriors

| Verificació | Estat i tractament |
| --- | --- |
| Suite MySQL/HTTP UC-082 adaptada a V3 | **NO EXECUTAT**. El fixture de `run-uc082-mysql.php` s'actualitza amb els camps, taules i contractes vigents; es comprova sintaxi, sense crear cap BD. |
| MySQL real, SQL, motors, locks, concurrència i fallades entre servidors | **NO EXECUTAT**. Les proves PDO no substitueixen aquestes garanties. |
| Navegador, SSO, cookies, HTTP/CSRF, rols i grants efectius | **NO EXECUTAT**. Requereixen l'entorn autoritzat. |
| Builder global, paquet transferible, FTP i hosting | **NO EXECUTAT**. Només es valida la clausura acotada i la composició del manifest. |
| CI remota de la continuació | **No emprada com a evidència de validació.** No s'han rellançat les verificacions ajornades; l'estat automàtic de la PR es consulta separadament del resultat local. |
| Migracions, configuració de secrets, activació de flags o workers | **NO EXECUTAT**. Aquesta publicació no els autoritza ni els aplica. |
| Integració a main i desplegament | **NO EXECUTAT**. Es manté la prohibició expressa de merge i desplegament. |

La QA posterior ha de fer servir fixtures autoritzades per a cas individual,
grup A/B, estat/història/checkpoint perduts o corruptes, outbox amb lease perdut,
factura abans del cobrament, rectificació/compensació/devolució, fonts caigudes,
respostes perdudes i actors amb permisos diferents. La correcció fiscal o
econòmica material continua pertanyent a la seva UC, amb la validació que li
correspongui. Un incident derivat continua pendent de verificació de la causa.
