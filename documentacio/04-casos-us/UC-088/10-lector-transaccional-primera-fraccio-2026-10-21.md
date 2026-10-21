# UC-088 — Lector SIF bloquejat per al primer pagament d'un receptor (21/10/2026)

**Decisió vigent**: [DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01](../../../00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md), integrada a `main`. Diverses compres poden mantenir el mateix `IDPAG`, però cada cobrament real ha de quedar limitat al receptor fiscal confirmat en aquell pas de pagament.

**Estat**: IMPLEMENTAT EN BRANCA #1099 el lector bloquejat només per a **primera fracció sense cap F1, CHARGE ni intent anteriors**; proves PDO simulades versionades, **encara no executades en aquest tall**, cap connexió WEB/PAY→REDSYS→SIF o desplegament d'aquesta nova ruta. **UC-088 global PARCIAL/NO-GO**.

## Codi concret

- `sif/src/Repository/SharedPaymentFirstUnbilledScopeRepository.php`: `planLocked(PDO, UUID_OPERATION, IDPAG, recipient_key, amount, selectedInscriptionIds)`. Només s'admet una connexió SIF **dins d'una transacció activa**. Es bloqueja l'operació completa, les línies comercials i les seves parts fiscals (`LEFT JOIN commercial_operation_party`; si falta una part, no s'omet), i tots els registres de cobertura/intent consultats. Per línia exigeix identificador comercial de matrícula congelat, NIF fiscal canònic, `PARTY_ROLE=BILLING_RECIPIENT`, import exacte i suma completa igual al contracte. Mai dedueix destinatari de `PAYER`, alumne o titular de targeta.
- Abans de proposar el primer pagament, denega qualsevol `operation_line_invoice_link`, factura directa d'inscripció, `fact_rels` d'inscripció/PACK, `payment_transaction` o `redsys_payment_intent` anterior d'aquell `IDPAG`. Un històric sense link no s'interpreta com a absència de factura; **no es crea cap rebut nou per sobre d'històrics no conciliats**.
- El resultat és un **pla pur i sense efectes** produït per `SharedPaymentFiscalRecipientScopePolicy::plan`: receptor únic, inscripcions seleccionades, import exacte, assignacions deterministes per línia, saldo pendent, i etiquetes `FIRST_UNBILLED_SIF_LOCKED` / `UUID_OPERATION`. Cap número fiscal, `DS_ORDER`, `UUID_PAYMENT` o mutació BD s'origina en aquesta classe.
- `sif/tests/run-uc088-first-unbilled-locked-scope-fakepdo.php`: PDO sintètic que rebutja qualsevol SQL no-SELECT o sense `FOR UPDATE`, dues matrícules A/B i una tercera A, import 100/100/50 €, línies correctes i combinades 100+20 €, errors per receptors mixtos, part fiscal absent, contracte discordant, factures anteriors i intents/cobraments previs. Només comprova **l'absència d'escriptures observables al PDO fals**, no concurrència real ni integritat d'una BD física.
- Workflow `.github/workflows/uc088-single-recipient-payment-fraction-no-db.yml` actualitzat per lint i aquest runner. Fitxer registrat al manifest PAY/SIF `sif/config/pay-domain-deployment.json`, que és superconjunt de `main` (incloent retorn PACK read-only actual).
  
## Diferència respecte de #856

La [PR #856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) ja desenvolupa `PackRecipientPaymentSlicePlanner`: pla **pur** de fraccions per receptor a partir de files completes amb `coverage_status=LOCKED_RECONCILED`. No importar ni duplicar-lo en #1099 sense revisió d'ownership: el lector nou no és un substitut d'aquesta política ni d'un connector bancari. En aquest tall només admet `FIRST_UNBILLED_SIF_LOCKED`; no es promociona falsament a `LOCKED_RECONCILED` per a fraccions amb històrics.

## Mancances funcionals reals, en ordre d'integració

1. **Estadiat per inscripció**: el `PackPaymentCommercialStager` actual escriu un únic `PAYER` per al total de l'operació. Cal generar i congelar parts `BILLING_RECIPIENT` verificades per cada inscripció, sense atribuir-les al pagador de targeta ni manipular històrics. La confirmació de la pantalla només és autoritativa després d'autenticació i contrast amb dades SIF.
2. **Segona fracció i posteriors**: reemplaçar el límit `FIRST_UNBILLED` amb conciliació fiscal i bancària completa sota locks, incloent factures anteriors, `payment_allocation`, `enrollment_fund_movement`, `shared_receipt_fund_ownership`, rectificacions/devolucions i saldo de cadascuna de les inscripcions seleccionades. Fins llavors, s'ha de denegar en lloc d'acceptar `IDPAG` amb evidència prèvia.
3. **Intents i liquidació**: crear una intenció Redsys signada **per fracció/receptor**, amb el mateix `IDPAG` però `DS_ORDER` i `UUID_PAYMENT` propis, locks i replay. Emetre només F1 legalment justificada i aplicar lots/assignacions a les línies seleccionades, mai a les d'un altre receptor. Rollback abans de COMMIT, recuperació postcommit immutable i notificacions sense re-cobrar.
4. **Verificació real**: runner nou PHP sobre checkout complet, MySQL 8 amb dues connexions, callbacks Redsys, competència entre fraccions, factures PDF/QR, AEAT i SMTP, i revisió fiscal de qui és destinatari legal quan paga un tercer.

**No s'ha fet** cap merge de #1099 cap a main, ni DDL, FTP, flags, pagaments reals o publicació d'entorns. El codi d'aquest lot és **delimitat, segur i no operatiu**, no la UC-088 acabada.
