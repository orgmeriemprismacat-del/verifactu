# UC-078 — tancament de DESENVOLUPAMENT del circuit documental intern (27/10/2026)

> **ADDENDA POSTMERGE 27/10/2026:** La classificació històrica «desenvolupament complet en branques» s'ha superat: [#1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) merge `b97250c3007ea6686fef71985165450e91dea53e` i [#1369](https://github.com/orgmeriemprismacat-del/verifactu/pull/1369) merge `3b9dadb5014a99cb8006ab7ed13ee553b8e04c01`. El circuit UC-078 intern ja és a main. [Dossier 24](24-integracio-main-2026-10-27.md) fixa el perímetre exacte i les proves d'entorn pendents. #1363 UC-080 global continua oberta i no hi ha desplegament.

 
> **ADDENDA DE TANCAMENT DE CODI — 27/10/2026:** La descàrrega, propietat d'UC-080 **#1363**, comprova ara tant la capçalera `%PDF-` com el marcador terminal `%%EOF` amb blancs finals opcionals abans d'auditar `ALLOWED`. Rebutja bytes truncats, XML/PNG mal etiquetats o revisions tallades sense canviar custòdia ni emissió. Blobs #1363: servei `138cf2ff6b9d8a08e5c61285a8f84256e4a7247a`, test `c63a28a166ce907083d9c8ea62338d81f56fb928`; test actualitzat a **35 assertions escrites**, sense execució completa acreditada. Predicate PHP 8.4.24: **7/7 PASS aïllats**, no E2E. Aquesta addenda **supera** els passatges històrics de validació només amb capçalera. Estat: **DESENVOLUPAMENT COMPLET DEL CODI INTERN EN MAIN + #1362 + #1363**, no integrat ni verificat en entorn; QA composta #1288 pendent.

> **ESTAT: DESENVOLUPAMENT FUNCIONAL PRINCIPAL COMPLET EN CODI, REPARTIT ENTRE MAIN I PRs DRAFT.** Aquesta etiqueta es refereix **només al circuit intern** de factura SIF en PDF amb QR, custòdia, recuperació, consulta i descàrrega signada amb auditoria. **NO ÉS** integració a `main`, validació amb MySQL/host real ni desplegament. La consideració de desenvolupament complet pressuposa incorporar els canvis aprovats de les PR propietàries després de revalidar els HEAD; no equival a GO de merge. Cap paquet de codi pendent identificat dins d'aquest perímetre en l'última auditoria de fonts; si una prova posterior revela un defecte, cal corregir-lo abans d'acceptació.

## Límits explícits del cas

- Contracte **DEC-UC078-FORMATS-2026-10-16-01**: el destinatari obté **un PDF fiscal amb QR incorporat**. XML només per AEAT, mai document Facturae destinatari ni QR PNG independent.
- Canal intern **INTRANET autenticada → SIF HMAC → document fiscal**; rol FULL derivat del servidor i identificador estricte. L'accés públic extern/autoservei d'alumnes, pagadors, receptors d'empreses i representants amb tokens revocables pertany a UC/decisions d'identitat i representació separades: **NO implementat ni aprovat per aquesta UC**.
- Els avisos SMTP/READY de UC-049/058 i altres orquestracions són consumers propis, no generadors de PDF del cas UC-078. Sense efectes reals de correu o AEAT.
- Simulació física de crash d'immobilitat #696: **AJORNADA EXPRESSAMENT**, no un requisit de codi nou a inventar.

## Inventari del circuit desenvolupat

