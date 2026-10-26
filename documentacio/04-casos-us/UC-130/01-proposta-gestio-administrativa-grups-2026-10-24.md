# UC-130 (numeració proposada) — Gestió administrativa de grups i propostes de preus a Intranet

**DECISIÓ POSTERIOR ACORDADA 24/10/2026 — PRIMER COBRAMENT PARCIAL BLOQUEJA UC-130.** Des del **primer cobrament real confirmat** d'una matrícula/obligació del grup, encara que sigui una fracció, el grup comercial s'ha de mostrar bloquejat i no editable; impedir al backend afegir/retirar, modificar pactes/imports comercials i confirmar esborranys. Consulta i historial continuen; **les fraccions pendents sí es poden continuar cobrant** mitjançant les UC econòmiques autoritzades sense reobrir l'editor. Intent PENDING ≠ cobrament confirmat, però resultat incert = bloqueig preventiu i conciliació. **SUPERADA PER** [DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04](../../../00-control/01-governanca/DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04.md) l'anterior «pagament parcial pendent / només bloqueig provisional»; les referències antigues es conserven com a històric. Correccions postcobrament via UC fiscal propietària, **PENDENT VALIDACIÓ FISCAL**. Decisió documentada en la PR #1301, encara NO a main ni implementada.


**DECISIÓ POSTERIOR APROVADA — D130-11 (24/10/2026):** La responsable ha confirmat la recomanació de **confirmar conjuntament els canvis de participants i els preus**. Tot canvi es prepara en un únic esborrany; el preview mostra membres i imports abans/després; només una confirmació expressa i autoritzada publica una nova versió comercial coherent. El commit de membres comercials i preus dins el mateix servei/BD és **tot o res**, amb validació de permisos/versions, locks, import en cèntims, cobertura SIF, idempotència i auditoria. **No es declara atomicitat distribuïda** amb l'alta acadèmica UC-107, WEB o PAY/SIF: si UC-107 havia creat una matrícula i falla l'adscripció comercial, conservar-la i reconciliar-la, sense facturar ni cobrar per la proposta. Grup pagat de només lectura; parcial/incert fail-closed. **SUPERADA PER** [DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03](../../../00-control/01-governanca/DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03.md) qualsevol anotació antiga D130-11 com a pendent, recomanació o no aprovada. La nova decisió és en la PR #1301, **no a main**; no hi ha implementació transaccional certificada.


**Objectiu:** permetre a Gestió/Secretaria **visualitzar grups, incorporar o retirar inscripcions, incloure diferents cursos/edicions en un grup d'empresa i revisar els seus preus**. Quan canvia la composició, **generar automàticament una proposta de recàlcul sense aplicar-la fins a confirmació**.  
**Estat funcional:** proposta d'UC nova amb **regla de previsualització (opció B) i preservació dels preus manuals (opció A) ACORDADES**, la resta de detalls identificats com a **DISSENY o PENDENT DE DECISIÓ**.  
**Número:** UC-130 **proposat**, ja que el catàleg revisat a `main@0393b9b277791c08b3c16e25749151492b6e775a` té UC-129 i no s'ha observat UC-130; **no declarar alta canònica fins a reconciliar/autoritzar la numeració**.  
**Codi:** NO IMPLEMENTAT EN AQUEST LOT, sense rutes noves ni esquema desplegat.  
**Decisió vinculada:** [DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01](../../../00-control/01-governanca/DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01.md).  
**Fonts que no s'han de copiar literalment:** `codi-drive/intranet-actual/Intranet.php`, `web/DescompteGrup.php` i la documentació històrica UC-091/118. La frontera de pagament pertany a UC-112/016/021/088 i les PR propietàries.

## Actors i permisos

- **Gestió/Secretaria autoritzada (candidat)**: consulta i sol·licitud de canvis de grup, vista de propostes, accions comercials si els permisos reals ho admeten.
- **Facturació (segons permisos reals):** lectura del deute/factures i possibles decisions econòmiques separades; no convertir el permís de consulta en facultat fiscal.
- **Receptor fiscal/pagador:** persones o entitats que no són necessàriament el responsable acadèmic o el contacte. El pagador pot ser diferent del receptor amb verificació de la seva relació.
- **Autorització específica per confirmar el nou import:** **PENDENT DE DECISIÓ**, no atribuir-la a tothom ni inventar ID numèric de rol.

## Funcionalitat prevista de la nova pantalla

