# Matriu de situacions REALS PrisMa: factura, rectificativa, diners i cas d'ús

> **Integració documental selectiva de PR #520 (10/10/2026).** 94 variants identificades, **no 94 proves superades**. Document basat en el tall històric de codi i fitxes citat a l'origen. No modifica l'emissió fiscal ni tanca els errors S/I de la PR #522. Les decisions per cas resten subjectes a revisió fiscal i verificació de dades.
**Versió:** 2026-10-10 · **Estat:** revisió funcional concreta de fitxes existents i codi inspeccionat; sense execució MySQL/AEAT en aquest lot.  
**Origen:** fitxes `documentacio-pendent-validacio/06-fitxes-funcionals/uc-*.md`; codi SIF existent; decisions aprovades de l'entitat. Aquesta matriu **NO substitueix** les fitxes, no inventa UC i evita declarar «implementat» allò que és política fiscal/execució pendent.

## 0. Condicions que fan diferent una mateixa acció

L'orquestrador no pot funcionar amb un `if (refund) => R`, `if (change_course) => R1` o `if (amount_delta=0) => no R`. Per cada **operació real** ha de recollir, en aquest ordre:

1. **Objecte i servei facturats:** curs, edició, hores, pack/components, participant de grup, dret regal, prestació subvencionada, titular/finançador USOC, despeses de gestió i descompte; si servei ja prestat/parcial/no prestat.
2. **Període i documents emesos:** cap factura, proforma, factura anticipada `EMESA_ABANS_COBRAMENT`, F1 normal, R anteriors, factura històrica sense VERI*FACTU, document simplificat real/qualificat (F1 no ho descarta), AEAT acceptat/rebutjat.
3. **Cobrament real i atribució:** 0, parcial, total, excés, duplicat, Redsys/transferència, dues inscripcions amb un pagador, pagament d'empresa, fons d'USOC, saldo, refund extern confirmat o només ordenat; referència a `UUID_PAYMENT` i `ID_INSC`.
4. **Motiu i efecte jurídic:** servei canviat, import final alterat, bonificació posterior, baixa de servei, error de dades fiscals, error exclusivament de cobrament, impagament, cancel·lació d'edició, rectificació prèvia errònia. La causa legal determina R1/R4 (i R3 excepcional) i pot exigir una nova F1 o cap nova factura.
5. **Resultat fiscal i financer independents**, però reconciliats abans de declarar completada la situació que ho exigeixi. `S`: valor final substitutiu; `I`: delta i cap `ImporteRectificacion`. **No confondre R amb anul·lació/subsanació AEAT.**

## 1. UC-026 / UC-071 — CANVI DE CURS (i UC-004, UC-006, UC-073/074, UC-020, UC-089, UC-094)

**Base real de la fitxa:** preu origen, estàndard destí, preu final manual justificat, descomptes, despeses, pagat real read-only, `SAME/HIGHER/LOWER`, `RECTIFY_DIFFERENCE`, `RECTIFY_AND_REISSUE`, `FISCAL_PENDING` i `course_change_event.parent_uuid` A→B→C. No recalcular «pagat» a partir d'un input del navegador.

