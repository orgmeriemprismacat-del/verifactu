# UC-004 · Runbook de verificació en preproducció

**Data:** 2026-10-08  
**Abast:** UC-004 — emetre factura abans de cobrar.  
**Entorn admès:** `test` o `preproduction`.  
**Producció:** aquest runbook **no autoritza** cap emissió de prova a producció.

## 1. Objectiu

Acreditar amb evidència executable que el circuit:

`pantalla intranet → bridge UC-004 → SIF → factura/registre/cadena/cua → document PDF/QR → cobrament posterior sobre el mateix UUID`

funciona sense:

- doble factura;
- segon registre `ALTA` en cobrar;
- cobertura duplicada de la mateixa inscripció;
- ús del mutador/PDF llegat;
- document servit abans d'estar disponible;
- divergència entre UUID de factura i document;
- mutacions parcials davant errors.

## 2. Prerequisits

Abans de començar:

- `SIF_ENV=preproduction` o `test`;
- BD SIF i BDs llegades accessibles;
- migracions disponibles;
- identitat i domicili fiscal de l'emissor configurats;
- `SIF_DOCUMENT_ROOT` privat i escrivible;
- Dompdf disponible;
- `qrencode` i `zbarimg` disponibles;
- secrets HMAC configurats;
- rol UC-004 configurat;
- usuari de prova amb permís d'edició a la pantalla;
- inscripcions i entitat de prova identificades.

No utilitzar dades que puguin provocar un cobrament bancari real.

## 3. Gate inicial

Executar i conservar la sortida completa:

```bash
php codi-drive/intranet-actual/preflight-uc004-sif-bridge.php
php sif/scripts/preflight-uc004-coverage-backfill.php
php sif/scripts/run-migrations.php
php sif/scripts/preflight-invoice-before-payment.php
php sif/scripts/preflight-invoice-before-payment-from-legacy.php
php sif/scripts/audit-cross-channel-origin-coverage.php
php sif/scripts/audit-redsys-course-fraction-capacity.php
php sif/scripts/preflight-fiscal-origin-claim.php
php sif/scripts/go-no-go-preproduction.php
```

### PASS obligatori

Han de ser `true` com a mínim:

**Bridge intranet:**

- `uc004_url_configured`;
- `uc004_url_secure`;
- `uc004_url_matches_signed_path`;
- `uc004_signed_path_exact`;
- `uc004_document_signed_path_exact`;
- `uc004_document_url_resolvable`;
- `uc004_document_url_secure`;
- `uc004_document_url_matches_signed_path`;
- `internal_api_key_id_configured`;
- `internal_api_secret_strong`.

**SIF i domini:**

- connectivitat SIF;
- connectivitat legacy web/intranet;
- taules `factura`, `factura_linia`, `factura_registres`, `fiscal_queue`, `fact_rels`;
- `preflight-uc004-coverage-backfill.php`: `safe_for_backfill=true` abans d'aplicar la migració de coverage;
- `invoice_before_payment_coverage_table`;
- `uc004_coverage_complete=true`;
- `uc004_coverage_not_orphaned=true`;
- `uc004_coverage_idempotency_matches=true`;
- `coverage_audit.missing_claims=0`;
- `coverage_audit.orphaned_claims=0`;
- `coverage_audit.idempotency_mismatches=0`;
- `fiscal_chain_state_seeded`;
- `internal_api_key_id_configured=true`;
- `internal_api_secret_strong=true`;
- `internal_api_clock_skew_bounded=true`;
- `uc004_signed_path_exact=true`;
- `uc004_document_signed_path_exact=true`;
- `uc004_write_roles_configured=true`;
- identitat i domicili fiscal de l'emissor;
- document root;
- generator version;
- QR URL i mida;
- `qrencode`;
- `zbarimg`;
- Dompdf;
- `invoice_before_payment_circuit_present`;
- `invoice_before_payment_cross_channel_audit_present`;
- revisar la decisió de `preflight-fiscal-origin-claim.php`: `NOT_READY_FOR_SHARED_CLAIM` bloqueja qualsevol desplegament del claim compartit; `READY_AFTER_FRACTION_CAPACITY_REVIEW` exigeix completar l'auditoria de fraccions abans del DDL;
- revisar `classification_counts` i `review_required_count` de l'auditoria transversal; qualsevol valor no zero s'ha de justificar abans del claim compartit;
- qualsevol `MULTI_BILLING_ORIGIN_REVIEW` és bloquejant per automatització: conservar `billing_nifs`, UUID, imports i canals i resoldre manualment si és split payer legítim o doble facturació;
- per cada `REDSYS_COURSE_FRACTION_CANDIDATE`, revisar l'auditoria contra el límit legacy: `legacy_a_pagar_upper_bound`, `allocated_invoice_total`, `delta_vs_legacy_a_pagar`, `invoice_idpag_matches_legacy` i qualsevol `OVER_LEGACY_A_PAGAR`. Un `BELOW_LEGACY_A_PAGAR` **no** prova capacitat restant: pot reflectir fracció o descompte/promoció;
- `invoice_before_payment_document_runtime_verifier_present`;
- `invoice_before_payment_concurrency_evidence_present`;
- `invoice_before_payment_payment_workspace_evidence_present`.

