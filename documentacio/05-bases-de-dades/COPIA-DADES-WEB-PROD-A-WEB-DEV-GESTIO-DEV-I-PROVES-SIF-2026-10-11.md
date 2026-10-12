# Còpia controlada de dades WEB PROD → WEB_DEV + GESTIO_DEV → proves de factures SIF_DEV

**Data:** 11/10/2026 · **PR:** #558 · **Seguiment:** issue #561.  
**Estat:** codi afegit a GitHub, **no executat contra les BDs dels servidors**. Les BDs `web_dev`, `gestio_dev` i `sif_dev` ja tenen les estructures acordades; no s'han d'inicialitzar novament.

## Objectiu i repartiment real

| Origen WEB de producció (nom real pot ser `web` o `gestio`) | Destí DEV | Acció |
| --- | --- | --- |
| 65 taules WEB | `web_dev` | Copiar totes les files amb mateixes columnes; conservar IDs i relacions |
| 14 taules administratives i històriques incloent `factures` | `gestio_dev` | Copiar totes les files; dades llegat d'històric sense reemissió |
| `facts_rels` **antiga** | `gestio_dev.legacy_facts_rels_snapshot` | Còpia de **staging**, per reconstruir identitats de factura |
| `model_calendaris` | cap | Exclosa per decisió del projecte |
| nova `web_dev.fact_rels` | `web_dev` | **No copiar de la taula antiga**: pont amb els UUID SIF, s'omplirà només després de la conciliació |
| `sif_dev.factura`, `sif_dev.fact_rels` | SIF_DEV | **NO INSERT directe d'aquesta còpia**. Importar històric via UC-011, amb `NO_VERIFACTU`, després de revisar cada document |

**Estructura física resultant:** WEB_DEV 66 taules, GESTIO_DEV 14 taules de negoci **més una taula tècnica de staging** (total 15), SIF_DEV sense modificacions per aquest primer procés. La nova staging NO altera el model de domini: no és una altra font fiscal ni substitueix `sif.fact_rels`.

## Fitxers preparats