| ID | Escenari diferenciador | Resultat ECONÒMIC | Decisió FISCAL a executar/verificar | Codi/estat real |
| --- | --- | --- | --- | --- |
| CC-01 | A→B **abans de factura i abans de pagar** | Canvi de reserva i nova oferta | Cap rectificativa d'una factura inexistent; nova F1 quan pertoqui | UC-026 preview/orquestrador parcial |
| CC-02 | A→B, **pagat abans de factura**, encara sense F1 | Trasllat de fons, pendent/sobrant si preu varia | No inventar R; comprovar eventual factura d'avançament preexistent | UC-006 + UC-026 per integrar |
| CC-03 | A facturat **abans de cobrar** (UC-004), cobrament 0, A→B | Cap refund; canvi del dret a cobrar | Original **sí existeix** i requereix decisió fiscal encara que `paid=0` | UC-004/026, prova E2E pendent |
| CC-04 | A facturat i cobrat parcialment, A→B | Reassignar pagat real, mantenir pendent o excés | Rectificació d'A + factura B segons prestació; no confondre factura nova amb segona captura Redsys | `CourseChangeEconomicPlanner`; execució fiscal pendent |
| CC-05 | A facturat i cobrat tot; B mateix **import**, servei/concepte diferent | Trasllat de fons, normalment sense nou pagament | `RECTIFY_AND_REISSUE` si cal corregir l'operació; **delta monetari 0 no prova NO_FISCAL_EFFECT** | `CourseChangeImpactClassifier` proposa reemissió; UC-074 pendent |
| CC-06 | A facturat; **mateix servei/concepte** i import puja | Cobrar diferència si s'ha pagat parcial/tot | Candidat `I` positiva amb base correcta o `S` final; causa R a classificar | `RECTIFY_DIFFERENCE` previst |
| CC-07 | A facturat; mateix concepte i import baixa | Excés: refund, crèdit o compensació segons dret i decisió | Candidat `I` negativa o `S` final, independent de si ja s'ha tornat diners | `RECTIFY_DIFFERENCE` previst |
| CC-08 | A→B i preu destí **més alt**, amb tarifa manual/despesa gestió | Cobrar net després de reassignació, sense reescriure import pagat | Separar correcció del servei A, operació B i línia/desglossament de despesa real; no assumir una R pel delta global | Preu manual justifica; línies fiscals pendents |
| CC-09 | A→B més barat; **retorn al banc**, **saldo futur** o **compensació** | Tres destinacions alternatives del mateix excés, no tres reemborsaments | Fiscalitat de la substitució A/B **igual** per a les tres alternatives; canvia el circuit UC-006 | Ledger parcial; orquestració UC-006 pendent |
| CC-10 | A→B amb **descompte original** que no correspon a B | Recalcular tarifa destí segons regla congelada i data, no copiar el descompte d'A | L'impacte fiscal és de l'operació nova/corregida i el preu real, no del percentatge històric sol | UC-020/026/071, regla AP divergent en llegat |
| CC-11 | A→B amb **descompte documental pendent/denegat** | Esperar validació o replantejar oferta, no cobrar un import inventat | Cap rectificativa «de prova» abans de decisió comercial; si factura emesa, classificar correcció | UC-020/116 |
| CC-12 | **A→B→C**; A ja rectificada per B; després canvi a C | Reconstruir fons vinculats a cada etapa | Estat fiscal vigent = família **A + R + F1 B...**, no calcular sobre A original com si fos vigent; R sobre R si procedeix legalment | `parent_uuid_event` existeix; càlcul de cadena fiscal pendent |
| CC-13 | A o B forma part d'un **PACK** | Recalcular component, descompte i lloc dins pack | No aplicar builder d'una línia sobre factura pack de vàries línies; revisar pacte del pack | UC-015/122 especialitzades |
| CC-14 | A és **alumne USOC** amb factura entitat pendent/pagada | Moviments de dos pagadors separats | Rectificar/emetre per a cada receptor segons la seva operació, amb pla USOC específic, no una R global | UC-013 guard implementat; canvi destí pendent |
| CC-15 | A pertany a **grup/empresa** amb factura global | Reatribuir només part del participant | No rectificar el TOTAL de la factura compartida; receptor continua empresa/responsable | UC-016/021/118, integració P0 |

## 2. UC-027 / UC-072 — BAIXES i UC-006 / UC-028/029/029a — DEVOLUCIONS / SALDOS

**Base real:** `NO_RETURN, RETURN, CREDIT, COMPENSATE, PARTIAL, PENDING`; factura existent encara que no cobrada; `RECTIFICATION_COMPLETED, NO_FISCAL_EFFECT, PENDING`; `refund_confirmed` i referència bancària abans de registrar devolució; UC-006 és el cas mare econòmic, no una rectificativa.

