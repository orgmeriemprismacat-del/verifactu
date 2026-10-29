# Pla de migració per taula i columna

Classificació segons decisions, codi consumidor i esquemes privats pinats. Preparació; cap SQL executat ni aplicació a DEV.

Taules: 95/95. Camps: 903/903.

| Origen | Classe | Destins | Camps classificats | Estat |
|---|---|---|---:|---|
| gestio.acredit_cdd | COPY | web_dev.acredit_cdd | 5/5 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.amigable | COPY | web_dev.amigable | 6/6 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.aobservacions | COPY | gestio_dev.aobservacions | 6/6 | REVIEW |
| gestio.articles | COPY | web_dev.articles | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.aula | COPY | web_dev.aula | 16/16 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.bestretes | COPY | gestio_dev.bestretes | 7/7 | REVIEW |
| gestio.calendari_moduls | EXCLUDE |  | 7/7 | EXCLUDED_WITH_SOURCE_CUSTODY |
| gestio.calendaris | COPY | gestio_dev.calendaris | 4/4 | REVIEW |
| gestio.canonica | COPY | web_dev.canonica | 2/2 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.cobraments | COPY | gestio_dev.cobraments | 16/16 | REVIEW |
| gestio.codis_errors_web | COPY | web_dev.codis_errors_web | 4/4 | REVIEW |
| gestio.collaboradors | COPY | web_dev.collaboradors | 21/21 | REVIEW |
| gestio.contacte | COPY | web_dev.contacte | 12/12 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.contingut | COPY | web_dev.contingut | 3/3 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.curs | COPY | web_dev.curs | 23/23 | REVIEW |
| gestio.cursives | COPY | web_dev.cursives | 2/2 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.cursos | COPY | web_dev.cursos | 34/34 | REVIEW |
| gestio.dates_cobraments | COPY | gestio_dev.dates_cobraments | 7/7 | REVIEW |
| gestio.descomptes | COPY | web_dev.descomptes | 14/14 | REVIEW |
| gestio.descomptes_grup | COPY | web_dev.descomptes_grup | 10/10 | REVIEW |
| gestio.estat | COPY | gestio_dev.estat | 5/5 | REVIEW |
| gestio.events | COPY | web_dev.events | 6/6 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.facts_rels | REVIEW | gestio_dev.legacy_facts_rels_snapshot, sif_dev.fact_rels, web_dev.fact_rels | 10/10 | REVIEW |
| gestio.factures | OWNER_HANDOFF | gestio_dev.factures, sif_dev.factura, sif_dev.factura_linia, sif_dev.fact_rels, sif_dev.historical_invoice_legacy_coverage, sif_dev.factura_rectificacio, sif_dev.factura_documents, web_dev.fact_rels | 24/24 | OWNER_CONTROLLED_REVIEW |
| gestio.faq | COPY | web_dev.faq | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.festius_dates | COPY | web_dev.festius_dates | 6/6 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.festius_text | COPY | web_dev.festius_text | 3/3 | REVIEW |
| gestio.filtres | COPY | web_dev.filtres | 11/11 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.gtafs_subv | COPY | web_dev.gtafs_subv | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.head | COPY | web_dev.head | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.honoraris | COPY | web_dev.honoraris | 14/14 | REVIEW |
| gestio.imatges | COPY | web_dev.imatges | 4/4 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.info_pack | COPY | web_dev.info_pack | 24/24 | REVIEW |
| gestio.info_taller | COPY | web_dev.info_taller | 14/14 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.informacio | COPY | web_dev.informacio | 23/23 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.informe_tutor | COPY | gestio_dev.informe_tutor | 15/15 | REVIEW |
| gestio.inscripcions | COPY | web_dev.inscripcions | 50/50 | REVIEW |
| gestio.inscripcions_reptes | COPY | web_dev.inscripcions_reptes | 15/15 | REVIEW |
| gestio.intranet | EXCLUDE |  | 8/8 | EXCLUDED_WITH_SOURCE_CUSTODY |
| gestio.jornades | COPY | web_dev.jornades | 37/37 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.keywords | COPY | web_dev.keywords | 6/6 | REVIEW |
| gestio.mailing | COPY | web_dev.mailing | 4/4 | REVIEW |
| gestio.mailing_centres | COPY | gestio_dev.mailing_centres | 2/2 | REVIEW |
| gestio.mailing_trobades | COPY | gestio_dev.mailing_trobades | 5/5 | REVIEW |
| gestio.mesos | COPY | gestio_dev.mesos | 4/4 | REVIEW |
| gestio.meta | COPY | web_dev.meta | 4/4 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.model_calendaris | EXCLUDE |  | 7/7 | EXCLUDED_WITH_SOURCE_CUSTODY |
| gestio.nivells | COPY | web_dev.nivells | 5/5 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.og | COPY | web_dev.og | 9/9 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.packs | COPY | web_dev.packs | 6/6 | REVIEW |
| gestio.pagina | COPY | web_dev.pagina | 8/8 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.params | REVIEW | web_dev.params | 6/6 | REVIEW |
| gestio.perfils | COPY | web_dev.perfils | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.perfils_list | COPY | web_dev.perfils_list | 5/5 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.personal | COPY | web_dev.personal | 22/22 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.poblacions | COPY | web_dev.poblacions | 4/4 | REVIEW |
| gestio.poblacions_antic | COPY | web_dev.poblacions_antic | 7/7 | REVIEW |
| gestio.poblacions_validar | COPY | web_dev.poblacions_validar | 4/4 | REVIEW |
| gestio.preu | COPY | web_dev.preu | 5/5 | REVIEW |
| gestio.promocions | COPY | web_dev.promocions | 15/15 | REVIEW |
| gestio.provincies | COPY | web_dev.provincies | 4/4 | REVIEW |
| gestio.recent_titulat | COPY | web_dev.recent_titulat | 4/4 | REVIEW |
| gestio.regal | COPY | web_dev.regal | 21/21 | REVIEW |
| gestio.rel_cuho | COPY | web_dev.rel_cuho | 4/4 | REVIEW |
| gestio.reptes | COPY | web_dev.reptes | 11/11 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.reptes_enquestes | COPY | web_dev.reptes_enquestes | 7/7 | REVIEW |
| gestio.respGrups | COPY | web_dev.respGrups | 11/11 | REVIEW |
| gestio.revisio_tutor | COPY | gestio_dev.revisio_tutor | 12/12 | REVIEW |
| gestio.sessions_sincrones | COPY | web_dev.sessions_sincrones | 8/8 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.sinonims | COPY | web_dev.sinonims | 6/6 | REVIEW |
| gestio.slider | COPY | web_dev.slider | 13/13 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.sortejos | COPY | web_dev.sortejos | 5/5 | REVIEW |
| gestio.suspesos | COPY | gestio_dev.suspesos | 4/4 | REVIEW |
| gestio.temes | COPY | web_dev.temes | 4/4 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.textos | COPY | web_dev.textos | 5/5 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.tramitsDep | COPY | web_dev.tramitsDep | 6/6 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.trobades | COPY | web_dev.trobades | 18/18 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.twitter | COPY | web_dev.twitter | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.vals | COPY | web_dev.vals | 6/6 | REVIEW |
| gestio.videos | COPY | web_dev.videos | 4/4 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.xerrades | EXCLUDE |  | 3/3 | EXCLUDED_WITH_SOURCE_CUSTODY |
| intranet_prisma.apartats | COPY_AND_DERIVE | intra_dev.apartats, intra_dev.intra_apartat_permission | 11/11 | REVIEW |
| intranet_prisma.apartats_ | EXCLUDE |  | 11/11 | EXCLUDED_WITH_SOURCE_CUSTODY |
| intranet_prisma.calendari_moduls | EXCLUDE |  | 7/7 | EXCLUDED_WITH_SOURCE_CUSTODY |
| intranet_prisma.codis_errors_intranet | COPY | intra_dev.codis_errors_intranet | 4/4 | REVIEW |
| intranet_prisma.entitats | COPY | intra_dev.entitats | 8/8 | REVIEW |
| intranet_prisma.entitats_resp | COPY | intra_dev.entitats_resp | 8/8 | REVIEW |
| intranet_prisma.funcionalitats | COPY_AND_DERIVE | intra_dev.funcionalitats, intra_dev.intra_role_permission | 9/9 | REVIEW |
| intranet_prisma.model_calendaris | EXCLUDE |  | 7/7 | EXCLUDED_WITH_SOURCE_CUSTODY |
| intranet_prisma.motiu_canvi | COPY | intra_dev.motiu_canvi | 6/6 | REVIEW |
| intranet_prisma.params | COPY | intra_dev.params | 6/6 | REVIEW |
| intranet_prisma.pendents | COPY | intra_dev.pendents | 12/12 | REVIEW |
| intranet_prisma.rols | COPY | intra_dev.rols | 3/3 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| intranet_prisma.usuaris | COPY_AND_DERIVE | intra_dev.usuaris, intra_dev.intra_user_role | 11/11 | REVIEW |
| intranet_prisma.xarxes_dates | COPY | intra_dev.xarxes_dates | 6/6 | REVIEW |

