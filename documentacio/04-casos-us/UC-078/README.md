## 18/10/2026 — Composició de descàrrega PDF amb lector privat

**SUPERADA PER aquest tall** la fotografia inferior que deia que els sis PHP de PDF/QR de #928 eren només en una branca. La **PR #1170 és MERGED** i els sis fitxers de runtime del generador/worker/custòdia pròpia ja són a `main`. Això no prova el funcionament al hosting ni la lectura òptica del QR.

[Dossier 13: candidata conjunta de lectura, metadades, cua i descàrrega](13-integracio-custodia-descarga-2026-10-18.md) · [Evidència de 34 comprovacions estàtiques i límits](../../05-proves-i-evidencies/UC-078/2026-10-18-candidata-conjunta-custodia-descarga.json). La composició de #876/#921/#923 és en la branca `integration/uc087-uc078-document-download-secure-20261018`, amb blobs de codi propietari reutilitzats, encara **no integrats a main**. La prova conjunta PHP/entorn continua pendent.


# UC-078 · PDF fiscal amb QR, custòdia privada i recuperació

> **ESTAT CANÒNIC 18/10/2026:** el **PDF amb QR i la custòdia del destinatari SÓN A MAIN per [#1170](https://github.com/orgmeriemprismacat-del/verifactu/pull/1170)**, merge `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`. La fotografia antiga «només branca #928» queda **SUPERADA PER #1170** quant al codi integrat, **NO** quant a proves/hosting. La lectura segura de bytes, metadades i descàrrega signada dels propietaris #876/#921/#923 està ara **PROMOGUDA EN LA CANDIDATA** `integration/uc087-uc078-document-download-secure-20261018` (pendent de merge). [Dossier 13, 27 controls estàtics i prova PHP pura executada 26/26](13-integracio-segura-lectura-metadata-download-2026-10-18.md). **Proves completes/entorns NO EXECUTATS / AJORNATS.** Ni XML del destinatari ni PNG QR independent aprovats; IDOtro OFF i UC078/087 NO-GO d'operació/activació.

## Contracte aprovat i arquitectura

- [DEC-UC078-FORMATS-2026-10-16-01](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md): la responsable ha escollit **PDF amb QR fiscal integrat** com a lliurament al destinatari; l'XML continua reservat a AEAT. Ni PNG QR independent ni Facturae/XML descarregable aprovats en aquest abast.
- [12 · Promoció selectiva dels sis fitxers executables del PDF/QR](12-integracio-selectiva-sif-main-2026-10-18.md): **referència de codi per a la nova branca**; SHAs exactes, entrada→worker→renderer→custòdia→READY→descàrrega, errors, reintents i dependències.
- [13 · Descàrrega segura, metadades i symlinks de #876/#921/#923](13-integracio-segura-lectura-metadata-download-2026-10-18.md) — candidata acotada sobre #1170, manifests i regressions originàries.
- [Dossier i proves completes a la branca propietària #928](https://github.com/orgmeriemprismacat-del/verifactu/tree/audit/uc078-private-custody-boundary-20261015/documentacio/04-casos-us/UC-078): conservar l'històric 01–11, evidències locals i revisions com a testimonis datats; els seus PASS previs **no** són una execució del nou HEAD.
- [Nucli fiscal UC-087 ja a main](../UC-087/README.md): NIF/IDOtro d'emissió, dades congelades i XML fiscal; IDOtro roman OFF per nova emissió.

## Estat per dependència

| Component | Estat |
| --- | --- |
| `VerifactuFiscalPdfRenderer` / validació NIF-IDOtro contra ALTA congelada | **Main per #1170**; verificació PDF real i òptica QR postpujada |
| `PrivateDocumentWriter`, worker, recuperació d'EOF PDF i lock del backfill | **Main per #1170**; cap recuperació `--apply` autoritzada |
| Autorització `InvoiceDocumentAccessService` READY/ARCHIVED | **Main per #1170**; lectura de bytes endureix candidat de #876 |
| `PrivateDocumentStore` i symlinks interns | **Candidat de promoció exacta #876**; encara NO main fins al merge |
| `DocumentRepository` / `DocumentJobRepository` | **Candidat de promoció exacta #921**; encara NO main fins al merge |
| `DocumentDownloadId` i ruta HMAC | **Candidat de promoció exacta #923**, manifest additiu sobre #1166, encara NO main |
| Tests de descàrrega segura i E2E | **26/26 PHP pur PASS** sobre blobs exactes amb autoload mínim; els runners de propietaris són presents però la suite completa/QR òptic i els entorns continuen **AJORNATS** |
| Fiscalitat internacional, N receptors, tipus 07 | **PENDENT VALIDACIÓ FISCAL; IDOtro OFF** |

**No reobrir `original/`, `codi-drive/` ni inventar un nou reader/writer.** La custòdia immutabilitza els bytes/hash; un error de document no emet una altra factura. **NO-GO d'operació/activació** fins que les dependències reals i les proves/postpujada es resolguin, sense FTP, SQL, DDL, secrets, flags ni desplegament.
