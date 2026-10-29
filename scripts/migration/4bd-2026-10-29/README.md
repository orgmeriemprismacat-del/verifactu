# Migracions incrementals reproduïbles — quatre BDs (2026-10-29)

**Estat real:** IMPLEMENTAT EN PR #1410; no integrat a main, sense importació en cap MySQL real, sense QA E2E. La migració **no** és una reinstal·lació greenfield. Codi i SQL al repo; fitxers generats amb dades privades **fora** de GitHub.

## Fonts originals i fronteres

Orígens: `gestio (2).sql`, `web_dev (5).sql`, `gestio_dev (5).sql`, `intra_dev (2).sql`, `intranet_prisma (3).sql`, `sif_dev (5).zip`. Només els SHA-256 d'aquests sis dumps s'han versionat a [source_snapshots_2026_10_29.json](source_snapshots_2026_10_29.json); els registres reals no són al repo.

- WEB: `web_dev` (inscripcions/catàleg/preus/curs/pack/grup/outbox).
- GESTIO: `gestio_dev` (14 taules legacy administratives/històriques; staging `legacy_facts_rels_snapshot` opcional).
- INTRA: `intra_dev` (17 taules actuals amb els sis mòduls nous; 10 DDL UC130 **candidats** separats).
- SIF: `sif_dev` (factures, cobraments, hashes, fiscalitat, cua AEAT, documentació). **Mai INSERT directe des de gestio.factures**, ni es repeteixen hashes/UUID.
- Excloses dels traspassos: `calendari_moduls`, `model_calendaris`, `xerrades` a GESTIO, i `apartats_`/`calendari_moduls`/`model_calendaris` a INTRA.

## Fitxers executables i generadors versionats

