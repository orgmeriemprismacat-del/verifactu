# Validació pendent — worker PDF / filtres documentals

## Problema observat al codi
`DocumentJobRepository::ensurePending` admet PDF, XML i QR, però l'únic `run-document-worker.php` revisat construeix `VerifactuFiscalPdfRenderer`, que només accepta PDF. El worker abans podia reclamar un XML/QR i fer-lo fallar/reintentar sense cap renderitzador compatible.

## Correcció a la branca
- `DocumentJobRepository::claimNext` admet filtre opcional per `DOCUMENT_TYPE` (NULL: funcionament anterior).
- `FiscalDocumentJobProcessor` passa el filtre al repositori.
- `run-document-worker.php` especifica `documentTypeFilter: 'PDF'`, de manera que no reclama XML/QR.

## Abans de fusionar
- Test MySQL aïllat `sif_test`: inserir treballs PDF/QR/XML de prova i validar que el worker PDF reclama únicament PDF; els altres mantenen estat i comptador d'intents.
- Test d'idempotència i de reintents PDF; comprovar `document_job`, `factura_documents`, ruta, hash i descàrrega signada.
- Comprovar sintaxi PHP i proves existents del processador. No executar la suite destructiva sobre `sif_dev`, `sif_pre` ni `factures`.

## Rutes: no migrar sense inventari
El `storageKey()` existent utilitza `factures/<uuid>/pdf/...` dins de `private/documents`. A l'FTP també existeixen `invoices/` i `rectifications/`. La presència d'aquestes carpetes no prova que continguin documents vàlids. **No canviar automàticament rutes ja registrades**: primer inventariar claus de `document_job.STORAGE_KEY`, `factura_documents.STORAGE_REF/PATH_FITXER` i fitxers existents; després decidir si unifiquem per tipus documental o per tipus de factura, amb retrocompatibilitat. No moure ni esborrar documents fiscals.

## Limitacions
Canvi preparat al repositori, però aquesta anotació no és evidència de tests executats ni autorització de desplegament. L'evidència PASS del 10/10/2026 només cobreix el gate sintètic PDF/QR/custòdia.
