# UC-036 — Auditoria executiva de codi, documentació i consolidació

**Tall consultat:** `main@6f72def5b5b638e0582733a174190da7717bd9c6` (15/10/2026). **Font:** repositori `orgmeriemprismacat-del/verifactu`; lectura de `AGENTS.md`, protocol DEC-GOV-2026-10-11-01, decisions, fitxa/UML històrics, codi, codi-drive, original i PR. **Estat:** correcció limitada en branca `audit/uc036-document-boundary-20261015`; resta **PARCIAL / NO-GO**. No s'ha fusionat, desplegat, habilitat cap flag, executat cap migració ni tocat cap BD fiscal.

## 1. Jerarquia i decisions

1. **DEC-DOC-PDF-2026-10-12-01** — `00-control/01-governanca/DECISIO-PDF-EMISSIO-TRANSVERSAL-2026-10-12.md`: productor de `document_job` PDF dins la transacció de l'emissió SIF, clau `UUID_FACTURA + PDF + GENERATOR_VERSION`, recuperació idempotent sense reemetre fiscalment. L'estat «només en branca» del text de decisió és històric: **PR #682 ja fusionada**, codi present al SHA revisat. No acredita entorn.
2. **DEC-DOC-2026-10-12-01** — `00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md`: el QR s'ha de recuperar per lectura independent dels bytes **del PDF final**, no només del PNG generat. Sense lectura del PDF real i eines reals no hi ha PASS/GO. PR #683 fusionada; evidència d'hosting encara no constatada.
3. **DEC-GOV-2026-10-11-01**: cada canvi aprovat i desplegament requereix registre i autorització, independent de l'existència de codi.
4. `documentacio/05-bases-de-dades/AUDITORIA-FORMATS-I-CUSTODIA-RECTIFICATIVES-2026-10-10.md` és **proposta històrica, no decisió aprovada** per crear XML Facturae, QR PNG independent, rutes noves d'ordinàries/rectificatives o migrar fitxers. Cap d'aquestes operacions es promou aquí.

**SUPERADA PER aquesta revalidació de codi:** la frase de la fitxa i UML històrics UC-036 que només existia `DocumentRepository` i faltaven generador, worker i descàrrega. Els textos històrics es conserven sense modificar-los. La nova classificació és **PDF integrat tècnicament / XML de factura i QR separat sense productor acreditat / canals-entorn pendents de validar**.

## 2. Recorregut real contrastat a main

```mermaid
flowchart TD
    A[UC-001/004/005 · emissió SIF validada] --> B[InvoiceService · transacció fiscal]
    B --> C[Factura i registre ALTA immutable]
    B --> D[DocumentJobRepository.ensurePending PDF]
    D --> E[COMMIT]
    E --> F[run-document-worker.php CLI · filtre PDF]
    F --> G[FiscalDocumentJobProcessor · claim i snapshot ALTA]
    G --> H[VerifactuFiscalPdfRenderer · URL QR i PDF]
    H --> I[PrivateDocumentWriter · clau privada, SHA-256]
    I --> J[DocumentRepository · factura_documents READY]
    J --> K[document_job COMPLETED]
    K --> L[UC-007 · consulta de metadades/status]
    L --> M[Intranet sifDocument.php POST]
    M --> N[API SIF documents/download.php · HMAC i scope]
    N --> O[UC-080 · autorització FULL i lectura/hash]
    O --> P[fiscal_document_access i bytes protegits]
    G --> Q{Error?}
    Q --> R[RETRY / ERROR, incidència terminal]
    R --> S[Conservar factura, no reemetre]
```

### Escriptura, sortida i recuperació

