# SIF: prefix canònic revisat i backfill tècnic al MigrationRunner

Desenvolupament de #1410 sota
[EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15](../../00-control/01-governanca/EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15.md).
Ampliació sota [EXEC-MIGRACIO-PREFIX-CANONIC-SENSE-DROP-2026-10-29-16](../../00-control/01-governanca/EXEC-MIGRACIO-PREFIX-CANONIC-SENSE-DROP-2026-10-29-16.md).
La limitació inicial a vuit fitxers d’EXEC15 queda superada parcialment
pel suport qualificat dels sis passos següents; es conserva la seva evidència.
La modalitat delimitada forma part de
[`MigrationRunner`](../../sif/src/Database/MigrationRunner.php), amb el mateix
lock d'esquema, inventari complet, validació del ledger i camí de registre.
No s'ha executat sobre les quatre BD DEV o producció.

## Abast executable implementat

El límit admès és d’un a catorze fitxers del prefix **original** del pla revisat.
Els passos 1–7 són recuperacions additives qualificades; el pas 8 inclou també
INSERT de cobertura tècnica d’identitats ja existents, amb el preflight canònic.
Els passos 9–14 completen metadades d’outbox i governança buida amb fonts
exactes, sense DROP, UPDATE de dades o transició de versió.

| Pas | Fitxer canònic | Recuperació qualificada |
| --- | --- | --- |
| 1 | `2026_10_02_000033_allow_usoc_course_change_execution.sql` | Afegir CHECK final absent o verificar el final exacte; CHECK antic/divergent queda en revisió |
| 2 | `2026_10_04_000001_harden_uc010_version_governance.sql` | Completar només objectes absents i verificar exactament els existents; cap substitució divergent |
| 3 | `2026_10_04_000002_harden_uc010_singleton_state.sql` | CHECK/trigger absents o exactes, governança buida i singleton inicial; no UPDATE de pointer |
| 4 | `2026_10_04_000033_serialize_usoc_validation_by_inscription.sql` | Columna generada i índex únic de serialització, absents o exactes; duplicats/divergències en revisió |
| 5 | `2026_10_08_000001_add_aeat_attempt_release_id.sql` | Columna nullable i índex de release, sense enviament AEAT |
| 6 | `2026_10_08_000001_add_debt_claim_case.sql` | Dues taules buides amb contractes de columnes, claus, FK i CHECK; cap reclamació |
| 7 | `2026_10_08_000001_guard_active_usoc_course_change.sql` | Clau generada i índex únic de canvi actiu, absents o exactes; cap operació USOC |
| 8 | `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` | Crear/verificar registre tècnic i completar només identitats absents des de fact_rels existent; cap importació de factura o hash fiscal |
| 9 | `2026_10_08_000001_harden_uc010_declaration_immutability.sql` | Crear/verificar els dos triggers immutables exactes; cap substitució |
| 10 | `2026_10_08_000002_add_notification_cancellation.sql` | Dues columnes nullable, amb ordre i col·lació qualificats; cap cancel·lació o enviament |
| 11 | `2026_10_08_000002_harden_uc010_single_activation.sql` | Índex únic absent o exacte, amb duplicats/divergències en revisió |
| 12 | `2026_10_08_000003_normalize_uc010_declaration_status.sql` | Declaracions buides: provar UPDATE sense efecte, ometre’l i completar default APPROVED/CHECK/triggers exactes |
| 13 | `2026_10_08_000004_harden_uc010_state_pointer.sql` | Trigger exacte del pointer absent o ja qualificat; cap canvi de pointer |
| 14 | `2026_10_08_000005_harden_uc010_version_state_machine.sql` | Tres triggers de versió absents o exactes; cap versió o transició creada |

El guard existent conserva la qualificació de governança buida i les
postcondicions de cada fitxer. La font i el SHA originals es mantenen. Una
recuperació que ja tingui tots els efectes exactes pot retornar DO 0; el runner
continua sent l'únic que registra el fitxer complet després del postflight.

