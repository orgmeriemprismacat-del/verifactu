# SIF: recuperació additiva dels tres primers pendents

**Abast de desenvolupament:**
[EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15](../../00-control/01-governanca/EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15.md).
El guard prepara SQL i comprova l'estat; només la modalitat delimitada del
MigrationRunner pot executar-lo i registrar-ne el contracte complet. Cap SQL
a les quatre BD DEV o producció, activació, desplegament o merge.

## Problema resolt i reutilització

El primer fitxer immutable elimina un CHECK que no figura al dump aportat.
El segon intenta afegir una columna i un índex ja presents. El tercer conté
un UPDATE de governança i substitueix un trigger. Executar els fitxers sense
qualificar-los fallaria o exigiria efectes prohibits en aquest encàrrec.

S'amplia el mateix
[`Uc010MigrationSafetyGuard`](../../sif/src/Database/Uc010MigrationSafetyGuard.php)
amb tres API explícites: `supportsFirstBlockRecovery`, `firstBlockRecoverySql`
i `assertAfterFirstBlockRecovery`. El seu `assertBefore` ordinari conserva el
contracte anterior. La recuperació no s'activa per cridar `migrate()` ordinari.
Reutilitza comprovadors físics, comptadors estrictes i visibilitat de grants
directes existents. Segueix el precedent concret d'`UsocFundScopeMigrationGuard`:
source SHA immutable, DDL equivalent acotat i DO 0 només amb postcondicions
completes. No és una regla d'adopció genèrica d'objectes o història.

| Fitxer | Estat qualificat | Acció preparada | Estat que continua en revisió |
| --- | --- | --- | --- |
| `2026_10_02_000033_allow_usoc_course_change_execution.sql` | CHECK final absent i operacions compatibles | ADD del CHECK final canònic | CHECK antic/diferent/desactivat, nom ocupat en una altra taula o dades incompatibles |
| El mateix | CHECK final exacte i ENFORCED | DO 0 | Expressions no qualificades encara que semblin equivalents |
| `2026_10_04_000001_harden_uc010_version_governance.sql` | Columna generada/índex/CHECKs/triggers absents o exactes | Només els ADD/CREATE absents, en ordre canònic | Tipus/expressió/índex/CHECK/trigger/context divergents o metadades invisibles |
| `2026_10_04_000002_harden_uc010_singleton_state.sql` | Governança buida, singleton inicial i UPDATE provat sense files candidates | Només CHECK/trigger absents; DO 0 si tot és exacte | Versions o activacions existents, pointer o lock no inicial, singleton divergent, objecte no qualificat |

## Preconditions i postcondicions

En tots tres fitxers s'exigeixen taules InnoDB i les columnes que acrediten
el contracte, zero files de `sif_version` i `sif_version_activation`, i una
sola fila `sif_version_state` amb ID=1, pointer NULL i lock=0. La PK del
singleton es comprova exactament. El tercer comprova també que el predicat
de l'UPDATE canònic tindria zero files candidates; no executa aquell UPDATE.
No escull una versió ACTIVE, no adopta un pointer ni reconstrueix journal.

La columna generada ha de ser TINYINT signat, nullable, STORED GENERATED,
amb default/comment/charset/col·lació i expressió qualificats. L'índex ha de
ser únic, visible, BTREE, d'una sola columna sencera, sense expressió,
prefix, comment o propietat desconeguda. Un índex present sense la columna
corresponent es rebutja. No es corregeix un objecte existent.

Els noms de CHECK es consulten a tot l'esquema: tipus, taula, ENFORCED i
clàusula exactes. La whitelist reconeix renderings nadius MySQL 8 de les
expressions tancades, amb literals normals o delimitadors escapats. No
elimina espais, backticks o bytes de literals arbitraris per afirmar
equivalència. El CHECK antic CANCELLATION continua bloquejat: no es crea
una restricció paral·lela per ocultar que encara impediria COURSE_CHANGE.

Els triggers existents han de coincidir en nom, taula, BEFORE, event, ROW,
ordre, cos SIGNAL i context de creació (definer, SQL_MODE, charset del client,
col·lació de connexió i de BD). El cos admet només la representació exacta
del fragment canònic, amb o sense un únic punt i coma final observat a MySQL
8.0.40. Qualsevol altre trigger a les taules afectades, col·lisió de nom o
context desconegut queda en revisió. No s'executa DROP/CREATE per substituir-lo.

