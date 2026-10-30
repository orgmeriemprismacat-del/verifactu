# SIF: prefix canònic revisat i backfill tècnic al MigrationRunner

**Continuació21 vigent (30/10):** [auditoria del baseline, reconciliació additiva i estat de dades](MIGRACIO-SIF-BASELINE-ESTRUCTURA-I-DADES-2026-10-30.md).148 fonts/58 inicials/90 pendents; mateix MigrationRunner i ledger. Els52 CHECKs absents del baseline es reconcilien amb una migració nova; els146 SQL originals es conserven. Només proves locals, cap SQL a DEV, seeds o activació. Les continuacions anteriors mantenen el seu abast històric.

Desenvolupament de #1410 sota
[EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15](../../00-control/01-governanca/EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15.md).
Ampliació sota [EXEC-MIGRACIO-PREFIX-CANONIC-SENSE-DROP-2026-10-29-16](../../00-control/01-governanca/EXEC-MIGRACIO-PREFIX-CANONIC-SENSE-DROP-2026-10-29-16.md).
La limitació inicial a vuit fitxers d’EXEC15 queda superada parcialment
pel suport dels sis passos següents; es conserva la seva evidència.
La [continuació17](../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17.md)
autoritza només els cinc noms i transicions15/16/18 en laboratoris aïllats.
La [continuació18](../../00-control/01-governanca/EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18.md)
prepara el tram21–26, sense ampliar els noms/transicions de DROP.
La [continuació19](../../00-control/01-governanca/EXEC-MIGRACIO-CREACIONS-COMERCIALS-LAB-2026-10-29-19.md)
prepara els onze CREATE27–37, sense nous efectes de DROP.
L’ampliació implementada fins al37 s’ha de qualificar amb els assajos actuals;
no converteix aquella excepció en permís d’aplicació a DEV o producció.
La modalitat delimitada forma part de
[`MigrationRunner`](../../sif/src/Database/MigrationRunner.php), amb el mateix
lock d'esquema, inventari complet, validació del ledger i camí de registre.
No s'ha executat sobre les quatre BD DEV o producció.

**Antecedent20:** [EXEC20](../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-CHECK-LAB-2026-10-30-20.md)
autoritza les set substitucions sobre dos CHECK només en laboratori. El mateix
runner qualifica els88 pendents originals i una nova migració additiva UC090:
prefix1–89, pla pending_current.json i147 fonts, sense canviar146 SHA previs.
[Trams38–89, contractes i proves](MIGRACIO-SIF-TRANSICIONS-CHECK-I-COMPLECIO-ESTRUCTURA-2026-10-30.md). El perfil dashboard té un
mínim de CHECKs vinculat al SHA de la revisió i monòton també entre represa i
execució. Reutilitza els guards outbox/USOC, amb fonts d'implementació incloses
al binding; cap autorització d'aplicació real o nova funció fiscal.

## Abast executable implementat

El límit implementat és d’un a89 fitxers: prefix original88 i una extensió additiva revisada.
Els límits15–89 exigeixen un destí `migration_lab_*`; l’API el rebutja abans
de qualsevol lectura PDO o named lock i el CLI abans de connectar. Els límits
fins al14 conserven el seu àmbit anterior, sense cap permís nou d’aplicació real.
Els passos 1–7 són recuperacions additives qualificades; el pas 8 inclou també
INSERT de cobertura tècnica d’identitats ja existents, amb el preflight canònic.
Els passos 9–14 completen metadades d’outbox i governança buida amb fonts
exactes, sense DROP, UPDATE de dades o transició de versió.