| ID | Escenari diferenciador | ECONOMIA | FACTURA/AEAT | Estat |
| --- | --- | --- | --- | --- |
| BA-01 | Baixa abans de F1, ni pagament | Sense moviment ni refund | Cap R per factura inexistent, excepte eventual document d'avançament ja emès | UC-027/072 |
| BA-02 | F1 anticipada emesa, **0 € cobrats**, servei sense efecte | Extingir pendent, refund=0 | Classificar rectificativa malgrat pagat=0; no «NO_FISCAL_EFFECT» automàtic | Snapshot detecta prepagament |
| BA-03 | F1 cobrada, cancel·lació i **dret a retorn total** | Refund real, o saldo/compensació elegibles | Rectificar dret a contraprestació íntegre; import R **no surt del moviment bancari** | UC-006 + UC-005; E2E pendent |
| BA-04 | F1 cobrada, **retorn parcial** per servei prestat parcialment | Refund/saldo parcial | Rectificar la part no exigible; conservar part de servei ja prestat i la seva base | Política jurídica/comercial per evidenciar |
| BA-05 | Baixa i **NO_RETURN** per prestació efectuada/dret a retenció vàlid | No retornar; mantenir cobrament | Cal decidir si el servei facturat continua sent real o si la retenció remunera un altre concepte; NO_RETURN no implica NO_FISCAL_EFFECT | UC-072 pendent materialitat |
| BA-06 | Baixa i **PENDING** per dret de devolució no decidit | Sense REFUND fictici | Sense marcar tancada la decisió fiscal que encara requereix anàlisi | UC-072 estat PENDING |
| BA-07 | Baixa i retorn **extern només ordenat**, no confirmat | No registrar REFUND com a complet; conciliació Redsys/banc | Rectificativa pot tenir estat diferent del retorn bancari; no bloquejar-ne l'emissió només pel banc pendent | UC-006 evidència bancària pendent |
| BA-08 | Baixa amb **despeses de gestió retingudes** | Refund inferior al cobrat | Línia gestió fiscalment justificada i servei no prestat corregit per separat | UC-073/094 + UC-005 |
| BA-09 | Baixa amb **saldo futur** en lloc de retorn | `CREDIT_CREATE` i consum de dret una vegada | Mateixa decisió fiscal sobre operació original que en retorn bancari | UC-029 partial |
| BA-10 | Baixa, saldo ja aplicat a un nou curs | `COMPENSATION_ALLOCATION`, no segon refund | Factura destí és independent i cal preservar emissor/receptor i línia | UC-029a, titularitat pendent |
| BA-11 | Baixa de **participant de grup** | Abonar a **pagador legítim**/repartir part, no tota factura | Rectificar únicament component afectat, amb factura original de responsable/empresa | UC-016b específica |
| BA-12 | Baixa d'**un curs d'un pack de dos o més** | Import atribuït al component, inclòs descompte condicional del pack | Ajustar desglossament i altres línies si la promoció del pack deixa de ser aplicable; no usar preu simple del curs | UC-122 pendent |
| BA-13 | Baixa **USOC** amb alumne pagat i entitat encara pendent | Devolució alumne segons `net_paid`; cap refund USOC fictici | Dos plans fiscals per cadascuna de les factures; possible `DEFER_FISCAL` amb seguiment | Executor USOC ja documentat/provat al repositori |
| BA-14 | Baixa USOC, ambdós pagats **parcialment/diferent** | `REFUND` per pagador, sense transferència creuada | Rectificatives independents segons dret de cada pagador | `UsocCancellationExecutionService` |
| BA-15 | Baixa d'un **regal** abans de bescanviar | Eventual refund al **comprador**, no al beneficiari | Reavaluar factura **del comprador** i dret regal; no crear nova factura al beneficiari | UC-017/018/018a |
| BA-16 | Baixa d'un regal **ja bescanviat** | Decidir dret de comprador/beneficiari i ús ja consumit | Reconciliar factura del regal, dret consumit i servei prestat abans de cap R | UC-119 cicle regal |
| BA-17 | Baixa de matrícula gratuïta/subvencionada | Sense refund individual si mai hi hagué cobrament personal | No inventar F1/R a 0; comprovar si hi ha factura/finançador de tercers | UC-108/109 (finançador pendent) |

## 3. UC-002/003/004/006/012/022/023/024/025a/104/105 — PAGAMENTS RECONSILIATS

| ID | Situació real | Moviment/assignació | Rectificativa? |
| --- | --- | --- | --- |
| PA-01 | UC-004 F1 a empresa/responsable **abans de cobrar**, paga per transferència | Registrar CHARGE sobre `UUID_FACTURA` existent, no emetre nova F1 | **NO**, si factura/servei iguals |
| PA-02 | UC-004 F1 pendent, callback Redsys posterior | Vincular a factura preexistent encara que `DS_ORDER/IDPAG` siguin nous; idempotència de l'operació | **NO**; una segona F1 seria un defecte |
| PA-03 | Cobrar una F1 **parcialment**, després una altra fracció | 2 moviments/assignacions amb una obligació fiscal | **NO** per les fraccions soles |
| PA-04 | Un pagament de transferència cobreix **diverses factures/persones** | Un moviment amb diverses `payment_allocation` + atribució `ID_INSC` | **NO** si el receptor i import facturat no canvien |
| PA-05 | Redsys callback **duplicat o tardà** ja cobrat | `REUSED/REVIEW`, sense segon CHARGE | **NO** i cap F1 duplicada |
| PA-06 | Dues captures efectives per error, però només una prestació/factura correcta | Refund del CHARGE indegut amb identitat pròpia; no copiar a R | **NO** si el dret facturat és correcte |
| PA-07 | Excés pagat per error que no correspon a cap canvi de preu | Refund, crèdit o sense assignar segons titularitat | **NO** per l'excés bancari per si sol |
| PA-08 | Error d'assignació de cobrament a factura/alumne equivocat | Reversió/reassignació append-only; no tocar factura | **NO** si factures correctes |
| PA-09 | Factura `RECTIFIED` encara seleccionable per cobrament genèric | Cal decidir quina **obligació vigent** ha de cobrar i on queda el pendent | **NO automàtica**; impedir cobrar contra document anul·lat/substituït equivocadament |
| PA-10 | Morositat després de prestar un servei real | Deute/reclamació, eventual recuperació | **NO R3 automàtica**; supòsit fiscal d'incobrable IVA és independent |
| PA-11 | Devolució de Redsys «confirmada» només a la nostra BD sense prova de proveïdor | Dues fases ordre→confirmació→ledger | Una R comercial només si hi ha **causa** independent; no assumir per REFUND |
| PA-12 | Cancel·lació o substitució del servei amb factura pendent d'ingrés | Pot haver 0 moviments bancaris i una factura encara fiscalment vàlida que cal corregir | **SÍ si la prestació facturada queda sense efecte**, subjecte a causa |

