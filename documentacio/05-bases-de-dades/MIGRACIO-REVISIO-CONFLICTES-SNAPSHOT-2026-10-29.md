# Conflictes del snapshot: reconstrucció i prova de coincidència actual

Continuació de #1410, segons [l'encàrrec09](../../00-control/01-governanca/EXEC-MIGRACIO-CONTINUACIO-PROVES-CONFLICTES-2026-10-29-09.md).
Implementació tècnica en branca; no és resolució material dels registres reals,
autorització de migració a DEV, acceptació de divergències o GO global.

## Contracte que faltava

El manifest inicial només contenia recomptes de conflictes. Les files que ja
existien no entraven als lots d'INSERT: verificar aquells lots no permetia
acreditar si els conflictes antics encara existien. Editar el recompte a zero
hauria amagat la revisió. Un export nou o un JSON «resolved=true» tampoc
acrediten l'estat de la connexió efectiva.

[`snapshot_conflict_resolution.py`](../../scripts/migration/4bd-2026-10-29/snapshot_conflict_resolution.py)
reconstrueix les files exactes que els comparadors existents havien classificat
com a divergents. Els dos generadors només incorporen un callback opcional al
punt on ja detectaven el conflicte; no hi ha un segon detector o parser SQL.

El contracte privat conté SHA del manifest, cinc dumps inicials pinats,
implementació i PK/projeccions conflictives; abast explícit i recomptes exactes.
No conté aprovació de valors divergents. Es reconstrueix i compara íntegrament
en carregar-lo, amb SHA dels inputs abans/després. Qualsevol captura incompleta,
duplicada, modificació del contracte o canvi d'implementació el rebutja.

## Preparar la revisió offline

Les cinc fonts són `legacy_gestio`, `web_dev`, `gestio_dev`,
`intranet_original` i `intra_dev` dels pins existents. Es mantenen privades,
fora del checkout i del DocumentRoot. Exemple per a una taula; repetir
`--only-table` per cada taula del conjunt revisat:

```sh
python3 scripts/migration/4bd-2026-10-29/snapshot_conflict_resolution.py \
  --source-dir /privat/fonts --bundle /privat/paquet/batches \
  --only-table web_dev.inscripcions \
  --out-private /privat/conflictes-revisio-nova.json
sha256sum /privat/conflictes-revisio-nova.json
```

La sortida és un fitxer nou0600. El seu SHA s'ha de revisar independentment i
passar explícitament al consumidor. No substituir fonts per exports nous amb
el mateix nom, ni editar els pins per fer-los passar.

La reconstrucció real amb els dumps aportats ha reproduït **979 conflictes
inicials**:963 en15 taules WEB copiables,13 GESTIO i3 WEB.params. El contracte
WEB preparat cobreix els963; encara no s'han comprovat sobre les BD reals.
WEB.params és configuració fora de COPY i no es pot incloure en una prova
de resolució. La derivació de permisos INTRA tampoc forma part d'aquesta via.

## Comprovació abans d'un lot

El runner accepta `--conflict-review` i `--expected-conflict-review-sha256`.
Carrega el contracte i el recomputa abans d'obrir cap connexió d'execució.
Les altres confirmacions, allowlists, revisió de taules sensibles i guards
de sessió continuen vigents; el contracte no els substitueix.

Per cada taula amb conflictes revisats, sota el lock existent i la mateixa
transacció d'INSERT:

1. Comprovar esquema/UUID efectius i sessió UTC, InnoDB, PK i columnes físiques.
2. Llegir totes les PK originalment conflictives amb `SELECT ... FOR UPDATE`.
3. Comparar tots els valors amb `verify_row_match` existent, mantenint els tipus
   i les projeccions aprovades, incloses les credencials INTRA inerts.
4. Si totes coincideixen, permetre només els INSERT de PK absents del lot.
   Si una falta o difereix, rollback del lot; cap correcció o UPDATE implícits.

L'índex del manifest continua intacte. El report i journal separen conflictes
inicials, coincidències actuals acreditades, pendents seleccionats i globals.
Un lot de WEB pot concloure la seva feina amb revisió global encara pendent
en GESTIO/configuració; la CLI conserva `review_required=true` i exit2 en aquell cas.

## Finalització WEB i taules sense lots

El finalitzador torna a carregar la prova i exigeix totes les taules WEB
copiables amb conflictes inicials, **també si no tenen cap lot nou**. Rebutja
abast incomplet, altres BD o dominis exclosos. Verifica els conflictes abans i
després del verify complet dels lots, amb el mateix esquema/UUID, abans de
preparar el highwater monòton. Repeteix tot el procés en `apply` i rebutja
canvis respecte del pla revisat.

La sessió ha de ser UTC i dedicada; tots els escriptors de les dades WEB
verificades han d'estar aturats durant la finalització, inclosos els que
modifiquen altres camps sense assignar IDPAG. El flag de quiescència no és una
prova automàtica que l'operació s'hagi aturat. La CLI fixa UTC quan rep el
contracte; un caller de l'API ha de preparar-la explícitament.

Exemple de pla només en laboratori, amb credencials i quiescència configurades
privadament i amb l'abast WEB complet ja revisat:

```sh
python3 scripts/migration/4bd-2026-10-29/finalize_web_data_migration.py \
  --mode plan --schema migration_lab_web --bundle /privat/paquet/batches \
  --conflict-review /privat/conflictes-revisio-nova.json \
  --expected-conflict-review-sha256 SHA_REVISAT \
  --private-plan /privat/finalitzacio-nova.json
```

El nou abast és `WEB_PACKAGE_ROWS_PLUS_PINNED_WEB_COPY_CONFLICTS`; altres files
preexistents continuen requerint el postflight complet de projeccions.
`historical_reconciliation_complete=false` i `allocator_enabled=false`
es mantenen sempre. Els conflictes fora de l'abast mantenen
`global_review_required=true`; cap permís, importació fiscal o cutover.

## Proves i límits

Les proves sintètiques i MySQL8.0.40 cobreixen conflictes persistents, falses
proves/SHA, recompte/PK incomplets, absents pendents després de conflictes que
ja coincideixen, lock/transacció abans d'INSERT, taula conflictiva sense lot,
UUID diferent i canvi després del pla. Els manifests no s'editen.

Acceptar el destí quan continua divergent, triar una altra font d'autoritat o
aplicar correccions de negoci continuen **PENDENTS DE DECISIÓ dels propietaris**.
Aquesta eina no implementa aquelles alternatives. La prova actual no comprova
orfes, elegibilitat comercial, conciliació fiscal o tots els registres històrics.
La migració global i l'execució estructural SIF continuen pendents.

[Evidència de la continuació09 i SHA finals](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-conflictes-sif.json).
