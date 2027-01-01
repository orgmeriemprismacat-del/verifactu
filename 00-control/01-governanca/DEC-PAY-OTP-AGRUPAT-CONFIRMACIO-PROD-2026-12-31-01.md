# DEC-PAY-OTP-AGRUPAT-CONFIRMACIO-PROD-2026-12-31-01

**Acordada per Meriem el 31/12/2026.** Corregir el 503 de PAY per a PACK i GRUP i admetre la confirmació immediata de WEB a PAY en producció transitòria. L'abast limitat a CURS de DEC-PAY-CURS-INVITACIONS-PROD-2026-12-31-01 queda SUPERAT PARCIALMENT per aquesta decisió en els dos circuits indicats. Es conserva DEC-UC088-PACK-FRESH-BILLING-2026-12-30-01. Sense canvis fiscals, d'IDPAG, titularitat, imports, TALLER, permisos administratius, intranet ni programació de crons.

## UC-1764 i confirmació després d'una alta

El 503 anterior sortia de la comprovació d'entorn de pay-web.php abans de Redsys. Es descarta desactivar l'OTP. PAY comprova entorn, AEAT i QR apagats, autorització SMTP, claus, revocació, esquema fiscal i comercial, i requisits del producte. Els enllaços antics amb recuperació habilitada només localitzen la compra. Es comproven el deute, el contacte, els membres i la generació. El transport privat després del codi no activa l'emissió pública de noves invitacions agrupades. El canvi de format públic continua separat.

WEB emet el comprovant de sessió per les fonts admeses a SIF_FRESH_CONFIRMATION_SESSION_SOURCES (CURS, PACK, GRUP) després d'una alta nova. El navegador envia fresh_ticket i confirmation_token per POST a /entradaConfirmacio/. PAY comprova el domini i l'origen de l'entorn, la signatura específica de producció, la font, el rebut i la caducitat de 120 segons. El bescanvi únic en SIF dona una sessió de fins a 30 minuts a PROD. Es revalida el pagador en continuar. Obrir un enllaç de correu no emet aquest comprovant.

## Verificació i operació

Proves locals PHP 8.5 WASM amb dades fictícies a sif/tests/Unit/GroupedProductionAccessTest.php, CourseProductionInvitationTest.php i HistoricalPaymentAccessTest.php. Verificar també el perfil SMTP, la taula payment_confirmation_session_redeem i les taules de reptes, contactes, auditoria i revocació al servidor. Calen les mateixes claus privades compartides als dos dominis quan correspongui. El secret OTP només pertany a PAY. Mantenir sincronitzats els dos fitxers inc/ de WEB i el mirall privat de PAY amb release-manifest.json.

Pendent de verificació real de MySQL, cookies en navegador, SMTP i Redsys. Cap desplegament, cron, migració, missatge ni cobrament executat. Sense autorització de posada en servei.
