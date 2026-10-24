# UC-049 · Reconciliació de main i fronteres de destinataris (24/10/2026)

> **ADDENDA D'INTEGRACIÓ, 24/10/2026 (últim tall d'aquesta sessió).** Els 34 fitxers propis de la PR #1188 s'han tornat a reconciliar sobre `main@175bb506144a2b13223f310a83e5a79e8eb4536f`, commit `8e861a565ed83cfd65fed3c2d036d16c3c1ec722`, sense paths en col·lisió. El HEAD previ `e94cf9d65b719658aed2838a77a286763d8432ce` és a `archive/uc049-before-final-main-rebase-20261024-e94cf9d6`. S'han contrastat les dependències canòniques (InvoiceReadRepository, FiscalDocumentAccessRepository, InternalApiAuthenticator, InternalInvoiceScopeResolver, PrivateDocumentStore, InvoiceDocumentSnapshotRepository, NotificationMailComposer, NotificationOutboxDeliveryService, manifest i configuració): **els seus blobs no han canviat entre el primer i l'últim main revisats**. Les xifres de divergència i la primera base `0393b9b` de la resta d'aquest document són evidència **històrica SUPERADA PER aquest tall**, no l'estat actual de la PR. Rebase **no equival a merge, test funcional ni GO**.

> **DRAFT/NO-GO.** Complement vigent dels dossiers 01–07; conserva l'històric. Aquest document recull el tall després d'actualitzar la mateixa PR #1188; no és merge a main ni certificació de cap enviament.

## 1. Reconciliació real de la branca

- `main@0393b9b277791c08b3c16e25749151492b6e775a` revisat a GitHub.
- `#1188` HEAD antic `fe4565c19e74f5a080e1fb37b760c840ddcf611d`. Es va preservar el contingut i història a `archive/uc049-before-main-rebase-20261024-fe4565c19`.
- Revisats **31 paths de la UC-049**: cap col·lisió amb cap path existent de main, tots blobs de fitxer normals. Es va reconstruir el mateix lot selectiu sobre la nova base sense modificar els 31 continguts, excepte els canvis posteriors explícits en el contracte de prova.
- Commit de rebase `689128c2287a38da1d4da1b3697221b2fe4ebfd0`, comparació feta al moment: **1 ahead / 0 behind**, PR encara OPEN/DRAFT. No es va fer merge a main, ni merge commit; la continuació de la PR és un rebase amb còpia de seguretat.
- No s'ha copiat `original/` ni `codi-drive/`, ni restaurat `mail()`, ni modificat `NotificationMailComposer`, `PrivatePaymentNotificationWorker`, `NotificationOutboxDeliveryService` o `pay-domain-deployment.json`.

## 2. Regles originals contrastades: no demanar decisions existents

| Recorregut | Font ORIGINAL amb SHA | Regla original que cal preservar | SIF/estat |
| --- | --- | --- | --- |
| Compra CURS | `original/web/realitzaPagamentAutomatic.php@16400aaf2cd450391629a27af55cbbd1011a5bed` | Confirmació a contacte de la inscripció/comprador i còpia operativa interna | `CoursePaymentNotificationService`, productor/consumidor específic; UC-058 i proves pendents |
| Compra PACK | `original/web/realitzaPagamentPackAutomatic.php@2663169e20954190f312b441aa7fcd6c60ad1d5f` | Rebut al correu de la inscripció i avisos de gestió | `PackPaymentNotificationService`, compositor compartit; **atenció al dret de PDF** |
| Compra GRUP | `original/web/realitzaPagamentGrupAutomatic.php@4e78c6f7f1b495d5b6e27c968e5057363fbe8a74` | Confirmació al responsable `$emailResp`, no a tots els alumnes | `GroupPaymentNotificationService`, guard PDF #1017 |
| Reclamacions | `original/intranet/Template.php@d808303992d2ce84977463ed4575b82623406f88` i AJAX `updEntityClaimPayDefaulter.php@2853903fa45c572cff66a5fc7fbe8b609731efe8` | Plantilles diferenciades alumne/tutor/responsable d'entitat; productor específic | UC-012 / UC-058; no duplicar productor |
| Consulta de factura | `original/intranet/ajax/alumnes/descarregaFactura.php@188667c390d1367d834efb913671e498e427d581` | Recuperar document de factura | Ús del PDF immutable/QR i canal HMAC UC-078/080, no regeneració llegat |