La taula següent conserva el detall dels primers26 passos; els trams posteriors
es documenten als dossiers19/20 enllaçats.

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
| 15 | `2026_10_08_000006_harden_uc010_authoritative_inserts.sql` | Transició exacta del validador14 i dos CREATE inicials, només en laboratori |
| 16 | `2026_10_08_000007_harden_uc010_authoritative_clock.sql` | Quatre substitucions exactes i ordenades; no invocar versions/aprovacions/activacions |
| 17 | `2026_10_08_000008_add_seed_migration_ledger.sql` | Crear/verificar només l’estructura canònica del ledger de seeds; cap seed |
| 18 | `2026_10_08_000009_harden_uc010_state_lock_version.sql` | Substitució exacta del pointer13; singleton íntegrament preservat |
| 19 | `2026_10_08_000010_harden_uc010_activation_chain.sql` | CREATE inicial exacte i ordre total1/2 dels validadors de journal |
| 20 | `2026_10_08_000011_normalize_uc010_legacy_active_lock.sql` | Provar UPDATE amb zero candidats i ometre’l, conservar el trigger exacte18/20; cap DROP |
| 21 | `2026_10_08_000012_harden_uc010_activation_trace_immutability.sql` | Quatre CREATE inicials exactes d’immutabilitat audit/operational; cap DROP addicional |
| 22 | `2026_10_09_000038_add_novice_secretary_decision_journal.sql` | Journal UC111 canònic amb claus/FK/CHECKs; cap decisió o fila fabricada |
| 23 | `2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql` | Dues columnes nullable; NULL històrics conservats, sense calcular hashes ni enviar missatges |
| 24 | `2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql` | Dos índexs no únics de lookup, sense deduplicar files |
| 25 | `2026_10_11_000001_add_sif_panel_dashboard.sql` | Guard existent del dashboard: CREATEs canònics o no-op del snapshot qualificat; els CHECKs inicials absents es difereixen al88 |
| 26 | `2026_10_11_000001_index_uc074_approval_lookup.sql` | Índex no únic d’auditoria, preservant els dos triggers exactes audit del21 |

| 27 | `2026_10_11_000002_add_commercial_course_invoice_coverage.sql` | CREATE original absent o contracte complet exacte; sense backfill comercial, dades divergents en revisió |
| 28 | `2026_10_11_000002_add_redsys_course_balance_lock.sql` | CREATE original absent o contracte complet exacte; sense backfill comercial, dades divergents en revisió |
| 29 | `2026_10_11_000002_course_redsys_fiscal_links.sql` | CREATE original absent o contracte complet exacte; sense backfill comercial, dades divergents en revisió |
| 30 | `2026_10_11_000003_course_receipt_invoice_allocations.sql` | CREATE original absent o contracte complet exacte; sense backfill comercial, dades divergents en revisió |
| 31 | `2026_10_12_000005_shared_receipt_fund_ownership.sql` | CREATE original absent o contracte complet exacte; sense backfill comercial, dades divergents en revisió |
| 32 | `2026_10_12_000006_create_enrollment_payment_flow_lock.sql` | CREATE original absent o contracte complet exacte; sense backfill comercial, dades divergents en revisió |
| 33 | `2026_10_12_000007_shared_verified_receipt_owner.sql` | CREATE original absent o contracte complet exacte; sense backfill comercial, dades divergents en revisió |
| 34 | `2026_10_12_000008_manual_shared_receipt_payer_source.sql` | CREATE original absent o contracte complet exacte; sense backfill comercial, dades divergents en revisió |
| 35 | `2026_10_12_000010_add_redsys_intent_revocation.sql` | CREATE original absent o contracte complet exacte; sense backfill comercial, dades divergents en revisió |
| 36 | `2026_10_12_000011_add_payment_link_source_block.sql` | CREATE original absent o contracte complet exacte; sense backfill comercial, dades divergents en revisió |
| 37 | `2026_10_12_000012_add_withdrawn_course_debt_authorization.sql` | CREATE original absent o contracte complet exacte; sense backfill comercial, dades divergents en revisió |

El guard existent conserva la qualificació de governança buida i les
postcondicions de cada fitxer. La font i el SHA originals es mantenen. Una
recuperació que ja tingui tots els efectes exactes pot retornar DO 0; el runner
continua sent l'únic que registra el fitxer complet després del postflight.

