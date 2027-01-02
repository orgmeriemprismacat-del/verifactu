# PAY PROD: completar dependències UC047

> **Actualització 01/01/2027:** [DEC-PAY-PROD-UC047-OPTIONAL-2027-01-01-01](../../00-control/01-governanca/DEC-PAY-PROD-UC047-OPTIONAL-2027-01-01-01.md) supera l'obligatorietat de les sis taules per al cron Redsys transitori compartit amb UC047 explícitament OFF i fence qualificat ON. Els passos DDL d'aquest document són només per al mode UC047 ON, no per desbloquejar l'actual cobrament en mode legacy.

El bootstrap READY no significa una factura emesa. El RUN fallava abans del claim perquè a WEB PROD no s'han desplegat les taules estructurades UC047. No repetir les migracions econòmiques o documentals, ni copiar files DEV, ni forçar la cua.

## 1. Inventari de només lectura

Sobre **WEB PROD (web)**:

```sql
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
AND TABLE_NAME IN ('sif_legacy_summary_state','sif_legacy_summary_history')
ORDER BY TABLE_NAME, ORDINAL_POSITION;
```

Sobre **SIF PROD (factures)**:

```sql
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
AND TABLE_NAME IN (
  'sif_legacy_summary_revision','sif_legacy_summary_projection',
  'sif_legacy_summary_projection_item','sif_legacy_summary_projection_event'
)
ORDER BY TABLE_NAME, ORDINAL_POSITION;
```

El segon és obligatori abans de decidir si manca algun DDL a SIF. Contrast amb els scripts originals també a DEV, si es disposa de l'inventari real. No deduir que el codi present equival a esquema instal·lat.

## 2. Aplicació només d'esquema, per l'operadora al destí correcte

Seleccionar explícitament la BD **web** a phpMyAdmin de WEB PROD. Verificar que l'inventari no mostra les dues taules; executar només el fitxer original [WEB 000047](../../web/database/migrations/2026_10_16_000047_add_sif_summary_state.sql). Conté exclusivament dos CREATE TABLE IF NOT EXISTS; no INSERT, UPDATE, DELETE ni backfill. No executar contra gestio o factures. Si una taula existeix parcialment, no recrear-la: contrastar el seu SHOW CREATE TABLE i corregir només l'estructura detectada.

A **factures**, només si l'inventari acredita absència de taules, executar el [SIF 000047](../../sif/database/migrations/2026_10_16_000047_add_legacy_summary_projection_journal.sql) si manquen taules del diari i els pares fiscals existeixen. El [SIF 000048](../../sif/database/migrations/2026_10_16_000048_add_legacy_summary_revisions.sql) conté dues sentències separades: executar el CREATE només si manca revision, i l'ALTER només si manca SUPERSEDED_BY a projection; **no executar el fitxer sencer a cegues**. Les operacions DDL fan commit implícit; coordinar fora de qualsevol treball de migració actiu sobre les taules afectades. No modificar dades ni reinicialitzar seqüències, històric, cua o plans de migració. No concedir nous permisos genèrics.

## 3. Verificació

Desplegar, via FTP privat PAY, els tres fitxers PHP runtime modificats. Els tests, documentació i SQL no són fitxers PHP que calgui publicar. No canviar flags. El següent cron existent pot processar la notificació que ja va ser acceptada; si s'utilitza PREFLIGHT ja disponible, és de només lectura i no reclama la cua. El RUN identifica les dependències fallides amb setup_writer_failed_checks. No repetir el pagament ni fer una consulta bancària.

Verificar DS_ORDER existent: un únic cobrament, assignacions correctes, factura única segons cobertura prèvia, PDF i enviament/ACK corresponent; cal confirmar separadament cadascun. IDLE no és prova d'emissió. Cap dada de DEV és font d'autoritat per a un cobrament real de PROD. Els canvis de flags SMTP fets per l'operadora són independents d'aquest DDL; observar els nous informes, no reenviar cap correu a cegues.
