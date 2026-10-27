# UC-049 · Auditoria de dades malformades i identitat HMAC UTF-8 (24/10/2026)

> **IMPLEMENTAT EN BRANCA / PROVES ESTRUCTURALS, NO MERGED, NO-GO DE SEND/PREVIEW.** Complementa els dossiers 07–11. No es modifiquen ni el registre fiscal ni les polítiques del motor SMTP compartit.

## Error 1: conversions de tipus fora de la frontera d'auditoria

**Abans:** `Uc049PreviewAuditService::inspect()` feia `(string) $document['HASH_FITXER']` abans de registrar l'esdeveniment `REQUESTED`. Si la BD retornava un tipus inesperat (array/object), el PHP podia generar un warning i l'error podia quedar fora del tram `REQUESTED` → `FAILED` auditable.

**Després:** la lectura del hash accepta només `string` i usa un sentinel buit per a metadades malformades. L'esdeveniment `PREVIEW/REQUESTED` es desa abans de detectar el hash invàlid, que genera `409 DOCUMENT_CONFLICT` i l'esdeveniment terminal `FAILED` sense obrir el PDF. El mateix servei exigeix que `review.invoice_uuid` i `review.document_sha256` siguin strings abans de normalitzar-los. Qualsevol resposta errònia conserva `send_allowed=false` i una auditoria `FAILED`, no `ALLOWED`.

**Regressions PHP escrites:** hash de BD array, `invoice_uuid` de preview array, `document_sha256` array, `status` array i autorització array. Handler temporal transforma warnings en `ErrorException`; el `finally` recupera el handler. **No executades nativament.**

## Error 2: preflight pur amb metadades de tipus invàlid

`Uc049InvoiceEmailPreflight::inspect()` ara comprova el tipus dels identificadors, estat de factura, tipus/estat documental i SHA abans de manipular-ne el contingut. Les relacions que contenen arrays en UUID/source/visibilitat, o files no-array, es marquen `COMPLEX_REVIEW_REQUIRED` (mai elegibilitat d'enviament).

**Regressions PHP escrites:** 5 casos de camps documentals/fiscals malformats que han de donar `409` i 4 casos de relació malformada que han de deixar el resultat en revisió. El runner prova amb handler estricte contra warnings. No crea cap enviament.

## Error 3: identitat signada UTF-8 no acceptada

`InternalApiAuthenticator` de `main` accepta actor intern signat UTF-8 fins a 120 caràcters, però `Uc049InvoiceEmailPreflight::assertInternalFullReader()` utilitzava un regex ASCII de 120 caràcters. Un operador intern legítim amb accents podia rebre `403` després d'autenticar-se correctament.

El preflight ara:
- verifica UTF-8 vàlid i longitud d'1 a 120 caràcters Unicode;
- rebutja controls, caràcters de format i delimitadors `<`/`>` per protegir l'auditoria;
- preserva la comprovació `INTERNAL_ROLE`, `FULL` i rol signat coherent amb el resolver.

**Regressions PHP escrites:** actor amb accents permès; NUL, zero-width, delimitador HTML, longitud excessiva i UTF-8 invàlid denegats amb `403`. El test anterior d'injecció de salt de línia també es preserva. No amplia cap rol ni permís fiscal.

## Evidència i límits

Les tres suites estructurals CJS, reproduïdes amb les seves fonts Git exactes en V8 i adaptadors `fs/path` de només lectura, sumen **28 + 20 + 23 = 71 PASS / 0 FAIL**. Evidència [JSON amb SHA](../../05-proves-i-evidencies/UC-049/2026-10-24-audit-utf8-type-contract-v8.json).

**NO EXECUTAT:** runners PHP i Node natius dins un checkout complet, MySQL 8, HMAC HTTP de host, auditoria real, PDF/QR final, SMTP, navegadors, GitHub Actions efectiva, FTP o desplegament. No sumar evidències històriques de SHA diferents com si fossin proves d'aquest HEAD.

## Fronteres de desenvolupament pendents

- La previsualització tècnica no prova que la persona titular de `BILLING_EMAIL` estigui autoritzada a rebre l'adjunt; l'ordre d'enviament de UC-049 segueix sense implementar.
- La frontera de PDFs PACK (#976) i GRUP (#1017) és propietat dels seus compositors i workers. No s'ha corregit aquí amb un compositor paral·lel.
- El transport, reintents, evidència SMTP i reconciliació continuen dins UC-058 (#969/#1020). Tampoc s'ha modificat el manifest PAY compartit.
- `SIF_UC049_PREVIEW_ENABLED` segueix OFF; PRE/PROD prohibeixen PREVIEW i no existeix enviament SMTP des d'aquesta API.

**Cap merge, flags, DDL, enviament, deploy o FTP.**
