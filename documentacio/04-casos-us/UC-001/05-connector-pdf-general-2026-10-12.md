# Connector documental per a totes les emissions

Decisió: **DEC-DOC-2026-10-12-01**, acordada per la responsable en aquesta sessió:
«Afegir un connector durable i idempotent per a totes les emissions. Recuperar
factures sense job documental i mostrar l'estat del pdf. Una fallada documental
no ha de crear una altra factura».

## Contracte i implementació

`InvoiceService::issueInvoice` i `issueCourseInstallmentInvoice` connecten el PDF
després de confirmar la transacció fiscal, tant en emissió com en replay i en
recuperació de conflictes d'unicitat. Això cobreix els emissors manuals, Redsys,
USOC, factura abans de cobrar i rectificacions que consumeixen aquest servei.
L'importador històric conserva el circuit separat UC-011.

`InvoiceDocumentConnector` reutilitza el PDF ja encuat per un emissor especialitzat.
Quan falta, `DocumentJobRepository::ensurePending` crea un job durable amb la clau
existent UUID × tipus × versió i la restricció única de la BD. Un replay reutilitza
la versió existent encara que canviï la configuració. No reinicia jobs ERROR ni
crea una factura des del worker. La regeneració explícita amb una versió nova
continua disponible al servei documental existent.

Una fallada de cua retorna `ok=true`, l'UUID fiscal confirmat,
`document_status=ERROR` i `document_error_code=DOCUMENT_QUEUE_FAILED`.
No es desfà l'emissió ni s'indica al consumidor que torni a crear-la.
La factura confirmada és el registre durable de recuperació: si el procés cau
entre els dos commits, el worker pot trobar-la sense dependre d'una resposta HTTP.

`run-document-worker.php` recupera fins a 100 factures a cada invocació abans de
processar el següent PDF. Selecciona factures amb registre fiscal, sense job PDF
de cap versió i sense PDF custodiat CREATED/READY/ARCHIVED. Exclou HISTORICAL.
La recuperació és idempotent; les curses es resolen amb la clau única existent.
Una fallada transaccional de recuperació requereix la següent invocació del worker.

L'estat d'emissió i `InvoiceRepository::statusProjection` exposen l'estat PDF.
La consulta intranet UC-007 mostra pendent, en generació, reintent, error o generat
a partir dels jobs existents, i conserva els controls de descàrrega autoritzada.
No publica paths privats ni nous permisos.

```mermaid
sequenceDiagram
    participant C as Canal
    participant I as InvoiceService
    participant DB as SIF
    participant D as Connector PDF
    participant W as Worker documental
    C->>I: Emissió amb clau idempotent
    I->>DB: Crear o reutilitzar factura + commit fiscal
    I->>D: Connectar PDF de l'UUID confirmat
    D->>DB: Reutilitzar o encuar job + commit documental
    I-->>C: UUID fiscal + estat PDF independent
    W->>DB: Recuperar factures sense job PDF
    W->>DB: Reclamar job PDF
    W->>DB: Custodiar PDF o registrar reintent/error
```

## Operació i verificació

Executar periòdicament `php sif/scripts/run-document-worker.php` amb el runtime
documental configurat; cada invocació processa un job. Aquest canvi no instal·la
el planificador al hosting. No requereix migració nova ni modifica migracions
ja aplicades. La configuració `SIF_DOCUMENT_GENERATOR_VERSION` conserva el default
existent `uc004-fiscal-pdf-v1` per mantenir les claus documentals prèvies.

Runner reproduïble: `php sif/tests/run-invoice-document-connector.php` en una BD
local aïllada `sif_test*`, `SIF_ENV=test`. Reinicialitza només dades de prova,
amb el guard de `TestDatabase` i el lock compartit de la suite. Inclou emissió,
fallada/recuperació, exclusió històrica, UC-004, consulta, worker, rectificació,
fraccionament i emissors Redsys CURS/PACK/GRUP/REGAL/USOC.

Estat: DOCUMENTAT i IMPLEMENTAT a `codex/durable-invoice-pdf`.
PROVAT localment: 95 PASS / 0 FAIL en PHP 8.4 i MySQL 8.4 amb GD (12/10/2026). Lint PHP, sintaxi JS i whitespace PASS. Inclou dues proves del renderitzador afegides simultaniament al workspace; els canvis del renderitzador es versionen separadament. DESPLEGAT: no. La configuració i execució periòdica al
hosting i l'E2E amb PDF/QR real continuen pendents.
