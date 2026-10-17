# UC-002 / UC-023 — Confirmació explícita de fraccions manuals, sense segon sistema de correus

**Data:** 17/10/2026. **Propietària del canal / avís:** PR #903. **Propietària del cobrament de fraccions i del ledger:** PR #929. Totes dues continuen en branca i no s'han fusionat a `main`. La PR #1022 conté els diagnòstics SQL de només lectura. Aquest canvi **no autoritza cap activació**, email, FTP, migració o merge.

## Regla aplicable

DEC-FRAC-2026-10-11-01/05: una fracció realment confirmada sobre una factura fiscal existent s'assigna al cobrament SIF immutable, a la factura i a un únic lot de matrícula. No crea una nova F1. La confirmació per correu és **un pas posterior i opcional**; mai constitueix prova del pagament complet de l'obligació. No confondre amb el correu de Redsys `COURSE_PAYMENT_CONFIRMED` ni amb el missatge d'observacions/fraccionament del modal antic.

**SUPERADA PER aquesta continuació en #903** la manca de preparació d'una confirmació tipificada per al rebut `INSTALLMENT_PAYMENT`. No supera el 503 de l'entrada, ni l'execució de l'entorn, ni l'absència d'un flux automàtic de correus de fraccions. La tipificació no altera les decisions fiscals pendents, ni el codi de #929.

## Implementació, consumidor i seguretat

1. `intranet/js/alumnes-pagaments.js` mostra la preparació d'avís de fracció només per un `CHARGE CONFIRMED` amb origen `INTRANET`, mètode `MANUAL/TRANSFERENCIA` i `INSTALLMENT_PAYMENT`; cap botó de notificació per a REFUND, Redsys o rols de consulta. `intranet/ajax/alumnes/enviarRebutManual.php` conserva **503 incondicional** abans de les dependències; el cos preparat només accepta la parella UUID_PAYMENT/UUID_FACTURA, mateixa sessió/ACL/CSRF, relectura íntegra i una petició interna signada que no té import, email ni cap instrucció de CHARGE.
2. `sif/public/api/payments/manual-notice.php` conserva **503 incondicional**. La part que s'executaria després del cutover autentica HMAC, nonce, rol, entorn i parella de bases de dades. No registra pagament, no inventa DS_ORDER i només encola. El mateix endpoint i `ManualCourseReceiptNoticeService` gestionen els dos tipus de rebut: **un únic outbox**, no dos writers.
3. `ManualCourseReceiptNoticeService::sourcePlan` llegeix `payment_transaction`, la **única** `payment_allocation`, el **únic** lot `enrollment_fund_movement`, factura, totes les línies, `fact_rels` (amb `RELATION_TYPE=ORIGIN`) i l'única matrícula WEB. Exigeix concordança exacta de UUID, import, `ID_INSC_DESTI`, referència externa i origen SIF. Per a fracció rebutja també `factura_rectificacio` vinculada, sèrie fiscal no ordinària i rebut sense clau immutable `INTRANET|PAGAMENT|COMMAND:<UUIDv4>` o `MANUAL|FRACCIO|EVENT:<id>`. No admet la clau històrica amb matrícula/data/import/usuari com a evidència suficient.
4. Les factures amb descomptes separats es poden llegir només si tenen **una línia positiva INSCRIPCIO** de la matrícula i línies negatives sense origen fiscal que coincideixen exactament amb `DESC_IMPORT`. La suma signada de totes les línies ha de ser idèntica al `factura.TOTAL`; qualsevol relació que no sigui `ORIGIN` o línia aliena, import no reconciliat o falta d'àncora implica 409 sense encolar.
5. `ManualCourseReceiptNoticePlan` genera `template_code=MANUAL_INSTALLMENT_RECEIPT`, versió `v1`, `confirmation_scope=INSTALLMENT_RECEIPT_ONLY`, i clau `NOTIFY|MANUAL_INSTALLMENT_RECEIPT|PAYMENT:<UUID_PAYMENT>`; el rebut ordinari conserva `MANUAL_COURSE_RECEIPT` i la seva pròpia clau. Es conserva el hash SHA-256 de correu i referència, mai email/banc en clar a l'outbox.
6. `ManualCourseReceiptMailComposer` torna a llegir el rebut i la matrícula i rebutja qualsevol alteració del tipus, import, destinatari, referència o snapshot; diferencia l'assumpte i el text de la fracció. `ManualCourseReceiptDeliveryWorker` comparteix el claim exclusiu/una única temptativa: `SENT/SENDING/FAILED/CANCELLED` no es reenviaran automàticament; timeout SMTP és ambigu i requereix revisió. Cap PDF/QR s'adjunta ni es genera.
7. Encolar la notificació de fracció exigeix, a més de les barreres generals, el **nou opt-in privat** `SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED=1`; l'SMTP de fraccions requereix addicionalment `SIF_UC023_MANUAL_INSTALLMENT_SMTP_ENABLED=1` i els dos opt-ins UC002 ordinaris, a més de `SIF_ENV=development` i la destinació QA del transport. **Tots romanen desactivats i les barreres 503 impedeixen l'ús HTTP.** El CLI continua inspecció per defecte i no envia emails en aquest lot.

