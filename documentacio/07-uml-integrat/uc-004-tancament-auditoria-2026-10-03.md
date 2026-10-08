# UC-004 · Tancament de l'auditoria de codi i documentació · 2026-10-03

## 1. Identificació del tall

- **Cas d'ús:** UC-004 — Emetre factura abans de cobrar.
- **Branca reconciliada:** `audit/uc-004-reconciliacio-2026-10-03`.
- **Pull request:** #134.
- **Base inicial de reconciliació (03/10):** `main@b0e8ff7150c5a8b415cc109d298d82f0db1f68df`.
- **Reconciliació final amb main (04/10):** `main@3598452d852d0c3df61e795a3d7f5053dedb296d`.
- **Origen recuperat:** PR #111, descartat com a candidat directe perquè el seu HEAD havia quedat 54 commits per darrere de `main`.
- **Mètode:** comparació SHA per fitxer contra base/main/HEAD del #111, trasllat només de canvis sense divergència i fusió manual dels fitxers globals concurrents.

Aquest document tanca **l'auditoria de repositori**. No certifica desplegament, preproducció, producció ni acceptació fiscal externa.

> **Reconciliació 04/10/2026.** La branca del PR #134 s'ha posat al dia amb el `main` vigent. El codi UC-004 que el PR havia introduït o reforçat ja havia estat absorbit i, en diversos punts, ampliat per merges posteriors de `main`; per evitar regressions, la reconciliació conserva les versions actuals de `main` i manté en aquest PR l'acta de tancament/auditoria que encara no hi existia. L'HEAD antic queda preservat a `backup/pr-134-pre-main-sync-2026-10-04`.

## 2. Resposta a la pregunta “tenim totes les fitxes, diagrames i codi?”

### Documentació exigida

| Peça | Fitxer | Estat de l'auditoria |
| --- | --- | --- |
| Fitxa funcional | `../06-fitxes-funcionals/uc-004.md` | **COMPLETA · RECONCILIADA** |
| Cas d'ús ACTUAL/FINAL | `uc-004-cas-us-actual-final.md` | **COMPLET** · ACTUAL històric, ACTUAL versionat i FINAL operatiu |
| Classes ACTUAL/FINAL | `uc-004-classes-actual-final.md` | **COMPLET** |
| Seqüències ACTUAL/FINAL | `uc-004-sequencies-actual-final.md` | **COMPLET** |
| Activitats per pàgina/apartat | `uc-004-activitats-actual-final.md` | **COMPLET · 14 DIAGRAMES** |
| Auditoria/traçabilitat/mancances | `uc-004-auditoria-tracabilitat-mancances.md` | **COMPLET** |
| Inventari d'artefactes | `uc-004-inventari-artefactes.md` | **COMPLET** |
| Síntesi integrada | `uc-004-emetre-factura-abans-cobrar.md` | **RECONCILIADA 03/10** |
| Acta de tancament | aquest fitxer | **CREADA** |

### Activitats cobertes

El document d'activitats conté ACTUAL i FINAL per:

- A004-P00 — pàgina completa;
- A004-P01 — accés, càrrega i permisos;
- A004-P02 — cerca i selecció d'inscripcions;
- A004-P03 — selecció, imports i conceptes;
- A004-P04 — receptor i dades de factura;
- A004-P05 — emissió abans de cobrar;
- A004-P06 — resultat, previsualització i document.

No falta cap tipus de diagrama dels sol·licitats.

## 3. Codi real revisat

### Intranet / PHP / JS

S'han contrastat, entre altres:

- `alumnes-genera-factura-abans-pagar.php`;
- `js/alumnes-genera-factura-abans-pagar.js`;
- `SifInvoiceBeforePaymentAccess.php`;
- `SifInternalApiClient.php`;
- `ajax/alumnes/sifFacturaAbansPagar.php`;
- `ajax/alumnes/sifFacturaAbansPagarToken.php`;
- `ajax/alumnes/sifFacturaAbansPagarEntitats.php`;
- l'antic `ajax/alumnes/generaFacturaElectronica_Factures.php`;
- les superfícies llegades de dades/preview/descàrrega i `Intranet.php`.

### SIF

S'han contrastat i/o modificat:

- endpoint intern `public/api/factures/before-payment.php`;
- `InvoiceBeforePaymentCommandService`;
- `InvoiceBeforePaymentLegacyPreparationService`;
- `InvoiceBeforePaymentSelectionRepository`;
- `InvoiceBeforePaymentBillingPartyRepository`;
- `InvoiceBeforePaymentServerPayloadAssembler`;
- `InvoiceBeforePaymentPayloadBuilder`;
- `InvoiceBeforePaymentService`;
- `InvoiceService`;
- `InvoiceBeforePaymentCoverageRepository`;
- `OperationalEventRepository`;
- repositoris de factura/document;
- scripts de preview/preflight/process;
- tests d'integració específics UC-004.