Qualsevol `NO-GO` bloqueja l'E2E.

## 4. Verificació runtime PDF + QR

Per CLI:

```bash
php sif/scripts/verify-verifactu-document-runtime.php
php sif/scripts/verify-uc004-fiscal-pdf-runtime.php
# Per conservar temporalment la previsualització privada per revisió visual:
php sif/scripts/verify-uc004-fiscal-pdf-runtime.php --keep-preview
```

Si no hi ha SSH, usar el verificador temporal descrit a:

`sif/public/maintenance/README.md`.

### Evidència obligatòria

Conservar JSON amb:

- `ok=true`;
- QR HTTPS;
- encoding UTF-8/RFC3986;
- correcció M;
- mida 30–40 mm;
- round-trip del QR;
- PDF mínim runtime generat;
- renderer fiscal UC-004 real executat amb snapshot sintètic;
- PDF fiscal complet generat per `VerifactuFiscalPdfRenderer`;
- si s'usa `--keep-preview`, revisar visualment el PDF indicat per `preview.storage_key` dins del storage privat i eliminar-lo després de conservar l'evidència;
- storage fora del public root;
- write/read/hash coincidents;
- probe temporal eliminat.

## 5. Preview autoritatiu UC-004

Executar primer el preview amb una selecció controlada:

```bash
php sif/scripts/preview-invoice-before-payment-from-legacy.php \
  --inscriptions=<ID1,ID2> \
  --entity-id=<ENTITY_ID> \
  --created-by=<ACTOR>
```

Conservar:

- IDs seleccionats;
- receptor;
- línies;
- totals;
- fingerprint;
- idempotency key;
- `coverage_classification`.

### PASS

- receptor resolt per ID;
- `A_PAGAR` coincideix amb el snapshot servidor;
- `discount=0`;
- `EXEMPT/E1` quan correspon al contracte UC-004 actual;
- mateix curs/edició;
- `coverage_classification.status=CLEAR` o `SAME_OPERATION`.

### FAIL controlat

Si hi ha cobertura aliena directa `INSCRIPCIO/ORIGIN`:

- resposta `NEEDS_REVIEW`;
- no emetre;
- guardar UUID/número/canal que provoca el bloqueig.

## 6. Confirmació controlada

Només amb fingerprint del preview anterior:

```bash
php sif/scripts/process-invoice-before-payment-from-legacy.php \
  --inscriptions=<ID1,ID2> \
  --entity-id=<ENTITY_ID> \
  --expected-fingerprint=<SHA256> \
  --created-by=<ACTOR>
```

Conservar:

- `uuid_factura`;
- `num_visible`;
- `idempotency_reused`;
- fingerprint verificat;
- estat de cobrament;
- UUID del job documental.

### PASS

- `ESTAT_COBRAMENT=PENDING`;
- cap `payment_transaction` inicial;
- cap `payment_allocation` inicial;
- una sola factura;
- una sola reserva/numeració efectiva;
- una única cobertura UC-004 per cada `INSCRIPCIO/ORIGIN`.

## 7. Comprovació BD després de l'emissió

Substituir `<UUID>` i conservar resultats:

```sql
SELECT UUID_FACTURA, NUM_VISIBLE, EMESA_ABANS_COBRAMENT,
       ESTAT_COBRAMENT, ESTAT_FACTURA, ESTAT_AEAT
FROM factura
WHERE UUID_FACTURA = '<UUID>';

SELECT ID, UUID_FACTURA, FISCAL_ORDER, TIPUS_REGISTRE, ESTAT_AEAT
FROM factura_registres
WHERE UUID_FACTURA = '<UUID>'
ORDER BY FISCAL_ORDER;

SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, RELATION_TYPE
FROM fact_rels
WHERE UUID_FACTURA = '<UUID>'
ORDER BY ID;

SELECT SOURCE_TYPE, SOURCE_ID, UUID_FACTURA, IDEMPOTENCY_KEY
FROM invoice_before_payment_coverage
WHERE UUID_FACTURA = '<UUID>';

SELECT UUID_FACTURA, STATUS, ATTEMPTS, FACTURA_DOCUMENT_ID
FROM document_job
WHERE UUID_FACTURA = '<UUID>';
```

