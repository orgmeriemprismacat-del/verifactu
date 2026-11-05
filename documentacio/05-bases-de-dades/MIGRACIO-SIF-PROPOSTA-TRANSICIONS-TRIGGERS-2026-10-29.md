# SIF: proposta delimitada per a les transicions de triggers 15–20

**Tall16 històric: PROPOSTA. SUPERADA PARCIALMENT PER**
[EXEC17](../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17.md):
la responsable aprova amb «si» exclusivament els cinc noms i assajos de
laboratori proposats. No és una autorització d’aplicació real. La limitació
de represa quan falta un predecessor continua vigent. Implementació/proves
s’acrediten separadament; les expressions pendents següents són del tall16.

**Proposta original conservada:** revisió documental, sense implementar
canvis de PHP, executar SQL o autoritzar DROP. La prohibició vigent es conserva.
La proposta no amplia el prefix qualificat actual, que continua acabant al14.
Fonts de governança: [EXEC16](../../00-control/01-governanca/EXEC-MIGRACIO-PREFIX-CANONIC-SENSE-DROP-2026-10-29-16.md)
i [ruta pendent](MIGRACIO-SIF-RUTA-PENDENT-RESOLUCIO-TRIGGERS-2026-10-29.md).
No resol els altres74 fitxers ni certifica la migració completa.

El canvi revisable seria desenvolupar i provar, només en laboratoris nous
`migration_lab_*` amb MySQL8.0.40 sense xarxa, transicions entre cossos canònics
concrets. Mantindria fonts originals, MigrationRunner, ledger únic i registre
només després de postcondicions completes. **No s’ha aprovat aquesta excepció.**
Fins que es decideixi, el pas15 continua bloquejat.

## Fonts llegides i identitat de cada transició

Números del [pla original de88 pendents](../../scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json).
S’han contrastat els SHA del pla amb els bytes dels vuit fitxers següents.
Les línies delimiten els CREATE originals, inclòs tot el cos, i els DROP
anteriors. No són fragments nous per importar manualment.

| Pas / font canònica | SHA-256 del fitxer complet |
| --- | --- |
|13 · [state_pointer](../../sif/database/migrations/2026_10_08_000004_harden_uc010_state_pointer.sql)|`62cf2f4cc7e61992bd425f175464f003be57c1f9b45f1c8b086005869cc996b0`|
|14 · [version_state_machine](../../sif/database/migrations/2026_10_08_000005_harden_uc010_version_state_machine.sql)|`89b5fda33a526485cb9768bbfd6c191c69c322af5f675b9922ad7b14a8ffe21d`|
|15 · [authoritative_inserts](../../sif/database/migrations/2026_10_08_000006_harden_uc010_authoritative_inserts.sql)|`b93dd584d9f3a23c5cbbec4441985df929ac99da54b5565b16fb95b888c266c3`|
|16 · [authoritative_clock](../../sif/database/migrations/2026_10_08_000007_harden_uc010_authoritative_clock.sql)|`e3dde35be1e318440c0463c93d47c7a153948b334c6cd7b57ce7f876ac66d344`|
|17 · [seed_migration_ledger](../../sif/database/migrations/2026_10_08_000008_add_seed_migration_ledger.sql)|`ca8ff02e16e3660e368be8ef61c14b456aed4db5a93db18e7ba91c107165f5c6`|
|18 · [state_lock_version](../../sif/database/migrations/2026_10_08_000009_harden_uc010_state_lock_version.sql)|`c32b4d2b427da07c768e57ede2551200755f36b18cbaba1d82ccda4b69bebbb8`|
|19 · [activation_chain](../../sif/database/migrations/2026_10_08_000010_harden_uc010_activation_chain.sql)|`19b026e86a75e1208bc8f5993697957c3d2c01bba91a1f1922bf8d83455a8451`|
|20 · [legacy_active_lock](../../sif/database/migrations/2026_10_08_000011_normalize_uc010_legacy_active_lock.sql)|`9a732bb659557761605235c5ab6f15fd050cfd409af960ad779b99bdb86d4110`|

