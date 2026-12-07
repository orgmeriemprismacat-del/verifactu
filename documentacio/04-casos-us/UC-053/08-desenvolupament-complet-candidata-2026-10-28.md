# UC-053 · Desenvolupament complet en candidata · 28/10/2026

**SUPERAT PER [10 · Integració a main](10-integracio-main-2026-10-28.md)**, només
pel que fa a l'estat d'integració: #1393 està fusionada a
`3fc0d618dd8d553dda7252dadea29c2206c19373` i el desenvolupament del perímetre
està complet a main. Aquest document conserva els criteris, el detall funcional,
els SHA de candidata i les proves històriques; no s'han reexecutat durant el merge.

**Qualificació del perímetre:** **DESENVOLUPAMENT COMPLET EN CANDIDATA**.
El codi publicat identificat a l'apartat 1 acredita 14 suites, 483 comprovacions
PASS i 32 comprovacions de sintaxi PASS; els blobs remots coincideixen amb el
lot de l'[evidència de validació](../../05-proves-i-evidencies/UC-053/2026-10-28-desenvolupament-complet/README.md).
Aquesta qualificació descriu el desenvolupament del recorregut UC-053 i les
dependències que necessita. No certifica la seva integració a `main`, l'execució
en entorn ni el desplegament.

La continuació resol els buits de detecció del resum versionat, pont WEB i detall
econòmic, incorpora investigació i derivació amb prova immutable, conserva la
recuperació canònica i declara els fitxers necessaris al paquet. La decisió
[DEC-UC053-COMPLECIO-2026-10-28-01](../../../00-control/01-governanca/DEC-UC053-COMPLECIO-2026-10-28-01.md)
recull l'autorització expressa de completar aquesta implementació. Continuen
vigents les prohibicions de merge, desplegament, FTP, migracions de BD i
activacions de flags.

## 1. Fonts, SHA i estat de publicació

| Tall | Referència fixada | Estat d'aquest dossier |
| --- | --- | --- |
| Base canònica revisada | `main@ebc252d5fbe687741405b14262c1feddb821b272`, arbre `60d4e64bfb154c302c0308201e93bf0f9b494949` | Implementació integrada que s'ha pres com a base. |
| Base final reconsultada | `main@673c94ab332e6495ce823fa0c101b76b0896b46b`, arbre `cf376c31b73d6cbde0b708eda6d5b31809a7daaf` | Incorpora sis commits d'UC-128. Cap canvi a les 67 fonts de runtime UC-053; el registre comú es conserva íntegre i s'hi afegeix només la secció UC-053. |
| Auditoria inicial | Codi `e4acc336c2cbd0e20800b57f22cd224b51ecba80`; addendum `d64c3d53523eb74f05f19a2d58a314bee588acd2` | Històric publicat a #1393; no contenia tot el desenvolupament d'aquesta continuació. |
| Publicació d'aquesta continuació | `8c615767c5bd233db3850072ac8f6c1d7de2e90f`, [PR #1393](https://github.com/orgmeriemprismacat-del/verifactu/pull/1393) | Codi publicat i verificat: 116 entrades del lot acumulat amb blob exacte. L'addendum posterior només fixa documentació i evidència de publicació. |
| Integració i entorn | Sense merge ni desplegament | Proves d'entorn NO EXECUTADES; cap migració ni flag activat. |

La publicació reubica la candidata sobre aquesta base final amb un commit d'un
sol pare; no fusiona UC-053 a `main`. Es preserva el tall anterior publicat i els
seus blobs. La [comparació de bases](../../05-proves-i-evidencies/UC-053/2026-10-28-desenvolupament-complet/base-reconciliation.json)
fixa els 28 fitxers del canvi concurrent, l'únic solapament documental i la
identitat del codi provat. Les autoritzacions de merge d'UC-128 només corresponen
a aquell front i no s'apliquen a UC-053.

S'han reconsultat [AGENTS.md](../../../AGENTS.md), el
[protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md),
el [registre canònic](../../../00-control/01-governanca/registre-decisions.md),
el [dossier UC-082](../UC-082/README.md), les decisions d'UC-047/081/082 i les
fonts històriques d'UC-053. Les regles aplicades són
DEC-UC047-STATE-2026-10-16-01, DEC-UC082-IMPLEMENTACIO-2026-10-27-01,
DEC-UC082-INTEGRACIO-MAIN-2026-10-27-02 i la continuació UC-053 indicada més amunt.