El límit 15 es rebutja abans d'escriure. No hi ha fallback que executi
SQL original d'un fitxer no qualificat, ni filtratge de l'inventari per amagar
predecessors o errors. La modalitat ordinària `migrate()` manté el seu
comportament anterior: tots els pendents, guards ordinaris i després seeds.
No fer-la servir com si fos aquesta modalitat delimitada.

### Pas8: cobertura tècnica i represa

[`HistoricalInvoiceIdentityMigrationRecoveryGuard`](../../sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php)
reutilitza `HistoricalInvoiceLegacyCoveragePreflight`. Qualifica totes les
fonts i totes les identitats preexistents abans de qualsevol CREATE o INSERT,
comprova el contracte físic complet del destí i rebutja qualsevol contingut
divergent o efecte lateral desconegut. Font exacta i destí absent: SQL canònic
complet. Destí parcial exacte: la mateixa projecció només per identitats
absents. Destí complet exacte: DO0. El postflight torna a verificar el conjunt
complet abans que el runner registri el fitxer. No hi ha UPDATE, REPLACE,
IGNORE o adopció per simple presència d’una taula.

El registre s’alimenta de les relacions SIF existents; no construeix factures,
no crida el writer UC011 ni genera UUID o hashes fiscals. No resol les
identitats divergents ni els casos materials pendents de l’importador.
La sortida del pla diferencia `QUALIFIED_TECHNICAL_IDENTITY_BACKFILL` dels
passos additius. El nom històric del CLI conté `structure`, però una selecció
amb límit igual o superior a 8 inclou aquest INSERT tècnic explícitament revisat.


### Governança buida i replay dels passos 9–14

[Uc010GovernancePrefixRecoveryGuard](../../sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php) qualifica només els cinc fitxers de
governança enumerats, amb SHA canònic i objectes complets. Versions,
activacions, execucions USOC i declaracions han de romandre buides, i el
singleton inicial es conserva. El pas 12 modifica només la definició de
STATUS: l’UPDATE de files s’omet després de provar que no tindria efecte.

El runner passa als guards la selecció original contigua del pla revisat.
Per repetir els primers passos després dels 13/14, el guard inicial només
pot acceptar triggers addicionals si pertanyen a aquella selecció i són exactes
en font/SHA, taula, event, cos, ordre i context. Un nom conegut amb cos diferent
continua bloquejat. No es pot afegir un context aliè o ampliar una revisió de
vuit passos des del caller. Els APIs anteriors amb context per defecte i la
modalitat ordinària conserven el comportament anterior.

El pas 15 canvia un cos de trigger creat al 14. El veto de DROP continua
vigent i MySQL no permet ALTER del cos: el mode rebutja el límit 15 abans
d’escriure. [Resolució pendent i fonts exactes](MIGRACIO-SIF-RUTA-PENDENT-RESOLUCIO-TRIGGERS-2026-10-29.md).


## Revisió i vincle immutable

`planStructurePrefix()` comprova amb SELECT i fitxers locals:

- SHA del pla original, inventari complet i ordre de les fonts canòniques;
- noms/hashes del ledger existent, incloses totes les migracions de base;
- prefix seleccionat ancorat al pla original, no als següents pendents del moment;
- servidor/esquema explícits i sessió UTC, strict SQL mode, FK/unique checks
  actius, autocommit i client utf8mb4;
- context de creació de triggers: modes, charset/collation de connexió,
  collation de la BD i fingerprint privat del compte definidor;
- defaults, motor i opcions de les taules base preexistents dels passos 4–7, 10 i 12:
  una col·lació unicode/0900 admesa individualment no pot canviar després de
  la revisió; no es vinculen columnes mutables ni objectes nous per crear,
  inclòs el default de la columna STATUS que el pas 12 modifica;