- **Productor:** `sif/src/Service/InvoiceService.php::withPdfJob` i `InvoiceBeforePaymentService` (UC-004), a partir de l'emissió fiscal autoritzada, no de l'estat de la pàgina. `DocumentJobRepository::ensurePending` és idempotent dins la transacció; si falla l'outbox d'una nova emissió es desfà el commit d'aquella emissió. Una fallada posterior de render/custòdia no desfà una factura ja emesa ni crea una altra factura.
- **Consumidor:** `sif/scripts/run-document-worker.php` és CLI; filtra expressament `PDF`, usa `FiscalDocumentJobProcessor`, `InvoiceDocumentSnapshotRepository::loadFrozen`, `VerifactuFiscalPdfRenderer`, `AeatInvoiceQrUrlBuilder`, `PrivateDocumentWriter` i `DocumentRepository`. Només el snapshot congelat/validat pot nodrir els bytes. El QR PNG és **intern al PDF** i no és evidència d'un fitxer QR independent.
- **Persistència:** `factura`, `factura_registres` i `fiscal_queue` pertanyen a emissió/AEAT; la UC documental utilitza `document_job` i `factura_documents` amb clau de custòdia, hash i estats; `fiscal_document_access` registra lliurament/denegació. `DocumentRepository::registerDocument` escriu metadata: per si sola no publica bytes. `aeat_submission_attempt` i `EvidenceStore` no són el document PDF del receptor.
- **Fallades:** `FiscalDocumentJobProcessor` reclama un job i, en error, conserva `RETRY` amb ajornament o `ERROR` terminal, amb incidència `DOCUMENT_JOB_EXHAUSTED`. Si cau després de publicar bytes i abans del commit del job, comprova clau/hash existents i reutilitza bytes immutables; també reconcilia intent final exhaurit sense tornar a renderitzar. Els bloquejos/versionat d'intent eviten completar un lease obsolet.
- **Recuperació d'outbox absent:** `sif/scripts/recover-missing-pdf-jobs.php` és **DRY_RUN per defecte**; `--apply --confirm-env` no s'executa en aquesta auditoria. `InvoicePdfJobRecoveryService` exclou històrics i factures sense ALTA congelada; un job `ERROR` existent exigeix tractament independent, no una segona factura.
- **Lectura:** `sif/src/Service/InvoiceQueryService.php` exposa metadata i `pdf_status`, sota política de visibilitat. `intranet/js/alumnes-factura.js` pot invocar `ajax/alumnes/sifDocument.php` per la consulta; aquest proxy exigeix `SIF_UC080_DOCUMENT_ENABLED=1`, sessió, protecció d'origen, ID estricte i `SifInternalDocumentClient` amb HMAC. L'endpoint PAY `POST /api/documents/download.php` autentica petició signada i antireplay, resol `invoice_scope`, consulta factura/relacions i `InvoiceDocumentAccessService` exigeix `FULL`, lectura des d'emmagatzematge privat amb hash correcte i event `fiscal_document_access` (`DENIED`, `FAILED`, `ALLOWED`). `ALLOWED` significa bytes autoritzats preparats, no prova de recepció íntegra ni lectura humana.
- **Notificacions:** la generació PDF i la descàrrega no demostren una notificació automàtica al receptor. Els productors/consumidors de correu d'UC-049 s'han de verificar separadament abans de prometre remissió; no incorporar un SMTP directe al worker ni enviar abans de `READY`.

### Límits de format

| Tipus | Capacitat contrastada al SHA | Límit |
|---|---|---|
| PDF fiscal amb QR incrustat | Renderer, job PDF, custòdia privada, SHA-256 i accés autenticat **integrats a main** | Lectura òptica del PDF final, dades rectificatives, run cron, permisos i E2E no validats aquí |
| PNG QR com a document independent | `DocumentJobRepository` accepta tipus `QR` i el renderer PDF genera un PNG intern | **No s'ha localitzat un consumidor/renderitzador publicat** per produir un `factura_documents` QR independent |
| XML de factura electrònica destinatari | Repositoris/cua i descàrrega admeten `XML` si està custodiat | **No hi ha productor executat/format Facturae aprovat comprovat**. `Aeat/XmlCodec.php` és transport AEAT, no aquest producte |
| XML de registre AEAT | `XmlCodec` i ruta de transport/evidència AEAT | Fora d'aquesta generació de document de receptor; UC-009 |

