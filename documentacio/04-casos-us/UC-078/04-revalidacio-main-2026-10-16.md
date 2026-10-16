# UC-078 · Revalidació independent de main, cobertura CI pura — 16/10/2026

> **Estat:** PARCIAL / NO-GO. Aquest document és una nova relectura del codi i dels refs, no una prova del hosting ni un reemplaçament dels dossiers 01–03. Les dades històriques de proves es conserven al dossier 03 i al seu JSON. **No s'ha autoritzat cap merge, FTP, BD, migració, flag o desplegament.**

## SHA i autoritat

- Repositori: `orgmeriemprismacat-del/verifactu`.
- `main` verificat: `d86dbe48e24dc3156296b071f99cc0354ad4f418` (16/10/2026).
- PR pròpia [#928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928): OPEN/DRAFT, base antiga i HEAD previ `707dba677d75cf4e948f6132f225fab05966f64f`; cap merge. Comparació `main...#928`: 25 commits ahead i 361 behind al moment d'aquest tall. Cal reconciliar abans d'integrar.
- `AGENTS.md`, `README.md`, `sif/README.md`, `documentacio/README.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, registre de decisions i les decisions DEC-DOC-PDF/RETRY/QR final llegides a main.
- DEC-UC078-FORMATS-2026-10-16-01 figura a #928, **no a main**; PDF amb QR integrat per al destinatari, XML dels registres AEAT per un transport separat. No prometre factura XML de destinatari o PNG QR independent.

## Recorregut de codi revalidat, sense E2E

`InvoiceService::withPdfJob` persisteix `document_job` PDF amb l'emissió SIF; `DocumentJobRepository` aplica idempotència i filtre PDF. `scripts/run-document-worker.php` construeix writer/renderer/processor i consumeix snapshot ALTA congelat via `InvoiceDocumentSnapshotRepository`. `VerifactuFiscalPdfRenderer` incorpora URL/QR fiscal. `PrivateDocumentWriter` publica per hard link sense reemplaçar bytes; `FiscalDocumentJobProcessor` registra `factura_documents` READY + `document_job` COMPLETED, o RETRY/ERROR i incidència. Recuperació de publicació anterior: llegir els mateixos bytes verificats; no re-render, no reemissió. Descàrrega: endpoint HMAC i autorització per objecte amb `InvoiceDocumentAccessService`/`PrivateDocumentStore`; no equival a permís de lectura indiscriminat. Notificacions al destinatari: consumidor separat; SMTP no provat aquí.

Les vies de fallada/recuperació s'han inspeccionat estàticament, no reproduït sobre SQL real. No s'ha fet `recover --apply` ni el crash #696, expressament ajornat.

## Procedència i fitxers (blob SHA de main → candidata #928)

| Element | Estat actual |
| --- | --- |
| `sif/src/Service/InvoiceService.php` (`c3fa418373b14752b1ad90b1e86c2776dfcd6127`), `DocumentJobRepository.php` (`316e291ae705fe41d8e3e7f832182ef836c2d052`), `FiscalDocumentJobProcessor.php` (`1f059a4f54b39eb20972697118bd25a3bc1f0a04`) | JA CONSOLIDATS a main per al recorregut revisat; preservats |
| `sif/scripts/run-document-worker.php`: `e9ca0e4c96c34e260fcd93ae628aae2b47030eb5` → `adfe7bc0c9a3c5ee45669ccd6a675ce41ec72b89` | ADAPTAT a #928: validació de l'arrel privada anterior a SQL; pendent d'integració |
| `sif/src/Service/PrivateDocumentWriter.php`: `a9f70c6dddeac8a7e0541936f9f83c9aabf2b6ff` → `7654b5a29e5efbae9559555bb369ed649c7b18ee` | ADAPTAT a #928: guard d'ancestres symlink pre/post-mkdir i límit HTTP opcional |
| `sif/src/Service/VerifactuFiscalPdfRenderer.php`: `62c65ba0240bb644b397237ebbda5ae774fcd814` → `b7ec032e40da15b39bf11528ec050f2221f79ac1` | ADAPTAT a #928: capçalera PDF + EOF mínim |
| `InvoiceDocumentSnapshotRepository.php`, `InvoiceDocumentAccessService.php`, `api/documents/download.php` | JA CONSOLIDATS a main com a infraestructura; l'HTTP real no acreditat |
| `PrivateDocumentStore.php` (`f0cd570e0626347bd39dd8085846a864b4ab24f9`), `DocumentRepository.php` (`c16b28fd85c56951eb2358056ba12d0fe7a6e446`), validació d'IDs de download | Correccions PENDENTS D'INTEGRACIÓ als fronts propietaris #876 / #921 / #923, sense tocar-ne fitxers |
| `codi-drive/intranet-actual/ajax/alumnes/descarregaFactura.php` (`0c3c1d923331409c909684e06d8864a3e57d03c5`) | SUBSTITUÏT per la via documental SIF per a factures noves; temporal legacy, no custòdia immutable |
| `original/intranet/ajax/alumnes/descarregaFactura.php` (`188667c390d1367d834efb913671e498e427d581`) | SUBSTITUÏT per a factura SIF nova; immutable, no restaurar |
| Fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-078.md` | PENDENT DE REVALIDAR en conjunt, no promocionada |
| `registre-decisions.md`: main `384772e83d6d31df6d1cf3aa6fd5d7869bb4df0f` vs. branca `c7d5ce2809ec8297e009c7c48e374b57d1b467e5` | PENDENT DE RECONCILIACIÓ: main té decisions posteriors d'altres fronts. No substituir en bloc |

## Proves i CI, sense barrejar evidències

- **PASS estàtic nou:** els tres blobs runtime de main difereixen dels tres blobs candidats exactament en els canvis de worker/writer/renderer descrits; les tres rutes de runtime ja consten al manifest PAY de main (`c1d4e4d2e8cdb4696edaf2f9117a37e2e5d70082`), sense afegir `PrivateDocumentRootGuard.php`. La font de #977 continua tancada sense merge, coberta selectivament per #928.
- **PASS de preparació del workflow nou:** YAML parsejat localment, 7 passos, `pull_request` per paths i `workflow_dispatch`, sense comandes SQL/migració/FTP/desplegament. `.github/workflows/uc078-pdf-custody.yml` fa lint PHP, verifica els tres paths allowlist i corre tres suites pures sense MySQL.
- **PASS històrics, NO reexecutats en aquest tall:** #928 registra 6/6 custòdia, 9/9 límit de worker i 7/7 mètodes renderer, amb controls negatius; #876 52/52; #921 14/14 + 15/15; #923 27/27. Veure dossier 03 i JSON de procedència.
- **CI anterior NO ACREDITADA:** al HEAD `707dba677d75cf4e948f6132f225fab05966f64f`, deu checks GitHub indiquen `failure`; `pay-domain` (116967924217) i `sif-tests` (116967923313) tenen `steps=[]`. No es pot atribuir un FAIL al PHP ni registrar PASS CI. No s'han executat les noves suites des d'aquest entorn d'auditoria.
- **NO EXECUTAT:** PHP d'una checkout completa local, MySQL i processador E2E, HTTP/HMAC/ACL, OCR/QR òptic del PDF final real, incidències i notificacions SMTP, AEAT, concurrència, entorn físic/FTP, migracions i crash #696.

## Condicions de consolidació sense duplicació

1. Reconciliar #928 amb el main avançat, especialment `registre-decisions.md` i decisions vigents, **sense perdre altres entrades ni reescriure l'històric**. Aquest document no fa rebase o merge.
2. Integrar sota autorització #928 + #876 + #921 + #923, preservant dependències, i obtenir CI sobre el HEAD final. #976/#967 editen el manifest compartit: no duplicar-lo; comprovar-lo després d'integrar.
3. A TEST aïllat: verificar SQL/rollback, leases, col·lisions de hard link, reintents/ERROR/incidència i consulta autoritzada. No executar suite destructiva contra dades operatives.
4. A DEV/PRE, quan s'autoritzi: provar `SIF_DOCUMENT_ROOT` físicament privat fora del DocumentRoot i aliases, ACL, motor PDF/QR, metadades/hash, PDF final amb QR llegible independent, variants rectificativa/multipàgina, accés per objecte i notificacions. **No executar crash #696** fins a les precondicions pactades.

**DOCUMENTAT:** aquest tall i dossiers anteriors a la PR. **IMPLEMENTAT:** core PDF a main; deltes a #928 i adjacents encara no fusionats. **PROVAT:** contractes històrics + workflow nou validat només estructuralment. **VERIFICAT OPERATIVAMENT:** no. **DESPLEGAT:** no. **GO:** no.