## Proves i límits

Afegides regressions a `sif/tests/run-uc002-manual-notice-offline.php`: tipus i clau separats, identitat immutable, lots/matrícula/imports, rectificativa/cancel·lació, factura de descompte explícit vs desconegut, cua denegada sense autorització, composer + worker dry-run i desajust del template de l'outbox. `intranet/tests/uc002-read-integrity-ui.test.cjs` prova el botó diferenciat i la denegació per rol/estat. Aquestes regressions **s'han publicat, però l'execució d'aquesta suite no està acreditada** en aquest canvi. Les proves locals anteriors de #903 no validen retroactivament les noves línies.

**PASS estàtic:** lectura dels contracts, absència de nous writers de diner, barreres 503 intactes, preservació dels dos templates i separació de claus d'idempotència. **NO EXECUTAT:** runner PHP complet de la branca, MySQL 8 de dues sessions, navegador/DOM real, HMAC HTTP darrere 503, SMTP/QA, actualització de flags, migracions o PRE/PROD. Els jobs Actions que no contenen passos no són proves executades.

**Pendents exclusius dels altres fronts:** #929 ha d'integrar el cobrament manual i el writer de lots; #702 resol variants compartides i recàrrecs després del lifecycle, #969 conserva Redsys CURS, #946 projecció WEB; el modal legacy de save/send d'observacions no queda substituït. **UC-023 encara no es declara implementada globalment en main.**

## Recuperació de rebut històric amb fons en revisió

El consumidor `intranet/js/alumnes-pagaments.js` de la mateixa #903 preserva el reconeixement d'un UUID_PAYMENT ja confirmat i interpreta `fund_attribution_status=REVIEW_REQUIRED` com a **avís independent d'atribució de matrícula pendent**. No proposa un nou cobrament, no esborra la clau ni considera `idempotency_reused=true` una validació del lot. El text de la interfície recorda explícitament que no s'ha de tornar a registrar el CHARGE.

La preparació de notificació `MANUAL_INSTALLMENT_RECEIPT` exigeix de nou el lot únic verificat, la relació `fact_rels.RELATION_TYPE=ORIGIN` i la factura no rectificada; els replays històrics amb manca de lot no poden obrir una cua d'email encara que tinguin un UUID_PAYMENT confirmat.

**Actualització de proves:** comprovació local de quatre blobs PHP exactes, `20 + 15 + 9 + 12 = 56 PASS, 0 FAIL`; 4 lints PHP PASS; el contracte UI `REVIEW_REQUIRED` té regressió estàtica versionada però el runner JS complet d'aquesta continuació encara NO EXECUTAT. Tots els gates HTTP/SMTP continuen desactivats.