La [fitxa funcional original al tall revisat](https://github.com/orgmeriemprismacat-del/verifactu/blob/ebc252d5fbe687741405b14262c1feddb821b272/documentacio-pendent-validacio/06-fitxes-funcionals/uc-053.md)
és un esborrany `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW`.
S'ha revalidat amb el [recorregut UML històric](https://github.com/orgmeriemprismacat-del/verifactu/blob/ebc252d5fbe687741405b14262c1feddb821b272/documentacio-pendent-validacio/07-uml-integrat/uc-053-detectar-resoldre-divergencies.md)
i el codi actual. Les formulacions generals sobre AEAT, documents, avisos o
correccions econòmiques no autoritzen productors nous ni converteixen totes
les UC del sistema en criteris d'acceptació d'UC-053.

### Integrat, consolidat en candidata i fora de l'abast

**Ja integrat a la base:** comparador i panell UC-082, ledger de conciliació,
commands recuperables, UC-086, resum versionat i recuperació UC-047, writer i
outbox de relacions WEB, manteniment UC-044, lifecycle d'incidències UC-081 i
components de balanç individual/confirmat. Els merges revisats inclouen #1356
(`9dd5685d087ed291cb89e4e31411038548523208`), #1348
(`4bf225b1eb70abbe2de52aef6d44050dcdab1028`), #946
(`bf529eff422da73372b4441a9e2944f9456cd4b8`) i #1329
(`76261957de7c39f780273b360e017fcf69965779`).

**Implementat o promocionat en aquesta candidata:** adaptació V3 del comparador
i consumidor, lectura estructurada de resum, detall de factures/relacions/balanç,
investigació HTTP/CLI, derivació UC-081 i rebuts, proves i manifest modular.
Les tres promocions exactes es detallen a l'apartat 8. La mera existència d'una
PR oberta no es compta com a integració a `main`.

**Límits deliberats:** abast explícit d'inscripcions, sense rastreig global de
tota factura òrfena; sense migració del ledger històric `LEGACY_IDENTITY`;
sense reparador fiscal o monetari general; sense tancament automàtic d'altres
causes o d'incidències globals. Una família complexa amb diagnòstic, prova i
derivació `REVIEW` és un resultat de desenvolupament correcte. Un `MATCH` o
`RESOLVED` sense prova de la causa seria un defecte.

## 2. Disset criteris d'acceptació revalidats

La matriu següent correspon al perímetre candidat. Els tests indicats són
portes de validació de desenvolupament; els seus resultats finals són els de
l'[evidència del lot](../../05-proves-i-evidencies/UC-053/2026-10-28-desenvolupament-complet/validation.json).
La llista de requisits es deriva de les fonts reconsultades, no d'una presumpció
que l'auditoria inicial ja hagués completat la UC.

| Criteri | Entrada i servei que el materialitzen | Persistència o prova exigida | Cobertura i límit |
| --- | --- | --- | --- |
| **AC01 · Abast i identitat** | `preview/compare` canònics; `LegacyReconciliationComparisonService`. D'1 a 500 IDs d'inscripció explícits. | Snapshot amb `INSCRIPCIO:<id>`, relacions i UUID de factura; no equivalència per IDPAG o agrupador. | Suites V3 i UC-082. No és un escaneig global de tots els documents. |
| **AC02 · Autorització** | `LegacyDivergencePanel`, sessió existent i rols del servidor; CLI privada amb actor de procés. | Context UC-086, motiu i correlació. Lectura, gestió i obertura d'incidència tenen controls diferenciats. | Tests de frontera i UI. SSO, rols i grants reals són prova d'entorn posterior. |
| **AC03 · Relacions d'origen i pont WEB** | `LegacyReconciliationDetailReader::capture`, dins la captura canònica. | Relacions SIF, prova de línia i `WEB.fact_rels` per UUID, tipus i grup; absències, duplicats o contradiccions conservats. | Tests de detall A/R, relació òrfena i grup aliè. La correcció correspon a UC-044/worker. |
| **AC04 · Resum vigent versionat** | `LegacyReconciliationSummaryReader` i classificador pur `LegacyVersionedSummaryEvidence`. | Revisions SIF, estat/historial WEB, journal i checkpoint de la matrícula; cap fallback a notes. | V3: esquema absent/parcial, estat perdut, revisions/hashes, journal incomplet i abast de grup. Ambigüitat manté la causa pendent. |
| **AC05 · Diners confirmats i atribució** | `DecimalAmount`, `EnrollmentFundMovementRepository`, `ConfirmedInvoicePaymentBalanceReader`. | Imports decimals exactes, transaccions confirmades, assignacions i moviments individuals. | V3/detall. `PAGAMENT` i `A_PAGAR` no acrediten una entrada bancària ni justifiquen fabricar un cobrament. |
| **AC06 · Estat de cobrament i famílies complexes** | Detall reutilitza `PaymentStatusCalculator` i el balanç canònic. | Total, tipus, estat i balanç confirmat; classificació `SIMPLE`, `REVIEW_REQUIRED` o `MISSING`. | Detall: conflicte simple reproduïble, factura abans del cobrament, sobrepagament coherent, grup/rectificativa/lifecycle en revisió. |
| **AC07 · Captura acotada i consistent** | Comparador propietari de les transaccions; readers sense begin/commit ni writer. | Dues connexions independents, lectures ordenades i limitades, motors comprovats, finestra UTC de captura. | Tests V3/detall amb errors i límits. No s'afirma un instant atòmic distribuït entre SIF i WEB. |
| **AC08 · Lot i causa immutables** | `compare`, repository canònic i `LegacyReconciliationEvidence`. | `reconciliation_run`, `reconciliation_item`, versió, hashes i auditoria en commit SIF. | V3 i regressió V2: reordenació JSON admissible, mutació rebutjada, clau incompatible en conflicte. |
| **AC09 · Investigació operativa** | `investigate`, panell `/sif/divergencies/` i CLI d'investigació. | Item/prova congelada, situació actual si disponible, valors mínims, diagnòstic i historial. | Tests de servei/frontera/UI, render segur i preview invalidada quan canvia la revisió. Font caiguda s'exposa com a indisponible. |
| **AC10 · Reparació de resum segura** | `resolve/SYNC_SUMMARY` canònic delega `LegacySummaryRecoveryService::project`. | Reserva durable abans de WEB; writer separat i relacions limitades a la matrícula seleccionada. | Suite V3 de recuperació i regressió del consumidor. No es reexecuta una projecció amb prova pendent/ambigua. |
| **AC11 · Tancament per causa** | `resolve/VERIFY` o postcondició de `SYNC_SUMMARY`. | Nova captura, locks SIF, mateix item/hash i desaparició acreditada de la causa. | V3/regressió: cap tancament només per una nota, resposta del writer o canvi d'item. Altres causes continuen pendents. |
| **AC12 · Reintent i resposta incerta** | Workflow canònic i recuperació de la UI. | `legacy_reconciliation_command`, reserva ancorada i rebut terminal verificat. | Suites de frontera/recuperació/UI. Reintent amb la mateixa ordre; PENDING antic sense prova exigeix revisió i clau nova. |
| **AC13 · Auditoria UC-086** | `PaymentActionGateway` i context dels adaptadors. | `payment_action_event` REQUESTED/terminal; mutació local i terminal dins la mateixa transacció. | Tests de servei/workflow: errors i rollback. No se substitueix per una CLI que només escrigui auditoria funcional. |
| **AC14 · Derivació supervisada** | `refer` i `LegacyReconciliationCaseRepository`, amb `IncidentRepository` existent. | Incident, OPEN, rebut `UC053-CASE-1` i terminal UC-086 atòmics. | Tests de servei: permisos, hash, replay, incident/OPEN absent o alterat, rollback i replay després de lifecycle legítim. Item pendent fins a reverificació. |
| **AC15 · Efectes limitats al domini** | Investigació, derivació i delegació de resum, sense nous productors fiscals/monetaris. | Només ledger/auditoria, incident existent i resum UC-047 elegible. | Revisió del recorregut i proves de frontera. Documents, AEAT, correus i accés acadèmic depenen de la UC correctiva corresponent. |
| **AC16 · Paquet runtime complet** | `uc053-runtime-manifest.cjs`, composició amb el builder existent. | Fitxers nous i worker declarats una vegada; manifest PAY base i mòdul UC-091 preservats. | Test modular de packaging i comparació dels blobs promocionats. No s'ha construït/desplegat un paquet global. |
| **AC17 · Dossier i evidència traçables** | Aquest document, README, decisió i evidències del mateix lot. | SHA de base/publicació, procedència, scripts i resultats separats d'entorn. | Revisió documental i comprovació d'enllaços. 06/07 històrics conservats, amb superació limitada al delta candidat. |

## 3. Entrades, consumidors i persistència

### Rutes i permisos

| Ruta o CLI | Operacions i controls |
| --- | --- |
| `/sif/reconciliacio/index.php`, `actions.php` | Entrada canònica ja integrada per previsualitzar, confirmar i consultar comparacions. Continua utilitzant el mateix comparador/workflow ampliat. |
| [`/sif/divergencies/index.php`](../../../sif/public/sif/divergencies/index.php) | Obre un item per UUID o seleccionant un lot; mostra prova congelada i actual, recomanació i historial. Sessió de servidor, TTL de 30 minuts, rol de lectura i entorn admès. |
| [`/sif/divergencies/actions.php`](../../../sif/public/sif/divergencies/actions.php) | POST JSON, CSRF, cos màxim 64 KiB, errors públics acotats. Actor i rols provenen de la sessió, no del JSON. |
| [`review-sif-legacy.php`](../../../sif/scripts/review-sif-legacy.php) | CLI privada del workflow canònic; JSON per stdin i `--actor=ID`. La frontera de confiança és l'accés autoritzat al procés. |
| [`review-legacy-divergence.php`](../../../sif/scripts/review-legacy-divergence.php) | `list`, `view`, `inspect`, `investigate`, `refer`, `resolve`; JSON per stdin i `--actor=ID`. `refer`/`resolve` requereixen també `--apply`. |

Els adaptadors nous admeten `test`, `development` i `preproduction`; deneguen
producció. `SIF_RECONCILIATION_READ_ROLES` habilita la lectura;
`SIF_RECONCILIATION_MANAGE_ROLES`, la gestió. La derivació exigeix a més el rol
d'obertura configurat a `incidents.open_roles`, amb les precedències ja existents
a [`sif.php`](../../../sif/config/sif.php). Cap canvi d'aquests valors forma part
de l'execució del lot.

La UI guarda una ordre pendent **abans** d'enviar-la, sota una clau de pestanya
vinculada a actor i entorn. Una resposta incerta conserva la petició exacta per
reintentar-la. Un rebuig 409/422 permet arxivar l'intent conservant-ne la prova,
tornar a investigar i preparar una ordre nova; arxivar no declara cap correcció
ni resol la divergència. Es comproven les escriptures de `sessionStorage`; si
la recuperació no es pot conservar, l'acció queda bloquejada. La prova es pinta
com a text, i canviar UUID o motiu invalida la revisió utilitzable per actuar.

### Traça de la consulta i de la decisió

1. **Seleccionar i capturar.** El comparador valida l'abast, inicia captures SIF
   i WEB separades i llegeix inscripció, relacions, factures, pagaments,
   assignacions, moviments individuals, detall del pont i resum versionat.
   Les consultes són ordenades i acotades. Els readers participen en les
   transaccions del caller i no les confirmen.
2. **Previsualitzar i conservar.** El hash representa les fonts capturades.
   Confirmar requereix el hash de la previsualització actual. El lot i un item
   per causa es guarden al ledger canònic amb l'evidència i l'auditoria.
   `COMPLETED` significa que el lot s'ha calculat, no que totes les causes
   s'hagin resolt.
3. **Investigar.** `LegacyReconciliationInvestigationService` valida la prova
   congelada i captura l'estat actual de la matrícula. Si WEB no està disponible,
   la prova congelada i la derivació continuen accessibles amb SIF; l'estat viu
   consta com `SOURCE_UNAVAILABLE`. No es converteix l'error en una comparació
   buida. Sota transacció es comprova de nou la identitat de l'item abans de
   retornar la investigació i l'historial.
4. **Escollir una acció.** `VERIFY` torna a comprovar una correcció externa;
   `SYNC_SUMMARY` delega només el resum elegible; `refer` obre una incidència
   traçada per al domini correctiu indicat. Les ordres de la nova entrada
   incorporen `expected_item_evidence_hash`, motiu i clau estable.
5. **Concloure o mantenir pendent.** El workflow reverifica fonts i causa,
   bloqueja les proves SIF rellevants i confronta el snapshot final amb el
   verificat. Resolució d'item, rebut del command i auditoria terminal es
   confirmen conjuntament a SIF. Una derivació no passa per aquest tancament:
   conserva expressament `PENDING` i `requires_verification=true`.

### Taules implicades i propietat

| Domini | Lectures o escriptures del recorregut |
| --- | --- |
| Fonts de negoci SIF | Lectura de `factura`, `fact_rels`, prova de línia, `factura_rectificacio`, `payment_transaction`, `payment_allocation` i `enrollment_fund_movement`. UC-053 no reescriu aquestes fonts. |
| Fonts legacy WEB | Lectura d'`inscripcions` i `fact_rels`; `IDPAG` i `FACTURA_RELACIONADA` són referències, no identitats fiscals ni prova de diners per si soles. |
| Resum UC-047 | Lectura de `sif_legacy_summary_revision`, `sif_legacy_summary_projection`, `sif_legacy_summary_projection_item` i `WEB.sif_legacy_summary_state/history`. La taula `projection_event` es comprova a l'inventari d'esquema; no es reconstrueix la prova a partir dels seus events. L'escriptura, inclosos els events del journal, es delega al servei UC-047 existent. |
| Conciliació canònica | `reconciliation_run`, `reconciliation_item`, `legacy_reconciliation_command`, amb versions, hashes, estat de causa i rebuts. |
| Auditoria | `payment_action_event` per UC-086 i `sif_audit_event` per prova funcional, resolució i derivació. |
| Derivació UC-081 | `errors_verifactu` i `sif_incident_action` mitjançant el repository existent; cap ledger ni lifecycle paral·lel. |

## 4. Contractes V3/V2 i diagnòstic

### Evidència nova i compatibilitat

`UC082-ENROLLMENT-3` conserva els camps canònics d'inscripció, legacy, factures,
pagaments, fons, saldo disponible i causes; hi afegeix `summary` i `detail`.
`LegacyReconciliationEvidence` calcula un hash determinista ordenant
recursivament les claus dels objectes i conservant l'ordre de les llistes.
La validació de lectura comprova formes, codis coneguts, identitat, presència
de fonts, correspondència entre el detall i els camps primaris i inclusió dels
diagnòstics al conjunt de causes.

Les captures `UC082-ENROLLMENT-2` es continuen llegint amb la restauració de
l'ordre de camps original i els seus hashes originals. No s'actualitzen les
captures antigues a V3 ni s'inventa detall que no contenien. Les verificacions
noves es fan contra les fonts actuals; una causa antiga de resum no es tanca si
la prova estructurada actual encara té una causa de resum. Una clau de lot
V2 reutilitzada per a una comparació nova V3 genera 409 per versió/hash
incompatibles; cal una clau nova. Això no impedeix el replay vàlid dels
comandaments V2 ja completats ni reescriu la seva prova.

### Resum estructurat i abast per matrícula

L'estat vigent necessita la concordança de revisió, snapshot, estat WEB,
historial, projecció i checkpoint verificat de la matrícula. L'inventari
d'esquema distingeix `COMPLETE`, `ABSENT` i `INCOMPLETE`. Els dos darrers
generen `SUMMARY_VERSIONED_SCHEMA_MISSING` o
`SUMMARY_VERSIONED_SCHEMA_INCOMPLETE`; no habiliten una lectura de notes com
a substitut. Les captures V3 no seleccionen notes personals d'`OBSERVACIONS`.

La projecció d'un altre participant d'una factura de grup no prova que la
matrícula seleccionada s'hagi projectat. El reader demostra l'abast de la
projecció a partir del contracte UC-047 i la seva clau/header. Quan no ho pot
demostrar, conserva `SUMMARY_VERSIONED_PROJECTION_SCOPE_UNVERIFIED`; no
persisteix un payload opac arbitrari, sinó el seu digest. Una projecció
que inclou la matrícula però ha perdut el checkpoint tampoc es tracta com si
mai no hagués existit. La prova de grup s'avalua abans de delegar al classificador
pur promocionat, sense modificar-ne el blob d'origen.

L'absència inicial acreditada pot produir `SYNC_PENDING`. Un estat perdut,
historial contradictori, journal pendent o prova corrupta/ambigua exigeix
recuperació o revisió propietària UC-047. La nova UI ofereix recuperar el resum
quan hi ha fonts presents, esquema complet i `SYNC_PENDING` com a únic
diagnòstic del resum, sense conflicte d'origen ni relacions/factura SIF
invàlides o ambigües. Conserva els controls d'identitat i elegibilitat del
backend. Una causa econòmica independent com `ECONOMIC_HISTORY_REVIEW` no
impedeix aquesta projecció acotada: el seu item continua pendent perquè
projectar el resum no reassigna diners ni acredita la seva correcció.

### Detall de factures, relacions i balanç

El contracte `UC053-DETAIL-1` exposa UUID, número visible, tipus, estats, total,
balanç confirmat, estat calculat quan és comparable, relacions d'origen/WEB,
referències i diagnòstics. Exclou noms, NIF, adreces, notes personals i secrets.
El reader reutilitza `ConfirmedInvoicePaymentBalanceReader`, `DecimalAmount`
i `PaymentStatusCalculator`; no crea una segona regla de càlcul econòmic.

La comparació automàtica del balanç es restringeix a un cas simple amb origen
individual acreditat. Grups, diverses factures, rectificacions, devolucions,
compensacions, lifecycle o rebuts compartits sense atribució comprovable
produeixen `REVIEW_REQUIRED`. Una factura abans del cobrament, un IDPAG encara
absent, una diferència legítima d'`A_PAGAR` o un sobrepagament coherent no són,
per si sols, una divergència inventada. El total negatiu d'una rectificativa
no s'etiqueta com a import invàlid per aquest motiu.

Els codis de detall són `SIF_RELATION_INVALID`, `SIF_RELATION_AMBIGUOUS`,
`SIF_INVOICE_MISSING`, `WEB_LINK_MISSING`, `WEB_LINK_DUPLICATE`,
`WEB_LINK_CONFLICT`, `SIF_PAYMENT_STATE_CONFLICT`, `PAYMENT_AMOUNT_CONFLICT`,
`PAYMENT_BALANCE_REVIEW` i `ECONOMIC_HISTORY_REVIEW`.
La selecció conserva una relació SIF encara que en falti la factura; no l'amaga
amb un inner join. El pont compara UUID i tipus A/R, sense assumir que un
agrupador compartit faci equivalents els documents.

## 5. Derivació, atomicitat i replay

La derivació exigeix rol de gestió de conciliació **i** rol d'obertura
d'incidències. El servidor valida que la destinació sigui adequada al codi,
que l'item sigui canònic i que el seu hash coincideixi amb la prova revisada.
S'adquireix un lock de command i un lock d'item, evitant que la mateixa clau
derivi dos items diferents. Abans d'escriure es comprova el motor InnoDB de
les cinc taules implicades en la transacció.

`IncidentRepository::openDetailedWithJournal` crea l'incident i el seu OPEN
dins la transacció del gateway, amb savepoint quan hi ha caller. La mateixa
transacció escriu el rebut `UC053-CASE-1` a `sif_audit_event` i el terminal
UC-086. Una fallada no pot deixar l'incident confirmat sense el rebut del
mateix intent. Un incident reutilitzat sense aquest rebut atòmic es tracta
com a conflicte per investigar.

El replay confronta command, actor, motiu, entorn, item/run, destinació,
referència, hash d'entrada i hashes before/after. També comprova que existeixin
l'incident correcte i el seu OPEN íntegre, ancorat a la mateixa prova immutable.
Que UC-081 hagi modificat després l'estat de l'incident no invalida una obertura
legítima. La referència externa introduïda per l'operador queda qualificada
`OPERATOR_REPORTED`: no prova que un altre servei hagi executat la correcció.

L'historial mostra fins a 50 entrades recents i indica si n'hi ha més. Els
rebuts de derivació es validen abans de mostrar-los. Un històric corrupte no
es presenta com una derivació acreditada.

| Família de causa | Destinació orientativa disponible al servei |
| --- | --- |
| `SYNC_PENDING`, resum versionat o marcador històric | UC-047 i UC-081. |
| Pont WEB, relació SIF o font contradictòria/absent | UC-044 i UC-081; `SIF_SOURCE_MISSING` també UC-023. |
| Pagament no verificat | UC-025, UC-023 i UC-081. |
| Estat de cobrament, balanç o història econòmica en revisió | UC-074 i UC-081. |
| Atribució, prova individual o import | UC-056, UC-105 i UC-081. |
| Altres classificacions fiscals/de factura | UC-074, UC-030 i UC-081, quan correspon al diagnòstic. |

La taula és una guia de domini; no executa aquests correctors. La destinació
efectiva es valida contra el mapping del servei, i el lifecycle posterior
continua sent el d'UC-081/UC-008.

## 6. Errors, recuperació i efectes externs

| Situació | Resposta i prova conservada |
| --- | --- |
| Sessió, entorn, rol, CSRF o entrada invàlids | Denegació; cap permís es dedueix del cos JSON. Els errors públics no mostren SQL ni credencials. |
| Font viva indisponible durant una investigació | Prova congelada consultable, `SOURCE_UNAVAILABLE`, sense `MATCH` fabricat ni habilitació de verificació basada en un snapshot buit. |
| Font, motor o límit incompatible durant captura | Error o diagnòstic estructurat segons el contracte; no es persisteix una comparació falsa de zero diferències. |
| Hash de preview/item desactualitzat o prova alterada | 409. Cal rellegir la situació; no s'executa una ordre sobre una prova diferent de la revisada. |
| Reserva nova fallida | No s'obre el writer UC-047 ni s'intenta el commit WEB. |
| Commit WEB fet però confirmació/terminal SIF perduts | Es conserva el command PENDING i el journal UC-047. El reintent amb la mateixa clau comprova l'estat estructurat aplicat abans de tornar a projectar. |
| PENDING històric sense ancoratge immutable | 409 abans de reparar: es conserva l'intent i cal una nova previsualització revisada i una clau nova. |
| Resposta perduda després d'un terminal vàlid | Replay del rebut comprovat, sense reconstruir-lo a partir de fonts vives canviants ni repetir la mutació. |
| Causa encara present, esquema incomplet o família complexa | Item pendent amb prova i destinació de revisió. No hi ha tancament automàtic general. |
| Fallada d'incident, OPEN, rebut o auditoria terminal | Rollback de la derivació local; un replay sense prova íntegra es rebutja. |

SIF i WEB tenen transaccions independents: la finestra de captura i les
postcondicions no constitueixen una transacció distribuïda ni una garantia
d'absència de canvis futurs. L'execució real dels locks, grants, concurrència
i recuperació entre servidors continua pendent de prova d'entorn.

**Documents i notificacions:** el recorregut UC-053 no genera PDF/QR, XML fiscal,
enviaments AEAT, correus, SMS ni altes acadèmiques. La derivació crea una
incidència i la seva prova; no és un emissor de comunicacions. Si una UC
correctiva requereix rectificació, document, avís o canvi d'accés, s'apliquen
els seus permisos, precondicions i verificacions. La seva mera presència al
repositori no es compta com a efecte executat per UC-053.

## 7. Configuració, esquema i dades posteriors

La candidata reutilitza els esquemes ja definits de conciliació, auditoria,
incidències, saldo i resum UC-047. **No incorpora ni executa una migració nova.**
Cal comprovar en l'entorn autoritzat que les taules i columnes existents són
les esperades, els motors són transaccionals i l'usuari té els permisos mínims.
Un esquema incomplet no es resol activant un fallback de notes.

Les connexions SIF i WEB de lectura han de ser independents i apuntar al mateix
entorn lògic. La lectura/investigació no requereix obrir el writer. La reparació
UC-047 usa el connector privat existent `Uc047LegacyWebWriterConnection`,
amb `SIF_UC047_WEB_WRITE_ENABLED` i credencials `SIF_UC047_WEB_WRITE_*` coherents
amb el lector i diferents de les de lectura. Aquest dossier descriu aquests
requisits; no autoritza omplir secrets ni activar-los.

Per al subrecorregut del pont WEB es conserven
`SIF_WEB_FACT_RELS_OUTBOX_ENABLED` i `SIF_WEB_FACT_RELS_WORKER_ENABLED`, les
credencials privades i el control d'entorn del worker. La presència del fitxer
al manifest no activa l'outbox ni agenda el procés.

Les dades de prova posteriors han d'incloure: cas individual coherent; import
o estat de cobrament contradictori; relació WEB absent/duplicada/de tipus
incorrecte; grup amb un participant ja projectat i un altre encara absent;
checkpoint perdut, estat/historial alterat o journal pendent; factura anterior
al cobrament; rectificativa/devolució/compensació en revisió; indisponibilitat
WEB; resposta perduda; intents concurrents; permisos separats i posterior
lifecycle legítim d'una incidència derivada. S'han d'utilitzar fixtures
autoritzades sense dades personals innecessàries.

## 8. Consolidació, procedència i paquet

La comparació d'origen del tall inicial continua disponible a la
[matriu 07](07-matriu-consolidacio-2026-10-28.json). La
[matriu final 09](09-matriu-consolidacio-final-2026-10-28.json) classifica 119
entrades i fixa els blobs del delta i les dependències: 65 ja consolidades,
10 adaptades, 18 substituïdes i 26 pendents de promoció **a main**, amb el codi
necessari ja compost a la candidata. Aquesta darrera categoria no identifica
codi pendent d'implementar. `original/` es conserva
immutable i `codi-drive/` continua sent una font de contrast. Els endpoints
retirats o protegits no es reobren, i no es restauren escriptures fiscals
antigues ni secrets. Que el canònic difereixi d'aquells orígens no és, per si
sol, un defecte.

| Lot necessari | Classificació en la candidata i procedència |
| --- | --- |
| Comparador, workflow, ledger, UC-086 i serveis UC-047/044/081 | **Ja consolidats a main**, amb adaptacions del comparador/consumidor a V3 i preservació de V2 en aquesta candidata. |
| `LegacyReconciliationSummaryReader`, `LegacyReconciliationEvidence`, `LegacyReconciliationDetailReader` | **Adaptats/nous canònics** per connectar les proves al ledger vigent. Reutilitzen les regles i els components actuals; no importen el consumidor històric. |
| `LegacyVersionedSummaryEvidence.php` i prova pura propietària | **Promoció exacta de #918** a `80a78582d1559a8941e136a38f432acba16ea1ee`. Només el classificador pur revalidat i el seu test. |
| Diagnòstic CSV `reconcile_4bd.py` i prova propietària | **Promoció exacta de #980** a `3a36a882a924dfd9f4b029fc54b73cb12f0305c0`. Conserva la correcció de classificació `RECTIFICATIVA`; és un diagnòstic auxiliar, no el ledger operatiu. |
| `sync-web-invoice-relations.php` i prova propietària | **Promoció exacta de #997** a `49e38d1521d84c2ed9323e99760f66605958e68d`. Conserva el resultat del worker quan ha perdut el lease; no crea un executor competidor. |
| Investigació, repository de rebuts, adaptador, UI i CLI | **Nous canònics**, sobre el workflow i el lifecycle d'incidències existents. |
| `uc053-runtime-manifest.cjs` i composició del builder | **Consolidació modular**: declara el runtime nou i el worker omès al manifest base; conserva PAY i UC-091. |
| Resolvers/CLI `LEGACY_IDENTITY`, vies fiscals retirades i documentació històrica no revalidada | **Substituïts o no promocionats**. No són dependències runtime d'aquest recorregut. |

Fonts de les tres promocions:
[#918](https://github.com/orgmeriemprismacat-del/verifactu/tree/80a78582d1559a8941e136a38f432acba16ea1ee),
[#980](https://github.com/orgmeriemprismacat-del/verifactu/tree/3a36a882a924dfd9f4b029fc54b73cb12f0305c0) i
[#997](https://github.com/orgmeriemprismacat-del/verifactu/tree/49e38d1521d84c2ed9323e99760f66605958e68d).
La identitat exacta dels fitxers promocionats i la clausura del runtime es
consignen a l'[evidència del manifest](../../05-proves-i-evidencies/UC-053/2026-10-28-desenvolupament-complet/runtime-manifest.json).
No s'han importat en bloc els documents ni les altres implementacions de #918.

Els sis blobs que es componen sense alterar les implementacions propietàries
són els següents:

| Front | Fitxer pinat a la font | Blob Git |
| --- | --- | --- |
| #918 | [`sif/src/Service/LegacyVersionedSummaryEvidence.php`](https://github.com/orgmeriemprismacat-del/verifactu/blob/80a78582d1559a8941e136a38f432acba16ea1ee/sif/src/Service/LegacyVersionedSummaryEvidence.php) | `dec47c5c9147fc8b2094a60b51d3b49ae8731f47` |
| #918 | [`sif/tests/run-uc053-versioned-evidence-pure.php`](https://github.com/orgmeriemprismacat-del/verifactu/blob/80a78582d1559a8941e136a38f432acba16ea1ee/sif/tests/run-uc053-versioned-evidence-pure.php) | `e30ed169fbeb1d789f14824cb3549362a35abcdc` |
| #980 | [`documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/reconcile_4bd.py`](https://github.com/orgmeriemprismacat-del/verifactu/blob/3a36a882a924dfd9f4b029fc54b73cb12f0305c0/documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/reconcile_4bd.py) | `e5c3c5d4f1c3d69dbbd7d169b366f79ba3c831bb` |
| #980 | [`documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/test_reconcile_4bd.py`](https://github.com/orgmeriemprismacat-del/verifactu/blob/3a36a882a924dfd9f4b029fc54b73cb12f0305c0/documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/test_reconcile_4bd.py) | `b96a55657f7eb9535deed55293c0d44db5bd6a98` |
| #997 | [`sif/scripts/sync-web-invoice-relations.php`](https://github.com/orgmeriemprismacat-del/verifactu/blob/49e38d1521d84c2ed9323e99760f66605958e68d/sif/scripts/sync-web-invoice-relations.php) | `f579d1aba04686384e5042304909800d6cd31c6f` |
| #997 | [`sif/tests/run-web-relation-worker-summary-no-db.php`](https://github.com/orgmeriemprismacat-del/verifactu/blob/49e38d1521d84c2ed9323e99760f66605958e68d/sif/tests/run-web-relation-worker-summary-no-db.php) | `7070c550f183b3efb82ac8320a3cd7889d9c34ee` |

El subrecorregut de relacions WEB ja té productor: `InvoiceRepository`
encola dins la transacció fiscal autoritzada. El worker privat fa claim amb
lease/token, aplica el writer WEB i intenta el terminal SIF mitjançant CAS;
els estats i reintents són els existents. El delta #997 evita comptar un
processament com a completat quan aquest terminal no es pot confirmar perquè
el lease s'ha perdut. No modifica el significat fiscal de la factura.

El [mòdul UC-053](../../../sif/config/uc053-runtime-manifest.cjs) s'aplica després
del mòdul UC-091 a [`build-pay-dev-overlay.cjs`](../../../sif/scripts/build-pay-dev-overlay.cjs).
El test comprova llistes vàlides, absència de duplicats, dependències i
preservació de les entrades existents. Això verifica packaging de codi;
no certifica cap build global ni desplegament.

## 9. Proves, límits i condició de tancament del desenvolupament

Les execucions finals, versions dels runtimes, logs i totals estan concentrats
al [README d'evidència](../../05-proves-i-evidencies/UC-053/2026-10-28-desenvolupament-complet/README.md)
i a [`validation.json`](../../05-proves-i-evidencies/UC-053/2026-10-28-desenvolupament-complet/validation.json).
El resultat final és **483 PASS / 0 FAIL en 14 suites**, més **32 comprovacions
de sintaxi PASS**. La [verificació de publicació](../../05-proves-i-evidencies/UC-053/2026-10-28-desenvolupament-complet/publication.json)
fixa el commit de codi, la seva base i la identitat dels blobs remots. Aquesta
evidència habilita la qualificació de desenvolupament indicada a la capçalera
amb els límits d'execució següents.

| Tipus | Prova disponible i límit |
| --- | --- |
| **Revisió estàtica** | Traça d'entrades, permisos, consultes, transaccions, persistència, efectes, contractes, procedència i dependències. No equival a una execució de BD o HTTP. |
| **Execució local del nucli** | [`run-uc053-canonical-v3-no-db.php`](../../../sif/tests/run-uc053-canonical-v3-no-db.php), [`run-uc053-canonical-resolution-boundary-no-db.php`](../../../sif/tests/run-uc053-canonical-resolution-boundary-no-db.php): codi canònic i doubles PDO; V3, compatibilitat V2, integritat, verificació i replay. |
| **Execució local del detall** | [`run-uc053-detail-reader-no-db.php`](../../../sif/tests/run-uc053-detail-reader-no-db.php): reader i calculadors de producció, PDO simulat, sense connexió MySQL. |
| **Execució local de recuperació** | [`run-uc053-canonical-v3-recovery-no-db.php`](../../../sif/tests/run-uc053-canonical-v3-recovery-no-db.php): workflow/readers/auditoria reals; PDO i mutació UC-047 simulats. Prova la delegació i la recuperació, no un commit WEB real. |
| **Execució local de composició UC-047** | [`run-uc053-canonical-uc047-composition-no-db.php`](../../../sif/tests/run-uc053-canonical-uc047-composition-no-db.php): serveis i repositories UC-053/UC-047 reals amb model PDO. Inclou participants A/B de la mateixa factura, conservació de la prova d'A, fallada del terminal UC-053 després de la projecció i rollback WEB amb recuperació pel journal UC-047. No substitueix MySQL real. |
| **Execució local d'investigació i entrada** | [`run-uc053-investigation-no-db.php`](../../../sif/tests/run-uc053-investigation-no-db.php), [`run-uc053-panel-boundary-no-db.php`](../../../sif/tests/run-uc053-panel-boundary-no-db.php): servei, permisos, atomicitat, rebuts i frontera; sense SSO/servidor HTTP real. |
| **Execució de frontera CLI** | [`run-uc053-cli-boundary-no-db.php`](../../../sif/tests/run-uc053-cli-boundary-no-db.php): subprocessos reals per comprovar rebutjos abans de carregar configuració/PDO. No executa ordres de negoci. |
| **Execució local de UI** | [`uc053-investigation-panel.test.cjs`](../../../sif/tests/uc053-investigation-panel.test.cjs): DOM/adaptadors simulats, prova de dades mostrades, invalidació, recuperació i errors. No és QA visual en navegador autenticat. |
| **Execució local de consolidació** | [`run-uc053-canonical-runtime-manifest-no-db.cjs`](../../../sif/tests/run-uc053-canonical-runtime-manifest-no-db.cjs), [`run-uc053-versioned-evidence-pure.php`](../../../sif/tests/run-uc053-versioned-evidence-pure.php), proves propietàries #980/#997 i lint dels fitxers del lot. No s'ha executat el worker contra WEB. |
| **NO EXECUTAT · Entorn** | MySQL SIF/WEB real, sintaxi/plans/locks i concurrència real, SSO/CSRF HTTP efectiu, rols/grants, schemas instal·lats, secrets, flags, fixtures reals, commit entre servidors, worker programat i validació fiscal de casos concrets. Ajornats expressament. |

No hi ha un pendent de codi nou per construir un reparador universal de
documents, banc, AEAT o Moodle dins d'UC-053: aquests efectes tenen domini i
decisió propis. Sí continuen pendents, fora del tancament de desenvolupament
d'aquesta candidata, la integració autoritzada a `main`, la configuració i les
dades d'entorn, l'execució de la QA ajornada i qualsevol activació/desplegament
que la responsable autoritzi posteriorment.

**SUPERADA PER aquest dossier**, només per al delta implementat i publicat:
la qualificació de pendent de desenvolupament dels gaps de resum estructurat,
detall/pont WEB, investigació/derivació i runtime del
[tall 06](06-auditoria-consolidacio-main-2026-10-28.md). Aquell document i la
matriu 07 conserven els seus SHA, conclusions i proves històriques. La
superació no converteix una prova d'entorn no executada en PASS ni una branca
en implementació integrada. El criteri de tancament és el recorregut
implementat i provat del lot candidat, no l'acabament d'aquest informe.

