# SIF: ruta pendent i substitucions de triggers que cal resoldre

**Actualització17:** [EXEC17](../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17.md)
aprova només els cinc noms/transicions15/16/18 en laboratori aïllat.
El prefix1–20 ha passat amb ledger58→78, represa després de CREATE15/16,
replay0 i rebuig d’absència després de DROP. L’increment separat de la còpia
històrica72→78 preserva205.344 files originals i63.977 claims.
[Proves i límits](MIGRACIO-SIF-TRANSICIONS-LAB-IMPLEMENTACIO-2026-10-29.md).

Resten68 fitxers per qualificar;21–26 és el tram següent, no una dependència
exclusiva d’altres propietaris o d’aplicació. L’autorització no s’amplia a
altres noms/passos de DROP, taules, CHECKs o BD reals. El bloqueig actual del
límit21 és manca de qualificació del tram següent; ja no és la pregunta del15.
Per sobre14 l’API/CLI rebutja DEV abans de connectar. La represa automàtica
entre DROP/CREATE continua NO-GO: conservar l’estat absent i el ledger.

## Antecedent16: diagnòstic que va motivar la decisió17

**Tall16, anterior a l’aprovació limitada de DROP.** Fonts:
[EXEC15](../../00-control/01-governanca/EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15.md),
[pla original de88 pendents](../../scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json),
[prefix al runner existent](MIGRACIO-SIF-PREFIX-CANONIC-RECUPERACIO-2026-10-29.md)
i [procediment conjunt](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).
No és una petició d’execució ni un SQL corrector. No s’ha executat SQL en
aquesta revisió documental.

## Què restava al tall16

El mateix runner suporta els primers14 del pla original, amb límit15 rebutjat.
[Recuperació qualificada9–14](MIGRACIO-SIF-RECUPERACIO-GOVERNANCA-I-OUTBOX-2026-10-29.md).
El snapshot estructural ha passat58→72 amb interrupció/represa/replayCLI.
El backfill tècnic del8 és de #1410 i reutilitza el preflight existent;
no és el writer d’importació fiscal de #870. Els talls de tres/vuit passos
es conserven als seus rebuts històrics, sense traslladar-ne el PASS a altres
proves. La prova nova amb205.344 files originals té un resultat separat.

Resten74 fitxers amb desenvolupament/qualificació, no només desplegament o
altres propietaris. L’inventari estàtic no acredita equivalència física,
represa o aplicació. El límit15 no es resol ometent-lo, creant un segon nom
de trigger o fabricant un registre. La prohibició de DROP continua intacta:
«continuacontinua» autoritza treballar dins els límits, no aixeca el veto.

El contracte del8 preserva la font
`2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql`, SHA
`04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7`.
El [guard d’identitat](../../sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php)
compara tot el conjunt abans de reprendre només absents; mateixes claus
amb altres bytes continuen en revisió. Cap nova factura/UUID/hash fiscal.

## Conflicte concret: diferents cossos sota el mateix nom

MySQL no disposa d’ALTER TRIGGER per canviar-ne el cos. Els fitxers canònics
usen DROP/CREATE. Una recuperació additiva pot crear un trigger absent o
verificar-ne un d’exacte; no pot transformar un cos anterior en un altre sense
substituir-lo. Afegir un segon trigger amb un altre nom no elimina el primer
i pot canviar l’ordre, les validacions i els efectes.

Les fonts següents s’han llegit completes i els SHA s’han contrastat amb el
pla original i els bytes actuals. Els números són passos d’aquell pla, no
números de migració consecutius.