- bytes dels nou helpers runtime implicats i inventari de seeds exclosos;
- forma canònica del ledger (motor, collation, columnes/defaults/EXTRA,
  ordinal, comentaris, PK completa i restriccions) i absència acreditada de triggers;
- estat físic de cada fitxer seleccionat, inclosos els que ja estan registrats.

El report separa `review_binding` immutable de l'estat físic variable. L'SQL
que encara faria falta té un digest de previsualització. Si un procés s'atura
després del DDL i abans del registre, només les postcondicions completes del
guard poden qualificar aquella represa; no s'accepta una simple presència de noms.
El compte i els seus fingerprints són només del fitxer de revisió privat.

En aplicar, `migrateStructurePrefix()` exigeix el report revisat, confirmació
literal i quiescència declarada. Adquireix el lock canònic i repeteix fonts,
sessió, identitat, ledger i proves abans de cada fitxer i després del DDL,
abans d'escriure el registre. No crea ni repara un ledger absent/divergent.
No executa seeds. Una transacció aliena oberta es rebutja per evitar el COMMIT
implícit de DDL sobre treball del caller.

La represa només admet una part inicial contigua ja registrada del prefix
seleccionat. Un pas posterior registrat sense predecessors o un nom fora
d'aquella selecció bloqueja i exigeix una revisió nova. Repetir el mateix
prefix complet verifica els objectes i registra zero passos nous; no desplaça
la selecció cap al següent fitxer no seleccionat.

## CLI per a una aplicació posterior controlada

[`apply-structure-migration-prefix.php`](../../sif/scripts/apply-structure-migration-prefix.php)
reutilitza ConnectionFactory i el mateix runner. Requereix configuració
privada explícita, entorn local/test/development i servidor/esquema esperats.
ConnectionFactory configura NAMES; la sessió dedicada de la CLI configura UTC.
No es rebaixa ni reemplaça SQL mode. El mètode de planificació només consulta;
la configuració de connexió inclou aquells SET de sessió.

Exemple de guia, no instrucció d'execució autoritzada al hosting en aquest encàrrec:

```sh
php sif/scripts/apply-structure-migration-prefix.php --plan \
  --reviewed-plan=/privat/paquet/sif_pending_plan.json \
  --expected-plan-sha256=SHA_DEL_PLA_REVISAT \
  --expected-schema=ESQUEMA_REVISAT --expected-server-uuid=UUID_REVISAT \
  --limit=14 --out-private=/privat/revisio-prefix.json
```

Revisar tot el report i els objectes/dades abans del pas següent. La sortida
nova es crea fora del checkout amb permisos 0600, sense sobreescriure.

```sh
php sif/scripts/apply-structure-migration-prefix.php --execute \
  --reviewed-plan=/privat/paquet/sif_pending_plan.json \
  --expected-plan-sha256=SHA_DEL_PLA_REVISAT \
  --expected-schema=ESQUEMA_REVISAT --expected-server-uuid=UUID_REVISAT \
  --limit=14 --reviewed-prefix=/privat/revisio-prefix.json \
  --expected-prefix-sha256=SHA_DE_LA_REVISIO \
  --confirm=APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX --writers-quiesced \
  --out-private=/privat/resultat-prefix.json
```

Exit 1: revisió produïda, no GO global. Exit 0: execució del prefix seleccionat
completada. Exit 2: bloqueig. Els resultats mantenen
`full_package_certified_complete=false` i `application_allowed=false` per al
conjunt; els camps de fitxers seleccionats i registres nous descriuen només
l'abast acotat. Quiescència és una declaració de l'operador, no una garantia
que el lock canònic aturi altres writers.

## Verificació anterior: EXEC15, prefix de vuit passos

La verificació nativa final4–7 té26 casos/294 comprovacions i18 casos purs.
La recuperació8 té19 casos/120 comprovacions i45 pures. Els rebuts es vinculen
als SHA finals; els anteriors dels tres passos conserven el seu abast.

