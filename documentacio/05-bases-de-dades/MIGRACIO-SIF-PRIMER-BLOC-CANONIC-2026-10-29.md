# SIF: expedient dels tres primers pendents canònics

> **Vigència15:** aquest expedient conserva el diagnòstic inicial del tall11.
> **SUPERADES PARCIALMENT PER**
> [EXEC15](../../00-control/01-governanca/EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15.md)
> les conclusions de «cap recuperació» i «cap executor delimitat». Ara hi ha
> [recuperació additiva qualificada](MIGRACIO-SIF-RECUPERACIO-PRIMER-BLOC-2026-10-29.md)
> i [prefix al mateix MigrationRunner](MIGRACIO-SIF-PREFIX-CANONIC-RECUPERACIO-2026-10-29.md),
> només amb governança buida, singleton inicial i objectes absents o exactes.
> No s’executen DROP ni UPDATE de pointer, no s’accepten divergències i no
> s’adopta ACTIVE. SQL i SHA originals, contracte ordinari i ledger canònic intactes.
> El prefix literal dels SQL originals continua zero; aquesta limitació no és
> equivalent al suport tècnic nou de recuperació. Cap execució real autoritzada.
>
> L’assaig MySQL8.0.40 ha reconstruït95 taules/307 CREATE-ALTER i restaurat
> fidelment58 registres originals del ledger: el runner n’ha registrat tres,
> preservant els58 i tots els camps del singleton. Interrupció després del
> DDL abans del ledger, represa, replay i CLI real correctes; límit4 rebutjat.
> No és una restauració completa de dades SIF o triggers originals. Les
> incompatibilitats fora d’aquell contracte, el routing material i els altres85
> pendents d’aquell tall continuaven sense qualificar. Ara el suport
> implementat arriba als additius4–7 i al backfill tècnic d’identitat8, amb
> preflight/classificador existent i sense importar factures. El guard8 té
> proves focals pròpies; un assaig final separat de vuit ha passat58→66,
> amb interrupció/represa/replayCLI i429 proves Python correctes. No es trasllada
> retroactivament el PASS1–3 als intents posteriors fallits. Resten80
> passos que requereixen desenvolupament/qualificació dins #1410, diferenciats
> de l’aplicació posterior. Les substitucions repetides de
> triggers tenen un [dossier de resolució pendent](MIGRACIO-SIF-RUTA-PENDENT-RESOLUCIO-TRIGGERS-2026-10-29.md).
> No es reetiqueten les proves antigues.

> **Continuació12:** s'afegeix qualificació de lectura al guard canònic per
> aquests tres noms. Queda superada la manca de dispatch descrita en aquest
> expedient del tall `094f9d4`; es conserva com a diagnòstic de partida.
> Les incompatibilitats del snapshot, la recuperació i els efectes prohibits
> continuen pendents. [Abast de la continuació](../../00-control/01-governanca/EXEC-MIGRACIO-PREFLIGHT-CANONIC-I-DESTI-COMPLET-2026-10-29-12.md).

**Estat històric del tall11: DOCUMENTAT, revisió estructural offline. Aplicació bloquejada.**
Aquest expedient concreta el primer bloqueig de la ruta SIF: sota les
prohibicions vigents, el prefix autoritzat és **zero fitxers**. A més, la
reconstrucció DDL del snapshot presenta dos estats que el SQL canònic original
no pot travessar directament: falta el CHECK que el primer fitxer intenta
eliminar i ja existeix la columna que el segon intenta afegir. Autoritzar un
efecte, per si sol, tampoc acreditaria una recuperació compatible amb el ledger.

No és un pla executable, una petició de permisos ni un nou inventari dels 88
pendents. No aporta SQL corrector, rollback, adopció o executor alternatiu.

Les seccions següents mantenen el diagnòstic inicial i els seus límits; les
afirmacions de manca de dispatch/recuperació no descriuen la implementació15.
El resultat vigent és als dos contractes enllaçats més amunt.

Fonts d'autoritat del tall: [acord 08](../../00-control/01-governanca/EXEC-MIGRACIO-CONSOLIDACIO-POSTAUDITORIA-2026-10-29-08.md),
[acord 11](../../00-control/01-governanca/EXEC-MIGRACIO-POSTFLIGHT-FK-I-GUARDS-2026-10-29-11.md),
[protocol de decisions](../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md)
i [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).

## Identitat exacta del bloc

Els tres primers pendents són els passos 1–3 del
[`pending_baseline.json`](../../scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json).
**No són tres números consecutius 000033/000034/000035.** El runner ordena els
noms complets i exclou els noms registrats; la data i el sufix formen part
de la identitat de la migració.

