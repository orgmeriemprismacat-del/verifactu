# UC-009 · Evidència CI de la revalidació runtime — 2026-10-08

**PR:** #213  
**Branca:** `audit/uc-009-completar-pendents-2026-10-08`  
**Objectiu:** separar una fallada funcional del UC-009 d'una fallada anterior a l'execució dels jobs GitHub Actions.

## 1. Últim tall UC-009 amb execució real

| PR | Head | Run UC-009 | Inici UTC | Final UTC | Resultat | Passos |
| --- | --- | ---: | --- | --- | --- | ---: |
| #192 | `25fecae...` | 37234719235 | 2026-10-04 21:06:16 | 21:20:15 | SUCCESS | 10 |
| #184 | `80d8f0b...` | 37218019103 | — | — | SUCCESS | 10 |

Al run #37234719235 el job va arribar a crear i executar els passos normals. Al #184 també consten:
- Set up job;
- Initialize containers;
- checkout;
- PHP 8.4;
- DB legacy;
- lint;
- suite focalitzada;
- cleanup.

## 2. Primer tall observat amb fallada abans dels passos

| PR | Head | Run UC-009 | Inici UTC | Final UTC | Resultat | Passos |
| --- | --- | ---: | --- | --- | --- | --- |
| #194 | `8379c72...` | 37247416515 | 2026-10-05 00:24:43 | 00:24:46 | FAILURE | `null` |
| #196 | `3e82c6a...` | 37248771534 | 2026-10-05 00:45:52 | 00:45:55 | FAILURE | `null` |
| #197 | `60f62c7...` | 37241849398 | 2026-10-04 22:55:31 | 22:55:34 | FAILURE | `null` |
| #201 | `aaa9057...` | 37491333677 | 2026-10-06 15:53:51 | 15:53:54 | FAILURE | `null` |
| #202 | `519c97b...` | 37494158318 | 2026-10-06 | — | FAILURE | `null` |
| #203 | `3c13579...` | 37494670424 | 2026-10-06 | — | FAILURE | `null` |

Aquests jobs fallen abans de `Set up job`; no existeix evidència que hagin arribat al checkout, PHP, MySQL, lint o tests.

## 3. PR #213

### Intent inicial

Run `37704630888`, workflow `UC-009 AEAT audit`:
- resultat: FAILURE;
- cap pas exposat;
- el mateix patró apareix simultàniament a `SIF PHP MySQL tests`, `SIF checks` i la resta de workflows del PR.

### Reexecució manual 2026-10-08

S'ha executat **Re-run failed jobs** sobre el mateix run.

Intent 2:
- `run_attempt=2`;
- inici: `2026-10-08T07:39:46Z`;
- final: `2026-10-08T07:39:51Z`;
- conclusió: FAILURE;
- job `uc009-aeat`: `steps=null`;
- no hi ha logs de job descarregables.

Per tant, la reexecució tampoc arriba al runner.

## 4. Conclusió tècnica

Amb l'evidència observable **no es pot atribuir el FAILURE del PR #213 al codi UC-009**.

La diferència és estructural:

```text
RUN VERD
workflow -> runner -> Set up job -> containers -> checkout -> PHP -> lint -> tests

RUN ACTUAL
workflow -> job FAILURE -> steps=null
```

L'estat correcte és:

- **codi/documentació:** implementat al PR #213;
- **suite UC-009 del HEAD:** NO EXECUTADA / NO ACREDITADA;
- **CI:** bloquejat abans dels passos;
- **causa exacta:** no observable amb els permisos disponibles del repositori;
- **no declarar PASS ni FAIL funcional** fins que un job arribi a executar passos.

Possibles famílies de causa a comprovar a GitHub Settings/Actions/Billing per una persona amb permisos administratius:
- disponibilitat/assignació de GitHub-hosted runners;
- quota/minuts o spending/billing d'Actions;
- restriccions de Actions de compte/repositori;
- altres bloquejos administratius anteriors a l'assignació del runner.

No s'atribueix cap d'aquestes causes sense evidència administrativa.

## 5. Criteri de desbloqueig

Quan Actions torni a iniciar jobs, reexecutar com a mínim:

1. `UC-009 AEAT audit`;
2. `SIF PHP MySQL tests`;
3. `SIF checks`.

El UC-009 només passa a **VERIFICAT HEAD** si:
- el job mostra passos reals;
- `AeatReleaseGateTest` PASS;
- `testWorkerPersistsConfiguredAeatTargetEnvironmentOnSubmissionAttempt` PASS;
- `testRuntimeEnvironmentTemplatesContainRequiredAeatIdentityAndCanonicalEndpoints` PASS;
- suite focalitzada UC-009 sense fallades.

## 6. Relació amb evidència històrica

Els SUCCESS del #133/#184/#192 continuen sent evidència vàlida del codi que contenien. No s'han d'extrapolar al HEAD #213, però tampoc s'han d'invalidar per un job que no arriba a executar-se.


## 7. Persistència del bloqueig després del hardening final

El patró continua després de les correccions GAP09-48…52:

| Commit / canvi | Run UC-009 | Resultat | Passos |
| --- | ---: | --- | --- |
| `a9c4adac...` · gate F3 al preflight web | 37794243059 | FAILURE | `null` |
| `da661276...` · redacció d'errors API | 37795254665 | FAILURE | `null` |
| `9a8c5eb3...` · seqüències actualitzades | 37795455758 | FAILURE | `null` |

Això confirma que fins i tot commits només documentals que activen el workflow reprodueixen el mateix patró pre-runner. No hi ha evidència que el codi PHP/JS arribi a executar-se.
