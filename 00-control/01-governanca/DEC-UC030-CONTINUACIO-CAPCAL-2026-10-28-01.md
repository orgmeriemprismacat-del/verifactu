# DEC-UC030-CONTINUACIO-CAPCAL-2026-10-28-01 — continuació revisada després d'un rebuig terminal

**Tall de consolidació vigent:** vegeu les addendes §10–11 i el
[dossier de composició canònica](../../documentacio/04-casos-us/UC-030/07-composicio-canonica-2026-10-28.md).
Main `e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b` ja integra UC-031 i la seva
certificació documental; els apartats
següents conserven els talls històrics amb els seus SHA i proves.

**Data:** 28/10/2026 (Europe/Madrid).  
**Autorització de desenvolupament:** ACORDADA quant a l'encàrrec. La responsable
indica literalment en aquesta sessió: «completa la implementacio fins a donar el
cas d'us com a DESENVOLUPAMENT COMPLET». Aquesta instrucció amplia el treball
d'auditoria i consolidació d'UC-030 fins a completar-ne la implementació.  
**Concreció tècnica de desenvolupament:** disseny versionat i implementació
en candidata sota l'encàrrec acordat, amb composició canònica descrita al §10.
No s'atribueix a l'encàrrec una nova qualificació fiscal dels casos reals.  
**Estat del contracte d'ús operatiu:** PROPOSAT / PENDENT DE DECISIÓ per a la
seva ratificació i ús operatiu. No consta una aprovació expressa de la nova
excepció operativa de continuació del capçal. Implementar-la inactiva per a
revisió i proves locals no equival a ratificar-la ni activar-la.  
**Aprovació de merge, desplegament, FTP, migracions de BD o flags:** cap en aquest
encàrrec. Les prohibicions expresses de la responsable continuen vigents.  
**Estat de la UC:** IMPLEMENTACIÓ I COMPOSICIÓ COMPLETES I PROVADES en candidata
#1391, segons el dossier07 i les evidències finals. La certificació
canònica DESENVOLUPAMENT COMPLET continua pendent d'integració autoritzada
segons DEC-GOV-UC-DEV-2026-10-16-01; la qualificació anterior de completitud
en candidata queda SUPERADA PER aquesta precisió i els dossiers06/07. Cap estat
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
2. **Successor específic.** El predecessor pot ser un registre `ALTA`,
   `SUBSANACIO` o `ANULACIO`, segons la revalidació del contracte UC-075 del
   §11; el successor suportat per aquesta proposta és exclusivament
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

## 10. Composició tècnica sobre UC-031 ja integrada

**Autorització de desenvolupament i consolidació:** continua ACORDADA per
l'encàrrec exprés de completar UC-030. Aquesta addenda concreta com es resol
la dependència de codi identificada al §9; no inventa una autorització
d'operació fiscal, activació, merge o desplegament. El contracte operatiu
UC-030 conserva l'estat PROPOSAT / PENDENT DE DECISIÓ indicat a la capçalera.
La capçalera separa ara la concreció tècnica desenvolupada sota aquest mandat
de la ratificació operativa pendent; aquesta precisió no aprova una regla
fiscal nova ni modifica els gates.

Main reconsultat: `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`, arbre
`780313b27196c2d6fd48e0582e5ef0edc8efff2f`. GitHub confirma la fusió de #1392
el 28/10/2026 a les 01:50:36 UTC, amb cap
`9820d754085b3ddfdb972fde1d1347d5abcedd18`. L'arbre del merge és idèntic al de
la candidata UC-031. L'autorització
[DEC-UC031-INTEGRACIO-2026-10-28-01](DEC-UC031-INTEGRACIO-2026-10-28-01.md)
és específica d'aquella PR; no autoritza integrar UC-030.

La relectura dels SHA #922 `3c40534ac691b8ae8df6f6f97439bd180529bcb9` i #924
`a06978916f28c56adbb6edba018fb6b2276de3cf` confirma que worker, repositori de
cua, selector, verificador UC-031, mètriques i lector d'operacions tenen els
mateixos blobs que main. La política d'alertes també coincideix amb #924.
No hi ha un delta pendent d'aquests propietaris en aquests fitxers concrets.
Les branques font antigues no es fusionen en bloc ni es qualifiquen íntegrament.

**SUPERADA PARCIALMENT PER aquesta addenda** la fotografia del §5 i §9 que
impedia compondre aquí perquè els selectors només eren en altres fronts
oberts. Es completa una única extensió del selector canònic integrat dins de
la mateixa #1391, amb procedència i dependències explícites. Es preserven els
certificats `FISCAL_QUEUE_TERMINAL_RESOLVED` d'UC-031 i el seu productor
SUBSANACIO; s'hi compon el justificant humà `AEAT_REJECTED_HEAD_REVIEWED`
d'UC-030, amb el contracte ALTA/SUBSANACIO/ANULACIO → ANULACIO/RECHAZO_PREVIO
dels §2–4 i la precisió d'abast del §11.
Cap certificat substitueix els requisits de l'altre.

Worker, claim, descoberta i diagnòstic han de consumir la mateixa selecció.
Es conserven ordre FIFO, verificació immutable, intents, terminis, `HOLD`,
estats terminals i incidències. El consumidor no ha de presentar el capçal
físic com a capçal efectiu quan la resolució ja està verificada, ni deduir
enviament o acceptació d'un justificant. El manifest es reconcilia com a unió
del main actual i les dependències UC-030 necessàries, sense importar un
manifest antic d'una branca font ni crear un paquet de desplegament.

