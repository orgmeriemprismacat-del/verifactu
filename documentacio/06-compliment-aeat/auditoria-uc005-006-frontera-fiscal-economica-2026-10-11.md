# Auditoria UC-005 / UC-006 — frontera entre rectificació fiscal, devolució i procedència dels diners

**Data:** 2026-10-11. **Estat:** auditoria de codi/documentació en main, **NO-GO** per a cobertura integral. Sense execució PHP, MySQL, AEAT TEST, FTP o producció.  
**Tipus:** addenda de defectes i contractes de proves; **no** substitueix la [matriu de 94 variants](matriu-prisma-casos-reals-variants-postemissio-2026-10-10.md) ni les fitxes de les UC.

## 1. Separar quatre dimensions

* **Fet comercial i prestació:** servei de curs/edició/pack/participant/dret regal o USOC, part efectivament prestada, preu, descompte i eventual despesa de gestió justificada.
* **Obligació fiscal:** factura(s) original(s) immutable(s), relacions entre F1/R, motiu fiscal real, classificació aprovada UC-074 i decisió de R (I o S), nova F1, subsanació/anul·lació de registre o cap actuació.
* **Obligació econòmica:** cobrament verificat, pendent, deute exigible vigent, sobrepagament, dret a devolució, retenció vàlida, saldo i compensacions.
* **Moviment efectiu:** CHARGE/REFUND extern verificat, payment_allocation, enrollment_fund_movement, CONSUMES/provenance, credit_balance i autorització de titular/pagador. Un traspàs intern no és un nou CHARGE.

No inferir rectificativa a partir de REFUND, ni REFUND a partir de R, ni absència de R a partir de delta de preu zero o import bancari zero.

## 2. Contracte I/S per línia i família fiscal

* **I (DIFERENCIES):** els totals i desglossaments de la rectificativa són els del **delta fiscal signat**. Una R I de -30 no crea una devolució de -30 ni substitueix la necessitat de consultar el cobrament original.
* **S (SUBSTITUCIO, opció 1 implementada):** totals/desglossaments de R representen l'**import final corregit**; BaseRectificada/CuotaRectificada provenen de l'alta original immutable. L'efecte net és valor nou menys import original rectificat, **no** l'import facial de la R.
* La selecció R1/R3/R4 depèn de causa legal, no de si el signe és positiu, de l'acció «baixa» o de la modalitat S/I. R2, R5 i F3 fora d'abast operatiu acordat amb documentació específica.
* Factura R, subsanació AEAT, registre d'anul·lació i recuperació de transport són mecanismes diferents. Original i R conserven identitat, número, snapshot, XML/PDF i registres propis.
* El càlcul d'import exigible vigent ha de reconstruir **la família completa** de factures/rectificatives i la prestació real. No sumar les R S com si fossin noves vendes. No esborrar A en A→B→C.
* No decidir un canvi de servei només a partir del preu: canvi d'edició, reprogramació, servei substituït i nova prestació requereixen prova del fet real i revisió de la política.

**Exemples sintètics exempt E1, sotmesos a causa fiscal vàlida:**
1. F1 de 150, prestació rectificada a 120: I=-30, o S amb final=120 i original rectificat=150; si hi havia CHARGE=150, els 30 poden quedar en refund/credit/compensació **independentment de la modalitat fiscal**.
2. F1 de 150 emesa sense cobrar, prestació després sense efecte: la regularització fiscal pot ser necessària encara que el refund sigui zero; s'ha de corregir l'obligació de cobrament, no crear un REFUND inexistent.
3. F1 correcta de 150, dues captures CHARGE de 150 per error: REFUND de la captura duplicada i identificació bancària; **cap rectificativa** de la contraprestació correcta.
4. A=150 pagats, A→B=120, després B→C=170: registrar F1/R segons les prestacions, aplicar 120 a B, conservar la traça dels altres 30 i, en anar a C, consumir com a màxim 150 dels fons originals; pendent 20 si C és exigible i no hi ha nous ingressos. Prohibit reconstruir el diner a partir de la R.
5. USOC amb factura alumne 75 i factura entitat 25: les dues obligacions fiscals i fonts econòmiques es classifiquen per separat; si l'entitat no ha pagat, el refund de l'entitat és zero encara que la seva factura es rectifiqui.

## 3. Defectes verificats per inspecció de main

