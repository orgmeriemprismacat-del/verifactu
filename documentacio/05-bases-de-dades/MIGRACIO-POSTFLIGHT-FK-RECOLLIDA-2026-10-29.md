# Recollida de recomptes de FK físiques, només lectura

Complement del [postflight de referències](MIGRACIO-POSTFLIGHT-REFERENCIES-2026-10-29.md)
de #1410. Desenvolupament i proves locals; cap execució a DEV/producció,
importació, canvi de dades o ledger. No substitueix el runner ni les decisions
materials pendents sobre divergències.

## Instrument existent i composició

[`02_declared_fk_orphan_queries_readonly.sql`](../../scripts/migration/4bd-2026-10-29/02_declared_fk_orphan_queries_readonly.sql)
ja enumera les FK de la BD seleccionada i genera un SELECT COUNT per cada FK
compatible. Es conserva sense modificar-lo. El nou
[`collect_declared_fk_orphans.py`](../../scripts/migration/4bd-2026-10-29/collect_declared_fk_orphans.py)
reutilitza aquest SQL, pinat per SHA, i `additive_schema_runner.statements()`.
No incorpora un altre parser SQL, un executor de migracions o un ledger.

El collector executa els dos SELECT existents i els COUNT que aquests generen.
No executa SQL procedent d'un CSV o report extern. Cada recompte ha de retornar
exactament el nom de constraint esperat i un enter no negatiu. Una altra forma,
nom, resultat duplicat, cadena numèrica o booleà bloquegen el rebut.

## Connexió i consistència

L'API és:

```python
collect(db, expected_schema, expected_server_uuid, *, writers_quiesced=False)
```

El caller aporta una connexió dedicada autocommit, sense transacció activa,
i declara que els escriptors rellevants estan aturats. Cal esquema i UUID de
servidor explícits. Només s'admeten els quatre esquemes DEV coneguts o un nou
`migration_lab_*`; PRE/producció i altres noms es rebutgen.

Abans de consultar els recomptes i al final es comproven esquema/UUID,
versió/limit de concatenació, autocommit i flags d'integritat. L'inventari de FK
es torna a llegir i ha de conservar exactament la mateixa identitat, metadades
i SQL generat. Es comproven també els SHA del generador i la implementació.
No hi ha BEGIN/COMMIT/ROLLBACK, SET, locks, DDL, DML o canvi del ledger.

La quiescència és **una declaració de l'operador**, no una comprovació automàtica
del collector. La lectura és en autocommit i no afirma disposar d'un snapshot
transaccional comú a tots els COUNT. El report manté
`quiescence_automatically_verified=false` i
`cross_query_data_consistency_automatically_verified=false`.
Metadades estables no demostren que altres sessions no hagin canviat dades.

Si hi ha una transacció activa, es rebutja abans de llegir el catàleg. El
collector mai fa commit de treball aliè. Les comprovacions es repeteixen al
final; deriva d'identitat, catàleg, sessió, codi o generador impedeix emetre un
rebut correcte.

## CLI i configuració privada

La CLI reutilitza `additive_schema_runner.connection` per WEB/INTRA/laboratori.
Per GESTIO/SIF utilitza un adapter nou limitat a `gestio_dev`/`sif_dev`, amb el
mateix contracte privat `PRISMA_MIGRATION_DB_HOST`, `_USER`, `_PASSWORD` i `_PORT`.
No hi ha host, usuari, contrasenya o nom de producció per defecte, ni socket per
a esquemes DEV. No s'amplia l'allowlist dels executors d'escriptura existents.
L'adapter GESTIO de DDL existent envia SET time_zone; el nou reader no ho fa
perquè els COUNT no ho necessiten i aquesta via és només SELECT.

Exemple només per a un laboratori, amb socket privat configurat i UUID revisat:

```sh
python3 scripts/migration/4bd-2026-10-29/collect_declared_fk_orphans.py \
  --schema migration_lab_web --expected-server-uuid UUID_REVISAT \
  --writers-quiesced --out-private /privat/fk-rebut-nou.json
```

La sortida ha de ser nova, fora del checkout, i es crea0600. Els errors públics
no inclouen SQL, credencials o missatges del driver. Exit0 només significa
recompte complet de l'inventari declarat, sense orfes observats i amb flags
d'integritat activats en aquella sessió; **mai autorització de migració o GO**.
Exit2 indica revisió pendent o entrada/col·lecció bloquejada. La conclusió
d'Exit0 cobreix només l'inventari visible per a aquella connexió.

## Abast del rebut

El format `PRISMA_DECLARED_FK_COLLECTION_V1` vincula:

- esquema/UUID observats abans i després;
- SHA del generador i codi, catàlegs abans/després i SHA del cos del report;
- taula/constraint/pare de cada FK, SHA del COUNT i recompte o estat UNKNOWN;
- nombre de FK declarades, comptades i desconegudes, més orfes coneguts.

Una FK fora d'esquema, MATCH no suportat o predicat que es truncaria queda
UNKNOWN i no s'executa. Si hi ha algun cas desconegut, el total complet és NULL,
encara que els recomptes coneguts sumin zero. Amb zero FK enumerades, l'abast
no es qualifica complet i no es retorna «zero orfes».

`physical_fk_scope_complete=true` només descriu un conjunt no buit de FK
declarades **visibles per a la connexió** amb tots els COUNT recollits sota la
quiescència declarada. `information_schema` pot ocultar taules o constraints per
privilegis: un catàleg visible estable no acredita totes les FK de l'esquema,
encara que cada recompte visible doni zero. Un catàleg buit tampoc prova que
no existeixi cap FK. No es comproven ni s'amplien privilegis en aquest collector.
El rebut usa `VISIBLE_DECLARED_PHYSICAL_FKS_IN_ONE_SCHEMA_ONLY` i manté
`metadata_visibility_automatically_verified=false` i
`schema_wide_fk_coverage_certified=false`. No
comprova relacions PHP, referències interservei no declarades, dades omeses,
autoritat econòmica/fiscal o integritat de tota la migració. Sempre manté
`full_reference_orphan_postflight_complete=false`,
`historical_reconciliation_complete=false`, `application_allowed=false` i
`ready_for_cutover=false`.

El SHA intern no és una signatura del servidor. Un report/CSV extern editat
o amb zeros no prova per si sol execució real, quiescència o frescor; mai pot
substituir les comprovacions de la connexió efectiva o autoritzar escriptures.

## Proves

23 casos locals:20 purs amb cursor simulat i3 MySQL8.0.40 en nous esquemes
`migration_lab_*`. Cobreixen composició/identitat, quiescència i autocommit,
deriva de catàleg/UUID/codi, comptadors incorrectes, producció/credencials/socket
refusats, fuites d'abast, zero FK sense GO, FK composta amb NULL i un orfe real,
truncació i referència fora d'esquema. Les files sintètiques es preserven.

Els CREATE/INSERT/SET del muntatge de fixtures només es fan al laboratori;
el collector executa exclusivament SELECT. No s'ha consultat cap BD real ni
s'ha validat el seu estat de FK.
