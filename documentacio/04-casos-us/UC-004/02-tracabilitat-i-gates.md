# UC-004 — Matriu de traçabilitat, proves i portes d'acceptació

**Snapshot de repositori:** \`main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660\` · 2026-10-09.  
**Font de canvis no integrats:** PR #221, \`audit/uc-004-tancament-2026-10-08@798314a855620190fdf550be171ed96952548a0f\`.  
**No és una acta de prova funcional ni de desplegament.**

## 1. Matriu UC → acció → pàgina → codi → dades → UML → proves → evidència

| Acció | Pàgina/endpoint | Codi i mètode verificats per lectura | Dades afectades | UML | Proves versionades (NO EXECUTADES aquí) | Estat |
|---|---|---|---|---|---|---|
| A004-P01 accés/rol/CSRF | pantalla intranet; bridge \`sifFacturaAbansPagar.php\` de \`codi-drive\` | \`SifInvoiceBeforePaymentAccess::resolve/assertCsrf\`; \`InternalApiAuthenticator\`; \`InternalInvoiceBeforePaymentScopeResolver\` | sessió, registre anti-replay | Activitat P01; seq. ACTUAL | \`sif/tests/Integration/InternalApiAuthenticatorTest.php\`, tests estàtics de \`codi-drive/\` | Codi identificat / execució real no verificada |
| A004-P02 cercar/seleccionar | JS pantalla, \`action=preview\` | JS selecciona IDs; \`InvoiceBeforePaymentSelectionRepository\`; \`InvoiceBeforePaymentLegacyPreparationService::prepare\` | inscripcions i cursos llegats | Activitat P02 | \`InvoiceBeforePaymentLegacyPreparationServiceTest.php\` | Implementat com a peces de codi; E2E no provat |
| A004-P03 preus/observacions | JS + preview SIF | \`InvoiceBeforePaymentServerPayloadAssembler::buildInput\` | línies/totals construïts al servidor | Activitat P03 | \`InvoiceBeforePaymentCommandServiceTest.php\` | Implementat; perfil fiscal pendent de qualificació |
| A004-P04 receptor | \`entity_id\` al bridge/SIF | \`InvoiceBeforePaymentBillingPartyRepository\`; assembler | receptor NIF/CIF i relació de factura | Activitat P04 | tests de preparació | Implementat; dades de producció no verificades |
| A004-P05 preview/confirm | \`POST /api/factures/before-payment.php\` | \`InvoiceBeforePaymentCommandService::preview/confirm\`; \`InvoiceBeforePaymentService::issueBeforePayment\`; \`InvoiceService::issueInvoice\` | \`factura\`, línies, \`fact_rels\`, \`factura_registres\`, \`fiscal_queue\`, \`operational_event\`, coverage UC-004 | Classe i seq. ACTUAL; activitat P05 | \`InvoiceBeforePaymentCommandServiceTest.php\`; \`InvoiceBeforePaymentServiceTest.php\` | Implementat a main; concurrència i E2E pendents |
| A004-P06 job PDF | resposta de confirm | \`InvoiceBeforePaymentDocumentQueueService::ensurePdf\`; worker/document store compartits | \`document_job\`, \`factura_documents\` | Activitat P06; estats | \`InvoiceBeforePaymentServiceTest.php\`; tests del worker | Encolat identificat, runtime/document real no verificat |
| A004-P06 polling/download UC004 | PR #221: \`before-payment-document.php\` i \`sifFacturaAbansPagarDocument.php\` | endpoint restringeix UUID/tipus PDF (segons codi de PR); API de download compartida disponible a main | \`UUID_FACTURA\`, \`document_id\`, accés fiscal | Seq. FINAL; activitat P06 | \`InvoiceBeforePaymentDocumentHttpEndpointTest.php\` a PR #221 | **NO INTEGRAT a main en aquest tall** |
| Cobrament posterior | fluxos de pagaments UC-002/003 | \`PaymentService\` i integracions de pagament, a revalidar | \`payment_transaction\`, \`payment_allocation\` | Seq. FINAL | \`InvoiceBeforePaymentDocumentPaymentEndToEndTest.php\` a PR #221 | **NO VERIFICAT E2E** |

**Convenció:** DOCUMENTAT = traçabilitat creada; IMPLEMENTAT = codi localitzat; PROVAT = execució registrada; VERIFICAT = comprovació de resultat/evidència; DESPLEGAT = SHA/config/runtime acreditats. Cap fila passa automàticament de «codi localitzat» a «provat».

## 2. Diferències amb l'original i reorganització

- **ORIGINAL** immutable: \`original/intranet/ajax/alumnes/generaFacturaElectronica_Factures.php\` (\`350ab3d75e2e81d22ee228fb47c5b44b65783d77\`) rep dades POST i crida mutador llegat.
- **CÒPIA** \`codi-drive/intranet-actual/ajax/alumnes/generaFacturaElectronica_Factures.php\` (\`2367046254fcd9049928264056094cf62b3b6c8a\`) retorna 410. Sense SHA desplegat no se certifica el cutover.
- **DESENVOLUPAT main**: endpoint \`before-payment.php\`, serveis d'emissió, idempotència i claim específic.
- **PR #221**: polling/download UC-004 i matriu transversal; incorporar només el diferencial net i compatible un cop comparat amb \`main\`.
- **NO COPIAR** el conjunt de \`codi-drive/intranet-actual\` a \`intranet/\` sense mapa de \`require/include\`, origen de configuració, clients shared i consumidors UI.
- **NO DUPLICAR** ni moure \`sif/\`, ni alterar \`original/\`, ni substituir els documents històrics a \`documentacio-pendent-validacio/\`.
- **NO IMPORTAR** \`InvoiceService\`, \`RedsysCourseInvoiceService\`, \`sif/config/sif.php\` o \`SifInternalApiClient.php\` des d'un HEAD anterior sense diff semàntic i proves de totes les UC afectades.

## 3. Riscos oberts prioritzats

1. **P0 — Claim transversal**: \`invoice_before_payment_coverage\` només protegeix el flux UC-004. Cal resoldre EXCLUSIVE/ALLOCATED, imports parcials Redsys, USOC, pack, grup, històrics, rectificatives i concurrència abans de reservar seqüència fiscal. PR #221 documenta el disseny; **la implementació global encara no consta a main**.
2. **P0 — Preproducció/DB**: migració i backfill \`2026_09_29_000009...\` requerits però sense comprovació sobre BD de l'entorn d'acceptació. En conflicte del UNIQUE s'ha d'aturar i reconciliar, mai forçar.
3. **P0 — Document UI**: P06 de PR #221 no és a main; les peces candidates han de verificar permís, scope, UUID, PDF, errors, compatibilitat amb API documentària comuna, URL signat i CSRF.
4. **P0 — E2E**: pantalla → bridge → SIF → factura → worker → document PDF/QR → cobrament posterior amb **mateix UUID** i sense nova ALTA.
5. **P0 — Concurrència real**: dues confirmacions simultànies sobre la mateixa inscripció, i dues vies intercanal, amb proves d'idempotència i conservació de cadena fiscal.
6. **P0 — Qualificació fiscal**: \`InvoiceBeforePaymentPayloadBuilder\` estableix motiu \`E1\` quan un bloc és \`EXEMPT\` sense motiu (línies 55–76); validar regla fiscal i proves de casos mixtos abans d'autoritzar producció.
7. **P0 — Runtime i normativa PDF/QR**: secrets, emissor, versió del generador, repositori privat, firma/hash, camps i QR reals per SHA executable. La mera existència d'un renderer és insuficient.
8. **P1 — Codi intranet**: seleccionar els fitxers realment modificats, resoldre dependències PHP/JS i configurar el desplegament, evitant una còpia indiscriminada.

## 4. Proves existents i evidència real de CI

**Fitxers examinats per lectura (no execució):**
- \`sif/tests/Integration/InvoiceBeforePaymentServiceTest.php\` (blob \`c2f2e664d1a106dba73fbc8192715f55829c486a\`), que defineix assercions de reús UUID, job PENDING, absència de payment_transaction/payment_allocation i presència de graph fiscal/coverage/event.
- \`sif/tests/Integration/InvoiceBeforePaymentCommandServiceTest.php\` (blob \`d870160d06c1befb3f215c77a6f51e3073d42797\`), inclou test de preview/cobertura/reús.
- La PR #221 conté tests addicionals \`InvoiceBeforePaymentDocumentHttpEndpointTest.php\`, \`InvoiceBeforePaymentDocumentPaymentEndToEndTest.php\` i \`InvoiceBeforePaymentConcurrencyTest.php\`, **no acceptats com a PASS del main**.

**CI observada:** commit HEAD PR #221 \`798314a855620190fdf550be171ed96952548a0f\`: workflow \`UC-004 SIF secure flow checks\`, run [37809544047](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37809544047), resultat \`failure\`. El job \`static-contract\` (\`113422511548\`) té \`steps=null\`; no s'ha obtingut evidència de cap step executat. No convertir en «test del codi fallit» ni en «test superat» sense logs i rerun en runner operatiu.

**En aquesta represa:** proves PHP/JS/MySQL **NO EXECUTADES**; cap entorn local complet de repositori/BD ni credencials de preproducció utilitzats. Revisió estàtica per l'API de GitHub ≠ lint, test runner o CI.

## 5. Portes d'acceptació

- [x] Recuperar PR i branques anteriors, verificar estats de merge i divergència.
- [x] Identificar original, codi de contrast, versió main i candidats no integrats.
- [x] Crear fitxa i traçabilitat amb SHA de les fonts comprovades i diagrames de treball.
- [ ] Comparar cada fitxer de PR #221 amb main actual i dependències de les altres UC.
- [ ] Revalidar totes les classes/mètodes dels UML sobre HEAD de la PR final.
- [ ] Integrar P06 de forma selectiva i provar contracte binari, scope, error i UI.
- [ ] Especificar + provar claim transversal amb casos EXCLUSIVE i ALLOCATED.
- [ ] Executar suite PHP SIF i estàtiques JS sobre SHA de PR, registrar comandes/sortides.
- [ ] Executar migració/backfill en MySQL controlat i preflight d'esquema i dades.
- [ ] E2E de pantalla + document i cobrament mateix UUID; proves concurrents intercanal.
- [ ] CI executable verda sobre HEAD final; si no està disponible, registre de bloqueig CI i evidències locals no substitutives.
- [ ] Validar fiscalitat E1 i conformitat PDF/QR, controlar emissor/storage/seguretat.
- [ ] Manifest SHA/config de l'entorn de preproducció i conformitat operativa; cap desplegament de producció.
- [ ] Reconciliar el PR documental amb main actual i, després de revisió, merge sense regressions.

**Conclusió:** paquet documental inicial traçable. **UC-004 NO LLIURABLE/NO VERIFICADA OPERATIVAMENT**, fins resoldre les portes pendents. Els fitxers de \`main\` són implementacions localitzades, no equivalen a treball provat o desplegat.
