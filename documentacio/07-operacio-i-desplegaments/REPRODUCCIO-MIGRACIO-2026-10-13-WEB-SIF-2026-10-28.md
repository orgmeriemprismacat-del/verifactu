# Reproducció de la migració del 13/10 — WEB / GESTIO / SIF

**Baseline:** main ab65afea8a6fbf55f2415f5cb43deccd30980f7a.
**Font:** dump privat del 13/10/2026, poblat. No es publica en Git.
**Estat:** scripts preparats en PR #1405, no executats sobre MySQL real.
La PR #1005 (snapshot SIF) és un front DRAFT independent.
Això és un recorregut executable condicionat per preflight, evidència
i aprovació; no certifica que ja s'hagi desplegat.

## Tres classes de migració

1. Evolució estructural: fitxers antics immutables SIF i WEB, comparats
   amb el ledger i information_schema real. Mai tornar a executar
   migracions amb DDL parcial o SHA discrepant sense revisió.
2. Dades històriques WEB/GESTIO: migrar per PK original des d'un dump
   restaurat a una BD font privada i congelada, cap a web_dev i gestio_dev
   ja poblades. Sense UPDATE massiu ni reinicialitzar cap destí.
3. Històric SIF i sincronització: els UUID, imports i pagaments del
   snapshot SIF NO es poden reconstruir de forma de pagament declarada.
   Reproducció fiscal del snapshot via front #1005, quan estigui revisat;
   backfill UC011 d'aquest lot només per claims d'identitat històrica 1:1.
   La projecció WEB-SIF postcommit és un flux separat, no una importació.

## 00. Preservar i aïllar les fonts

- Comprovar SHA256 real del dump 13/10, procedència, integritat i
  aprovació d'ús amb dades personals. Custodiar fora del repositori.
- Fer backups dels destins i **provar-ne la restauració** en esquema nou.
- Aïllar SMTP, Redsys, AEAT, publicació i workers a DEV.
- Restaurar l'export WEB/GESTIO original a una nova BD privada
  amb nom web_snapshot_20261013_reviewed; mai usar gestio
  producció com a font de les consultes de còpia.
- El SHA del dump en els scripts és una declaració supervisada:
  no verifica sol el contingut de les taules MySQL; el snapshot
  s'ha de considerar immutable i revisat per separat.

## 01. Completar primer l'esquema real

- Comparar totes les taules/camps/índexs/triggers/FK de web_dev,
  gestio_dev i sif_dev amb la matriu de 2.865 camps del model font,
  i cada MIGRATION_FILE/SHA256 amb el catàleg. Un ledger absent
  no demostra que un DDL no s'hagués executat parcialment.
- Aplicar només els DDL additius realment pendents i autoritzats.
  No tornar a aplicar la plantilla greenfield a la DEV existent.
- La taula WEB fact_rels és una projecció nova, NO és la taula
  legacy facts_rels de l'origen. El staging legítim és
  gestio_dev.legacy_facts_rels_snapshot.

## 02. Exportar metadades de la mateixa instància MySQL

Obrir phpMyAdmin i executar
scripts/migration/2026_10_28_snapshot_delta_metadata_readonly.sql
tres vegades, seleccionant:
- web_snapshot_20261013_reviewed
- web_dev (o web_test_rebuild_assai1)
- gestio_dev (o gestio_test_rebuild_assai1)

Guardar sis fitxers CSV privats UTF-8 delimitats amb comes:
stage_columns.csv, stage_indexes.csv, web_columns.csv,
web_indexes.csv, gestio_columns.csv, gestio_indexes.csv.
No contenir cap dada personal: només information_schema.
Inspeccionar motors InnoDB, triggers/índexs i permisos.
Si source i destination són servidors diferents, no executar
el SQL cross-schema; cal staging same-server aprovat o
adaptador transaccional privat revisat.

## 03. Generar deltes WEB/GESTIO

Execució sense cap connexió a MySQL des del checkout Node.js:

~~~bash
node scripts/migration/generate_snapshot_delta_sql.cjs \
  --stage-db=web_snapshot_20261013_reviewed \
  --source-sha256=SHA256_REAL_DEL_DUMP_64_HEX \
  --baseline-sha=ab65afea8a6fbf55f2415f5cb43deccd30980f7a \
  --stage-columns=/private/stage_columns.csv \
  --stage-indexes=/private/stage_indexes.csv \
  --web-columns=/private/web_columns.csv \
  --web-indexes=/private/web_indexes.csv \
  --gestio-columns=/private/gestio_columns.csv \
  --gestio-indexes=/private/gestio_indexes.csv \
  --mode=plan
~~~

Amb 80 taules del manifest històric (65 WEB, 14 GESTIO
i facts_rels de staging), el generador exclou 2 conjunts
operatius WEB-SIF: web_sif_integration_outbox i
web_sif_resource_link. **Objectiu: 78 deltes de dades**,
només si tots els mappings físics són compatibles.
Cada blocker és un NO-GO d'aquella taula, no es
descarten camps ni es dedueixen defaults.
Si hi ha conversió d'encoding verificable, revisar primer
possibles col·lisions de col·lació; només després
autoritzar --encoding-reviewed=YES. La diferència de
collation de PK continua bloquejada.

Quan tots els deltes restants estiguin conformes,
repetir exactament l'ordre anterior i afegir:

~~~bash
  --mode=build --output-dir=/private/delta_sql_run_001
~~~

La ruta ha de ser **nova i fora de GitHub**.
Obtindrem un SQL per taula, INSERT-only i gated,
i delta_manifest.json amb SHA de cadascun. No
es materialitzen valors personals dins dels scripts.

## 04. Aplicació posterior, amb autorització separada

- Seleccionar l'esquema correcte en phpMyAdmin.
- Aturar writers WEB/IDPAG i workers amb efectes externs.
- Backup verificat, source immòbil, revisió
  de compatibilitat de tipus/PK/collation, i permisos.
- Les variables d'aprovació i SHA del dump s'han
  de fixar per l'operadora en la mateixa sessió SQL:
  WEB_SNAPSHOT_DELTA_APPROVED, GESTIO_SNAPSHOT_DELTA_APPROVED
  i PRISMA_SOURCE_DUMP_SHA256. Els fitxers no les estableixen.
- Cada SQL calcula conflicts i missing; només inserta PK
  inexistents **si no hi ha cap fila existent incompatible**.
  No modifica cap target existent. Si un comptatge de
  postflight no és zero, NO-GO i revisió humana.
- Guardar un ledger privat per taula amb SHA del script,
  recompte de noves files i dues comprovacions postflight.
  Les fallades d'una taula no s'han de dissimular amb
  resultats d'altres taules.
- Repetir amb la mateixa font: **zero INSERTs nous** i
  zero missing/mismatch ha de ser la prova d'idempotència.

## 05. Reconstrucció en destí descartable

La mateixa ordre Node pot afegir:
--web-dest=web_test_rebuild_assai1
--gestio-dest=gestio_test_rebuild_assai1.

Primer construir l'esquema nou i aïllat conforme
al DDL del model, sense substituir DEV. Les
noves bases no les crea ni les esborra el generador.
El SQL generat verifica explícitament el nom
físic de la BD seleccionada.

Per al SIF, la reconstrucció del snapshot real
és el front independent #1005, encara DRAFT:
no copiar-ne fitxers en bloc ni donar-lo per integrat.
Es preserven UUID, estats HISTORICAL/NO_VERIFACTU,
E_FACT i EMESA_ABANS_COBRAMENT separats; no crear
registracions AEAT, nova numeració, hash, CHARGE,
REFUND o saldos a partir d'una importació històrica.

## 06. Acceptació en una fase posterior

Proves pendents MySQL8:
- greenfield net en esquema de prova descartable;
- upgrade d'esquema preexistent i còpia parcial;
- reexecució idempotent dels 78 deltes elegibles;
- duplicat PK contradicció bloqueja tot el lot;
- preservació de tipus, decimals i NULL ENTITAT;
- reconciliació històrica fiscal per UUID i prova;
- checkout CURS/PACK/GRUP, fraccionat i descomptes:
  REDSYS -> callback -> worker -> SIF -> factura/hash ->
  document PDF/QR -> cua AEAT -> projecció WEB.

El codi preparat NO acredita encara la migració de
les dades físiques ni aquestes proves MySQL.
Cap SQL productiu ni canvi a hosting ha estat executat.