| Tram funcional | Implementació canònica | Estat del codi |
| --- | --- | --- |
| Emissió i idempotència | `InvoiceService::withPdfJob`, `DocumentJobRepository`, registre de factura i PDF en la mateixa transacció | **MAIN** |
| Renderer fiscal, PDF amb QR integrat de 30–40 mm | `VerifactuFiscalPdfRenderer`, instantània fiscal congelada i comprovació `%PDF-` / `%%EOF` | **MAIN** |
| Worker i recuperació | `run-document-worker.php`, `FiscalDocumentJobProcessor`, `InvoicePdfJobRecoveryService`; root privat i reutilització dels bytes publicats | **MAIN** |
| Custòdia i metadades READY | `PrivateDocumentWriter`, `PrivateDocumentStore`, `DocumentRepository`; SHA-256 i symlink/path denial | **MAIN** |
| Projecció i consulta | `InvoiceBeforePaymentDocumentProjectionService`, UI INTRANET i document ID `READY/ARCHIVED` | **MAIN** (#1289/#1360/#1361), enduriments UI de **#1363 DRAFT** |
| Canal descarregable privat | `intranet/ajax/alumnes/sifDocument.php`, `SifInternalDocumentClient.php`, POST HMAC a `sif/public/api/documents/download.php` | **MAIN** funcional + enduriments **#1363 DRAFT** |
| Política de receptor i tipus | `ResolvedDocumentAuthorizationPolicy.php@4044d82d5f908e7110de404be353c1b9c7ea6cdc`: PDF-only, igualtat UUID factura/document, `FULL` estricte, `MINIMAL` i àlies/coercions denegats | **#1362 DRAFT**, NO MAIN |
| Auditoria i anti-replay | `InvoiceDocumentAccessService`, `FiscalDocumentAccessRepository`, `InternalApiRequestRepository`, `SifAuditEventRepository` (inclou denegacions sense UUID fiscal fiable) | **#1363 DRAFT**, NO MAIN |
| Bytes PDF verificats abans d'ALLOWED | `InvoiceDocumentAccessService` rebutja contingut custodiat que no comenci per `%PDF-`, audita `FAILED/PDF_SIGNATURE_INVALID` i retorna 409; sense canviar bytes ni factura | **#1363 DRAFT**, nou guard byte-idèntic verificat |
| Retirada legacy | `intranet/ajax/alumnes/descarregaFactura.php` tombstone 410; cap nou Dompdf mutable | **MAIN** |
| Lliurament release | `sif/config/pay-domain-deployment.json` inclou política/repositoris/workers i adaptadors | **MAIN**, no cal DDL nou per al guard |

**Separació de codi:** la política PDF/UUID i la QA de tipus són propietat de [#1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362), la durabilitat de descàrrega/auditoria i el control de bytes són propietat de [#1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363), i els 18 runners + scripts de preflight compost són propietat de [#1288](https://github.com/orgmeriemprismacat-del/verifactu/pull/1288). La branca `qa/uc078-uc080-1288-composed-20261027` és **NOMÉS PROVES**, no una quarta PR de runtime ni font de producció.

## Resultat de revisió de desenvolupament

- Inspecció estàtica sobre blobs exactes de GitHub de `main`, #1362 i #1363: **20/20 invariants de les etapes anteriors PASS** (PDF-only, scope, renderer amb QR, worker, custòdia, HMAC, UI, audit durable i guard dels bytes abans d'ALLOWED). És **inspecció de codi**, no test E2E.
- Nou guard de bytes: test local aïllat `%PDF-` positiu i no-PDF negatius: **6/6 PASS** en PHP 8.4.24; comprovacions de col·locació del guard/test/workflow GitHub: **6/6 PASS**. Test de regressió **`run-uc080-pdf-signature-no-db.php` escrit i versionat** (21 asserts), però **NO EXECUTAT** com a suite completa ni acreditat amb CI.
- Els resultats PHP 327, 418 i 131 de dossiers QA anteriors són **fotografies de versions diferents**: no es sumen ni impliquen un PASS del nou guard de bytes.
- Integracions majors a `main` ja corroborades per #1170/#1177/#1289/#1360/#1361. El punt que quedava a resoldre dins de la fase de desenvolupament (bytes etiquetats PDF amb SHA vàlid però capçalera aliena) **s'ha implementat en #1363**, sense reemetre ni modificar el PDF.

## Què separa «desenvolupament en codi» de «acceptació final»

1. **Integració pendent d'autorització:** les PR #1362, #1363 i #1288 continuen OPEN/DRAFT. Revalidar HEAD i ordre/promoció selectiva abans de cap merge; cap codi nou a `main` per aquestes PR mentre no s'autoritzi.
2. **CI / proves de regressió pendents:** executar el nou runner PDF i el gate complet 18 runners QA + Node/PHP en checkout GitHub complet; GitHub Actions ha retornat errors de job sense passos, sense prova PHP atribuïble.
3. **MySQL i entorn:** autocommit/rollback real, permisos i schema en TEST autoritzat, ACL reals, HMAC entre hosts amb secrets d'entorn, root privat fora del DocumentRoot, PDF final i QR òptic, compatibilitat INTRANET, cap publicació abans de READY.
4. **No reproduir #696** sense aixecament exprés de l'ajornament; ni FTP, DDL, flags, SMTP, AEAT, dades reals o desplegament com a part d'aquesta fase.

**CLASSIFICACIÓ:** `DESENVOLUPAMENT_COMPLET_EN_BRANQUES_PERIMETRE_INTERN` — **NO** `INTEGRAT`, **NO** `PROVAT_INTEGRALMENT`, **NO** `VERIFICAT_HOSTING`, **NO** `DESPLEGAT`.

Aquest document no dona per finalitzats els altres casos d'ús que participen en el procés WEB→inscripció→pagament→SIF, ni una via externa de descàrrega sense política de representació autoritzada.
