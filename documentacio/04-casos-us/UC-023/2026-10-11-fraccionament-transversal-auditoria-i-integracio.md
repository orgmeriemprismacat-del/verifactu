# UC-023 · Pagament fraccionat transversal · 11/10/2026

**Decisió funcional:** el pagament fraccionat està permès, també amb la tarifa Alumne PrisMa (UC-020). La tarifa comercial total i cada cobrament són objectes econòmics diferents. No s'aprova cap emissió fiscal fictícia, ni cap desviació de l'elegibilitat AP.

## Política fiscal acordada: una factura per cada fracció anticipada

La modalitat habitual per a cursos no prestats, quan no hi ha factura total prèvia, és emetre **una factura fiscal per cada cobrament anticipat confirmat**, no només un apunt de cobrament. Ex.: curs 90 €, rebut 50 € el dia 1 -> factura avançament 50 €; rebut 40 € el dia 30 -> factura avançament 40 €. Ambdues factures tenen UUID, número fiscal, PDF/QR, registre d'alta VERI*FACTU i relació amb la mateixa INSCRIPCIO, però amb DS_ORDER i UUID_PAYMENT diferents. Cal regularitzar documentalment la prestació final sense duplicar els 90 €.

**Excepció:** si existeix una factura emesa vàlidament pel total (p. ex. factura manual d'empresa, factura abans de pagar o servei ja facturat), no s'han d'emetre noves factures per les fraccions; cal imputar cadascun dels cobraments a la factura existent.

**Control tècnic nou en aquesta PR:** `CourseInstallmentInvoicePolicy` és un planificador fiscal sense efectes de base de dades. Amb preu total, cobrat confirmat precedent i import d'avançaments ja facturat, retorna `ISSUE_ADVANCE_INVOICE` amb import *només de la fracció* i clau fiscal idempotent derivada de `IDPAG` + referència immutable del rebut, o `REGISTER_COLLECTION_ON_ISSUED_INVOICE` si hi ha cobertura fiscal total comprovada. Bloqueja excés, historial no conciliat i import de factura equivocada. L'estat acadèmic no bloqueja per si mateix una fracció cobrada: quan el curs ja s'ha iniciat o completat, la política planifica ISSUE_INSTALLMENT_INVOICE, subjecta igualment a verificació legal i de cobertura fiscal abans d'executar-la. **Encara no està connectat al worker**: el connector ha de construir el payload fiscal amb descompte prorratejat si escau, fer la seqüència/registre fiscal real i el moviment de cobrament en la mateixa transacció que `InvoiceService` amb idempotència.

El flux `RedsysCourseInstallmentPaymentService` creat abans continua destinat només a factures ja emeses. **No** es pot aplicar aquest servei al primer avançament a falta de factura; ha d'anar per la via d'emissió fiscal de l'avançament.

Referències: [Reglament de facturació, RD 1619/2012, art. 2](https://www.boe.es/eli/es/rd/2012/11/30/1619/); [AEAT: registre de facturació d'alta VERI*FACTU](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/registros-facturacion-alta.html).

## Regles obligatòries

1. `inscripcions.A_PAGAR` = preu **total** del curs després del descompte aprovat; `FRACCIONAT=1` indica modalitat de cobrament, no una altra tarifa. `PAGAMENT` és només projecció llegada, no el llibre mestre.
2. `commercial_operation.NET_AMOUNT` i el snapshot de preu es congelen per l'obligació comercial completa.
3. Cada confirmació de pagament real crea **un** `payment_transaction` amb `TIPUS_MOVIMENT=CHARGE`, data real, mètode, `IDPAG`, `DS_ORDER` quan escau, `UUID_PAYMENT` i idempotència per rebut; la correspondència amb factures és a `payment_allocation`.
4. Si existeix factura SIF vàlida pel **total** i cobertura `fact_rels` de la inscripció, les fraccions successives són moviments econòmics assignats a aquella factura, **sense emetre una F1 nova per cada cobrament**. `ESTAT_COBRAMENT` és la projecció del saldo del ledger.
5. Si el curs/servei encara no s'ha prestat i el cobrament és un **avançament**, cal decidir i implementar l'emissió de factura d'avançament corresponent i la deducció/regularització final segons règim fiscal. No es pot aplicar per defecte la modalitat de factura total anticipada.
6. Si hi havia cobraments històrics però no es troba factura/registre SIF fiable, iniciar conciliació de l'històric; **no duplicar la factura** ni tractar un cobrament bancari com una rectificativa.
7. Un reemborsament és un moviment `REFUND`. La necessitat d'una rectificativa és una **decisió fiscal separada** (UC-074, UC-027/072); una fracció fallida no genera automàticament rectificativa.
8. Els cobraments de grup es distribueixen entre les línies segons l'atribució econòmica reconciliada; `sum(payment_allocation)` i `sum(EXTERNAL_ALLOCATION)` han de quadrar amb l'import real del rebut, respectant el titular dels fons.
9. Els pagaments d'empresa/factura abans de pagar i els cobraments per transferència han d'utilitzar el mateix llibre mestre i la mateixa protecció contra duplicats.

## Implementació revisada a main el 11/10 i delta d'aquesta branca

| Peça | Estat real / acció |
| --- | --- |
| `web/ajax/enviarInscripcio.php` i `codi-drive/web-actual/ajax/enviarInscripcio.php` | **CORREGIT EN BRANCA**: no rebutgen AP+FRACCIONAT; es preserva control de preu servidor, elegibilitat i no acumulació promocional |
| `sif/tests/Integration/LegacyPrismaStudentEnrollmentAuthorityBoundaryTest.php` | **ACTUALITZAT EN BRANCA** amb contracte de l'alta |
| `CourseInstallmentFiscalControl` i `CourseInstallmentInvoicePolicy` | **NOU EN BRANCA**: classificació read-only. La segona política distingeix ISSUE_ADVANCE_INVOICE de ISSUE_INSTALLMENT_INVOICE sense imposar bloqueig per curs començat, subjecte a cobertura SIF i requisits legals. Encara no executa factures. |
| `RedsysCourseInstallmentPaymentService` | **NOU EN BRANCA, ENCARA NO CONNECTAT AL WORKER**: construeix un `CHARGE` validat pel parell intent-notificació Redsys, vinculat a factura ja emesa, amb idempotència per DS_ORDER i cobertura de matrícula exigida per PaymentRepository |
| `ManualInstallmentPaymentService`, `PaymentService`, `PaymentRepository` | **EXISTENTS**: API de fraccions manuals, control de saldo pendent i `payment_allocation`; cal E2E MySQL i concurrència |
| `CourseLegacyPaymentSyncService` | **EXISTENT**, projecta pagat/pendent des del SIF; verificar si els reintents i la reversió del cobrament produeixen un resultat idempotent |
| `JasomNovicePaymentGate` a `codi-drive/web-actual/inc` i `codi-drive/pay-prisma-cat-canvis-verifactu/inc` | **PENDENT**: encara rebutja AP+fraccionat abans del pagament; no retirar fins que el nou callback i l'emissió fiscal siguin E2E |
| `RedsysCoursePaymentIntentService` | **PENDENT**: bloqueja AP+fraccionat/reprès; cal contracte de múltiples ordres per matrícula amb saldo SIF autoritatiu |
| `PrismaStudentCourseCheckoutService` | **PENDENT**: operació de preu únic però `UUID_INTENT` singular; ha de permetre noves fraccions amb DS_ORDER diferents sense crear noves operacions comercials ni substituir l'intent històric |
| `CourseIntentSnapshotValidator` | **PENDENT**: compara el descompte total contra l'import de la fracció; ha de validar descompte contra `contract_total`, i rebut contra `payment.amount` |
| `LegacyCourseInvoicePayloadBuilder`, `RedsysInvoicePayloadBuilder`, `InvoiceService` | **BLOQUEJANT**: el primer pot utilitzar la fracció com a total de factura; el segon usa idempotència fiscal per DS_ORDER; el tercer exigeix idempotència del payload complet i no accepta un nou cobrament com si fos reemissió d'una factura. Cal separar emissió fiscal i cada rebut. |
| `RedsysCourseInvoiceService`, `RedsysCallbackWorker`, `CourseEnrollmentFundAllocationService` | **PARCIALMENT CORREGIT EN BRANCA**: l'allocator UC-014 ja admet cobrar una fracció sobre la línia d'una factura completa, amb test 60+90 sobre factura de 150 (NO EXECUTAT); el worker encara exigeix factura + pagament per job i falta orquestrar el segon rebut i la via fiscal d'avançaments. |
| `RedsysLegacySyncingProcessor` | **PENDENT**: sincronitzar cada fracció pel saldo del SIF, no marcar tota la inscripció com pagada abans d'hora |
| `UC-016` i `GroupPaymentAllocationPlanner` | **PARCIAL**: existeix planificador pur 80/120 però la distribució persistent i fons/grup encara no acreditada E2E |
| Packs, grups, factura manual, transferència, canvi curs, baixa, retorn i compensació | **PENDENT auditoria E2E de fraccions amb actors/rols i família fiscal** |

## Decisió transversal ratificada: cobraments, factures i estat acadèmic

La mateixa regla s'aplica a CURS, Alumne PrisMa, USOC, PACK, GRUP i factures manuals, amb comprovació específica de cobertura i titulars.

| Situació econòmica confirmada | Acció fiscal planificada |
| --- | --- |
| Rebut de 50 € i cap factura anterior que cobreixi l'import | Emetre factura de 50 €, no del preu contractual sencer |
| Rebut posterior de 40 € amb només factura anterior de 50 € | Emetre una factura nova de 40 € |
| Factura fiscal completa de 90 € ja emesa i vinculada | Registrar cobrament de 50 € o 40 € contra la mateixa factura, sense nova emissió |
| Finalització acadèmica amb 40 € impagats i sense obligació de facturar | No emetre cap factura automàtica pel fet de finalitzar; continuar venciment/morositat |
| Rebut després de començament o finalització | Comprovar cobertura i, si és import no facturat, planificar factura només per l'import rebut (si la política fiscal aplicable ho exigeix/ha aprovat); no impedir el cobrament per estat acadèmic |
| Devolució, compensació, canvi o baixa | Moviment econòmic independent; rectificació només si la seva causa fiscal ho exigeix |

**Alumne PrisMa:** la tarifa aprovada és una única obligació de 90 € (150 € bruts − 60 € de descompte). Les factures de 50 € i 40 € han de representar, respectivament, 83,33 € base − 33,33 € descompte i 66,67 € base − 26,67 € descompte. El total agregat ha de ser 150 € bruts, 60 € de descompte i 90 € nets. La nova classe CourseInstallmentDiscountAllocator distribueix en cèntims enters; s'integra a LegacyCourseInvoicePayloadBuilder quan el snapshot fixa contract_total i paid_before. CourseIntentSnapshotValidator comprova el descompte sobre el contracte sencer, no sobre la quota.

**USOC:** cal distingir l'import de l'alumne de l'import de l'entitat i les respectives obligacions i titulars, sense repetir el descompte de l'alumne en cada fracció. Mantindre els bloquejos de l'actual checkout USOC fins que aquesta distribució tingui E2E. No es tracta de prohibir fraccionament funcionalment.

**Exempció educativa:** quan s'emet una factura per cursos de PrisMa amb exempció confirmada, conservar la menció aplicable a art. 20.Uno.9 LIVA a més de la classificació fiscal i XML/QR. Segons RD 1619/2012 art. 2 i 3, certes operacions exemptes no comporten factura obligatòria per defecte a particulars, mentre que la factura és exigible en supòsits especials, com destinataris empresaris que actuen com a tals. L'obligació legal de facturar és independent de l'inici acadèmic.

**ATENCIÓ:** els planificadors i els tests purs NO constitueixen emissió fiscal efectiva; falta vincular-los al worker, a factura existent o al camí d'alta, a enrollment_fund_movement i a l'històric abans de qualsevol GO de la web.

## Ordre de treball mínim per activar la targeta pública AP fraccionada

1. Fixar política fiscal versionada per producte/moment: factura total ja emesa, factura d'avançaments, factura final i ajustaments. Validació fiscal/secretaria abans d'activar el flag.
2. Reorganitzar `PrismaStudentCourseCheckoutService` i `RedsysCoursePaymentIntentService` perquè un `IDPAG` admeti intents successius, cada un amb import ≤ pendent de pagaments confirmats en SIF.
3. Corregir el snapshot: `contract_total` + `discount` fixos, `payment.amount` variable. Cap nova factura fiscal automàtica per una segona fracció.
4. Wire del `RedsysCourseInstallmentPaymentService` a la notificació validada i al worker per factures existents; implementar per separat la via de factura d'avançament amb la seva regularització.
5. Adaptar l'assignació de fons `CourseEnrollmentFundAllocationService`, traçabilitat `fact_rels`, estats de pagament i projecció web/intranet.
6. Després de tests E2E MySQL+Redsys de reintents, concurrència, refunds i fiscalitat, retirar el guard AP del portal. Mai abans.
7. Proves de regressió: AP amb 2 fraccions, curs normal, 80+120 grup, pack, anticipi, factura manual, transferència, 409 per excés, DS_ORDER duplicat, import diferent mateix DS_ORDER, devolució parcial, canvi de curs ja facturat i cap doble factura.

## Criteri de GO

`paid_before + receipt = paid_after` i `0 <= paid_after <= contract_total` en cèntims, cada `UUID_PAYMENT` vinculat a prova bancària, `payment_allocation` quadrat, cap factura duplicada per fracció i cada factura/avançament fiscal amb XML/QR/registre AEAT segons obligació efectiva. No activar el pagament fraccionat AP en PAY fins a certificar-ho a `sif_dev` i `sif_pre`.

**Referències AEAT:** RD 1007/2023 (BOE-A-2023-24840), FAQ AEAT de registre de facturació d'alta i criteris de meritació d'IVA (avançaments vs ajornaments).