| ID | Evidència de codi | Impacte | Acció |
|---|---|---|---|
| FIS-01 | `ManualRectificationPayloadBuilder::forOriginalInvoice` assigna `type='R1'` per defecte; `RectificationCommandService` sí força el tipus classificat | R1 erroni des d'una entrada directa a `ManualRectificationService` | Exigir decisió UC-074 explícita a **tots** els callers; auditar servei intern i UC-013 |
| FIS-02 | `ManualRectificationPayloadBuilder::fiscalTotals` rebutja import final zero; `RectificationCommandService` rebutja S amb total negatiu | S=0 en cancel·lació total no suportada; confusió delta/final en USOC | Decidir suport S=0 amb schema, mappers, PDF i tests; mantenir I seguretat mentre no hi hagi verificació |
| FIS-03 | `NormalizedRectificationLinesBuilder` existeix, però requereix línies fiscals normalitzades explícites | No hi ha orquestració automàtica de repartiment participant/línia per pack o grup | Afegir binding de línia fiscal a component/participant, criteri de descompte i tests de multiclassificació |
| DIN-01 | `ManualRefundService::registerForInvoice` sense `source_enrollment_id` registra `payment_transaction(REFUND)` i no crea `REFUND_EXIT` | Traçabilitat per inscripció incompleta | Per refund d'inscripció, exigir/derivar de servidor atribució inequívoca **abans** de confirmar moviment |
| DIN-02 | `UsocCancellationExecutionService::executePayer` no transmet `source_enrollment_id` al refund | Via USOC activa el camí DIN-01 | Correcció integral amb segregació per factura i pagador; no n'hi ha prou amb un ID_INSC compartit |
| DIN-03 | Provenance implementada a `EnrollmentFundMovementRepository` de main; guards per factura a #545/#550 encara draft | FIFO d'una sola ID_INSC pot consumir lot d'altre pagador USOC | Exigir mateixa factura/autorització de propietat de lot en transacció; proves multi-pagador i A→B→C |
| DIN-04 | `payment_transaction.ESTAT=CONFIRMED` no és per si sol extracte/prova del proveïdor | Refund bancari o Redsys falsament confirmat | Model de sol·licitud→evidència externa→confirmació→ledger; conciliació idempotent |
| ORQ-01 | `CourseChangeImpactClassifier` proposa correcció segons `service_changed`/import, `CourseChangeCommandService` pot quedar `FISCAL_PENDING` | No hi ha demostració E2E de transició fiscal per cada cas de canvi | Execució UC-074→UC-005 i nova factura quan escaigui, bloqueig d'activació acadèmica incorrecta |
| ORQ-02 | `EnrollmentCancellationExecutionService::assertFiscalEvidence` bloqueja múltiples factures sense conciliació explícita | Grups, packs, USOC i casos multi-factura queden pendents | Pla fiscal per factura i per línia, amb recuperació transaccional i evidència individual |

En els casos amb un problema de taxonomia/contracte, **no** substituir-lo per una política automàtica inventada: REVIEW_REQUIRED / FISCAL_PENDING.

## 4. Casos reals i criteris per no confondre efectes

| ID matriu | Fiscal | Diners | Prova imprescindible |
|---|---|---|---|
| CC-03 / BA-02 | Original emesa encara que cap euro cobrat: classificar correcció de la prestació | Refund=0, pendent reavaluat | F1 sense CHARGE → R si correspon → no REFUND |
| CC-05 | Canvi de servei a preu idèntic: revisió de l'operació facturada | CHARGE original reassignat una sola vegada | Família fiscal nova i 0 noves captures |
| CC-09 / BA-09 / BA-10 | Mateixa decisió fiscal malgrat diferents destins del sobrament | Refund/credit/compensation excloents per la mateixa porció | No doble ús de 30 € |
| CC-12 | Historial A→B→C: la factura/rectificativa anterior no desapareix | Proveir DAG de lots i cèntims d'A fins a C | No doble consum després de reversió |
| PK-02 / PK-06 | Recalcular línies dels components i descompte del pack | Un CHARGE distribuït entre diverses ID_INSC | Retorn del component només amb import atribuit |
| GR-07 / CC-15 | Correcció de factura del receptor real | No retornar als participants diners de l'empresa | Validar factura del pagador i línia participant |
| USOC / BA-13/14 | Plans R independents de les dues factures | Refund només al pagador real, mai barreja FIFO | Fonts de 75 + 25 separades fins a sortida |
| RG / BA-15 | No duplicar factura del comprador en bescanviar regal | Entitlement/compensació no és segon CHARGE | Reversió al titular correcte |
| DC / descompte posterior | R per la contraprestació modificada segons classificació | Diferència pagada/retornada separada del delta fiscal | Mateixa fiscalitat amb retorn/saldo alternatius |
| PA-06/07 | Factura correcta: no R per duplicat/excés bancari | Refund de moviment indegut amb prova externa | Conciliació Redsys i zero noves R |
| PA-09 | Família rectificada: calcular dret cobrable vigent | No cobrar cegament factura antiga RECTIFIED | Deute net reconstruït |
| PA-10 | Impagament no produeix automàticament R3 | Reclamació/recobrament i prou | Sense R3 sense causa i requisits |

## 5. Invariants de diners exigibles

