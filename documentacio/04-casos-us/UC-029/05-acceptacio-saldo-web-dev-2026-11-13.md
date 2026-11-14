# UC029 — Acceptació del saldo WEB sense Moodle

**Actualització:** 14/11/2026 · segons DEC-UC029-SENSE-MOODLE-EMAIL-OTP-2026-11-14-01.
**Estat:** candidat DRAFT / NO-GO. No hi ha encara una via de codi temporal connectada a aquest checkout; no es pot afirmar compra pública amb saldo.

## Circuit acordat

1. La inscripció WEB identifica el context de curs i matrícula sense requerir cap compte Moodle.
2. PAY/SIF resol **al servidor** qui està autoritzat a gestionar els pagaments i el dret a l'import disponible; no es pot exposar saldo basat en DNI o correu lliure del formulari.
3. Una persona que vol consultar saldo sol·licita codi temporal, enviat al contacte del pagador ja autoritzat; la petició queda lligada a l'autorització i a la inscripció/IDPAG, amb revocació, caducitat, usos i límits.
4. En cas de centre pagador, el contacte del centre rep l'accés i confirma les seves dades fiscals. No es requereix OTP de l'alumne per fer pagar el centre.
5. Validat el repte, SIF torna a comprovar titularitat, permisos, venciment, origen i import del saldo. L'OTP no és permís de gastar un crèdit aliè.
6. UC004/069 i UC029 generen F1 fiscal pel preu contractual, COMPENSATION real al ledger i handoff postcommit recuperable; Redsys TEST cobra només el pendent després de conciliació. Amb pendent 0 no genera una ordre de pagament.

## Canvis preparats en PR #1741

- SIF intern: Uc029AtomicCourseCreditInvoiceCommand, InvoiceBeforePaymentCommandService, api/credits/settle-new-course-invoice.php.
- Handoff/recovery: uc029_course_credit_handoff, Uc029CourseCreditHandoff, api/credits/reconcile-course-credit.php, script de recuperació.
- **Retirats** els prototips d'identitat i saldo Moodle i les dues migracions WEB corresponents, i restaurada la UI d'inscripció de main.
- Les barreres COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE de WEB continuen vigents.

## Pendent d'implementació real

- Dret d'accés i contacte pagador SIF (vegeu #1764), repte de correu temporal, cua notification_outbox i prova de recepció; aquests detalls no s'han d'inventar ni activar abans de qualificació.
- Autorització de disposició del crèdit i consentiment fiscal del comprador. La verificació per correu només acredita el canal.
- Proves MySQL8/HTTP/SMTP simulat, replays, duplicitats, renovació/revocació, pagador tercer, canvi de curs i E2E Redsys TEST.
- Cap PRE/PROD, SMTP real, AEAT o dades bancàries reals en una fixture DEV.

## Escenari de prova esperat

Curs 90,00 EUR, saldo reconegut 35,00 EUR, aplicació legítima 20,00 EUR: factura original 90,00 EUR, COMPENSATION 20,00 EUR, saldo restant 15,00 EUR, WEB PAGAMENT 20,00 EUR i Redsys TEST pendent 70,00 EUR. És **un criteri d'acceptació, no una prova executada**.
