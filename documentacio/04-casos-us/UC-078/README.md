# UC-078 · PDF fiscal amb QR, custòdia privada i recuperació

> **ESTAT CANÒNIC 18/10/2026:** el **PDF amb QR i custòdia immutable** de #928 estan **INTEGRATS A `main` per [#1170](https://github.com/orgmeriemprismacat-del/verifactu/pull/1170)** (merge `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`), i l'autorització documental `InvoiceDocumentAccessService` exigeix estat `READY|ARCHIVED`. La fotografia «#928 només en branca» queda **SUPERADA PER #1170**. Les dependències de lectura segura #876, metadades/job #921 i parser/descàrrega HMAC #923 són **CODI PROMOGUT A CANDIDATA** `integration/uc087-uc078-secure-download-20261018`, **encara NO `main`**. [Dossier de consolidació 13](13-integracio-descarrega-segura-2026-10-18.md). **31/31 invariants estàtics PASS**, però proves natives combinades i entorn **NO EXECUTATS / AJORNATS**; no és un GO d'activació, PDF final verificat ni autorització d'XML destinatari.

## Contracte aprovat i arquitectura

- [DEC-UC078-FORMATS-2026-10-16-01](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md): la responsable ha escollit **PDF amb QR fiscal integrat** com a lliurament al destinatari; l'XML continua reservat a AEAT. Ni PNG QR independent ni Facturae/XML descarregable aprovats en aquest abast.
- [13 · Lectura privada, metadades i descàrrega signada](13-integracio-descarrega-segura-2026-10-18.md) — **candidata actual** per #876/#921/#923, amb SHA i 31 controls estàtics; verificació d'entorn ajornada.
- [12 · Promoció selectiva dels sis fitxers executables del PDF/QR](12-integracio-selectiva-sif-main-2026-10-18.md): **fotografia històrica de la promoció #1170, ara integrada a main**; SHAs exactes, entrada→worker→renderer→custòdia→READY→descàrrega, errors, reintents i dependències.
- [Dossier i proves completes a la branca propietària #928](https://github.com/orgmeriemprismacat-del/verifactu/tree/audit/uc078-private-custody-boundary-20261015/documentacio/04-casos-us/UC-078): conservar l'històric 01–11, evidències locals i revisions com a testimonis datats; els seus PASS previs **no** són una execució del nou HEAD.
- [Nucli fiscal UC-087 ja a main](../UC-087/README.md): NIF/IDOtro d'emissió, dades congelades i XML fiscal; IDOtro roman OFF per nova emissió.

## Estat per dependència

| Component | Estat |
| --- | --- |
| `VerifactuFiscalPdfRenderer` / validació NIF-IDOtro contra ALTA congelada | **Integrat a main per #1170**, IDOtro OFF |
| `PrivateDocumentWriter`, worker, recuperació d'EOF PDF i lock del backfill | **Integrats a main per #1170**, proves d'entorn ajornades |
| Autorització `InvoiceDocumentAccessService` READY/ARCHIVED | **Ja a main per #1170**; lectura privada reforçada només en candidata actual |
| `PrivateDocumentStore` i symlink intern | **Integrat selectivament en branca candidata des de #876**, no main |
| `DocumentRepository` / `DocumentJobRepository` | **Integrats selectivament en branca candidata des de #921**, no main |
| `DocumentDownloadId` i ruta HMAC | **Integrats selectivament en branca candidata des de #923**, manifest 964 SIF, no main |
| Tests exactes, QR òptic PDF final i E2E | Runners preparats; **proves conjuntes/entorns ajornats** |
| Fiscalitat internacional, N receptors, tipus 07 | **PENDENT VALIDACIÓ FISCAL; IDOtro OFF** |

**No reobrir `original/`, `codi-drive/` ni inventar un nou reader/writer.** La custòdia immutabilitza els bytes/hash; un error de document no emet una altra factura. **NO-GO d'operació/activació** fins que les dependències reals i les proves/postpujada es resolguin, sense FTP, SQL, DDL, secrets, flags ni desplegament.