### PASS

- exactament un `ALTA` original;
- relations `INSCRIPCIO/ORIGIN` esperades;
- claims de coverage esperats;
- job documental creat/reutilitzat.

## 8. Worker documental

Executar el worker fins processar el job UC-004:

```bash
php sif/scripts/run-document-worker.php
```

Repetir només si retorna un altre job o el mecanisme normal de scheduling ho requereix.

### PASS

- job `COMPLETED`;
- `FACTURA_DOCUMENT_ID` informat;
- `factura_documents` disponible;
- hash persistent;
- PDF no recrea ni renumera la factura.

## 9. E2E de pantalla A004-P06

Des de `/alumnes/genera-factura-abans-pagar/`:

1. repetir preview amb les mateixes dades;
2. confirmar;
3. comprovar número i UUID;
4. observar estat documental;
5. esperar transició fins a disponible;
6. comprovar que apareix **Descarrega PDF fiscal**;
7. descarregar;
8. comprovar que el PDF correspon al mateix UUID/número.

### PASS

- no es crida cap endpoint PDF llegat;
- no s'usa `eliminarArxiu.php`;
- el polling és finit;
- download només apareix quan hi ha document actual complet;
- status/download exigeixen sessió, permís UC-004 i CSRF;
- el SIF exigeix el rol UC-004;
- el document pertany al mateix UUID.

## 10. Retry i optimistic concurrency

### Retry exacte

Repetir la confirmació exacta.

**PASS:** mateix UUID i mateix número; `idempotency_reused=true`.

### Payload canviat

Modificar una dada autoritativa entre preview i confirmació.

**PASS:** `409`; cal un preview nou.

### Cobertura prèvia

Intentar una altra clau UC-004 sobre una inscripció ja coberta.

**PASS:** `409`, sense segona factura.

## 11. Concurrència

Executar la suite quan el runner/BD de test estigui disponible:

- `InvoiceBeforePaymentConcurrencyTest`;
- `ConcurrentInvoiceBeforePaymentWorker`.

I fer una prova manual en preproducció amb dos operadors:

### Cas A — mateixa clau

Dos confirms simultanis equivalents.

**PASS:** mateix UUID; una única factura; un resultat pot ser reús.

### Cas B — claus diferents, mateix origen

Dos confirms simultanis sobre la mateixa inscripció.

**PASS:** només una emissió UC-004 vàlida; l'altra queda en conflicte/review.

### Limitació actual

La cursa **entre canals diferents** encara necessita el claim/lock transversal compartit definit a:

`uc-004-matriu-cobertura-transversal.md`.

Fins que aquest claim existeixi, no marcar com resolta la concurrència intercanal.

## 12. Cobrament posterior sobre el mateix UUID

Des de la ruta real de cobrament de preproducció (`/alumnes/pagaments/` o el canal aplicable):

1. localitzar la factura per UUID;
2. registrar el cobrament;
3. verificar l'assignació.

### Evidència BD

```sql
SELECT UUID_PAYMENT, TIPUS_MOVIMENT, METODE, IMPORT, ESTAT
FROM payment_transaction
WHERE UUID_PAYMENT IN (
  SELECT UUID_PAYMENT
  FROM payment_allocation
  WHERE UUID_FACTURA = '<UUID>'
);

SELECT UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
FROM payment_allocation
WHERE UUID_FACTURA = '<UUID>';

SELECT COUNT(*) AS fiscal_records
FROM factura_registres
WHERE UUID_FACTURA = '<UUID>';
```

### PASS

- el cobrament apunta al mateix `UUID_FACTURA`;
- no apareix una segona factura;
- no apareix un segon registre `ALTA`;
- `ESTAT_COBRAMENT` evoluciona segons l'import assignat.

## 13. Evidència final a conservar

Per tancar UC-004 com `VERIFICAT PREPRODUCCIÓ`:

- SHA exacte desplegat;
- outputs dels dos preflights;
- output GO/NO-GO = GO;
- output runtime PDF/QR = PASS;
- preview JSON;
- confirm JSON;
- queries BD post-emissió;
- evidència del job/document;
- PDF visual revisat;
- captura/registre A004-P06 READY/download;
- retry idempotent;
- conflicte fingerprint;
- conflicte doble coverage;
- prova concurrència;
- cobrament posterior;
- queries que acreditin un únic ALTA;
- incidències trobades i resolució.

## 14. Criteri de tancament

Només marcar:

`UC-004 = VERIFICAT PREPRODUCCIÓ`

quan tots els apartats anteriors aplicables siguin PASS.

`VERIFICAT PREPRODUCCIÓ` **no** equival a `PRODUCCIÓ AUTORITZADA`.
