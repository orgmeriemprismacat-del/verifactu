# UC-020 — Evidència CI de la reconciliació P05

**Data:** 06/10/2026  
**PR:** #200 — `docs/uc020-auditoria-integrada-2026-10-06`  
**Commit observat:** `f115baa0be12471045902f6fb1cc6554cb5d52b4`  
**Base `main`:** `e1c36544d1ebfe1052b322f5219b1f59aa7a3555`  
**Resultat del canvi:** `PENDENT_CI_EXECUTABLE`  
**Classificació de la fallada observada:** `RUNNER_NOT_ALLOCATED / NO_STEPS_EXECUTED`

## 1. Context

La PR #200 actualitza la frontera P05 d'UC-020 i la documentació canònica:

- contracte JSON `ok/status/message`;
- `ALREADY_APPLIED` per a una decisió equivalent ja persistent;
- 409 per a una decisió persistent contradictòria;
- `IDEMPOTENT_REPLAY` per al mateix `requestId` memoitzat a sessió;
- bloqueig de doble clic local;
- actualització del test `LegacyUsocDiscountValidationSecurityTest`;
- reconciliació de fitxa, UML, classes, seqüències, activitats, traçabilitat i AP-01…AP-84.

## 2. Workflows disparats al commit observat

| Workflow | Run ID | Estat GitHub |
| --- | ---: | --- |
| UC-111 integration verification | 37393335337 | FAILURE |
| SIF PHP MySQL tests | 37393335746 | FAILURE |
| UC-006 SIF economic flow checks | 37393335476 | FAILURE |
| Intranet AO batch checks | 37393335820 | FAILURE |
| SIF checks | 37393335750 | FAILURE |
| UC-015 SIF pack checks | 37393335587 | FAILURE |
| UC-014 SIF course checks | 37393336304 | FAILURE |

## 3. Per què no es classifica com a test fallit

Els jobs inspeccionats finalitzen pràcticament immediatament i no tenen runner ni steps:

- `runner_id = 0`;
- `runner_name = ""`;
- `steps = []`;
- exemple `SIF checks / php-and-sif-tests`: inici 00:18:50Z, final 00:18:52Z;
- l'intent de recuperar logs del job retorna 404 perquè no hi ha log de steps materialitzat.

Per tant, aquesta execució **no aporta cap resultat PASS/FAIL dels tests PHP/SIF**. El valor `conclusion=failure` correspon al workflow sense execució efectiva del job, no a una asserció fallida del UC-020.

## 4. Classificació correcta

- **CODI MODIFICAT:** sí.
- **TEST DE FRONTERA ACTUALITZAT:** sí.
- **CI EXECUTADA FINS ALS TESTS:** no.
- **CI PASS:** no acreditat.
- **CI FAIL FUNCIONAL:** tampoc acreditat.
- **MERGEABILITY DE LA PR:** GitHub informa la PR #200 com a mergeable.
- **PENDENT:** recuperar capacitat de runner/Actions i reexecutar.

## 5. Criteri de traçabilitat

Fins que un workflow arribi a executar els steps, AP-81/AP-84 i el delta d'AP-80 es mantenen com:

- `IMPLEMENTAT_* · PENDENT_CI_HEAD`.

No s'han de reclassificar com a `VERIFICAT_CI` ni com a `FAILED_TEST` a partir dels runs anteriors.

## 6. Pendent funcional que no depèn de CI

La millora del 06/10 no tanca la cursa estrictament simultània entre dues sessions/operadors que llegeixin `VALID_DESC=0` abans que cap hagi persistit la resolució. Aquest punt continua requerint lock o compare-and-set atòmic al write boundary.
