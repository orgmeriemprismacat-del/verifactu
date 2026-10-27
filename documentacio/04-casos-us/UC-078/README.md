# UC-078 · PDF fiscal amb QR, custòdia privada i recuperació

> **CONTINUACIÓ VIGENT · 27/10/2026 (NOMÉS EN BRANCA):** [Dossier 18 — guard d'àlies UUID i scopes malformats](18-hardening-scopes-uuid-2026-10-27.md) i [evidència PHP](../../05-proves-i-evidencies/UC-078/2026-10-27-invoice-scope-alias-guard.json). S'ha reproduït un bypass de precedència a `ResolvedDocumentAuthorizationPolicy`: un `MINIMAL` explícit amb UUID en majúscules podia quedar ignorat davant el `FULL` global. **10/18 PASS, 8 FAIL esperats abans del fix**; política nova `e621acd99ff446c56468b4180df55cc8ecbebcd7` i test nou `cb07fed83d2b3a84746760d05508605476e2dbb1`: **18/18 PASS**. Reexecutades també les tres suites prèvies (**16 + 20 + 15 PASS**): **TOTAL 69/69 PASS purs i 6/6 lint PHP 8.4.24**. Els 51/51 del dossier 17 són el **tall anterior, SUPERAT PER aquest increment quant a política/QA**, i no es tornen a comptar a part. La PR [#1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) segueix DRAFT/NO MERGE. [#1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363) és propietària de l'auditoria/anti-replay i [#1288](https://github.com/orgmeriemprismacat-del/verifactu/pull/1288) de la QA composta; sense duplicacions. No acredita HTTP/hosting, no activar flags, cap FTP/DDL/SMTP/AEAT/crash #696.


> **ESTAT VIGENT DE LA CONTINUACIÓ (27/10/2026, NOMÉS BRANCA):** [Dossier 17 — implementació, SHA, propietats i 51/51 tests](17-continuacio-implementacio-i-reconciliacio-uc080-2026-10-27.md). La [PR #1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362), OPEN/DRAFT, incorpora ara **dos guards independents a `ResolvedDocumentAuthorizationPolicy`**: el destinatari només pot descarregar `TIPUS=PDF` amb QR incorporat (DEC-UC078-FORMATS), i `document.UUID_FACTURA` ha de coincidir amb la factura autoritzada. **Reproduccions originals de 4+9 negatives esperades**, després **16/16 PDF-only + 20/20 coherència UUID + 15/15 regressió canònica, 5/5 lint** en PHP 8.4.24 local sense BD. [Evidència exacta actual](../../05-proves-i-evidencies/UC-078/2026-10-27-document-invoice-binding-no-db.json). No equival a un E2E de servidor ni certifica una explotació HTTP.

> **COORDINACIÓ SENSE DUPLICACIONS:** la [PR UC-080 #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363) ha retirat el seu control de format del servei i és propietària només de la **durabilitat de l'auditoria `fiscal_document_access`, l'autocommit de la descàrrega i l'anti-replay HMAC**. La [PR UC-078 #1288](https://github.com/orgmeriemprismacat-del/verifactu/pull/1288) continua propietària de la QA composta i no és a main. El [dossier 16](16-auditoria-consolidacio-2026-10-27.md) és la traça històrica dels talls intermedis, **SUPERADA PER dossier 17 quant a la propietat i SHA del canvi**, no quant als fets històrics. Main, FTP, DDL, flags, SMTP i AEAT intactes; el crash físic #696 està ajornat. No declarar la UC acabada.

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
