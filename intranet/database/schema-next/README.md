# INTRANET — esquemes greenfield

**Revisió 10/10/2026:** s'ha afegit `intra_apartat_permission` (quarta taula nova) i 10 índexs fonamentats en consultes PHP reals. La baseline de 15 taules ja importada a DEV s'ha de complementar amb la [migració additiva](../migrations/2026_10_10_000001_add_apartat_permissions_and_query_indexes_dev.sql); no reiniciar ni reimportar. [Auditoria](../../../documentacio/05-bases-de-dades/AUDITORIA-INTRA-DEV-MOTIU-PERMISOS-INDEXOS-2026-10-10.md).


**Correcció SQL #1253 (10/10/2026):** col·lacions de taula corregides a `utf8mb4_unicode_ci`; `apartats_` i `calendari_moduls` estan excloses d'INTRANET per indicació de la responsable. **Descarta el ZIP anterior.**


Opció **recomanada per a BDs noves i buides**:

| Destí | Fitxer | Taules |
| --- | --- | ---: |
| `intra_dev` | [`intra_dev_greenfield_2026-10-10.sql`](intra_dev_greenfield_2026-10-10.sql) | 16 |
| `intra_pre` | [`intra_pre_greenfield_2026-10-10.sql`](intra_pre_greenfield_2026-10-10.sql) | 16 |

Base estructural: `intranet_prisma` de producció (14 taules MyISAM). Proposta nova: InnoDB + UTF8MB4 i quatre índexs de lectura. Taules noves `intra_user_role`, `intra_role_permission` i `intra_sif_action_journal`: incorporen FK **només entre taules de la intranet** i no hi ha dades, permisos ni workers activats.

El codi històric pot continuar usant els camps CSV de rols; **cal migració de dades i permisos validada abans de fer-los canònics**. No combinar amb [bootstrap MyISAM legacy](../bootstrap/).

[Arquitectura, contracte d'actors/seguretat i fases de migració](../../../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md).
