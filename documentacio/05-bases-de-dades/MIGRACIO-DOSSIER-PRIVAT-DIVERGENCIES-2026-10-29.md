# Dossier privat dels conflictes del snapshot inicial

Continuació de #1410 dins l'[encàrrec09](../../00-control/01-governanca/EXEC-MIGRACIO-CONTINUACIO-PROVES-CONFLICTES-2026-10-29-09.md).
El dossier concreta què difereix perquè els propietaris de dades ho puguin
revisar. **No resol cap fila, no aprova el destí, no escriu dades ni autoritza
una migració.** No és el contracte que el runner utilitza per comprovar
coincidències actuals.

## Reutilització i procedència

[`prepare_private_divergence_dossier.py`](../../scripts/migration/4bd-2026-10-29/prepare_private_divergence_dossier.py)
reutilitza `_reconstruct` de `snapshot_conflict_resolution.py`, els callbacks
ja existents i els comparadors originals. Captura les mateixes PK conflictives
des dels cinc dumps pinats i comprova el seu recompte exacte contra l'índex
immutable. Després localitza les files del destí **inicial**, fent servir el
parser i les regles de PK existents; no hi ha un segon detector de conflictes.

Els hashes dels cinc inputs, manifest i codi es comproven abans/després dels
recorreguts i d'escriure. S'han de trobar exactament totes les PK capturades,
sense duplicats o canvis de layout. Una fila inicial absent, PK no acreditada,
deriva dels fitxers o canvi de sortida bloqueja la generació; no es reclassifica
la fila ni es produeix un resultat verd parcial.

## Sortida privada, fora de Git

L'API és `build(bundle, inputs, only_tables, out_private)`. `inputs` requereix
les cinc claus `legacy_gestio`, `web_dev`, `gestio_dev`, `intranet_original` i
`intra_dev`. La carpeta de sortida ha de ser nova i fora de tot el checkout.
El directori és0700 i els fitxers0600, sense sobreescriptura:

- `divergences.jsonl`: taula, PK i camps que difereixen, amb els literals SQL
  projectats d'origen i els del destí inicial. Inclou la raó de classificació i
  les columnes exclusives del destí només com a metadades, mai com a autoritat.
- `dossier_summary.json`: recomptes, abast, SHA i límits. No conté valors de
  persona o PK. Un agregat no acredita resolució material o estat del hosting.

No es produeixen CSV, HTML cru, SQL, plans d'UPDATE o fitxers d'aprovació. Els
literals es mantenen com strings JSON; no s'executen. `NULL`, columna absent,
string buit, zero i dates zero són estats diferents. No es transformen dates
zero en NULL ni dates actuals.

Per camp comercial es torna a cridar `records_match` amb una sola columna i
els tipus declarats als dumps. Les representacions que només difereixen per
la projecció INT→text ja aprovada van a `approved_projection_fields`, separades
de `changed_fields`. Un altre camp divergent no fa desaparèixer aquella
equivalència. Els tipus desconeguts i altres transformacions continuen en
revisió. INTRA manté la comparació literal de la projecció inert original.

## Secrets i dades personals

Totes les taules `params` queden fora del dossier, inclosa INTRA.params. Els
seus conflictes continuen al recompte global. També es mantenen fora factures,
la intranet antiga retirada, RBAC i els altres dominis exclosos de COPY.

Els camps de contrasenyes, tokens, claus, credencials i altres noms sensibles
del perfil versionat s'escriuen únicament com `{"redacted":true}` als dos
costats: cap valor ni hash del camp. PASSWORD/VALOR d'INTRA no recuperen les
credencials o configuració de producció; params ni tan sols es selecciona.
Una PK sensible o un layout no acreditat es rebutgen.

Les PK i els camps personals de negoci que cal comparar continuen sent dades
personals, encara que només es mostrin camps canviats. S'han de custodiar amb
accés restringit fora del repositori i del DocumentRoot. La redacció identifica
camps pel perfil de noms i les projeccions aprovades; no és un detector del
significat de text lliure. No publicar notes o còpies del JSONL, ni incorporar-lo
a un comentari, issue o PR. A Git només hi van el codi i agregats revisats.

## Preparar-lo offline

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_private_divergence_dossier.py \
  --source-dir /privat/fonts --bundle /privat/paquet/batches \
  --all-copy-conflicts --out-private /privat/dossier-nou
```

Per una revisió acotada es pot repetir `--only-table schema.taula` en lloc
de `--all-copy-conflicts`. L'abast ha de ser explícit i no buit. Si no hi ha
cap conflicte copiable, el preparador superior ho informa com a no generat;
no converteix l'absència de dossier en GO. Una taula explícita sense conflictes
pot generar un dossier buit, que continua amb `ready_for_cutover=false`.

Exit0 només significa dossier generat; exit2 indica entrada/procedència
bloquejada. stdout només publica recomptes agregats i flags. Les sortides
mantenen `application_allowed=false`, acceptació manual desautoritzada,
`historical_reconciliation_complete=false` i `live_verification_performed=false`.

Aquest és un diagnòstic dels **snapshots inicials**. Per saber si avui una fila
ja coincideix, cal el [contracte de comprovació actual](MIGRACIO-REVISIO-CONFLICTES-SNAPSHOT-2026-10-29.md)
amb UUID/esquema/valors efectius. Els propietaris encara han de decidir què
correspon fer quan persisteix una divergència; aquest dossier no ho executa.