## 4. UC-015 / UC-122 — PACKS amb components i descompte

La fitxa real confirma: múltiples `factura_linia` (una per curs), `PACK_ORDINAL`, `PACK_BASE`, `PACK_DISCOUNT`, `PACK_DISCOUNT_PCT`, `PACK_TOTAL`, i ledger per inscripció; checkout web PACK **requereix pagament complet**, rebutja fraccionament excepcional (no inventar-lo al checkout). El descompte pot recaure en un component concret: si s'elimina, cal recalcular tota la regla comercial congelada; **no** copiar l'import de línia sense validar.

| ID | Variant de pack | Tractament particular |
| --- | --- | --- |
| PK-01 | Abans de comprar, un component no disponible | Repreu/reselecció, **cap R** si cap factura |
| PK-02 | Compra pagada de dos components, es cancel·la **el segon** | Determinar import final de la línia 2 i si s'ha perdut el descompte de pack; R econòmicament equivalent per línies **i** refund/saldo atribuït correctament |
| PK-03 | Compra pagada, es cancel·la **el primer** però es manté segon | El segon podria deixar de complir la regla pack; recalcular import que segueix exigible i no retornar «preu del primer» sense recàlcul |
| PK-04 | Un component canvia d'edició però el preu no canvia | La composició/servei i la línia documental poden canviar encara que delta=0; revisió UC-074 |
| PK-05 | Es substitueix un component per un altre de preu diferent | Revisar identitat del pack, ordinal, descompte i preu **global final**, no només suma d'imports |
| PK-06 | Dues inscripcions del pack i un sol CHARGE | Refund/saldo desglossat per `ID_INSC` sense duplicar moviment extern | 
| PK-07 | Pack amb factura abans de cobrament o gestió manual excepcional | No traslladar la política de checkout web (pagament total) a operativa intranet sense verificar el cas concret; provar si existeix o s'ha de bloquejar |

**Buit de codi confirmat:** `ManualRectificationPayloadBuilder` només crea **una línia fiscal**, encara que l'original tingui múltiples línies. L'import total d'una R no pot substituir l'anàlisi dels components i els seus descomptes. Distingir `S` (factura final corregida) de `I` (delta per desglossament/línia) i garantir l'estat final sense aplicar dues vegades el descompte.

## 5. UC-016/016a/016b/021/091/110/118 — GRUPS / EMPRESA / AMICS

Regla documental: **una línia per participant** quan el receptor és l'empresa/responsable; el fet que l'alumne estudiï no el converteix automàticament en destinatari de la factura completa. Escales de descompte per trams per línia (`UC-091`).