| Apartat | Contingut / acció | Efecte |
|---|---|---|
| Cercador de grups | ID/grup, responsable, empresa/contacte, curs, alumne, estat comercial | Lectura autoritzada; dades mínimes i paginació |
| Fitxa del grup | Grup comercial, participants, curs/edició de cadascú, `ID_INSC`, `IDPAG` d'origen, preus i estats | Vista administrativa sense canviar cap factura |
| Afegir participant | Seleccionar inscripció existent o alta coordinada amb UC-107, curs/edició i estat de places | **Canvi proposat** / membre pendent fins a validació; no sobreescriure IDs històrics |
| Treure participant | Proposar retirada amb lectura de cobrament/factura i responsabilitats | Abans de cobrament: canviar esborrany; després: UC-016b/baixa/rectificació, no esborrat retroactiu |
| Canviar curs/condició | Selecció de canvis comercials admisibles, amb motiu | Nou esborrany; no alterar una matrícula fiscalment consolidada |
| Preus / recalcular | Proposta automàtica «abans → després», origen de tarifa, diferència per persona, total i advertiments; per als preus pactats, mostrar **pactat vigent vs suggerit** | **Només PREVIEW** en modificar composició; es conserva el pacte fins a confirmació |
| Confirmar proposta | Revisió de preus, motiu, permisos, versions i impacte de documents/cobraments | Només en situació autoritzada persisteix una nova versió comercial, de forma atòmica i idempotent |
| Preparar pagament | Accés al contracte existent WEB/PAY/SIF, identitat fiscal per pagament i saldo corroborat | No crear `DS_ORDER` ni CHARGE només per recalcular preus |
| Historial | Actors, instants, regles, valors anteriors/posteriors, rebutjos, operacions i correlació | Auditoria sense substituir o esborrar successos previs |

## Requisits de la proposta B — aprovats funcionalment

1. Un canvi de la composició del grup **activa la generació d'una proposta automàtica de recàlcul**, també quan comporta un curs diferent.
2. Aquesta proposta es mostra, però **no altera cap import comercial aplicat ni factura/cobrament** fins a confirmació explícita en el circuit autoritzat.
3. La confirmació requereix revalidar al servidor dades i versions; no és acceptació de dades calculades pel navegador.
4. **WEB conserva un sol curs per grup; Intranet pot agrupar cursos diferents**. No aplicar a un grup multiservici el tram de `descomptes_grup` d'un únic curs sense una regla comercial específica aprovada.
5. Import de prestació/preu pactat i saldo pendent `A_PAGAR` s'han de mostrar separats; no recalcular o substituir de forma automàtica imports ja cobrats/facturats.
6. **Preu manual pactat (opció A aprovada):** el preu negociat prèviament continua sent el **vigent** quan canvia el grup. La proposta automàtica pot mostrar un import alternatiu per a aquest participant, però **només la confirmació expressa de Gestió autoritzada pot substituir el pacte**. Una proposta rebutjada, caducada o sense confirmar deixa el pacte intacte. Aquesta confirmació no pot alterar factures, imports cobrats o obligacions immutables; els efectes ja consolidats es deriven al circuit econòmic/fiscal.
7. El pagament ha de seguir el principi ja aprovat **d'un únic receptor fiscal per pagament** (DEC-UC088); enllaços i factures preexistents es respecten.

## Especificació de comandaments (disseny, NO endpoint implementat)

- `searchGroups(filters, actor)`: consulta read-only amb permisos, sense mostrar documents fiscals d'altres membres injustificadament.
- `getGroupDetail(groupId, actor)`: membres, `ID_INSC`, cursos, versions, contracte comercial, estat de cobertura SIF i avisos.
- `stageGroupChange(groupId, expectedVersion, change, requestId, actor)`: només esborrany/intent; valida persona, curs/edició i límits coneguts; cap `UPDATE` fiscal.
- `previewGroupPrices(draftId, version, actor)`: llegeix regles disponibles i imports autoritatius; desglossa proposta per matrícula en **cèntims**, marca els imports pactats que no té permís de tocar, les diferències i els avisos de cobertura.
- `confirmGroupPriceProposal(draftId, expectedVersion, proposalHash, reason, actor)`: autorització servidor, relectura bloquejada de les fonts afectades, comprovació de desfasament, aplicació **només comercialment lícita** o rebuig/revisió; traça idempotent. Encara **pendent de disseny de repositori/transacció**.
- `getGroupHistory(groupId, actor)`: rastre d'esborranys i confirmacions, sense exposar secrets, documents d'alumnes ni dades bancàries.

