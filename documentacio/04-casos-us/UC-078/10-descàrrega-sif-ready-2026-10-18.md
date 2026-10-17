> **Evidència posterior del 18/10/2026**: [5/5 PASS PHP real en test aïllat del servei exacte i control negatiu del blob anterior](../../05-proves-i-evidencies/UC-078/2026-10-18-download-ready-gate-exact-source.json). Servei corregit `b9d7641ffa1d684f978fcf8c7671eff0b80acba7` i anterior `c8a81f2afa767af7e929b62eacb5a3687337d76a` verificats amb `git hash-object` (PHP 8.4.24). CREATED i PENDING amb scope FULL retornen 503 sense llegir fitxer; READY i ARCHIVED amb scope FULL permeten bytes sintètics; MINIMAL denegat 403. L'antic servei falla el control CREATED (exit 255). **SUPERADA PER aquesta prova** la qualificació del control local de l'estat documental com a només estàtic; els tests d'integració MySQL publicats **continuen NO EXECUTATS**. No és una prova HTTP/HMAC/QR òptic ni de hosting.

# UC-078 · No lliurar bytes PDF mentre el document és CREATED

**Tall 18/10/2026.** Codi candidat a [PR #928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928), no integrat a main ni desplegat. Sense migracions ni canvi de flags.

## Regla revalidada

El dossier de consulta UC-007 (`documentacio/04-casos-us/UC-007/00-fitxa-quatre-estats-i-inventari.md`) diu que document absent o no READY ha de fallar tancat. A la generació SIF UC-078, `DocumentRepository::registerDocument` persisteix `READY` i el `FiscalDocumentJobProcessor` confirma el job `COMPLETED` dins la mateixa transacció. La descàrrega és un consumidor posterior; no ha de considerar `CREATED` equivalent a document disponible.

**Inconsistència prèvia**: `InvoiceDocumentAccessService::download` acceptava `CREATED`, `READY` i `ARCHIVED` després d'autoritzar la factura. Un document `CREATED` amb fitxer físic i hash coincidents podia sortir abans que el productor l'hagués marcat `READY`. No suposa que això esquivés HMAC, abast ni hash; és un error de contracte de disponibilitat.

**SUPERADA PER aquesta correcció** la interpretació anterior del test que un document `CREATED` era suficient per provar una descàrrega reeixida. Es conserva `ARCHIVED` per a documents immutables històrics amb accés autoritzat; no es canvien els fitxers ni es reemeten factures.

## Canvi real a #928

- `sif/src/Service/InvoiceDocumentAccessService.php`: només permet `READY` o `ARCHIVED`; `CREATED` provoca 503 i registre `FAILED/DOCUMENT_STATUS` abans de llegir bytes.
- `sif/tests/Integration/InvoiceDocumentAccessServiceTest.php`: el fixture nominal registra explícitament `READY` (anteriorment usava el default `CREATED`); dues proves noves comproven el rebuig de `CREATED` amb auditoria i la preservació d'accés a `ARCHIVED` amb hash i autorització.
- Blobs en branca: servei `b9d7641ffa1d684f978fcf8c7671eff0b80acba7`; test `c739e5796d241cd96ee83e48f351b3b39f266eae`. Commit de lot `023df0b43f1dbc58236c9805d64049e22cda2a88`.

La correcció no modifica `PrivateDocumentStore` (#876), `DocumentRepository/DocumentJobRepository` (#921) ni `api/documents/download.php/DocumentDownloadId` (#923), perquè aquests fronts tenen propietat separada. `ARCHIVED` no és una autorització de lectura per si sol: encara cal HMAC, `FULL` sobre factura, document físic i hash.

## Verificacions

- **Revisió estàtica efectuada:** condició `['READY','ARCHIVED']` confirmada al blob, proves noves i fixture coherent verificats per SHA. No hi ha cap actualització fiscal ni d'entorn.
- **Proves d'integració MySQL:** escrites, **NO EXECUTADES**. Cal fer-les després en `sif_test*` exclusiu; `TestDatabase::fresh()` reinicialitza la base.
- **HTTP/HMAC/ACL real, SMTP, QR òptic final, runtime i hosting:** **NO EXECUTAT**. La revisió anterior dels 23 casos de política és prova pura i no acredita el nou estat de document.
- **Crash #696:** es manté ajornat expressament; no executar.

**Estats:** DOCUMENTAT i IMPLEMENTAT a la candidata; no acreditat a CI, no integrat a main, no desplegat i no verificat en entorn. UC global encara PARCIAL / NO-GO. Sense merge, FTP, migracions, BD operativa ni flags.
