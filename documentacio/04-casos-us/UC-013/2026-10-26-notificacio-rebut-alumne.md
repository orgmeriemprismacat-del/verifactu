# UC-013 — consum del rebut de la quota d’alumne

26/10/2026. Continuació de l’encàrrec de completar UC-013. Implementació tècnica sota DEC-FRAC-2026-10-11-04/05 i DEC-SIF-2026-10-12: 10 EUR alumne, resta entitat, factures i procedència de diners separades. DOCUMENTAT i IMPLEMENTAT en branca; PROVAT localment segons l’informe adjunt; DESPLEGAT: no. PENDENT VALIDACIÓ FISCAL dels supòsits reals.

## Defecte i resultat

El productor `CoursePaymentNotificationService` ja generava una notificació COURSE_PAYMENT_CONFIRMED amb `source_type=USOC_ALUMNE`. El consumidor canònic de cursos exigia sempre `course_payment_fiscal_link`, que correspon al recorregut CURS. La factura USOC es vincula amb `usoc_financing_case`, `fact_rels` i la seva assignació de cobrament. Per tant, l’avís quedava bloquejat abans del claim; a més, el text genèric podia interpretar PAID de la quota de 10 EUR com a liquidació íntegra del curs.

Ara el mateix consumidor conserva la prova comuna de CHARGE CONFIRMED REDSYS amb DS_ORDER, import, IDPAG, correlació i clau d’idempotència exactes. Només la branca explícita USOC_ALUMNE continua amb `UsocStudentPaymentNoticeVerifier`: intenció bancària del mateix alumne, snapshot contractual vàlid, factura de la quota d’alumne, visibilitat i matrícula correctes, imports de l’expedient i una única assignació de 10 EUR del mateix rebut. Comprova també el receptor congelat i el número de factura. Una factura o ingrés d’entitat amb el mateix IDPAG no substitueix aquestes proves.

El HTML i el text expliquen que la quota d’alumne ha quedat pagada i que el rebut no acredita el pagament de la quota d’entitat ni la liquidació total del curs. El productor rebutja saldos de tot el curs o de l’entitat abans de consultar l’outbox i revalida els camps congelats en un replay. Els estats econòmics de les factures i de l’expedient continuen separats; el missatge no els modifica.

La prova es repeteix després del claim i abans del transport. Un canvi de l’assignació després del claim queda FAILED, sense enviar. Una excepció o false després del lliurament al transport continua SENDING amb revisió manual: no es torna a enviar automàticament. El consumidor privat de PACK/GRUP/REGAL conserva la seva propietat; no s’hi afegeix COURSE ni s’obre cap CLI públic.

## Traçabilitat de fitxers i dependències

| Origen / acció | Destí canònic | Dependències revisades / evidència |
|---|---|---|
| Servei nou, sense copiar legacy | `sif/src/Service/UsocStudentPaymentNoticeVerifier.php` | DecimalAmount, UsocIntentSnapshotValidator, UsocStudentInvoiceLinkRepository; només SELECT |
| Ampliació del consumidor de curs existent | `sif/scripts/process-course-notification-outbox.php` | Mateix delivery/claim, PHPMailer privat, flags SMTP, desviació QA de DEV i comprovació posterior al claim |
| Validació del productor existent | `sif/src/Service/CoursePaymentNotificationService.php` | Mateix template/version/key i mateix snapshot immutable de replay |
| Empaquetatge de la dependència nova | `sif/config/pay-domain-deployment.json` | Servei nou inclòs una vegada; manifest modificat, cap paquet desplegat |
| Fixture de transport inert nova | `sif/tests/Support/CourseNotificationCliFixture.php` | Bytes del CLI canònic, autoload/serveis i MySQL reals; configuració limitada a sif_test* i PHPMailer simulat sense sockets |
| Proves ampliades | `RedsysUsocWorkerEndToEndTest`, `CoursePaymentNotificationContractTest` | Callback HTTP signat local, worker de cobrament, emissió/assignació reals sintètiques, consumidor i errors de notificació |

`original/` i `codi-drive/` es conserven intactes. No cal cap migració nova. El contracte estàtic de propietat UC-058 esperava una crida directa a beginTransaction; el servei vigent ja utilitza beginConfirmed/commitConfirmed amb comprovació del resultat. S’ha actualitzat la prova a aquest contracte més estricte, sense modificar el servei de delivery: 24 PASS / 1 FAIL abans, 25 PASS / 0 FAIL després.

## Proves i límits

[Informe amb ordres, sortides i hashes de fonts](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-notificacio-rebut-usoc.json). Resultat: **43 ordres PASS**, fonts de codi estables durant l’execució. Entre les bateries: 17 proves USOC checkout/callback/worker/notificació, 6 del productor, 3 de delivery, 8 del consumidor privat, 45 de preflight de curs i 25 de propietat de consumidors. Inclou l’avís correcte amb l’entitat pendent i amb l’expedient completament conciliat, el rebuig de factura d’entitat, import/assignació/intenció alterats, destinatari canviat, canvi entre claim i enviament, timeout/false del transport, gates i desviació QA. El dry-run del CLI canònic real s’executa sobre les dades sintètiques i conserva el seu abast TEMPLATE_AND_RECIPIENT_ONLY: no certifica transport ni prova bancària completa.

El transport de prova no connecta a SMTP. La configuració de la fixture de lliurament permet exercir els guards DEV/PRE/PROD amb bases locals sif_test*: no substitueix les fronteres reals de credencials d’aquests entorns. Les proves de preflight de curs ordinari i del consumidor privat comproven que els seus contractes continuen passant.

Aquest increment tanca el defecte del consumidor del rebut d’alumne. No és un consumidor de COURSE_CHANGE_CONFIRMED ni una notificació d’entitat nova; aquests missatges no s’envien per aquest CLI. No s’afegeixen adjunts PDF a un rebut que abans no en tenia. La verificació d’entorn, la lliurança SMTP real, PDF/QR/AEAT i la suite global continuen separades dels PASS locals. No hi ha activació de flags, dades reals, correus reals, merge ni desplegament.
