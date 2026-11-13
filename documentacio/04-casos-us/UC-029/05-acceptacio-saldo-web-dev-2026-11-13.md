# UC029 / UC014 — Acceptació de saldo monetari WEB-DEV

**Data:** 13/11/2026. **Estat:** candidata DRAFT, sense desplegament ni proves MySQL8/HTTP a DEV.
**Decisió proposada:** DEC-UC029-WEB-CREDIT-PILOT-2026-11-13-01.
**Seguiment:** issues #1494 i #1619, PRs #1598, #1650, #1725.

## Migracions noves (no aplicades)

WEB: 2026_11_06_uc029_credit_identity_nonce.sql i 2026_11_13_uc029_browser_credit_ticket.sql.
SIF: 2026_11_06_000001_uc029_verified_credit_holder_binding.sql i 2026_11_13_000118_uc029_course_credit_handoff.sql.

Cap fila de titular VERIFIED es pot generar automàticament per DNI declarat. Cal un compte Moodle DEV real amb prova privada d'identitat i un crèdit monetari elegible, amb procedència econòmica acreditada. La fixture DEV_FIXTURE de 35 € és persistent però no acredita fons bancaris.

## Circuit preparat

- Moodle DEV autentica l'alumne, confirma sessió i emet una afirmació HMAC.
- WEB-DEV usa un estat anti-login-CSRF de la mateixa cookie Secure/HttpOnly i un ticket únic xifrat; el SIF valida la vinculació amb titular real.
- El lector privat retorna import monetari i promocional separats i no retorna DNI ni UUID al navegador.
- El **pilot intern d'operador** UC004-V2/UC069 emet F1 i COMPENSATION en una transacció SIF; el mateix COMMIT escriu el journal.
- Després del COMMIT, OrdinaryEnrollmentPaymentProjection actualitza WEB. Si falla, queda PENDING_WEB. L'endpoint HMAC i el worker reprenen la mateixa operació, sense nova F1, compensació o DS_ORDER.
- Redsys existent cobreix una factura original prèvia i només pot cobrar el pendent SIF/WEB conciliat, sempre després dels guards ordinaris.

## Verificació que cal fer al hosting

1. Preflight de les tres bases, taules InnoDB, migracions i permisos, secrets separats, host Moodle DEV verificat i connexions WEB→PAY.
2. Entrada Moodle→WEB correcta; caducitat de 90 s, segon navegador, replay ticket, sessió absent, vinculació revocada, dues sessions simultànies, altre curs i altre titular.
3. Curs amb import real congelat i crèdit monetari acreditat. Confirmació fiscal autoritzada per operador i compensació amb mateix ID_INSC/IDPAG. Consultar factura, credit_balance, payment_transaction, payment_allocation, enrollment_fund_movement i uc029_course_credit_handoff.
4. Provar que 35 € inicials, 20 € aplicats, 15 € disponibles i 70 € pendents d'un curs de 90 €. Provar 0 %, 100 %, saldo insuficient i reintents incerts.
5. Verificar la projecció WEB, Redsys TEST pel pendent, callback duplicat, PDF/QR i AEAT exclusivament de prova, sense SMTP real.
6. Acreditar SHA, tests PHP/Node, MySQL8 amb dues connexions, HTTP signat, navegador, logs privats i rollback abans de qualsevol GO.

## NO-GO explícit

El formulari públic actual **no pot consumir saldo**: CourseRegistrationPriceGuard i enviarInscripcio.php segueixen rebutjant aquest import. És necessari un contracte fiscal de consentiment del comprador i font de destinatari independent de l'operador d'Intranet. No reutilitzar mai un rol fiscal HMAC d'operador en el navegador. Un saldo visualitzat no és una autorització de pagament.

**Ruta FTP PAY-DEV plana:** sif/src a htdocs/src, sif/public a htdocs/public, sif/scripts a htdocs/scripts i secrets només a htdocs/private/config. No publicar ni activar fins a qualificar l'entorn.
