# Preparació executable i transformacions de la migració — 29/10/2026

> **Actualització posterior: 95 taules i 903 camps classificats amb decisions/codi.** Vegeu [classificació, scripts i procediment vigent](MIGRACIO-CLASSIFICACIO-I-PROCEDIMENT-2026-10-29.md).
> Supera les xifres i l’exclusió genèrica de les tres taules administratives de tutors del tall anterior;
> especifica quins models són runtime sense backfill i el nou paquet material UC011.

Continuació de #1410. SQL per al canvi d'estructura, scripts per a dades, separació
explícita del propietari UC011/#870. [ERD i mapatge de models](MIGRACIO-MODELS-ERD-2026-10-29.md).
Aquest document complementa el dossier anterior; no autoritza aplicar res al hosting.

**Tall actual: sis fonts llegides i assaig complet de preparació.**
[Auditoria dels sis dumps, correccions, recomptes i proves](MIGRACIO-AUDITORIA-SIS-DUMPS-2026-10-29.md).
Aquest dossier nou supera les limitacions de transferència dels talls inicials següents.

## Implementació nova

- `prepare_four_db_migration.py`: preflight de fonts i SHA, inventari DDL sense executar
  INSERT dels dumps, cobertura de les 81 + 14 taules d'origen, generadors existents,
  conciliació acadèmica d'origen/destí, comprovació dels ponts WEB/SIF, CSV UC011 i lots
  privats. Un procés únic de preparació, cap connexió a BD en aquesta fase.
- `data_transformations.json`: contracte per taula i descomposició; preservació de claus,
  transformacions 1:N, configuració inert, absències de PK i exclusions. Una taula nova
  sense regla provoca revisió, no una còpia implícita.
- `additive_schema_runner.py`: plans de definició física i aplicació condicionada per a
  WEB/INTRA. SHA dels SQL canònics verificats; no es copien ni s'editen els SQL històrics.
  Compara columnes, tipus/defaults/NULL, índexs, FK, CHECK i triggers. Els objectes existents
  equivalents se salten; una definició divergent o parcial bloqueja **abans de començar**.
- WEB: contracte de **34 operacions**: 21 taules, vuit triggers, quatre grups de canvis de
  columnes i un índex UC091. La represa comprova l'estat físic, sense ledger nou.
- INTRA: quatre grups que afegeixen cinc CHECK, nova columna/índex de versió d'origen de
  notificacions i deu CREATE UC130 opcionals, separats per aprovació propietària/DBA.
- Nova migració `2026_10_29_000005_add_notification_source_version.sql`: el dump no té
  `notificacions.ORIGEN_UPDATED_AT`, però `NotificacionsService.php` la consumeix en INSERT,
  SELECT i UPDATE. S'afegeix nullable i indexada, sense fabricar dates o notificacions.
- Correccions ETL: els SQL privats no poden escriure's a **cap** carpeta del repositori,
  no sobreescriuen sortides prèvies i es creen amb 0600/0700. Contrasenyes/configuració
  inerts es comparen com a projecció de DEV, evitant falses divergències en repetir.
- Les taules econòmiques de GESTIO es compten per a UC011, però ja no s'emeten al motor
  no fiscal, que les rebutjava. Els recomptes antics 287/945 no s'han de reinterpretar
  com a nous totals del generador després d'aquest filtre.
- El planificador SIF identifica INSERT/UPDATE/DELETE i DROP/TRUNCATE entre els pendents.
  Una migració canònica que els contingui no queda autoritzada pel fet de faltar al
  ledger. També s'ha corregit l'eliminació de comentaris de l'auditor, perquè un comentari
  sobre DROP/CREATE no es presenti com una operació real.

## Prova amb les dades originals disponibles

SHA originals INTRA verificats contra `source_snapshots_2026_10_29.json`:
font `9bfb0551…` i destí `e21f61a4…`. MySQL **8.4.13**, contenidor `--network none`,
Unix socket local i esquemes exclusivament `migration_lab_*`. Cap SQL sobre `intra_dev`.

| Resultat | Recompte |
|---|---:|
| Taules del destí reconstruïdes des del DDL del dump | 17 |
| Files de negoci preparades, sense dates zero | 1.822 |
| Usuaris amb PASSWORD buit | 32 |
| Params amb VALOR buit | 39 |
| Total preparat, inserit i verificat localment | **1.893** |
| Files d'origen amb dates zero, preservades en revisió | 3 |
| Lots | 25 |
| Primers lots abans d'interrompre / represa comprovada | 3 |
| Menús amb pare no existent després de carregar | 0 |
| Entitats sense historial de responsable | 0 |
| RBAC candidat, **només preview** | 54 + 596 + 87 = 737 |
| Camps ACL amb anomalies | 9 |
| Esdeveniments fiscals o notificacions fabricats | 0 |

