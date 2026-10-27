# UC-078/17 — continuació de la implementació i coordinació amb UC-080

**Tall:** 27/10/2026. **Main revisat:** `85f5205795b3e4051810d6a3d2fc499ae1733cfb`. **Branca propietària UC-078:** `audit/uc078-pdf-only-document-delivery-20261027`, [PR #1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) OPEN/DRAFT, **NO MAIN**. El nom de la branca no n'és prova de completitud. **Cap merge, FTP, DDL, migració, flags, AEAT, SMTP ni desplegament** autoritzat. **No declarar la UC acabada.**

> **ESTAT VIGENT / SUPERADA PER AQUEST DOCUMENT:** el primer tall de [dossier 16](16-auditoria-consolidacio-2026-10-27.md) i les addendes intermèdies descriuen proves i repartiments de responsabilitat que han canviat durant la coordinació simultània amb UC-080. El repartiment definitiu del **HEAD revisat** és el d'aquest dossier: **#1362 és propietària del guard de formats PDF-only i de la coherència UUID factura/document dins de `ResolvedDocumentAuthorizationPolicy`; #1363 és propietària de la persistència d'auditoria fail-closed, transacció/autocommit i claim HMAC anti-replay**. Cap dels dos canvis està integrat al main de referència. Conservar els antecedents i els seus SHA com a històric, no com a PASS del HEAD actual.

## Decisions i traça de PR

- **DEC-UC078-FORMATS-2026-10-16-01 (ACORDADA):** document que pot descarregar el destinatari = **PDF fiscal amb QR incorporat**; l'XML dels registres AEAT continua separat; ni Facturae/XML de destinatari ni PNG QR independent estan aprovats. Cap activació nova d'IDOtro.
- **Integrat al main auditat:** #1170 PDF/QR + custòdia i recuperació; #1177 lectura privada, repositoris metadata/job, ID estricte i endpoint HMAC; #1178 addendes; #1289 disponibilitat `READY/ARCHIVED` i mai `CREATED`; #1360/#1361 consumidor i UI UC-036.
- **En branques sense merge:** #1362 guard de política; [#1363 UC-080](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363), HEAD de coordinació `531d31f6daa9b843d9e6bd9ad92eb3ba3305d473` (auditoria/anti-replay, ja **sense guard duplicat de format al servei**); [#1288 QA composta](https://github.com/orgmeriemprismacat-del/verifactu/pull/1288) HEAD `cf83a7342489aebb0f5b21fe64afca345a5ce0a9` (11 fitxers de prova propietaris; no promocionats aquí). La combinació dels HEAD encara **NO EXECUTADA** sobre checkout complet.
- **SUPERADA PER la composició actual:** l'intent intermedi de deixar PDF-only a #1363; posteriorment #1363 en va retirar el guard i es va acordar implícitament a les descripcions de PR el repartiment anterior. Dues implementacions de format al mateix circuit generaven motius d'auditoria divergents; per això **només queda la política de #1362**.

## Codi implementat a #1362

| Ruta | Blob de referència | Estat i funció |
| --- | --- | --- |
| `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php` | `main@6a98804ccda22444475253631369e042809510ea` → **branca `f5d9172e6ea0e3d789aee0f0f338f5c5c199592f`** | **ADAPTAT EN BRANCA**. `TIPUS` ha de ser cadena `PDF` sense espais, comparació case-insensitive; `document.UUID_FACTURA` i `factura.UUID_FACTURA` han de ser strings no buits i coincidents sense diferència de caixa; només llavors aplicar `invoice_scope FULL`. |
| `sif/tests/run-uc078-recipient-pdf-only-no-db.php` | `b4701fd322d44d8479d631f9d3a3121cb6d7601f` | **NOU EN BRANCA**, recuperat del primer tall, reexecutat contra el blob final |
| `sif/tests/run-uc078-document-invoice-binding-no-db.php` | `75dd8d67c98b3d03ebcb115a6aa4ddba602a53f0` | **NOU EN BRANCA**, 20 casos de vinculació i scopes |
| `.github/workflows/uc078-pdf-custody.yml` | `main@e19b2decd09eecd16522dac4e5be8d0cd846f8c4` → branca | **ADAPTAT EN BRANCA**, lint dels nous PHP, runners PDF-only i vinculació, trigger de política; no substituir `uc078-composed-offline.yml` de #1288 |
| `sif/src/Service/InvoiceDocumentAccessService.php` | `main@b9d7641f`; #1363 HEAD diferent | **PENDENT DE PROMOCIÓ PER ALTRE FRONT** per a durabilitat de l'auditoria; no editar des de #1362 |
| `sif/src/Repository/FiscalDocumentAccessRepository.php` / `InternalApiRequestRepository.php` | #1363 | **PENDENT DE PROMOCIÓ PER ALTRE FRONT**, prepare/execute false i anti-replay; no duplicar |
| `sif/config/pay-domain-deployment.json` | `main@e94a10e1426968d72205e8238c8a41e80531e54d` | **JA CONSOLIDAT**: declara política, repositoris, worker i endpoint; no cal nova entrada |
| `intranet/ajax/alumnes/sifDocument.php` / `SifInternalDocumentClient.php` | main i codi-drive contrastats al dossier 16 | **ADAPTATS/JA CONSOLIDATS**; no recuperar la ruta legacy. `descarregaFactura.php` és tombstone 410 (**SUBSTITUÏDA**). |

Els serveis SIF nous de document no provenen d'una còpia desplegable `codi-drive/pay-prisma-cat-canvis-verifactu`; per als adaptadors INTRANET s'han contrastat `main`, `codi-drive/intranet-actual` i `original/intranet` al dossier 16. Els fitxers diferents de l'origen no són automàticament incorrectes. No s'ha modificat `original/` ni `codi-drive/`.

## Recorregut executiu i límits

1. **Emissió:** `InvoiceService` congela factura i posa `document_job` PDF en la mateixa transacció. L'emissió idempotent no crea una segona factura per un problema documental.
2. **Worker:** `run-document-worker.php` només PDF; verifica root privat fora del DocumentRoot; `FiscalDocumentJobProcessor` usa snapshot fiscal i renderer/QR, custodia bytes amb hash SHA-256, persisteix `factura_documents` `READY` i completa el job. En crash parcial reutilitza exactament bytes verificats; retry/backoff i incidència terminal, mai re-render per reparar un PDF immutable.
3. **Consulta UI:** `InvoiceBeforePaymentDocumentProjectionService` i UI UC-036 només exposen descàrrega per `READY/ARCHIVED` amb ID canònic. Gate `SIF_UC080_DOCUMENT_ENABLED` OFF → 503. Cap ús de Dompdf legacy 410.
4. **Descàrrega:** INTRANET signa POST HMAC via `SifInternalDocumentClient` → `sif/public/api/documents/download.php`: 128 KiB abans de config, HMAC i anti-replay abans d'ID, rol FULL i objecte fiscal. La política #1362 **només PDF amb QR** i UUID factura/document coherent; la recuperació de bytes privada valida root/symlink/mida/hash i audita l'accés a `fiscal_document_access`.
5. **Errors i recuperació:** 405 mètode, 413 body, 422 ID, 403 abast/tipus, 503 CREATED/no disponible, 409 hash i 403 path/symlink. **No atribuir `audit fail-closed` a main** amb `ERRMODE_SILENT`: correspon a #1363 no integrada. Errors no han de produir altra factura ni un email de disponibilitat precoç.
6. **Notificacions:** UC-049/058/080 tenen els consumidors/outbox propis. El missatge de pagament/rebut no equival a factura PDF READY. Cap SMTP provat en aquesta branca. Crash físic #696 continua **AJORNAT EXPRESSAMENT**.

## Proves reals i evidència vigent

**PHP 8.4.24 CLI, subconjunt reconstruït amb SHA de blobs Git idèntics, sense BD ni xarxa ni dades reals**:

| Execució | Resultat |
| --- | --- |
| Baseline `main@6a98804c` sense format PDF-only, prova focal del primer tall | **4 FAIL esperats** (històric) |
| Baseline `main@6a98804c` amb test identitat doc/factura | **9 FAIL esperats**, 11 PASS |
| `php sif/tests/run-uc078-recipient-pdf-only-no-db.php` amb política `f5d9172e` | **PASS 16/16** |
| `php sif/tests/run-uc078-document-invoice-binding-no-db.php` amb política `f5d9172e` | **PASS 20/20** |
| `php sif/tests/run-uc078-download-scope-no-db.php` blob main `8f21ed87` | **PASS 15/15** |
| `php -l` interfície + política + tres runners | **PASS 5/5** |
| Revisió estructural workflow, fonts i manifest | **REVISIÓ ESTÀTICA** |
| Checkout complet, PHP/Node compost #1288, MySQL8, HTTP/HMAC, concurrrència, QR òptic sobre HEAD actual, host, SMTP, AEAT | **NO EXECUTAT** |
| Simulació de crash físic #696 | **AJORNAT expressament** |

**TOTAL ACTUAL ACREDITAT: 51/51 PASS de contractes purs i 5/5 sintaxi**. [Evidència del tall actual](../../05-proves-i-evidencies/UC-078/2026-10-27-document-invoice-binding-no-db.json). L'[evidència PDF-only inicial](../../05-proves-i-evidencies/UC-078/2026-10-27-pdf-only-access-no-db.json) és històrica (blob intermedi anterior a `f5d9172e`); no sumar-la dues vegades. No es confonen proves locals independents d'UC-036 amb execucions actuals.

## Compatibilitat posterior coordinada amb UC-080 (mateix dia)

La [PR #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363) ha avançat a HEAD `55ad3737407c323bbcaea962d5689ed3315c8a52`, **sense reintroduir cap guard PDF-only al servei**. El seu propi registre acredita una comprovació puntual del blob exacte de política UC-078 `f5d9172e6ea0e3d789aee0f0f338f5c5c199592f` sobreposat a un subconjunt UC-080: **17/17 regressions UC-080 i 4/4 smoke de formats/UUID PASS**. **Evidència d'un altre front, no una reexecució local de #1362 ni un checkout compost complet**; no sumar aquests 21 casos als 51 de la suite UC-078. Aquesta comprovació resol la contradicció de propietat dels talls intermedis, però **no resol el gate de MySQL/HTTP/ACL/host**. El workflow UC-080 [run 40444777420](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/40444777420) informa failure amb `steps=null`/sense passos detallats en el connector, de manera que **no acredita una fallada PHP funcional ni un PASS CI**.

## Pendents de codi, decisions, configuració i proves d'entorn

- **Codi no integrat:** #1362 PDF-only + coherència UUID; #1363 durabilitat audit/claim HMAC; #1288 QA composta. Revisar HEADs simultanis i executar conjunt sobre checkout complet abans de considerar la integració. No duplicar les PR.
- **Decisions:** cap decisió fiscal nova per aquest lot. Els accessos externs amb token/ACL receptor empresa-alumne i auditoria prèvia a UUID conegut resten fora d'aquest guard i tenen dependències/decisions pendents als seus fronts. No inventar permisos.
- **Després de publicació autoritzada:** verificar `SIF_ENV`, domini PAY correcte, `SIF_DOCUMENT_ROOT` fora HTTP amb permisos, motor PDF/QR, `SIF_INTERNAL_API_*` i `SIF_UC080_DOCUMENT_ENABLED` sense encendre'l; esquemes `document_job`, `factura_documents`, `fiscal_document_access`, `internal_api_request`; workers, cues i incidents en TEST sintètica exclusiva.
- **E2E futur autoritzat:** 1 PDF READY original i ARCHIVED, XML/QR/BIN denegats amb FULL, rol MINIMAL, factura aliena/grup, ID, HMAC/replay, PDO silenciós, hash alterat, symlink, PDF exacte i QR òptic. Verificar resultat HTTP i auditoria, no només una classe. No executar crash #696 ni enviar a AEAT/SMTP real sense autorització separada.

**RESULTAT:** implementat en branca, provat focalment i documentat; `main`, hosting i desplegament no modificats. **NO declarar UC-078 completada.**
