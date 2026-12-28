# DEV · Factura manual: consulta, PDF i correus TPV externs (28/12/2026)
Prerequisit: promocionar també els canvis de disseny i diagnòstic de la PR #2651 no desplegada. No copiar secrets ni activar flags.

## Fitxers FTP d'aquesta correcció
INTRANET (arrel intranet):
- app/IntranetDevAccess.php
- app/SifInternalApiClient.php
- app/SifInternalDocumentClient.php
- app/ajax/facturacio/facturaManual.php
- app/pages/facturacio-crear-factura-manual.php
- public/css/facturacio-crear-factura-manual.css
- public/js/facturacio-crear-factura-manual.js

PAY (arrel sif, amb documentroot public):
- public/api/documents/download.php
- public/api/factures/manual-workspace.php
- src/Service/ManualExternalTpvFirstIssue.php
- src/Service/ManualExternalTpvInvoiceReceipt.php
- src/Service/ManualExternalTpvMultifiscalReceipt.php
- src/Service/ManualWorkspaceInvoiceMail.php

No hi ha SQL nou. La migració 2026_12_28_999004_repair_historical_fiscal_view_collations.sql ja ha estat executada segons Meriem; no ordenar-ne una reexecució. Usar PHP desplegat del mateix main a ambdós canals, recursos amb versió de contingut i recàrrega sense memòria cau. No cal autorització o flag nou per al visor manual: conserva el doble control del mateix apartat, no activa la consulta global UC001.

## QA física (encara no executada)
1. Obre Crear factura manual i comprova cerca/selecció i el resultat d'una factura **ja emesa**; obre la consulta en pestanya separada i verifica el número exacte, dades i moviments. Cerca pel número original; no reemetis una factura de prova a partir d'un commit ja conegut.
2. PDF READY/ARCHIVED: obre i descarrega, verifica número, PDF, QR, i que el contingut correspon al mateix UUID. PDF PENDING: comprova worker i cua, no marquis READY ni recreïs el document a mà. Si falla, logs PAY SIF_DOCUMENT_DOWNLOAD_FAILURE (phase, http, type, mysql_errno) i INTRA AJAX_MANUAL_INVOICE_PDF. Cap fitxer de prova substitueix el real.
3. Proposta de cobrament TPV extern acreditat: previsualitza el correu, comprova detall de factura i firma de Gestió; verificar adjunt/còpia amb el worker real en DEV. No reenviar la mateixa factura ja registrada. Revisar els estats reals, no deduir lliurament a partir de PENDING.
4. Si persisteix el 409 d'UC023 després de desplegar #2651 i aquesta correcció, copiar el nou INTRA_MANUAL_WORKSPACE_REPLY i SIF_MANUAL_WORKSPACE_FAILURE, amb phase i origin. Si és HMAC_REPLAY_CLAIM no reintentar una operació econòmica amb una comanda nova; recuperar la comanda original. No saltar cap comprovació fiscal.
5. Confirmar que no s'han activat flags, i PRE/PROD conserven l'estat. La consulta general /alumnes/factura/ continua sotmesa als gates propis i no és un criteri de GO d'aquest visor manual.
