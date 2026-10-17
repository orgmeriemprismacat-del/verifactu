# UC-078 · Revalidació de l'elegibilitat PDF dins del lock (18/10/2026)

**Repositori:** `orgmeriemprismacat-del/verifactu`. **Baseline revisat:** `main@bdc13ab8cb4e44711b4cda63e5d4a1a9d74cb653` (el main pot avançar). **Candidata:** PR #928; sense merge ni deploy.

## Regla i motiu

Continuïtat del contracte aprovat **DEC-DOC-PDF-2026-10-12-01**: el SIF ha d'encuar de manera durable el PDF de factures fiscals vàlides i recuperar els jobs absents sense crear una nova factura, sense reobrir HISTORICAL/NO_VERIFACTU ni els canals MIGRACIO/MIGRATION. Es manté **DEC-DOC-RETRY-2026-10-12-01**: recuperació dels bytes originals si ja s'han publicat. **DEC-UC078-FORMATS-2026-10-16-01** continua documentada en branca: PDF amb QR per al destinatari; XML per al transport AEAT, no factura XML separada.

El `InvoicePdfJobRecoveryService::run($limit, $apply)` ja excloïa aquests estats en el SELECT inicial. Quan `apply=true`, obtenia el `FOR UPDATE` de la factura, però la segona lectura només assegurava que no existissin `document_job` o PDF `READY`. Si una factura deixava de ser elegible entre les dues consultes, podia encolar el PDF.

**SUPERADA PER aquesta correcció** la idea que el primer SELECT i un `FOR UPDATE` sense predicats fiscals bastaven per assegurar elegibilitat. L'històric i la forma de consulta no esborren cap job existent ni cap registre AEAT.

## Canvis executables a la mateixa candidata

- `sif/src/Service/InvoicePdfJobRecoveryService.php`: els predicats `ESTAT_FACTURA <> 'HISTORICAL'`, `ESTAT_AEAT <> 'NO_VERIFACTU'` i `UPPER(SOURCE_CHANNEL) NOT IN ('MIGRACIO','MIGRATION')` es repeteixen **dins del SELECT amb FOR UPDATE**. El guard idempotent de jobs/PDF READY i `InvoiceDocumentSnapshotRepository::loadFrozen` continuen intactes. No s'introdueix cap nova via d'emissió fiscal.
- `sif/tests/run-uc078-pdf-backfill-lock-no-db.php`: set casos amb PDO simulat, sense BD, SMTP, AEAT ni fitxers.
- `.github/workflows/uc078-pdf-custody.yml`: lint i runner incorporats conservant els tests UC-087 concurrents.

**SHA dels blobs Git publicats:** servei anterior `a545497c65add093bbdd61763c1868702420666d`; servei corregit `46774a52d9d5a74fcbcc30c660a80d59a524050f`; runner `8d7f15633ffd94da95e3f243baf14c815c1aee0b`.

## Execució reproduïda, controls negatius i límits

[Evidència JSON versionada](../../05-proves-i-evidencies/UC-078/2026-10-18-pdf-backfill-lock-revalidation.json).

PHP **8.4.24 CLI Linux**: servei complet de l'UC copiat de GitHub, amb hashes Git calculats localment que coincideixen amb els blobs abans/després. Amb `TransactionRunner` i PDO simulat que intercepten l'SQL (i repositoris d'escriptura inerts), **7 PASS / 0 FAIL**: HISTORICAL, NO_VERIFACTU, MIGRACIO, MIGRATION, factura desapareguda, factura elegible però job existent, i DRY_RUN sense bloquejos.

**Control negatiu real:** amb el blob antic exacte, la primera prova HISTORICAL fallava (exit 255) perquè l'SQL sota lock no contenia els predicats; amb el blob corregit les set proves passen. La sintaxi del servei i de l'arnès PHP és PASS. **Precisió:** la prova executada emprava un arnès local curt, no és una afirmació que el nou runner del repositori ja s'hagi executat. L'execució de GitHub Actions no queda acreditada mentre no constin passos executats.

**NO EXECUTAT:** MySQL real, simultaneïtat de dues connexions, `run-tests.php` (destructiu), worker/cron, HTTP/HMAC/ACL/revocació, QR llegit òpticament del PDF final, correu SMTP i AEAT, hosting ni crash #696 expressament ajornat.

## Consolidació de dependències

El productor central `InvoiceService::withPdfJob` i la cua bàsica ja són a `main`. La protecció pròpia del writer/renderer/worker, el canvi d'aquest servei de recuperació i els tests són **codi en branca #928**. No s'han promocionat generadors fiscals de `original/` ni `codi-drive/`. Les correccions de lectura #876, metadades/queue #921 i parser de descàrrega #923 continuen propietat de les seves PR obertes; el defecte de symlink intern de #876 ja és documentat al dossier 08 i notificat allà.

**DOCUMENTAT:** sí, a la candidata. **IMPLEMENTAT:** codi propi a #928, no integrat. **PROVAT:** només els controls descrits; E2E no. **VERIFICAT en hosting:** no. **DESPLEGAT:** no. **UC global:** PARCIAL / NO-GO fins a integrar dependències i verificacions autoritzades.

Sense merge, rebase forçat, FTP, desplegament, migracions, flags ni ús de dades operatives.