| ID | Variant | Tractament de factura vs cobrament |
| --- | --- | --- |
| GR-01 | Grup facturat a empresa/responsable, paga abans/després | Una factura de receptor definit; 1+ cobraments assignats; no factura a cada participant |
| GR-02 | Participant nou **abans d'emetre** | Recalcular oferta i descompte per trams; F1 amb totes les línies finals, sense R |
| GR-03 | Participant afegit **després d'emetre** | Revisar canvi de línies i possible tram de **tots** els participants; classificació R/alta addicional segons el fet; mai UPDATE de F1 |
| GR-04 | Participant tret **després d'emetre** | Recalcular tram i línies restants, no rectificar només preu de la persona extreta si altera els altres |
| GR-05 | Empresa paga fraccionat després de F1 | Nous moviments sobre mateixa F1, cap R pel fraccionament |
| GR-06 | Responsable d'una escola/empresa canvia **abans d'emetre** | Actualitzar receptor al snapshot abans d'F1; no R |
| GR-07 | Receptor empresa→persona **després d'emetre** | Analitzar realitat contractual i error original, dades fiscals i eventual R4/altre procediment; cap moviment bancari automàtic |
| GR-08 | 2 persones en oferta «amics», **un pagador** | Receptor final/estructura de factura **pendent de decisió UC-110**; no convertir pagador en receptor sense acord |
| GR-09 | Devolució només d'una part del grup, però paga empresa | Retornar o compensar al titular legitimat i imputar només al seu dret; no crear saldo a l'alumne sense cessió/justificació |

**Estat:** UC-016 fitxa encara genèrica, UC-016a/b sense cobertura executable completa; UC-091 i UC-110 explícitament amb decisions pendents. No donar GR-03/04 per implementats.

## 6. UC-013 / UC-019a/b — USOC, DUES FACTURES I DOS PAGADORS

La fitxa real del 30/09 declara: descompte `TIPUS_DESC=4`, `VALID_DESC=1`, factura `USOC_ALUMNE` després de Redsys, segona factura `USOC_ENTITAT` posterior **sense CHARGE fictici**. L'estat `PENDING_ENTITY_INVOICE` no equival a «dos cobrats». La pàgina pública observada indica **20 %**, documentació històrica **25 %**: **el SIF no ha de fixar cap percentatge universal**; conservar l'import aprovat a cada snapshot.

| ID | Variant real documentada | Tractament particular | Estat |
| --- | --- | --- | --- |
| US-01 | Afiliació **denegada abans de facturar** | Canviar oferta abans de F1; cap R ni factura entitat inventada | Fitxa UC-013 |
| US-02 | Alumne pagat/facturat, entitat **pendent de factura** | 1 F1 + 1 CHARGE; checkpoint `PENDING_ENTITY_INVOICE`; no declarar dues factures ni 2 cobraments | Implementació SIF |
| US-03 | Factures alumne i entitat emeses, entitat no paga encara | 2 F1, 1 CHARGE real, factura entitat pendent | Implementació SIF |
| US-04 | Entitat paga només una part | Actualitzar saldo pendent propi de USOC; cap nova factura ni R per fraccionament | Pagament específic implementat |
| US-05 | **Baixa** quan només alumne ha pagat | Decisió fiscal individual per factura 1 i factura 2 si existeix; refund alumne fins `net_paid`; **refund entitat=0** si no ingressat | Executor USOC implementat en repositori/CI històrica, E2E real pendent |
| US-06 | **Baixa** quan entitat ha pagat parcialment | Dos plans de rectificació, dos fluxos financers i dues evidències; mai transferència entre pagadors sense dret | `UsocCancellationExecutionService`, necessita comprovació fiscal final S/I |
| US-07 | **Baixa** amb `DEFER_FISCAL` o `DEFER_REFUND` | Pot avançar l'acadèmic mantenint deute de procés fiscal/bancari explícit; no marcar efecte diferit com a executat | Ja hi ha estats específics; no confondre amb UC-072 genèrica |
| US-08 | **Canvi de curs** d'alumne USOC | Cal reavaluar import alumne, finançament entitat, descompte i dues obligacions; no reutilitzar directament el planificador de curs simple | Guard/planner documentats; reemissió destí pendent |
| US-09 | **Curs gratuït USOC**, alumne = 0 | El builder actual rebutja alumne 0; NO forçar factura/CHARGE 0 per travessar una validació | Decisió fiscal/funcional PENDENT |
| US-10 | Canvi del descompte documentat després de factures emeses | Reconciliar cadascuna de les factures i el destinatari real abans de decidir correcció/R; no generar una R global per `ID_INSC` | PENDENT per cas |

### Troballa P0 de codi USOC, no només de documentació

En `sif/src/Service/UsocCancellationExecutionService.php` el mètode `executePayer()` crida `ManualRectificationService::issueByUuid()` passant **`amount=rectification_amount` i `mode=rectification_mode`**. Fins ara el validador de baixa USOC exigia un import signat **negatiu** i admetia `SUBSTITUCIO` si el valor absolut coincidía amb el total de la factura original. Les proves `UsocCancellationExecutionServiceTest::executionInput()` utilitzaven `SUBSTITUCIO -75` per a l'alumne i `SUBSTITUCIO -25` per a l'entitat. Això és **fiscalment incorrecte**: `ManualRectificationPayloadBuilder` transmet aquest -75/-25 com **import final de la R(S)**, quan l'AEAT S/opció 1 exigeix l'import **final corregit** (per anul·lació completa normalment 0); el builder actual **rebutja import final zero**. `-75/-25` serien les diferències I adequades en aquest exemple, no valors finals S.

