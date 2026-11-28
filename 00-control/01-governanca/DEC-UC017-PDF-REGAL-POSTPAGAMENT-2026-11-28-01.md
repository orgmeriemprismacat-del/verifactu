# DEC-UC017-PDF-REGAL-POSTPAGAMENT-2026-11-28-01

**Estat:** ACORDADA per a desenvolupament en branca (no activació ni desplegament).
**Aprovació:** requisit de la responsable: «El PDF s'hauria de conservar en un directori privat, amb possibilitat de recuperar-lo i reenviar-lo sense generar un codi nou», i confirmació «fem» després de proposar el circuit i separar les tasques #2026/#2028/#2027/#2025.
**Abast:** UC-017; targeta comercial, independent del PDF fiscal. No es modifica el dret econòmic, l'AEAT, la factura ni la regla de caducitat.

## Contracte
1. Personalització i previsualització sense codi definitiu; pagament confirmat pel SIF i dret materialitzat abans de generar la targeta.
2. Congelar ESTIL i DEDICATORIA amb els camps de regal ja presents a l'intent Redsys. No reescriure snapshots antics; els intents previs sense aquests camps requereixen reconciliació explícita per emetre la targeta, no un disseny inventat.
3. Preparació interna només a partir d'una notificació de compra persistent, comprador verificat per hash i intenció/operació/dret/cobrament/factura coincidents. Verificar CODE_HASH. Cap generació de codi nou. No exposar cap endpoint públic.
4. Custòdia comercial sota l'arrel privada existent, clau targetes-regal/UUID_ENTITLEMENT.pdf, reutilització del PrivateDocumentWriter. Sidecar JSON amb hash del snapshot immutable, hash PDF i mida; lock MySQL per dret; cap codi ni PII al sidecar o nom de fitxer. Reintents reutilitzen bytes. Si manca el sidecar després de la primera publicació, recuperar els mateixos bytes verificats sota la clau immutable (mateix límit de confiança física que DECISIO-RECUPERACIO-PDF-IMMUTABLE-2026-10-12); si existeix sidecar i manca PDF o hash no concorda, fallar tancat. No sobreescriure. No hi ha ancoratge extern del hash en aquest primer tall.
5. Connectar el generador #2026 i el compositor/outbox #2027 sense duplicar SMTP. El comprador i receptor fiscal poden diferir: preservar UC049 i no filtrar factura a comprador no autoritzat.
6. Reenviament del mateix PDF per canal autoritzat, amb auditoria. UI/permisos, tractament de dret consumit/caducat/revocat i recuperació històrica encara pendents; el servei candidat només permet dret ACTIVE/ISSUED i no expirat segons EXPIRES_AT, no altera la vigència.

## Alternatives
Descartades: fitxer públic amb CODI al nom, generació des del retorn del navegador, regeneració del codi o factura, default silenciós de personalització, segona cua SMTP. Es manté DEC-UC017-UC018-REPRESA-2026-11-23-01.

## Estat
DOCUMENTAT: #2028, aquesta decisió.
IMPLEMENTAT EN BRANCA: captura de camps i compatibilitat de replay; PaidGiftCardService i GiftCardCustody; proves preparades.
PROVAT: cap execució acreditada encara; executar php sif/tests/run-gift-card-custody-no-db.php i la suite d'intents MySQL, prova de concurrència i corrupció, render Dompdf, wiring i DEV/PRE.
NO-GO: #2026 segueix en conflicte/draft; no hi ha connexió efectiva al compositor, ni recuperació HTTP/SMTP, ni proves reals. No merge, flags, DDL, FTP ni desplegament.

## Segon tall: render i compositor (28/11/2026)
- #2026 reconciliada sobre main; #2032 depèn de la branca actualitzada del generador. El bridge PaidGiftCardRenderer usa SIF_PAY_WEB_ROOT privat, PrismaPayUrls::webBase() del mateix entorn i el generador existent; no envia codi en URL.
- PrivatePaymentNotificationWorker passa autorització de publicació només en una invocació real abans del claim. La simulació i la revalidació posterior no creen fitxers ni sidecar. Un document inexistent en lectura retorna WAIT_DOCUMENT. Un error de preparació real segueix FAILED_PRE_SEND i recuperació explícita existent, no implica reintentar un SMTP ambigu.
- NotificationMailComposer connecta la targeta només amb cutover REGAL ON. El comprador rep el PDF comercial; la factura s'adjunta només si coincideix el contacte fiscal verificat, sense excepcions al guard UC049. Si són diferents, el lliurament fiscal pel canal UC049 autoritzat continua pendent d'operativa separada, no s'encola automàticament ni es declara enviat. Sense còpia BCC de la targeta/codi. Vigència només si EXPIRES_AT acreditat; falta contrastar el termini original amb persistència del dret i resoldre els drets antics sense termini.
- El CLI genèric run-payment-notifications.php ja admet GIFT_PAYMENT_CONFIRMED i està a l'inventari; el cron Comvive de PACK/GRUP l'exclou expressament. Falta integrar l'execució periòdica de REGAL sota els gates existents, sense crear cua ni SMTP alternatiu. No habilitar flags ni enviar correu real.
- Proves afegides de read-only; PHP/MySQL/Dompdf, QA visual, proves de compositor/worker i entorn pendents. Reenviament auditat de targeta i resolució fiscal separada continuen pendents. No GO de fusió/desplegament de circuit complet.

