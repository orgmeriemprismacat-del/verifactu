# FAC-028 / UC012 — control de morosos transitori (21/12/2026)

Base immutable: main @ 5db10a512eba430ceeaaecd2ebfaa75c943cd223. No s'activa cap flag ni s'elimina cap barrera 503. DRAFT, NO-GO operatiu.

## Procedència i traçabilitat
- Original Intranet.php: consultes cnsAlumnClaimEntMoros, cnsAlumnClaimAlumnNoCertMoros, cnsAlumnClaimAlumnCertMoros, cnsEntMoros; mètodes 35903–37410. El criteri de les tres casuístiques és l'estat M i A_PAGAR-PAGAMENT > 0. Entitat té precedència sobre certificat; grup sense entitat es classifica pel certificat com l'original, però el pagador és el responsable de grup, no necessàriament l'alumne.
- codi-drive/intranet-actual/facturacio-control-morosos.php i JS, tres writers upd*ClaimPayDefaulter.php i registerClaimPaymentSif.php: no es promou el writer anterior (actualitzava data abans de SMTP; autorització per referer al cobrament); s'utilitza el guard vigent de #322, el cicle integrat #821 i les garanties de rebut/replay #393.
- Registre de decisions 14/06/2026, 11/10/2026 i DEC-FRAC-2026-10-11-01..06: deute reclamable no equival a factura; no crear factura només per morositat. Reutilitzar UC024 per ingressos realment coberts per factura prèvia. Cap canvi de regla fiscal ni decisió comercial nova.
- Inventari FAC-028 #1575. No s'altera FAC-025/026/027, UC072 ni Template.php.

## Implementació i límits
| Àmbit | Adaptació |
|---|---|
| Pantalla | Ruta /facturacio/morosos/, shell INTRA DEV, tres llistes independents, cerca, ordenació, paginació, sumari d'entitat, observacions, total/pagat/pendent WEB i certificat. La data següent WEB és orientativa de 30 dies; SIF decideix utilitzant la seva data aplicada més recent i la política configurada. |
| ACL | Gateway públic explícit i controlador privat. Bootstrap de sessió, caducitat, URL exacta apartats, READ + WRITE per mutar, RBAC normalitzat si configurat, mateix origen, POST i CSRF uc012_debt_claim. No clau de ruta provinent del navegador ni rol fiscal nou. |
| Identitat | DNI/inscripció, entitat i responsable vigent o responsable de grup; contacte històric es mostra com a tal, no acredita mandat ni autoritza correu. SIF rellegeix inscripció/curs, import exacte en cèntims i cas; per CURS-entitat exigeix assignació DEBT/contacte concordants; no resol pagador de grup/pack per inferència. |
| Reclamació | Preview signada i confirmació amb empremta de l'estat. DEFAULTER usa DebtClaimPolicy, estat M i saldo positiu; veto pròrroga si no es pot acreditar LEGACY_NONE. Lectura WEB sota lock d'inscripció i ordre de locks OTP/CURS de #2219; REQUESTED + outbox via DebtClaimLifecycleService, clau lògica per font i darrer avís efectiu, sense enviament ni modificació de data/observacions WEB. Cas o notificació pendent, discrepància o font compartida -> revisió. No es pot completar la notificació DEFAULTER des del writer genèric fins connectar el lliurador autoritzat. |
| Cobrament | UC024 /api/claim-payments/register.php existent amb referència BANK_REFERENCE i transferència efectiva, ID i cas derivats del servidor, factura única i saldo comercial/fiscal coincident. La nova comprovació de DEFAULTER és posterior a la comprovació de replay existent i abans d'un nou moviment. SIF registra i resolAfterPayment; la projecció WEB existent manté M si parcial i torna M a 1 si saldo contractual zero. No escriure certificat, no emetre factura, no repetir un resultat ambigu. La UI requereix SIF_CLAIM_PAYMENT_UI_ENABLED existent; amb saldo no facturat/compartit derivar al circuit corresponent, no assignar una factura arbitrària. |
| Comunicacions | #2219 és oberta (head 80e183ce63a7) i el seu lliurador FIRST/COURSE_END no cobreix DEFAULTER. Es coordina el mateix outbox/cas/event/template code i identitat #224. No afegir SMTP ni marcar APPLIED/SENT. Mantenir les tres plantilles original a Template.php/templates/facturacio/control-morosos. La composició conjunta #2219 ha de preservar els dos handlers nous i el bloqueig de lliurament genèric, sense restaurar el writer legacy. |

## Pendents explícits / no-go
- Lliurament DEFAULTER, incloent destinatari efectiu, plantilla diferenciada amb/sense certificat/entitat, enllaç PAY autoritzat, còpia de gestió, relectura i projecció WEB posterior a confirmació. #2219 no demostra paritat de morosos; cap enviament real.
- Grup/PACK i empreses amb assignació no acreditada: llistat i identificació, acció bloquejada per no assumir mandat ni aplicar una factura compartida a una sola inscripció. Cal composició amb l'assignador de pagaments compartits i definir lliurament per pagador/scope. Deute parcial no facturat no es pot registrar per UC024: usar circuit fiscal corresponent i conciliar el cas després.
- Pròrrogues/excepcions UC096: no crear registre paral·lel ni suposar inexistència. Mantenir BLOCK fins evidència explícita de LEGACY_NONE o integració autoritativa.
- Si l'ingrés es confirma però WEB/SIF no coincideix, revisar rebut original i reconciliació, no crear un segon cobrament; la pantalla no reconcilia automàticament casos ja desapareguts del llistat.
- Els dos endpoints SIF conserven 503 incondicional del main; manca cutover autoritzat i validació HTTP/MySQL DEV amb permisos reals, flags, pressupòsits de locks, identitat, pagament parcial/total, concurrrència i composició privada. No migracions, deploy ni merge.

## Proves
Node: node --check intranet/public/js/facturacio-control-morosos.js; node intranet/tests/uc012-defaulter-contract.cjs — PASS (contracte estàtic, sense PHP, BD ni SMTP).
Afegit test PHP pur test-uc012-defaulter-pure.php (classificació, saldo parcial i dates/pròrrogues). Pendent d'execució: entorn sense PHP CLI. No afirmar QA ni desplegament.
