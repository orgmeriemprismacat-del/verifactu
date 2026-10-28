# Migració incremental 4 BD · DEV · 29/10/2026

**ESTAT: SQLS ADDITIUS PREPARATS EN BRANCA / NO APLICATS / NO MERGE.**  
Repo baseline: `main` @ `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Fonts: exports phpMyAdmin 28/10/2026 de `web_dev`, `gestio_dev`, `sif_dev` i `intra_dev`, l'export històric `gestio` i una còpia estructural `intranet_prisma`.  
No es converteix una base amb dades en una instal·lació greenfield; **no s'ha executat SQL contra els servidors**.

## Mapatge definitiu d'origen

`gestio` original té 81 taules. Mapa: **63 → WEB_DEV, 14 → GESTIO_DEV, 1 `facts_rels` → staging opcional, 3 excloses** (`calendari_moduls`, `model_calendaris`, `xerrades`). El `65 WEB` del manifest 11/10 incorporava per error dues taules tècniques que no pertanyen a la font (`web_sif_integration_outbox` i `web_sif_resource_link`). No sobreescriure'l: aquest manifest és una nova versió per dades existents. Vegeu [manifest_incremental.json](manifest_incremental.json).

Actualment l'export de WEB_DEV té 68 taules (inclou `estat`, també a GESTIO_DEV). **No eliminar ni migrar `web_dev.estat`** sense identificar els lectors/escriptors. El pont `web_dev.fact_rels` no es copia de l'antic `gestio.facts_rels`.

## Esquema WEB_DEV · 21 taules i 9 columnes pendents

Els fitxers `web_dev/01` (nucli), `02` (comercial/descomptes/documentació), `03` (UC091) i `04` (9 columnes) agreguen **exactament el DDL canònic ja present a `web/database/migrations`**. No són un segon model, ni un runner idempotent. Se n'ha exclòs el DDL de `2026_10_17_uc106_verified_campus_binding.sql`: és obsolet, fet documentat al mateix fitxer canònic. També s'exclouen per revisió separada el trigger `2026_10_17_course_enrollment_temporal_immutability.sql` i l'índex candidat `2026_10_24_uc091_group_tier_lookup_index.sql` (cal comparar índexs i `EXPLAIN`).

**STOP** si qualsevol taula del paquet ja existeix, o si les 9 columnes no coincideixen amb les absències del preflight. Els fitxers són una compilació preparada **per aquest snapshot concret**: no executar després les fonts individuals, ni a l'inrevés, sense reconciliar DDL i dependències. Preparar còpia de seguretat i provar en una BD MySQL 8 descartable abans d'usar el DEV real.

`web_dev.inscripcions`: `USOC_PAYMENT_MODEL`, `TIPUS_DOCUMENT`, `PAIS_EMISSOR_DOCUMENT`, ampliació protegida de DNI segons UC087.  
`web_dev.descomptes`: cinc columnes USOC.  
`web_dev.web_sif_integration_outbox`: `SOURCE_SNAPSHOT_JSON`.

## GESTIO_DEV · estructures i dades

Les 14 taules comercials/històriques de destinació ja existeixen. El fitxer `gestio_dev/01_optional_legacy_facts_rels_staging.sql` crea **únicament si cal** el staging utilitzat per UC011, sobre estructura de `main`; l'export `gestio.facts_rels` té 0 files. La taula `factures` de GESTIO no és el generador de factures noves del SIF.

**Revisió ampliada de taules sense PK a origen:** `web_dev.reptes_enquestes.ID` i `gestio_dev.informe_tutor.id` són únics a ambdós exports. Per això s'han preparat 7 i 5 INSERT addicionals en dos fitxers **REVIEW_ONLY** del paquet privat (no dins de les 287+945 automàtiques). No executar-los sense revisió de la unicitat i de concurrència del MySQL viu. `info_pack`: 41/41 IDs sense diferències. Si tots aquests controls són positius, el total de files d'origen absents en DEV passa a **294 WEB i 950 GESTIO**, sense UPDATE dels conflictes.


El contrast complet per PK dels dumps del 28/10 genera INSERT de les **PK absents**: **287 WEB** i **945 GESTIO**, amb zero UPDATE/DELETE; conserva les dades canviades a DEV. Els SQL de dades contenen dades personals i **no es versionen a GitHub**; es lliuren només com a paquet privat separat. Hi ha 120.060 files WEB i 42 GESTIO amb la mateixa PK però contingut comparat diferent; **cap UPDATE automàtic**. Les taules `web_dev.reptes_enquestes`, `gestio_dev.informe_tutor` i `web_dev.info_pack` requereixen revisió d'identitat/clau abans de backfill. El resultat dels scripts generats no acredita encara independència referencial MySQL ni compatibilitat dels writers.

## SIF_DEV · mantenir la cadena fiscal, NO reconstruir

L'export SIF presenta 95 taules; el registre `sif_schema_migration` conté **58 fitxers** del tall, mentre `main` en conté **145**: 87 noms encara no registrats, llistats a `sif_dev/migration_ledger_gap_2026_10_28.json`. La comparació és de **noms**, no d'hashes ni d'aplicabilitat; no executar les 87 migracions directament ni registrar-les manualment. Utilitzar `MigrationRunner::inspect()`, el hash SHA256 exacte, preflights UC010/UC011 i reconciliació de schema per taula.

Detecció de **7 columnes mancants** fora del cas especial `course_change_event` (`RELEASE_ID`, 2 refs d'invoice al llibre de fons, cancel·lació de notifications, dos active keys). Reutilitzar les migracions canòniques específiques, no fer ALTER d'urgència en paral·lel al ledger.

**Bloqueig crític:** `sif_dev.course_change_event` existent té `UUID_EVENT` com a PK, `SOURCE_COURSE`, `TARGET_COURSE`, `PREVIEW_JSON` i el contracte d'orquestració; una descripció de DDL antiga presenta altres 14 camps. No afegir-los mecànicament ni canviar la PK; revisar el servei actual, la procedència i l'estat de les migracions.

Factures històriques: només UC011 amb revisió i `HISTORICAL/NO_VERIFACTU` quan pertoqui; **mai INSERT directe de `gestio.factures` a `sif.factura`**, ni crear hashes/registre AEAT ficticis, ni copiar diners de WEB a SIF.

## INTRA_DEV · 17 taules, dades encara sense font autoritzada

L'export actual ja conté `notificacions`, `notificacions_usuaris`, `intra_user_role`, `intra_role_permission`, `intra_apartat_permission` i `intra_sif_action_journal`. L'export històric `intranet_prisma` aportat és **només DDL (sense INSERT)**, igual que `intra_dev`; no es poden reconstruir automàticament usuaris, rols, permisos i notificacions. El `intra_dev/00_preflight_backfill_readonly.sql` localitza files absents d'assignacions i dades per a una conciliació posterior, sense llavors fictícies. Es manté `motiu_canvi`. Les tres taules antigues `apartats_`, `calendari_moduls`, `model_calendaris` queden fora del pla.

El material `intranet/database/schema-candidates/uc130_*.sql` és un **candidat no aprovat**, no forma part d'aquest desplegament automàtic.

## Ordre de validació / no GO

1. Fer backup + snapshot nou i executar `00_prepostflight_readonly.sql` per confirmar **l'estat actual**, les columnes i que les taules WEB pendents continuen absents. Repetir després de cada fase.
2. En base **descartable**, provar esquema WEB `01→02→03→04`, i de forma separada triggers/índexs només si els owners els aproven; no executar sobre schema parcial canviat.
3. Provar els deltes de dades privats amb comprovació de duplicats, FKs, comptadors, idempotència, collations, timestamps i divergències per PK, abans de DEV real.
4. A GESTIO, staging UC011 opcional; a INTRA, obtenir fonts reals per a permisos/usuaris. No generar seeds artificials.
5. SIF: aturar qualsevol migració massiva fins que el ledger SHA256 i `course_change_event` siguin reconciliats; proves en `sif_test*` descartable, i després QA funcional.
6. Mai tocar producció, flags, credencials, SMTP, Redsys, AEAT o fer merge com a part d'aquest paquet sense fase de validació independent.

**Estat:** IMPLEMENTAT (fitxers SQL, mapa, deltes de dades fora de GitHub i gates) / NO PROVAT amb MySQL real / NO VERIFICAT al hosting / NO DESPLEGAT / NO integrat a main.