**Proposta segura de codi:** PR de protecció específica de baixa USOC bloqueja temporalment `SUBSTITUCIO` en aquesta ruta i adapta els fixtures a `DIFERENCIES`, fins que UC-005 admeti import final, import original, múltiples desglossaments i total zero quan correspongui. Això impedeix que una prova només de «2 rectificatives creades» es confongui amb conformitat del contingut fiscal.

**Altres fronteres descobertes en el mateix `executePayer`:**
- La crida a `ManualRectificationService` **no porta `classification_event_uuid` ni `type`**, de manera que el builder usa el valor per defecte **R1**. Cal comparar la causa legal per pagador amb la mateixa UC-074/versionat que la baixa general; no suposar que tota baixa és R1.
- La crida `ManualRefundService::registerByUuid` **no passa `source_enrollment_id`**, malgrat que la ruta que escriu el ledger per inscripció en aquest servei depèn d'aquest camp. El planificador USOC limita l'import a `max_refundable`, però cal comprovar la conciliació amb `enrollment_fund_movement`, titularitat i proves de fons creuats, sense afirmar que ja utilitza l'UC-006 per inscripció.
- Els efectes de cada pagador s'emeten abans del commit final de `usoc_lifecycle_execution`. Per tant, provar recuperació parcial si falla la segona rectificativa o refund: no confondre «idempotent en camí feliç» amb saga/recovery confirmat.

**Diferència d'implementació important:** la baixa USOC té executor específic amb `UsocLifecyclePlanService`/`UsocCancellationExecutionService`, documentat i provat en CI històrica; el **canvi de curs USOC** només té guard/planner i requereix més integració. No tornar a crear l'executor de baixa UC-013 com si fos absent. La validació material S/I i proves de PRE segueixen pendents.

## 7. UC-017/018/018a/119 — REGALS

Regla existent: factura al **comprador**, no al beneficiari; bescanvi no emet altra F1 pel mateix import. Existeixen modalitats de curs concret i genèrica d'hores via `CCURS`.

| ID | Variant | Fiscalitat i economia |
| --- | --- | --- |
| RG-01 | Regal comprat i pagat, encara no bescanviat | 1 F1 al comprador, 1 dret regal; cap factura al beneficiari |
| RG-02 | Bescanvi per curs concret o per N hores admissibles | 1 inscripció, consum de dret; **0 noves factures i 0 nous CHARGE** per aquell valor |
| RG-03 | Bescanvi duplicat/codi caducat | No crear segon benefici ni segona F1; incidència i política de caducitat abans de refund/R |
| RG-04 | Regal cancel·lat **abans de bescanvi**, dret real a reemborsament | Refund al comprador i valoració de la F1 original segons operació ja facturada |
| RG-05 | Regal ja bescanviat, posterior baixa/canvi | Cal reconciliar comprador, beneficiari, dret consumit i servei realment prestat; no generar refund al beneficiari sense verificar dret |
| RG-06 | Error de dades del comprador en la factura | Correcció fiscal del receptor (normalment via política de dades/R4 quan correspongui), no canvi automàtic a beneficiari |

## 8. UC-020/020a–d/073/090/094/111/112/116/117 — DESCOMPTES

Els descomptes no tenen una única regla: Alumne PrisMa no és un % global, `descomptes.PREU` pot ser **preu final**; el dret pot dependre de `GENERAT=1`, pagament, regal i temporalitat; la validació de justificants pot estar pendent. Els descomptes sensibles són famílies independents. La promoció d'amics i el pack tenen fiscalitat multicomponent.