La visibilitat de noms d'esquema requereix el mateix servei
`DirectTriggerMetadataVisibility`: grant directe de l'esquema exacte, o
global amb partial_revokes=0. Rols o grants de taules insuficients no
demostren absència de col·lisions. No es concedeixen privilegis.

## Font immutable i represa

Cada font completa està pinada abans d'extreure fragments d'ADD/CREATE de
rangs tancats. No hi ha un parser SQL general que decideixi quins efectes
ometre. El tercer UPDATE i els DROP no formen part de cap SQL preparat.

| Font | SHA256 |
| --- | --- |
| `2026_10_02_000033_allow_usoc_course_change_execution.sql` | `6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980` |
| `2026_10_04_000001_harden_uc010_version_governance.sql` | `600454d266ef322ee8b8f36e71a800c45d519e3d6e4ac39ca48d1859ad8c8b92` |
| `2026_10_04_000002_harden_uc010_singleton_state.sql` | `704a939f1fec6c4d2ea4dc7972871e4f9daa15b8e2e685312afb770fbea3385a` |

Si hi ha una interrupció després d'un DDL, el fitxer continua pendent fins
que tot el contracte es pot tornar a demostrar. Els objectes exactes es
conserven i només es preparen els absents. Quan no falta res retorna DO 0.
`assertAfterFirstBlockRecovery` repeteix font, dades i metadades i rebutja
qualsevol acció encara pendent. Només després el runner registra el SHA
original; el guard no crea, edita o escriu cap ledger.

## Proves locals i límits

[`run-uc010-first-block-recovery-mysql.php`](../../sif/tests/run-uc010-first-block-recovery-mysql.php):
15 casos correctes i 107 comprovacions a MySQL 8.0.40, únicament esquemes
nous `migration_lab_*` i containers sense xarxa. Fixtures sintètiques de les
quatre taules, no una restauració dels 95 esquemes físics o de dades fiscals.

Es comproven absència i target exacte, columna/índex inicials com al snapshot,
represa de parts exactes, CHECK antic/desactivat/col·lisionat, literal generat
diferent, índex compost inesperat, trigger divergent, història no buida,
operacions incompatibles i seqüència completa amb replay DO 0. Totes les
files originals de les fixtures es preserven; connexions de planificació i
postflight accepten només SELECT. No es creen ledgers en aquesta suite.

L'intent r1 va fallar després d'un cas correcte perquè el catàleg nadiu
conserva un punt i coma final en ACTION_STATEMENT. Es va qualificar aquell
rendering concret preservant el cos i els literals. El log fallit es conserva;
r2 és la passada posterior correcta, no un reetiquetatge de r1.

[`run-uc010-first-block-recovery-no-db.php`](../../sif/tests/run-uc010-first-block-recovery-no-db.php):
155 casos purs correctes, més 98 regressions del preflight ordinari i dos
lint PHP correctes. Cobreixen falsos PDO, visibilitat/grants desconeguts,
definicions i literals divergents, context dels triggers i font alterada.
Els grants restringits s'exerceixen amb dobles; no s'executa GRANT/REVOKE.

El mode delimitat del runner i l'assaig del snapshot complet s'acrediten
separadament al [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).
Cal distingir restauració del ledger original i registres nous pel runner.
Els resultats d'una fixture de quatre taules no substitueixen aquell assaig.

L'estat buit del dump no acredita l'estat actual del hosting. Els guards
llegeixen metadades i dades però no aturen escriptors externs entre tots els
DDL; el prefix delimitat exigeix quiescència explícita i revalidació. No es
prova la recuperació dels altres 85 fitxers, la resolució de divergències,
el material UC011, la semàntica de permisos INTRA o el cutover fiscal.

## Revisió final de l’estat buit i ampliació

La revisió final també exigeix zero execucions USOC, encara que siguin
CANCELLATION vàlides. Proves finals del guard: **158 pures i16 casos
MySQL/113 comprovacions correctes**; les passades155/15–107 anteriors
es conserven com a talls previs. El prefix integrat actual arriba a8
amb fonts vinculades i represa, segons el [contracte ampliat](MIGRACIO-SIF-PREFIX-CANONIC-RECUPERACIO-2026-10-29.md).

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