## 3. Bug reproduïble per revisió de codi i correcció limitada

Al tall, `sif/public/api/documents/download.php` feia `(int) ($payload['document_id'] ?? 0)` abans de validar. Això convertia per exemple `"1abc"`, `1.5` o `true` en `1`, malgrat que el proxy intranet ja els rebutjava. És una **acceptació inconsistent de la frontera HTTP**; no hem afirmat explotació efectiva d'accés perquè la política `FULL`, HMAC i comprovació de hash continuen aplicant-se.

**En aquesta branca**, `DocumentDownloadId::fromJson` rebutja tipus diferents d'enter o cadena decimal canònica, zeros, signes, espais, zeros inicials, desbordaments i floats. Màxim: `2147483647`; errors HTTP 422 mitjançant `SifException::validation`. `download.php` crida aquesta validació *abans* d'anar a `InvoiceDocumentAccessService`. No modifica cap via de registre fiscal, migració ni política d'accés. Test pur: `sif/tests/run-uc036-document-id-pure.php`.

## 4. Comparació amb codi-drive i original — disposició

| Fitxer / família | Classificació | Motiu / dependència |
|---|---|---|
| `sif/src/Service/InvoiceService.php`, `InvoiceBeforePaymentService.php` | **Ja consolidat** | PR #682 integrada; outbox PDF fiscal; no reimplementar |
| `sif/src/Repository/DocumentJobRepository.php`, `FiscalDocumentJobProcessor.php`, `sif/scripts/run-document-worker.php` | **Ja consolidat (PDF)** | #579 integració del filtre PDF; #517 tancada sense merge, no restaurar worker sense filtre |
| `sif/src/Service/VerifactuFiscalPdfRenderer.php`, `AeatInvoiceQrUrlBuilder.php`, `PrivateDocumentWriter.php`, `DocumentRepository.php` | **Ja consolidat** | PR #188, #485, #490, #493, #680, #683 i #692 (segons fitxer) i revisions posteriors; la divergència de versions és evolució, no error automàtic |
| `sif/src/Service/PrivateDocumentStore.php` | **Ja consolidat; dependent** | Ja verifica fitxer i hash; **PR #876** el modifica. No obrir implementació competidora |
| `sif/public/api/documents/download.php` | **Adaptat en aquesta branca** | Eliminar coercció permissiva de `document_id`; preserva HMAC, scope i custòdia |
| `sif/src/Service/DocumentDownloadId.php` i test UC-036 | **Adaptat / nou** | Política de validació estricta, test sense dades |
| `intranet/SifInternalDocumentClient.php`, `intranet/ajax/alumnes/sifDocument.php` | **Ja consolidat** respecte de `codi-drive/intranet-actual/` | Main inclou `Uc001ReadChannelGate`, límit de mida/redirect, context i IDs estrictes; no retrocedir a l'origen |
| `intranet/ajax/alumnes/sifFactures.php`, `intranet/js/alumnes-factura.js` | **Ja adaptat, revisió compartida** | Consulta/proxy real. **PR #876** modifica la primera i treballa l'accés; no duplicar els seus canvis |
| `original/intranet/ajax/alumnes/descarregaFactura.php` i `codi-drive/intranet-actual/ajax/alumnes/descarregaFactura.php` | **Substituït per al document SIF immutable** | La generació sobre dades legacy actuals no és una font segura d'artefacte fiscal; no promocionar |
| Renderer/worker `QR` independent; format/renderer XML destinatari | **Pendent de determinar i de decisió** | No copiar XML AEAT com a Facturae, ni inventar camp/formats o noves rutes físiques |
| Fitxa/UML `documentacio-pendent-validacio` de UC-036 | **Històric conservat — SUPERADA PER** aquesta auditoria i PR #188/#579/#682 | No promocionar sense revalidar ni esborrar els antecedents |

## 5. PR i solapaments

