# Migració additiva i de dades **no fiscals** — WEB / GESTIO / INTRA / SIF DDL

**Data:** 29/10/2026 · **Candidata:** PR #1405 · **Main fixat:** `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`.  
**Estat:** preparat offline, no aplicat en MySQL 8, no desplegat, no fusionat amb main.

## Decisió d'abast i frontera UC-011

La responsable reserva el cas d'ús UC-011 a un altre fil. En aquest paquet:
- **NO** migrar `gestio_dev.factures`, `gestio_dev.cobraments`, `gestio_dev.dates_cobraments`, `gestio_dev.bestretes` com a dades ordinàries. Conservar-ne els dumps originals i la traça per a conciliació fiscal/econòmica separada.
- **NO** copiar `gestio.facts_rels` a `web.fact_rels`; ni importar factures, UUID fiscals, cobraments, saldos, hash, registres AEAT o cues a SIF.
- **NO** migrar `calendari_moduls`, `model_calendaris`, `xerrades`; les exclusions són de còpia, no autoritzen DROP a l'origen.
- Sí preparar les **dades no fiscals** d'ensenyament, continguts, inscripcions i els catàlegs comercials WEB, però els camps monetaris històrics a `inscripcions` són informatius, no una ordre al SIF.

## Fitxers additius d'estructura

- [Manifest canònic WEB (26 SQL / SHA de blob exactes)](../../scripts/migration/2026_10_29_nonfiscal_web_canonical_additive_manifest.json).
- [Preflight WEB read-only de les 21 taules i 9 camps absents](../../scripts/migration/2026_10_29_nonfiscal_web_schema_gaps_readonly.sql).
- [Exportador local dels SQL canònics (cap execució)](../../scripts/migration/export_nonfiscal_web_additives_20261029.cjs).
- [Manifest SIF de 145 migracions, 87 sense entrada al ledger del dump](../../scripts/migration/2026_10_29_sif_additive_schema_only_canonical_manifest.json).
- [Consulta SIF de 87 entrades sense ledger](../../sif/database/diagnostics/2026_10_29_missing_87_ledger_readonly.sql).

La font d'autoritat és el fitxer SQL original immutable sota
`web/database/migrations/` o `sif/database/migrations/`, no un
ALTER copiat/renumerat. Els **26** SQL WEB no són 26 operacions
automaticament aplicables: inclouen el singleton `idpag_sequence`
(ja present), triggers, indexos, el SQL obsolet UC-106 i UC-087
amb DDL dinàmic guardat. Executar-los només després de comparar
els seus efectes físics i la procedència.

**INTRA:** 17 taules ja presents en l'export del 28/10; cap nova
taula fiscal ni regla de permisos inventada.  
**GESTIO:** la taula `legacy_facts_rels_snapshot` és staging
exclusivament UC-011 i no s'inclou en aquest lot.
`gestio_dev.estat` encara és MyISAM al dump; conversió només
amb revisió prèvia i aprovació expressa.

## Partició diferencial V4

El paquet V3 contenia 88 SQL històrics i incloïa les quatre taules
econòmiques identificades. Aquesta V4 fixa un SHA del paquet V3,
manté els guardes per PK, comparació d'existents, nombre de files
de l'origen i checksum de dump i els reforça amb
`@PRISMA_NONFISCAL_SCOPE_APPROVED` sense concedir-lo ella mateixa.

| Categoria V4 | SQL | Abast |
| --- | ---: | --- |
| `nonfiscal_core` | **68** | dades no fiscals ordinàries; sempre amb preflight |
| `business_review` | **10** | WEB: inscripcions, tarifes, descomptes, packs, regals/vals, promocions, honoraris, responsables |
| `access_review` | **5** | INTRA: usuaris/rols/apartats/funcionalitats i GESTIO: intranet legacy |
| `engine_review` | **1** | `gestio_dev.estat` requereix InnoDB verificat |
| `excluded_uc011` | **4** | cap fitxer DML a la V4; es reserven per al flux econòmic |

**Total: 84 SQL no fiscals preparats**, no executats.  
Els grups sensibles requereixen variables d'aprovació addicionals a
més del guard de base, hash, motor, PK i conflictes.

El paquet V4 de la conversa (sense dades personals, només SQL i
informes agregats) té SHA-256:
`aff5f291b566ba718fdf1c4b3f5445290a4d510ff283c1eba2ffbb2f657a59a8`.

[Manifest de partició versionat](../../scripts/migration/2026_10_29_nonfiscal_partition_manifest.json) ·
[Generador reproduïble des del V3](../../scripts/migration/build_nonfiscal_partition_20261029.py).

## Diferències de les dades no fiscals en els dumps aportats

La reconciliació offline sobre els **84** mapatges detecta:
- **3.067** claus primàries d'origen absents en els destins;
- **0** claus primàries només en el destí dels mapatges seleccionats;
- **974** candidats de divergència textual en files amb la mateixa PK.

Les 974 diferències no són comprovacions MySQL de col·lació, decimals,
timestamps o NULL. Els SQL refusen insercions si detecten un conflicte
a la taula. No es fan UPDATE massius ni `INSERT IGNORE`.
Els resultats de recompte no certifiquen mai un import correcte.

## Controls i proves

- **8/8 proves Python nadiues PASS** del paquet V4: SHA del V3,
  partició 84+4, checksum individual, fronteres SIF, aprovació
  per categoria, absència dels dumps de dades en el ZIP,
  preflight només lectura i reproducció determinista.
- Els 26 SQL canònics són verificats a l'exportador pel seu
  SHA de Git blob; l'exportador és **plan/build**, mai executa MySQL.
- Els 9 tests purs del planificador de quatre bases i els 4
  del rol es van contrastar en harness JS anterior, no en MySQL.
- **Encara pendents:** MySQL8 real (DDL, triggers, FK, conversió
  MyISAM, comparació material de valors, bloqueig de writers,
  restitució de backups, idempotència i validació funcional).

## Ordre de treball segur

1. Congelar i verificar les fonts `gestio (2).sql` i
   `intranet_prisma (3).sql`, restaurar-les privadament a
   `gestio_snapshot_20261028` i `intranet_snapshot_20261028`.
2. Backup/restore verificats de `web_dev`, `gestio_dev`,
   `intra_dev`. Cap accés al webroot per als SQL/dumps.
3. Executar **només els preflight de lectura**, revisar el ledger
   i aplicar els DDL canònics additius que realment faltin.
4. Comparar els possibles conflictes de les files amb les mateixes
   PK a MySQL; qualsevol conflicte bloqueja la taula sencera.
5. Assajar la partició `nonfiscal_core` en BDs descartables,
   després revisar `business_review`, `access_review` i
   `engine_review` cadascun per separat.
6. Reconciliar i preservar `idpag_sequence`, sense reassignar IDs
   de PACK/GRUP ni activar correus o pagaments.
7. Només amb aprovació i un assaig MySQL complet valorar la
   promoció a DEV. UC-011 es manté independent en l'altre xat.

**NO-GO** per aplicar a DEV/PROD fins a l'evidència anterior.