| Pas | Trigger exacte, taula / event BEFORE | Predecessor acreditable | Successor i efecte |
| --- | --- | --- | --- |
|15|`trg_sif_version_validate_insert`, `sif_version` / INSERT|14, CREATE10–18|15, DROP7 / CREATE8–29. Afegeix validació completa de l’evidència autoritativa.|
|15|`trg_sif_declaration_validate_insert`, `sif_declaration` / INSERT|Absència acreditada al tancament del14|15, DROP31 / CREATE32–60. Exigeix versió DRAFT i evidència d’aprovació vàlida. Si és absent, crear sense executar DROP.|
|15|`trg_sif_version_activation_validate_insert`, `sif_version_activation` / INSERT|Absència acreditada al tancament del14|15, DROP62 / CREATE63–136. Coherència runtime, singleton, declaració, anterior i backup. Si és absent, crear sense DROP.|
|16|`trg_sif_version_validate_insert`, `sif_version` / INSERT|15, CREATE8–29|16, DROP11 / CREATE12–35. Manté validacions i fixa `CREATED_AT=NOW(6)`.|
|16|`trg_sif_version_validate_update`, `sif_version` / UPDATE|14, CREATE21–61|16, DROP37 / CREATE38–80. Manté identitat/state machine i fixa el rellotge d’activació.|
|16|`trg_sif_declaration_validate_insert`, `sif_declaration` / INSERT|15, CREATE32–60|16, DROP82 / CREATE83–120. Fixa aprovació/creació i comprova ordre temporal respecte de la versió.|
|16|`trg_sif_version_activation_validate_insert`, `sif_version_activation` / INSERT|15, CREATE63–136|16, DROP122 / CREATE123–205. Fixa creació del journal i exigeix aprovació≤activació≤journal.|
|18|`trg_sif_version_state_validate_pointer`, `sif_version_state` / UPDATE|13, CREATE8–36|18, DROP4 / CREATE5–43. Increment exacte de `LOCK_VERSION` i canvi obligatori de pointer.|
|20|`trg_sif_version_state_validate_pointer`, `sif_version_state` / UPDATE|18, CREATE5–43|20, DROP10 / CREATE23–61: CREATE idèntic. El problema addicional és l’UPDATE12–21.|

La igualtat18/20 s’ha comprovat sobre el CREATE complet delimitat, amb trim
exterior i salts LF: SHA-256
`f5d5d62553aa1860095673e030a4da037cd074bf5d5523c9d8e4fe6a07405e02`.
Això no acredita que tot el fitxer20 sigui equivalent al18: el seu DML s’ha de
qualificar separadament.

El17 crea/verifica `sif_seed_migration` (línies4–8), sense executar seeds.
El19 crea `trg_sif_version_activation_validate_chain` (DROP6 / CREATE7–44).
Si l’absència inicial és acreditada, no necessita DROP. Comparteix BEFORE INSERT
amb el validador de journal del16: s’hauria de qualificar l’ordre complet
`validate_insert`→`validate_chain` (ordres1/2), sense admetre triggers extres.
No es pot saltar17 o19 per arribar al20. Aquests dos contractes també estan
pendents d’implementació/qualificació al prefix delimitat.

## Canvi necessari al mateix runner

[`Uc010GovernancePrefixRecoveryGuard::selectedContracts()`](../../sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php)
exigeix actualment definicions idèntiques quan dos fitxers repeteixen el mateix
nom. És correcte per als triggers immutables repetits9/12, però incompatible
amb els cossos efectivament diferents14→15→16 i13→18. Afegir fitxers a la seva
llista o admetre tots els noms no resol aquest contracte.

[`MigrationRunner::planStructurePrefix()`](../../sif/src/Database/MigrationRunner.php)
revalida també cada fitxer ja registrat. Després d’una substitució legítima,
el postflight del14 continuaria esperant el seu antic `validate_insert`;
el del13 continuaria esperant el pointer anterior. Caldria adaptar la
qualificació contextual d’aquests postflights, abans d’ampliar cap límit.
El guard ordinari `assertBefore()` tampoc és una recuperació equivalent:
alguns passos comproven presència o absència d’una cadena del cos, sense
acreditar tota aquesta transició.

La proposta seria un mapa tancat de procedència per objecte, dins els helpers
existents, amb aquests criteris:

1. Llegir i validar tots146 fitxers, baseline58 i progrés contigu del ledger
   canònic. Cada registre conserva el nom/SHA original. No saltar predecessors
   ni marcar successos provisionals abans de completar el fitxer.
2. Per a cada objecte ja consolidat, exigir el cos de l’últim productor canònic
   **ja registrat**, amb taula, event, cos íntegre, ordre i context exactes.
   Els efectes d’un fitxer anterior que no hagin estat substituïts expressament
   continuen exigibles. Un successor seleccionat però no registrat no autoritza
   per si sol el seu cos en qualsevol estat físic.