## 4. Estat funcional per capa

| Capacitat | Documentat | Implementat al codi versionat | Verificable automàticament | Pendent operatiu |
| --- | --- | --- | --- | --- |
| Sessió i permís d'edició intranet | Sí | **Sí** | workflow estàtic | E2E |
| CSRF | Sí | **Sí** | workflow estàtic | E2E |
| HMAC servidor-servidor | Sí | **Sí** | tests/contract checks | configuració real |
| Anti-replay `request_id` | Sí | **Sí** | tests | BD/entorn |
| Rol d'escriptura SIF | Sí | **Sí** | tests | configuració real |
| Receptor per `entity_id` | Sí | **Sí** | tests | casuística real |
| Rellegir IDs/curs/imports | Sí | **Sí** | tests | — |
| Cobertura transversal | Sí | **CLASSIFICADOR + MATRIU FAIL-CLOSED IMPLEMENTATS** | tests per USOC/grups/packs/fraccionament/rectificació/canvi de curs/cancel·lació + revisió estàtica | claim/lock intercanal; split payer genèric = review |
| Preview + fingerprint | Sí | **Sí** | tests | E2E |
| Confirmació amb rellectura | Sí | **Sí** | tests | E2E |
| Emissió sense payment | Sí | **Sí** | tests | preproducció |
| Idempotència de payload | Sí | **Sí** | tests | concurrència d'entorn |
| Cobertura UC-004 per inscripció | Sí | **Sí** | tests | backfill/preproducció + cobertura entre canals |
| Número/cadena/registre/cua fiscal | Sí | **Sí** | suite SIF | preproducció |
| `operational_event` atòmic | Sí | **Sí** | tests | inspecció de traça real |
| Mutador fiscal llegat | Sí | **RETIRAT · 410 Gone** | static check | desplegament |
| `document_job` UUID+versió | Sí | **Sí** | tests | desplegament |
| Worker/lease/retry/stale recovery | Sí | **Sí** | tests | worker real |
| Snapshot fiscal immutable | Sí | **Sí** | tests | validació normativa |
| Storage privat + SHA-256 | Sí | **Sí** | tests | configuració filesystem |
| Metadata `READY/ERROR` | Sí | **Sí** | tests | E2E |
| Renderer fiscal PDF/QR | Sí | **SÍ AL MAIN ACTUAL** · QR AEAT + renderitzat/processament PDF + custòdia privada | proves del pipeline | validació E2E/preproducció |
| Cobrament posterior sobre mateix UUID | Sí | **canal `/alumnes/pagaments/` per UUID + API payments existent** | test de servei + prova transversal workspace afegida | **E2E HTTP/PREPRODUCCIÓ PENDENT** |
| E2E pantalla → document → cobrament | Sí | **flux de serveis complet definit** amb `InvoiceBeforePaymentDocumentPaymentEndToEndTest`; UI/HTTP real encara no | suite d'integració quan runner funcioni | **PREPRODUCCIÓ PENDENT** |

## 5. Canvis de seguretat i integritat aplicats

1. **Retirada fail-closed del mutador llegat.** `generaFacturaElectronica_Factures.php` retorna 410 abans de carregar dependències i ja no pot invocar `generarFacturaElectronica_Alumnes()`.
2. **Contracte UC004-V1.** El client intern versiona el command per evitar evolució implícita.
3. **Preview autoritatiu.** La selecció, el receptor i els imports es rellegeixen al servidor; el DOM no és autoritat fiscal.
4. **Optimistic concurrency.** Confirmació només si el fingerprint de la rellectura coincideix amb el preview.
5. **Cobertura doble.** Preview detecta claims existents i el confirm conserva el guard UNIQUE dins la transacció.
6. **Auditoria atòmica.** `ISSUE_INVOICE_BEFORE_PAYMENT` es desa a la mateixa transacció que la factura; una fallada d'auditoria desfà el graf fiscal.
7. **Document desacoblat de l'emissió.** El job es crea/reutilitza per UUID+versió; un error documental no reemet factura.
8. **Storage immutable.** El writer privat verifica bytes/hash i rebutja sobreescriptures divergents.
9. **No shadow invoice llegada.** No es crea una segona autoritat fiscal ni es posa un UUID/sentinel dins `FACTURA_RELACIONADA`.

## 6. Verificació automatitzada

El HEAD històric del PR #111 havia superat els workflows següents abans de quedar desfasat respecte de `main`:

- SIF PHP MySQL tests — success;
- SIF checks — success;
- UC-004 SIF secure flow checks — success;
- Intranet AO batch checks — success;
- UC-111 integration verification — success.

