# UC-006 · Decisions consolidades de la conversa i revisió documental pendent

**Data:** 12/10/2026  
**Estat de seguiment:** **PENDENT DE REVISIÓ DOCUMENTAL**. No confondre aquest estat amb l'estat d'aprovació de cadascuna de les decisions.  
**Abast:** cobrament compartit PACK/GRUP; SIF, transferència/intranet, ordre d'inscripció, identitat de pagador, integritat de fons, reintents i frontera amb checkout PAY.  
**Origen:** instruccions de la responsable a la conversa de continuació UC-006 del 12/10/2026, i decisions ja versionades DEC-MANUAL-SHARED-ORDER-2026-10-12-01, DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01, DEC-PAY-BILLING-CONFIRM-2026-10-12-01 i DEC-FRAC-2026-10-11-01/05.  
**Propòsit:** concentrar el que cal revisar als documents; aquest fitxer no introdueix una nova regla fiscal ni és evidència de prova.

## Decisions de negoci APROVADES i regles que s'han de conservar

1. **Ordre d'inscripció, no ordre de pagament.** Un rebut que cobreix diverses inscripcions es distribueix segons **ID_INSC numèric ascendent** i el pendent real de cadascuna. Desempat tècnic estable per línia/UUID de factura. No es reparteix igual a tots ni segons la seqüència temporal de callbacks. Exemple: dues inscripcions amb pendent inicial de 100 € cadascuna; primer rebut de 80 € = 80/0; segon rebut de 120 € = 20/100. Cèntims exactes, sense `float`.
2. **Pagador del canal real, destinatari fiscal diferenciat.** Si el pagament es fa a la pàgina PAY, la identitat declarada/validada s'obté del checkout segons el seu contracte. Si es tracta d'una transferència o cobrament manual, es registra qui figura com a pagador al rebut del canal de transferència i la referència estable corresponent. No deduir el pagador de la factura, de l'alumne ni d'una dada arbitrària del navegador.
3. **Sense aprovador documental nou per cada cobrament.** No incorporar el tràmit addicional inicialment plantejat a la PR #713. La captura operativa de pagador per personal autoritzat és traçabilitat del rebut; no és verificació automàtica del titular bancari, ni `PROVIDER_VERIFIED` ni `ACCOUNTING_APPROVED` ficticis, ni autorització de devolució a un tercer.
4. **Una única operació econòmica atòmica per rebut.** Un `CHARGE` confirmat, amb assignacions a les factures seleccionades i lots originals de fons per inscripció, en la mateixa transacció i amb auditoria; sense crear un `CHARGE` per inscripció. El navegador selecciona l'abast de factures, però NO distribueix imports per alumne o titular. El SIF calcula i bloqueja la cobertura. L'excés o la cobertura corrupta es rebutja; cada factura seleccionada ha de rebre un import positiu.
5. **Factures existents i fraccionament.** Si ja hi ha factura vàlida pel concepte i cobertura corresponent, el cobrament s'hi imputa sense emetre-la de nou. Les fraccions no cobertes per una factura anterior segueixen la regla transversal d'emissió corresponent, amb les cauteles fiscals ja documentades. El connector manual de #711/#742 està acotat a **factures F1 originals ja emeses**; no implica que tota la lògica de fraccionament/factura nova estigui resolta.
6. **Reintent immutable.** Conservar tipus i identificador del rebut, import, data de moviment, operació comercial, IDPAG, fonts, pagador, factures i lots originals. Un replay no redistribueix segons el saldo actual després de canvis, baixes, devolucions o compensacions; rebutjar inconsistències, `UUID_OPERATION=NULL`, orígens o evidències incomplets, i reintents amb dades modificades. No reconstruir titularitat no acreditada.
7. **Famílies transformades: protecció vigent.** El cobrament nou després de rectificatives, baixa, canvi de curs, compensació o devolució continua bloquejat fins que es connecti la conciliació integral; el bloqueig és intencionat i NO equival a implementació del cas.
8. **Flux d'intranet diferenciat.** L'operador consulta factures PACK/GRUP pendents a partir d'una factura SIF, rep una previsualització de només lectura, indica rebut, import, data i pagador consignat, i confirma el registre en una segona pantalla/etapa. La consulta no reserva saldo ni genera factures o pagaments; el SIF torna a validar/recalcular sota locks abans d'una mutació. Autorització de sessió, rol, CSRF, HMAC intern i `RECORDED_BY` són exigibles. Els dos mutadors GET legacy continuen 410.
9. **Confirmació de facturació al PAY és un pas DIFERENT.** En el checkout online, la seqüència aprovada és **pàgina de pagament → pàgina de confirmació de dades de facturació → efectuar el pagament via Redsys**. Aquesta confirmació ha de mantenir el contracte servidor, evitar bypass i permetre correcció de dades abans del pagament; no es considera implementada per la confirmació del rebut manual a intranet.
10. **Estats i entorns no es barregen.** La #711 està fusionada per la lògica de repartiment/replay; la #742 prepara els adaptadors SIF/intranet, el formulari i la consulta. Aquestes peces segueixen en una branca i no són una intranet completa. La flag `SIF_MANUAL_SHARED_RECEIPT_ENABLED` continua desactivada; SIF limita el circuit nou a DEV/TEST. PRE/PROD no autoritzats. No copiar `codi-drive/` en bloc ni restaurar GET legacy.
11. **Nova instrucció operativa d'aquesta conversa: aparcar validacions, no esborrar-les.** Continuar el desenvolupament/documentació sense executar ara suites PHP/MySQL, concurrència, E2E ni desplegament. Cal mantenir-los diferenciats com a **PENDENTS / NO EXECUTATS**, sense escriure `PASS`, `VERIFICAT` o `DESPLEGAT`. La futura verificació operativa s'haurà de fer en entorns preparats per FTP/FTPS, navegador i phpMyAdmin, sense exigir Bash a la responsable.