1. [Mapa tancat de 80 taules d'origen per copiar](../../scripts/migration/web_prod_to_dev_tables_2026-10-11.json): 65 WEB + 14 GESTIO + 1 staging. No selecciona taules dinàmicament ni copia `model_calendaris`.
2. [SQL DEV de `legacy_facts_rels_snapshot`](../../gestio/database/migrations/2026_10_11_legacy_facts_rels_snapshot_dev_only.sql): **única taula auxiliar** a crear a `gestio_dev` si encara no hi és; es crea buida, sense tocar producció.
3. [CLI de transferència WEB PROD → DEV](../../scripts/migration/copy_web_production_to_development.php): **per defecte només previsualitza i valida**. L'execució real requereix dos consentiments explícits i entorn DEV aïllat.
4. [Assaig separat UC-011 de factures a `sif_dev`](../../sif/scripts/uc011-historical-dev-trial.php) i [guia fiscal de mostra](UC011-MIGRACIO-HISTORICA-PROVES-SIF-DEV-2026-10-11.md).

## Ordre d'operacions — sense tornar a crear BDs

### 1. Comprovar destinacions

A phpMyAdmin, executar **només SELECT**:

```sql
SELECT TABLE_SCHEMA, COUNT(*) AS taules
FROM information_schema.TABLES
WHERE TABLE_SCHEMA IN ('web_dev','gestio_dev','sif_dev')
  AND TABLE_TYPE='BASE TABLE'
GROUP BY TABLE_SCHEMA;
```

Comprovar que `web_dev` té 66 taules i `gestio_dev` 14 abans de crear staging; si l'estat és diferent, revisar abans d'executar res.

### 2. Crear només la taula tècnica de staging

Si `gestio_dev.legacy_facts_rels_snapshot` no existeix, importar **només** el SQL `gestio/database/migrations/2026_10_11_legacy_facts_rels_snapshot_dev_only.sql`. No crear `facts_rels` antiga a WEB_DEV. Si la taula ja existeix amb columnes diferents o està poblada, aturar-se; no esborrar-la automàticament.

### 3. Preparar l'extracció segura

**Es recomana treballar des d'una còpia/snapshot coherent i autoritzada de producció**, accessible amb credencials exclusives **SELECT**. Evitar fer una còpia llarga des del servidor viu en plena activitat: la consulta manté una transacció READ ONLY amb snapshot coherent durant tota l'extracció; això pot retenir versions antigues d'InnoDB i perjudicar el servidor.

El procés **copia dades reals**, incloses dades personals, emails, configuració operativa i potencials destinataris de notificacions. **Abans d'executar res:** autorització i política de retenció/accés, `web_dev` no pública i no indexable, correus/notificacions **desactivats**, TPV/Redsys exclusivament sandbox, processos cron i integracions externes desactivades o simulades. Si no es compleix això, **NO executar la còpia completa**: usar fixtures sintètics.

Configurar les credencials com a variables d'entorn privades, **mai** en GitHub:

```bash
export PRISMA_COPY_SOURCE_DSN='mysql:host=ORIGEN;dbname=gestio;charset=utf8mb4'
export PRISMA_COPY_SOURCE_USER='COMPTE_SELECT_ONLY'
export PRISMA_COPY_SOURCE_PASSWORD='SECRET'

export PRISMA_COPY_WEB_DEV_DSN='mysql:host=DEV;dbname=web_dev;charset=utf8mb4'
export PRISMA_COPY_WEB_DEV_USER='COMPTE_DEV_WEB'
export PRISMA_COPY_WEB_DEV_PASSWORD='SECRET'

export PRISMA_COPY_GESTIO_DEV_DSN='mysql:host=DEV;dbname=gestio_dev;charset=utf8mb4'
export PRISMA_COPY_GESTIO_DEV_USER='COMPTE_DEV_GESTIO'
export PRISMA_COPY_GESTIO_DEV_PASSWORD='SECRET'
```

El `dbname` d'origen és un **exemple**: si la WEB PROD real és `web`, usar el nom real. No apuntar mai la destinació a la producció. Cal que la connexió es pugui fer per CLI des de l'entorn on s'executa.

### 4. Simulació obligatòria (NO fa INSERT)

```bash
php scripts/migration/copy_web_production_to_development.php
```

Comprova els esquemes físics, que la font correspon al mapa original de 81 taules, que les columnes mantenen ordre i noms, que els destins estan buits, que no hi ha triggers inesperats, i compta les files origen que es copiarien. Retorna només **metadades i recomptes**, no dades personals.

**Si falla per esquema desconegut o taules amb dades:** parar i reconciliar. Aquesta eina és expressament estricta: **no** fa `DROP`, `TRUNCATE`, `DELETE` ni `REPLACE`; no barreja dades antigues i noves en una mateixa base.

### 5. Còpia completa a DEV (només amb aprovació i backup)

```bash
export PRISMA_COPY_DEV_ISOLATED='YES'
php scripts/migration/copy_web_production_to_development.php \
  --execute \
  --confirm=COPY_PROD_WEB_TO_DEV \
  --privacy-approval=APPROVED
```

La confirmació **no substitueix** l'autorització real de la responsable del tractament. Les connexions de destí han de tenir només els permisos estrictament necessaris.

- Copia fila a fila preservant columnes i IDs, amb **transacció per taula** de destinació i verificació de recomptes. No inventa dades ni transforma import fiscal.
- Si falla en una taula, **fa rollback de la taula actual**, però les taules completades prèviament **continuen copiades**. No reprèn ni sobreescriu automàticament; cal reconciliar o restaurar una DEV neta des d'un backup autoritzat.
- No crea ni verifica els PDF originals, no trasllada arxius del disc: només files SQL. Les relacions amb fitxers físics s'han de revisar.
- Per **proves fiscals**, no passar automàticament tota `gestio_dev.factures` a `sif_dev.factura`, perquè falten dades fiscals/referències per a alguns documents.

### 6. Factures històriques de prova a SIF_DEV, ara sense consultar PROD

Després de confirmar `gestio_dev.factures` i `gestio_dev.legacy_facts_rels_snapshot` poblades:

```bash
export SIF_ENV='dev'
export SIF_LEGACY_DB_DSN='mysql:host=DEV;dbname=gestio_dev;charset=utf8mb4'
export SIF_LEGACY_DB_USER='COMPTE_SELECT_ONLY_GESTIO_DEV'
export SIF_LEGACY_DB_PASSWORD='SECRET'
export SIF_UC011_LEGACY_RELATIONS_TABLE='legacy_facts_rels_snapshot'
# Configurar també SIF_DB_DSN apuntant EXCLUSIVAMENT a sif_dev.
php sif/scripts/uc011-historical-dev-trial.php --manifest=/private/uc011-prova.json
```

Si la previsualització i la revisió de 1–10 documents és correcta, aplicar la comanda `--execute-dev` i `--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV` **seguint la guia UC-011**. No marcar `verifactu`, `no_generada` ni rectificatives R com `HISTORICAL/NO_VERIFACTU` sense reconciliació. Els camps d'IVA, emissor, línies i data abans del cobrament s'han de revisar respecte del document original.

Després, a `web_dev.fact_rels` es projectaran només els parells de **grup legítim + UUID SIF real**, quan la sincronització WEB-SIF estigui aprovada. Això és **un pas separat**, no un `INSERT` massiu inventat.

## Limitacions / pendents

- Aquestes eines **estan guardades a la PR #558**, però **no s'han executat sobre MySQL real** en aquesta conversa. Abans de fer una còpia massiva, executar preflight i provar l'eina en un clúster DEV/restauració de prova.
- Els recomptes de files verificats són necessaris però **no suficients** per acreditar integritat semàntica o fidelitat fiscal. Verificar mostres, PK, camps de negoci, dates, consentiments i referències manualment/amb postflight específic.
- Si producció ja ha afegit/eliminat taules després del dump original de 81, el procés falla tancat amb `PRODUCTION_SCHEMA_DRIFT_REQUIRES_NEW_MAPPING`: cal actualitzar el mapa amb el DDL real, no forçar-lo.
- La còpia de registres SQL **no és encara el cutover funcional** de WEB/INTRA/PAY: apunten a noves BD, els readers/writers i l'enviament de notificacions requereixen proves E2E.