- Integrades: [#188](https://github.com/orgmeriemprismacat-del/verifactu/pull/188), [#579](https://github.com/orgmeriemprismacat-del/verifactu/pull/579), [#682](https://github.com/orgmeriemprismacat-del/verifactu/pull/682), [#683](https://github.com/orgmeriemprismacat-del/verifactu/pull/683) i les PR de compatibilitat/QR citades. **#517, #518, #523 i #816 no estan fusionades**; #519 sí que incorpora documentació d'#518, però això no integra la seva branca.
- **#876 oberta**, modificant `sif/src/Service/PrivateDocumentStore.php` i `intranet/ajax/alumnes/sifFactures.php`; qualsevol defecte de lectura i projecció detectat en aquests fitxers s'ha de provar i corregir en aquell front. **#871 oberta**, inclou via de factura abans de cobrar: no modificar `intranet/ajax/alumnes/generaFacturaElectronica_Factures.php` ni `InvoiceBeforePaymentServerPayloadAssembler.php` aquí.
- Aquesta branca només toca el parser de l'entrada SIF, un test pur i el dossier específic UC-036; **cap merge automàtic**.

## 6. Estat de proves

- **Revisió estàtica:** l'endpoint usava coerció a enter; classe nova mapejada per `sif/src/autoload.php`; worker filtra `PDF`; persistència i recuperació localitzades. Lectura de fitxers no és prova de comportament al servidor.
- **Prova PHP pura executada sobre còpies de bytes idèntics (SHA Git blob contrastat):** 27 casos **PASS, 0 FAIL**, inclosos floats, booleans, arrays, strings malformats, overflow, límits i JSON descodificat. `php -l` del parser i runner: PASS. Evidència detallada al document adjacent.
- **NO EXECUTAT:** suite completa `sif/tests/run-tests.php` (reinicialitza BD de test), tests MySQL d'integració, HTTP end-to-end HMAC + permisos, camp de rectificatives/Facturae, lector òptic de PDF final al hosting, web/intranet real, restauració/recovery, scheduler, SMTP i AEAT. No hi ha credencials ni autorització per operar aquests entorns.

## 7. Pendents de decisió, codi i proves d'entorn

1. **Decisió funcional pendent:** cal PNG QR independent? quin XML de factura (`Facturae`/altre), per quin destinatari i amb quina versió/validació? Fins que s'aprovi, no activar jobs `XML` o `QR` ni desar l'XML AEAT com a document de destinatari. Els jobs d'aquests tipus eventualment pendents exigeixen inventari/tractament específic, no adjudicar-los al worker PDF.
2. **Validació documental/fiscal:** imports, tipus i rectificatives, dades congelades, validació òptica QR del PDF final segons DEC-DOC-2026-10-12-01; no declarar com a suport aprovat de F3/R2/R5 contra el validador vigent. L'estat F2 resta separat segons decisions fiscals.
3. **Configuració:** `SIF_DOCUMENT_ROOT` privat, permisos i separació de `public/`; claus signades i destinació del proxy, `SIF_UC080_DOCUMENT_ENABLED` **no activat aquí**; binaris `pdfinfo`, `pdfimages`, `pdftoppm`, `zbarimg`, motor PDF i codificador QR reals. Verificar cron/supervisor i runbook de recuperació. Entorns WEB/PAY/INTRA independents.
4. **Dades:** inventari de `document_job`, `factura_documents`, fitxers i hashes privats sense mutar; no reinterpretar històrics; contrastar dates i versions desplegades, `fact_rels` i drets `FULL` d'un receptor vs participant de grup.
5. **Acceptació E2E:** emissió i rollback atòmic, reintents concurrents/crash entre fitxer i SQL, accés aliè/denegat auditat, hash incorrecte, fitxer absent, permisos, PDF multipàgina, rectificatives R1 I/S, contingut QR final real, comunicació només després de READY. No crear ni enviar factures fiscals des d'aquesta auditoria.

**Resultat:** codi PDF i accés ja integrats al baseline, millora estricta d'entrada proposada en PR nova; **UC-036 NO completada / NO-GO** mentre l'abast XML/QR independent, dependències i verificació real no quedin resolts.
