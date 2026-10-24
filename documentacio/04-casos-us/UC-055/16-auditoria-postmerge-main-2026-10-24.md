> **TANCAMENT DE DESENVOLUPAMENT POSTMERGE · 24/10/2026 (VIGENT):** [PR #1289](https://github.com/orgmeriemprismacat-del/verifactu/pull/1289) **FUSIONADA A MAIN**, merge `3d3af05f6bf6c7c279482d04512f7a5d4e3e6875`. El codi UC-055 de PDF+QR, metadades/cua, recuperació i descàrrega signada ja estava integrat per #1170/#1177; el guard de disponibilitat `CREATED`→NO descarregable, els runners i el workflow queden integrats per #1289. **SUPERADA PER #1289** tota frase inferior que situï aquesta correcció exclusivament en draft. Els resultats 78/78 són de PHP local aïllat i NO de GitHub Actions, MySQL ni PAY-DEV. **IMPLEMENTAT A MAIN (desenvolupament); NO VERIFICAT en hosting ni DESPLEGAT.** Checklist i proves pendents a [#1087](https://github.com/orgmeriemprismacat-del/verifactu/issues/1087); crash físic #696 ajornat explícitament. Cap flag, FTP, migració de BD, enviament SMTP o AEAT per aquesta integració.

---

> **ADDENDA DE IMPLEMENTACIÓ I QA · 24/10/2026, HEAD DE LA PR #1289 (vigent en aquesta branca).** Aquest addendum **SUPERa** les referències de sota a «només regressió privada» i «tres runners no executats». No esborra l'històric del primer tall.
>
> **Defecte de runtime descobert i corregit:** `sif/src/Service/InvoiceBeforePaymentDocumentProjectionService.php` de `main@62755589` permetia `ESTAT=CREATED` com a `download_available=true`/document públic `READY`, tant quan el `document_job` figurava `COMPLETED` com sense job (fallback històric). Contradiu `InvoiceDocumentAccessService::download()`, que només autoritza `READY|ARCHIVED`. La classe original tenia blob `bed0302d5c4c4764eb4eb6b6627ad2b58ec286a4`; correcció en branca blob **`a911b34cc7cab6554ebdd46532ea96232f361daa`**, únicament canvi de les dues allowlists i comentaris. El cas CREATED només conserva el seu estat i no exposa ID descarregable; `COMPLETED` incompatible resulta `ERROR`. Es preserva la compatibilitat de `READY/ARCHIVED`.
>
> **Regressió nova:** `sif/tests/run-uc055-document-availability-no-db.php@05fce18b5f9e45ba4b3b494107cc79b3a9e7f4fc`; **19/19 PASS**. Amb la guarda antiga, cas «completed CREATED must not publish» reproduïa un **FAIL esperat** (exit 255, fals `READY`). La versió corregida passa sense PDO. El workflow `.github/workflows/uc055-document-boundaries.yml` inclou el nou servei i runner a triggers/lint/execució.
>
> **PROVES PHP EXECUTADES ARA, en entorn local de fonts aïllades (PHP 8.4.24): 78/78 PASS**, sumant:
> - metadades `run-uc055-document-metadata-no-db.php` **15/15**;
> - cua `run-uc055-document-queue-no-db.php` **29/29**;
> - productor→cua `run-uc055-invoice-queue-no-db.php` **5/5**;
> - lectura privada `run-uc055-private-read-no-db.php` **10/10**;
> - projecció disponible `run-uc055-document-availability-no-db.php` **19/19**.
>
> Els cinc **runners coincideixen byte a byte amb els blobs Git publicats**. El mini-checkout local no és un checkout complet del repositori: s'han inclòs els fitxers PHP de runtime indispensables; tots els executats comparats amb Git tenen SHA exacte, **excepte `DocumentJobRepository`, reconstruït selectivament amb els sis mètodes utilitzats pels dos runners de cua**. Els sis blocs de mètode s'han comparat textualment amb `main` mitjançant longitud i checksum FNV1a32 (tots iguals); no es proclama un blob complet exactament idèntic. No hi ha MySQL real, HTTP real, PDF+QR òptic, concurrència en servidor, SMTP, AEAT ni deploy. PHP lint dels cinc runners PASS. Evidència detallada: `documentacio/05-proves-i-evidencies/UC-055/2026-10-24-main-postmerge-static.json`.
>
> **Productors/consumidors verificats estàticament:** `InvoiceService::issueInvoice` crida `withPdfJob` dins la transacció fiscal (també replays); els endpoints SIF `factures/issue.php`, `before-payment.php`, `rectify.php`, i serveis `ManualCourseInvoiceService`/`RedsysCourseInvoiceService` consumeixen aquesta emissió central. El servei UC-004 addicional només fa `ensurePdf` idempotent. `factures/before-payment-document.php` presenta el status i valida el download; `documents/download.php` aplica HMAC/ACL/verificació; la ruta INTRANET `sifDocument.php` queda gate-OFF i `descarregaFactura.php` retorna 410. `ManualCourseReceiptMailComposer` retorna `attachments=[]` i **no** acredita cap adjunt documental lliurat. Les notificacions documentals d'UC-049/058/080 i el hosting són dependències de QA, no una segona implementació fiscal.
>
> **Desenvolupament UC-055 en aquest perímetre:** codi principal integrat a `main` per #1170/#1177; correcció del consumidor i suite complementària **implementades únicament en #1289**, no fusionades. A falta de merge autoritzat i verificació E2E/entorn, **NO CERTIFICADA GLOBALMENT / NO DESPLEGADA**. Crash #696 expressament ajornat; ni FTP ni migracions ni flags.

---

# UC-055/16 — Auditoria de consolidació postmerge (24/10/2026)

**Repositori:** `orgmeriemprismacat-del/verifactu` · **baseline congelat:** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74` · **perímetre:** metadades i cua de documents fiscals, producció de PDF/QR immutable, custòdia, recuperació i descàrrega documental SIF/INTRANET. No s'ha auditat tot el catàleg de UC externes ni s'ha desplegat res.

**Conclusió de desenvolupament delimitat:** els components principals del circuit UC-055 són **integrats a main** mitjançant #1170 (PDF/QR/worker/custòdia) i #1177 (metadades, jobs, lector, identificador i HTTP). No s'ha demostrat un defecte de runtime nou en aquest tall estàtic; no s'han promocionat versions antigues de serveis. Es promociona selectivament **una regressió de lectura privada no present a main** des de #1084 i s'afegeix al workflow existent. **NO-GO de verificació conjunta, activació i desplegament**, per manca de suites natives de checkout, MySQL/HTTP, hosting, QR òptic final i comprovacions d'entorn. Cap estat de branch implica GO.

## 1. Governança, decisions, SHA i PR

Consultats `AGENTS.md`, `README.md`, `sif/README.md`, `documentacio/README.md`, `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, `DEC-UC078-FORMATS-2026-10-16.md`, `DEC-PDF-QR-FINAL-2026-10-12.md` i `DECISIO-RECUPERACIO-PDF-IMMUTABLE-2026-10-12.md`.

- **#1170 MERGED:** head `8f647addb9b88fbb18e38e137e0eaeff656d78fd`; merge `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`. Recorregut PDF/QR i custòdia, amb propietat procedent de #928/#977.
- **#1177 MERGED:** head `3f8c4efcb4c92d2fd4a527bbe7f4b745937983c2`; merge `1a584036647f73aec9477973264df85e5ef63125`. Lectura privada, metadata/job, HMAC i manifest, procedents de #876/#921/#923.
- **#939 MERGED:** read/intranet i lector documental complementari; no duplicar el seu perímetre d'UC-001/007.
- **#921** (`03bbf3122e70276e4798b37efebd0df125d1c842`), **#923** (`e796bad8557d973b82c85a8d98907a839909090c`), **#876** (`c66b915bb428015c4d911475480b60a45ce53aec`), **#928** (`506f6d25b92eb65c5e8e3961ee47e883cdc7b0d7`): tancades sense merge directe, **no significa absent**.
- **#1084:** `integration/uc055-pdf-qr-custody-20261017@126c51fb8fabb55500e1e4dc282e6fe2ddee5e97`, encara OPEN/DRAFT, **candidata històrica no fusionada**: múltiples blobs allí difereixen dels posteriors de main; **no fusionar literalment**.
- **#1087:** seguiment expressament ajornat de QA d'entorn, incloent prova física de caiguda #696.
- **Decisió vigent:** destinatari **PDF amb QR incorporat**; XML de registre AEAT per canal diferent. No s'activa Facturae/XML de destinatari ni QR PNG descarregable autònom. Els formats històrics de taula no són autorització de noves vies de publicació. Els antecedents que descriuen «#921 només en branca» queden **SUPERATS PER #1177** respecte de codi integrat, no de proves.

## 2. Recorregut real i frontera

1. **Emissió fiscal SIF:** els productors de factura han de persistir el registre fiscal i encarregar `document_job` PDF idempotent dins la seva transacció d'emissió. Per a la via «factura abans de pagar», `InvoiceBeforePaymentDocumentQueueService::ensurePdf` és un consumidor específic; no s'ha de confondre la seva transacció amb una demostració E2E de tots els productors. `InvoiceDocumentSnapshotRepository::loadFrozen` revalida la factura i l'ALTA immutable, el hash, identitat fiscal i rectificació.
2. **Persistència i idempotència:** `DocumentJobRepository` escriu/consulta `document_job`, valida tipus/versió/clau/UUID/estat/id, usa lock i gestiona col·lisió d'unicitat sense apropiar-se d'una clau d'una altra factura. Rebutja `PDO::prepare/execute` falsos i IDs no positius. `ERROR` terminal no torna a `PENDING` automàticament.
3. **Execució document:** `sif/scripts/run-document-worker.php` és CLI i processa **només PDF**. Abans de connectar-se a SQL construeix `PrivateDocumentWriter` amb arrel privada fora del DocumentRoot. `FiscalDocumentJobProcessor` reclama `PENDING/RETRY`, controla leases i `PROCESSING`, valida snapshot i renderitza amb `VerifactuFiscalPdfRenderer` (URL fiscal, QR intern, PDF mínim vàlid). Els documents no buits es publiquen amb clau immutable; no substituir fitxers existents.
4. **Commit documental:** `DocumentRepository::registerDocument` persisteix `factura_documents` (path, SHA-256, tipus, estat) amb `READY`, i el job passa a `COMPLETED` transaccionalment, després de verificar custòdia i propietat del job. Error → `RETRY` amb retard o `ERROR` terminal i incidència. No reemetre factura ni nou cobrament.
5. **Recuperació:** `FiscalDocumentJobProcessor` prioritza els bytes físics originals verificats, fins i tot amb lease expirada/últim intent. `InvoicePdfJobRecoveryService` ofereix backfill separat sota lock només d'ALTA elegible sense PDF/job (CLI `recover-missing-pdf-jobs.php`, mode dry-run per defecte, `--apply --confirm-env` explícits). No s'ha executat.
6. **Lectura interna:** `POST /api/documents/download.php` comprova mètode/128 KiB, autentica HMAC i anti-replay abans de parsejar `document_id`; `DocumentDownloadId` exigeix ID canònic. `InternalInvoiceScopeResolver` i `InvoiceDocumentAccessService` comproven actor, factura, relacions i `canDownload` abans de tocar bytes; només `READY/ARCHIVED`. `PrivateDocumentStore` valida arrel, symlink, fitxer no buit, mida i SHA-256, i audita accés en `fiscal_document_access`.
7. **Consumidor INTRANET:** `intranet/ajax/alumnes/sifDocument.php` està gate-OFF per `SIF_UC080_DOCUMENT_ENABLED`; autentica sessió, valida entrada i usa `intranet/SifInternalDocumentClient.php` signat cap al SIF. `intranet/ajax/alumnes/descarregaFactura.php` torna 410: no recuperar render legacy. L'accés/document disponible **no equival** a enviament SMTP ni notificació lliurada. Les decisions de comunicació UC-049/058/080 i activació són de fronts propis.

**Errors observats en el codi:** mètode 405; cos massa gran 413; identitat ID invàlida 422 després de signatura; manca ACL 403; inexistència 404; hash inconsistent 409; fitxer absent/no READY/SQL/worker 503; error documental amb retry/terminal i incidència. `READY` no es dedueix de `CREATED`, d'un correu ni de tenir ID. El `SIF_DOCUMENT_ROOT` incorrecte falla abans de reclamar un job.

## 3. Comparació de fitxers i procedència

| Fitxer canònic (prefix `sif/` tret quan indiqui un altre canal) | Origen/referent | Classificació a main@62755589 | Acció |
| --- | --- | --- | --- |
| `src/Repository/DocumentRepository.php` `adfc5aeb...` | #921 mateix blob | **Ja consolidat** | Preservat |
| `src/Repository/DocumentJobRepository.php` `315c94c9...` | #921 mateix blob | **Ja consolidat** | Preservat |
| `src/Service/DocumentDownloadId.php` `cf176e66...` | #923 mateix blob | **Ja consolidat** | Preservat |
| `public/api/documents/download.php` `ac730efb...` | #923 mateix blob | **Ja consolidat** | Preservat |
| `scripts/run-document-worker.php` `adfe7bc0...` | #928 mateix blob | **Ja consolidat** | Preservat |
| `src/Service/FiscalDocumentJobProcessor.php` `9092da23...` | #1170; #1084 anterior | **Adaptat / ja integrat** | No revertir a #1084 |
| `src/Service/PrivateDocumentWriter.php` `7f571161...` | #1170; #1084 anterior | **Adaptat / ja integrat** | No revertir a #1084 |
| `src/Service/VerifactuFiscalPdfRenderer.php` `540bee64...` | #1170; #1084 anterior | **Adaptat / ja integrat** | No revertir a #1084 |
| `src/Service/PrivateDocumentStore.php` `b07c8d0b...` | #876 mateix blob | **Ja consolidat** | Preservat |
| `src/Service/InvoiceDocumentAccessService.php` `b9d7641f...` | #1170; #1084 anterior | **Adaptat / ja integrat** | Preservat |
| `src/Service/InvoicePdfJobRecoveryService.php` `46774a52...` | #1170; #1084 anterior | **Adaptat / ja integrat** | Preservat |
| `config/pay-domain-deployment.json` `efda9d2e...` | #923/#1177 i evolució posterior de manifest | **Adaptat / ja integrat** | No importar manifest #1084 |
| `tests/run-uc055-document-metadata-no-db.php` `049a211e...` | #921 mateix blob | **Ja consolidat** | Preservat |
| `tests/run-uc055-document-queue-no-db.php` `766e4bc4...` | #921 mateix blob | **Ja consolidat** | Preservat |
| `tests/run-uc055-invoice-queue-no-db.php` `b31419c2...` | #921 mateix blob | **Ja consolidat** | Preservat |
| `tests/run-uc055-private-read-no-db.php` `6550524b...` | #1084, absent a main base | **Pendent de promoció → PROMOCIONAT EN AQUESTA BRANCA** | Copiat per blob exacte + workflow ampliat; sense tocar reader |
| `intranet/SifInternalDocumentClient.php` `319f0d42...` | `codi-drive/intranet-actual/SifInternalDocumentClient.php` `5e2d48ae...` | **Adaptat** amb guard de canal i mida; no igual vol dir millor integració, no error | No copiar origen |
| `intranet/ajax/alumnes/sifDocument.php` `d25ced18...` | `codi-drive/intranet-actual/ajax/alumnes/sifDocument.php` `a3983004...` | **Adaptat**: autenticació actual, IDs estrictes i límit body | No restaurar `chdir`/sessió antiga |
| `intranet/ajax/alumnes/descarregaFactura.php` `a5c495f4...` | vies PDF legacy `original/intranet/` / `codi-drive/` | **Substituït/retirat** (410) | No generar un PDF nou |
| Fitxes històriques, XML/PNG autònoms i cobertura de comunicacions | `original/`, `codi-drive/` i #1084 | **Pendent de determinar per altra UC; fora de la promoció UC-055** | No restablir codi fiscal antic |

La comparació ha estat **selectiva per fitxers del recorregut**, no una certificació de tots els directoris `codi-drive/`/`original/`. El `original/intranet/alumnes-factura.php` és consulta UI antiga i no implementa custòdia fiscal immutable. Es preserva l'històric, sense tocar cap fitxer font.

## 4. Proves, resultats i límits

- **PASS revisió estàtica 19/19**: controls inspeccionats sobre contingut real del SHA de main (tipus PDF del worker; root pre-SQL; lock i transacció READY/COMPLETED; recuperació immutabilitat; identitat idempotent; `ERROR` terminal; bytes buits; PDO fals; symlinks; PDF+QR i EOF; POST/128 KiB; HMAC abans del parse; ACL abans dels bytes; READY/ARCHIVED; hash lector; gate INTRANET; 410 legacy; manifest). Evidència `documentacio/05-proves-i-evidencies/UC-055/2026-10-24-main-postmerge-static.json`. Són comprovacions textuals estructurals, **no invocació funcional PHP per aquests 19 controls separats**.
- **PASS històric, no reexecutat ara:** #921 **49/49** proves PHP sobre els blobs del front propietari; #1084 **10/10** lector privat sobre blob font. #1177 incorpora runners propis i documenta altres PASS històrics de #876/#923. Aquests PASS **no** es transfereixen com a PASS del nou HEAD.
- **PASS local PHP 8.4.24, 10/10 comprovacions reals de lectura privada** en fixture aïllada: `run-uc055-private-read-no-db.php@6550524b`, `PrivateDocumentStore.php@b07c8d0b`, `SifException.php@666b776e`. Els **tres blobs s'han contrastat amb `git hash-object` i coincideixen exactament** amb la font GitHub; `php -l` 3/3 PASS; execució 10/10 PASS (relatiu/absolut, buit, absent, hash, path traversal, symlink i oversize). Bootstrap PSR-4 local mínim, sense BD; **no equival a executar tot el checkout**, a HTTP ni a les altres suites. Registre a la mateixa evidència JSON.
- **NO EXECUTAT ara:** els altres tres runners de metadades/cua/productor al checkout complet, tests de seguretat de descàrrega, MySQL8 amb concurrència/locks, QR òptic del PDF custodiat final, crida HTTP real HMAC+anti-replay+ACL, comprovació de permisos/custòdia efectiva, cron/retry simultani, SMTP/AEAT, entorns PAY DEV/TEST/PRE/PROD. L'entorn de treball no disposa de checkout privat executable amb dependències; no inferir PASS per un test versionat. GitHub Actions històric amb jobs sense passos no acredita resultat PHP.
- **AJORNAT EXPRESSAMENT:** prova de crash físic #696; no executar sense entorn TEST exclusiu i autorització. No executar suites que resetegen BDs compartides.

### Verificació posterior, fora d'aquest lot

En PAY-DEV/TEST autoritzats: confirmar root fora DocumentRoot, realpath/symlinks i modes 0700/0600; dependències PDF/QR/CLI i PHP; BD aïllada i schema del `document_job`/`factura_documents`; factura sintètica original i rectificativa → un job → PDF publicat → READY/COMPLETED → bytes/hash intactes i QR llegible per lector independent; retries, dues instàncies de worker, errors terminals, HMAC/anti-replay/rols/clients; comprovació de notificació només després de READY. No activar XML/QR de destinatari, flags, FTP, migracions, SMTP o AEAT reals per aquesta auditoria.

## 5. Decisió sobre promoció i estat final

**Sense canvis en serveis fiscals** perquè els blobs de #1170/#1177 són efectivament presents a main i no hi ha defecte de codi reproduït que justifiqui una implementació competidora. **Canvi additiu**: importar només `run-uc055-private-read-no-db.php` exactament de #1084, ampliar `.github/workflows/uc055-document-boundaries.yml` i publicar aquesta revalidació i evidència. #1084 és històric; el seu delta funcional està substituït per integracions posteriors i no s'ha de fusionar tal qual. No s'atribueix a aquesta PR cap nou GO d'execució.

**Estats**: DOCUMENTAT = sí (aquesta branca); IMPLEMENTAT codi base UC-055 = sí a `main@62755589` per dependències integrades; PROMOCIÓ DEL TEST COMPLEMENTARI = en aquesta branca fins a merge autoritzat; PROVAT conjunt exactament en aquest SHA = no acreditat; VERIFICAT al hosting = no; DESPLEGAT = no acreditat. **UC-055 global NO certificada**. Seguiment d'entorn: #1087. No merge, desplegament, FTP, DDL, SQL, secrets ni activació de flags.
