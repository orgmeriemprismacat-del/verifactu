# INTRANET — esquemes greenfield

**Revisió 11/10/2026 (preval sobre la revisió anterior):** `model_calendaris` no s'utilitza i s'ha exclòs; el nou esquema torna a **15 taules (11 legacy + 4 noves)**. `motiu_canvi` es manté amb sis camps opcionals per correlacionar motiu, actor i esdeveniment SIF. No reimportar aquest SQL si DEV ja conté taules: utilitzar l'[auditoria i migració additiva específica](../../../documentacio/05-bases-de-dades/AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md) després de preflight.


**Revisió 10/10/2026:** s'ha afegit `intra_apartat_permission` (quarta taula nova) i 10 índexs fonamentats en consultes PHP reals. La baseline anterior de 15 taules **amb `model_calendaris` i sense `intra_apartat_permission`** s'ha de complementar amb la [migració additiva](../migrations/2026_10_10_000001_add_apartat_permissions_and_query_indexes_dev.sql); no reiniciar ni reimportar. [Auditoria](../../../documentacio/05-bases-de-dades/AUDITORIA-INTRA-DEV-MOTIU-PERMISOS-INDEXOS-2026-10-10.md).


**Correcció SQL #1253 (10/10/2026):** col·lacions de taula corregides a `utf8mb4_unicode_ci`; `apartats_` i `calendari_moduls` estan excloses d'INTRANET per indicació de la responsable. **Descarta el ZIP anterior.**


Opció **recomanada per a BDs noves i buides**:

| Destí | Fitxer | Taules |
| --- | --- | ---: |
| `intra_dev` | [`intra_dev_greenfield_2026-10-10.sql`](intra_dev_greenfield_2026-10-10.sql) | 15 |
| `intra_pre` | [`intra_pre_greenfield_2026-10-10.sql`](intra_pre_greenfield_2026-10-10.sql) | 15 |

Base estructural: `intranet_prisma` de producció (14 taules MyISAM). Proposta nova: InnoDB + UTF8MB4 i quatre índexs de lectura. Taules noves `intra_user_role`, `intra_role_permission` i `intra_sif_action_journal`: incorporen FK **només entre taules de la intranet** i no hi ha dades, permisos ni workers activats.

El codi històric pot continuar usant els camps CSV de rols; **cal migració de dades i permisos validada abans de fer-los canònics**. No combinar amb [bootstrap MyISAM legacy](../bootstrap/).

[Arquitectura, contracte d'actors/seguretat i fases de migració](../../../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md).


## Notificacions SIF → INTRANET (PR #609, pendent)

L'esquema base existent s'ha de preservar. Les taules `notificacions` i `notificacions_usuaris` ja consten importades a `intra_dev`, segons l'export revisat: **no tornar a executar** `intranet/database/migrations/2026_10_11_000003_add_notificacions_and_recipients_dev.sql` sobre aquesta BD. El SQL es conserva per a instal·lacions buides/no inicialitzades i només després de preflight DDL. Confirmar postflight, rols, HMAC i proves E2E abans d'activar els flags. No confondre importació de DDL amb sincronització funcional verificada.
