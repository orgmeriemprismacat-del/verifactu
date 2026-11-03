# Actualitzar les còpies no fiscals amb els originals aportats

[Decisió C37 i aprovació literal](../../00-control/01-governanca/EXEC-MIGRACIO-PREVALENCA-ARXIUS-I-ACTUALITZACIO-NOFISCAL-2026-11-03-37.md).
Complement de la [guia única](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md),
entre l'estructura qualificada i els lots de files absents. Aquestes ordres
descriuen l'aplicació posterior; no s'han executat a les BD DEV o producció.

## Autoritat i abast

Els originals aportats prevalen per als camps de còpia no fiscal de les18
taules del dossier inicial: 15 WEB i tres GESTIO. El pla distingeix les files
ja existents dels INSERT de files absents. Manté PK i IDPAG, dates originals,
relacions legacy copiables i camps nous del destí. `PAGAMENT`, `DATA PAG` i
`FACTURA_RELACIONADA` són camps legacy; copiar-los no genera cobraments,
factures, moviments o relacions SIF.

Les contrasenyes, configuració DEV, ACL, registres fiscals i factures
històriques continuen protegits. `gestio_dev.cobraments` és remuneració de
tutors, no la taula de transaccions Redsys. `gestio.intranet` queda exclosa.
No s'estén aquesta política a altres taules només perquè tenen el mateix nom.

## Preparar i verificar el paquet privat

La preparació integral emet automàticament:

- `authoritative_nonfiscal_updates/source_authoritative_updates.json`:
  PK, abans/després, camps modificables i pins de font/codi/contracte/manifest.
- `authoritative_nonfiscal_updates/summary.json`: recomptes agregats,
  SHA del pla i estat `PREPARED_NOT_APPLIED`.

Els plans i els literals amb dades es guarden fora de Git i DocumentRoot,
amb permisos privats. La comprovació `verify-package` de la guia s'ha de fer
abans que els modes d'execució creïn journals. El paquet antic conserva el
seu valor històric; el codi nou exigeix un paquet regenerat amb els pins nous.

L'abans d'aquest pla és el dels dumps DEV aportats. Si un export nou mostra
altres valors, el carregador no els accepta automàticament: cal revisar i
versionar els pins de destí corresponents, regenerar el pla i revisar-ne el
SHA. No canviar a mà els valors esperats ni els pins per esquivar el guard.

També es pot preparar només aquest producte, en una carpeta nova:

```sh
python3 -B scripts/migration/4bd-2026-10-29/prepare_private_authoritative_updates.py \
  --source-dir /privat/fonts-aprovades --bundle /privat/paquet-nou/batches \
  --out-private /privat/pla-actualitzacions-nou
```

La PR principal aporta també el verificador offline de completesa dels lots
INSERT, consolidat aquí i compatible amb el journal UPDATE. Complementa
`verify-package` i no és un altre migrador:

```sh
python3 -B scripts/migration/4bd-2026-10-29/verify_nonfiscal_batch_bundle.py \
  --bundle /privat/paquet-nou/batches
```