`groupId`, `draftId`, `expectedVersion`, `proposalHash` i `requestId` són **conceptes de contracte**, no noms de columnes o esquema aprovats. No crear ni migrar taules sense un inventari de BD, propietaris i aprovació.

## Dades de previsualització necessàries per inscripció

| Dimensió | Necessitat |
|---|---|
| Identitat | `ID_INSC`, curs/edició, pertinença de grup actual/proposada, situació acadèmica i data |
| Relació comercial | Grup/empresa, contacte/responsable, preu contractual o pactat, tarifa/regla/versió aplicable |
| Import | base, descompte, net comercial, `A_PAGAR` mostrat com a **saldo/projecte WEB**, import pendent comprovat i imports facturats/cobrats diferenciats |
| Impacte | abans/després/delta per inscrit i total, origen de la proposta, advertència de canvi de tram o conveni |
| Fiscal/econòmic | `fact_rels`, factura prèvia/cobertura, `payment_transaction`, `payment_allocation`, tipus de receptor del pagament, intent vigent |
| Traça | versió base, `REQUEST_ID`, actor, rol/permís, raó, data, hash de la proposta, estat final |

**Cèntims exactes:** no fer servir `float` en el càlcul de diners o repartiments ni sumar preus d'inscripcions ja cobertes dues vegades. El lector SIF és autoritatiu per moviments/factures; `inscripcions.PAGAMENT`/ `A_PAGAR` són camps WEB llegats que poden no reflectir exactament la cobertura fiscal.

## Alternatives, errors i recuperació

| Circumstància | Contracte de seguretat |
|---|---|
| Dos usuaris canvien el mateix grup | Versió antiga ⇒ `409 CONFLICT`, rellegir i tornar a previsualitzar; no sobreescriure |
| Canvi de tram 3→4 persones en un curs | Nova proposta per tots els afectats, encara no aplicable sense confirmació |
| Una empresa agrupa cursos A, B i C | Proposta per matrícula i condició comercial pròpia; cap tram transversal inventat |
| Una persona té preu pactat manualment | **Opció A acordada:** mantenir pactat vigent; mostrar el recalculat com a proposta alternativa; substituir-lo només amb confirmació explícita autoritzada. No sobreescriure per defecte |
| Alguna matrícula té factura prèvia o cobrament real | **No** reescriure factura, `A_PAGAR` o `payment_allocation`; derivar a decisió/servei econòmic del SIF |
| Intent `DS_ORDER` PENDING amb snapshot antic | No modificar snapshot; revocar/renovar només via UC-112/016 i segons estat bancari |
| Receptor fiscal diferent en part del grup | Separar pagaments per receptor, no un CHARGE que cobreixi tots dos |
| Error després de confirmar | Consultar journal/resultat per `requestId`; no repetir mutació o notificar èxit sense certesa |
| Fallada de lector fiscal o dades inconsistents | `503`/REVIEW o resposta tipificada, sense aplicar proposta parcial ni usar saldo WEB com a substitut |

Les respostes HTTP anteriors són criteris de **disseny** i no rutes ja publicades. El detall de navegació, sessió, permisos i comportament de UI es validarà en implementació.

## Casos de prova / acceptació

