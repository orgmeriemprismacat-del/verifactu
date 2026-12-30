# DEC-UC004-DIAGNOSTIC-CRON-HISTORIC-2026-12-30-01 — Conservar l'última espera de publicació entre execucions del cron

Data: 30/12/2026. Seguiment de l'encàrrec de Meriem de corregir A2026/2967 sense reemissió, flags ni dades alterades; correcció d'observabilitat de la regla vigent [DEC-UC004-GRUP-UC088-CONTINUITAT-2026-12-30-01](DEC-UC004-GRUP-UC088-CONTINUITAT-2026-12-30-01.md), no nova regla fiscal ni nova autorització.

## Evidència
Revisió autenticada de DEV 10:03: factura A2026/2967 emesa, PDF preparat, còpia acceptada, correu primari a la cua, enllaç pendent de publicar, projecció WEB inicial confirmada. La primera consulta antiga havia caducat; nova consulta sense emissió vàlida.
Informe privat adjunt de 30/12/2026 10:10:01 UTC (11:10:01 CET): SUCCEEDED/BATCH_DEFERRED, selected=0, pending=3, deferred=3, eligible_due=0, wait_settlement=0, link_diagnostic_schema=2 i link_worker_diagnostic_schema=2. Acredita el desplegament dels dos marcadors d'informe de la correcció #2820, no certifica tots els fitxers FTP ni l'enllaç. No hi ha cap intent en aquesta execució; no prova que no existeixi un 409. El cron pot esborrar l'últim diagnòstic quan reemplaça el fitxer per STARTED i posteriorment per un lot que no selecciona files. Cal preservar l'evidència sense modificar el retard, la màquina d'estats ni la política de publicació.

## Correcció
Només al report privat MANUAL_INVOICE_SMTP_QA, afegir `last_settlement_wait` separat del `worker_result` actual, amb observed_at_utc, wait_settlement, link_waits. Conservar última observació acotada de WAIT_SETTLEMENT durant STARTED/BLOCKED o execució amb zero seleccionats i pendents; una nova observació la substitueix, un lot no buit sense espera o cua buida la neteja. Caducitat 24 h, mateix entorn, dates UTC vàlides, comptadors de 1 a 20, whitelist anterior, mai identificar factures o destinataris ni incloure missatge d'excepció, token o dades SQL. Lectura limitada a fitxer regular privat verificat, mateixa ruta, no symlinks, no carregar més de 64 KiB. No copiar història no validada. Si l'informe anterior no es pot llegir, no inventar resultats.
No modificar BD, gates, cron cadence, SMTP, checkout, disseny ni controls fiscals.

## Verificació
PHP WASM: tres lints i vuit suites focals sense BD, incloses 22 línies PASS del test de preservació de diagnòstic (incloent el fitxer real temporal, STARTED, zero seleccionats, caducitat, entorn, dades excloses, cua buida). Proves d'UC004 previa publicació, cobertura, famílies, correu i token PASS. Cap execució MySQL/SMTP/TPV ni FTP. La causa real del 409 d'A2026/2967 continua pendent d'un informe amb selected>0 i link_waits. No reemissió ni flags ni mutacions operatives. No GO de DEV.
