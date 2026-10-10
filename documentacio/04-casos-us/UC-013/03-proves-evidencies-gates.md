# UC-013 — Evidència, proves, riscos i gates (09/10/2026)

> **Integració documental 10/10/2026 (origen PR #387):** aquest document conserva el tall inspeccionat de `main` i els SHAs històrics. No acredita paritat de producció, execució de tests ni integració dels canvis funcionals UC-013 pendents.\n\n**Baseline:** main@a3f576f8cd0b55eb55b566a14543aaab14440860. **Execució efectuada en aquesta branca:** cap test PHP/SQL/HTTP/E2E; lectura de GitHub i comparació de PR, documentació i fitxers. No equiparar inventari de proves amb proves executades.

## 1. Evidència observable

| Font | Resultat | Interpretació |
|---|---|---|
| compare main...#223, GitHub 09/10 | ahead 157, behind 307; 69 fitxers | Divergit; canvi funcional no aprovat |
| compare main...#152, GitHub 09/10 | ahead 46, behind 2389; 83 fitxers | Històric altament divergit |
| PR #223 HEAD 493f911e424b1fb9bf1a50e1233b20a59a1cfdb7 | mergeable=false | No fusionar |
| PR #152 HEAD d8ba9f9074f1a88c26a3503b889d071191be1a0d | mergeable=false | No fusionar |
| GitHub Actions #223, SHA actual, run 37806366187 | SIF PHP MySQL tests: failure | No equival a FAIL de test PHP; els jobs retornats no mostren steps/runner |
| GitHub Actions #223, SHA actual, run 37806366248 | SIF checks: failure | No es pot acreditar cap pass/fail de codi específic |
| Històric run 36660979100 | 646 passed/0 failed segons fitxa històrica | Evidència històrica d'un SHA anterior, no del HEAD #223 ni del main actual |
| main: UsocEndToEndFlowTest.php i altres tests USOC | fitxers existents al directori de tests | Presència no és execució |
| original/ i codi-drive/ mostres comprovades | blob SHA a document 00 | Contrast de font, no desplegament |

## 2. Inventari verificable de tests presents a main (NO EXECUTATS ARA)

- sif/tests/Integration/UsocEndToEndFlowTest.php
- UsocCaseReconcilerTest.php
- UsocEntityInvoiceServiceTest.php
- UsocEntityPaymentServiceTest.php
- RedsysUsocInvoiceServiceTest.php
- UsocCancellationExecutionServiceTest.php
- UsocLifecycleGuardServiceTest.php / UsocLifecyclePlanServiceTest.php
- UsocValidationDecisionServiceTest.php i UsocValidationDecisionBoundaryContractTest.php
- UsocInternalApiContractTest.php, UsocIntranetUiContractTest.php i UsocIntranetMenuContractTest.php
- A PR #223: UsocCourseChangeExecutionServiceTest, ExecutionPreparationServiceTest, DestinationBindingServiceTest, LegacyHandoffServiceTest, FundPlanServiceTest, TargetResolverTest, DecimalAmountTest i contractes de preflight. **Només candidats, no integrats a main**.

## 3. Matriu de proves obligatòries abans de considerar entregada la UC

| ID | Prova | Oracle i evidència requerida | Estat |
|---|---|---|---|
| US13-T01 | Afiliació pendent/denegada | Cap factura anticipada; validació durable REQUESTED/COMMITTED, error divergència REVIEW_REQUIRED | NO EXECUTADA |
| US13-T02 | Callback Redsys alumne duplicat | Una factura i un únic cobrament, mateixa clau i mateix payload | NO EXECUTADA |
| US13-T03 | Clau repetida, payload diferent | Conflicte sense efectes duplicats | NO EXECUTADA |
| US13-T04 | Factura entitat sense checkpoint | 409/422 sense crear factura | NO EXECUTADA |
| US13-T05 | Factura entitat coherent | Emissió fiscal sense marcar pagada ni registrar import fals | NO EXECUTADA |
| US13-T06 | Cobraments entitat parcials | Estat ENTITY_PARTIAL amb pendent propi | NO EXECUTADA |
| US13-T07 | Ambdós pagadors complets | FINANCING_RECONCILED, totals exactes cèntim per cèntim | NO EXECUTADA |
| US13-T08 | Pagament alumne complet, entitat pendent | No marcar finançament conciliat | NO EXECUTADA |
| US13-T09 | Imports científics o 3 decimals | Rebuig; sense arrodoniments float | NO EXECUTADA |
| US13-T10 | POST, CSRF, same-origin, permisos | 401/403/405 adequats; rol lectura sense gestió | NO EXECUTADA |
| US13-T11 | Canvi curs: mateix import | Factures i fons separats per pagador | NO EXECUTADA |
| US13-T12 | Canvi curs: destí car/barat | Compensacions i excessos sense trasvàs entre pagadors | NO EXECUTADA |
| US13-T13 | Canvi curs: entitat sense factura/parcial | No crear cobrament fictici; import pendent coherent | NO EXECUTADA |
| US13-T14 | Doble prepare simultani (2 PDO MySQL) | Índex únic impedeix dos COURSE_CHANGE actius | NO EXECUTADA |
| US13-T15 | Caiguda després reserva matrícula destí | Retry recupera el mateix ID_INSC/IDPAG; sense segon INSERT | NO EXECUTADA |
| US13-T16 | Fallada Moodle o tancament origen divergent | No hi ha handoff COMPLETED ni efectes fiscals; manual review | NO EXECUTADA |
| US13-T17 | Caiguda després LEGACY_COMPLETED | Retry sense dues rectificacions ni doble cobrament | NO EXECUTADA |
| US13-T18 | Baixa amb dos pagadors | Rectificació i refund (si hi ha fons) respecten límits individuals | NO EXECUTADA |
| US13-T19 | Migració MySQL 000033 + 2026_10_08_000001 | CHECK COURSE_CHANGE i unique generated actiu; rollback documentat | NO EXECUTADA |
| US13-T20 | Preflight SIF/intranet/compare | Same key-id/path HMAC, flags i rols coherents sense exposar secret | NO EXECUTADA |
| US13-T21 | E2E navegador PRE de formularis/modals | Xarxa real, captura HTTP/correlació + asserts transaccionals | NO EXECUTADA |
| US13-T22 | Regressió UC-006/005/002/019/071/074 | Cap alteració de contractes compartits, facturació ni outbox | NO EXECUTADA |

## 4. Gates

**G0 — Revisió de font:** feta parcialment; hi ha blobs explícits i diferències de main, però manca inventari exhaustiu de tots els includes JS/PHP, SQL, CSS i consumidors.

**G1 — Canvi de curs:** NO-GO. PR #223 no mergeable, 307 commits behind, funció absent a main; especial risc de migració, reassignació de matrícula i efectes fiscals després de handoff.

**G2 — Seguretat i import de superfícies:** NO-GO. Revisar web GET, roles/sessió, CSRF, flags, HMAC, consumidors i còpies vs originals abans de copiar a web/ o intranet/.

**G3 — Proves i infra:** NO-GO. La CI del SHA de #223 és failure, sense steps acreditats; MySQL, PRE, cross-host i navegador NO VERIFICATS. Cal separar un problema d'assignació de runner d'una fallada de tests quan hi hagi logs.

**G4 — Política comercial i fiscal:** NO-GO per gratuït, part entitat zero, percentatge comercial 20/25, EXEMPT/E1 i flux d'excessos refund/crèdit.

**G5 — Deploy:** prohibida l'execució a producció dins d'aquest treball. Estat de PROD NO VERIFICAT.

## 5. PR i estratègia compatible amb el treball paral·lel

Aquest PR és documental i **no subsumeix** #223 ni #152; no intentar merge de #223 automàticament. Abans de crear un lot executable nou, comparar nom per nom les 69 rutes modificades a #223 contra main actual i els fitxers compartits de #217 UC-006, #218 UC-005, #200 UC-020, i UC-002/003/063/071/074. Prioritzar petits commits (per exemple, precisió monetària amb tests) i no moure fitxers originals ni sif/. Les còpies de codi-drive/ no s'instal·len sense preflight, dependències i comparació semàntica.

## 6. Estat de l'auditoria

- DOCUMENTAT: matriu de riscos i gates basada en fonts consultades.
- IMPLEMENTAT: codi USOC dual, cas i baixa existent al main; executiu course change només a #223.
- PROVAT: **NO en aquest avanç**.
- VERIFICAT: lectures de ruta, blob, PR, comparació i metadades CI; **NO resultat funcional**.
- DESPLEGAT: **NO VERIFICAT**.
- PENDENT: gates G0..G5, diagrames renderitzats i E2E.