Comprova els60 lots complets, recomptes, ordre, SHA, PK duplicades i abast.
No valida els valors abans/després del pla UPDATE ni la coincidència viva.
[Contracte de l'aportació principal](MIGRACIO-VERIFICACIO-COMPLETESA-LOTS-NOFISCALS-2026-11-03.md).

El carregador reconstrueix el pla amb els cinc dumps pinats; no confia en
un indicador editable d'aprovació. Els originals han de continuar disponibles
a les rutes privades fixades al pla. Si es traslladen, regenerar i revisar
el pla a la nova ubicació; no editar-ne les rutes. La verificació del paquet
transportat és offline i no acredita que el servidor disposi dels originals.

Conservar fora del paquet el SHA del pla revisat. Els exemples següents
usen el pla de la preparació integral i un marcador de SHA que l'operador
ha de substituir pel valor extern revisat; no copiar un hash d'un pla modificat
sense tornar-lo a revisar.

## Aplicació posterior amb el runner existent

Prerequisits de la guia: exports coherents, estructura qualificada, còpia de
seguretat verificada, escriptors aturats, perfils complets per esquema o
perfil global amb UUID esperat. FK/UNIQUE actius, sessió estricta i UTC.
Els guards comproven InnoDB, columnes/PK, absència acreditada de triggers
i identitat abans de bloquejar o escriure. No desactivar guards o FK per
superar un error. Una FK que necessita un pare encara absent requereix
ordenar les fases aprovades; cap identificador provisional o FK desactivada.

```sh
python3 -B scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode dry-run --bundle /privat/paquet-nou/batches \
  --update-plan /privat/paquet-nou/authoritative_nonfiscal_updates/source_authoritative_updates.json \
  --expected-update-plan-sha256 SHA256_EXTERN_DEL_PLA_REVISAT
```

Revisar `pending_updates`, `already_present`, `missing`, `divergent`,
`selected_review_required`, abast visitat i identitats. Les files pendents
encara no estan actualitzades. Una absència o un tercer valor respecte a
l'abans/després és revisió, no INSERT ni sobreescriptura incondicional.

Només en la finestra d'aplicació autoritzada, amb els mateixos perfils i pla,
calen `PRISMA_MIGRATION_DEV_APPROVED=YES` i, per les taules sensibles,
`PRISMA_MIGRATION_REVIEWED_DATA_APPROVED=YES`, igual que al runner existent:

```sh
python3 -B scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode apply --bundle /privat/paquet-nou/batches --execute \
  --update-plan /privat/paquet-nou/authoritative_nonfiscal_updates/source_authoritative_updates.json \
  --expected-update-plan-sha256 SHA256_EXTERN_DEL_PLA_REVISAT \
  --confirm APPLY_REVIEWED_NONFISCAL_SOURCE_UPDATES
python3 -B scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode verify --bundle /privat/paquet-nou/batches \
  --update-plan /privat/paquet-nou/authoritative_nonfiscal_updates/source_authoritative_updates.json \
  --expected-update-plan-sha256 SHA256_EXTERN_DEL_PLA_REVISAT
```

Cada taula és una transacció del mateix runner. Una fila que coincideix amb
l'abans s'actualitza només en els camps aprovats; una que ja coincideix amb
el després es verifica. Un tercer estat provoca rollback del lot de la taula;
les taules anteriors confirmades es conserven i es rellegeixen en reprendre.
El readback comprova també els camps no modificats, inclosos els afegits
al destí i els timestamps `ON UPDATE`; no genera una data actual per omissió.

Repetir `apply` amb el mateix pla i journal per reprendre i després fer un
`verify` complet. No esborrar `source_update_execution_log.jsonl`, que és
privat i separat de `batch_execution_log.jsonl`; cap dels dos és el ledger
de MigrationRunner. No modificar cap entrada manualment.

L'èxit de l'àmbit requereix totes les seves taules visitades,
`pending_updates=0`, `missing=0`, `divergent=0`,
`selected_unresolved_snapshot_conflict_rows=0` i
`selected_review_required=false`. El report manté també la revisió **global**
de camps exclosos: les tres diferències de `web_dev.params` no queden
aprovades per C37. Per això un exit2/`review_required=true` global pot
persistir tot i haver verificat l'àmbit de les18 taules; no confondre'l amb
una excepció de rollback ni declarar tota la migració conciliada.

## Continuar els INSERT i el postflight

Després de verificar els UPDATE, reconstruir la prova SELECT-only de
conflictes de la guia, amb `snapshot_conflict_resolution.py` i un
`--only-table` per cada taula revisada. El seu significat no canvia: exigeix
que les files efectives ja coincideixin amb els originals. Aquesta prova
i el seu SHA extern s'afegeixen als modes INSERT originals amb
`--conflict-review` i `--expected-conflict-review-sha256`. No barrejar-los
amb `--update-plan` en la mateixa invocació.

Conservar **dues proves separades**: les18 taules WEB+GESTIO per al runner
global i només les15 WEB per a `finalize_web_data_migration.py`. El
finalitzador rebutja una prova que inclogui GESTIO; exigeix totes les taules
WEB en conflicte, també quan no tenen INSERT pendents. Per al tall actual,
la prova WEB es prepara així:

```sh
python3 -B scripts/migration/4bd-2026-10-29/snapshot_conflict_resolution.py \
  --source-dir /privat/fonts-aprovades --bundle /privat/paquet-nou/batches \
  --only-table web_dev.inscripcions --only-table web_dev.cursos \
  --only-table web_dev.curs --only-table web_dev.aula \
  --only-table web_dev.mailing --only-table web_dev.packs \
  --only-table web_dev.honoraris --only-table web_dev.inscripcions_reptes \
  --only-table web_dev.perfils --only-table web_dev.info_pack \
  --only-table web_dev.rel_cuho --only-table web_dev.pagina \
  --only-table web_dev.informacio --only-table web_dev.personal \
  --only-table web_dev.recent_titulat \
  --out-private /privat/conflictes-verificables-nomes-web.json
```

Per preparar la prova global, repetir la mateixa ordre amb
`--only-table gestio_dev.mailing_centres`, `--only-table gestio_dev.cobraments`
i `--only-table gestio_dev.informe_tutor` afegits, i una sortida **nova**
`/privat/conflictes-verificables-web-gestio.json`. Revisar i conservar fora
del paquet el SHA de cada artefacte; no intercanviar-los entre els dos usos.

Aplicar/verificar els lots de files absents, finalització IDPAG i postflight
de totes les còpies en l'ordre de la guia. Les divergències d'una taula sense
INSERT pendents també s'han de verificar; el pla UPDATE les inclou encara
que no apareguin als60 lots de files absents. Cap recompte substitueix la
comprovació de valors, referències i exclusions.

Els postflights offline sobre els dumps antics continuaran mostrant les
divergències antigues: no són exports nous després d'aplicar. La conciliació
posterior necessita exports nous coherents i comprovacions de FK. Factures
administratives, UC011, UC090, permisos i poblacions de destí en revisió
conserven els seus propietaris i gates; aquest pas no els declara resolts.