Aquesta evidència **no es reutilitza com a certificació del HEAD reconciliat**. La font autoritativa per al tall final són els checks del **PR #221** sobre el seu HEAD vigent. Els primers intents del 08/10 van fallar abans d'executar cap pas (`runner_id=0`, `steps=[]`), de manera que no acreditaven cap error del codi. Sobre el HEAD actual s'han tornat a llançar `UC-004 SIF secure flow checks`, `SIF PHP MySQL tests`, `SIF checks`, `Intranet AO batch checks` i altres workflows relacionats; la conclusió final s'ha de llegir sobre aquests runs.

## 7. Mancances reals que queden

### P0 abans d'acceptació operativa

- **revisió normativa estàtica feta 08/10/2026:** renderer v3 alineat amb contingut de factura completa i especificació AEAT QR (ubicació inicial, 35 mm, nivell M, quiet zone, etiquetes i ASCII `numserie`); queda validar el render real visualment en preproducció;
- executar migracions/preflight sobre `sif_test` i preproducció;
- validar backfill de `invoice_before_payment_coverage`;
- provar cobertura transversal entre canals/pagadors amb dades reals, incloent `CLEAR`, `SAME_OPERATION` i `NEEDS_REVIEW`; la matriu d'excepcions conegudes ja està definida, i queda implementar/validar el claim compartit `EXCLUSIVE/ALLOCATED`;
- executar el nou E2E de serveis `InvoiceBeforePaymentDocumentPaymentEndToEndTest` sobre el SHA final i després E2E pantalla → bridge → SIF → job → document en preproducció;
- executar en preproducció el flux real `/alumnes/pagaments/` sobre una UC-004 i conservar evidència que el cobrament usa el mateix UUID sense segon `ALTA`; la prova transversal de codi ja està afegida;
- prova de dos operadors/concurrència real.

### P1 de neteja/operació

- retirar dependències llegades de PDF temporal quan s'acrediti que no tenen altres consumidors;
- completar read-models/projeccions no fiscals si alguna pantalla llegada encara necessita estat SIF;
- documentar configuració de secrets, root documental i worker;
- conservar evidències d'operació seguint `uc-004-runbook-preproduccio.md`.

## 8. Criteri final

**DOCUMENTAT:** sí, complet per l'abast sol·licitat.  
**IMPLEMENTAT:** sí per la ruta segura d'emissió, idempotència, cobertura específica UC-004, auditoria i pipeline documental PDF/QR/custòdia al `main` actual.  
**VERIFICAT:** estàticament sí; els tests del codi font recuperat havien estat verds al #111, però la verificació del **HEAD final del #134** s'ha de llegir als checks del PR.  
**PENDENT:** claim transversal compartit, execució de migració/preproducció, validació visual real del document i E2E complet. El split payer genèric no es considera funcionalitat suportada; queda `NEEDS_REVIEW`. La matriu d'excepcions conegudes i la concurrència multiprocés ja tenen contractes/proves executables, però encara manca executar-los sobre la punta per la incidència del runner.

Per tant, UC-004 queda **tancat com a auditoria de repositori i documentació**, però **no tancat com a acceptació operativa/producció**.


---

## 9. Addendum de reconciliació · 2026-10-08

**Tall contrastat inicial:** `main@a26e58f4959b41bea76d11e500c77c524067a331`. **Reconciliació final de branca:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`, amb PR #221 `ahead` i `behind_by=0` en el moment d'aquesta actualització.

Aquest addendum actualitza l'acta històrica del 03–04/10 sense reescriure'n el context:

- el pipeline documental backend ja no és parcial: `FiscalDocumentJobProcessor`, `VerifactuFiscalPdfRenderer`, QR AEAT, `PrivateDocumentWriter`, `factura_documents READY` i el download autoritzat existeixen al `main`;
- a la branca de tancament del 08/10 s'ha implementat la integració específica de la pantalla UC-004 per consultar l'estat documental fins a `READY` i oferir-ne la descàrrega mitjançant un endpoint SIF amb scope UC-004;
- el contracte de pricing UC-004 actual rellegeix `A_PAGAR` i construeix línies/total autoritatius amb `discount=0`, `EXEMPT` i `E1`; això no equival a un classificador comercial/fiscal transversal de tots els descomptes i canals;
- el circuit “ACTUAL” dels UML s'ha de llegir com **ACTUAL HISTÒRIC**: el mutador llegat retorna `410 Gone`;
- hi ha evidència CI verda en commits UC-004 previs; els checks del PR #221 s'han relançat sobre el HEAD actual i són l'evidència que s'ha de conservar per al SHA d'entrega;
- continuen oberts com a P0 operatius: claim/lock transversal compartit (la matriu ja està documentada), E2E pantalla→SIF→document, E2E cobrament posterior sobre el mateix UUID, concurrència real, migracions/preflight/backfill i validació visual/normativa del document. L'ordre i les evidències exigides consten a `uc-004-runbook-preproduccio.md`.

**Estat reconciliat:** `DOCUMENTAT + IMPLEMENTAT AL CODI`; `VERIFICACIÓ OPERATIVA/PREPRODUCCIÓ PENDENT`.
