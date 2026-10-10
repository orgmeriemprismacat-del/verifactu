# UC-013 — Punt de sincronització per Codex i auditories paral·leles (09/10/2026)

> **Integració documental 10/10/2026 (origen PR #387):** aquest document conserva el tall inspeccionat de `main` i els SHAs històrics. No acredita paritat de producció, execució de tests ni integració dels canvis funcionals UC-013 pendents.\n\n**Responsable lògic:** xat especialitzat UC-013. **Branca:** audit/uc-013-reconciliacio-2026-10-09. **Base exacta:** main@a3f576f8cd0b55eb55b566a14543aaab14440860.

## On són els resultats verificables
- documentacio/04-casos-us/UC-013/00-auditoria-reconciliada-2026-10-09.md: quatre estats, fonts, SHAs, diferències #152/#223, arxius candidats.
- documentacio/04-casos-us/UC-013/01-fitxa-funcional-tracabilitat.md: actors, precondicions, UI/endpoint/classes/dades i matriu per acció.
- documentacio/04-casos-us/UC-013/02-uml-repositori-actual-final-candidat.md: casos d'ús, classes i seqüències actual/final, activitats i estats. Sense render/verificació d'entorn.
- documentacio/04-casos-us/UC-013/03-proves-evidencies-gates.md: 22 casos de prova, evidència CI i gates de NO-GO.

## Estat d'integració per coordinar
- **A main**: factures alumne/entitat, expedient i reconciliador USOC, servei de baixa; no confondre amb deploy.
- **PR #223**: canvi curs executable i DecimalAmount són candidats, no integrats. Head 493f911e; compare contra main avui: 157 ahead / 307 behind. Workflows del HEAD en failure, sense evidència de passos executats al connector.
- **PR #152**: alternativa històrica més divergent (46 ahead / 2389 behind). No importar en bloc.
- **NO TOCAR** original/, codi-drive/ ni sif/ a la branca documental.
- **NO-GO** executable, preproducció i producció; cap prova PHP/MySQL/HTTP/E2E executada en aquest avanç.

## Dependències de coordinació obligatòria
- UC-006: operació de canvi de curs i fons (PR #217/#303).
- UC-005: rectificació; UC-002 cobrament; UC-003/063 Redsys; UC-019/020 afiliació; UC-071 notificacions; UC-074 contractes fiscals.
- Config SIF/intranet/feature flags/URL/HMAC i rutes de consulta de l'alumne compartides.

## Següent lot candidat, NO AUTORITZAT AUTOMÀTICAMENT
1. Contrast porta per porta del codi de #223 respecte de main, incloent migracions i APIs, i identificació d'altres PR del mateix component.
2. Lot acotat de precisió monetària (DecimalAmount + casos cèntims) sense tocar adapters compartits fins a provar-lo.
3. Lot COURSE_CHANGE amb migració i MySQL de concurrència, més E2E de recovery i Moodle.
4. Preflight SIF/intranet i CI PASS del commit exacte, seguit de revisió de merge.
5. Cap desplegament.

**Prohibició:** cap Codex global ni altre xat ha de donar aquest document per certificació o fer merge de #152/#223 basant-se només en aquest paquet.


## Addenda 10/10/2026 — represa amb PR petites i estat no certificat

Aquest apartat és posterior al tall 09/10 anterior; **no** substituir els SHAs històrics per un SHA de producció.

- **P1 monetari, PR [#408](https://github.com/orgmeriemprismacat-del/verifactu/pull/408), DRAFT:** `UsocCaseReconciler::reconcile()` no contrastava `factura.TOTAL` d'alumne amb `STUDENT_AMOUNT` congelat abans de l'emissió de factura entitat. La PR compara imports exactes via `DecimalAmount` i afegeix dues regressions. Les dues proves MySQL del candidat continuen sense acreditar execució; `DecimalAmount` de #223 no s'ha importat en bloc. Les comparacions float a altres serveis continuen pendents.
- **P1 idempotència, PR [#429](https://github.com/orgmeriemprismacat-del/verifactu/pull/429), DRAFT:** `UsocFinancingCaseRepository::recordEntityInvoice()` reescrivia `ENTITY_PAYMENT_STATUS=PARTIAL` a `PENDING` i `STATUS=ENTITY_PARTIAL` a `ENTITY_INVOICED` en repetir el mateix UUID entitat. La correcció retorna el checkpoint sense UPDATE quan UUID coincideix; el test `UsocEntityInvoiceServiceTest::testEntityInvoiceRetryPreservesPartialPaymentState` és nou però **MySQL no executat**. Seqüències ACTUAL/FINAL i traçabilitat a `documentacio/04-casos-us/UC-013/05-p1-retry-factura-entitat-estat-cobrament-2026-10-10.md` de #429.
- **Rebase #429:** actualitzada sobre `main@d41b9c4d0f69c718de6d45c09cde78f869fa9090` amb 3 blobs de canvi confrontats exactament; nou HEAD `06ea254816f24aca320248293975e1f42bba4779`; compare immediat `ahead 1 / behind 0`, `mergeable=true` i encara `DRAFT`.
- **CI #429 HEAD rebased:** SIF MySQL run 38020811763 i SIF checks run 38020811729 amb `conclusion=failure`, jobs amb steps buits/no exposats; **no equival a proves PHP fallides ni passades**. Cal executar realment MySQL/CI i revisar logs/runner.
- **UML d'aquesta PR documental:** 9 blocs Mermaid amb 18 tanques aparellades, tipus flowchart/classDiagram/sequenceDiagram/stateDiagram-v2. És control estructural, **no renderitzat ni prova de correspondència línia a línia**.
- **Producció:** cap hash desplegat, cap preflight cross-host ni E2E certificat. **NO VERIFICAT / NO-GO**.

**Coordinació Codex:** no recrear ni substituir les PR #408/#429; cap merge funcional sense gates. La present PR #387 només introdueix evidència i models parcials a `documentacio/` i `00-control/`; les addendes de PR de codi es mantenen independents.