| Àmbit | Fitxers canònics |
|---|---|
| WEB estructura | `web_dev/01_additive_new_tables_core.sql`, `02_additive_new_tables_commercial.sql`, `03_additive_group_quote_snapshot.sql`, `04_additive_columns.sql`: **21 CREATE i 9 columnes**, amb l'ampliació de DNI quan escau |
| WEB optatius propietaris | `web_dev/05_temporal_snapshot_immutable_triggers_REVIEW.sql` i `06_uc091_group_tier_index_REVIEW.sql`: **només amb DBA/owner i preflight** |
| WEB + GESTIO dades | `generate_private_commercial_delta.py` i `verified_pk_map.json`: només PK absents, INSERT amb `NOT EXISTS` i recompte. Registres preexistents, divergents o sense PK no es modifiquen |
| GESTIO estructura | `gestio_dev/01_optional_legacy_facts_rels_staging.sql`; font gestio.facts_rels del dump sense registres |
| INTRA dades | `generate_private_intra_delta.py`: 8 taules legacy + `motiu_canvi` si té files; 32 usuaris amb `PASSWORD=''`; 39 params amb `VALOR=''`; ACL normalitzades sense rols inventats |
| INTRA checks | `intranet/database/migrations/2026_10_29_000004_intra_dev_constraints_CANDIDATE.sql` (5 CHECK a contrastar en el destí) |
| INTRA UC130 | `intra_dev/09_uc130_10_tables_ADDITIVE_REVIEW_ONLY.sql`: 10 taules comercials candidatures, **no activació**, sense records retrospectius |
| SIF migracions | `sif/database/migrations/`: **146 fitxers canònics en aquesta PR**, incloent `2026_10_29_000001_reconcile_existing_dashboard_checks.sql`; 58 registrats al dump i 88 pendents de conciliació |
| SIF comprovacions | `sif_dev/audit_dump_ledger.py`, `prepare_pending_migrations.py`, `02_pending_87_schema_preflight_readonly.sql` (els 87 previs; el nou CHECK s'afegeix a la branca), `migration_ledger_gap_2026_10_28.json`, `pending_ddl_effects_2026_10_29.json` |
| Postflight | `00_prepostflight_readonly.sql` i `intranet/database/diagnostics/2026_10_29_intra_dev_*`; proves `test_private_delta_generators.py` |

**Les 88 migracions SIF pendents ja són al repositori** a `sif/database/migrations/`; no es dupliquen en un segon arbre SQL. L'eina `prepare_pending_migrations.py` fixa el SHA-256 de cadascun i en genera l'ordre d'aplicació en un manifest privat, sense executar res. El runner canònic verifica també els hashes de les 58 existents.

## Regenerar deltes privats des de GitHub

Amb Python 3.11+ al **teu ordinador** o en un entorn local aïllat, des de l'arrel del checkout de la PR, amb els sis dumps descarregats a una carpeta **fora del repo**:

```shell
python3 scripts/migration/4bd-2026-10-29/generate_private_commercial_delta.py \
  --source-gestio "/privat/gestio (2).sql" \
  --web-dev "/privat/web_dev (5).sql" \
  --gestio-dev "/privat/gestio_dev (5).sql" \
  --out-private "/privat/resultats/comercial" --confirm-private-output

python3 scripts/migration/4bd-2026-10-29/generate_private_intra_delta.py \
  --intranet-original "/privat/intranet_prisma (3).sql" \
  --intra-dev "/privat/intra_dev (2).sql" \
  --out-private "/privat/resultats/intra" --confirm-private-output

python3 scripts/migration/4bd-2026-10-29/sif_dev/prepare_pending_migrations.py \
  --checkout . --sif-dump-zip "/privat/sif_dev (5).zip" \
  --out-manifest "/privat/resultats/sif_pending_order.json"
```

Els generadors comproven els SHA256 originals; si els dumps han canviat, **aturen** el procés per exigir una nova instantània i una nova conciliació. `generate_private_intra_delta.py` acaba les cinc fases de dades en ROLLBACK per defecte. **NO** canviar-lo automàticament a COMMIT; importar i validar taules pares, FKs, permisos i la compatibilitat MySQL primer. El flag `--allow-historical-zero-dates` requereix assaig MySQL8 isolat i aprovació de la política de dates.

## Ordre de migració condicionada a preflight (cap execució automàtica)

1. Inventari + backup immutable dels quatre esquemes; confirmar noms físics, engines, permisos, hashes, diferències en camps compartits i aïllament SMTP/Redsys/AEAT. **No usar credencials productives al DEV.**
2. WEB: comprovar absència de les 21 taules i nou camps; provar els 4 SQL exactes en clon MySQL8; triggers/índexs només després dels preflights propietaris. Migrar PK absents amb deltes privats regenerats; revisar 7 files `reptes_enquestes` sense PK i NO tocar l'`estat` duplicat.
3. GESTIO: confirmar que les 14 taules hi són; staging només si manca i és necessària; aplicar deltes privats un cop validats; 5 files `informe_tutor` sense PK es mantenen REVIEW_ONLY.
4. INTRA: importer 8 taules històriques + 32 usuaris inerts + params de DEV desactivats. Aplicar les tres taules d'ACL després de verificar `rols.ID`, les autoritzacions i l'actor. **Rols 10/11/12/72 sense catàleg**, camps amb separadors buits, no es concedeixen; revisar-los abans d'activar RBAC. Deixar `intra_sif_action_journal` i notificacions sense seed fals; UC130 DDL és fase independent i candidata.
5. SIF: **no reinstal·lar 95 taules ni copiar factures històriques**. Executar auditor offline de 58 hashes, els 88 pendents i les col·lisions; el panell SIF físic té cinc taules preexistents amb vuit CHECK de la definició canònica que falten en el dump; nova migració additiva tardana per reconciliar-les. Mai marcar `sif_schema_migration` a mà. Després de proves i autorització, fer servir `MigrationRunner` i executar els SQL canònics en ordre. DDL MySQL fa COMMIT implícit.
6. Validar idempotència, FK, unicitat, saldo/no doble cobertura, HTML/PDF/QR, cadena fiscal, AEAT outbox i els flows CURS/PACK/GRUP en un entorn descartable. Després reproduir a DEV; mai activar endpoints bancaris o AEAT reals per omissió.

## Bloquejos reals que resten

- **SIF**: 58/146/88, 74 taules que no són al dump (abans del nou CHECK), cinc taules del panell ja presents sense vuit CHECK, set columnes crítiques encara absents. Proves MySQL8 i hashes del runner pendents.
- **UC011**: 499 claus de document a GESTIO sense parella al SIF, 18 al SIF sense GESTIO i 13 claus conflictuoses; no s'autoritzen INSERT fiscals ni rectificatives sense original verificat. El SIF ja conté 63.977 factures HISTORICAL/NO_VERIFACTU i WEB ja enllaça aquests mateixos UUID.
- **WEB**: 118.621 inscripcions compartides amb `TELEFON` divergent; no sobreescriure possibles dades anonimitzades o corregides a DEV. Els fitxers de dades generen només PK absents.
- **INTRA**: cinc CHECK i permisos ACL no activats, dates zero històriques que necessiten política MySQL, credencials i params de DEV no són les reals; comprovar permisos abans de login i notificacions.
- **UC130**: deu CREATE preparats però condicionats al contracte/permís/runtime owner de la UC.

### Estat contractual

**Codi implementat en PR / DDL preparat** ≠ **proves MySQL superades** ≠ **dades importades** ≠ **integració a main**. Quan existeixin proves MySQL de clon, resultat postflight i autorització, es podrà donar el GO operatiu. Les migracions fiscals i econòmiques no s'han executat en el hosting.

