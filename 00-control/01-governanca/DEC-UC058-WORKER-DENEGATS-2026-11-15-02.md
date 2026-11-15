# DEC-UC058-WORKER-DENEGATS-2026-11-15-02 — Un únic worker de pagaments denegats CURS/PACK/GRUP

**Data:** 15/11/2026
**Estat:** ACORDADA expressament per la responsable («un per als positius i un altre pels denegats», «el worker negatiu agrupa curs, pack i grup», «perfecte doncs fem això»).
**Substitueix:** `DEC-UC058-CORREU-IMMEDIAT-DENEGAT-2026-11-15-01` pel que fa al mecanisme postcallback. Es manté l'objectiu funcional d'avisar l'alumne/comprador i Resguard.
**Abast:** només les denegacions bancàries finals de CURS, PACK i GRUP. Ni REGAL ni errors de navegació/checkout ni estats incerts estan autoritzats per aquesta decisió.

## Contracte aprovat

1. `sif/public/api/redsys/callback.php` es manté **curt i independent d'SMTP**: valida MAC, conserva evidència del callback i registra el resultat. Ni envia correus ni depèn de `fastcgi_finish_request`.
2. Una sola tasca privada Comvive `sif/scripts/comvive-postpayment-denied-mail.php` s'executarà periòdicament (cadència proposada: cada minut, pendent de configuració del hosting).
3. El seu planificador llegeix exclusivament `redsys_payment_intent`, `redsys_notifications` i el journal `redsys_signed_callback_evidence`: `ERROR` signat, `CAPTURED`, `DS_ORDER` exacte, idpag/titular/import/terminal coherents, codi bancari de rebuig final explícit i **absència de CHARGE/fiscal link/queue**. No confon `9998/9999`, `8210/8220`, errors tècnics o un `REVIEW` amb un pagament denegat.
4. El planificador crea tres files per cada `DS_ORDER` amb claus idempotents i hashes de destinataris, en una transacció SIF independent i sense factura ni cobrament. El worker consumeix només els nou codis de plantilla CURS/PACK/GRUP, mai les plantilles positives.
5. Tres destinataris per tipus, com a `original/web/realitzaPagament{,Pack,Grup}Automatic.php`:
   - CURS: contacte `inscription.CORREU` congelat, Gestió, Resguard.
   - PACK: únic contacte comercial congelat dels `items[].inscription.CORREU` i mateix `IDPAG`, Gestió, Resguard. Múltiples correus divergents = revisió, no enviament arbitrari.
   - GRUP: `responsible.CORREU` congelat del responsable de grup, **no** un membre ni el receptor fiscal per inferència, Gestió, Resguard. Exigir `confirmed_group_scope` íntegre i mateix IDPAG.
6. `resguard.gestio@formacio.prisma.cat` és la bústia de custòdia única dels avisos de denegació. Els correus es registren per destinatari. `SENDING` ambigu mai es reenvia automàticament. `SENT` és ACK SMTP, no prova de recepció final.
7. DEV només permet destinataris redirigits a `SIF_DEV_SMTP_TEST_RECIPIENT`, amb dos opt-ins independents `SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_DEV_ENABLED` i `SIF_PAYMENT_DENIED_NOTICE_SMTP_DEV_ENABLED`, gate genèric SMTP i data de tall `SIF_COURSE_LEGACY_NOTICES_START_AT` acordada abans d'activar. No s'envia correu extern a un alumne a DEV.
8. Els correus positius de CURS i els rebuts de PACK/GRUP mantenen els workers, plantilles, PDF/AEAT i controls vigents. Es desactiva l'enviament de denegats del worker legacy de CURS; les claus idempotents de CURS es mantenen **idèntiques** per no repetir avisos preexistents.
9. Els correus antics de prova/depuració enviats a adreces personals o amb dades fiscals no es repliquen; tampoc URL de reintent/IBAN antics, no validats en el checkout actual. El missatge manté identificació del curs/pack/grup, import, comanda, resultat i contacte de suport.

## Addenda de presentació — 16/11/2026

La responsable ha requerit mantenir la plantilla de correu denegat original (en comptes del text resumit creat durant la separació del worker), la firma corporativa de sempre i la capçalera de redirecció «Prova DEV · destinatari original previst: …» sense «· comprador» a l'assumpte. La decisió operativa del worker separat continua vigent i es complementa amb [DEC-UC058-CORREU-DENEGAT-PARITAT-ORIGINAL-2026-11-16-01](DEC-UC058-CORREU-DENEGAT-PARITAT-ORIGINAL-2026-11-16-01.md). El footer de correu s'ha de reaprofitar de l'únic `OriginalPaymentMailTemplate`, no duplicar-ne l'HTML.

## Alternatives descartades

- SMTP directe dins del callback: bloqueja Redsys i dificulta diferenciar errors bancaris dels problemes de transport.
- SMTP amb `fastcgi_finish_request` després de l'ACK: segueix acoblat al procés PHP-FPM, consumeix workers HTTP, és difícil de monitorar i obliga de totes maneres a un cron de recuperació. **SUPERAT PER aquest worker**.
- Un worker per CURS, un per PACK i un per GRUP: multiplica cron, configuració i observabilitat sense necessitat; els nou codis d'outbox continuen separats.
- Copiar literalment el codi original o tornar a escriure `inscripcions.pag_observacions` dins del callback: no compatible amb custòdia SIF i operacions econòmiques idempotents.

## Correus addicionals detectats en la comparació original

El codi original envia, **en pagament positiu**, Gestió + comprador + Resguard en CURS/PACK/GRUP; CURS també Suport; quan es liquida una matrícula morosa, Secretaria. La cobertura actual del nou worker negatiu no ha de reparar aquest subflux positiu.

**Auditoria complementària pendent**: comparar l'avís de Gestió de PACK/GRUP i el de Secretaria per morositat liquidada amb els productors positius actuals. No crear un segon correu de confirmació al comprador ni una còpia de PDF al contacte acadèmic quan la factura fiscal té destinatari diferent. Registre com a bretxa en `documentacio/04-casos-us/UC-058/2026-11-15-auditoria-correus-pagament-denegat.md`.

## Estat i proves

**ACORDAT / DOCUMENTAT / IMPLEMENTAT EN BRANCA PR #1801.** Proves sintètiques i PHP pendents d'execució real contra el checkout integrat; MySQL8, redsYs TEST, cron Comvive i SMTP QA no provats. **No fusionat a main, no desplegat, flags OFF**. El contracte de deu/primer ordre està lligat als arxius `RedsysDeniedPaymentNotice{Policy,Evidence,Planner,Composer}.php`, `comvive-postpayment-denied-mail.php`, `PrivatePaymentNotificationWorker.php` i als tests `run-uc058-denied-*.php`. No s'aprova PRE/PROD ni envia correu de prova real en aquesta PR.
