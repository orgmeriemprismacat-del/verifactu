# UC-023 / UC-014 — Data d'operació i consulta de factures fraccionades (13/11/2026)

Decisió aprovada i abast: [DEC-SIF-DATA-OPERACIO-2026-11-13-01](../../../00-control/01-governanca/DEC-SIF-DATA-OPERACIO-2026-11-13-01.md).

## Contracte de dades

- `factura.UUID_FACTURA`: factura emesa una sola vegada amb número, línies, hash, `DATA_EMISSIO` i `DATA_OPERACIO` congelades.
- `fact_rels (UUID_FACTURA, SOURCE_TYPE='INSCRIPCIO', SOURCE_ID, IDPAG, DS_ORDER)`: participació en la matrícula; no equival a rectificació.
- `commercial_course_invoice_coverage (UUID_FACTURA, UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, COVERED_AMOUNT, ISSUANCE_KEY)`: import parcial emès sota el contracte comercial.
- `payment_transaction (UUID_PAYMENT, DATA_MOVIMENT, DS_ORDER, IDPAG)` i `payment_allocation (UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT)`: cobrament real i assignació de fons. Per a rebuts mixtos, una assignació pot liquidar imports de factures prèvies i una factura nova.
- El model de factura PDF llegeix `factura.DATA_OPERACIO` (dia fiscal desat en `DATETIME` amb hora `00:00:00`). El `FiscalMapper` pren `invoice.operation_date` en format `YYYY-MM-DD` del snapshot immutable.

Una factura fraccionada no referencia les anteriors com a `FacturasRectificadas`. La consulta de família ha de recuperar la matrícula/operació i les cobertures, incloent rectificacions reals per separat si n'hi ha. La projecció familiar `CourseInstallmentFamilyProjectionPlan` ja contempla diversos UUID. La consulta SIF de la Intranet ja retorna `MULTIPLE` per una mateixa inscripció; la vista de només lectura mostra ara els dos camps de data i el context compartit. El càlcul agregat de saldo continua exigint conciliació econòmica per separat.

## Matriu mínima de proves abans de desplegar

| Cas | Resultat esperat |
| --- | --- |
| Redsys CURS bestreta anterior a emissió | Dia signat en factura, snapshot, AEAT i PDF; hora de pagament intacta |
| Redsys CURS bestreta emesa el mateix dia | Data interna guardada; cap substitució per l'hora del worker |
| UC023 MANUAL primera fracció ADVANCE | Dia de `MOVEMENT_DATE` del rebut bancari independent confirmat; mateix dia al registre fiscal i `factura.DATA_OPERACIO` |
| UC023 MANUAL POST_SERVICE | No derivar data del servei del pagament; conservar classificació del contracte comercial immutable |
| UC023 MANUAL amb data de formulari no acreditada | No assumir-la com a data fiscal; emisió subjecta a l'evidència i al preflight bloquejat |
| Cobrament quan el curs ja ha començat | No forçar `FechaOperacion = DATA_MOVIMENT` si no és una bestreta acreditada |
| Fraccions 60 + 60 + 60 sobre 180 | Tres UUID, mateix origen, cobertures disjuntes i deute zero |
| Factura íntegra de 180 emesa prèviament | Tres pagaments assignats a un sol UUID, sense reemissió |
| Abonament que cobreix factura anterior + nova fracció | `payment_allocation` exacte a cada factura, sense facturació duplicada |
| Data impossible, futura o timestamps sense qualificació | Rebuig abans del registre fiscal |
| Reintents de Redsys | Idempotència; no canviar hash ni cap camp del document anterior |
| Factura històrica amb `DATA_OPERACIO NULL` | Diagnosi de només lectura, sense backfill ni modificació silenciosa |


## Diagnòstic de DEV sense alterar factures

S'afegeixen `FiscalOperationDateReadinessInspector` i `comvive-uc023-operation-date-inspect.php`. El segon és un **CLI de Comvive sense arguments**, exclusiu de `SIF_ENV=development` i base real `sif_dev`; només executa consultes `SELECT`. No introdueix registre AEAT ni PDF, no registra pagaments i no toca `DATA_OPERACIO` històrica.

Després de revisar i publicar selectivament els fitxers de la candidata a PAY-DEV, es pot programar **una sola execució** (desactivar la tasca després de la prova), amb la forma habitual de Comvive:

```sh
php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-uc023-operation-date-inspect.php > /dev/null
```

El resultat privat es desa a `htdocs/private/logs/uc023-operation-date-last.json`, fora del DocumentRoot. Retorna exclusivament recomptes i codis de discrepància, **sense noms, NIF, imports individuals, UUID, DS_ORDER, XML ni secrets**.

Criteri de lectura:
- `consistent_dated`: dates realment congelades que concorden al camp `factura.DATA_OPERACIO` i a l'alta AEAT immutable.
- `undated_unclassified`: no hi consta data; no es pot dir que sigui un error fiscal sense revisar la font.
- `FROZEN_DB_MISMATCH` i `FROZEN_AEAT_MISMATCH`: evidència de divergència a investigar, **no** autorització de backfill.
- `course_coverage_amount_mismatches`: import de cobertura positiva diferent de l'import de la factura de la fracció.
- `has_dated_sample=false`: encara no hi ha una factura datada que permeti contrastar el canvi.
- `e2e_verified=false` i `safe_to_merge_from_this_report_alone=false` són permanents: aquest informe no certifica Redsys, PDF, SMTP, AEAT ni l'experiència de compra.

Regressions purament locals de la inspecció: `php sif/tests/run-uc023-operation-date-readiness-no-db.php`. Els casos de factura completa, fraccions consecutives, devolucions, reintents i cobrament real s'han de contrastar **en DEV** abans d'habilitar el flux i fusionar.

## Consulta de diagnòstic SQL (només lectura)

```sql
SELECT
    f.UUID_FACTURA, f.NUM_VISIBLE, f.DATA_EMISSIO, f.DATA_OPERACIO,
    fr.SOURCE_TYPE, fr.SOURCE_ID AS ID_INSC, fr.IDPAG, fr.DS_ORDER,
    f.ESTAT_FACTURA, f.ESTAT_AEAT
FROM factura AS f
JOIN fact_rels AS fr ON fr.UUID_FACTURA = f.UUID_FACTURA
WHERE fr.SOURCE_TYPE = 'INSCRIPCIO'
  AND f.DATA_OPERACIO IS NULL
ORDER BY f.DATA_EMISSIO DESC
LIMIT 200;
```

La consulta és un **inventari**, no acredita que la data fos obligatòria ni que el registre fiscal sigui incorrecte. És imprescindible contrastar el registre immutable, el tipus de prestació i l'evidència del cobrament abans de decidir qualsevol subsanació.

**Estat:** correcció de codi en PR; regressió sense BD afegida. Pendent MySQL real, e2e Redsys, inspecció PDF, resposta AEAT i validació de l'assessorament fiscal per a prestacions en curs.