| ID | Variant | Resultat |
| --- | --- | --- |
| DC-01 | Descompte vàlid **abans** d'emetre o cobrar | Congelar base, línia, benefici, regla, receptor i net; F1 neta, **cap R** |
| DC-02 | Justificant pendent, encara **sense F1** | Bloquejar checkout si la policy ho exigeix, no cobrar net arbitrari; després emetre F1 sobre oferta validada |
| DC-03 | Descompte **denegat abans d'F1**, inscripció conservada | Oferta alternativa AP o tarifa ordinària, sense rectificativa |
| DC-04 | Descompte concedit **després d'F1** però **abans de cobrar** | Corregir obligació fiscal per import net final encara que refund=0; recalcular deute |
| DC-05 | Descompte concedit després de factura **ja cobrada** | Correcció fiscal de la base final més diferència a refund/saldo, segons titularitat i política |
| DC-06 | Alumne PrisMa vs promoció, carnet jove, família nombrosa/monoparental, discapacitat o altres justificants | No acumular sense regla; no transformar elegibilitat en pagament/reducció fiscal fins validació |
| DC-07 | Promoció **%** vs **import fix** vs pack/grup | Distribució per línies, arrodoniment per cèntims i snapshot; R sobre línies impactades, no delta global sense explicació |
| DC-08 | Docent novell / **JASOM** genera **dret futur** quan documents i pagament complets | El dret i codi futurs no són descompte retroactiu ni R de la factura origen, tret de decisió comercial diferent | 
| DC-09 | Canvi de curs amb AP o altre descompte que **ja no és elegible al destí** | Preu destí revisat segons data/regla; rectificar si document emès | 
| DC-10 | Despesa o rebaixa manual aplicada **després** de factura | Motiu, autorització, tarifa neta i fiscalitat real de la despesa; no `UPDATE factura.TOTAL` |

## 9. UC-087/089/093/098/108/109/123 — DESTINATARIS, DOCUMENTS I GRATUÏTS

| ID | Variant | Frontera a respectar |
| --- | --- | --- |
| FI-01 | Factura particular correcta; després alumne demana CIF d'empresa | Determinar qui era receptor real en l'operació i si es va consignar erròniament; política R4/actuació corresponent, **no canviar NIF de F1 original** |
| FI-02 | Factura anticipada correcta a empresa; empresa paga més tard | No emetre F1 de nou pel pagament; conservar deute/CHARGE en la mateixa UUID |
| FI-03 | Error de nom/NIF/adreça **després d'emetre** | Distingir correcció de dada obligatòria vs canvi posterior de dades mestres, sense modificar PDF/registre original |
| FI-04 | Inscripció gratuïta, tastet/repte **sense cobrament** | NO inferir `F1 total=0` automàtica ni `REFUND=0`; classificar si operació és facturable |
| FI-05 | Curs subvencionat: paga finançador, alumne no paga | Receptor fiscal i obligació pendent de decisió UC-109; no confondre gratüitat per alumne amb servei no facturable |
| FI-06 | Venda de botiga/SL diferent d'associació formació | Mantenir emissor/règim/seqüència propis; **cap R entre emissors diferents** per reassignar un pagament |
| FI-07 | Factura històrica importada `NO_VERIFACTU` | No generar R VERI*FACTU sota el mateix procediment sense política de transició documentada |
| FI-08 | Emissió PDF/QR/XML o factura electrònica | Tots els documents han de derivar de snapshot fiscal immutabilitzat i mostrar **R S/I correcta** i referències segons document |

## 10. Comparativa «S» vs «I» APLICADA A PRISMA (il·lustració monetària)

**Curs exempt d'IVA**, factura original fictícia 120 €, el preu final vàlid passa a 100 € per ajust jurídicament admissible:

