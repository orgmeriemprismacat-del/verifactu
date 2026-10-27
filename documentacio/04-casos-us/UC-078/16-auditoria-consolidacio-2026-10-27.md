# UC-078 — auditoria i consolidació selectiva de l'autorització documental (27/10/2026)

> **DOCUMENT HISTÒRIC · SUPERADA PER [dossier UC-078/17](17-continuacio-implementacio-i-reconciliacio-uc080-2026-10-27.md) (27/10/2026):** els apartats inferiors registren l'auditoria i dos talls intermedis de coordinació. **No són l'HEAD vigent:** finalment la #1363 UC-080 va retirar el format PDF-only del servei i el va delegar a la #1362, que manté PDF-only **i** coherència UUID document/factura a la política `ResolvedDocumentAuthorizationPolicy@f5d9172e`. Format i identitat de #1362 = 51/51 PASS purs i 5/5 lint; #1363 propietària d'auditoria/autocommit/anti-replay. Les afirmacions d'aquest dossier que assignen format a #1363 o retiren el test PDF-only estan **SUPERADES PER dossier 17**. Conservar els SHA i resultats anteriors com a històric, no prendre'ls com a estat final ni sumar proves duplicades. Sense merge ni desplegament.


> **ESTAT D'AQUEST LOT:** auditoria i correcció implementades en la branca `audit/uc078-pdf-only-document-delivery-20261027`, **NO A MAIN** fins a un eventual merge autoritzat. Baseline exacta `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`. Cap FTP, DDL, dades reals, flags, correu, registre AEAT ni desplegament. **NO declarar UC-078 completada en entorn.**

