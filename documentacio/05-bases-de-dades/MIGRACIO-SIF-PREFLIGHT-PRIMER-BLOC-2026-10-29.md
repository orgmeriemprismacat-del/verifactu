# SIF: preflight canònic dels tres primers pendents

**DOCUMENTAT / IMPLEMENTAT / PROVAT localment en #1410.** Sense SQL a les BD
DEV o producció, aplicació canònica, recuperació, adopció, activació o merge.
Continuació de l'[acord12](../../00-control/01-governanca/EXEC-MIGRACIO-PREFLIGHT-CANONIC-I-DESTI-COMPLET-2026-10-29-12.md)+i del [dossier del primer bloc](MIGRACIO-SIF-PRIMER-BLOC-CANONIC-2026-10-29.md).

## Eina existent i correcció

`Uc010MigrationSafetyGuard::assertBefore()` no tenia casos pels noms dels tres
primers pendents. L'inspector podia retornar `READY_FOR_MANUAL_REVIEW` sense
examinar-ne els requisits físics. Ara el mateix dispatch incorpora aquests
casos; `MigrationRunner` i `Uc010MigrationReadinessInspector` ja el cridaven.
No s'afegeix executor, parser SQL, entrada de ledger o via d'aplicació.

| Existent | Construït aquí | Justificació | Límit |
| --- | --- | --- | --- |
| Guard UC010 compartit per runner/inspector | Tres branques SELECT-only i comprovadors privats estrictes | Rebutjar estats coneguts incompatibles abans d'ALTER/DROP/UPDATE | Prerequisits seleccionats; no auditoria de tot l'esquema o del journal |
| Prova de visibilitat de triggers del guard dashboard | Extracció a `DirectTriggerMetadataVisibility` i reutilització als dos consumidors | Conservar una sola política de grants directes i `partial_revokes` | Rols o comptes no qualificables continuen bloquejats |
| Inspector de primer pendent i ledger SHA | Cap canvi d'ordre o autorització | Propagar el rebuig a `BLOCKED` mantenint la consulta del primer pendent | No comprova futurs passos abans de crear-ne els predecessors |
| SQL canònics i registre del runner | Sense canvis | Preservar identitats i SHA; no disfressar efectes parcials d'aplicació completa | Els estats inicials incompatibles necessiten recuperació propietària posterior |

Fitxers de codi:

- [`Uc010MigrationSafetyGuard.php`](../../sif/src/Database/Uc010MigrationSafetyGuard.php).
- [`DirectTriggerMetadataVisibility.php`](../../sif/src/Database/DirectTriggerMetadataVisibility.php).
- [`SifUnregisteredDashboardSchemaGuard.php`](../../sif/src/Database/SifUnregisteredDashboardSchemaGuard.php), només delegació del gate de visibilitat compartit.

El comportament dels guards UC010 posteriors queda preservat. Els SQL
originals, `MigrationRunner`, seeds i ledger no s'han modificat.

## Què es comprova abans de dades

Cada branca exigeix les taules BASE TABLE/InnoDB i les columnes que utilitza,
amb tipus, signe, amplada, nullabilitat, default, charset, col·lació i absència
d'expressió generada inesperada. Només s'admet l'equivalència física de display
width per TINYINT/BIGINT. Metadades absents, duplicades o amb forma inesperada
es rebutgen abans dels recomptes de negoci.

No s'afirma que aquest subconjunt certifiqui totes les columnes, FK, índexs,
triggers, CHECKs o invariants de SIF. La forma completa segueix corresponent
als contractes i postflights del conjunt.

### Pas1: `2026_10_02_000033_allow_usoc_course_change_execution.sql`

Exigeix `OPERATION VARCHAR(30) NOT NULL` amb la col·lació canònica i exactament
el CHECK predecessor anomenat `chk_usoc_lifecycle_operation`, sobre la taula
correcta i `ENFORCED=YES`. La whitelist tancada reconeix només dos renderings
nadius de la igualtat amb un literal `CANCELLATION`: literal normal i literal
escapat retornat pel catàleg de MySQL8.0.40. No normalitza SQL arbitrari,
espais, expressions, ordre de tokens o literals per acceptar equivalències.
Una altra representació queda en revisió.

El CHECK absent del snapshot inicial, ja ampliat a COURSE_CHANGE, desactivat,
duplicat o divergent bloqueja. També es compten OPERATION nuls o fora del
domini predecessor, sense corregir-los. La captura de la fixture canònica
000032 s'ha fet a MySQL8.0.40; no s'ha executat el pendent000033.

### Pas2: `2026_10_04_000001_harden_uc010_version_governance.sql`

Rebutja abans de l'ALTER la columna `ACTIVE_UNIQUE_GUARD`, l'índex
`uq_sif_version_single_active` o qualsevol ocupació dels noms dels dos CHECK
que el fitxer intenta crear. Això inclou el model inicial amb columna/índex ja
existents: no s'adopten ni es registra el fitxer com si estigués complet.

Exigeix absència qualificada de qualsevol trigger a `sif_version` o
`sif_version_activation`, i dels dos noms que el SQL original podria eliminar
encara que pertanyin a una **altra taula de l'esquema**. Un DROP TRIGGER resol
el nom en aquest àmbit; filtrar només la taula deixaria una col·lisió oculta.

