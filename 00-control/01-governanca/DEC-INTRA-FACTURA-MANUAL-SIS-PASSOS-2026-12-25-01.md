# DEC-INTRA-FACTURA-MANUAL-SIS-PASSOS-2026-12-25-01

Data 25/12/2026. **ACORDADA expressament per Meriem**: separar la pantalla Operació i cobrament de la pantalla Factura amb dades fiscals i conceptes, corregir la comprovació de cobraments, adaptar la previsualització al disseny fiscal PrisMa. Es manté el mode transitori i els flags sense canvi. Continuació de DEC-INTRA-FACTURA-MANUAL-CONTACTES-2026-12-25-01 (#2293) i DEC-INTRA-SHELL-COMU-2026-12-25-01.

## Implementació i límits

- Sis passos visibles. Independent: cobrament separat de factura, dades fiscals i conceptes en dues columnes responsives; la descripció operativa es deriva del primer concepte real (límit de 80 bytes UTF-8), no es demana duplicada. País emissor ES visible per NIF però el contracte manté id_country buit; suggeriment de província segons CP espanyol, editable.
- Vinculada ordinària: separació del formulari fiscal posterior a la proposta de cobrament, sense modificar els terminals econòmics; cobrament sobre factura existent no inventa un pas fiscal. Els terminals especialistes i rectificatius conserven els seus editors propis.
- Esborrany independent sense cobrament ni servei confirmat admès només localment amb avís; data real obligatòria si es declara servei realitzat. No elimina la política SIF de F1 independent pendent: DEC-INTRA-FACTURA-MANUAL-2026-11-15-01 continua vigent, emissió de servei futur pendent de qualificació fiscal.
- CHECK_BANK_REFERENCE: POST HMAC DEV, ACL manual i rol d'emissió existent, consulta canònica de claims i transaccions per referència exacta; només retorna FOUND/NOT_FOUND/REVIEW_REQUIRED, sense identitat, import ni autorització de reutilització. Error no és absència; NOT_FOUND no exclou històric WEB. LOOKUP_RECEIPT conserva la verificació de titularitat i no habilita assignació nova.
- Transport: quan manca URL de consulta i hi ha credencials HMAC configurades, DEV pot usar exactament https://pay-dev.prisma.cat/api/factures/query.php i la ruta signada canònica; configuració explícitament incompatible, PRE/PROD i secrets absents no es reconduiran a un altre entorn. No canvia cap flag.
- Presentació fiscal HTML comuna inspirada en la geometria de PrismaBrandedTfpdfInvoiceLayout, amb logotip PrisMa sense subtítol ja versionat (`sif/resources/branding/logo-factura.png`, mirall mateix blob a intranet/public/assets/img/prisma-fiscal-preview.png), emissor i destinatari, concepte/import, totals i espai QR indicat com a pendent. No genera PDF fiscal, número, QR ni inventa identitat/adreça. El PNG privat esperat pel renderitzador de PDF té un altre nom i no està versionat en la font consultada; no es modifica el renderitzador fiscal.
- Alternatives descartades: duplicar notes/camps fiscals, convertir una referència absent en autorització, relaxar la frontera de comptes DB, presentar QR o factura fiscal ficticis.

## Diagnòstic del hosting

Meriem confirma SQL SHOW COLUMNS: WEB inscripcions.USOC_PAYMENT_MODEL i regal.USAT existeixen. Log proporcionat: ref 1663f5ee5d0bf4da, INTRA_LEGACY_DB_CREDENTIALS_NOT_SEPARATE profile=INTRA_LEGACY_WEB_DB, mysql_errno=0; bloqueig en configuració abans de SQL. Cal configurar un usuari i contrasenya de lectura WEB dedicats que no coincideixin amb WEB_DB / SIF_LEGACY_DB / SIF_LEGACY_INTRANET_DB / SIF_LEGACY_HISTORY_DB / SIF_DB; no desactivar el guard. Error bd0631263738ec76 en SifInternalApiClient::urlWithPath indicava derivació d'URL fallida, no flag. Diagnòstic diferenciat de transport i configuració. No hi ha credencials al repositori.

## Evidència

PHP WASM lint dels PHP afectats i proves draft, banc canònic (PDO de prova, cap MySQL), transport DEV (sense HTTP) PASS. Node editor, V10, cerca/TPV handoff, diagnòstic PASS. Validació real MySQL/HTTP/FTP/navegador i paritat visual exacta NV. Versió de codi candidata; migracions de responsables reportades aplicades per Meriem, permisos reportats disponibles, no verificats amb comptes efectius. Cap flag activat, cap desplegament ni emissió.
