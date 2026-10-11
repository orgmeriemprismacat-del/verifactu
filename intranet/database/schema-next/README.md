# INTRANET — esquemes greenfield

**Ampliació notificacions 11/10/2026:** es manté el greenfield base amb **15 taules**. Per a una `intra_dev` ja creada, afegir **sense reimportar** les 2 taules acordades `notificacions` i `notificacions_usuaris` amb [la migració additiva](../migrations/2026_10_11_000003_add_notificacions_and_recipients_dev.sql). Total objectiu després de la migració: **17 taules**. Vegeu [titularitat SIF/intranet, riscos, preflight i pendent backend](../../../documentacio/05-bases-de-dades/NOTIFICACIONS-INTRANET-I-SIF-2026-10-11.md). No s'ha executat SQL ni s'han activat notificacions en viu.\n\n**Revisió 11/10/2026 (preval sobre la revisió anterior):** `model_calendaris` no s'utilitza i s'ha exclòs; el nou esquema torna a **15 taules (11 legacy + 4 noves)**. `motiu_canvi` es manté amb sis camps opcionals per correlacionar motiu, actor i esdeveniment SIF. No reimportar aquest SQL si DEV ja conté taules: utilitzar l'[auditoria i migració additiva específica](../../../documentacio/05-bases-de-dades/AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md) després de preflight.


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