| Aspecte | `I` diferències | `S` substitució opció 1 |
| --- | --- | --- |
| Base de la nova rectificativa | **−20 €** | **100 €** |
| IVA | 0 € (causa d'exempció original validada) | 0 € (exempció original validada) |
| `ImporteTotal` de la R | −20 € | 100 € |
| `ImporteRectificacion.BaseRectificada` | **No** | **120 €** |
| Efecte material sobre el valor final | 120 − 20 = 100 € | Substitueix l'import anterior per 100 € |
| Flux bancari | **Independent**: podria haver refund 20 €, saldo 20 € o haver cobrat només 100 € | Exactament igual: S NO implica un refund de 100 € |

**Factura de PACK amb 2 línies, exemple fictici:** curs X 120 €, curs Y amb preu aplicat 90 € després del descompte condicional; total 210 €. Si Y desapareix, **no es pot deduir** si el total final correcte és 120 € o una altra xifra sense aplicar novament el contracte del pack. Si final=120 €, `I` és −90 € o `S` final 120 €; refund **només** d'acord amb el cobrat i el dret de retorn. Si desapareix X, **no** restar 120 € sense revalidar si Y manté la promoció. Aquests números són exemples de prova, **no** preus reals ni una regla general del producte.

**R sobre R:** si hi ha `A 120 → R(I −20) → R(I +5)`, el valor material passa de 120 a 100 i després a 105; **no sumar mai** una R(S=105) com si fos un nou cobrament de 105 €. L'exemple és per provar cadenes; la causa i la referència fiscal legal de la segona R requereixen aprovació.

## 11. Estat documental i executiu per superfície

| Superfície | Confirmat al repositori | Pendent important |
| --- | --- | --- |
| UC-026/071 canvi curs | Preview/planner/event/ledger i `FISCAL_PENDING`; A→B→C documentat; proves de servei | Classificació + emissió real de R i de F1 destí; USOC canvi |
| UC-027/072 baixa general | Decisió econòmica separada, evidències de relació R originals; PR #516 afegeix guards | Prova material R per **baixa concreta**, productor `NO_FISCAL_EFFECT`, revalidació fingerprint |
| UC-013 baixa USOC | **Executor específic existent** `UsocCancellationExecutionService` amb decisions per pagador, idempotència, `DEFER_*`; CI històrica | Validació material S/I i real a PRE, no reimplementar executor |
| UC-006 | Ledger/credit/refund/compensation parcial amb idempotència si s'indica `ID_INSC` | Orquestrador/UI complet, titularitat i prova refund extern |
| UC-015 | Checkout PACK cobrat íntegre, múltiples línies, ordinal/descompte per component, ledger/outbox | Decisions postvenda i recalcul de política pack després de canvi |
| UC-016/016a/b | Model grup per participant i per receptor; implementacions parcials / PR específiques | Alta/baixa posterior i canvis de tram, línia i factura |
| UC-017/018 | Compra comprador i bescanvi del dret; implementació candidata existent | Baixa/retorn amb dret consumit, canvi de curs regal i PRE |
| UC-020/090/111 | Ofertes/descomptes, validació i dret futur diferenciats | Variants postfactura i efectes de packs/grups/USOC |
| UC-005/074 | Mapper AEAT S/I; builder mono-línia; classificació PR #500; bloqueig R2/R5 PR #510 | Semàntica final/delta, R4 sobre R, data d'operació, multi-línia, motivació jurídica |
| UC-104/105 | Especificació excés/reassignació | Casos econòmics realment tancats sense emetre R |

**Decisions d'abast:** F3 fora, R2 fora (no hi ha concurs), R5 fora del flux declarat (verificar no existència real de simplificades), R3 només si s'acredita supòsit legal d'incobrable sobre IVA gravat; F2 continua sense flux acreditat. Cap tipus R per l'estat «MORÓS» genèric.

## 12. Criteris de prova per cada variant, no només per UC mare

Crear una prova per ID (`CC-01...CC-15`, `BA-01...BA-17`, `PA-01...PA-12`, `PK-01...PK-07`, `GR-01...GR-09`, `US-01...US-10`, `RG-01...RG-06`, `DC-01...DC-10`, `FI-01...FI-08`). Per a cada prova conservar:
- Snapshot de prestació i relació alumne/empresa/USOC, **pagador vs receptor**, edició, descompte, preu final, línies originals i efectives.
- Abans/després: `factura`, `factura_linia`, `factura_rectificacio`, `factura_registres`, `fact_rels`, `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `credit_balance`, `operational_event`, cadena fiscal i `document_status`.
- Comprovar `0/1/N` F1/R segons cas; **no** fer `REFUND` fins prova de pagament real i dret econòmic; si no està executat en banc, estat PENDING.
- Import final correcte per cadascun dels participants i receptors, en cèntims; `R(S)` = final + imports originals, `R(I)` = delta, amb exempcions/IVA i data d'operació originals.
- Reintents, callbacks duplicats/tardans, mateix `idempotency_key` amb payload diferent, canvis concurrents i permís denegat.
- Evidència de codi per fitxa + funció, E2E MySQL en `sif_test` i per canals `intra_dev/intra_pre`, `web_dev/web_pre`, `sif_dev/sif_pre`, sense modificar `factures` (PROD) abans del GO.

**Important:** fins que les decisions de receptor UC-110, subvenció UC-109, F2 i prestacions retingudes no estiguin acordades, **REVIEW_REQUIRED** i no un codi R endevinat. Les PR #496 (matriu AEAT), #500 (UC-074), #510 (abast tipus), #516 (evidència baixa) no s'han de sobreescriure ni declarar integrades per aquesta matriu.

## Fonts normatives
- FAQ AEAT VERI*FACTU procediments (rectificatives S/I, tipologies, data operació): https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html
- RD 1619/2012 art. 15: https://www.boe.es/eli/es/rd/2012/11/30/1619/con

**NO-GO:** documentar un escenari no prova que l'implementació fiscal corresponent estigui acabada ni desplegada.
