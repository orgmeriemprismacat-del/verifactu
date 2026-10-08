# UC-013 · Evidència d'auditoria i tancament tècnic · 08/10/2026

## Identitat

- Repositori: `orgmeriemprismacat-del/verifactu`
- Branca: `audit/uc-013-tancament-2026-10-08`
- PR: **#223**
- HEAD auditat: `5212e1d5427574a16fca761a2b0cbe0b3b87c085`
- Base `main`: `8beb42d9582febcaacebf6aea1b50a69f8478c92`
- Comparació: **ahead 148 · behind 0 · mergeable**
- Abast: UC-013 complet, amb especial tancament del canvi de curs USOC de dos pagadors.

## Estat resum

- **DOCUMENTAT:** sí.
- **IMPLEMENTAT AL PR #223:** sí, inclòs canvi de curs USOC executable.
- **VERIFICAT ESTÀTICAMENT/CONTRACTUALMENT:** sí.
- **VERIFICAT PER CI DEL SHA ACTUAL:** **no acreditat** perquè els jobs no arriben a executar cap step.
- **PREFLIGHT REAL PREPRODUCCIÓ:** pendent.
- **E2E NAVEGADOR/PREPRODUCCIÓ:** pendent.
- **INTEGRAT A `main`:** no; pendent de merge un cop obtinguda evidència d'execució.

## Implementació reconciliada del canvi de curs USOC

Flux implementat:

1. pricing destí resolt al servidor;
2. preview per pagador;
3. `prepare` durable amb `requestId` determinista;
4. semàntica congelada: destí, imports, número de canvi, motiu, observacions i política de comunicació;
5. una sola operació activa de canvi de curs per `ID_INSC + IDPAG`;
6. materialització legacy amb marcador `SIF-USOC-CC:<hash>`;
7. `IDPAG` destí separat del de l'origen;
8. recovery de matrícula destí sense segon `INSERT`;
9. binding durable destí ↔ execució;
10. marcador final `SIF_USOC_CC_ACADEMIC_COMPLETE:<hash>` només després del tram acadèmic/Moodle;
11. handoff `LEGACY_COMPLETED` només si identitat, imports, estat, tancament origen i marcador acadèmic són coherents;
12. rectificació/reemissió fiscal per pagador;
13. compensació només amb fons reals traçables;
14. excés sense saldo/refund inventat i amb `requires_follow_up`;
15. comunicació post-canvi via `notification_outbox`, idempotent i posterior al handoff;
16. reconciliació final i `COMPLETED`.

## P0 tancats durant l'auditoria

### Identitat econòmica origen/destí

El legacy històric reutilitzava l'`IDPAG` d'origen. En mode UC-013 SIF-managed ara es reserva un `IDPAG` destí independent sota el lock existent.

### Recovery després de fallada parcial

S'han separat dos conceptes:

- **matrícula destí creada**: marcador `SIF-USOC-CC:<hash>`;
- **fase acadèmica completada**: marcador `SIF_USOC_CC_ACADEMIC_COMPLETE:<hash>`.

Si existeix el destí però l'origen encara és obert, el flux reprèn la mateixa matrícula.  
Si l'origen és tancat però falta el marcador acadèmic final, l'execució passa a `REVIEW_REQUIRED`.

### Moodle fail-closed

En el legacy general es mantenia una branca que ignorava la fallada simultània dels dos intents de baixa Moodle. En mode SIF aquesta fallada ara és fatal: no s'escriu el marcador acadèmic i no es poden iniciar efectes fiscals.

### Factura origen ja rectificada/cancel·lada

El lifecycle ja detectava `RECTIFIED/CANCELLED`, però el preview de canvi de curs no ho propagava. Ara:

- preview: `REVIEW_REQUIRED`;
- `fund_plan = null`;
- prepare: checkpoint durable `REVIEW_REQUIRED`;
- cap efecte fiscal/econòmic.

### Comunicacions

El correu inline legacy queda suprimit en mode SIF.  
Després del handoff, el SIF encola `COURSE_CHANGE_CONFIRMED / UC071-V1` a `notification_outbox`.

Invariants:

- destinatari verificat representat per hash;
- opció “no enviar correu” respectada;
- retry reutilitza el mateix `uuid_notification`;
- cap duplicat d'outbox.

### Concurrència / doble checkpoint

Nova migració:

`2026_10_08_000001_guard_active_usoc_course_change.sql`

Afegeix una clau activa generada i índex únic:

`uq_usoc_lifecycle_active_course_change`

Impedeix més d'un `COURSE_CHANGE` actiu sobre el mateix `ID_INSC + IDPAG`.

## Precisió monetària

El nucli auditat usa `DecimalAmount` i cèntims enters.

S'ha eliminat ús de `float` també del lifecycle guard/planner que alimenta el canvi de curs.

Fail-closed:

- més de dues decimals;
- notació científica;
- imports negatius;
- part alumne 0 €;
- part entitat 0 € en el contracte actual;
- incoherències standard/alumne/entitat.

