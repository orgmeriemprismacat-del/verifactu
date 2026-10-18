# UC-078 · Candidata conjunta PDF/QR, custòdia, cua i descàrrega (18/10/2026)

**Abast:** integració de codi, no activació. **Main contrastat:** `ad46034fa540eb50013149d2db46b833623e7eac`. **Candidata:** `integration/uc087-uc078-document-download-secure-20261018`. Les quatre PR propietàries continuen com a fonts de traçabilitat i no s'han fusionat a `main` per aquesta actuació. Revalidar SHAs abans d'una fusió posterior.

## Fet important: la generació PDF/QR pròpia ja era a main

La [PR #1170](https://github.com/orgmeriemprismacat-del/verifactu/pull/1170) està **MERGED**; el main revisat ja conté byte-idèntics de #928 el worker PDF, `PrivateDocumentWriter`, `VerifactuFiscalPdfRenderer`, `FiscalDocumentJobProcessor`, `InvoicePdfJobRecoveryService` i `InvoiceDocumentAccessService`, a més de les suites UC078/087 i la decisió aprovada `DEC-UC078-FORMATS-2026-10-16-01`.

**SUPERADA PER aquest estat real de main** qualsevol afirmació antiga segons la qual aquests sis PHP seguien exclusivament a la branca #928. Que el codi PDF estigui integrat **no** acredita QR òptic final, descàrrega en entorn ni desplegament.

## Codi realment pendent compost sobre main

| Origen | Fitxer/contracte i blob promogut a la candidata |
| --- | --- |
| [#876](https://github.com/orgmeriemprismacat-del/verifactu/pull/876) | `PrivateDocumentStore.php` `b07c8d0b7fc45966d037a384d6ce37fbcb5f462d`: rebuig de symlinks interns/ancestres i lectura amb hash verificat; el blob previ acceptava àlies interns |
| [#921](https://github.com/orgmeriemprismacat-del/verifactu/pull/921) | `DocumentRepository.php` `adfc5aeb00cdbf411e92d5a3b4acccd6dad95928`, `DocumentJobRepository.php` `315c94c9b6dca04d276b0fba1eebb4ef790d7052`: documents no buits, guards PDO, IDs vàlids i idempotència de cua |
| [#923](https://github.com/orgmeriemprismacat-del/verifactu/pull/923) | `DocumentDownloadId.php` `cf176e66eaf32766dbe02c658b9734b73e9cdc2e` i `public/api/documents/download.php` `ac730efb4cac8f143ec8941ea09102f7fb6816a6`: ID estricte, HMAC abans de processar, abast FULL |
| Manifest PAY | `sif/config/pay-domain-deployment.json` `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`: respecte al main del tall, 963 → 964 entrades, **només** `src/Service/DocumentDownloadId.php` afegit, 0 entrades perdudes |

No s'ha creat cap segon `PrivateDocumentStore`, parser HTTP ni servei de facturació. Les operacions de font conservades a #876/#921/#923 continuen sota les seves propietats i resten obertes en DRAFT.

## Recorregut resultant i errors

1. `InvoiceService::withPdfJob` encola PDF dins de la transacció fiscal; la cua idempotent és transaccional, sense emissió nova en fallada del worker.
2. El worker filtra `DOCUMENT_TYPE='PDF'`, comprova el root privat fora del DocumentRoot **abans de SQL**, recupera ALTA congelat i genera PDF amb QR i identificació fiscal del destinatari concordant amb AEAT.
3. `PrivateDocumentWriter` publica immutable amb hard link, rellegeix hash/mida i reutilitza només bytes idèntics; PDF parcial/revisió EOF falsa o path amb symlink falla tancat.
4. `DocumentRepository` només marca READY de forma coherent i no accepta bytes buits; `DocumentJobRepository` preserva identitat de jobs, intents, reintents i `COMPLETED`.
5. El punt HTTP aplica autenticació signada/replay, `DocumentDownloadId::fromJson` i scope FULL; `InvoiceDocumentAccessService` no exposa `CREATED` (només READY/ARCHIVED), `PrivateDocumentStore` exigeix custòdia privada i SHA; l'accés queda auditat.
6. La notificació per correu és un consumidor separat de PDF READY: no s'introdueix SMTP a la generació documental.
7. XML destinatari i PNG QR separat **no formen part de l'abast aprovat**; XML de registres fiscals és per AEAT.

Els errors d'arrel, symlink, hash, bytes buits, ID no canònic, abast insuficient, document no READY, pèrdua de lease o PDF corrupte s'han de rebutjar, no reparar mutablement ni tornar a emetre la factura.

## Proves i evidència del HEAD compost

[Evidència exacta de fonts i límits](../../05-proves-i-evidencies/UC-078/2026-10-18-candidata-conjunta-custodia-descarga.json):

- **EXECUTAT: 34/34 PASS estàtics** contra els blobs exactes i l'arbre Git de la candidata. Comprova els onze paths de runtime en el manifest, root privat, symlinks, hash, metadades, idempotència, HMAC abans de l'ID, FULL/READY, `%%EOF` terminal, PDF-only, ALTA immutable i filtres del backfill.
- **VALIDAT sintàcticament:** Node `--check` del runner nou `uc078-composed-runtime-preflight.test.cjs@d3d23d821e6d323a92cc0eeca98a31eae8732d7c`; parse YAML del workflow `.github/workflows/uc078-composed-offline.yml@5249ac1cc42ab7e34b8cb5f34f9a7cccb0ac3c13` (2 jobs).
- **CONFIGURAT, NO EXECUTAT encara sobre HEAD conjunt:** preflight Node real sobre checkout complet i 14 runners PHP sense BD dels quatre fronts, en workflow de només lectura i fixtures sintètiques. Els PASS locals previs de #876/#921/#923/#928 provenen de commits diferents i no són una passada integrada.
- **NO EXECUTAT / ajornat:** MySQL8 real i concurrència, HTTP HMAC/ACL/revocació en servidor, PDF real i lectura **òptica independent** del QR final/mida, rutes del hosting, SMTP/AEAT, paquet FTP efectiu i crash #696 (ajornament explícit).
- Els checks GitHub Actions que fallen sense passos no acrediten ni PASS ni FAIL funcional de PHP. No insistir en reintents com a substitut de la prova real.

## Governança, estat i pas següent

Aquest és un lot de **composició selectiva** sobre main, amb codi funcional reutilitzat dels fronts propietaris; no una cinquena implementació rival. [#1084](https://github.com/orgmeriemprismacat-del/verifactu/pull/1084) és una candidata UC-055 més antiga sobre una base divergent i no s'ha fusionat ni copiat en bloc. Abans de qualsevol merge: refrescar main i SHAs, comprovar diffs de PAY i totes les PR, efectuar la prova integrada segura, i després separar les proves d'entorn ajornades amb acta pròpia.

**DOCUMENTAT:** sí, a la branca. **IMPLEMENTAT:** codi candidat integrat en una sola branca, no a main en conjunt. **PROVAT:** 34 comprovacions estàtiques; no s'ha executat el paquet de PHP conjunt. **VERIFICAT en hosting:** no. **DESPLEGAT:** no. **UC-078 global:** NO-GO fins a integrar i verificar les dependències.

**No merge, deploy, FTP, migracions, modificació de BDs, flags, secrets, correus ni crides AEAT.**
