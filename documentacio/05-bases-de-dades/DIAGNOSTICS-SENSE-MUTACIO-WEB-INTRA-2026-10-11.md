# Inventaris SQL de només lectura per WEB DEV i INTRA DEV

Data: 11/10/2026 · Origen: PR #554 (integració parcial, sense desplegament)

Quatre scripts a `main` per inspeccionar l'estat físic **real** de les BD de desenvolupament abans de decidir quines migracions aplicar. **No creen, modifiquen, esborren ni importen dades**; els SQL executables, un cop eliminats els comentaris, només són `USE`, `SELECT` i `WITH` (31 instruccions, comprovació estàtica).

## Fitxers

- `intranet/database/diagnostics/2026_10_11_intra_dev_13table_inventory_readonly.sql`: llista de taules absents segons una baseline inicial de 15 taules i metadades FK/índex.
- `intranet/database/diagnostics/2026_10_11_intra_dev_course_change_schema_state_gate_readonly.sql`: estat físic de `motiu_canvi`, correlació SIF, camps, engine i col·lacions; **classificador orientatiu**, no permís de migració.
- `intranet/database/diagnostics/2026_10_11_intra_dev_export_15tables_postflight_readonly.sql`: comparació read-only de taules, índexs i comprovacions d'un dump d'estructura.
- `web/database/diagnostics/2026_10_11_web_dev_inventory_readonly.sql`: inventari de `web_dev` incloent ponts WEB/SIF i taules llegades.

## Com utilitzar-los

1. Verificar que s'està connectat al **servidor DEV adequat**. Els scripts contenen `USE intra_dev` o `USE web_dev` i no s'han de reutilitzar en PRODUCCIÓ com si fossin una migració.
2. Executar-los un per un, exportar resultats i anotar data, servidor, base, versió MySQL i recomptes.
3. Contrastar els resultats amb un esquema vigent i les dades existents, no només amb el nombre de taules de la baseline.
4. Decidir després si toca migració additiva, reparació d'una taula parcial o cap canvi. **Mai** fer `DROP`, sobreescriure taules ni reimportar un greenfield basant-se únicament en aquests inventaris.

`model_calendaris`, `apartats_` i `calendari_moduls` no s'han d'introduir automàticament per una discrepància del recompte. Els diagnostics no decideixen eliminacions de taules llegades.

## Estat de validació

Només comprovació estàtica: scripts de consulta i cap DDL/DML executable. **No s'han executat a `intra_dev` o `web_dev`** en aquesta integració i no es declara que l'esquema real tingui 13, 15 o 81 taules. Aquest lot **no inclou** `CourseChangeReasonProjector`, canvis PHP dels serveis, migració `motiu_canvi` o proves MySQL de la UC-071. La PR #554 continua oberta per aquests treballs.