3. Només el primer fitxer pendent pot tenir un estat parcial tancat, compatible
   amb l’ordre dels seus fragments. Per exemple, al15: vector inicial
   `(versió14, declaració absent, journal absent)`; després de cada CREATE,
   `(versió15, absent, absent)`, `(versió15, declaració15, absent)` i finalment
   `(versió15, declaració15, journal15)`. Qualsevol altre ordre, cos del16
   prematur, absència d’un predecessor registrat o objecte extra és revisió.
4. Al16, les quatre substitucions han de seguir l’ordre del fitxer: cos16 en
   un prefix dels fragments i predecessor15/14 exacte en la resta. No acceptar
   una combinació arbitrària de versions de trigger ni buscar-hi només un
   SIGNAL o `NOW(6)`. Revalidar el conjunt abans i després de cada fragment.
5. Un fitxer complet però sense registre pot acreditar les postcondicions
   físiques i reprendre el registre mitjançant el runner, només si tots els
   efectes del fitxer queden provats. El20 requereix també la prova del DML.
   Si15 no està registrat, un conjunt físic del16 no permet inventar el15.
6. A l’estat final exigir tots els cossos més recents registrats, defaults,
   CHECKs, índexs, claus i triggers immutables que continuïn vigents. La taula
   de transicions no és una excepció a la resta dels guards ni una allowlist.

La identitat del target, sessió, defaults heretats, fonts/helpers i pla privat
continuaria vinculada al report revisat i revalidada abans del DDL/registre.
La taula de procedència i la seva implementació també quedarien vinculades.
Cap parser SQL genèric ni segon executor. `migrate()` ordinari i seeds no
serien el punt d’entrada d’aquest assaig.

## Límit de represa: absència després d’un DROP

MySQL no ofereix un ALTER del cos de trigger. DROP i CREATE són DDL separats,
amb commits implícits: una transacció PHP no elimina la finestra sense guard.
El lock `GET_LOCK` del runner serialitza altres runners que el respecten;
no impedeix escriptures de PHP, workers, cron o sessions SQL externes.

| Estat observat | Tractament proposat, encara no implementat |
| --- | --- |
|Predecessor exacte present, fitxer pendent|Després de nova revalidació i quiescència acreditada, permetre exclusivament aquella substitució revisada si una futura decisió l’autoritza.|
|Successor exacte present després de CREATE, fitxer encara pendent|Verificar el vector parcial admissible i tots els altres efectes; continuar només fragments pendents. No tornar a eliminar un successor exacte.|
|Successor complet exacte, fitxer ja registrat|Replay sense DDL; postflight complet segons procedència canònica registrada.|
|Trigger que havia d’existir absent després d’interrupció entre DROP/CREATE|**REVISIÓ / NO-GO de represa automàtica.** No completar-lo assumint que el mateix runner l’ha eliminat.|
|Cos/event/ordre/context divergent o metadades no acreditades|Revisió sense substituir-lo o fabricar registres.|

El ledger actual només desa `MIGRATION_FILE`, `SHA256` i `APPLIED_AT` d’un
**èxit complet**; no té un intent durable anterior al DROP. El hash del pla,
un flag de quiescència o el registre del predecessor no proven que una
absència actual sigui conseqüència d’una eliminació autoritzada. Un fitxer
local d’intenció no autenticat tampoc resol aquesta prova. No s’ha identificat
un mecanisme existent que permeti acreditar-la després de perdre el procés.

Per tant, aquesta proposta limitada **no promet recuperació automàtica de la
finestra DROP/CREATE**. En un laboratori fallit es conservarien esquema i logs;
es podria repetir l’assaig en un laboratori nou restaurat fidelment des del
backup, sense DROP/TRUNCATE de l’anterior ni reparacions del ledger. Una
recuperació automàtica d’aquella absència necessitaria un disseny d’intent
durable i autenticat amb una decisió nova, coordinat amb el runner. Aquí no
es crea una taula d’intents, un segon ledger ni registres canònics provisionals.
Aquesta limitació s’hauria de resoldre abans de certificar represa completa.

## Dades, visibilitat i finestra de manteniment

