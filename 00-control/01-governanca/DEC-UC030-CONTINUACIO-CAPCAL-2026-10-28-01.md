# DEC-UC030-CONTINUACIO-CAPCAL-2026-10-28-01 — continuació revisada després d'un rebuig terminal

**Data:** 28/10/2026 (Europe/Madrid).  
**Autorització de desenvolupament:** ACORDADA quant a l'encàrrec. La responsable
indica literalment en aquesta sessió: «completa la implementacio fins a donar el
cas d'us com a DESENVOLUPAMENT COMPLET». Aquesta instrucció amplia el treball
d'auditoria i consolidació d'UC-030 fins a completar-ne la implementació.  
**Estat del contracte tècnic i operatiu següent:** PROPOSAT / PENDENT DE DECISIÓ
per a la seva ratificació i ús operatiu. No consta una aprovació expressa de la
nova excepció de continuació del capçal. Implementar-la inactiva per a revisió i
proves locals no equival a ratificar-la ni activar-la.  
**Aprovació de merge, desplegament, FTP, migracions de BD o flags:** cap en aquest
encàrrec. Les prohibicions expresses de la responsable continuen vigents.  
**Estat de la UC:** IMPLEMENTAT I PROVAT en candidata #1391. La certificació
canònica DESENVOLUPAMENT COMPLET continua pendent de consolidació i integració
segons DEC-GOV-UC-DEV-2026-10-16-01; la qualificació anterior de completitud
en candidata queda SUPERADA PER aquesta precisió i el dossier 06. Cap estat
de desenvolupament ratifica la proposta ni n'autoritza l'ús operatiu.

## 1. Problema, abast i fonts revalidades

Main reconsultat: `ebc252d5fbe687741405b14262c1feddb821b272`, arbre
`60d4e64bfb154c302c0308201e93bf0f9b494949`. UC-030 és l'acció funcional que deriva
a l'executor canònic UC-075 mitjançant la classificació/aprovació UC-074, segons
[DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01](DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md).
No requereix un segon emissor, una segona cua ni un altre worker fiscal.

El codi integrat conserva un resultat remot `REJECTED` com a `DEAD_LETTER`.
L'executor UC-075 pot crear un successor d'anul·lació aprovat amb
`RECHAZO_PREVIO`, però el worker continua trobant el predecessor terminal com a
primer registre de cua amb `STATUS <> 'SENT'`. Per tant, l'existència del nou
registre i de la seva cua `PENDING` no acredita que pugui arribar a remetre's.
L'[issue #1388](https://github.com/orgmeriemprismacat-del/verifactu/issues/1388)
conserva el defecte, la contraprova i la dependència entre UC-030/075 i UC-054/077.

Fonts vigents llegides abans de proposar el canvi:

- [Protocol de decisions](PROTOCOL-DECISIONS-2026-10-11.md) i
  [registre canònic](registre-decisions.md): diferenciar encàrrec, proposta,
  aprovació, codi en branca, proves, integració i ús operatiu.
- [DEC-UC054-RETRY-CONFIRMACIO-2026-10-26-01](../../documentacio/04-casos-us/UC-054/2026-10-26-regla-vigent-reintents.md):
  pressupost de tres intents totals per defecte, backoff, incidència,
  `REVIEW`/`UNCERTAIN`, capçal i `HOLD`; no autoritza saltar files ni reintentar-les
  manualment.
- [DEC-UC077-WORKER-2026-10-26-01](DEC-UC077-WORKER-2026-10-26-01.md):
  `REJECTED` terminal a `DEAD_LETTER`, evidència i incidència duradores;
  reconciliar un resultat no allibera implícitament el `HOLD` global.
- [DEC-UC075-IMPLEMENTACIO-2026-10-26-01](DEC-UC075-IMPLEMENTACIO-2026-10-26-01.md):
  recuperació d'anul·lació, font fiscal immutable, aprovació separada de
  l'execució, idempotència i configuració desactivada.