Assaig final amb fonts congelades: **429 proves Python correctes, zero omissions**,
amb tots els opt-in de fonts privades/MySQL activats. El snapshot SIF restaura95
definicions/307 CREATE-ALTER i els58 registres originals del ledger; el mateix
runner completa els vuit passos, ledger66, després d’una interrupció real entre
DDL i registre. Conserva tots els registres originals i camps del singleton;
replay i CLI real afegeixen0, límit9 rebutjat. No restaura totes les dades SIF
ni els triggers originals; el backfill8 amb història es prova separadament amb
fixtures sintètiques, no sobre tot el dump fiscal. La preparació offline genera
3.075 candidates/60 lots/37 taules, amb39 pins runtime i13 contractes, sense
connexions. [Evidència final15](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-prefix-canonic-consumidors.json). Cap autorització d’aplicació integral.


[`run-structure-migration-prefix-no-db.php`](../../sif/tests/run-structure-migration-prefix-no-db.php)
exerceix les fronteres de procedència, prefix contigu, represa sense desplaçar
la finestra, límit 9, confirmació/quiescència i rebutjos CLI abans de
connectar. Les proves natives del guard i de restauració incremental es
documenten separadament amb les seves fonts i evidències; una prova pura no
certifica la forma actual del hosting.

Passada focal anterior a l’ampliació 4–7: 27 casos purs del prefix i CLI correctes, més 13 regressions
del planner existent i quatre lint PHP correctes, en container sense xarxa.
Log privat `continuation15-structure-prefix-final-pure-lint.log`; cap connexió
o SQL s'ha executat en aquesta passada focal.

Tall anterior abans d’incorporar el pas 8: 29 casos purs del prefix/CLI i les mateixes 13
regressions del planner correctes, sense SQL, en container sense xarxa.
Log privat `continuation15-prefix-seven-pure-r1.log`. Els límits 4 i 7 són
acceptats amb l’inventari complet 146; el límit 8 es rebutja abans de connectar.

Tall final amb el pas 8 i el vincle dels defaults heretats: **35 casos purs
del prefix/CLI, 13 regressions del planner i quatre lint PHP correctes**,
en container sense xarxa i sense connexions a BD. El canvi de default USOC
unicode↔0900 respecte de la revisió es rebutja abans de DDL; també es rebutgen
metadades de taula incompletes, duplicades o inesperades.
Log privat `continuation15-prefix-eight-final-pure-lint-r2.log`.

## Verificació actual i límits d’EXEC16

Les proves del prefix ampliat i del replay amb context seleccionat s’han
de vincular als SHA finals dels nou helpers. Els rebuts anteriors de vuit
passos no acrediten els sis afegits.

Passada focal actual: **53 casos purs del prefix/CLI, 13 regressions del
planner i quatre lint PHP correctes**, en container sense xarxa i sense
connexió a BD. Inclou contextos desconeguts/no seleccionats rebutjats abans
de consultar metadades, ampliació d’una revisió anterior rebutjada, límit 15,
i deriva unicode↔0900 del context revisat d’USOC/outbox/declaracions.
Log privat `continuation16-prefix-fourteen-pure-lint-r1.log`. Aquesta passada
pura no substitueix la verificació nativa del prefix ampliat.

El suport dels catorze primers fitxers no qualifica els altres 74 pendents.
L’estructura i el backfill d’identitats del pas 8 reutilitza la font canònica de #1410
i el preflight UC011 existent; és diferent de l’importador històric #870.
La recuperació dels 74 restants és feina pendent dins #1410, amb dependències
i substitucions de triggers que requereixen una resolució compatible amb les
prohibicions vigents. El mode no relaxa CHECKs antics ni substitueix triggers,
no adopta versions ACTIVE/pointers, no importa factures ni activa circuits. Es
conserven SQL/hashes originals, dades preexistents, frontera UC011 i revisió
obligatòria de divergències. L'aplicació real, els exports actuals consistents
i la recuperació de la resta de fitxers mantenen els seus bloquejos separats.