## Tercer tall: execució periòdica REGAL (28/11/2026)
- Implementació de codi encarregada amb «continua» després de descriure el cron REGAL. Àlies privat correus-confirmacio-pagament-regal.php, llançador compartit comvive-postpayment-receipt-mail.php i scope exacte GIFT_RECEIPT_CODES; PACK/GRUP no canvia. Mateixa cua, claim i transport. No programar simultàniament CLI genèric per a REGAL.
- Decisió tècnica candidata: flag separat SIF_POSTPAYMENT_GIFT_SMTP_ENABLED=0 per defecte (plantilles, no runtime), cutover i drain explícits, SMTP general, política DEV QA o PRE autoritzada. PROD bloquejat en aquest tall; qualsevol autorització de PROD serà posterior. El CLI genèric també respecta el gate REGAL; en batch exclou els regals no habilitats, i per UUID retorna GIFT_SMTP_DISABLED sense claim ni document. No s'amplien permisos d'altres tipus.
- Informe sanititzat privat amb nom del cron i alta al catàleg del supervisor. Ritme suggerit: 5 minuts, lot 20. No programat a Comvive, no s'activa cap flag. Test offline run-gift-smtp-scope-no-db.php preparat; PHP checkout complet, SMTP, hosting i E2E pendents.
- La recuperació/reenviament ha de tenir un contracte de permisos propi: no reaprofitar el rol tècnic de bescanvi WEB per extreure una credencial comercial ni donar accés general a auditors de factures. UI i API separades pendents. No es concedeix cap accés operatiu.

## Quart tall: recuperació INTRA DEV (#2033)
- Candidata: ruta canònica /regals-gestio.php (àlies /regals/gestio/), cerca exacta regal.ID, pagament/dret/document/lliurament i últims 20 reenviaments. UI independent provisional, encara no incorporada al menú. No consulta per nom o factura encara.
- HMAC POST /api/gifts/card-recovery.php; INTRA torna a consultar ACL exacta VIEW/EDIT d'apartats, sessió i CSRF propis, firma l'assertion de permís amb l'actor vigent; SIF exigeix també llista numèrica explícita de rols. Sense alta de ruta/rol a BD ni grants. INTRA_GIFT_CARD_RECOVERY_ENABLED=0 i SIF_GIFT_CARD_RECOVERY_ENABLED=0; SIF_GIFT_CARD_READ_ROLES i SIF_GIFT_CARD_RESEND_ROLES buits. Només candidat DEV (SIF pot autoritzar PRE amb els seus controls, PROD bloquejat).
- Recuperació només bytes verificats, no render, hash i descàrrega auditada. Entre SIF i INTRA JSON/base64 privat limitat per la custòdia 20 MiB; INTRA revalida hash abans de servir PDF attachment no-store. Cal mesurar memòria/límits reals.
- Reenviament GIFT_CARD_RESEND: nou comandament UUID idempotent i auditoria atòmica a la mateixa cua; només després d'acceptació SMTP original acreditada i sense altres reenviaments pendents, fallits o ambigus. Compositor revalida original, destinatari i hash, sense adjunt fiscal. Reutilitza cron REGAL. Recuperar PENDING i FAILED_PRE_SEND és operativa existent, no crear un altre missatge. No requeue de SENT ni SENDING automàtic.
- Bloqueig verificat: GiftEntitlementIssuerService insereix ISSUED_AT sense EXPIRES_AT. #2034 per confirmar i persistir termini original d'un any. No canviar elegibilitat ni omplir dates inventades. Consulta d'estat permesa; descàrrega/reenviament bloquejats si vigència absent, caducada o estat no ACTIVE/ISSUED. No GO fins a resoldre. Els altres estats històrics queden pendents.
- Inventari INTRA additiu safeToDeploy=false; proves de permisos preparades, no executades. Falten integració MySQL/SMTP i E2E, revisió de seguretat de ruta compartida i acceptació de rols. Cap merge/FTP/flag real/SQL de permisos/programació/SMTP.