## Ordre de treball

1. **CLASSIFY_AND_VERIFY_EVIDENCE** — Classify every original table and column against approved decisions, physical schemas and canonical consumer code. Stop for any blocker.
2. **PREPARE_ADDITIVE_STRUCTURE** — Review physical WEB/INTRA contracts, GESTIO engine and IDPAG guards, SIF canonical pending phases. No bootstrap/replay of populated destination and no manual ledger.
3. **DIRECT_COPY_NONFISCAL** — Prepare/dry-run/apply reviewed PK-preserving missing rows; keep divergent tables in review and verify original IDs/values. Credentials/configuration use explicitly inert/reviewed projection.
4. **TARGET_RBAC_ONE_TO_MANY** — Re-export actual populated target, split known legacy role tokens with existing owner script and explicit permission-meaning review; do not generate grants from unknown roles.
5. **HISTORICAL_COMMERCIAL_EVIDENCE_REVIEW** — Keep legacy commercial fields and evidence. Derive only rules explicitly supported by original frozen evidence; runtime-only snapshots/outboxes/intents receive no fabricated history.
6. **UC011_OWNER_HANDOFF** — Export and reconcile original invoice IDs with existing SIF UUID/lines/claims/documents through PR870 owner; no second importer, historical modification, payment/fiscal hash or AEAT synthesis.
7. **POSTFLIGHT_AND_REPORT** — Verify counts, exact values, lineage/orphans, journal replay and excluded/conflicted rows. Keep environment functional validation and future controlled application separate.

## Bloquejos de classificació

Cap camp o taula d’origen sense classificació acreditada. Això no autoritza importar ni activar circuits.

## Revisions i DDL pendent

- `NEW_MODEL_WITHOUT_CANONICAL_DDL:web_dev.subscriptors`
- `TARGET_DDL_PENDING:gestio_dev.legacy_facts_rels_snapshot`
- `TARGET_DDL_PENDING:sif_dev.historical_invoice_legacy_coverage`

El JSON associat conserva totes les correspondències camp a camp, els grups de derivació, els camps nous que es deixen per defecte/NULL, i els SHA de les fonts i evidències. Cap valor de files ni ruta privada s’hi publica.