> **ACTUALITZACIÓ VIGENT · continuació 27/10/2026 (SUPERADA PER #1363 la correcció PDF-only d'aquest primer tall):** detectat solapament amb [UC-080 #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363), propietària del control `TIPUS=PDF` al servei de descàrrega i de la persistència d'auditoria fail-closed. Per evitar dues implementacions incompatibles (`INVOICE_SCOPE` abans de `DOCUMENT_FORMAT_NOT_APPROVED`), aquesta branca **ja no canvia el format autoritzat dins de `ResolvedDocumentAuthorizationPolicy`**. La nova correcció d'UC-078 verifica la coherència `UUID_FACTURA` del document i de la factura abans de concedir `FULL`. Proves PHP del tall actual: **9 negatius reproduïts al blob original, 20/20 PASS després del fix, regressió existent 15/15 PASS i 4/4 lint**. [Evidència vigent](../../05-proves-i-evidencies/UC-078/2026-10-27-document-invoice-binding-no-db.json). La [primera evidència PDF-only](../../05-proves-i-evidencies/UC-078/2026-10-27-pdf-only-access-no-db.json) queda **HISTÒRICA / SUPERADA PER aquesta separació i #1363**, no és el codi actual de la PR #1362. La branca conserva el nom històric, sense merge ni desplegament.

## 1. Governança, SHA i propietats

Consultats `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, `00-control/01-governanca/registre-decisions.md`, el protocol obligatori, `DEC-UC078-FORMATS-2026-10-16-01@df55864650558e9cb38caf0868ae2828a433e81b`, els dossiers 12/13 i les PR del circuit.

- **Format acordat, sense nova decisió:** el destinatari obté el **PDF fiscal amb QR integrat**. L'XML és per al registre AEAT; ni XML/Facturae per destinatari ni PNG QR independent són formats aprovats. `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` continua OFF: no es canvia fiscalitat.
- **Codi integrat a main:** #1170 (merge `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`), PDF/QR, worker, custòdia i recuperació; #1177 (merge `1a584036647f73aec9477973264df85e5ef63125`), reader privat, metadata/job, ID estricte, endpoint HMAC; #1178, addendes documentals; #1289, projecció `CREATED` no descarregable; #1360/#1361, consumidor i UI documental UC-036. No tornar a aplicar #928, #876, #921, #923 ni les implementacions superades.
- **Només en branca / propietat d'un altre front:** #1288, `test/uc078-offline-gates-main-20261024@cf83a7342489aebb0f5b21fe64afca345a5ce0a9`, DRAFT i no merge. Davant del main indicat, 3 commits ahead i 428 behind: és la propietària dels 11 fitxers de QA composta; **no s'han duplicat ni substituït**. #1184 és la candidata històrica tancada sense merge, **SUPERADA PER #1288** en el seu abast QA.
- **Nova correcció exclusiva d'aquest lot:** `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php` i nova regressió pura, enganxades al workflow existent `.github/workflows/uc078-pdf-custody.yml`. Cap canvi al parser HMAC, repositoris fiscals, manifest, factura ni UI d'un altre front.

## 2. Traça del recorregut real, fallades i recuperació

1. **Entrada fiscal:** `InvoiceService::issueInvoice` / `createOrReuseInvoice` congelen la factura i encolen el PDF amb `withPdfJob` en la mateixa transacció, `DocumentJobRepository` i `document_job`. La clau és per factura, tipus PDF i versió. Replays de factura no creen una factura nova per reparar el PDF.
2. **Consumidor de cua:** `sif/scripts/run-document-worker.php` és CLI, filtre `PDF`. Exigeix `SIF_DOCUMENT_ROOT` privat, i `PrivateDocumentWriter` verifica separació física del DocumentRoot HTTP abans de connectar a la BD. `FiscalDocumentJobProcessor` reclama la feina, comprova snapshot fiscal immutable, renderitza amb `VerifactuFiscalPdfRenderer` i persisteix fitxer immutable amb hash i mida. `DocumentRepository::registerDocument` + completament de `DocumentJobRepository` s'efectuen conjuntament, amb `factura_documents.ESTAT=READY`.
3. **Retry i recuperació:** un job caducat passa pel recuperador de lease. Si els bytes ja s'havien publicat abans d'una interrupció, `readVerifiedIfExists` reaprofita els **mateixos bytes/hash** en lloc de renderitzar de nou. Backfill `InvoicePdfJobRecoveryService` només reencola factures SIF elegibles amb comprovació sota lock, sense nova emissió ni actualització de snapshot. Fallades tenen backoff i error terminal amb incidència; no rearmar automàticament `ERROR`. **Crash físic #696 expressament ajornat**: no executar-lo ara.
4. **Consulta i disponibilitat:** `InvoiceBeforePaymentDocumentProjectionService` només exposa `document_id` quan el job completat apunta a un PDF amb estat `READY/ARCHIVED`, o fallback històric amb estat publicat verificable. Mai `CREATED` encara que existeixin metadades. Consulta de factures de l'INTRANET a `intranet/ajax/alumnes/sifFactures.php` via client SIF; UI `intranet/alumnes-factura.php` + `intranet/js/alumnes-factura.js` mostra l'acció només en estats autoritzats i amb ID canònic; gate UC-036/080 separat.
5. **Descàrrega:** `fetch` al proxy `intranet/ajax/alumnes/sifDocument.php` (gate `SIF_UC080_DOCUMENT_ENABLED` OFF → 503). `SifInternalDocumentClient` signa petició POST HMAC cap a `sif/public/api/documents/download.php`. PAY limita body a 128 KiB **abans** de config/SQL; valida HMAC/anti-replay abans de `DocumentDownloadId::fromJson` (1..2147483647) i rederiva permisos FULL de l'actor autenticat. `InvoiceDocumentAccessService` comprova factura/relacions, política d'autorització, `READY|ARCHIVED` i `PrivateDocumentStore::readVerified`: arrel privada, absència de symlinks, mida positiva, hash SHA-256 i revalidació després de llegir. Resposta amb `no-store`, `nosniff` i bytes/headers; es registra `fiscal_document_access`.
6. **Errors sense reemissió:** mètode no permès 405, body excessiu 413, ID invàlid 422 **després de HMAC**, rol/factura/tipus no permès 403, document `CREATED` 503, arxiu absent 503, hash alterat 409, fuga via symlink/path 403; indisponibilitat del servei retorna error; **la fallada silenciosa d'escriptura de `fiscal_document_access` sota `PDO::ERRMODE_SILENT` és un defecte real de `main` que corregeix #1363 (NOMÉS EN BRANCA)**. No declarar l'auditoria del main fail-closed fins a integrar i provar #1363. Els errors de descàrrega **no generen factura nova ni regenera PDF**.
7. **Notificacions:** els consumidors UC-049/058/080 i l'emissió del rebut són dependències externes, no un segon productor de PDF en aquesta UC. Una notificació no ha d'afirmar que el PDF està disponible abans de READY; no s'ha auditat ni executat SMTP de punta a punta aquí. La descàrrega històrica `intranet/ajax/alumnes/descarregaFactura.php` retorna **410**: no restaurar emissió Dompdf llegat.

## 3. Defecte reproduït i consolidació sense duplicació

**D1 — històric, SUPERADA PER #1363 en la propietat del canvi:** el primer tall de #1362 havia detectat amb prova pura que `ResolvedDocumentAuthorizationPolicy@6a98804c` no filtrava formats XML/QR/BIN. La primera correcció `@f651bb6a` i la suite de 16 casos van donar PASS al seu tall, però la [PR #1363 UC-080](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363) ja implementa el guard de format al punt correcte del servei, amb denegació `DOCUMENT_FORMAT_NOT_APPROVED` auditable. Si es combinessin els dos guards sense reordenació, la política de #1362 retornaria `false` abans del servei i la prova d'UC-080 rebria `INVOICE_SCOPE`. Per això la correcció PDF-only i el seu runner **s'han retirat del diff actual de #1362**; la primera evidència queda preservada com a històric, **no PASS del HEAD vigent**. D1 segueix **NOMÉS EN BRANCA #1363**, NO integrada a `main`.

**D2 — coherència document/factura a la política d'autorització:** el blob canònic `ResolvedDocumentAuthorizationPolicy.php@6a98804ccda22444475253631369e042809510ea` comprovava que l'actor tingués `invoice_scope=FULL` per a una factura, però **no contrastava** `$document['UUID_FACTURA']` amb `$invoice['UUID_FACTURA']`. Amb una crida sintètica que desalineava aquests arguments, el resultat era `ALLOW` quan havia de ser `DENY`. Reproducció PHP 8.4.24 del blob exacte de main: **11/20 PASS, 9 FAIL esperats**.

**Fix independent UC-078:** `ResolvedDocumentAuthorizationPolicy::canDownload` exigeix UUIDs de factura i document no buits, de tipus `string`, i coherents sense distingir majúscules/minúscules. Continua aplicant `FULL/MINIMAL` i la prioritat de scope específic, sense alterar `TIPUS`, HMAC, SQL, enviament o configuració. Blob `a2eac7cc481d5c99d3db992f65a42a6d995b27fb`. Aquesta comprovació és **defensa en profunditat**: `InvoiceDocumentAccessService` ja resol normalment la factura des de l'UUID del document, per tant la prova **no** demostra explotabilitat HTTP.

**Prova actual:** `sif/tests/run-uc078-document-invoice-binding-no-db.php@75dd8d67c98b3d03ebcb115a6aa4ddba602a53f0` (20/20 PASS) i runner canònic `run-uc078-download-scope-no-db.php@8f21ed8743584e2675fb9b2aba53ffd5b684dbb0` (15/15 PASS). El workflow afegeix el nou runner i lint; no altera els 11 fitxers de QA de #1288 ni el repositori/servei d'auditoria de #1363.

## 4. Matriu de fonts comparades i classificació

| Destí canònic / conjunt | Origen contrastat | Estat al tall / acció |
| --- | --- | --- |
| `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php` | `main@6a98804c`; decisió DEC-UC078 | **ADAPTAT en aquesta branca**, no a main; invariant document.UUID_FACTURA=factura.UUID_FACTURA, formats #1363 |
| `sif/tests/run-uc078-document-invoice-binding-no-db.php` | regressió pròpia sobre API de la política canònica | **NOU en branca**, no a main; sense implementar un segon servei |
| `.github/workflows/uc078-pdf-custody.yml` | workflow main `e19b2decd09eecd16522dac4e5be8d0cd846f8c4` | **ADAPTAT en branca**; no substituir el workflow #1288 |
| Worker, renderer, `PrivateDocumentWriter`, processor, recovery | #928 → #1170; `sif/` | **JA CONSOLIDATS a main**, no copiar de nou |
| Reader, metadades/jobs, `DocumentDownloadId`, endpoint HMAC | #876/#921/#923 → #1177; `sif/` | **JA CONSOLIDATS a main**, conservar els guards |
| Projecció `CREATED/READY` | #1289 | **JA CONSOLIDADA a main** |
| `sif/config/pay-domain-deployment.json` | main `e94a10e1426968d72205e8238c8a41e80531e54d` | **JA CONSOLIDAT**: 1.230 entrades SIF, 135 WEB, 702 WEB-runtime sense duplicats; la política ja és al manifest |
| `intranet/ajax/alumnes/sifDocument.php` | main `d25ced18`, `codi-drive/intranet-actual` `a3983004`; no homòleg original | **ADAPTAT/JA CONSOLIDAT**: gate, context autenticat i ID estricte, no promocionar versió antiga |
| `intranet/SifInternalDocumentClient.php` | main `319f0d42`, `codi-drive/intranet-actual` `5e2d48ae` | **ADAPTAT/JA CONSOLIDAT**: HMAC, target per entorn, mida/redirect; no copiar codi-drive |
| `intranet/alumnes-factura.php` i JS | main `ce488674` i `daf5fe96`; codi-drive PHP `46c272b0`; original PHP `ce505f9b` | **ADAPTATS/JA CONSOLIDATS**, UI UC-036 #1361; no sobreescriure |
| `intranet/ajax/alumnes/descarregaFactura.php` | main tombstone `a5c495f4`; codi-drive `0c3c1d92`, original `188667c3` | **SUBSTITUÏT** per 410, mai reactivar generació històrica |
| 11 fitxers tests/QA de #1288 | `test/uc078-offline-gates-main-20261024` | **PENDENT DE PROMOCIÓ PER ALTRE FRONT**; DRAFT, 428 behind, NO duplicar ni donar per main |
| `sif/src/Service/InvoiceDocumentAccessService.php` (guard formats) | `main@b9d7641f`, #1363 candidat `dfae6a30` | **PENDENT DE PROMOCIÓ PER UN ALTRE FRONT**: UC-080 #1363; no tocar des d'UC-078 |
| `sif/src/Repository/FiscalDocumentAccessRepository.php` (auditoria fail-closed) | `main@63e0f4e1`, #1363 candidat `cff17f5b` | **PENDENT DE PROMOCIÓ PER UN ALTRE FRONT**: UC-080 #1363; no tocar des d'UC-078 |
| Notificació/factura de receptors UC-049/058/080 | fronts de consumidors separats | **PENDENT DE DETERMINAR** cobertura SMTP/entorn; no modificar el seu codi |

**Interpretació:** diferir de `codi-drive/` o `original/` no indica error: les diferències documentades corresponen a seguretat, separació de canals i retirada de la generació fiscal antiga. Cap codi nou a aquests directoris.

## 5. Proves i límits

| Àmbit | Estat | Evidència |
| --- | --- | --- |
| Baseline D2 de desalineació document/factura sobre política main | **11 PASS / 9 FAIL esperats** | blob `6a98804c`, no prova HTTP |
| Regressió D2 corregida, PHP 8.4.24 local | **PASS 20/20** | runner `run-uc078-document-invoice-binding-no-db.php`, política `a2eac7cc` |
| Correcció D1 formats del primer tall | **HISTÒRICA / SUPERADA PER #1363** | antigues 16/16 proves conservades documentalment; runner retirat d'aquesta branca |
| Regressió canònica `run-uc078-download-scope-no-db.php`, blob `8f21ed8743584e2675fb9b2aba53ffd5b684dbb0` idèntic a main | **PASS 15/15** | mateix PHP 8.4.24 local, sense BD; scope FULL/MINIMAL i destinatari aliè |
| `php -l` del contracte, política i dos runners | **PASS 4/4** | mateix substrat local PHP 8.4.24 |
| Contractes/inspecció de repositori, manifest i rutes | **REVISIÓ ESTÀTICA** | `main@85f520...` + SHA de blobs de la taula |
| Runners de #1288 i workflow Actions, sobre HEAD compost | **NO EXECUTAT** | no atribuir PASS als registres JSON històrics |
| MySQL, HTTP HMAC/ACL, PDF final òptic i concurrència d'aquest nou HEAD | **NO EXECUTAT** | UC-036 documenta proves **locals històriques pròpies** (41 MySQL, 24 HTTP/worker, 8/8 QR òptic), no són reexecució del nou lot |
| Entorns PAY-DEV/TEST, FTP, flags, AEAT, notificacions i crash #696 | **NO EXECUTAT / AJORNAT** | es requeriran entorn i autorització |

Les proves noves exerciten una **política de dues classes reals** amb PHP CLI sense BD, no un checkout complet ni una petició HTTP. La regressió de la política no certifica independència de la resta de canals.

## 6. Pendents de consolidació final i checklist postpujada

- Revisar i, si s'autoritza, integrar **aquesta PR** per a coherència UUID; validar la composició amb **#1363** (propietària del format i auditoria) i conservar **#1288** per a QA. Cal recalcular SHA i passar les proves conjuntes abans de cada merge.
- Després de publicar autoritzadament, confirmar configuració efectiva `SIF_DOCUMENT_ROOT` **fora del DocumentRoot HTTP**, permisos estrictes, root real, renderer/QR, `SIF_ENV`, secret HMAC i URL específica per cada entorn, incloent `SIF_UC080_DOCUMENT_ENABLED` sense activar-lo implícitament.
- Verificar MySQL 8 i schema (`factura_documents`, `document_job`, `fiscal_document_access`), workers/lease/incident, reintents i bytes/hash amb fixtures **només** de TEST aïllat i autorització. Executar POST signat positiu PDF i negatives XML/QR+FULL, ID, role MINIMAL, CREATED, symlink, tamper i audit failure; comprovar `no-store`.
- Comprovar descàrrega exacta del PDF final custodiat i **llegibilitat òptica del QR des del mateix PDF**, no del PNG font; validar receptor fiscal / dades congelades, no enviar res a AEAT. Revisar UC-049/058/080 només com a consumidor READY, sense activar SMTP.
- **Crash físic #696 segueix AJORNAT EXPRESSAMENT.** No fer-lo ni executar scripts amb `--apply`, migrations o reinicialitzacions de BD per verificar aquest canvi.
- La documentació històrica dels dossiers 12/13 i decisions es manté; els seus estats de candidat estan **SUPERATS PER #1170/#1177** per al codi, **NO** per a proves i desplegament. Aquest dossier no substitueix aquestes fonts.

**Límit:** codi de correcció a la branca, implementació funcional en main del circuit base, sense certificat de productiu. No declarar UC-078 acabada només per tenir aquest informe.


## Annex A — classificació fitxer a fitxer al SHA de main auditat

Aquest annex desglossa les agrupacions de la taula anterior; `ja consolidat` indica **present a main com a codi**, no PASS d'entorn. SHA de blob Git de la revisió `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`.

| Fitxer canònic | Blob main (abreujat) | Classificació / tractament |
| --- | --- | --- |
| `sif/src/Service/InvoiceService.php` | `ab21d7df` | Ja consolidat: emissió i outbox transaccional, no tocar |
| `sif/src/Repository/DocumentJobRepository.php` | `315c94c9` | Ja consolidat: job idempotent, retries, leases; no tocar |
| `sif/scripts/run-document-worker.php` | `adfe7bc0` | Ja consolidat: worker CLI PDF-only, root privat; no tocar |
| `sif/src/Service/FiscalDocumentJobProcessor.php` | `9092da23` | Ja consolidat: render, custòdia i completion/recovery; no tocar |
| `sif/src/Service/VerifactuFiscalPdfRenderer.php` | `540bee64` | Ja consolidat: PDF/QR amb dades fiscals congelades; no tocar |
| `sif/src/Service/PrivateDocumentWriter.php` | `7f571161` | Ja consolidat: publicació privada immutable; no tocar |
| `sif/src/Repository/DocumentRepository.php` | `adfc5aeb` | Ja consolidat: metadades PDF/històriques; no canviar tipus BD |
| `sif/src/Service/InvoicePdfJobRecoveryService.php` | `46774a52` | Ja consolidat: backfill condicionat a factura vàlida; no tocar |
| `sif/src/Service/InvoiceBeforePaymentDocumentProjectionService.php` | `a911b34c` | Ja consolidat per #1289: CREATED no READY; no tocar |
| `sif/src/Repository/DocumentAccessRepository.php` | `e9e95814` | Ja consolidat: lookup de document per ID; no tocar |
| `sif/src/Repository/InvoiceReadRepository.php` | `f6760847` | Ja consolidat: factura i relacions per a ACL; no tocar |
| `sif/src/Service/InternalApiAuthenticator.php` | `23b43d84` | Ja consolidat: HMAC + anti-replay, no tocar |
| `sif/src/Service/InternalInvoiceScopeResolver.php` | `9b684ed9` | Ja consolidat: FULL/MINIMAL de rols autenticats; no tocar |
| `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php` | `6a98804c` | **Adaptat en aquesta branca**: vinculació UUID document/factura, blob nou `a2eac7cc`, pendent de merge; formats #1363 |
| `sif/src/Service/InvoiceDocumentAccessService.php` | `b9d7641f` | Ja consolidat: ACL, READY/ARCHIVED, hash, audit; consumeix política adaptada |
| `sif/src/Service/PrivateDocumentStore.php` | `903738a2` | Ja consolidat: lector privat, symlinks, SHA-256; no tocar |
| `sif/src/Repository/FiscalDocumentAccessRepository.php` | `63e0f4e1` | Ja consolidat: auditoria durable de descàrrega; no tocar |
| `sif/src/Service/DocumentDownloadId.php` | `cf176e66` | Ja consolidat: ID canònic signat; no tocar |
| `sif/public/api/documents/download.php` | `c5f40c25` | Ja consolidat: POST+HMAC, 128 KiB, ACL; no duplicar endpoint |
| `sif/config/pay-domain-deployment.json` | `e94a10e1` | Ja consolidat: includes totes les dependències clau; no editar manifest en paral·lel |
| `intranet/ajax/alumnes/sifFactures.php` | `fa0a3174` | Adaptat/ja consolidat respecte codi-drive: consulta SIF; no restaurar SQL legacy |
| `intranet/ajax/alumnes/sifDocument.php` | `d25ced18` | Adaptat/ja consolidat respecte codi-drive: gate, signatura i ID estricte |
| `intranet/SifInternalDocumentClient.php` | `319f0d42` | Adaptat/ja consolidat respecte codi-drive: URL de l'entorn, HMAC, buffer límit |
| `intranet/alumnes-factura.php` | `ce488674` | Adaptat/ja consolidat respecte codi-drive/original, UI UC-036 #1361 |
| `intranet/js/alumnes-factura.js` | `daf5fe96` | Adaptat/ja consolidat: acció de descàrrega només amb READY+ID |
| `intranet/ajax/alumnes/descarregaFactura.php` | `a5c495f4` | Substituït (410) en lloc de PDF legacy de codi-drive/original |
| `sif/tests/run-uc078-download-scope-no-db.php` | `8f21ed87` | Ja consolidat, executat 15/15 amb blob idèntic contra política nova |
| `sif/tests/run-uc078-document-invoice-binding-no-db.php` | no existia | **Nou en branca**: executat 20/20, pendent de promoció |
| `.github/workflows/uc078-pdf-custody.yml` | `e19b2dec` | **Adaptat en branca**: lint/runner doc/factura, pendent de promoció |
| `documentacio/04-casos-us/UC-078/README.md` | `763d14e2` | **Adaptat en branca**: estat real, prova/pendent i SUPERADA PER |
| `documentacio/04-casos-us/UC-078/16-auditoria-consolidacio-2026-10-27.md` | no existia | **Nou en branca**: auditoria/reconciliació, pendent de promoció |
| `documentacio/05-proves-i-evidencies/UC-078/2026-10-27-document-invoice-binding-no-db.json` | no existia | **Nou en branca**: evidència vigent 9 FAIL esperats, 20+15 PASS | 
| `documentacio/05-proves-i-evidencies/UC-078/2026-10-27-pdf-only-access-no-db.json` | no existia | **Històric en branca**: SUPERADA PER #1363 i aquest dossier; el runner ja no forma part de la PR |
| Fitxers de QA composta de #1288 (11 paths) | `HEAD cf83a734` | **Pendent de promoció per altre front**. Sense copiar ni comparar com a integrats |
| Consumidors SMTP UC-049/058/080 del lliurament READY | múltiples fronts | **Pendent de determinar** per a notificació real; sense modificar aquests fronts |

Els blobs de `sif/` de creació moderna no es promocionen des de la còpia PAY de `codi-drive`, que no té una estructura SIF homòloga. Per als fitxers d'INTRANET s'han confrontat versions amb diferents SHA (no implica error); les millores de seguretat i el tombstone 410 prevalen sobre qualsevol versió llegada. Es manté la procedència #1170/#1177/#1289/#1361.