En un segon clon s'ha assajat explícitament `--zero-date-policy preserve-legacy`:
**1.896/1.896 files inserides i verificades**, incloses les tres dates zero literals.
No es canvien per NULL ni per avui. Aquesta opció existeix a la preparació; no relaxa
els modes del hosting al runner PyMySQL. Si el destí rebutja una data, el lot falla i
es desfà. L'opció per defecte continua sent `review`. El tall inicial només provava INTRA. El dossier dels sis dumps acredita ara la
preparació global en mode review i l'assaig incremental amb mostra de dades existents.

Les deu taules UC130 s'han creat i repetit només al laboratori, sense files, de manera
que el clon estructural final provat té 27 taules. El gate DBA s'ha comprovat abans de
la fase opcional. La fase bàsica i els CHECK també s'han aplicat i repetit amb el nou
executor. Aquesta prova **no** és una migració al hosting ni autoritza RBAC/cutover.

**SUPERAT el bloqueig inicial de transferència:** els sis fitxers s'han recuperat del
lliurament GitHub fora del checkout. Els cinc SQL originals mantenen el SHA; SIF disposa
d'un nou SQL explícitament pinat després d'extreure el RAR. El manifest conserva també
el pin ZIP anterior i rebutja lliuraments ambigus o bytes diferents. No s'han importat
els dumps al checkout ni a la PR de codi.

## Procediment ordenat

Els exemples següents són de preparació o laboratori; no són una ordre d'aplicació a DEV.

1. Fixar el commit revisat. Instal·lar `scripts/migration/4bd-2026-10-29/requirements.txt`
   en un entorn Python privat. Els sis dumps han de ser fora del checkout i mantenir els
   noms de `source_snapshots_2026_10_29.json`. SIF admet el ZIP original o l'alternativa
   SQL explícitament pinada, només un lliurament present. ZIP/RAR de transport es
   descomprimeixen fora del checkout; el pipeline no executa res del dump. No usar
   secrets de producció. Codi/contractes es fixen al principi i qualsevol canvi dels
   inputs durant la preparació impedeix publicar el report final.
2. Comprovar només presència/SHA:

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode preflight --source-dir /privat/fonts --out-private /privat/lot-nou
```

3. Preparar el lot complet, sense BD. Si només es disposa de les dues fonts d'INTRA,
   `--scope intra` prova aquell perímetre; no declara preparades les altres tres BD.

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --source-dir /privat/fonts --out-private /privat/lot-nou
```

4. Revisar `preparation_report.json`, els informes comercials/INTRA, els orfes, les
   divergències, els casos sense PK i els plans SIF. `PREPARED_NOT_APPLIED` no és un GO.
   El paquet conté dades privades i **no s'afegeix a GitHub**. La comprovació de schema
i PK del contracte UC011 s'executa abans dels deltes. Les divergències de registres
preexistents bloquegen l'apply d'aquella taula; un paquet buit amb conflictes no és GO.
5. Reconstruir un clon privat descartable a partir de l'estructura física, amb nom de
   laboratori. `dump_schema.py` extreu CREATE/ALTER i no executa cap dada dels dumps.
   Fer el mateix sobre un clon amb dades existents; mai reinstal·lar el bootstrap a DEV.
6. Generar el pla estructural amb un fitxer privat nou. L'exemple usa un clon local:

```sh
python3 scripts/migration/4bd-2026-10-29/additive_schema_runner.py \
  --domain web --schema migration_lab_clon_web --mode plan \
  --private-plan /privat/pla-web.json
```

   INTRA utilitza `--domain intra`. UC130 requereix `--include-optional`, revisió del seu
   propietari i gate DBA addicional. Els SQL de triggers/índex també mantenen revisió DBA.
   El pla comprova col·lació heretada i mode de creació dels triggers abans de crear-los.
   Les columnes sense col·lació explícita hereten la de la taula existent. DNI més ample
   de 30 i la seva col·lació es preserven.
