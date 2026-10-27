# UC-078 — auditoria nova del circuit documental i correcció PDF-only (27/10/2026)

> **ESTAT D'AQUEST LOT:** auditoria i correcció implementades en la branca `audit/uc078-pdf-only-document-delivery-20261027`, **NO A MAIN** fins a un eventual merge autoritzat. Baseline exacta `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`. Cap FTP, DDL, dades reals, flags, correu, registre AEAT ni desplegament. **NO declarar UC-078 completada en entorn.**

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
6. **Errors sense reemissió:** mètode no permès 405, body excessiu 413, ID invàlid 422 **després de HMAC**, rol/factura/tipus no permès 403, document `CREATED` 503, arxiu absent 503, hash alterat 409, fuga via symlink/path 403; indisponibilitat de servei o persistència d'auditoria falla tancat. Els errors de descàrrega **no generen factura nova ni regenera PDF**.
7. **Notificacions:** els consumidors UC-049/058/080 i l'emissió del rebut són dependències externes, no un segon productor de PDF en aquesta UC. Una notificació no ha d'afirmar que el PDF està disponible abans de READY; no s'ha auditat ni executat SMTP de punta a punta aquí. La descàrrega històrica `intranet/ajax/alumnes/descarregaFactura.php` retorna **410**: no restaurar emissió Dompdf llegat.

## 3. Defecte local reproduït i correcció

**D1 — formats no autoritzats amb scope FULL.** Blob previ de `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php@6a98804ccda22444475253631369e042809510ea`: validava `invoice_scope` però ignorava `$document['TIPUS']`. S'han reproduït **4 denegacions esperades que abans es concedien** (`XML`, `QR`, `BIN`, tipus absent) en prova pura contra els blobs exactes de main, sense DB. L'endpoint encara disposa de MIME per compatibilitat/històric; això **no és** una aprovació de format al destinatari.

**Correcció:** `ResolvedDocumentAuthorizationPolicy::canDownload` exigeix tipus document de cadena `PDF` (case-insensitive, sense trim permissiu) **abans** de validar la factura i l'abast FULL. Retorna false per XML, QR separat, desconegut, buit, absent o no cadena. No altera autenticació/HMAC, política per receptor ni auditories existents: la denegació s'enregistra com `DENIED/INVOICE_SCOPE`. La semàntica interna de `document_job` amb tipus històrics es preserva.

**Prova nova no competidora:** `sif/tests/run-uc078-recipient-pdf-only-no-db.php` — 16 matrius, inclou PDF amb FULL, MINIMAL i scope aliè, variants de cas i XML/QR amb FULL per factura i global. `.github/workflows/uc078-pdf-custody.yml` activa trigger del fitxer de política i executa lint + runner. No s'editen els scripts, fitxers d'evidència ni workflow propietaris de #1288.

## 4. Matriu de fonts comparades i classificació

| Destí canònic / conjunt | Origen contrastat | Estat al tall / acció |
| --- | --- | --- |
| `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php` | `main@6a98804c`; decisió DEC-UC078 | **ADAPTAT en aquesta branca**, no a main; guard PDF-only |
| `sif/tests/run-uc078-recipient-pdf-only-no-db.php` | regressió pròpia sobre API de la política canònica | **NOU en branca**, no a main; sense implementar un segon servei |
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
| Notificació/factura de receptors UC-049/058/080 | fronts de consumidors separats | **PENDENT DE DETERMINAR** cobertura SMTP/entorn; no modificar el seu codi |

**Interpretació:** diferir de `codi-drive/` o `original/` no indica error: les diferències documentades corresponen a seguretat, separació de canals i retirada de la generació fiscal antiga. Cap codi nou a aquests directoris.

## 5. Proves i límits

| Àmbit | Estat | Evidència |
| --- | --- | --- |
| Reproducció baseline de D1 amb PHP 8.4.24, 4 negatives | **FAIL PRE-FIX esperat** | `ResolvedDocumentAuthorizationPolicy.php@6a98804c` + contracte `00782073` |
| Regressió nova després de corregir, PHP 8.4.24 local | **PASS 16/16** | nou runner sobre política corregida, sense BD |
| Regressió canònica `run-uc078-download-scope-no-db.php`, blob `8f21ed8743584e2675fb9b2aba53ffd5b684dbb0` idèntic a main | **PASS 15/15** | mateix PHP 8.4.24 local, sense BD; scope FULL/MINIMAL i destinatari aliè |
| `php -l` del contracte, política i dos runners | **PASS 4/4** | mateix substrat local PHP 8.4.24 |
| Contractes/inspecció de repositori, manifest i rutes | **REVISIÓ ESTÀTICA** | `main@85f520...` + SHA de blobs de la taula |
| Runners de #1288 i workflow Actions, sobre HEAD compost | **NO EXECUTAT** | no atribuir PASS als registres JSON històrics |
| MySQL, HTTP HMAC/ACL, PDF final òptic i concurrència d'aquest nou HEAD | **NO EXECUTAT** | UC-036 documenta proves **locals històriques pròpies** (41 MySQL, 24 HTTP/worker, 8/8 QR òptic), no són reexecució del nou lot |
| Entorns PAY-DEV/TEST, FTP, flags, AEAT, notificacions i crash #696 | **NO EXECUTAT / AJORNAT** | es requeriran entorn i autorització |

Les proves noves exerciten una **política de dues classes reals** amb PHP CLI sense BD, no un checkout complet ni una petició HTTP. La regressió de la política no certifica independència de la resta de canals.

## 6. Pendents de consolidació final i checklist postpujada

- Revisar i, si s'autoritza, integrar **aquesta PR**; conservar #1288 per a QA sense duplicar-la; tornar a calcular els SHAs de main i branques quan s'apliqui cap merge.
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
| `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php` | `6a98804c` | **Adaptat en aquesta branca**: tipus PDF-only, blob nou `f651bb6a`, pendent de merge |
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
| `sif/tests/run-uc078-recipient-pdf-only-no-db.php` | no existia | **Nou en branca**: executat 16/16, pendent de promoció |
| `.github/workflows/uc078-pdf-custody.yml` | `e19b2dec` | **Adaptat en branca**: lint/runner PDF-only, pendent de promoció |
| `documentacio/04-casos-us/UC-078/README.md` | `763d14e2` | **Adaptat en branca**: estat real, prova/pendent i SUPERADA PER |
| `documentacio/04-casos-us/UC-078/16-auditoria-consolidacio-2026-10-27.md` | no existia | **Nou en branca**: auditoria/reconciliació, pendent de promoció |
| `documentacio/05-proves-i-evidencies/UC-078/2026-10-27-pdf-only-access-no-db.json` | no existia | **Nou en branca**: evidència de font i resultats purs |
| Fitxers de QA composta de #1288 (11 paths) | `HEAD cf83a734` | **Pendent de promoció per altre front**. Sense copiar ni comparar com a integrats |
| Consumidors SMTP UC-049/058/080 del lliurament READY | múltiples fronts | **Pendent de determinar** per a notificació real; sense modificar aquests fronts |

Els blobs de `sif/` de creació moderna no es promocionen des de la còpia PAY de `codi-drive`, que no té una estructura SIF homòloga. Per als fitxers d'INTRANET s'han confrontat versions amb (diferents SHA; no implica error); les millores de seguretat i el tombstone 410 prevalen sobre qualsevol versió llegada. Es manté la procedència #1170/#1177/#1289/#1361.