La PR d'auditoria [#1391](https://github.com/orgmeriemprismacat-del/verifactu/pull/1391)
estava OPEN/DRAFT al capçal `c42e7caf2062e52264ba9f97218164fd2f3e8f7b`
quan es va començar aquesta continuació. Les seves proves documentaven el
bloqueig; no implementaven la nova excepció. La PR UC-031
[#1392](https://github.com/orgmeriemprismacat-del/verifactu/pull/1392), capçal
`00cb2042be913e8a36f488fee5cc5377a535c1e3`, també documentava dependències,
sense aportar un alliberament terminal. No s'ha trobat un contracte de
continuació ja aprovat als fronts consultats.

## 2. Regla tècnica proposada

Després d'una revisió humana explícita i duradora, el selector del worker pot
reconèixer que **un resultat conegut i definitivament rebutjat** ja té un
successor d'anul·lació autoritzat i correlacionat. El predecessor conserva
`REJECTED` / `DEAD_LETTER`, la resposta original, els intents, els hashes i la
incidència. La revisió no el converteix en `SENT`, no el reobre a `PENDING` o
`RETRY`, no en repeteix SOAP i no modifica l'evidència fiscal anterior.

La continuació proposada exigeix simultàniament:

1. **Terminal inequívoc.** La fila original és `DEAD_LETTER` per un resultat
   fiscal conegut `REJECTED`. El seu últim intent vigent, el registre fiscal,
   la cua i l'evidència custodien el mateix resultat. Un esgotament de reintents,
   una fallada de lectura o la mera existència d'una incidència no ho acrediten.
   Un intent originàriament incert només pot servir després que la reconciliació
   canònica n'hagi fixat un terminal coherent; mai mentre continuï
   `UNCERTAIN`/`REVIEW`.
2. **Successor específic.** El predecessor pot ser un registre `ALTA` o
   `ANULACIO`; el successor suportat per aquesta proposta és exclusivament
   `ANULACIO` amb `RECHAZO_PREVIO`, creat pel circuit UC-074/075. Cal verificar
   l'aprovació i l'evidència d'execució congelades, la mateixa factura i el
   vincle exacte amb el predecessor. No es recalcula una decisió antiga amb una
   política nova ni se selecciona simplement l'últim registre mutable de la
   factura.
3. **Identitats i integritat concordants.** Es revaliden les relacions entre
   cua, factura, ordre/registre fiscal, predecessor, successor, aprovació,
   execució i últim intent; hashes dels payloads i evidències, entorn, destí i
   context de remissió. Una identitat absent, duplicada, ambigua, incompatible
   o una evidència no verificable impedeix crear o consumir la revisió.
4. **Successor encara no iniciat en confirmar.** La confirmació inicial exigeix
   la cua del successor `PENDING` amb zero intents. Aquest és un requisit per
   autoritzar la continuació inicial, no una condició immutable del rebut:
   després pot progressar a `PROCESSING`, `SENT`, `REVIEW` o a un resultat
   rebutjat sense invalidar retroactivament la revisió anterior. El rebut
   congela identitats i hashes, no una fotografia d'estats transitoris.
5. **Revisió humana independent de l'execució fiscal.** L'aprovació UC-074 i el
   commit UC-075 no autoritzen implícitament superar el predecessor. Cal una
   acció específica de revisió amb actor autenticat, rol autoritzat, motiu,
   dades mostrades i identitat de la petició. Separar els passos no inventa una
   nova obligació de persones diferents ni identificadors reals de rol.
6. **Ordre de cua preservat.** El capçal efectiu és el primer registre segons
   l'ordre canònic després de considerar únicament terminals amb una revisió
   vàlida. No es prioritza el successor per davant d'altres files `PENDING`,
   `RETRY`, `PROCESSING` o `REVIEW`; un altre terminal sense revisió també
   bloqueja. Si hi ha diversos terminals, cadascun necessita la seva pròpia
   traça vàlida. No hi ha una exclusió global de tots els `DEAD_LETTER`.
7. **Controls de remissió intactes.** Es preserven el mutex del worker, la
   reclamació transaccional, el pressupost d'intents, el backoff, els terminis,
   el mode/entorn i els gates AEAT existents. El `HOLD` global continua
   bloquejant encara que existeixi una revisió vàlida. El rebut no és una
   autorització general d'enviament ni una reconciliació del `HOLD`.

La selecció i la reclamació han de compartir la mateixa comprovació; validar
només la pantalla o el primer SELECT del worker deixa una via inconsistent.
Les dades autoritatives es tornen a comprovar sota els bloquejos pertinents
abans de persistir la revisió i abans de reclamar una fila per enviar-la.

## 3. Persistència, replays i recuperació

La revisió utilitza un event **append-only** a `sif_audit_event`, amb un tipus
específic de continuació. El document no introdueix una nova taula de cua ni
requereix editar migracions històriques. Es reutilitza el repositori canònic
d'auditoria, sense modificar-lo en aquest front.

El rebut identifica de manera duradora el terminal, el seu últim intent
rebutjat, el successor, l'aprovació/execució UC-074/075, hashes/evidències,
context d'entorn, actor/rol, motiu i identitat de petició. La resposta i la
consulta posterior han de permetre reconstruir aquesta mateixa correlació
després d'una pèrdua de resposta. Persistir l'event no declara que el successor
s'hagi enviat, acceptat o notificat.

Una petició idèntica pot recuperar el mateix rebut. Una clau reutilitzada amb
identitats, font, motiu o contingut material diferent produeix conflicte; no
crea una segona revisió incompatible. No es reescriu el primer event. La
concurrència ha de resoldre's amb el mateix contracte d'identitat i amb
revalidació transaccional. Un error abans del commit no deixa una autorització
parcial; un error de resposta després del commit es resol per consulta/replay.

La lectura d'un rebut és estricta: una fila d'auditoria present però malformada,
ambigua o no concordant no és prova suficient per continuar. El motor conserva
el bloqueig i retorna un diagnòstic controlat. El successor que posteriorment
entra en `REVIEW` o `DEAD_LETTER` queda subjecte als seus propis controls; el
rebut anterior no l'eximeix ni autoritza un nou successor automàtic.

## 4. Entrades, consumidor i configuració inactiva

La frontera de revisió proposada és
`sif/public/api/aeat/rejected-head-review.php`, amb un consumidor específic que
presenta predecessor, successor, evidència, motiu i resultat recuperable. La
lectura de prova reutilitza el servei `AeatRejectedHeadProof`.

La identitat i els rols provenen del servidor. El consumidor ha d'aplicar els
controls de sessió, autorització, origen/CSRF i signatura interna pertinents;
el navegador no proporciona una autorització, un hash fiscal de confiança ni
un actor arbitrari. La lectura i la confirmació es diferencien explícitament.

**Configuració per defecte:** gates de la nova revisió OFF i allowlists de rols
buides. La plantilla no assigna permisos operatius, no activa el transport i
no converteix un rol de lectura en permís de revisió. Les proves utilitzen
configuració explícita i dades sintètiques; no canvien la configuració efectiva
de cap entorn.

La projecció nova ha de distingir el capçal físic, el capçal efectiu després de
revisions verificades, el rebut aplicable i el `HOLD`. Un resultat de revisió
persistida o de continuació elegible no es presenta com a `ready_to_send`
global, acceptació AEAT ni certificat de desplegament.

## 5. Coexistència amb els fronts oberts i lectures operatives

La reconsulta de les 198 PR obertes i els seus fitxers no troba cap canvi obert
sobre `sif/src/Aeat/SerialWorker.php` o
`sif/src/Repository/FiscalQueueRepository.php` al tall d'aquesta proposta. S'hi
pot completar el recorregut additiu canònic, amb noves peces exclusives i proves,
sense crear una implementació alternativa als propietaris següents:

| Front consultat | Fitxers/frontera ocupats que no es reimplementen aquí |
| --- | --- |
| #922, `417c1d6b629f6e2a31476c9eacef4d209e885023` | `FiscalQueueProcessor.php`, `AeatOperationsReadRepository.php`. |
| #924, `c034f93a19641e6efd4a215a75f6943739363d84` | `FiscalQueueMetricsRepository.php`, `AeatQueueOperationalAlerts.php`, `api/aeat/operations.php`, `scripts/preflight-aeat-worker.php`. |
| #1026, `d4afe520a0d1d94c94acf706d85a8989f9c1ddf9` | Reconciliació AEAT, guards d'últim intent/registre i consistència de resposta terminal. |
| #1316, `8e888c791caeab0a881b5202a217b3f07411905b` | Writer/aprovació UC-074/075, `fiscal-record-correction.php`, configuració UC-074 i política transversal històrica. |
| #1363, `f6791954ce8ded382a159e2a067692da4cf8bf96` | `SifAuditEventRepository.php`; es consumeix el seu contracte existent. |

Les integracions selectives ja incorporades a main es preserven. Una PR font
encara oberta no implica que tot el seu contingut continuï pendent; tampoc
autoritza a sobreescriure'n els fitxers amb una versió competidora. La
incorporació d'aquesta decisió al registre compartit queda a la composició
documental pertinent; aquí es crea únicament el monogràfic i el dossier UC-030
el pot referenciar.

**Dependència de diagnòstic #924/#922.** A la base revisada,
`FiscalQueueMetricsRepository::snapshot()` continua projectant el primer
`STATUS <> 'SENT'` com a `head` (línies 54–61).
`AeatQueueOperationalAlerts::evaluate()` conserva les alertes de `DEAD_LETTER`
i el bloqueig de capçal (línies 109–117). L'API d'operacions deriva
`queue_operationally_ready` de l'absència d'alertes (línies 127–159), i el CLI
de preflight deriva `ready_to_send` del mateix criteri (línies 67–97).

Conservar un terminal revisat a `DEAD_LETTER` manté correctes els comptadors
físics i l'històric d'incidències. La seva projecció com a capçal efectiu o
com a bloqueig inevitable ja no descriuria el nou recorregut. La lectura nova
ha d'explicar aquesta distinció sense convertir el preflight global antic en
un PASS. L'alineació general de mètriques/alertes/API/CLI és una dependència
del front propietari, amb prova d'un terminal revisat i un successor pendent.

Aquesta dependència no és una crida necessària del runtime de remissió:
`run-aeat-worker.php` consulta `AeatPreflight`, esquema i àmbit fiscal abans de
construir `SerialWorker` (línies 104–142); no consumeix la sortida de
`preflight-aeat-worker.php` ni les mètriques/alertes d'#924. Per tant, el
recorregut additiu UC-030 pot desenvolupar-se i provar-se amb una lectura pròpia
honesta. Això no acredita haver completat la coherència de totes les pantalles
o preflights UC-054/077.

## 6. Supersessió tècnica parcial i condicional

**PROPOSTA DE SUPERSESSIÓ PARCIAL PER
DEC-UC030-CONTINUACIO-CAPCAL-2026-10-28-01**, condicionada a la ratificació
pertinent: substituir només la interpretació tècnica de bloqueig absolut
d'un terminal conegut després que existeixi una revisió humana verificable i
el successor autoritzat descrit aquí.

No es declara ara superada la regla vigent de capçal d'UC-054, ni es reescriuen
les decisions anteriors. La prova de la proposta inactiva no constitueix
ratificació. Es conserven sense excepció les regles de `REVIEW`/`UNCERTAIN`,
`HOLD`, reintents, immutabilitat, evidència, ordre, autorització i configuració.
La prohibició de saltar files o de reintentar manualment un enviament no es
transforma en un permís genèric de desbloqueig.

Alternatives descartades: marcar `REJECTED` com a `SENT`; filtrar tots els
`DEAD_LETTER`; fer `UPDATE` manual de cua o esborrar l'històric; tornar a enviar
el predecessor; deixar la decisió al navegador; inferir l'autorització de
recuperació a partir del commit UC-075; executar un segon worker; modificar
fitxers d'un altre front sense composició acordada.

## 7. Proves exigides i estats de lliurament

L'acceptació tècnica local necessita evidència executable del recorregut,
incloent-hi:

- comportament anterior intacte sense rebut vàlid o amb la revisió desactivada;
- terminal conegut, aprovació/execució UC-074/075 i successor correlacionat;
- denegació per actor/rol, identitat, hash, entorn, evidència, intent més recent
  incompatible, successor no admès o aprovació absent;
- `PENDING`/zero intents en confirmar, i validesa estable del rebut després que
  el successor progressi;
- predecessor preservat, cap segon SOAP del predecessor i remissió única del
  successor quan arribi al seu torn;
- cap salt de `PENDING`, `RETRY`, `PROCESSING`, `REVIEW`, terminal no revisat o
  `HOLD`; els terminis i el pressupost d'intents es mantenen;
- replays idèntics, conflicte de clau, resposta perduda, rollback i concurrència;
- consumidor i endpoint amb errors recuperables, prova/confirmació separades
  i projecció que no confongui revisió amb acceptació remota;
- diagnòstic explícit de la dependència de lectura #924/#922.

| Dimensió | Estat d'aquest document |
| --- | --- |
| DOCUMENTAT | Proposta tècnica versionable amb encàrrec de desenvolupament explícit. |
| IMPLEMENTAT | Circuit UC030 complet en candidata #1391: entrada Intranet, API, justificant, prova i selector compartit pel worker/claim. Manifest de blobs a les evidències de continuació. |
| PROVAT LOCALMENT | PASS amb logs: 353 comprovacions del nucli/suites compartides, 38 d'accés, 25 de client, 23 de JavaScript UC030 i 11 del consumidor UC075. Els 55 casos de continuació estan inclosos en els 353; no se sumen dues vegades. |
| INTEGRAT A MAIN | No per aquesta continuació; no s'autoritza merge. |
| VERIFICAT A L'ENTORN | NO EXECUTAT; es manté l'ajornament exprés de la responsable. |
| DESPLEGAT / ACTIVAT | No. |
| RATIFICACIÓ OPERATIVA / FISCAL | Pendent per a la proposta; els supòsits reals que ho requereixin continuen PENDENT VALIDACIÓ FISCAL. |

La continuació no introdueix un nou PDF, QR, factura rectificativa, devolució,
moviment econòmic, baixa acadèmica o correu pel fet de revisar el capçal. Les
notificacions i incidències existents conserven la seva pròpia persistència,
lliurament i recuperació. El tancament de desenvolupament d'UC-030 només es
pot informar amb la matriu de requisits, codi, proves i dependències realment
resoltes; no es dedueix d'aquest document ni del tancament de l'informe.

Traça de seguiment: [matriu de tancament UC-030](../../documentacio/04-casos-us/UC-030/05-continuacio-revisada-2026-10-28.md),
[evidències de continuació](../../documentacio/05-proves-i-evidencies/UC-030/2026-10-28/continuacio/README.md),
[issue #1388](https://github.com/orgmeriemprismacat-del/verifactu/issues/1388) i
[PR #1391](https://github.com/orgmeriemprismacat-del/verifactu/pull/1391).

## 9. Descoberta de les referències i revalidació posterior

La petició repetida de completar el desenvolupament ha fet revalidar l'entrada
real. La pantalla demanava tres identificadors sense una font accessible dins
del recorregut. **SUPERADA PARCIALMENT PER aquesta addenda** la qualificació
anterior d'entrada completa: s'afegeix `discover` com a lectura funcional sota
els mateixos permisos, sense cap nova excepció de continuació ni aprovació.
Deriva capçal/intent/correcció des de la persistència canònica, exigeix una
candidata inequívoca i la prova completa i retorna el mateix preview. La
confirmació humana, el motiu, la comanda i el justificant continuen separats.

El [dossier de descoberta i fronts](../../documentacio/04-casos-us/UC-030/06-descoberta-i-revalidacio-fronts-2026-10-28.md)
i les [evidències noves](../../documentacio/05-proves-i-evidencies/UC-030/2026-10-28/descoberta/README.md)
fixen l'increment: 375 PASS del nucli/suites compartides, 41 d'accés, 26 de
client i 31+11 de JavaScript; els 22 casos nous i 55 de continuació ja són dins
dels 375. El quadre de §8 conserva el recompte del tall anterior.

Les branques UC031/077/054 han avançat després del tall inicial. El seu
certificat de SUBSANACIO no supera ni equival al justificant humà UC030.
DEP-UC030-04 documenta el FAIL executat de substituir literalment els fitxers
compartits, els propietaris i el criteri de composició pendent. No es crea una
tercera implementació competidora, ni s'atribueix a aquesta addenda l'aprovació
dels altres fronts o de l'activació. La configuració del paquet compartit
tampoc es presenta com a completada; els fitxers necessaris queden inventariats.