- **GI-01:** crear agrupació administrativa amb 3 inscripcions del **mateix curs** i mostrar proposta de tarifes; no persistir import fins confirmar.
- **GI-02:** afegir participant, fer passar de tram; generar nou preview per cada línia afectada, imports antics intactes abans d'acceptar.
- **GI-03:** grup empresa amb cursos/edicions diferents i condicions especials; cap tram uniforme inventat, mostrar contractes individuals.
- **GI-03A:** 4 participants amb 75 € pactats cadascun + alta d'un cinquè; el recàlcul mostra pactat vigent i import alternatiu suggerit per cada persona, però **els quatre pactes continuen vigents fins a confirmació autoritzada**.
- **GI-03B:** descartar, deixar caducar o no confirmar la proposta amb pactes: els preus anteriors continuen vigents, zero mutacions a `A_PAGAR`, factures, rebuts o cobertura.
- **GI-03C:** confirmació de substitució de pacte en un grup prepagament elegible: control de permisos i versió, import exacte, autor/reason, traça i només efecte comercial autoritzat; amb factura o cobrament previ es bloqueja la substitució directa.
- **GI-04:** cancel·lar proposta → conservar tots els imports previs i no crear deute, correu, pagament, factura o inscripció fiscal.
- **GI-05:** confirmar proposta amb versió vàlida, rol autoritzat i motiu; revalidar cèntims i traça; un únic commit comercial compatible amb cobertura.
- **GI-06:** confirmar una proposta obsoleta simultàniament → 409, zero escriptures econòmiques.
- **GI-07:** un participant ja facturat/cobrat o `DS_ORDER` creat → no modificar snapshot, no emetre automàticament res; revisió.
- **GI-08:** `A_PAGAR` és diferent del preu original per fracció → preservar la distinció i no recalcular el brut a partir del saldo.
- **GI-09:** dos receptors fiscals → no crear un pagament únic multireceptor.
- **GI-10:** usuari sense permís o CSRF invàlid → denegar abans de llegir dades protegides o mutar.
- **GI-11:** reintent mateix `requestId` i proposta → resultat estable sense duplicats ni comunicacions.
- **GI-12:** grup amb membres de diversos cursos i `IDPAG` històrics diferents → mantenir identificadors i relacions originals; no reassignació invisible.
- **GI-13:** error MySQL / manca de taula / error de permisos → fail-closed i cap enregistrament parcial.

## Proves i integració, no executades

**Pendents:** inventari del codi real Intranet, sessions/rols/menú, model WEB/SIF, permisos i taules de grup, prototip UI, proves PHP unitàries, precisió monetària, concurrència MySQL, integració DEV i E2E amb pagament facturació. **No hi ha endpoint, servei de recàlcul mixt ni pantalla implementats per aquesta fitxa.** No promoure un fitxer `Intranet.php` antic en bloc.

## Decisions que s'han de demanar abans d'autoritzar el codi transaccional

1. Qui pot crear grup, proposar canvis i **confirmar preus**: Gestió, Secretaria, Facturació, supervisió addicional en excepcions?
2. **RESOLT funcionalment (opció A):** el preu pactat es conserva i una proposta alternativa només el substitueix amb confirmació explícita. **PENDENT de disseny:** quin camp/contracte conserva el pacte i la seva traça, motiu obligatori, autoritzacions concretes i relació amb SIF.
3. Quin tipus de grup administratiu i nombre mínim de membres s'accepta; hi ha descompte entre cursos o només imports individuals?
4. Quan queda una proposta comercial **bloquejada** per crear o renovar el pagament i quin mecanisme administratiu habilita l'operació?
5. Com s'associen inscripcions ja existents, sense perdre els `IDPAG` o factures prèvies?
6. Com es classifica l'alta/baixa després de factura/cobrament o de canvi de pagador de particulars a empresa (fiscalitat pendent)?

**Dependències:** UC-118 WEB, UC-091 preus per trams, UC-107 matrícula única, UC-112 snapshot, UC-016 grup PAY/SIF, UC-016a/b alta/baixa, UC-021 pagador, UC-088 receptor, UC-006 canvis econòmics/escola. **Reutilitzar, no duplicar** les PR #976 / #1099.

**Estat final:** especificació més decisions **opció B + opció A** documentades en branca; no hi ha cap pantalla ni motor implementat. **NO IMPLEMENTADA / PROVES NO EXECUTADES / NO DESPLEGADA.**

## Addenda de vigència — 24/10/2026 (DEC-UC130-...-02)

**SUPERADA PARCIALMENT PER:** [DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02](../../../00-control/01-governanca/DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02.md). El llistat anterior de preguntes i actors era la situació **anterior** a les respostes. Ara Secretaria i Gestió tenen totes les operacions UC-130, es permet crear matriculacions noves via UC-107, el grup ordinari és d'una empresa/entitat amb mínim 1 membre i adscripció activa única, cada curs manté els seus trams i només hi ha pactes excepcionals per alumne amb motiu/actor/vigència. El botó «Modificar imports» ofereix els camins diferenciats de preu comercial i pendent de cobrament via UC econòmica. Es consulten/generen enllaços i es tramiten transferències/manuals via UCs existents. **Grup PAGAT: només lectura i controls mutadors bloquejats en frontend i backend.** L'única decisió sobre la confirmació conjunta de composició i preus segueix **PENDENT** (D130-11), igual que el bloqueig exacte per pagament parcial i la validació fiscal postcobrament. Conservar les regles prèvies de previsualització automàtica i pacte vigent fins a confirmació.
