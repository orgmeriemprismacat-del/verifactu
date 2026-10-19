# UC-078 · PDF fiscal amb QR, custòdia privada i recuperació

> **ESTAT POSTMERGE 18/10/2026 (VIGENT):** PDF amb QR i custòdia immutable **integrats a `main` per [#1170](https://github.com/orgmeriemprismacat-del/verifactu/pull/1170)**, commit `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`; **lectura privada, metadades/job i descàrrega HMAC també integrades a `main` per [#1177](https://github.com/orgmeriemprismacat-del/verifactu/pull/1177)**, commit `1a584036647f73aec9477973264df85e5ef63125`. La fotografia «#876/#921/#923 només en candidata» queda **SUPERADA PER #1177** quant a codi, no quant a verificació. [Dossier 13 i 31 controls estàtics](13-integracio-descarrega-segura-2026-10-18.md). **NO EXECUTAT / AJORNAT**: PHP/MySQL conjunt, HMAC/ACL i fitxers de hosting, QR òptic del PDF final, crash #696; NO-GO de desplegament/activació. IDOtro OFF, set HTTP 503 d'UC069, sense XML/PNG independent per destinatari.

## Contracte aprovat i arquitectura

- [DEC-UC078-FORMATS-2026-10-16-01](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md): la responsable ha escollit **PDF amb QR fiscal integrat** com a lliurament al destinatari; l'XML continua reservat a AEAT. Ni PNG QR independent ni Facturae/XML descarregable aprovats en aquest abast.
- [13 · Lectura privada, metadades i descàrrega signada](13-integracio-descarrega-segura-2026-10-18.md) — **integrat a main per #1177**, SHA i 31 controls estàtics; verificació d'entorn ajornada.
- [12 · Promoció selectiva dels sis fitxers executables del PDF/QR](12-integracio-selectiva-sif-main-2026-10-18.md): **fotografia històrica de la promoció #1170, ara integrada a main**; SHAs exactes, entrada→worker→renderer→custòdia→READY→descàrrega, errors, reintents i dependències.
- [Dossier i proves completes a la branca propietària #928](https://github.com/orgmeriemprismacat-del/verifactu/tree/audit/uc078-private-custody-boundary-20261015/documentacio/04-casos-us/UC-078): conservar l'històric 01–11, evidències locals i revisions com a testimonis datats; els seus PASS previs **no** són una execució del nou HEAD.
- [Nucli fiscal UC-087 ja a main](../UC-087/README.md): NIF/IDOtro d'emissió, dades congelades i XML fiscal; IDOtro roman OFF per nova emissió.

## Estat per dependència

| Component | Estat |
| --- | --- |
| `VerifactuFiscalPdfRenderer` / validació NIF-IDOtro contra ALTA congelada | **Integrat a main per #1170**, IDOtro OFF |
| `PrivateDocumentWriter`, worker, recuperació d'EOF PDF i lock del backfill | **Integrats a main per #1170**, proves d'entorn ajornades |
| Autorització `InvoiceDocumentAccessService` READY/ARCHIVED | **Ja a main per #1170**; lectura privada reforçada només en candidata actual |
| `PrivateDocumentStore` i symlink intern | **Integrat a main per #1177**, provenance #876 |
| `DocumentRepository` / `DocumentJobRepository` | **Integrats a main per #1177**, provenance #921 |
| `DocumentDownloadId` i ruta HMAC | **Integrats a main per #1177**, manifest 964 SIF, provenance #923 |
| Tests exactes, QR òptic PDF final i E2E | Runners preparats; **proves conjuntes/entorns ajornats** |
| Fiscalitat internacional, N receptors, tipus 07 | **PENDENT VALIDACIÓ FISCAL; IDOtro OFF** |

**No reobrir `original/`, `codi-drive/` ni inventar un nou reader/writer.** La custòdia immutabilitza els bytes/hash; un error de document no emet una altra factura. **NO-GO d'operació/activació** fins que les dependències reals i les proves/postpujada es resolguin, sense FTP, SQL, DDL, secrets, flags ni desplegament.