| Pas | Font canònica completa | SHA-256 verificat contra el pla |
| --- | --- | --- |
| 1 | [2026_10_02_000033_allow_usoc_course_change_execution.sql](../../sif/database/migrations/2026_10_02_000033_allow_usoc_course_change_execution.sql) | `6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980` |
| 2 | [2026_10_04_000001_harden_uc010_version_governance.sql](../../sif/database/migrations/2026_10_04_000001_harden_uc010_version_governance.sql) | `600454d266ef322ee8b8f36e71a800c45d519e3d6e4ac39ca48d1859ad8c8b92` |
| 3 | [2026_10_04_000002_harden_uc010_singleton_state.sql](../../sif/database/migrations/2026_10_04_000002_harden_uc010_singleton_state.sql) | `704a939f1fec6c4d2ea4dc7972871e4f9daa15b8e2e685312afb770fbea3385a` |

Pins de procedència:

| Font | SHA-256 i límit |
| --- | --- |
| Pla inicial versionat, reproduït al paquet continuation11 | `c71011cdf859077aa965232a55d9999e8e6c08fd62cb87078dd1f1d7869a76f5`; 58 noms registrats i 88 pendents, no validació del ledger actual. |
| Dump SIF inicial, conservat fora del repositori | `5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8`; font dels esquemes, no estat actual del hosting. |
| [`snapshot_structure.json`](../../scripts/migration/structure-2026-10-29/sif_dev/snapshot_structure.json) | `5120822687d514684b0d2e7fde20f0acf91521fed5050f44991bcef01f3adc13`; presència de 95 taules i noms de columnes, sense qualificar-ne tota la definició. |
| Captura privada prèvia `sql-only-sif-physical-private.json`, secció `before_catalog` | `859258e3418db56b5ec947c24e5cc0eb6e5f4a6c52da2436dc82ca1c6aa7fed8`; metadades de reconstrucció aïllada MySQL 8.4.13, amb equivalència inicial ja contrastada a 8.0.40. |

La reconstrucció prèvia reutilitza 307 CREATE/ALTER extrets del dump; no
importa les seves files. Un assaig sintètic no acredita el pointer, els estats
o l'historial real. L'extractor
[`dump_schema.extract`](../../scripts/migration/4bd-2026-10-29/dump_schema.py)
només recupera CREATE TABLE/ALTER TABLE: **no prova absència de triggers**.
Aquest dossier no publica el dump, files, UUID de negoci o credencials.

## Pas 1: ampliació de l'operació USOC admesa

El fitxer té una sola sentència ALTER, línies 1–4: elimina
`chk_usoc_lifecycle_operation` i el torna a definir perquè `OPERATION` admeti
`CANCELLATION` i `COURSE_CHANGE`. DROP i ADD pertanyen al mateix ALTER; no
s'afirma una finestra entre aquests dos fragments. L'ALTER no és una migració
de dades ni executa un canvi de curs, però relaxa una restricció del domini.

El predecessor
[`2026_10_02_000032_add_usoc_lifecycle_execution.sql`](../../sif/database/migrations/2026_10_02_000032_add_usoc_lifecycle_execution.sql)
declara un CHECK que només admet `CANCELLATION`. El seu nom figura entre les
migracions registrades del snapshot; això no demostra que tots els seus
objectes físics continuïn presents.

| Conegut en la font inicial | Pendent d'acreditar |
| --- | --- |
| `usoc_lifecycle_execution` i `OPERATION` són presents. | Catàleg actual complet, tipus/collation/nullabilitat i restriccions efectivament aplicades. |
| El `before_catalog` aïllat té zero CHECKs en aquesta taula; el CREATE/ALTER extret no conté el nom `chk_usoc_lifecycle_operation`. | Si el destí actual conserva aquella absència, té la restricció antiga, la nova o una altra definició; també `ENFORCED`. |
| El DROP canònic no porta `IF EXISTS`. En aquella reconstrucció falta la seva precondició física. | Contracte canònic de recuperació per a cada estat acreditat. Ni saltar el DROP ni afegir un objecte només per eliminar-lo estan preparats o autoritzats aquí. |
| El pla marca el fitxer pendent i prohibit. | Comptatges actuals d'OPERATION i compatibilitat de totes les files amb el domini final, incloses les que ja existien. |

Una interrupció entre un ALTER complet i el registre posterior del runner
pot deixar l'objecte nou sense registre de migració. No hi ha represa
específica acreditada per aquest fitxer. No s'ha executat el seu ALTER en
aquesta revisió ni s'ha observat un error real al hosting.

## Pas 2: unicitat d'ACTIVE i immutabilitat del journal UC010