El límit38 es rebutja abans de qualsevol operació PDO; els15–37 es rebutgen
també per a `sif_dev` abans de connectar o consultar metadades. No hi ha fallback que executi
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

[Uc010GovernancePrefixRecoveryGuard](../../sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php) qualifica els fitxers de
governança enumerats, amb SHA canònic i objectes complets. Versions,
activacions, execucions USOC i declaracions han de romandre buides, i el
singleton inicial es conserva. El pas 12 modifica només la definició de
STATUS: l’UPDATE de files s’omet després de provar que no tindria efecte.

El runner passa als guards la selecció original contigua del pla revisat.
Per repetir els primers passos després dels 13/14, el guard inicial només
pot acceptar triggers addicionals si pertanyen a aquella selecció i són exactes
en font/SHA, taula, event, cos, ordre i context. Un nom conegut amb cos no qualificat pel seu context de procedència
continua bloquejat. No es pot afegir un context aliè o ampliar una revisió de
vuit passos des del caller. Els APIs anteriors amb context per defecte i la
modalitat ordinària conserven el comportament anterior.

### Transicions15–20: procedència canònica i límit de represa

El pas15 canvia un cos creat al14; el16 substitueix quatre cossos i el18
canvia el pointer13. EXEC17 supera parcialment el veto només per als cinc
noms/transicions expressament aprovats i només en laboratoris aïllats.
La selecció d’un nom futur no basta: la qualificació contextual ha de partir
del ledger canònic contigu i del darrer productor registrat de cada objecte.
Només el primer fitxer pendent pot tenir un vector parcial tancat, en l’ordre
de les seves fonts. Un cos futur prematur, vector desconegut o predecessor
registrat absent deixa el conjunt en revisió.

El runner executa cada fragment tancat, CREATE o parella DROP/CREATE exacta,
amb nova revisió de fonts/target/sessió/ledger/context abans i després de
cada fragment i postflight complet del fitxer abans del registre. La parella
DROP/CREATE no és atòmica. Si el procés s’atura després de DROP i abans del
CREATE, l’absència no es recupera automàticament: no existeix intent durable
autenticat. Es conserva l’esquema fallit i el ledger no avança; un altre assaig
pot usar una còpia nova, sense DROP/TRUNCATE del laboratori anterior.

El postflight d’un productor antic exigeix els seus efectes encara vigents i,
només per a una substitució canònica acreditada pel ledger/vector permès,
el cos successor corresponent. No s’adopten tots els cossos coneguts com una
allowlist. La governança ha de continuar buida i el singleton inicial intacte.
El20 exigeix prova exacta de zero candidats de l’UPDATE; coincidència del seu
trigger amb el18 no acredita per si sola tot el fitxer.
[Fonts, vectors i límits](MIGRACIO-SIF-PROPOSTA-TRANSICIONS-TRIGGERS-2026-10-29.md).


### Journal UC111, dashboard i auditoria21–26

Els quatre triggers nous del21 només es creen si són absents o es verifiquen
si són exactes. No s’amplia el permís de DROP als seus noms. Les dades d’audit
i operational log es conserven. El26 comprova aquests triggers exactes abans
d’afegir l’índex no únic; no hi ha una exempció genèrica per triggers coneguts.

El22 qualifica el journal UC111 canònic. Al replay pot reconèixer només les
ampliacions exactes23/24 incloses en la selecció original. La planificació
pot previsualitzar23/24 si falta encara el journal, sempre amb la font22
anterior revisada; no és autoritat d’execució. Abans d’arribar realment al23,
el ledger contigu i el postflight estricte del22 exigeixen el journal complet.
No es vincula al report immutable la presència inicial que el22 ha de crear.
Els hashes nullable es mantenen NULL per a la història sense backfill aprovat;
no es dedupliquen files ni s’envia SMTP.

