# DEC-INTRA-FACTURA-MANUAL-CONTACTES-2026-12-25-01

Data: 25/12/2026. **ACORDADA expressament per Meriem**: completar les observacions del cobrament i múltiples responsables segons la maqueta de factura manual, integrar main, mode transitori, cap flag activat, explicar els gates que bloquegen la continuació.

## Abast i motiu

- Factura independent (FAC-010/FAC-011): les observacions opcionals d'un cobrament bancari nou són internes, no un concepte fiscal, i no s'apliquen a pagaments existents ni a factures sense cobrament. Validació UTF-8 de fins a 500 bytes, normalització de salts de línia i rebuig de controls/HTML. Reutilitzen `payment.notes` del contracte canònic SIF i `payment_transaction.NOTES`; es conserva l'atribució, la idempotència i la font del moviment.
- Destinatari: l'entitat és la titular fiscal; el responsable triat és un contacte de comunicacions. Conservar el responsable principal llegat i afegir contactes complementaris per entitat, selector i alta explícita, sense sobreescriure el principal ni canviar dades fiscals. Revalidació del contacte exacte al SIF, registre d'auditoria, revisió i recuperació del comandament. No s'implanta edició/eliminació de complementaris.
- Alternativa descartada: fer servir observacions com a línia fiscal, substituir el responsable principal o permetre l'alta/alteració sense escriptor i gate. Tampoc es creen moviments simulats.
- Migració **manual DEV** `intranet/database/migrations/2026_12_25_000301_manual_invoice_entity_contacts_dev.sql`: taula additiva InnoDB. SELECT dels lectors dedicats INTRA/PAY i SELECT/INSERT de l'escriptor manual dedicat, sense ampliar permisos ni tocar PRE/PROD. Sense migració, el contacte principal continua llegible però la disponibilitat de complementaris es notifica com a desconeguda.
- Shell comú existent; avisos operatius contextuals i no banda transicional redundant. Cap canvi d'ACL, flags ni propietari de negoci.

## Gates i diagnòstic

La preparació local de l'esborrany i la selecció de contacte existent no exigeixen els flags d'emissió. Cal sessió, VIEW+EDIT, CSRF, dependències i dades vàlides. Recuperar una entitat ja confirmada és de lectura; si el comandament encara és incert, continua exigint verificació de l'auditoria. Alta de contacte/entitat: `INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED=1`, credencials dedicades, migració i grants. Emissió independent pagada: `SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED`; sense pagament: `SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED`; elecció de correu exigeix també `SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED`. SMTP real és una protecció separada. Si la previsualització SIF és vàlida, la resposta informa els flags d'emissió que falten, sense tocar-los. Els règims d'IVA especials tenen gates propis. Cobraments existents, referència duplicada i terminals vinculats mantenen les seves fronteres; no s'interpreten com un cobrament nou. Configuració efectiva de hosting no verificada.

## Traçabilitat i evidència

Següent a DEC-INTRA-FACTURA-MANUAL-EDITOR-2026-12-25-01 (#2289). **IMPLEMENTAT a nivell de codi**, proves offline: PHP WASM lint dels fitxers PHP canviats, proves `manual-invoice-draft-preview-no-db.php`, `manual-invoice-entity-session-journal-pure.php`, `manual-independent-builder-no-db.php` PASS; Node editor, cerca d'inscripcions, diagnòstic i V10 PASS. Fixtures sense BD real: no acrediten concurrència de MySQL, grants, SMTP, visual ni E2E. Suite mail no executable en còpia selectiva per fitxer cron absent en aquesta còpia; no es declara passada. QA física/HTTP/FTP NV, no desplegat, no activació. Accions següents: migració i verificació de grants DEV, QA funcional de contacte principal/secundari i auditoria + observacions sobre transferència real quan s'autoritzi l'emissió. No modifica criteri fiscal.
