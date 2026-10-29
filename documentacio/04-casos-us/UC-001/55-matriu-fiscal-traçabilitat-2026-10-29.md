# UC-001 · Matriu fiscal de traçabilitat i controls SIF/VERI*FACTU

**Tall verificat de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Estat:** matriu tècnica preparada a [PR #1414](https://github.com/orgmeriemprismacat-del/verifactu/pull/1414); la seva presència **no certifica compliment fiscal**, capacitat d'entorn, acceptació AEAT ni desplegament. Aquesta UC té **impacte fiscal directe**. [Fitxa funcional](53-fitxa-funcional-vigent-2026-10-29.md) · [Contracte API](54-contracte-api-issue-2026-10-29.md) · [Matriu de proves](57-matriu-proves-i-acceptacio-2026-10-29.md).

## 1. Jerarquia normativa i documentació compartida

**Fonts oficials revisades per a la matriu:** [RD 1007/2023, BOE](https://www.boe.es/eli/es/rd/2023/12/05/1007), [Ordre HAC/1177/2024, BOE](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138), [AEAT — modalitats](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html), [AEAT — informació tècnica (WSDL, esquemes, hash, QR, validacions)](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica.html) i [AEAT — FAQ registre d'esdeveniments (actualització 21/10/2026)](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html). L'estat d'entrada en vigor i terminis ha de ser confirmat al text normatiu vigent en el moment del release; un anunci de pròrroga no equival per si sol a publicació al BOE.

**Document de compliment general:** [documentacio/00-governanca-documental/02-compliment-fiscal.md](../../00-governanca-documental/02-compliment-fiscal.md). La [declaració responsable SIF PrisMa](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md) consta com a **ESBORRANY** en l'índex, no com a document aprovat de la versió instal·lada. **No s'exigeix ni es crearà declaració responsable per UC.** La identitat, versió, components, instal·lació, modalitat i signatura que pertoquin s'han de reflectir al dossier global de la versió del SIF.

**Modalitats diferents:** VERI*FACTU remet registres immediatament a l'AEAT, amb controls de transmissió i recuperació; NO VERI*FACTU els conserva localment i afegeix obligacions de signatura de registres i registre d'esdeveniments del sistema, segons regulació. El fet que el projecte persisteixi `operational_event` o `sif_audit_event` **no prova automàticament** que compleixi el registre d'esdeveniments reglamentari propi de la modalitat NO VERI*FACTU. Una signatura HMAC interna de l'API **no és** signatura reglamentària dels registres. No fusionar aquestes semàntiques.

## 2. Requisit → decisió/aplicabilitat → document → codi / BD → prova → estat

| ID | Requisit fiscal / classificació | Evidència documental i decisió | Codi / persistència directament verificat | Prova disponible (no executada aquí) | Estat |
|---|---|---|---|---|---|
| F001 | Identificació de SIF, emissor i versió (*obligació de sistema*) | Documentació global + configuració, declaració responsable per versió | `FiscalSnapshotFactory::runtimeIdentity`, `FiscalMapper::system`, `sif/config/sif.php` | `AeatFiscalMapperTest`, `InvoiceIssueTest`; versió hosting pendent | PARCIAL |
| F002 | Generació de registre d'alta fiscal en emetre (*normatiu*) | Fitxa 53, decisió de titularitat SIF | `InvoiceRepository::createInvoiceGraph`, `factura_registres` i `RegistrationSnapshot` | `IssueInvoiceTest`, `InvoiceIssuePreproductionVerificationTest` | PARCIAL |
| F003 | Numeració, sèrie, data expedició coherents (*normatiu + decisió Europe/Madrid*) | Fitxa 53, històric F-107 | `FiscalYearResolver`, `FiscalSequenceRepository` amb lock i `InvoiceRepository::insertInvoice`; `fiscal_sequence` | `FiscalYearResolverTest`, `InvoiceIssueContentionTest` | PARCIAL |
| F004 | Imports i desglose fiscal, règim IVA i exempcions (*normatiu + classificació interna*) | Fitxa 53, dossier compartit fiscal; E1–E8 no prova elegibilitat | `InvoicePayloadValidator`, `FiscalMapper::desglose`, `factura_linia` | `InvoicePayloadValidatorTest`, `AeatFiscalMapperTest` | PARCIAL / VALIDACIÓ FISCAL D'ORIGEN PENDENT |
| F005 | Receptor, identificació, adreça i document coherent (*normatiu segons tipus*) | UC-087, UC-128, fitxa 53 | `FiscalRecipientIdentificationBoundary`, `FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration`, `FiscalMapper::billing` | `InvoicePayloadValidatorTest`, proves UC-087/128 | PARCIAL |
| F006 | Empremta i encadenament inalterable (*normatiu*) | Docs SIF i UC-001 / hash | `HashCalculator`, `fiscal_chain_state`, `factura_registres.HASH_FACT/HASH_FACT_ANT`, `factura_registre_control` | `InvoiceIssuePreproductionVerificationTest`, `AeatIntegrityTest` | PARCIAL |
| F007 | Seqüència i concurrència sense salts silenciosos (*control d'integritat, disseny propi per complir*) | Fitxa 53 i arquitectura SIF | `SELECT ... FOR UPDATE` en `fiscal_sequence`, `fiscal_chain_state` i cobertura | `InvoiceIssueContentionTest` | PARCIAL |
| F008 | Inalterabilitat d'una factura emesa i correcció controlada (*normatiu*) | UC-005/074, decisió rectificatives | Política `InternalInvoiceIssuePayloadPolicy` rebutja R/R1–R5 genèric; rectificació per executor propi | `InternalInvoiceIssuePayloadPolicyTest`, proves UC-005 | PARCIAL |
| F009 | Registre anul·lació quan correspongui (*normatiu, flux separat*) | UC-005/030/074, documentació compartida | No és una operació d'`issue.php`; `factura_registres` compartida | Tests UC-030/005, no imputar execució a UC-001 | NO APLICABLE COM A ACCIÓ DIRECTA UC-001 |
| F010 | Enviament modalitat VERI*FACTU / queue / retries (*normatiu + arquitectura*) | UC-008/009, documentació AEAT | `fiscal_queue` en transacció; processador AEAT independent i `aeat_worker_state` | `FiscalQueueProcessorTest`, `AeatWorkflowTest` | PARCIAL / ENTORN NO VERIFICAT |
| F011 | Resposta AEAT, rebuig, conciliació i registre d'intents (*normatiu segons modalitat + operació*) | UC-009/030/054 i evidències globals | Cues, respostes i control del worker, no resposta remota en el POST | Tests AEAT especialitzats | PARCIAL / NO VERIFICABLE EN PRE |
| F012 | QR fiscal i indicacions de verificació segons modalitat (*normatiu*) | Decisió i runbook PDF/QR; UC-080 | Config SIF `verifactu_qr_base_url`, `qr_spec_version`; document job fiscal | `AeatInvoiceQrUrlBuilderTest`, `FiscalDocumentJobProcessorTest` | PARCIAL |
| F013 | Custòdia / accés a document i consulta de l'original (*obligació i procés*) | UC-080/007 i dossier 41 | `document_job`, `factura_documents`, `InvoiceDocumentAccessService`, `PrivateDocumentStore` | `InvoiceDocumentAccessServiceTest` i document worker | PARCIAL / HOSTING NO VERIFICAT |
| F014 | Identitat original i relació amb factura/pagament (*traçabilitat interna i fiscal*) | UC-002/004/014/088; decisions comercials | `fact_rels`, `payment_transaction`, `payment_allocation`, operació comercial | `IssueInvoiceTest`, suites UC-002/086 | PARCIAL |
| F015 | Prevenció duplicats i reconstrucció després d'interrupció (*control de qualitat i integritat*) | Fitxa 53 / contracte 54 | `IDEMPOTENCY_KEY`, `IDEMPOTENCY_PAYLOAD_HASH`, `internal_api_request`, relectura duplicate key | `InvoiceIssueSignedHttpTest`, `InvoiceIssueContentionTest` | PARCIAL |
| F016 | Auditoria de l'acció i correlació (*control intern; no confondre amb registre reglamentari*) | UC-086 i UC-001 | `operational_event`, `sif_audit_event`, `PaymentActionGateway` quan payment | `IssueInvoiceTest`, proves auditoria UC-086 | PARCIAL |
| F017 | Signatura de registres i registre d'esdeveniments NO VERI*FACTU (*obligació condicionada a modalitat*) | [AEAT modalitats](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html) | No certificat com a implementat per `issue.php`, ni per HMAC ni per `sif_audit_event` | Prova del SIF global segons mode | CONDICIONAL / NO VERIFICABLE |
| F018 | Declaració responsable per versió (*requisit productor SIF; no per UC*) | Esborrany de `documentacio-pendent-validacio` i índex fiscal global | Identitat i versió configurables però instal·lació no inspeccionada | Validació de declaració/versió signada i release | PARCIAL GLOBAL |

**Significat de PARCIAL:** existeix evidència de codi o documentació per al requisit, però en aquesta auditoria no s'ha demostrat l'execució, l'entorn o la totalitat de les condicions fiscals. No vol dir «falta implementar» la funcionalitat corresponent. La matriu s'ha de revalidar en finalitzar migracions i proves compartides.

## 3. Regles de traçabilitat de la cadena i problemes operatius

- `InvoiceRepository` calcula `fiscal_order = LAST_FISCAL_ORDER+1` i `previousHash = LAST_HASH` sota lock, crea snapshot fiscal i `RegistrationSnapshot`, calcula hash, persisteix registre/control, actualitza cadena i afegeix cua dins la mateixa transacció. **Rollback** davant fallada o canvi d'any durant emissió.
- `RegistrationSnapshot::previous()` rebutja una cadena anterior sense snapshot AEAT immutable. **No** completar registre actual amb reconstrucció improvisada d'un prototype històric: migració/conciliació expressa.
- La clau idempotent de negoci preserva factura/numeració; una nova signatura HMAC amb UUID de petició nou és necessària per reintentar una resposta perduda. El **503 de commit incert** no prova rollback.
- `fiscal_queue` preparada en commit no significa remissió immediata efectiva. La latència, l'estat de transport, els rebuigs i la modalitat configurada s'han de verificar en les proves del worker AEAT, sense falsejar cap ACK.
- PDF/QR `PENDING` no és PDF `READY`; qualsevol descàrrega ha de validar permisos i hash i no crear documents a partir d'un ID inferit de l'històric.
- **SERIE R** i rectificatives es decideixen per UC-005/074; no presentar-les com a suportades per la porta genèrica `issue.php`. Una anul·lació de registre fiscal no és automàticament una rectificativa ni una devolució econòmica.

## 4. Evidències exigibles per tancar el dossier del SIF, no noves obligacions per UC

| Evidència | Vincular a | Responsable funcional |
|---|---|---|
| Versió efectiva + SHA + manifest desplegat + components | Declaració responsable global i registre de release | Governança SIF / UC-010 |
| Qualificació fiscal per producte/origen, incloent exempció | Decisions comercials/fiscals i classificació | UC productora, validació fiscal |
| Prova de registre ALTA, numeració, hash, cadena, cua coherent | Script `verify-invoice-issue-preproduction.php UUID_FACTURA` i SQL controlat | UC-001 amb dades de prova |
| Qüestions d'alta/rebuig AEAT i recuperació | Worker/log sanititzat, intercanvis TEST/PRE | UC-008/009/054 |
| PDF/QR immutable i descàrrega autoritzada | Custòdia privada, hash i prova QR visual/fiscal | UC-080 |
| Mode SIF i requisits condicionats (registre d'esdeveniments, firma) | Configuració/versió efectiva i auditoria normativa | Compliment global del SIF |
| Acta d'acceptació i limitacions | Matriu 57, issues d'entorn | Projecte, QA, fiscalitat |

**Pendent:** accés a hosts, configuració real, certificats/endpoint TEST/PRE/PROD, dades i migracions efectives, resposta AEAT real i document signable de versió. Aquest text **no** autoritza signar una declaració responsable ni afirmar obligació de termini no contrastada.
