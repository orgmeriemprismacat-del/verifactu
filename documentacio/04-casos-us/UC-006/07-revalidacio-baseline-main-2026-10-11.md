# UC-006 — Revalidació de baseline contra main (11/10/2026)

> **Recuperació documental 12/10/2026 des de #656:** el contingut següent conserva el tall de l'11/10, no certifica el HEAD actual. L'estat antic de #655 és superat: consta fusionada amb commit `4a0e1db4b320e97880f26c7387fff7ca58b182c9`. Els riscos i gates es revaliden per separat; no es dedueix desplegament de la fusió. [Auditoria de recuperació](../../../00-control/04-auditories/2026-10-12-pr-antigues-contingut-segona-passada.md).

> **Estat:** RECONCILIACIÓ ESTÀTICA del repositori; **NO-GO funcional/E2E/PRE/PROD** fins a proves i gates. **Tall contrastat:** `main@2dcee01273b6525941218bbf787ad373ee3d2eb1` (commit de 2026-10-11). Cap lectura de GitHub acredita el contingut del servidor, migracions aplicades, flags ni operativa real. Els SHA de blob es refereixen a aquest tall.

## 1. Què rectifica aquesta revalidació

La documentació de 09/10/2026 (fitxa `01`, UML `02`, proves `03`, auditoria `00`) descriu `main@6912af0207c4125d2244aacb022a9bba4e628d25`. És **històrica, no l'estat present**.

| Afirmació de l'anterior tall | Comprovació del main d'11/10 | Nova classificació |
| --- | --- | --- |
| «`CourseChangeEconomicExecutionService.php` no existeix a main» | `sif/src/Service/CourseChangeEconomicExecutionService.php` **existeix** (blob `20c920879653da7abd1eb36ebb72358988fb884e`); mètode `execute` inicia transacció, revalida fons, consumeix `PLANNED` i marca moviments `COMMITTED` | **IMPLEMENTAT A MAIN**, execució real no acreditada |
| «`CourseChangeCommandService` no conté `ECONOMIC_PENDING`» | `sif/src/Service/CourseChangeCommandService.php` (blob `26a04ef003c507898bd1063d83589762f5b6deb2`): `confirm` preveu `FISCAL_PENDING / ECONOMIC_PENDING / ACADEMIC_PENDING`; `completeEconomic` delega a l'executor | **IMPLEMENTAT A MAIN**, no equival a flux complet validat |
| «Acció `economic_complete` només candidata #217» | `sif/public/api/course-changes/manage.php` (blob `dbec7adcddbca19dde2f986c7840f5c86f892542`): instancia l'executor i exposa l'acció | **CABLEJAT A L'API MAIN**, sense prova de disponibilitat al servidor |
| «Migracions 08/10 només a #217» | Presents `2026_10_08_000001_add_course_change_economic_pending.sql`, `000002_add_enrollment_fund_provenance.sql` i `000003_extend_course_change_fiscal_effect_evidence.sql` | **DDL VERSIONAT**, aplicació a MySQL real no verificada |
| «Tests de `completeEconomic` només candidats» | `sif/tests/Integration/CourseChangeCommandServiceTest.php` inclou escenaris `completeEconomic`, reintents, fons i drift; `sif/tests/run-uc006-tests.php` és present | **TESTS ESCRITS**, cap execució del tall acreditada aquí |
| «Totes les PR #217/#312 i dependències continuen obertes» | #217, #312, #361, #370, #426, #427, #465 i #470 figuren **closed/unmerged** a GitHub; #475 figura **open/draft**. El codi equivalent pot arribar per altres integracions | **ESTAT DE PR I ESTAT DE MAIN SÓN DIMENSIONS DIFERENTS** |

Els fitxers històrics i les seves línies/blobs antics **no s'eliminen ni es reescriuen com si s'haguessin examinat el 11/10**. Aquest document n'és l'addenda posterior. La referència a «només #217» **ja no és vàlida** per als components identificats com a MAIN.

## 2. Flux existent i frontera d'integració que falta acreditar

**SIF comprovat per lectura:** `preview` → `confirm` (si hi ha moviments, `ECONOMIC_PENDING`, o `FISCAL_PENDING` si escau) → `fiscal_complete` quan correspon → `economic_complete` → `academic_complete`. L'executor revalida el saldo origen, aplica moviments definits, rebutja drift i conserva idempotència de determinades fases. La integració fiscal i la continuïtat acadèmica segueixen requerint tests i reconciliació amb UC-005/074, UC-013, UC-026/071, UC-027/072 i UC-023.

**Frontera intranet/legacy no resolta per mera presència del servei:** `intranet/SifInternalApiClient.php` té mètodes `reserveCourseChangeTarget` i `completeCourseChangeEconomic`, però a `sif/public/api/course-changes/manage.php` (accions inspeccionades: `preview`, `confirm`, `fiscal_complete`, `economic_complete`, `academic_complete`, `status`) **no s'hi exposa `target_reserve`**. A `intranet/ajax/alumnes/` no consta l'adaptador AJAX específic del canvi de curs en l'inventari directe d'aquest tall. Les còpies de `codi-drive/` **no** acrediten el cutover de `intranet/` ni el deploy. Cal revisar tot el circuit d'IDs destí, activació/estat acadèmic, CSRF, HMAC, rols i recuperació de reintents **abans** d'obrir-lo.

**Risc d'atribució econòmica/fiscal:** `CourseChangeTargetInvoiceBindingService::bind` (main blob `0c42333abb3164221cb38aee957b09fa2c6aa617`) reutilitza relacions explícites si existeixen; quan no n'hi ha, pot crear `fact_rels` amb una única línia que coincideix en import i titular. Aquest últim camí s'ha de contrastar amb l'obligació de demostrar atribució efectiva a la inscripció destí (especialment factures compartides i pagaments fraccionats). **No classificar P1 de vinculació com a resolt** només perquè existeixi el binder o el test.