L’assaig proposat mantindria governança/declaracions/USOC buides i singleton
inicial `ID=1`, pointer NULL, lock0. Les factures històriques, línies, relacions,
claims tècnics i timestamps preexistents es conservarien. No es provaria el
rellotge inserint versions, aprovacions o activacions reals. Els nous triggers
modifiquen el comportament de futurs INSERT/UPDATE; crear-los no autoritza
invocar aquell circuit.

Abans d’eliminar un predecessor s’haurien d’acreditar metadades completes
amb el [qualificador de visibilitat existent](../../sif/src/Database/DirectTriggerMetadataVisibility.php),
incloent collisions de nom fora de les taules esperades. Una consulta buida
amb visibilitat incerta és revisió. Caldria mantenir ordre total de tots els
triggers del mateix event, definer/context, motor, columnes referenciades,
collations, defaults, índexs i CHECKs; el CHECK de declaració continuaria
sent només l’exacte i ENFORCED qualificat pel pas12.

La quiescència hauria d’existir durant tota l’operació i una eventual fallada:
serveis/cron/workers que puguin escriure aturats, sense sessions d’aplicació
actives i sense possibilitat de reconnexió fins al postflight. Un boolean
CLI, el named lock i una lectura puntual de processlist no proven tot això.
En laboratoris nous sense xarxa, sense processos d’aplicació i amb accés
únicament pels sockets dels processos d’assaig controlats, aquesta frontera
és acotable. No s’han desenvolupat ni executat ordres de permisos,
GRANT/REVOKE, manteniment o actuacions sobre el hosting.

## Pas20: separar DDL repetit i normalització material

El CREATE del20 és igual al18; si el trigger exacte ja hi és, no caldria
eliminar-lo o recrear-lo. Però abans de considerar el fitxer complet caldria
avaluar exactament el predicat de les línies12–21: singleton1, lock0,
pointer no NULL i journal d’activació buit.

- Amb governança buida i singleton inicial acreditats, aquell predicat té
  zero candidats. Un guard futur podria provar i ometre l’UPDATE sense efecte,
  conservar el trigger exacte18/20 i totes les cel·les del singleton, i deixar
  que només el runner registrés el20 després de totes les postcondicions.
- Amb algun candidat o amb història de governança no buida, aquesta proposta
  no aprova normalització. El resultat seria revisió material: explicar quin
  lock canviaria i la seva relació amb pointer/journal. No activar versions,
  corregir el lock o alterar història per fer passar el guard.
- Un recompte zero aïllat no basta si l’esquema, les dades relacionades,
  el predecessor o la quiescència no estan acreditats. Revalidar abans/després;
  qualsevol divergència atura el registre. No donar per passat el20 perquè
  només coincideix el seu trigger.

## Excepció que es podria revisar i proves exigibles

Una eventual decisió expressa es limitaria a **desenvolupar i executar assajos
locals** de DROP TRIGGER sobre cinc noms: `trg_sif_version_validate_insert`,
`trg_sif_version_validate_update`, `trg_sif_declaration_validate_insert`,
`trg_sif_version_activation_validate_insert` i
`trg_sif_version_state_validate_pointer`, exclusivament en les transicions
15/16/18 de la matriu, amb predecessors exactes i les condicions anteriors.
Els CREATE amb absència inicial acreditada del15/19 i el cas nul del20
s’haurien de qualificar sense DROP. No s’inclouria DROP CHECK, DROP TABLE,
TRUNCATE, eliminació de dades, seeds, DML de factures, nous hashes fiscals,
AEAT, cobraments, SMTP, SQL a cap BD DEV/producció, activacions o merges.
La decisió sobre una futura aplicació real seria separada.

Les proves noves haurien d’acreditar predecessor/successor íntegres, cada
vector parcial admès, tots els altres vectors rebutjats, ordre/context/definer
divergents, visibilitat incerta, fonts/target/session canviats, ledger amb
salt i cos futur sense successor registrat. També interrupció després de
cada CREATE abans del registre, replay0DDL, i interrupció entre DROP/CREATE
**rebutjada amb absència conservada i ledger sense avançar**. El cas nul20
hauria de preservar totes les cel·les; els casos materials no podrien executar
UPDATE. No s’han executat aquestes proves ni es compten com a PASS.

Només després d’una decisió i d’aquesta implementació/qualificació es podria
ampliar el límit. Aquesta proposta aporta un tram concret revisable i deixa
explícit el buit d’intent durable; no converteix el desenvolupament pendent en
un pas d’aplicació posterior ni substitueix una decisió de la responsable.
