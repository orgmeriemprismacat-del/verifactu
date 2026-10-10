# WEB DEV — canvis d'esquema necessaris i ordre segur

**ACTUALITZACIÓ 11/10/2026 (preval sobre el diagnòstic anterior):** la responsable confirma que `web_dev` està buida i ha recordat l'acord de separació del model WEB. L'esquema de **81 taules és de compatibilitat legacy, no el model depurat definitiu**. Abans d'importar-lo, classificar taules/writers i aprovar si es farà un bootstrap transitori o el model WEB segregat. Vegeu [l'auditoria específica de separació WEB/INTRA/SIF](AUDITORIA-SEPARACIO-REAL-BD-WEB-INTRA-SIF-2026-10-11.md). No s'han executat DDL sobre `web_dev`.

Data: 2026-10-11. **WEB físic NO AUDITAT:** només hem rebut el diagnòstic real d'`intra_dev` (13 taules). No s'ha comunicat el resultat de `web_dev`.

## Comprovació física inicial

Executar, a phpMyAdmin del servidor WEB, el [diagnòstic de només lectura](../../web/database/diagnostics/2026_10_11_web_dev_inventory_readonly.sql) sobre `web_dev`. Conservar els resultats de `total_tables`, `missing_table`, `unexpected_table`, `missing_index`, tipus de camps i claus. **Abans de fer DDL, exportar una còpia de l'estat físic** si hi ha dades/taules. Si la BD encara s'està important, esperar i inventariar després.

- **BD realment buida (0 taules):** un sol import del [greenfield WEB DEV corregit](../../web/database/schema-next/web_dev_greenfield_2026-10-10.sql) (81 taules, sense dades), seguit del postflight global. No combinar mai amb bootstrap legacy.
- **BD parcialment o totalment creada:** **NO executar tot el greenfield**; construir la migració additiva a partir de l'inventari de noms, columnes i índexs reals, sense DROP ni recreacions.
- **BD amb 81 taules:** no aplicar automàticament res; comprovar noms, definicions, índexs i claus. El recompte no prova la conformitat.

## Què incorpora el model nou WEB (canvis preparats a GitHub; no confirmats físicament)

| Àmbit | Delta previst | Observacions |
| --- | --- | --- |
| Taules | 79 legacy + `web_sif_integration_outbox` + `web_sif_resource_link` = **81** | `calendari_moduls` exclosa per no ús |
| Motor i text | InnoDB i `utf8mb4_unicode_ci` | Verificar joins/codis i compatibilitat de dades abans del cutover |
| `inscripcions` | `TELEFON VARCHAR(20)`; índexs `idx_insc_idpag`, `idx_insc_fact_rel`, `idx_insc_date`, `idx_insc_baixa` | Web conserva identitat, matrícula i dades acadèmiques |
| `factures` (legacy) | `import DECIMAL(12,2)`; `idx_fact_rel`, `idx_fact_order`, `idx_fact_series` | **No** converteix la taula legacy en emissor fiscal; el SIF ho és |
| `facts_rels` (legacy) | `idx_factrel_id`, `idx_factrel_group`, `idx_factrel_visible` | No afegir PK/UNIQUE a `ID` sense verificar dades |
| Altres índexs | `packs`: 1; `regal`: 2; `promocions`: 1; `recent_titulat`: 1; `descomptes`: 1; `info_pack`: 1 | 17 índexs secundaris no únics en total sobre taules legacy |
| Tipus addicionals | `contacte.CP` es fa text; `festius_dates.DATAF` permet NULL; telèfons numèrics es fan text on correspon | Validar writers/lectors PHP/JS i zeros inicials |
| Integració SIF | `web_sif_integration_outbox`: estat, hash de snapshot, idempotència/reintents. `web_sif_resource_link`: mapa `source_id`→`SIF_RESOURCE_UUID` | Sense FK física WEB→SIF ni duplicar el llibre monetari; **workers encara no activats** |

Índexs addicionals dels bridges: `uq_web_sif_outbox_uuid`, `uq_web_sif_outbox_idempotency`, `idx_web_sif_outbox_queue`, `idx_web_sif_outbox_source`, `uq_web_sif_resource_link`, `idx_web_sif_resource_reverse`. El diagnòstic compara **17 + 6 = 23 noms**; comprovar igualment composició i unicitat al postflight.

## Canvi de curs (UC-071): propietat per base de dades

- **WEB `inscripcions`**: inscripció d'origen/destinació i curs; `IDPAG`, vinculacions/estat acadèmic legacy. Cap `motiu_canvi` aquí.
- **SIF `course_change_event`**: motiu canònic, actor iniciador, fases, UUID, operació fiscal/econòmica; gestionar fons i rectificatives al SIF, no a WEB.
- **INTRA `motiu_canvi`**: projecció administrativa referenciada per UUID quan SIF ha confirmat `COMPLETED`.
- `TYPE_CANVI` i `TYPE_CANVI2` són camps històrics **opcionales** a la INTRA; l'endpoint UC-071 contrastat només envia el text `motiu`. No hi ha cap obligació ni mapatge acreditat d'aquests dos codis per al nou canvi de curs. `DETAILS` sí que és la descripció del motiu. Abans de suprimir definitivament camps antics, cal una cerca completa de codi, documentació i dades històriques.

## Pendent d'aclarir

El greenfield WEB **conté** `model_calendaris`. A INTRANET s'ha exclòs per confirmació de no ús; encara no hi ha una comprovació completa dels consumidors WEB que acrediti eliminar-la també de `web_dev`. No es recomana un `DROP`; revisar abans d'emetre una nova baseline.

## Ordre

1. Diagnòstic WEB read-only i còpia de seguretat si escau.
2. Contrastar noms, índexs, col·lacions i tipus reals; decidir greenfield **només si 0 taules**, o SQL additiu de recuperació si ja n'hi ha.
3. Aplicació a DEV i postflight; provar registre d'inscripció, dades personals, descomptes/packs, canvi de curs, idempotència i factures/flux SIF.
4. Només després validar `web_pre` i l'eventual futura `web`; **no tocar `gestio` productiva** ni `factures` PAY.

**Estat:** documentació i diagnòstic preparats a PR #554; sense cap mutació sobre `web_dev`, `web_pre` ni producció.