**Motiu:** les dependències UC-031 ja són canòniques i el bloqueig de
composició s'ha de resoldre sobre la seva versió integrada, preservant tant
UC-030 com UC-031. **Alternatives descartades:** substituir literalment el
runtime UC-031 pel runtime antic UC-030; mantenir dos selectors divergents;
publicar una altra implementació en una PR competidora; fusionar senceres
#922/#924 o reinterpretar l'autorització UC-031 com un permís general.

Els blobs d'origen, criteris de preservació i condicions de tancament consten
al [dossier 07](../../documentacio/04-casos-us/UC-030/07-composicio-canonica-2026-10-28.md).
La nova composició s'ha de revisar i publicar amb els resultats realment
executats; aquesta addenda no atribueix els PASS històrics al nou codi.
L'estat de desenvolupament canònic continua pendent d'integració segons
[DEC-GOV-UC-DEV-2026-10-16-01](DEC-GOV-UC-DEV-2026-10-16-01.md). No es pot
certificar només amb el dossier o la candidata. Una decisió essencial
pendent, si s'identifica dins del perímetre, s'ha d'explicitar; les proves
d'entorn expressament ajornades es mantenen separades i no són codi absent.

## 11. Revalidació d'abast: anul·lació després d'una SUBSANACIO rebutjada

**SUPERADA PARCIALMENT PER aquesta addenda** la restricció tècnica pròpia del
§2 i dels dossiers anteriors a «predecessor ALTA o ANULACIO». Era una omissió
implementada en la prova UC-030, sense suport en el contracte canònic UC-075.
La revisió inclou ara predecessors `ALTA`, `SUBSANACIO` i `ANULACIO` rebutjats;
el successor continua essent exclusivament `ANULACIO/RECHAZO_PREVIO` aprovat i
executat per UC-074/075. No es crea una operació de subsanació en UC-030.

La reconsulta a main `e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b` aporta aquestes
fonts autoritatives:

- `FiscalRecordUc075CancellationOrigin.php`, blob
  `93fcdf8cc315edfa7e421b9be1bb4c30f7da4054`: admet explícitament els tres
  tipus de predecessor i verifica la font immutable de la mateixa factura.
- `FiscalCorrectionCaseSource.php`, blob
  `c792227dd2688ef5881c936403c216b4853925fd`: el cas
  `REGISTRATION_CANCELLATION` selecciona `RECHAZO_PREVIO` per al registre
  anterior `REJECTED`, sense excloure SUBSANACIO, i crida el preview UC-075.
- `FiscalRecordTransitionValidator.php`, blob
  `2ff19b7f0e51ac05f57442b37b552e7ab9b941b0`, i política canònica §5, blob
  `611f2ef1df0c9b5982924a618d48278a4c79550c`: exigeixen rebuig conegut i mode
  coherent, mantenint les restriccions dels estats incerts.

La font «ALTA immutable» de DEC-UC075-IMPLEMENTACIO es refereix al missatge
AEAT `RegistroAlta`, que també és el tipus de missatge d'una SUBSANACIO.
No permet excloure aquell tipus intern quan l'executor UC-075 ja el suporta.
La correcció de `AeatRejectedHeadProof` amplia només la comprovació del tipus
admès i la seva correspondència XML; manté la verificació del rebuig, últim
intent, hashes/evidència, aprovació, execució, successor i entorn. El consumidor
ha de validar també la projecció d'aquest predecessor, amb els mateixos controls.

La contraprova ha reproduït **4 PASS / 1 FAIL** abans del canvi: el productor
real UC-031 i el circuit UC-074/075 creen els registres correlacionats, però la
revisió UC-030 retorna 409 per la restricció pròpia. Després del canvi, la sonda
registra **9 PASS / 0 FAIL**, incloent descoberta, confirmació, remissió única
del successor, status/replay i preservació del terminal. Els logs i les fonts
consten a les [evidències de composició](../../documentacio/05-proves-i-evidencies/UC-030/2026-10-28/composicio-canonica/README.md)
i al [dossier 07, §3.1](../../documentacio/04-casos-us/UC-030/07-composicio-canonica-2026-10-28.md).
És una prova local amb transport sintètic; no s'afegeix als totals únics si el
runner final de composició també cobreix el subcas, ni s'equipara a validació
fiscal operativa, AEAT o entorn.

**Motiu i límit:** completar un consumidor del contracte existent, sense
retallar l'abast funcional d'UC-030 per adaptar-lo a la seva implementació.
Es descarten mantenir la restricció injustificada, crear un segon writer o
relaxar la prova del successor per acceptar qualsevol correcció. Causes,
rols/configuració, ratificació operativa i qualificació fiscal real conserven
els pendents vigents; aquest encàrrec no els aprova.

L'avanç ef345ce3 → e1a7f3bd només incorpora catorze fitxers documentals de
certificació UC-031. No altera runtime ni manifest i no integra UC-030.
La consolidació preserva el registre de decisions nou i les seves addendes;
la certificació de desenvolupament canònic UC-030 continua requerint integració
expressament autoritzada i comprovada segons DEC-GOV-UC-DEV-2026-10-16-01.
