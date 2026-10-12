# UC-014 — connexió del checkout canònic PAY amb intencions SIF (12/10/2026)

**Decisió DEC-UC014-PAY-INTENT-2026-10-12: ACORDADA.** Mandat de la responsable el 12/10/2026: la pàgina canònica de PAY ha de deixar de preparar noves ordres Redsys legacy quan s'activa el tall, crear o recuperar la intenció via `/api/redsys/course-intent.php`, conservar el mateix `DS_ORDER` als reintents compatibles i fer servir el callback SIF.

**Lliurament:** DOCUMENTAT i IMPLEMENTAT a la branca d'integració. Proves automatitzades afegides, però **no executades/validades sobre MySQL** en aquesta tasca. No desplegat i no autoritzat per producció.

## Contracte aprovat

- `SIF_REDSYS_COURSE_CUTOVER_ENABLED=0` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0`: roman el checkout legacy per no interrompre pagaments existents; no és una aprovació de producció.
- `1/0`: drenatge, **503 abans de crear una nova intenció o ordre**. `0/1`: configuració inconsistent, **503**.
- `1/1`: PAY valida token HMAC curt, IDPAG, ID d'inscripció i autorització de pagament recalculada a BD (no confia en preus, imports o cursos del navegador); fa POST intern HMAC al SIF; usa únicament el `DS_ORDER` i l'import validats de la resposta; `DS_MERCHANT_MERCHANTURL` és el callback natiu `/api/redsys/callback.php` del **mateix entorn**.
- La pàgina genera el formulari Redsys només després de persistir/reutilitzar la intenció. Una segona petició per la mateixa inscripció i fracció **reutilitza l'intent pendent, dins el termini vigent, amb el mateix import, IDPAG, terminal i origen**. El SIF serialitza la creació amb `GET_LOCK` per ID d'inscripció i compara la instantània fiscal/comercial amb els validadors ja existents.
- Intencions expirades, fallides, en `REVIEW` o amb resultat bancari pendent de conciliar **no poden reactivar-se ni provocar una factura automàtica addicional**. Es necessita conciliació o decisió operativa expressa; no obrir una ordre nova a cegues.
- La caducitat del nou intent canònic és de 1.800 segons per defecte, configurable amb `SIF_REDSYS_COURSE_INTENT_TTL_SECONDS` (300..86.400), comparada en UTC.
- El retorn HTML Redsys **no és confirmació econòmica**. Els URL OK/KO no transporten IDPAG ni DS_ORDER en query. La notificació signada arriba al callback SIF, entra a la cua i el worker la concilia. No redirigir callbacks d'ordres legacy al SIF.
- S'ha preservat el comportament de fraccionament de **PR #655**: cada cobrament nou no cobert genera la seva factura i un cobrament d'una factura ja emesa s'imputa a aquella factura; el SIF decideix classificacions, pagadors i assignacions. L'import del navegador mai no autoritza emissió.
- **#227**: s'han recuperat de manera selectiva la validació del token, l'autoritat de la BD, la configuració d'hosts i la idea de bloqueig/reintent; s'han revisat respecte al `main` actual. **#211**: mantenir el callback i el worker actuals, sense transplantar en bloc una branca de worker antiga. **#655**: no substituir cap processador de factures, cobrament ni liquidació.

## Components

- `web/PagamentCursAutomatic.php`: token de traspàs en fase de tall.
- `web/pagina_efectuar_pagament_automatic.php`: gate, client SIF i preparació del formulari Redsys.
- `web/SifRedsysCourseIntentClient.php`, `web/inc/JasomNovicePaymentGate.php`: dependències del checkout privat.
- `sif/public/api/redsys/course-intent.php`: nova crida `createForPayCheckout`.
- `sif/src/Service/RedsysCoursePaymentIntentService.php`: exclusió mútua per inscripció, caducitat i reintent compatible, delegant la validació funcional al servei existent.
- `sif/config/sif.php` i manifest/preflight PAY: TTL i dependències del desplegament privat.

## Criteris de verificació i GO/NO-GO

1. `php sif/tests/run-uc014-tests.php` amb MySQL 8 de proves: idempotència de 2 reintents, canvi d'import, estat REVIEW/caducat, terminal i retorn.
2. `php sif/tests/run-pay-domain-tests.php`, `node web/tests/pay_domain_release_test.cjs` i proves d'Apache/PAY d'entorn: comprovar les dues fases de flags, origen, ruta i contingut dels POST.
3. Dos clients MySQL simultanis sobre una mateixa inscripció: **una sola** intenció, un sol `DS_ORDER`; no crear segona factura.
4. Redsys sandbox: callback signat acceptat/repetit, callback tardà en REVIEW, comprovació de cua, worker i `UUID_PAYMENT`, i absència de callback cap a legacy per les ordres SIF.
5. Curs normal, fraccions successives, Alumne PrisMa validat, USOC afiliació i USOC finançament personalitzat: comparar imports, factures i assignacions amb el contracte de #655.
6. Confirmar `SIF_ENV`, `REDSYS_GATEWAY_URL`, `SIF_REDSYS_EXPECTED_GATEWAY_HOST`, `SIF_REDSYS_EXPECTED_PAY_HOST`, `SIF_REDSYS_CALLBACK_URL`, credencials del client intern i clau de token en secret privat per a cada entorn. Primer PAY-DEV/PAY-PRE, després decidir un GO de producció.

**Bloqueig extern:** les GitHub Actions que no creen passos d'execució no acrediten PASS; aquest document no afirma que s'hagin superat les suites ni que s'hagi desplegat.
