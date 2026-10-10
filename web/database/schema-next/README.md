# WEB — esquemes greenfield

**IMPORTANT — revisió 11/10/2026:** l'esquema actual de 81 taules és una **baseline de compatibilitat amb `gestio`**, no la separació funcional final WEB / INTRA / PAY-SIF. `web_dev` és buida segons la responsable: **no importar automàticament les 81 taules com a arquitectura definitiva** fins completar la [revisió de propietat per taula, les referències legacy i els writers](../../../documentacio/05-bases-de-dades/AUDITORIA-SEPARACIO-REAL-BD-WEB-INTRA-SIF-2026-10-11.md). El fitxer de 81 taules segueix sent un candidat transitori per proves de compatibilitat si se n'aprova aquest abast. No s'ha fet DROP/ALTER sobre el servidor.

**Correcció SQL #1253 (10/10/2026):** els scripts d'aquest directori ja NO tenen `COLLATE=latin1_spanish_ci` quan la taula utilitza `utf8mb4`. `calendari_moduls` està exclosa de WEB. **Descarrega la versió corregida de `main`; descarta el ZIP anterior.**


**Promoció futura confirmada:** origen `web_pre` → destí `web`, **només estructura real validada**, sense cap fila de PRE. Exportar i versionar DDL després del postflight; el fitxer actual `web_pre_greenfield_2026-10-10.sql` és **candidat**, no una prova de l'esquema instal·lat. Adaptar explícitament el SQL a `USE web` només quan `web` existeixi i sigui buida. Després, migrar les dades necessàries de `gestio` separadament. [Runbook](../../../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).


Aquests fitxers són l'opció **recomanada per a BDs noves i buides**. No s'ha executat cap SQL al hosting.

| Destí | Fitxer | Taules |
| --- | --- | ---: |
| `web_dev` | [`web_dev_greenfield_2026-10-10.sql`](web_dev_greenfield_2026-10-10.sql) | 81 |
| `web_pre` | [`web_pre_greenfield_2026-10-10.sql`](web_pre_greenfield_2026-10-10.sql) | 81 |

Respecte al dump real `gestio` (80 taules MyISAM) s'han canviat els motors a InnoDB, les codificacions de text a UTF8MB4, els camps de telèfon a VARCHAR(20), el codi postal numèric a text, `factures.import` a DECIMAL(12,2) i el default de data-zero a NULL. S'afegeixen índexs **no únics** i dues taules de bridge cap a SIF (`web_sif_integration_outbox`, `web_sif_resource_link`). Les taules històriques conserven els noms dels camps; no es creen FK als antics enllaços dubtosos.

**No** combinar amb els scripts [bootstrap legacy](../bootstrap/) (80 taules MyISAM). No és segur executar-los contra `gestio`. La futura BD productiva **es dirà `web`** (decisió de la responsable), amb ETL validat des de `gestio`; no es farà un `ALTER` destructiu sobre `gestio`. [Runbook de transició](../../../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).

[Arquitectura, riscos de compatibilitat i passos phpMyAdmin](../../../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md).
