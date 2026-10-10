# INTRANET — esquemes greenfield

Opció **recomanada per a BDs noves i buides**:

| Destí | Fitxer | Taules |
| --- | --- | ---: |
| `intra_dev` | [`intra_dev_greenfield_2026-10-10.sql`](intra_dev_greenfield_2026-10-10.sql) | 17 |
| `intra_pre` | [`intra_pre_greenfield_2026-10-10.sql`](intra_pre_greenfield_2026-10-10.sql) | 17 |

Base estructural: `intranet_prisma` de producció (14 taules MyISAM). Proposta nova: InnoDB + UTF8MB4 i quatre índexs de lectura. Taules noves `intra_user_role`, `intra_role_permission` i `intra_sif_action_journal`: incorporen FK **només entre taules de la intranet** i no hi ha dades, permisos ni workers activats.

El codi històric pot continuar usant els camps CSV de rols; **cal migració de dades i permisos validada abans de fer-los canònics**. No combinar amb [bootstrap MyISAM legacy](../bootstrap/).

[Arquitectura, contracte d'actors/seguretat i fases de migració](../../../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md).