## Matriu obligatòria US13-CC

| Cas | Cobertura principal | Estat |
| --- | --- | --- |
| US13-CC-01 · mateix import | `UsocCourseChangeFundPlanServiceTest::testSameAmountsAreFullyCompensatedPerPayer` | **COBERT** |
| US13-CC-02 · destí més car | `testSeparatesStudentAndEntityCompensation` + executor principal | **COBERT** |
| US13-CC-03 · destí més barat | `testKeepsExcessWithSamePayerForExplicitResolution` + `testLowerTargetKeepsExcessExplicitWithoutFabricatingRefundOrCredit` | **COBERT** |
| US13-CC-04 · entitat no facturada | `testNoEntityInvoiceMeansNoEntityFundsAndAmountDueIfTargetHasEntityPart` | **COBERT** |
| US13-CC-05 · entitat parcialment cobrada | fund plan + fixture executor amb 10 € de 25 € cobrats | **COBERT** |
| US13-CC-06 · factura origen rectificada | preview + prepare `REVIEW_REQUIRED` | **COBERT** |
| US13-CC-07 · retry mateix payload | prepare/binding/handoff/executor idempotents | **COBERT** |
| US13-CC-08 · retry divergent | `testSameRequestIdWithDifferentTargetConflicts` + binding divergent | **COBERT** |
| US13-CC-09 · fallada després reserva | handoff `ready_for_legacy` + recovery sobre mateix `ID_INSC/IDPAG` | **COBERT** |
| US13-CC-10 · fallada després legacy | `LEGACY_COMPLETED` durable + retry reutilitzat abans d'efectes | **COBERT** |
| US13-CC-11 · pricing ambigu | `testAmbiguousActiveUsocPriceFailsClosed`; font MySQL exigeix una sola fila | **COBERT** |
| US13-CC-12 · alumne 0 € | `testRejectsZeroStudentUntilFreeCoursePolicyExists` | **COBERT** |
| US13-CC-13 · entitat 0 € | `testRejectsZeroEntityDifferenceForValidatedUsocFinancing` | **COBERT** |
| US13-CC-14 · >2 decimals / científica | target resolver + pricing resolver | **COBERT** |
| US13-CC-15 · excés de fons | executor retorna `requires_follow_up` i no fabrica refund/crèdit | **COBERT** |

## Preflight

El preflight específic comprova, entre altres:

- connexió SIF;
- taules fiscals/econòmiques;
- `notification_outbox`;
- `usoc_lifecycle_execution` amb `COURSE_CHANGE`;
- índex únic `uq_usoc_lifecycle_active_course_change`;
- DB legacy web i intranet;
- preus/descomptes legacy;
- API interna signada;
- rols;
- configuració fiscal;
- `SIF_USOC_UI_ENABLED=1`;
- `SIF_COURSE_CHANGE_ORCHESTRATOR_ENABLED=1`;
- fitxers dels serveis/endpoints;
- compatibilitat cross-host.

## Verificació estàtica del codi

Durant l'auditoria s'han fet comprovacions estructurals sobre els PHP crítics modificats:

- claus `{}` equilibrades;
- parèntesis `()` equilibrats;
- claudàtors `[]` equilibrats;
- estat lèxic final fora de string/comentari.

Aquesta verificació va detectar i permetre corregir dos errors de tancament de mètode introduïts durant el hardening.  
No substitueix `php -l`, PHPUnit ni MySQL real.

## CI del SHA actual

Workflow observat:

- `SIF PHP MySQL tests`
- run: **37805393696**
- job: **113408207808**
- resultat GitHub: `failure`
- `runner_id = 0`
- `runner_name = ""`
- `steps = null`

Interpretació d'auditoria:

**el job no arriba a assignar runner ni a executar cap step.**  
Per tant, aquest run no acredita ni un PASS ni una fallada funcional del codi PHP/MySQL.

El mateix patró afecta els altres workflows llançats pel SHA actual.

## Pendent real per poder declarar UC-013 entregat

1. recuperar/normalitzar l'arrencada de GitHub Actions;
2. executar el suite SIF/MySQL sobre el SHA final;
3. conservar run PASS i recompte de tests;
4. executar `preflight-usoc-course-change.php` a preproducció;
5. executar preflight intranet i comparador cross-host;
6. E2E navegador amb:
   - canvi mateix import;
   - canvi més car;
   - canvi més barat;
   - retry després de tall entre matrícula destí i tancament origen;
   - retry després de `LEGACY_COMPLETED`;
   - fallada Moodle;
   - opció “no enviar correu”;
7. conservar evidències i només després fer merge a `main`.

## Conclusió

El **gap d'implementació del canvi de curs USOC queda tancat en codi al PR #223**.

El UC-013 encara **no** s'ha de marcar com a verificat en entorn ni com a entregat a producció fins disposar de CI executable, preflight real i E2E de preproducció.
