# Auditoria només lectura de proves a SIF DEV · 31/12/2026

Meriem demana revisar la informació de `sif_dev` després de la neteja, mentre s'executen plans independents a producció. Els 37 registres de prova prèviament eliminats es van excloure del tercer lector, però això no prova que no quedin altres registres. Aquesta eina no recompila cap pla, no canvia els criteris de selecció de DEC-MIG-SIF-REGISTRES-SENSE-PDF-2026-12-31-01/DEC-MIG-SIF-REFERENCIES-ORIGINALS-2026-12-31-01/DEC-MIG-SIF-RESTA-2026-12-31-01 ni autoritza eliminacions.

## FTP i cron

- Pujar només `sif/private/migration/lots/sif-dev-test-audit-cron.php` a PAY-DEV `htdocs/private/migration/lots/sif-dev-test-audit-cron.php`. Reutilitza `sif-dev-transfer.php`, el seu lector i `analysis.local.php` ja desplegats per als plans de registres històrics. No pujar a PAY-PROD.
- Executar aquest PHP privat via cron CLI sense arguments cada minut fins `FINISHED_REVIEW_REQUIRED`. Pressupost tou 10 segons, paginació per PK de 500 (100 per cobraments/moviments), lock i checkpoints independents. No modificar la configuració existent. Pausar la creació/neteja de dades de prova de DEV durant el cens, si és possible, per evitar una fotografia incoherent; font viva, no congelada.
- Informe agregat: `htdocs/private/migration-data/sif-dev-test-audit/report.json`. Checkpoints i fitxers amb claus locals de candidats: `neteja-proves-20261231-01/` dins aquesta carpeta privada. No compartir fitxers de findings. No pujar ni tocar fitxers dels plans de producció.
- `FINISHED_REVIEW_REQUIRED` acredita que s'han recorregut les comprovacions, no que la BD sigui neta. `STRUCTURE_UNVERIFIED` i `QUERY_UNVERIFIED` no compten com zero. En ERROR conservar checkpoint i avisar; el mateix cron reprèn el punt pendent. Per a una nova execució posterior, aturar cron i seleccionar un nou `sif_test_audit_run` opcional a analysis.local.php, conservant els runs previs.

## Cobertura i límits

15 taules arrel incloent factures, cobraments, fons, crèdits, Redsys, operacions comercials, cues fiscals/documentals, notificacions, canvis/baixes i incidències; 32 relacions referencials explícites; inventari d'altres taules (recomptes estimats del motor, no exactes). Contrasta camps originals de factura amb GESTIO i cobertura històrica única amb clau d'idempotència; reutilitza els validadors de graf canònic de cobraments i fons. Els marcadors textuals en camps seleccionats i les adreces reservades són indicis, poden donar falsos positius/negatius; no convertir mai registre no acreditat o natiu en prova confirmada. La resta de registres amb origen no provat, inclosos intents Redsys, requereixen revisió. No comprova totes les dades de totes les taules ni tots els continguts JSON, i no acredita que cap instantània PROD estigui neta. Per a aquesta última comprovació cal reconciliar separadament les claus i l'empremta dels plans ja segellats si la neteja fos posterior.

Cap DML ni consulta a una BD productiva destinatària; l'original GESTIO és llegit exclusivament a través del connector de migració blindat. Cap configuració, flag, pagament, numeració, cadena fiscal, emissió, cua o registre alterat. Les claus de candidats són només privades; report agregat sense dades personals, imports, missatges SQL ni secrets.

Proves locals PHP 8.3 WASM: parse, classificació amb i sense cobertura, falsos positius, identificació de discrepància de font, marcador de migració no equival a prova, esquema incomplet i informe sense autorització. Pendent validar l'execució real a PAY-DEV; cap accés directe a MySQL del hosting.