7. Després de revisar un pla sense REVIEW, l'apply del laboratori exigeix
   `PRISMA_MIGRATION_DDL_APPROVED=YES` i `--confirm APPLY_REVIEWED_ADDITIVE_DDL`.
   Un canvi entre pla i execució atura el procés. Un objecte compatible és ALREADY_PRESENT.
   No repetir els SQL compilats 01–06 directament: es conserva el seu contingut com a font,
   però la represa segura es fa amb aquest executor.
   Abans de dades, GESTIO necessita el pla privat `prepare_gestio_estat_engine.py`
   (`--mode plan --schema migration_lab_clon_gestio --private-plan /privat/estat.json`).
   La conversió només ENGINE exigeix pla revisat, `PRISMA_MIGRATION_DDL_APPROVED=YES`,
   `PRISMA_MIGRATION_ESTAT_WRITERS_QUIESCED=YES` i `APPLY_REVIEWED_ESTAT_ENGINE`.
   No executar si hi ha divergència de metadades o canvi de files.

   WEB requereix també `prepare_idpag_sequence_schema.py` abans del backfill/high-water:
   `--mode plan --schema migration_lab_clon_web --private-plan /privat/idpag-schema.json`.
   Només afegeix el CHECK singleton absent; confirmació
   `APPLY_REVIEWED_IDPAG_SINGLETON_CHECK` amb `PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED=YES`.
   No toca LAST_IDPAG ni reserva IDs. High-water es revisa després de les dades.

8. Lots de dades: `dry-run` sobre tot el paquet → revisió → `apply` per lots → `verify`.
   Els flags d'aprovació del runner no es configuren per defecte. En laboratori, el socket
   local requereix `--lab-prefix migration_lab_clon`; no es pot redirigir a una BD real.
   Conservar el journal privat. Una divergència no es resol fent UPDATE, REPLACE o UPSERT.
   Per executar només taules revisades sense conflictes, repetir `--only-table schema.taula`
   als modes apply/verify (p. ex. `--only-table web_dev.reptes_enquestes`). No edita el
   manifest: manté tots els conflictes globals, compta lots/files exclosos i declara
   la selecció parcial. Una taula seleccionada amb conflictes continua bloquejada.
9. Reexportar l'estat **actual del destí** per al preview RBAC amb les consultes privades
   existents i `prepare_intra_rbac_backfill.py`. Una coincidència de ID no autoritza un rol.
   El READ de funcionalitats i els nou camps anòmals continuen pendents de revisió semàntica.
10. UC011: el paquet complet deixa `uc011_review_csv/{legacy,sif,claims,relations}.csv` i
    `handoff.json`. Passar-los al constructor `build_uc011_target_review_bundle.py` del
    checkout de #870; conserva `ready_for_import=false`. No executar imports fiscals des
    d'aquest pipeline. L'adaptador, el comparador i la decisió material tenen un únic propietari.
11. SIF: utilitzar l'auditoria de hashes, schema, dades i dependències abans del runner
    canònic. **No executar indiscriminadament les 88 pendents**: algunes contenen DROP o
    backfills de dades, prohibits en aquest encàrrec. No filtrar-les i marcar-les al ledger;
    cada bloqueig requereix resolució en el front propietari. El pipeline només prepara el pla.
    El desplegament posterior del runner ha d'incloure `UsocFundScopeMigrationGuard`:
    conserva el SQL immutable i adapta la col·lació de dues columnes UUID noves.
    El diagnòstic `sif_dev/06_uuid_scope_collation_prepostflight_readonly.sql` detecta
    la incompatibilitat. No preaplicar un ALTER alternatiu ni marcar el ledger a mà.
12. SELECT-only postflight, recompte d'origen/destí/absents/divergents/orfes, integritat de
    ponts i comprovació que no s'han creat cobraments, documents, cues, hashes o notificacions.
    Validació funcional/hosting i activació són fronts posteriors.

## Represa i recuperació

MySQL DDL fa commit implícit. Si falla un pas, **no es desfà amb DROP ni degradant DNI**.
Reexportar estat, generar un pla nou i revisar-lo: les operacions completes compatibles
se salten; un objecte parcial queda REVIEW. L'executor no escriu cap ledger.

Cada lot de dades és transaccional; una divergència desfà aquell lot i deixa journal
REVIEW_REQUIRED. Els lots anteriors ja confirmats es tornen a verificar en reprendre.
Això no és una transacció distribuïda entre quatre BD, ni permet esborrar dades preexistents.
Un paquet sense files és un no-op explícit, sense requerir connexió a BD.

## Resultat de comprovacions locals

Execució final: **51/51** proves al directori 4bd amb les variables de laboratori i les
dues fonts privades; **3/3** proves de ledger/classificació SIF; **11/11** de RBAC.
Total **65/65**, sense SKIP en aquella execució. El gate estàtic passa amb 25 fitxers
Python i 146 migracions SIF inventariades. Els tres ERD s'han validat amb Mermaid 11.12.2.
La regeneració dels contractes WEB i INTRA produeix les mateixes definicions, i el
readback d'INTRA torna a generar 1.893 coincidències sense nous INSERT.