El25 reutilitza `SifUnregisteredDashboardSchemaGuard`, el seu catàleg existent
i mètodes específics del prefix; l’`assertBefore()` ordinari conserva el seu
contracte. Es distingeixen les cinc taules exactes del snapshot amb zero CHECKs,
les cinc taules canòniques amb vuit CHECKs i els CREATEs inicials/partials
canònics en ordre tancat. Un conjunt mixt o divergent queda en revisió.
Un no-op del snapshot no afirma haver creat CHECKs: la conciliació del88
continua pendent. El report ho explicita amb
`QUALIFIED_DASHBOARD_NOOP_CHECKS_MAY_REMAIN_DEFERRED`; cap d’aquests resultats
certifica l’esquema final global. La creació per fragments manté revalidació
abans/després i registre únicament al final del fitxer complet.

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
- bytes dels deu helpers runtime implicats i inventari de seeds exclosos;
- per als límits15–26, decisió17, àmbit exclusiu de laboratori, cinc noms
  i tres passos de substitució exactes; cap permís per a DROP CHECK/TABLE,
  eliminació de dades o represa d’un predecessor absent;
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

## CLI de revisió i assaig delimitat

[`apply-structure-migration-prefix.php`](../../sif/scripts/apply-structure-migration-prefix.php)
reutilitza ConnectionFactory i el mateix runner. Requereix configuració
privada explícita, entorn local/test/development i servidor/esquema esperats.
ConnectionFactory configura NAMES; la sessió dedicada de la CLI configura UTC.
No es rebaixa ni reemplaça SQL mode. El mètode de planificació només consulta;
la configuració de connexió inclou aquells SET de sessió.

Exemple de guia dels límits previs, no instrucció d’execució autoritzada al
hosting. Per provar15–26, substituir el límit per26 i usar exclusivament un
laboratori nou `migration_lab_*` amb servidor/UUID aïllats comprovats;
`--expected-schema=sif_dev` queda rebutjat abans de la connexió:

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

## Verificació històrica i límits d’EXEC16

Les proves del prefix ampliat i del replay amb context seleccionat s’han
de vincular als SHA finals dels nou helpers. Els rebuts anteriors de vuit
passos no acrediten els sis afegits.

Passada focal d’EXEC16: **53 casos purs del prefix/CLI, 13 regressions del
planner i quatre lint PHP correctes**, en container sense xarxa i sense
connexió a BD. Inclou contextos desconeguts/no seleccionats rebutjats abans
de consultar metadades, ampliació d’una revisió anterior rebutjada, límit 15,
i deriva unicode↔0900 del context revisat d’USOC/outbox/declaracions.
Log privat `continuation16-prefix-fourteen-pure-lint-r1.log`. Aquesta passada
pura no substitueix la verificació nativa del prefix ampliat.

El suport dels catorze primers fitxers d’EXEC16 no qualificava els altres74 pendents.
La continuació17 implementa el tram15–20 només per a la qualificació de laboratori;
aquell tall deixava68 següents sense suport. La continuació18 prepara21–26;
els62 posteriors continuen sense suport en aquesta modalitat.
L’estructura i el backfill d’identitats del pas 8 reutilitza la font canònica de #1410
i el preflight UC011 existent; és diferent de l’importador històric #870.
La recuperació dels62 posteriors és feina pendent dins #1410, amb dependències
i efectes que requereixen una resolució compatible amb les prohibicions vigents.
El mode no relaxa CHECKs antics; només substitueix els triggers exactes aprovats
en laboratori, no adopta versions ACTIVE/pointers, no importa factures ni activa circuits. Es
conserven SQL/hashes originals, dades preexistents, frontera UC011 i revisió
obligatòria de divergències. L'aplicació real, els exports actuals consistents
i la recuperació de la resta de fitxers mantenen els seus bloquejos separats.


## Verificació del tall preparatori d’EXEC17

Les proves actuals s’han de vincular als SHA finals de la implementació20.
Els rebuts històrics d’EXEC15/16 conserven resultats i abast, sense acreditar
retroactivament les substitucions noves. L’autorització dels cinc noms no és
un PASS de laboratori ni una autorització d’aplicació al hosting.

