# PAY PROD — PDF pendent després del cobrament (01/01/2027)

## Diagnòstic
DEV i PROD comparteixen el generador fiscal tFPDF per defecte, la cua, el processador i la custòdia. PROD batch té a més les comprovacions d'entorn i del mode transitori; el job reclamat evidencia que s'ha arribat al processament. Quan falta el PDF READY amb hash verificat, el correu CURS queda WAIT_PDF. Això no acredita un error SMTP.

La prova local de la versió anterior genera una memòria cau amb ruta absoluta, trasllada la ruta a una de DEV inexistent i reprodueix la terminació prematura del parser amb exit code 0 i sense PDF. Pot passar en un desplegament FTP amb caches copiades o residuals. Les mètriques es calculen ara amb les fonts actuals, sense consultar ni modificar aquestes caches. El parser lliga errors a reintents del processador; no hi ha alteració dels bytes ja custodiats. No es pot confirmar el motiu concret del bloqueig real només amb PROCESSING/LAST_ERROR=NULL.

## FTP (només els tres fitxers runtime)
Des de `sif/` al directori privat `htdocs/` de PAY:
- `vendor/tfpdf/tfpdf.php`
- `vendor/tfpdf/font/unifont/ttfonts.php`
- `scripts/run-document-worker-batch.php`

No cal eliminar caches, copiar la carpeta de fonts ni canviar flags. No tocar `payment_transaction`, `factura`, la cua Redsys o els manifests de migració. No crear un altre intent de pagament. Si és el motor Dompdf el configurat en el hosting, aquesta correcció no acredita la causa del seu bloqueig.

## Validació de l'operadora
Mantenir els crons existents amb la configuració actual. El job PROCESSING es recupera per la política de lease de 900 s i màxim d'intents ja existents; no reiniciar manualment STATUS ni ATTEMPTS. En el següent report PDF, `WAIT_INFLIGHT`, `WAIT_RETRY`, `BATCH_REVIEW` o `BATCH_COMPLETED` informen de la situació; comptadors agregats `inflight`, `pending`, `failed_existing`. Quan el PDF sigui COMPLETED i factura_documents/PDF READY, el consumidor de correu CURS pot reprendre l'enviament pendent amb idempotència existent i portes intactes. L'INSPECT del planificador d'avisos interns no és enviament: manté el gate PROD d'encuament existent.
Si no es recupera, recollir el report PDF i estat actual del job, LOCKED_AT, ATTEMPTS, MAX_ATTEMPTS, LAST_ERROR (sanititzat). No forçar el job si és ERROR; revisar la causa específica i recuperar només el document existent amb el procediment de custòdia.

## Prova
`php sif/tests/run-tfpdf-relocated-font-cache-no-db.php` — sense SQL ni SMTP; es pot indicar una font TTF de prova via TFPDF_TEST_FONT. PHP 8.3 WASM, font DejaVu local: PASS fitxers PHP parse; versió original falla reproduïblement amb ruta TTF antiga i acaba amb codi 0; versió corregida genera dos PDF Unicode complets sota caches malmeses i captura font absent/format incorrecte. No és acceptació de DEV/PROD ni prova SMTP real.