**Risc de refund:** `CourseChangeEconomicExecutionService::executeRefund` exigeix `confirmed` declaratiu, referència i data, i **rebutja explícitament REDSYS** sense evidència autoritativa. Per transferència/manual registra evidència de l'operador amb `provider_verified=false`. Això és una restricció implementada; **no equival a reconciliació bancària externa**.

## 3. Reavaluació de troballes i gates

| ID o tema antic | Estat correcte ara | Com desbloquejar |
| --- | --- | --- |
| U006-P1-01 «moviments marcats completats sense executor» | **Obsolet com a descripció del codi actual** per a camí de canvi amb diners; executors/estats incorporats. **No** marcar risc general com a tancat sense tests transaccionals | MySQL i verificació de l'efecte real, rollback i reintents |
| U006-P1-02 «executor només PR» | **Corregit a nivell de presència i wiring a main** | Auditoria del comportament, fons compartits, concurrència |
| U006-P1-03 «DDL només PR» | **Obsolet a nivell de fitxers** | Aplicació real i preflight de migracions per entorn |
| U006-P1-04 «refund Redsys sense verificació» | **Guard fail-closed al canvi de curs**; resta pendent el camí verificat d'eventual devolució Redsys | Evidència autoritativa, conciliació externa i E2E |
| U006-P1-05 fiscal UC-005/074 | **No resolt per mera presència de codi** | Decisió fiscal persistent, rectificació i proves de productor/consumidor |
| U006-P1 vinculació factura destí | **Requereix nova revisió del binder real** | No crear relació sense atribució provada, regressions factura compartida |
| Reserva immutable destí / recuperació post-commit | **No acreditat el contracte complet en la frontera API/intranet**; #475 segueix open/draft | Exposició segura, restriccions a DB, proves de reentrada i carrera |
| Facturació fraccionada 11/10 | **TREBALL EN CURS / NO CONSOLIDAT A MAIN:** decisions transversals registrades; PR #622, #628 i #631 tancades sense merge directe, i PR #655 oberta/draft. Aquesta situació de PR s'ha consultat després del tall estàtic `main@2dcee012`. | No certificar ni reconstruir com a definitiva la facturació per fraccions fins que #655 (o l'alternativa aprovada) s'integri i se'n validin regressions: diverses factures, pagadors, `payment_allocation` i UC-006 |
| Suites, MySQL, CI, PRE, PROD | **NO VERIFICATS EN AQUESTA REVISIÓ** | Resultat amb SHA, comanda, dades de prova, logs redactats i sign-off |

## 4. Estats verificables, separats

- **DOCUMENTAT:** sí, amb dossier històric i aquesta addenda actual.
- **IMPLEMENTAT A MAIN:** sí, components de l'executor, comandament, API i DDL enumerats. No s'ha inspeccionat exhaustivament el tall web/legacy.
- **TESTS ESCRITS:** sí, suite d'integració i runner identificats.
- **TESTS EXECUTATS / RESULTATS PASS EN AQUEST TALL:** no acreditats; no inferir de l'existència de tests ni de runs antics.
- **VALIDAT FUNCIONALMENT / FISCALMENT / E2E:** no acreditat.
- **DESPLEGAT DEV/TEST/PRE/PROD:** no acreditat (sense hashes/config/migracions de servidor).
- **GO funcional i PROD:** **NO-GO** fins completar els punts anteriors.

## 5. Regla per a auditories i Codex

Abans de reutilitzar una frase de qualsevol dossier UC, comparar `baseline_sha` amb HEAD de `main` i verificar **ruta, blob, wiring, migracions i estats de PR**. Una PR tancada sense merge directe **no** demostra absència del codi; una classe present **no** demostra que el camí estigui complet o desplegat. Les comparacions d'aquest document tenen tall propi; quan HEAD canviï cal una nova revalidació, no alterar els fets del 09/10. Vegeu [índex transversal de baselines](../../../00-control/04-auditories/revalidacio-baselines-dossiers-2026-10-11.md).

## 6. Fonts i proves pendents

- Codi: `sif/src/Service/CourseChange{Command,EconomicExecution,TargetInvoiceBinding}Service.php`; `sif/public/api/course-changes/manage.php`; `intranet/SifInternalApiClient.php`.
- Esquema: `sif/database/migrations/2026_10_08_000001..000003_*.sql`.
- Tests: `sif/tests/Integration/CourseChangeCommandServiceTest.php`, `CourseChangeTargetInvoiceBindingServiceTest.php`; `sif/tests/run-uc006-tests.php`.
- Històric: `00-auditoria-reconciliada-2026-10-09.md`, `01-fitxa-funcional-i-tracabilitat.md`, `02-uml-actual-main-i-final-candidat.md`, `03-proves-evidencies-i-gates.md`, i `00-control/04-auditories/uc-006-reconciliacio-2026-10-09.md`.
- Proves a executar (no executades aquí): lint PHP i UML; migracions sobre MySQL 8 i fixtures anonimitzats; execució de runner; dos actors concorrents; reserva destí preeconòmica; factura compartida/varis `fact_rels`; saldo, compensació i refund; doble pagador USOC; error postcommit SIF abans Moodle, retry després de finalització, retorn/flags/guard del legacy; AEAT TEST quan hi ha efecte fiscal, i PRE amb evidència.

No modificar `original/` ni `documentacio-pendent-validacio/`. Aquest canvi és **documental**, no una nova decisió funcional ni una autorització de merge/desplegament.