| Sentència completa i línies | Efecte i precondicions |
| --- | --- |
| ALTER `sif_version`, 9–16 | Afegeix `ACTIVE_UNIQUE_GUARD`, TINYINT generat STORED amb `CASE WHEN STATUS='ACTIVE' THEN 1 ELSE NULL END`; índex únic `uq_sif_version_single_active`; CHECK `chk_sif_version_status_uc010`, amb DRAFT/ACTIVE/SUPERSEDED. Calen definicions compatibles, estats vàlids, com a màxim una ACTIVE i absència de col·lisions amb els objectes que s'afegeixen. |
| ALTER `sif_version_activation`, 18–20 | Afegeix `chk_sif_version_activation_status_uc010`, STATUS=ACTIVATED. No insereix cap activació; cal qualificar les files existents i la definició actual. |
| DROP/CREATE trigger, 22–27 | Substitueix `trg_sif_version_activation_no_update` per un BEFORE UPDATE que rebutja amb SIGNAL. El DROP IF EXISTS no comprova que el cos precedent sigui el conegut. |
| DROP/CREATE trigger, 29–34 | Mateixa substitució per `trg_sif_version_activation_no_delete`, BEFORE DELETE. Una fallada posterior al DROP pot deixar sense aquesta protecció. |

La reconstrucció inicial ja mostra `ACTIVE_UNIQUE_GUARD` com a columna STORED
GENERATED i l'índex únic `uq_sif_version_single_active`. En canvi, no mostra
CHECKs en `sif_version` ni en `sif_version_activation`, i el fitxer continua
absent del ledger del snapshot. El pla existent ja identifica la columna
preexistent a `already_present_added_columns`.

Això acredita una forma física que només cobreix part dels efectes declarats;
**no acredita que s'executés parcialment aquest fitxer**, qui creà els objectes,
ni una equivalència completa. L'ALTER inicial intenta afegir la columna que
ja existeix, sense clàusula condicional. El fitxer original no és directament
reexecutable sobre aquell model. La presència de la columna o de l'índex no
autoritza ometre l'ALTER, executar només els triggers o registrar-ne el SHA.

Cal acreditar expressions generades, índex i CHECKs complets; definicions,
definers i visibilitat dels dos triggers; dades compatibles; origen dels
objectes i possible història d'intents anteriors. Si un DROP/CREATE s'hagués
interromput, caldria distingir el trigger anterior, el nou i l'absència del
trigger. Aquest dossier no subministra reparació o replay per cap d'aquests
estats.

## Pas 3: adopció del pointer de governança i singleton

| Sentència completa i línies | Efecte i precondicions |
| --- | --- |
| UPDATE amb JOIN, 9–18 | Copia la UUID de l'única versió amb STATUS=ACTIVE al pointer d'ID=1 només si era NULL. `COUNT(*)=1` limita el cas: MIN no tria una versió entre diverses ACTIVE. És DML persistent de governança, encara que afecti zero files. |
| ALTER `sif_version_state`, 20–22 | Afegeix `chk_sif_version_state_singleton_uc010`, ID=1. Requereix dades compatibles i cap col·lisió amb aquell nom. |
| DROP/CREATE trigger, 24–29 | Substitueix `trg_sif_version_state_no_delete` per un BEFORE DELETE que rebutja amb SIGNAL; mateix risc entre sentències que al pas 2. |

El snapshot acredita els noms `ID`, `ACTIVE_UUID_VERSION`, `LOCK_VERSION` i
`UPDATED_AT`; el catàleg aïllat inicial no conté el CHECK de singleton. No
s'ha acreditat aquí l'estat real de les files ni del trigger.

L'UPDATE no crea una fila ID=1 absent, no corregeix un pointer no nul
divergent, no obliga que existeixi una ACTIVE i no incrementa LOCK_VERSION ni
crea un journal d'activació. Tampoc crea una versió ACTIVE. Cal distingir
aquests casos abans de considerar coherent la governança, inclosos la cadena
d'activacions i els contractes de les migracions posteriors.

Si l'UPDATE acaba i un pas següent falla, repetir el fitxer pot tornar a
afectar zero files perquè el pointer ja no és NULL. Això no demostra que el
fitxer anterior es completés ni reconstrueix el valor precedent o la seva
autoritat. No és una importació històrica neutra ni una autorització per
activar cap circuit fiscal.

## Què protegeixen realment les eines existents

[`MigrationRunner`](../../sif/src/Database/MigrationRunner.php) conserva l'ordre,
comprova els SHA del ledger, adquireix un lock per esquema i registra cada
fitxer només després d'executar-lo complet. DDL MySQL i el registre posterior
no formen una transacció comuna. Si falla el segon o tercer fitxer, un
predecessor complet pot tenir ja el seu registre, mentre els efectes parcials
del fitxer fallit continuen sense registrar. El lock no atura writers externs.
`migrate()` recorre tots els pendents i després crida seeds: no és un executor
delimitat a aquest bloc ni una eina només estructural.

