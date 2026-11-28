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