Aquest és el tall inicial de 65 proves, ampliat posteriorment a 83 i després al tall
amb sis fonts del dossier enllaçat. CI remot no acreditat; cap d'aquests assaigs locals
és validació funcional WEB→Redsys→SIF al hosting.

## Reproducció de les proves amb fonts privades

`test_additive_web_schema.py` cobreix schema/replay/represa, divergències, deriva del pla,
col·lacions, DNI ample i reconstrucció reproduïble del contracte des dels SQL canònics.
`test_private_intra_mysql.py` necessita dos paths privats en `PRISMA_TEST_INTRA_SOURCE` i
`PRISMA_TEST_INTRA_TARGET`, més el socket de laboratori. No incorpora dumps al repositori.
Reutilitza el pipeline real i l'executor PyMySQL, amb entrada SHA-pinned.

```sh
python3 -m unittest discover -s scripts/migration/4bd-2026-10-29 -p 'test_*.py'
python3 scripts/migration/4bd-2026-10-29/sif_dev/test_audit_dump_ledger.py
python3 scripts/migration/tests/test_prepare_intra_rbac_backfill.py
```

Sense les variables de laboratori, les proves MySQL/privades apareixen **SKIP**, no PASS.
CI només rep fixtures sintètiques; no ha de rebre originals ni credencials DEV/PROD.
Les limitacions antigues sobre absència de MySQL/INTRA i fonts grans són **SUPERADES PER**
el dossier dels sis dumps. El replay additiu limitat de SIF està provat sobre esquema
buit; no s'acrediten les 29 fases amb gates ni validació funcional al hosting.

## Revisió posterior: rellotge, namespace i comptador IDPAG

- L'ETL fixa i comprova UTC per sessió, igual que els dumps phpMyAdmin. El servidor de
  prova té zona predeterminada **+02:00**: una segona lectura en UTC i UNIX_TIMESTAMP
  verifiquen l'instant real, no només el readback en la sessió que ha escrit.
- DATE/DATETIME/TIMESTAMP es comparen segons DATA_TYPE/DATETIME_PRECISION. Es preserven
  dates zero, microsegons exactes i TIME negatius o de més de 24 hores. Una pèrdua de
  precisió provoca rollback; un VARCHAR amb aparença de data es continua comparant literalment.
- Un índex equivalent d'altre nom o una col·lisió de noms FK/CHECK en una altra taula
  bloquegen el pla amb REVIEW abans de cap DDL. No s'afegeixen índexs duplicats a cegues.
- Després del backfill WEB, abans d'activar cap allocator, cal comprovar el high-water
  d'IDPAG contra els màxims d'inscripcions **i** responsables de GRUP. El nou script
  `reconcile_idpag_highwater.py` reutilitza l'INSERT GREATEST de la migració canònica,
  amb el mateix named lock dels allocators PHP, pla privat sense deriva i quiescència
  explícita de tots els writers. No reserva cap ID, no baixa el comptador i no activa
  l'allocator. Esquema absent o divergent → REVIEW, sense reparació implícita.

Pla local de comprovació del comptador (només lectura de dades, cap reserva):

```sh
python3 scripts/migration/4bd-2026-10-29/reconcile_idpag_highwater.py \
  --mode plan --schema migration_lab_clon_web --private-plan /privat/pla-idpag.json
```

L'apply futur exigeix `PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED=YES` i confirmació
`APPLY_REVIEWED_IDPAG_HIGHWATER`. Els valors són al pla privat, no al repositori.
Diagnòstic phpMyAdmin: `web_dev/09_idpag_highwater_prepostflight_readonly.sql`.
No és una autorització per executar-lo a WEB-DEV en aquest encàrrec.

**Proves locals d'aquesta revisió: 69 + 3 ledger + 11 RBAC = 83 correctes**, sense SKIP
amb els dos dumps privats INTRA i el laboratori específic configurats. Inclouen les
1.896 files INTRA preservades, el servidor no UTC, col·lisions CHECK/FK i vuit casos
IDPAG (represa, monotonia, lock, transacció oberta, deriva i cap reserva d'identificador).

### Accés resolt i resultat actual

**SUPERATS els bloquejos anteriors de mida/Drive/proxy.** El lliurament GitHub ja
s'ha llegit complet fora del checkout. Recomptes, assaig SQL/ETL, integració read-only
amb #870, tests i dependències al [dossier dels sis dumps](MIGRACIO-AUDITORIA-SIS-DUMPS-2026-10-29.md).
No cal tornar a pujar ni dividir fitxers.
