# DEC-UC014-POSTPAYMENT-PIPELINE-2026-11-10-01 — Circuit operatiu de cobrament, AEAT TEST, PDF/QR i correu amb factura

**Data:** 10/11/2026. **Estat:** encàrrec tècnic acceptat per la responsable: «podem resoldre de cop perquè no rebem correus, perquè no es genera el pdf, perquè no s'envia a l'aeat». **Abast:** UC-014/049/052/054/058 i flux postcommit CURS. **Sense aprovació de modificar normativa fiscal, activar producció ni operar l'entorn sense inspecció.**

## Evidència de l'incident

Les comandes Redsys `375760856418` i `622133539556` tenen els CHARGE confirmats i les factures `A2026/002923` (80 €) i `A2026/002922` (180 €) fiscalment `ISSUED`. La recuperació #1675 ha creat les notificacions de pagament `notification_outbox.PENDING` per als dos DS_ORDER amb destinatari `confirmed_billing.email`. En el tall de dades 10/11/2026, `factura.ESTAT_AEAT=PENDING` i `factura_documents` conté 0 registres per ambdues factures. No és prova que AEAT hagi rebut i rebutjat res; ni que existeixin les feines `fiscal_queue` i `document_job`. Aquestes cues s'han de diagnosticar per separat.

El codi canònic ja produeix `fiscal_queue` i, quan s'utilitza `InvoiceService`, `document_job` dins de la transacció de la factura. Els consumidors són independents: `run-aeat-worker.php --send-test`, `run-document-worker.php` i `process-course-notification-outbox.php`. No hi havia evidència de crons actius per a aquests tres a PAY-DEV; el panell Comvive no proporciona camps d'arguments per a la seva execució CLI.

## Contracte tècnic implementat

1. **Diagnosticar els tres fronts en una sola inspecció read-only:** nou `PostPaymentPipelineInspector` i CLI privat sense arguments `comvive-postpayment-pipeline-inspect.php` per a fins a cinc DS_ORDER indicats en configuració privada. Consulta els estats fiscal/AEAT, els jobs PDF i documents READY, les notificacions i la presència de dependències. Cap insert, update, lock, transport, canvi d'estat o accés a endpoint públic. Fitxer de resultat `htdocs/private/logs/postpayment-pipeline-last.json` amb drets `0600`.
2. **Execució ordinària, no recuperació per DS_ORDER:** adaptadors privats Comvive per als **workers canònics** AEAT TEST, PDF i correu de CURS, cadascun desactivat per defecte i limitat a `SIF_ENV=development`. Els workers conserven idempotència, locks, reintents, control de flux AEAT i custòdia documental. Aquestes tasques eventualment serviran tots els jobs elegibles, no només els dos casos històrics. L'adaptador AEAT fixa únicament `--send-test` i requereix `SIF_AEAT_MODE=test`; MAI envia a AEAT producció.
3. **Regla de lliurament documental CURS:** un `COURSE_PAYMENT_CONFIRMED` no sortirà per SMTP fins que la factura original `ISSUED` consti `ESTAT_AEAT=ACCEPTED` i existeixi un PDF `READY` immutable. El nou `CoursePaymentFiscalMailAttachment` compara el destinatari de facturació congelat amb l'ALTA i la factura actual mitjançant `Uc049FiscalAttachmentRecipientGuard`, llegeix el PDF des de custòdia privada amb `PrivateDocumentStore` i verifica SHA-256 i estructura mínima. Prepara un adjunt `application/pdf` abans del claim i torna a comprovar-ne el hash, l'estat AEAT i el destinatari després del claim, abans del transport. `PENDING/RETRY` AEAT o PDF absent: `WAIT_AEAT/WAIT_PDF`, sense claim ni reenviament. Respostes AEAT dubtoses/rebutjades: `REVIEW_AEAT`, sense enviar. Aquesta espera és una **política operativa de lliurament a PrisMa**, no una afirmació que la normativa obligui a esperar l'acceptació per generar els bytes del PDF.
4. **SMTP DEV** sempre redirigit a la bústia de proves via `SIF_DEV_SMTP_TEST_RECIPIENT`. Cap destinatari real fins als gates independents PRE/PROD. No s'alteren els correus acadèmics d'inscripció ni PACK/GRUP/REGAL. `RECIPIENT_TYPE=ALUMNE` es conserva com a contracte del template, però l'adreça és la que la persona va introduir a la confirmació de facturació PAY.
5. **Separació AEAT/PDF:** la generació del PDF amb QR i la remissió fiscal són workers diferents: no cal reemetre la factura per executar-los. El QR imprimeix la URL de consulta; `Factura encontrada` només es pot esperar després que AEAT disposi del registre. L'acceptació de cua no és una prova de la llegibilitat del QR renderitzat al PDF final: segueix vigent `DEC-PDF-QR-FINAL-2026-10-12` i la matriu de readback independent, especialment abans del GO de producció.
6. **NO duplicació fiscal/econòmica:** cap adaptador ni guard invoca `issueInvoice`, `registerPayment`, el callback Redsys o escriu manualment les taules. Les incidències `redsys_callback_queue.INCIDENT` originals continuen obertes fins a conciliació específica; aquest desenvolupament no les transforma en `QUEUED`.

## Procediment i habilitacions

El PDF real s'obté via `run-document-worker.php`, no per accedir a un URL públic ni reconstruir l'ALTA. El servidor necessita `SIF_DOCUMENT_ROOT` privat i writable, motor PDF/QR vàlid i fitxers vendor corresponents. Per a AEAT TEST: `SIF_AEAT_MODE=test`, endpoint TEST oficial, credencials/certificat/esquemes/evidence store i preflight sense bloquejos; no confondre certificat existent amb remissió reeixida. Per a SMTP QA: bústia de proves i PHPMailer al paquet PAY. Les tres eines no s'habiliten en fer merge: flags privats explícits per canal `SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED`, `SIF_POSTPAYMENT_PDF_DEV_ENABLED` i `SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED`, tots OFF per defecte. Crons Comvive a configurar separadament després d'una revisió de l'informe privat i proves.

## Alternatives rebutjades

- Repetir Redsys, CHARGE, factura o registre fiscal a causa d'un PDF/correu pendent.
- Enviar correu sense factura o a l'adreça acadèmica de WEB en lloc de `confirmed_billing.email`.
- Activar transport AEAT o SMTP dins del callback bancari, o emetre sense preflight.
- Enviar a AEAT producció com a «prova» de DEV.
- Considerar `PDF READY` una lectura QR validada sense rasterització/descodificació independent.
- Generar PDFs dins de transaccions fiscals o reescriure bytes custodiats immutables.

## Proves i estat

Fitxers nous: `sif/src/Service/CoursePaymentFiscalMailAttachment.php`, `PostPaymentPipelineInspector.php`, `PostPaymentCronResultRecorder.php`, CLI `comvive-postpayment-*.php`; modificat el consumidor de correus i manifest. Proves offline versionades a `sif/tests/run-uc014-postpayment-pipeline-offline.php`. **No s'ha acreditat encara cap prova MySQL real, SMTP, AEAT TEST, PDF readback o Comvive programat.** La integració de GitHub és distinta del desplegament per FTP i dels gates d'operació reals. Validesa documental: DEC-UC049, DEC-UC058-PAY-BILLING-EMAIL, DEC-DOC-PDF, DEC-PDF-QR-FINAL i les polítiques AEAT existents.
