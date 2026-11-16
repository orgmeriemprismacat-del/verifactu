# PAY-DEV · UC-014 · Segona fracció Redsys 837771993415 (16/11/2026)

## Evidència aportada per la responsable

Matrícula 125374, IDPAG 2000074:
- Primera ordre 437501748788, 10,00 EUR: Redsys VALIDATED/0000, worker PROCESSED, CHARGE 1509b412-bf9a-4c09-8b7b-93c5bea642a0 CONFIRMED, F1 A2026/2942 (2772e5bc-0bc4-42e1-8875-70dbab67a38d).
- Segona ordre 837771993415, 10,00 EUR: Redsys VALIDATED/0000, SIGNATURE_VALID=1, redsys_callback_queue.ID=23, INCIDENT al primer intent; cap UUID_PAYMENT, UUID_FACTURA ni moviment confirmat al SELECT aportat.
- LAST_ERROR del worker, truncat al navegador: "Historic course invoice has an inconsistent amount...". L'excepció completa de CommercialCourseInvoiceCoverageRepository és "Historic course invoice has an inconsistent amount or receiver".

No és una denegació Redsys; la fallada és a la liquidació del SIF. El cron normal exclou INCIDENT de la cua elegible i no el pot recuperar sense un procés de revisió autoritzat.

## Causa de codi i contracte funcional

La cobertura de factures F1 anteriors era comparada incondicionalment amb el NIF del receptor de la fracció NOVA, fins i tot quan la F1 anterior ja estava completament cobrada. Això confon la integritat del receptor de la factura passada amb el receptor destinatari del CHARGE actual.

DEC-FRAC-2026-10-11-01 estableix que una fracció nova no coberta pot generar F1 nova. DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01 exigeix un únic receptor per CHARGE, no un únic receptor immutable per tota la història d'un IDPAG. El pagament actual mai no pot imputar factures de receptors diferents. La qualificació fiscal d'un canvi real de receptor per una mateixa prestació continua PENDENT VALIDACIÓ FISCAL.

## Correcció candidata en DRAFT

1. ComercialCourseInvoiceCoverageRepository: cada F1 històrica conserva import positiu i NIF de la seva pròpia factura, sense forçar el NIF del nou cobrament. No es relaxen les cobertures, les relacions, les rectificatives ni el saldo.
2. CourseReceiptFiscalRecipientGuard: només si el CHARGE actual s'assigna a una factura anterior, valida el receptor des del registre ALTA original i el compara amb el receptor del pagament actual; NIF i IDOtro s'identifiquen amb el classificador UC-087.
3. CourseReceiptCoveragePlanner + RedsysCoursePaymentIntentService: verificació abans de preparar una nova ordre Redsys.
4. RedsysCourseSettlementHandler + CommercialCourseInvoiceCoverageRepository: revalidació en liquidació i sota la transacció fiscal.
5. Si el pagament és una fracció íntegrament no coberta i necessita F1 nova, cap F1 passada totalment cobrada no força el seu receptor. Continuen signatura, identificadors, idempotència, imports i origen dels fons.

Aquesta PR no demostra encara que la causa de la BD sigui precisament un NIF diferent: la mateixa excepció apareix si COVERED_AMOUNT <= 0. Cal diferenciar-les amb el SQL abans d'activar la correcció i no es poden alterar dades fiscals segellades.

## Diagnòstic read-only

A phpMyAdmin, seleccionar la BD sif_dev i executar:
sif/database/diagnostics/2026_11_16_uc014_second_fraction_incident_readonly.sql

Una primera fracció coherent ha de tenir cobertura positiva, import F1 i imputacions consistents, cobertura NIF igual al propi NIF de la F1 i al segon intent el receptor pot ser el mateix o diferent. Si la cobertura és zero o el NIF històric no coincideix amb la seva F1, cal conciliació manual, no bypass.

## Recuperació del cobrament ja autoritzat

La segona ordre 837771993415 és un cobrament bancari aprovat amb prova signada. NO iniciar un nou checkout, NO cobrar un altre cop, NO suprimir ni editar intents, notificacions, factures, cobertura ni moviments.

- Verificar fiscalment el destinatari real de la segona fracció i els SELECT de diagnòstic.
- Executar proves PHP, MySQL8, replays idempotents, factures completes/parcials i receptors igual/diferent; després, publicar a PAY-DEV els serveis SIF revisats. Fusionar una PR no actualitza Comvive via FTP.
- INCIDENT és terminal per al cron ordinari. Ni el cron ni process-redsys-callback-queue.php reclamen INCIDENT. Cal una recuperació explícitament autoritzada i auditada del MATEIX DS_ORDER, sense manipular redsys_callback_queue a cegues. No està implementada per aquesta PR.
- Després d'una recuperació validada, comprovar únic CHARGE, factures i payment_allocation, enrollment_fund_movement, redsys_callback_queue.PROCESSED i projecció WEB. La F1 original A2026/2942 es preserva immutable.
- Revisar separat qualsevol incidència AEAT de la primera F1. No corregir NIF d'una factura segellada amb un UPDATE de phpMyAdmin.

Estat: DOCUMENTAT i IMPLEMENTAT en branca; **11/11 casos PHP natius PASS en fixture aïllada** (vegeu evidència UC-014, catàleg països amb stub ES/FR/DE); sense verificació MySQL8/Comvive ni FTP. NO-GO PRE/PROD.
