# UC-078 · PDF fiscal amb QR, custòdia privada i recuperació

> **AUDITORIA NOVA I CORRECCIÓ ACOTADA · 27/10/2026 · NOMÉS EN BRANCA:** [Dossier 16 — recorregut, SHA, errors, comparativa codi-drive/original, conflictes i pendents](16-auditoria-consolidacio-2026-10-27.md). Sobre `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb` s'ha reproduït un defecte de tipus documental: la política `ResolvedDocumentAuthorizationPolicy` permetia XML/QR/BIN/no tipus amb scope FULL. La branca `audit/uc078-pdf-only-document-delivery-20261027` introdueix guard **PDF-only per destinatari** segons `DEC-UC078-FORMATS-2026-10-16-01`, prova pura nova (**16/16 PASS en runner nou i 15/15 PASS en runner existent** amb PHP 8.4.24, 4/4 lint), més trigger/gate al workflow. [Evidència local de la regressió](../../05-proves-i-evidencies/UC-078/2026-10-27-pdf-only-access-no-db.json). **NO és a main ni verificat al hosting fins a merge i proves expressos.** `#1288` continua OPEN/DRAFT com a front propietari de QA composta, no duplicat. Les proves locals posteriors d'UC-036 (MySQL/HTTP/QR òptic) es documenten al seu propi dossier i no es declaren reexecutades per aquesta auditoria; les mencions antigues a «no existeix prova local» queden **SUPERADES PER les evidències UC-036 de 27/10**, però continuen NO EXECUTATS entorn i crash #696 AJORNAT. No FTP, DDL, flags, SMTP, AEAT ni desplegament.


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