Comprova estats DRAFT/ACTIVE/SUPERSEDED, com a màxim una ACTIVE i estat
ACTIVATED al journal. No crea columnes, índexs, CHECKs, versions o activacions.

### Pas3: `2026_10_04_000002_harden_uc010_singleton_state.sql`

Exigeix els requisits físics del singleton, la PK exacta ID, absència del nom
del CHECK nou i del trigger objectiu, també si aquest nom es troba en una
taula aliena. Rebutja qualsevol trigger de `sif_version_state`.

La taula ha de contenir exactament ID=1, lock no negatiu i màxim una ACTIVE.
Sense ACTIVE només es qualifica el pointer NULL amb lock0 i journal buit.
Amb ACTIVE, exigeix identitat UUID vàlida i pointer ja coincident per bytes.
**Pointer NULL amb una ACTIVE queda bloquejat com adopció pendent de conciliació
material**, encara que el SQL original contingui aquell UPDATE. No s'escull
una font de governança per deducció ni s'aprova l'adopció amb aquest preflight.

Comprova els estats del journal i que el lock no quedi per sota del nombre de
files. Aquest és un requisit necessari; no reconstrueix ni certifica tota la
cadena d'activacions, autoria o evidència material del journal.

## Visibilitat i errors

El helper conserva la política anterior del dashboard: compte autenticat
`CURRENT_USER()` amb alfabet reconegut, grants directes exactes i comprovació
de `@@partial_revokes`. Un grant global només qualifica si partial_revokes és0;
un grant directe de l'esquema exacte o de totes les taules seleccionades també
pot qualificar el dashboard. No s'interpreten rols o patrons desconeguts i no
s'executa GRANT, SET o canvi de compte.

Per als dos passos UC010, els noms de CHECK i dels triggers que es podrien
eliminar tenen àmbit d'esquema. S'exigeix el grant directe que acrediti la
visibilitat de **tot l'esquema**: global sense partial revokes o schema exacte.
Grants només de les taules afectades deixen revisió conservadora; no poden
demostrar absència de col·lisions en altres taules ocultes.

Retorns PDO falsos, execute fallit, resultats no llistats, comptadors booleans,
fraccionaris, amb zeros inicials o fora de rang i metadades ambigües bloquegen.
No es converteix `false` en zero o absència d'objecte. Les excepcions del driver
continuen sent errors, mai una prova favorable.

Els predicats STATUS/OPERATION utilitzen la col·lació MySQL acreditada de les
columnes; no són una nova política PHP de tokens comercials per bytes. El
pointer requereix coincidència exacta conservadora; altres equivalències de
col·lació continuen en revisió.

## Proves executades

29/10/2026, PHP8.4 sense xarxa i MySQL8.0.40 aïllat. Totes executades amb els
bytes finals de codi. Els primers quatre errors de la suite nova eren fixtures
que alteraven una columna fora de l'abast seleccionat; s'han conservat al log
intermedi, corregit les fixtures i repetit la suite. No es compten com PASS.

| Prova | Resultat |
| --- | ---: |
| [`run-uc010-first-block-no-db.php`](../../sif/tests/run-uc010-first-block-no-db.php), PDO simulat |98 PASS,0 FAIL |
| [`run-uc010-first-block-mysql.php`](../../sif/tests/run-uc010-first-block-mysql.php), només nous `migration_lab_*` |30 PASS,0 FAIL |
| Dashboard existent amb helper extret |59 purs +18 MySQL PASS |
| Guard/readiness UC010 existents |29 PASS |
| Planificador estructural existent |13 PASS |
| Artifact/config/evidence UC010 existent |26 PASS |
| Lint dels tres fitxers runtime i dues suites noves |5 PASS |

Els30 casos MySQL comparen catàlegs i totes les files sintètiques abans/després,
amb connexió del guard limitada a SELECT: zero escriptures intentades i cap
canvi observat. Inclouen els estats físics inicials incompatibles, col·lisions
de CHECK/trigger sobre taules alienes, dades no compatibles, adopció bloquejada,
PK composta i replay de lectura. Es conserven els laboratoris; cap DROP/TRUNCATE.

Les fixtures de governança són requisits físics seleccionats i files
sintètiques; no restauren tot SIF, no invoquen serveis fiscals i no importen
factures. Els privilegis incomplets i retorns PDO falsos s'exerceixen amb dobles:
no s'han creat comptes, atorgat permisos o activat serveis per provar-los.

El manifest privat `uc010-first-block-guard-local-evidence.json` vincula logs,
fonts i captura nativa per SHA. Només agregats i SHA es poden publicar; dades
de negoci, paths privats i UUID de servidor no s'han de traslladar al repo.

## Què continua pendent

Un guard satisfet permet només `READY_FOR_MANUAL_REVIEW` del primer pendent.
No aprova el bloc complet, l'execució dels originals o el seu efecte mixt.
L'aplicació SIF segueix bloquejada pels acords vigents i per la recuperació
canònica dels estats documentats. No executar `migrate()` per intentar reparar-los.

Les consultes del guard no fan locks, transaccions, SET ni snapshot consistent
entre totes les lectures. Tampoc aturen escriptors externs; el lock del runner
només serialitza runners. Concurrència, recuperació entre sentències, estat
actual del hosting i postflight integral continuen sense acreditar.