## Mapa de fonts i estat

| Font | Objecte que cal contrastar | Estat |
| --- | --- | --- |
| `00-control/01-governanca/registre-decisions.md` | DEC-MANUAL-SHARED-ORDER; DEC-FUNDS-OWNER-PACK-GRUP; DEC-PAY-BILLING-CONFIRM; procedència i alternatives descartades | APROVADES, revisar consistència transversal |
| `00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md` | Font del pagador per canal; sense aprovador nou | DOCUMENTAT per #749; revisar terminologia i enllaços |
| `00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md` | Factura existent vs part no coberta i integritat de fons | Decisions aprovades; comprovar no contradicció |
| `documentacio/04-casos-us/UC-006/2026-10-12-manual-shared-lifecycle-review.md` | Repartiment, replay, adaptador, previsualització, estats | Continuació staged; té fragments històrics a reconciliar |
| `intranet/alumnes-pagaments-compartits.php`, `intranet/js/alumnes-pagaments-compartits.js` | UI de rebut manual i confirmació pròpia | CODIFICAT en #742; no afirmar cutover ni deploy |
| `sif/src/Service/ManualSharedExistingInvoicePaymentService.php`, `ManualSharedIntranetReceiptAdapter.php` | Transacció, origen del pagador i immutable replay | #711 + #742; revisar documentació vs codi abans de GO |
| PR [#711](https://github.com/orgmeriemprismacat-del/verifactu/pull/711), [#742](https://github.com/orgmeriemprismacat-del/verifactu/pull/742), [#749](https://github.com/orgmeriemprismacat-del/verifactu/pull/749) | Separació entre repartiment fusionat, adaptador pendent i consolidació documental | #711/#749/#742 fusionades a `main`; activació i verificacions de #742 pendents |
| PR [#713](https://github.com/orgmeriemprismacat-del/verifactu/pull/713) | Històric de proposta descartada i decisió PAY billing | Font tancada NO fusionada; decisions documentals recuperades per #749 |

## PENDENT REVISAR DOCUMENTACIÓ — checklist de contrast (no és suite de proves)

- [ ] Actualitzar afirmacions històriques del dossier UC-006 que encara diuen «adaptador pendent» o atribueixen a #711 canvis que són realment de #742. Preservar el context històric, amb una addenda i no reescrivint decisions antigues.
- [ ] Reconciliar `DEC-MANUAL-SHARED-ORDER` i `DEC-FUNDS-OWNER-PACK-GRUP` (inclosa la diferència entre font declarada, pagador verificat per canal i destinatari fiscal).
- [ ] Confirmar que totes les fitxes de casos d'ús, contractes API, diagrames, classes, activitats i seqüències documenten un CHARGE amb N assignacions/inscripcions i no un CHARGE per inscripció.
- [ ] Actualitzar fitxa UC-006, UC-015/016 PACK/GRUP i manuals/rebuts perquè reflecteixin l'entrada `ordered_shared`, els camps de pagador, la migració de la font operativa i la consulta prèvia de només lectura.
- [ ] Comprovar que el contracte d'idempotència/replay inclou data, origen, `UUID_OPERATION` no nul, propietat original i prohibició de reassignar després de moviments derivats.
- [ ] Reconciliar el criteri **d'ordre d'inscripció global** quan les línies de diverses factures estiguin intercalades. La previsualització #742 ha passat de saldo total de factura a lectura de lots originals per línia; revisar que UI, servei SIF, contractes i seqüències reflecteixin el mateix ordre, i deixar explicitada la política d'abast de factures seleccionades.
- [ ] Revisar les rutes de la intranet documentades: UI staged, sessió/CSRF, API signada, endpoints GET retirats i absència de deploy/activació.
- [ ] Mantenir documentada i diferenciada la confirmació de dades fiscals al PAY abans de Redsys: DEC-PAY-BILLING-CONFIRM i tasques PAY relacionades; no confondre-la amb el pas de revisió d'un rebut manual.
- [ ] Fer constar explícitament el bloc funcional de **cobrament nou després de família transformada** i la separació entre devolució i rectificativa.
- [ ] Revisar estat dels fitxers SQL/flags per entorn i la correspondència de migracions; anotació documental únicament, sense executar res ara.
- [ ] Quan es reprengui la verificació, tractar-la en un lot diferent. **Avui: VALIDACIÓ AJORNADA A PETICIÓ DE LA RESPONSABLE**, no superada.
- [ ] Un cop validada la consistència documental, actualitzar enllaços al registre de decisions de `main` i marcar per separat DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT.

**No s'aprova cap canvi fiscal addicional amb aquesta revisió; mantenir les pendències de validació fiscal existents.**

## Estat de lliurament (12/10/2026)

- **DECISIONS FUNCIONALS:** aprovades en les fonts canòniques esmentades.
- **DOCUMENTACIÓ:** aquest inventari queda escrit en la branca de #742; **REVISIÓ DOCUMENTAL PENDENT**.
- **IMPLEMENTACIÓ:** #711 fusionada, #742 preparada en branca; pantalla staged, no integració completa d'intranet.
- **PROVES / VERIFICACIÓ / DESPLEGAMENT:** aparcats a petició de la responsable i **NO ACREDITATS**. Sense canvi de flags, SQL al hosting ni entorn productiu.

## Addenda de desenvolupament #742 — detall orientatiu de cada inscripció

Per resoldre el cas de factures amb línies intercalades, la lectura SIF passa a retornar `pending_enrollment_lines` amb ID_INSC, ID de línia fiscal, UUID de factura i pendent de cada línia original. El servei calcula el pendent després de confrontar `payment_allocation` amb lots originals de fons confirmats i titularitat registrada; no considera un total de capçalera suficient per establir l'ordre. L'ordenació és numèrica per inscripció i estable per línia/UUID.

El client d'intranet calcula una **simulació orientativa en cèntims** sobre aquestes línies per proposar factures i mostra el detall per inscripció al pas de revisió. Aquest detall **NO és part del POST de registre**: el SIF recalcula dins la transacció i rebutja diferències. Una inscripció inicial completament cobrada no determina la primera inscripció encara pendent d'aquella factura.

**PENDENT REVISAR DOCUMENTACIÓ:** contracte de dades de previsualització, ordenació global vs abast de factures seleccionades, fitxes d'UC-006/015/016, diagrames i tractament de reintents quan el rebut original ja ha exhaurit la cobertura. El servei no realitza cap backfill d'històric incomplet. **VALIDACIÓ CONTINUA AJORNADA:** fixtures preparades, cap execució PHP/MySQL/E2E ni desplegament en aquesta passada.

## Preparació per integrar el codi a main (12/10/2026)

**Abast de la integració sol·licitada:** incorporar el codi staged de #742 i la seva documentació a `main`, no habilitar-lo al servidor. Això no canvia l'aprovació dels controls de producció ni certifica la funcionalitat completa.

- La selecció de factures del formulari només pot coincidir amb les primeres inscripcions pendents de l'operació; no pot saltar una factura anterior amb inscripcions pendents. La UI contrasta la selecció amb la proposta global de `pending_enrollment_lines`. El detall monetari orientatiu no s'envia com a atribució.
- **PENDENT REVISIÓ DOCUMENTAL I TÈCNICA abans d'activar el flag:** confirmar que l'API signada imposa l'ordre global també quan un client intern envia directament un subconjunt de factures, i revisar la concurrència amb cobraments d'altres canals sobre inscripcions de factures no seleccionades. La comprovació de la UI no és una garantia de servidor. L'entorn real, les migracions i la release completa de la intranet segueixen pendents.
- La PR pot fusionar-se com a **codi inactiu** si es manté el feature gate de DEV/TEST i el bloqueig de PRE/PROD. No qualificar-ho com a GO operatiu. Continuem sense executar la validació ajornada per instrucció de Meriem.


## Integració de codi confirmada — PR #742

**FUSIONAT A `main` el 12/10/2026**, merge commit `d1529244fe559ec41af6314406554e99e258261d`. Les referències anteriors a «#742 en Draft» o «la PR pot fusionar-se» corresponen a fases històriques de preparació. El codi staged i les decisions són ara accessibles a `main`. **Això no significa que la intranet completa estigui desplegada, que els cobraments estiguin operatius o que s'hagin executat proves.**

**PENDENT REVISIÓ DOCUMENTAL:** contractes d'UC-006/015/016, procedència del pagador, selecció global de factures al servidor, concurrència entre canals, reintents, famílies transformades i confirmació fiscal prèvia a Redsys. **VALIDACIONS AJORNADES** per instrucció expressa de la responsable. Flags inactius, migració no aplicada i cap canvi a PRE/PROD.

### Continuació tècnica: protecció al servidor de l'ordre global

La comprovació de factures de la UI #742 no autoritza a un client intern HMAC a definir lliurement un subconjunt de cobertures. Es prepara el guard de **totes les factures i inscripcions de la mateixa operació** amb locks comuns i una comparació exacta d'import per línia. Si una factura omesa conté una inscripció pendent anterior, el cobrament s'ha de rebutjar.

[Descripció tècnica i punts pendents](2026-10-12-server-global-order-continuacio.md). **REVISIÓ DOCUMENTAL PENDENT** de contractes, UC-006/015/016 i seqüències. Validacions PHP/MySQL, E2E, servidor i deploy continuen expressament **AJORNATS / NO EXECUTATS**. La migració/flag de #742 no s'activa i el codi no autoritza PRE/PROD.

### Seguiment després de la fusió #754

La correcció servidor de l'ordre global queda **fusionada a main** amb la [PR #754](https://github.com/orgmeriemprismacat-del/verifactu/pull/754), commit `a8c0226844302188439a94353b926c57944966b8`. Les frases històriques «es prepara» descriuen l'estat anterior a la fusió.

**PENDENT REVISAR DOCUMENTACIÓ:** diferenciar factures F1 vinculades fiscalment que cobreix la correcció, inscripcions encara sense factura i casos de repartiment mixt/factura nova. Revisar també excepcions de titularitat, històrics incomplets i concurrència d'altres canals. Aquest seguiment no equival a una validació. **PROVES I DESPLEGAMENT AJORNATS**, flags inactius.

### Continuació PACK/GRUP mixt — dossier UC-015/016

En relació amb els rebuts compartits ja emesos de UC-006, la liquidació **mixta** PAY/Redsys ha d'evitar també el salt de matrícules anteriors sense factura. El camí atòmic de `InvoiceService` ja existia a `main`; s'ha preparat l'ordenació neta per `ID_INSC` i la conciliació global dels imports i descomptes, sense tocar cap pagament real. Aquest apartat **no** transforma el connector manual de UC-006 en un emissor de factura nova.

**PENDENT REVISIÓ DOCUMENTAL:** revisar la compatibilitat de la regla d'ordre global amb el rutatge per data d'emissió de factura, els exemples antics proporcionals i la font del pagador PAY/checkout. [Dossier UC-015/016](../UC-015-016/2026-10-12-ordered-mixed-receipt-sif.md). Proves i desplegament **AJORNATS / NO EXECUTATS**, flags desactivats.

### Seguiment d'integració PACK/GRUP #757

La continuació del cobrament mixt queda **fusionada a main** mitjançant [#757](https://github.com/orgmeriemprismacat-del/verifactu/pull/757), commit `80485e79374d17d178626108f855c1d5b24438c6`. És un guard i distribució fiscal/cobrament **per ordre d'inscripció**, no la conversió del connector manual de factures ja emeses en un emissor de noves F1.

**PENDENT REVISIÓ DOCUMENTAL:** compatibilitat del rutatge mixt amb factures velles i inscripcions anteriors sense factura, origen del pagador online, confirmació fiscal PAY i casos que encara retornen 409. Validació, migracions, flags i desplegament **AJORNATS / NO EXECUTATS**.
