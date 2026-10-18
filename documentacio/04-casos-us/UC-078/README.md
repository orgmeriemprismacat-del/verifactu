# UC-078 · PDF fiscal amb QR, custòdia privada i recuperació

> **ESTAT 18/10/2026:** el **PDF/QR i custòdia** de [#928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928) tenen la implementació pròpia preparada en `integration/uc087-uc078-pdf-custody-main-20261018`. És **branca, NO main**, i les proves completes/entorn són **NO EXECUTADES / AJORNADES**. El PDF fiscal existent de main no és prova de PDF final verificat, descàrrega autoritzada, factura XML independent, ni un GO d'activació.

## Contracte aprovat i arquitectura

- [DEC-UC078-FORMATS-2026-10-16-01](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md): la responsable ha escollit **PDF amb QR fiscal integrat** com a lliurament al destinatari; l'XML continua reservat a AEAT. Ni PNG QR independent ni Facturae/XML descarregable aprovats en aquest abast.
- [12 · Promoció selectiva dels sis fitxers executables del PDF/QR](12-integracio-selectiva-sif-main-2026-10-18.md): **referència de codi per a la nova branca**; SHAs exactes, entrada→worker→renderer→custòdia→READY→descàrrega, errors, reintents i dependències.
- [Dossier i proves completes a la branca propietària #928](https://github.com/orgmeriemprismacat-del/verifactu/tree/audit/uc078-private-custody-boundary-20261015/documentacio/04-casos-us/UC-078): conservar l'històric 01–11, evidències locals i revisions com a testimonis datats; els seus PASS previs **no** són una execució del nou HEAD.
- [Nucli fiscal UC-087 ja a main](../UC-087/README.md): NIF/IDOtro d'emissió, dades congelades i XML fiscal; IDOtro roman OFF per nova emissió.

## Estat per dependència

| Component | Estat |
| --- | --- |
| `VerifactuFiscalPdfRenderer` / validació NIF-IDOtro contra ALTA congelada | **Promogut en candidata** des de #928; no main |
| `PrivateDocumentWriter`, worker, recuperació d'EOF PDF i lock del backfill | **Promoguts en candidata** des de #928; no main |
| Autorització `InvoiceDocumentAccessService` READY/ARCHIVED | **Promoguda en candidata**, però resta acoblar lectura privada segura |
| `PrivateDocumentStore` i symlink intern | **#876 OPEN/DRAFT**, no assumir merged |
| `DocumentRepository` / `DocumentJobRepository` | **#921 OPEN/DRAFT**, metadades i errors pendents |
| `DocumentDownloadId` i ruta HMAC | **#923 OPEN/DRAFT**; la classe de parser i manifest de publicació només en branca |
| Tests exactes, QR òptic PDF final i E2E | Runners preparats; **proves conjuntes/entorns ajornats** |
| Fiscalitat internacional, N receptors, tipus 07 | **PENDENT VALIDACIÓ FISCAL; IDOtro OFF** |

**No reobrir `original/`, `codi-drive/` ni inventar un nou reader/writer.** La custòdia immutabilitza els bytes/hash; un error de document no emet una altra factura. **NO-GO d'operació/activació** fins que les dependències reals i les proves/postpujada es resolguin, sense FTP, SQL, DDL, secrets, flags ni desplegament.