| Pas i font canònica | Línies rellevants | SHA-256 |
| --- | --- | --- |
|13 · [harden_uc010_state_pointer.sql](../../sif/database/migrations/2026_10_08_000004_harden_uc010_state_pointer.sql) |7–36, DROP/CREATE del pointer |`62cf2f4cc7e61992bd425f175464f003be57c1f9b45f1c8b086005869cc996b0` |
|14 · [harden_uc010_version_state_machine.sql](../../sif/database/migrations/2026_10_08_000005_harden_uc010_version_state_machine.sql) |9–18, `validate_insert`;20–61 i63–68, altres triggers |`89b5fda33a526485cb9768bbfd6c191c69c322af5f675b9922ad7b14a8ffe21d` |
|15 · [harden_uc010_authoritative_inserts.sql](../../sif/database/migrations/2026_10_08_000006_harden_uc010_authoritative_inserts.sql) |7–29, `validate_insert`;31–136, declaració/journal |`b93dd584d9f3a23c5cbbec4441985df929ac99da54b5565b16fb95b888c266c3` |
|16 · [harden_uc010_authoritative_clock.sql](../../sif/database/migrations/2026_10_08_000007_harden_uc010_authoritative_clock.sql) |11–35, `validate_insert`;37–205, altres substitucions |`e3dde35be1e318440c0463c93d47c7a153948b334c6cd7b57ce7f876ac66d344` |
|18 · [harden_uc010_state_lock_version.sql](../../sif/database/migrations/2026_10_08_000009_harden_uc010_state_lock_version.sql) |4–43, DROP/CREATE del pointer |`c32b4d2b427da07c768e57ede2551200755f36b18cbaba1d82ccda4b69bebbb8` |
|20 · [normalize_uc010_legacy_active_lock.sql](../../sif/database/migrations/2026_10_08_000011_normalize_uc010_legacy_active_lock.sql) |10, DROP;12–21, UPDATE;23–61, CREATE del pointer |`9a732bb659557761605235c5ab6f15fd050cfd409af960ad779b99bdb86d4110` |

`trg_sif_version_validate_insert` canvia efectivament entre14→15→16:
el14 valida DRAFT/sense activació, el15 afegeix la validesa de l’evidència i
el16 hi afegeix el rellotge MySQL. Crear el14 i prohibir després qualsevol
DROP no permet recórrer fidelment el15. El16 també substitueix altres cossos.

`trg_sif_version_state_validate_pointer` passa de13 a18 afegint increment
exacte de lock i canvi obligatori de pointer. El20 repeteix el cos del18,
però l’envolta amb DROP, un UPDATE condicional del lock legacy i CREATE.
Aquest darrer pas requereix qualificar també el DML i el seu efecte real;
tenir ja el trigger del18 no acredita tot el fitxer20. Un cas amb efecte nul
demostrat podria tenir una recuperació específica futura, no una omissió
genèrica del DML.

## Alternatives revisables, sense selecció nova

| Alternativa | Conseqüència i estat |
| --- | --- |
|Mantenir íntegrament la prohibició actual de DROP |Conservar el bloqueig quan calgui canviar un cos existent. Continuar qualificant els passos additius compatibles, sense saltar aquest predecessor al ledger. És l’opció segura amb l’autorització vigent. |
|Permetre més endavant una transició canònica delimitada amb DROP TRIGGER |Necessitaria una decisió expressa i estreta: només noms/fonts/SHA revisats, cos predecessor exacte, context/definer i estat de dades acreditats, writers aturats, recuperació/postflight complets al mateix runner. No està aprovada ni implementada per aquest dossier. No inclouria DROP TABLE, factures, activació o seeds. |
|Crear directament el cos final, canviar noms o saltar fitxers intermedis |No acredita els efectes complets de cada font original i pot alterar altres invariants. No s’adopta aquesta via ni es registra retrospectivament una història no demostrada. Reescriure les fonts alteraria els seus SHA i exigiria un altre contracte explícit. |

El tram concret revisable figura a la
[proposta de transicions15–20](MIGRACIO-SIF-PROPOSTA-TRANSICIONS-TRIGGERS-2026-10-29.md):
cinc noms de trigger i assajos exclusivament en laboratoris sense xarxa,
amb predecessors/successors exactes i sense excepció per a taules o dades.
També identifica el buit d’intent durable: una interrupció entre DROP/CREATE
quedaria en revisió, sense represa automàtica acreditada. **PENDENT DE DECISIÓ;
no implementada ni aprovada.** No s’infereix permís de l’encàrrec «acabar la
migració». La via actual manté els bloquejos, no modifica el ledger manualment
i no executa SQL a DEV/producció, activacions, desplegaments o merges.

La prova final de #1410 haurà de separar desenvolupament qualificat, assaig
real de laboratori, conflictes materials i aplicació posterior. Un recompte
de DDL compilats o un planner amb tota la font inventariada no acredita haver
recorregut aquest tram de migracions i les seves transicions.