El dispatch d'
[`Uc010MigrationSafetyGuard`](../../sif/src/Database/Uc010MigrationSafetyGuard.php)
**no té cap cas per aquests tres noms complets**. Les comprovacions UC010 del
2026-10-08 no qualifiquen automàticament els fitxers del 2026-10-02/04. Per això,
[`Uc010MigrationReadinessInspector`](../../sif/src/Database/Uc010MigrationReadinessInspector.php)
pot retornar READY_FOR_MANUAL_REVIEW després de validar identitat/ledger i
cridar el guard sobre el primer pendent, sense haver comprovat el CHECK
USOC. No és una garantia de compatibilitat o d'autorització del bloc.

[`MigrationRunner::inspect()`](../../sif/src/Database/MigrationRunner.php)
verifica ledger, taules/columnes i contractes físics concrets d'altres taules;
no és un auditor universal d'aquestes restriccions i triggers.
[`StructureMigrationPlan`](../../sif/src/Database/StructureMigrationPlan.php)
compon aquelles eines amb el pla existent i conserva
`LIVE_REVIEW_ONLY_APPLICATION_BLOCKED`. No adopta objectes, permet fragments
ni resol els dos estats inicials incompatibles.

La recuperació excepcional de
[`UsocFundScopeMigrationGuard`](../../sif/src/Database/UsocFundScopeMigrationGuard.php)
correspon a una altra migració del 2026-10-26 i no es trasllada a aquests casos.
El [reforç del guard dashboard](../05-proves-i-evidencies/MIGRACIO-SIF-DASHBOARD-GUARD-2026-10-29.md)
tampoc els cobreix. No hi ha una represa específica provada per aquest bloc.

## Expedient pendent d'acreditar i propietat

La [matriu d'efectes vigent](MIGRACIO-SIF-EFECTES-88-PENDENTS-2026-10-29.md)
manté el routing dels tres fitxers en **UNKNOWN**. USOC i UC010 identifiquen
el domini pel contingut, però no designen per si sols el propietari actual
o una PR responsable de la recuperació. Les referències històriques UC010
#139/#165/#320/#814 no substitueixen aquesta acreditació actual.

| Evidència o decisió concreta pendent | Interlocutor que l'ha d'acreditar; no designació implícita |
| --- | --- |
| Identitat actual d'esquema/servidor, inventari complet, SHA dels ledgers i canvis parcials posteriors al dump. | Responsable d'entorn/DBA i mantenidor del migrador canònic, designats per la responsable. |
| Estat exacte del CHECK USOC absent/antic/nou/divergent i compatibilitat de les files. | Revisor del domini USOC i mantenidor SIF; routing actual pendent de confirmar. |
| Origen i definició de la columna/índex preexistents del pas 2; CHECKs i triggers; estats coneguts de recuperació sense falsejar el ledger. | Revisor de governança UC010 i mantenidor del runner, acreditats explícitament. |
| Coherència del singleton, ACTIVE, pointer, LOCK_VERSION i journal, i autoritat de l'adopció del pas 3. | Responsable de governança UC010 amb evidència privada de les dades existents; cap elecció inferida per #1410. |
| Contracte canònic per als estats físics coneguts incompatibles i per una interrupció entre sentències/registre; precondicions i postcondicions completes. | Propietaris acreditats dels dos dominis i del runner. No hi ha SQL de recuperació o adopció implementat en aquest expedient. |
| Abast dels efectes eventualment revisats, exclusivitat de writers, backup/restauració i separació dels seeds i activacions. | Responsable del projecte i d'entorn, amb la decisió registrada segons el protocol. Cap d'aquestes autoritzacions s'infereix del dossier. |

UC011/#870 i UC090 conserven els seus contractes i gates posteriors; aquest
bloc no se'ls atribueix ni els autoritza a resoldre la governança compartida.
La següent decisió revisable necessita aquests estats i responsables
acreditats, preservant les fonts i els SHA. Una mera aprovació d'efectes o
un canvi de mode del runner no resol les incompatibilitats estructurals
identificades ni la represa.

## Abast i verificació històrics d’aquesta nota

Estan autoritzades la preparació, la documentació i les comprovacions locals
acotades ja acordades. Continuen exclosos SQL a les quatre BD DEV o producció,
DROP/TRUNCATE, activacions, nous efectes fiscals, canvis manuals del ledger,
desplegaments i merges. El DML de governança del pas 3 no s'ha aprovat com a
migració de dades històriques; la continuació 11 tampoc autoritza els DROP.

Per aquesta nota s'han llegit el pla i les fonts completes, verificat els
tres SHA i contrastat metadades prèvies i el dispatch dels inspectors.
Revisió independent de lectura concordant. **No s'ha connectat a MySQL,
executat aquest bloc, afegit proves o modificat codi runtime/SQL.** Els riscos
de col·lisió descrits deriven de les fonts i del catàleg aïllat inicial; no
s'han presentat com errors executats o validació del hosting.
