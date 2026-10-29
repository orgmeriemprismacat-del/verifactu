# SIF: ruta pendent i substitucions de triggers que cal resoldre

**Diagnòstic de desenvolupament15, sense aprovació d’efectes nous.** Fonts:
[EXEC15](../../00-control/01-governanca/EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15.md),
[pla original de88 pendents](../../scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json),
[prefix al runner existent](MIGRACIO-SIF-PREFIX-CANONIC-RECUPERACIO-2026-10-29.md)
i [procediment conjunt](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).
No és una petició d’execució ni un SQL corrector. No s’ha executat SQL en
aquesta revisió documental.

## Què encara ha de completar #1410

El primer bloc de tres fitxers té prova nativa amb ledger original58→61,
interrupció/represa i replay del CLI. El desenvolupament implementat arriba
als passos additius4–7 i al backfill tècnic d’identitat8, màxim8 i límit9
rebutjat. Les proves focals dels guards no substitueixen l’assaig integrat
ampliat o la regressió final: el tall final58→66 i429 proves correctes
es recull separadament a l’evidència final15. Resten80 passos
que necessiten desenvolupament/qualificació: no són només desplegament.

La resta no es pot atribuir globalment a «altres propietaris» ni reduir a una
aplicació posterior. #1410 ha de qualificar els passos estructurals, mixtos,
backfills i recuperacions que pertoquen al migrador. El report estàtic marca58
dels88 amb `requires_review=false`; això només vol dir que no hi ha detectat
les incidències estàtiques enumerades, no que s’hagin executat, que siguin
reentrants o que tota la seva estructura preexistent sigui exacta. Tampoc
els85 que quedaven fora del primer assaig equivalen a85 bloquejos externs.

El pas8 és
[`2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql`](../../sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql),
SHA `04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7`:
CREATE de `historical_invoice_legacy_coverage`, línies12–28, i INSERT SELECT
de claims d’identitat, línies30–50. Pertany a estructura/backfill de #1410.
No crea factures històriques: aquestes importacions continuen al writer de
#870. La recuperació implementada al prefix reutilitza el
[`HistoricalInvoiceLegacyCoveragePreflight`](../../sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php)
existent mitjançant
[`HistoricalInvoiceIdentityMigrationRecoveryGuard`](../../sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php).
Qualifica la forma física i el conjunt complet abans de CREATE/INSERT.
Destí absent: font canònica completa; parcial exacte: INSERT només dels
absents amb la mateixa projecció; complet exacte: DO0. Divergències i
altres bloquejos del classificador queden en revisió, sense sobreescriure,
DISTINCT, IGNORE, UPDATE o REPLACE. El postflight complet precedeix el
registre, que només fa el runner. No s’amaga el resultat del preflight ni
es fabrica un registre del ledger per adoptar una taula.

Les proves focals són45 casos purs,19 MySQL/120 comprovacions i tres lint
PHP correctes. Acrediten el guard8 i els seus límits; el snapshot integrat
de vuit, la regressió final i la preparació final ja s’han executat
amb els bytes congelats:58→66,429 proves Python correctes i3.075 candidates
en60 lots/37 taules. [Evidència final15](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-prefix-canonic-consumidors.json). Les80 fases posteriors continuen pendents.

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

No es demana ara una autorització de DROP: primer cal una proposta tècnica
completa i revisable del tram afectat. Tampoc s’infereix permís de l’encàrrec
«acabar la migració». La via actual manté els bloquejos, no modifica el ledger
manualment i no executa SQL a DEV/producció, activacions, desplegaments o merges.

La prova final de #1410 haurà de separar desenvolupament qualificat, assaig
real de laboratori, conflictes materials i aplicació posterior. Un recompte
de DDL compilats o un planner amb tota la font inventariada no acredita haver
recorregut aquest tram de migracions i les seves transicions.