Passada focal de fronteres: **82 casos purs del prefix/CLI, 13 regressions
del planner i quatre lint PHP correctes**, sense connexió a BD ni SQL, en
container sense xarxa. Inclou rebuig dels límits15–20 a SIF DEV abans de
qualsevol operació PDO/connexió, límit21, targets protegits i ampliació d’una
revisió14→20 rebutjada. Rebuts privats `continuation17-prefix20-*-r1.log`
i `continuation17-prefix20-pure-evidence-r1.json`.

Aquell tall preparatori quedava pendent de les proves conjuntes nadiues de transició,
interrupció DROP/CREATE rebutjada, represa de successors exactes i replay0,
a més de les fronteres pures/CLI i les regressions del planner. Els resultats
efectius s’enllacen a l’evidència de la continuació17 quan s’hagin executat.


## Verificació d’EXEC18

Passada focal de fronteres: **105 casos purs del prefix/CLI, 13 regressions
del planner i quatre lint PHP correctes**, sense connexió a BD ni SQL, en
container sense xarxa. Inclou límit27, selecció26 original completa, rebuig
dels límits15–26 a SIF DEV abans de PDO/connexió, ampliació20→26 rebutjada
i journal nou exclòs del vincle immutable de presència. Rebut privat
`continuation18-prefix26-pure-evidence-r1.json`; els altres guards i l’assaig
natiu conjunt requereixen les seves evidències separades.

El límit26 i els helpers nous han de quedar vinculats als SHA finals.
L’evidència dels prefixos14/20 conserva l’abast propi i no acredita aquest
tram afegit. Les fronteres pures/CLI i els assajos MySQL del journal,
dashboard i traça s’han de registrar amb resultats reals; no es declaren PASS
per haver ampliat la llista del runner. La qualificació actual queda pendent
de la prova conjunta i els seus rebuts, amb `full_package_certified_complete=false`.


Assaig final d’EXEC17 amb guard070: [transicions20 i increment històric](MIGRACIO-SIF-TRANSICIONS-LAB-IMPLEMENTACIO-2026-10-29.md).
Tres laboratoris/45 comprovacions natives,58→78, represaCREATE15/16,
replay0 i casos negatius d’absència/cos futur. Increment separat72→78 amb
205.344 files originals/63.977 claims i totes les72 files prèvies del ledger
preservades. Els resultats anteriors pendents eren del tall de proves pures;
no es trasllada retroactivament el PASS entre fonts o fixtures.


El binding del25 conserva ara LEGACY_ZERO_CHECKS o
CANONICAL_CREATION_OR_COMPLETE durant tota la represa. Canviar de perfil
exigeix nova revisió: una creació canònica que perdi CHECKs no es reclassifica
com a legacy abans de registrar-la. Fins al24 no s’afegeix aquest camp ni
s’inspecciona el dashboard. [Continuació18 i evidència](MIGRACIO-SIF-ADDITIUS-I-DASHBOARD-LAB-2026-10-29.md).


### Creacions27–37 i represa sense feina

[Matriu de consumidors, contractes i ERD físic](MIGRACIO-SIF-CREACIONS-COMERCIALS-LAB-2026-10-29.md).
Els onze CREATE utilitzen el guard additiu existent; es preserven camps,
índexs, FK, CHECKs i dades preexistents. No fabriquen titularitats o proves
bancàries. El37 deixa l’autorització en els tres estats originals, sense
actualitzar-los. El38 queda fora de la selecció i de l’autorització de DROP.

Els registres ja presents s’acrediten amb el pla fresc intern sota lock i
conserven postflight per fitxer. El final revalida tots els inputs i exigeix
zero pendents; la retenció monòtona del ledger es comprova abans de cada
canvi pendent. Un replay complet no prepara INSERT ni executa DDL, amb dos
plans globals. La via pendent manté les revisions abans/després de cada
fragment i el registre només després del postflight. No canvia migrate()
ordinari. Les fonts SQL originals i els seus SHA romanen intactes.
