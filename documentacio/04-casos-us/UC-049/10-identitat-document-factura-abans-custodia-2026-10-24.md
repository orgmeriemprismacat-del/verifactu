# UC-049 · Identitat document-factura abans de custòdia (24/10/2026)

> **ESTAT:** consolidació del codi de la UC-049 **en la PR #1188, OPEN/DRAFT, NO MERGED**. No és GO d'enviament ni activació de PREVIEW.

## Objectiu concret

Evitar que una fila documental malformada, incoherent o retornada amb identificador aliè provoqui l'obertura innecessària del PDF privat. Aquest contracte complementa el dossier [09](09-enduriment-metadades-abans-pdf-2026-10-24.md) i preserva la regla que `BILLING_EMAIL` no prova autorització del destinatari.

## Canvi executable

A `sif/src/Service/Uc049InvoiceMailInspectionService.php`, abans de `InvoiceDocumentSnapshotRepository::loadFrozen()` i de `PrivateDocumentStore::readVerified()`:

1. Exigir que `factura_documents.UUID_FACTURA` sigui un UUID textual ben format.
2. Comprovar que el camp `factura_documents.ID` correspon exactament a l'identificador de document sol·licitat.
3. Reconsultar la factura per l'UUID documental normalitzat; si existeix, comprovar que `factura.UUID_FACTURA` també coincideix.
4. En inconsistències, retornar un error tipificat **409**, sense lectura de PDF, sense outbox, sense SMTP i sense mutació econòmica/fiscal.

Els controls existents d'actor FULL, integritat ALTA, estat ISSUED, correu, document READY/ARCHIVED i SHA-256 es mantenen. A més, el preflight torna a comprovar la coherència un cop llegits els bytes verificats: defensa en profunditat.

## Regressió sense bytes de PDF

El runner `sif/tests/run-uc049-invoice-mail-preflight-pure.php` incorpora tres casos nous d'identitat: identificador de factura discordant, ID documental discordant i UUID documental malformat. Aquests casos ara s'executarien dins un bloc que **retira físicament el PDF de la fixture**; un accés prematur al fitxer produiria 503, en comptes del 409 exigit, i faria fallar la prova. Els tres casos se sumen als tres controls anticipats del dossier 09: factura DRAFT, destinatari espuri i hash invàlid. Les sis regressions estan **escrites, però no executades amb PHP natiu**.

La suite estructural `uc049-invoice-mail-boundary-no-db.cjs` també comprova que els guards apareixen abans de `readVerified()` i que les regressions estan definides.

## Evidència actual per SHA

- `main` de referència: `175bb506144a2b13223f310a83e5a79e8eb4536f`.
- Codi de l'inspector: blob Git `44fc94998febdf06d579e72961e46bbd1f06a280` (commit `0f814a00`).
- Runner PHP després de corregir la col·locació dels casos amb el PDF retirat: blob `3961d42c5851f2bdbc45803d5d2dafc79adbac20`.
- Contracte estàtic: blob `ea41a2db4c7b279ab3d4af011399b0d0fd7617e5`.
- **EXECUTAT amb font CJS exacta en V8 i shims de lectura in-memory:** `24 + 20 + 21 = 65 PASS / 0 FAIL`, amb les tres suites existents. No és una execució Node nativa ni PHP.
- Evidència versionada: [identity early gate V8](../../05-proves-i-evidencies/UC-049/2026-10-24-identity-early-gate-v8.json).
- DDL `fiscal_document_access` revisat en `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql`: `ACTION` i `RESULT` són `VARCHAR(30)`; cap migració nova necessària per als noms `PREVIEW`, `REQUESTED`, `ALLOWED`, `DENIED` o `FAILED`. **No s'ha executat SQL sobre BD.**

## Dependències i NO-GO que no es tanquen amb aquest canvi

- El compositor compartit del GRUP pot recollir un `UUID_FACTURA` indegut al tram d'adjunts; propietari #1017.
- PACK pot preparar PDF fiscal per un correu comercial sense prova de dret fiscal; propietari #976.
- El productor d'enviament fiscal, l'autorització efectiva del destinatari, les plantilles i l'ordre a outbox segueixen sense un contracte executable aprovat a la #1188. El transport, retry i reconciliació són propietat de UC-058 (#969/#1020).
- Manifest PAY compartit encara pendent d'incorporar les rutes runtime UC-049.
- **PENDENT DE PROVES:** PHP/Node natiu en checkout, HMAC/ACL/TTL-replay, MySQL/auditoria, document PDF amb QR real, modal/Secretaria, SMTP de QA, hosting i GitHub Actions amb passos efectius.

No s'ha fet merge, deploy, FTP, DDL, activació de `SIF_UC049_PREVIEW_ENABLED`, enviament real ni correus externs. **UC-049 continua PARCIAL / NO-GO d'enviament.**