1. Cada ingrés extern es registra una sola vegada amb referència i prova de canal; cap traspàs/saldo crea un nou CHARGE.
2. Cada assignació a factura/línia/inscripció té origen identificable, creditor/pagador autoritzat i cèntims exactes.
3. Un REFUND CONFIRMED d'inscripció exigeix prova externa i `REFUND_EXIT` o estat REVIEW_REQUIRED explícit, mai «PASS» sense traça.
4. Els REFUND_EXIT, CREDIT_CREATE, NON_RETURN_EXIT i INTERNAL_TRANSFER no poden consumir conjuntament més diners dels seus lots originals.
5. Les arestes CONSUMES es validen *dins* de la transacció i locks; les comprovacions SELECT prèvies no eviten doble consum concurrent.
6. Quan dos pagadors comparteixen ID_INSC, cal identificar **factura font, titular, prova de cobrament i dret de retorn** abans de seleccionar fonts.
7. La compensació d'un crèdit exigeix destinatari i factura correctes; reserva/confirmació/reversió idempotents.
8. La quantitat fiscal rectificada no és el límit de refund: només diners reals disponibles i dret comercial justificat.
9. El read model d'alumne ha de mostrar separadament facturat vigent, cobrat, pendent, dret a retornar, ordenat, confirmat, saldo i provenance.
10. Els passos fiscals i econòmics ja COMMITTED no es tornen a executar si falla Moodle, la UI o una notificació: checkpoint de recuperació.

## 6. Regressions necessàries abans de tancar UC

* F1 anticipada i pagament zero + baixa: R pertinent, refund zero i pendent corregit.
* Dues captures del mateix pagament: una sola obligació fiscal; refund només del duplicat amb rebut acreditat.
* I=-30 i S=120 respecte d'original 150; mateix efecte fiscal net, sense crear cap REFUND.
* F1 150 → servei final 0: I=-150; S=0 només si queda expressament implementada i validada.
* Canvi de concepte a delta=0 i rectificació de receptor sense canvi d'import: no inferir «sense efecte fiscal».
* A→B→C, devolució posterior, reutilització de saldo, rerun idempotent: mateixa procedència fins al CHARGE original.
* PACK amb dues línies, un CHARGE, baixa d'una: nou descompte condicionat i origen del REFUND per línia.
* USOC 75/25 amb cobraments en ordre invers i un pagador impagat: factura correcta i zero finançament creuat.
* Grup/empresa: mateixa factura amb diverses inscripcions, només participant afectat.
* Regal pagat/comprador diferent del beneficiari; bescanvi no crea segon CHARGE ni segona F1.
* Refund Redsys sol·licitat però no confirmat: cap REFUND efectiu fins prova externa; reintent no duplica.
* Multi-línia exempta/E1 + imposable i comprovació XML, PDF/QR, totals, línies i classificació.

## 7. Integració sense duplicacions

* [Matriu 94 variants](matriu-prisma-casos-reals-variants-postemissio-2026-10-10.md) = catàleg de situacions, no 94 proves E2E.
* [Contracte de rectificatives](contracte-rectificatives-negoci-mapper-2026-10-10.md) = model fiscal I/S i transició al mapper.
* [Política de subsanació/anul·lació](decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md) = mecanismes AEAT separats.
* PR #533 = detector read-only de cobertura/provenance, no solució de tots els writers; PR #545/#550 = guards de factura per REFUND_EXIT, no garantia bancària ni autorització global.
* PR #215 = controls UC-002; no recrear assignador de cobrament; conciliació de canvis sobre main vigent.
* Fonts `codi-drive/` i `original/` es conserven fins a classificació per UC i comprovació de rutes.

**Definició de DONE:** fitxa funcional, diagrames classes/seqüència/activitats, responsabilitat de writer, migració de BD si cal, tests purs/SQL/E2E de cada escenari, prova banc/AEAT segons canal, resultats verificats a sif_test i preproducció, i evidència vinculada al SHA exacte. Sense això l'estat és DOCUMENTAT / IMPLEMENTAT PARCIAL / NO VERIFICAT, mai «completat».

## 8. Verificació posterior 11/10: no generalitzar la prohibició de S negativa

La FAQ oficial de VERI*FACTU contempla rectificar una R de base negativa amb una nova R4 **S negativa**, consignada com a valor final correcte respecte de l'import rectificat original. Aquest cas és diferent d'enviar un delta negatiu com a total final S d'una F1 positiva.

A `main` hi ha **dues** barreres independents: `RectificationCommandService::prepare` prohibeix qualsevol S amb total negatiu, i `FiscalRectificationTypeCompatibility::assertCompatible` prohibeix qualsevol R com a original d'una nova rectificació. Cap de les dues s'ha d'obrir sense UC-074, cadena fiscal i proves R→R.

La PR [#556](https://github.com/orgmeriemprismacat-del/verifactu/pull/556) prepara el càlcul pur de l'efecte fiscal (I = delta, S = final − original immutable) i l'exposa en el preview sense assimilar-lo a una devolució. **No activa** R→R ni S=0 al runtime d'emissió i no resol l'orquestració bancària.

L'executor UC-013 no es pot fer aparentment atòmic embolicant-lo en una transacció externa: `InvoiceService` usa `TransactionRunner::run`, que sempre fa `beginTransaction()`. Cal dissenyar checkpoints/compensació i impedir que una fallada del segon pagador deixi el procés incoherent.