Aquests fitxers són fonts de comportament **històric**, no proves de què està desplegat ni d'autorització fiscal d'adjunts. La confirmació de rebut no equival a autoritzar cada PDF, especialment amb receptor fiscal separat del participant; la UC-112 conserva dades de facturació confirmades.

## 3. Punts de seguretat pendent amb propietari existent

### G1 · GRUP, #1017

`NotificationMailComposer.php@c8ad90a5baa7cc733ff46ea0107070e6fe56f980`: la branca GRUP buida `invoiceIds`, però el tram compartit afegeix `$row['UUID_FACTURA']` quan hi és. La PR #1017 introdueix guard amb `GroupReceiptMailPolicy`; **no integrated a main**. Prova: outbox GRUP malformat amb UUID de factura aliena, cap lectura de PDF ni SMTP.

### G7 · PACK, #976 (nou risc de frontera, sense incidència real acreditada)

El compositor de PACK resol l'adreça del correu des de `inscripcions.CORREU` i en comprova el hash de l'outbox; després pot afegir una o diverses factures procedents de `invoice_allocations` al llistat de PDFs privats. **El hash del correu llegat no acredita que sigui el contacte fiscal autoritzat de totes les factures.**

Això afecta la privacitat quan una inscripció d'alumne correspon a una compra amb receptor fiscal empresa/tercer. El canvi pertany al compositor/worker de #976: validar cada PDF contra la identitat fiscal congelada i el contacte autoritzat abans d'adjuntar-lo, o enviar només rebut sense PDF quan no hi ha prova; no inventar un destinatari ni reemetre factura. Documentat al [comentari de #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6386716153). Sense fix competidor a #1188.

**Criteri de prova reproduïble**: PACK amb `inscripcions.CORREU=alumne@example.test`, destinatari fiscal empresa i email fiscal diferent. La confirmació comercial pot arribar a l'alumne segons el contracte original, però **cap PDF fiscal de l'empresa**. Mateix criteri amb dues factures de receptors diferents, inclòs `UUID_FACTURA` no nul obsolet. En tornar a provar després del fix, revisar comportament, no només marcadors de text.

## 4. Proves realment executades sobre l'actualització

- Script exacte: `sif/tests/Contract/uc049-mail-boundary-no-db.cjs@8dbd5462dc8320cc4b1b1ec28b3ff61210e64a42`, ampliat amb regressió `UC049-G7`.
- Execució de la font JS exacta en **V8** amb adaptadors de lectura `fs/path` estrictament en memòria, carregant nou blobs exactes de main. Sense Node natiu, PHP, xarxa o BD.
- **Normal: 15 PASS / 0 FAIL / exit 0**, amb avisos G1/G7.
- **Strict: 15 PASS / 2 FAIL esperats / exit 1**. Aquests FAIL indiquen **bloqueig d'acceptació**, no regressió d'una funcionalitat verificada.
- Fitxer d'evidència: [resultats + SHAs](../../05-proves-i-evidencies/UC-049/2026-10-24-pack-fiscal-mail-boundary-v8.json).
- **NO EXECUTAT**: Node natiu, PHP natiu després del rebase, CI efectiva, MySQL, control SMTP amb inbox QA, PDF/QR real, navegadors, flags o desplegaments.

## 5. Per donar per implementat (no per desplegat)

1. Integrar selectivament i provar el codi UC-049 de #1188 **sense canviar el perímetre ni afegir un SMTP alternatiu**.
2. Corregir a #1017 i #976 les autoritzacions d'adjunts compartits, i integrar-les quan pertoqui.
3. Connectar els enviaments originals reprogramats amb productors i consumidor reals d'UC-058; revalidar CURS, PACK, GRUP i reclamacions per plantilla/fet/ destinatari. No confondre un email comercial amb la factura fiscal.
4. Completar els controls d'accés per enviament/reenviament fiscal basats en les dades de facturació confirmades, sense exigir una nova aprovació humana per cada comunicació.
5. Deixar manifest PAY coherent pel front propietari, executar proves PHP/Node i evidències d'integració sense Redsys real. Les proves d'entorn expressament ajornades es mantenen per al cicle DEV/TEST.
6. Tancar documentació, UML i matriu de cobertura segons els SHA realment integrats a main. **Fins llavors UC-049 = PARCIAL / NO-GO.**

No hi ha cap decisió funcional nova obligatòria per reproduir els enviaments de correu originals identificats; un servei universal que enviés qualsevol document a qualsevol destinatari seria **una ampliació fora d'aquest lot**.
