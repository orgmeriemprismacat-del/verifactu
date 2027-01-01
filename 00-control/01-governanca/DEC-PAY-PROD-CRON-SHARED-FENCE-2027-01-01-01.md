# DEC-PAY-PROD-CRON-SHARED-FENCE-2027-01-01-01

**Acordada per Meriem, 01/01/2027.** Corregir el bloqueig del cobrament ja validat i els crons SMTP de PAY PROD mantenint els quatre flags actuals, els comptes existents i la migració. No executar cobraments ni correus ni activar flags.

- Evidència PROD: bootstrap RUN bloquejat per DATABASE_MISMATCH; notificació signada validada, cua sense reclamar; SMTP supervisor SOURCE_READ_FAILED. Els avisos interns i factures manuals tenen autoritzacions separades OFF; no deduir que el PDF IDLE és un èxit fiscal.
- SUPERADA, només pel cron Redsys PROD expressament autoritzat, la incompatibilitat del mode compartit amb el fence **coherent i qualificat**: les dues sessions d'escriptura existents continuen restringides per llista de sentències i separades del lector. No es permet barrejar credencials d'escriptors dedicats, mitja qualificació, mode fiscal actiu, ni UC047 OFF. Els altres canals mantenen els controls originals.
- Només els entrypoints CLI revisats de Redsys i correus poden emprar el lector no persistent, amb la identitat WEB exacta i la sessió SQL de lectura verificada. La fàbrica genèrica no canvia. No inferir escriptures de mail; els propietaris de publicació de links segueixen sota els seus gates.
- Es conserven les portes SMTP, destinataris, claims, ACK, cutoff/drain, fiscalitat, PDF, migracions, idempotència i evidència original. No es toca cap fila ni s'inicia cap worker real.
- Alternativa descartada: desactivar el fence global, obrir permisos genèrics, crear una factura manual o repetir el pagament.
- Evidència de proves locals sense BD; MySQL/hosting, primer cobrament, PDF i SMTP real pendents. No impacte funcional INTRANET.
