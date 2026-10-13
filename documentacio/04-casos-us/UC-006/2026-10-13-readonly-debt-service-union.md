# UC-006: consulta del deute escolar sense efectes (13/10/2026)

Origen: #790, head `b7dd0b2202d0d79875d892d71189006de82da11f`. Integració selectiva de `GroupSchoolDebtReadService` sobre main, amb **una adaptació de compatibilitat**: el servei font passava quatre arguments a `GroupSchoolTakeoverLockedSnapshotReader::read` i el lector canònic de main només declara tres. El nou servei passa els tres paràmetres actuals, sense introduir un mode de lectura fictici ni modificar el lector compartit.

El servei inicia una transacció pròpia, obté el snapshot de la família fiscal sota els locks del lector SIF, projecta les obligacions i desfà la transacció. Rebutja una transacció exterior i també desfà la pròpia en cas d'error. No executa cap UPDATE, INSERT, facturació, pagament, revocació ni link.

Dependències ja integrades a main: `GroupSchoolDebtReadModel` (#828) i `GroupSchoolTakeoverLockedSnapshotReader`. L'últim limita la consulta a esquemes de proves i només reconcilia famílies simples, completament facturades i amb fons verificats. La sortida del model porta `read_only=true`, `can_commit_takeover=false`, `can_start_redsys=false` i no autoritza emissió.

S'afegeixen proves de frontera de transacció i aritat del lector, amb runner `php sif/tests/run-uc006-debt-service-boundary-pure.php`. No són proves reals MySQL, locking o cross-DB. El servei no està exposat per HTTP ni invocat per cap pàgina.

**NO-GO** per a l'assumpció escolar: #790 continua DRAFT per l'execució atòmica, integració intranet, política fiscal, API, reconciliació d'intents, DDL i E2E. No activar flags, no fer deploy ni anunciar un nou pagament.
