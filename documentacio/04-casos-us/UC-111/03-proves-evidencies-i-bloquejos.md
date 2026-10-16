# UC-111 — Proves, evidències, incidències i criteris de tancament

**Data:** 09/10/2026. **Cap prova nova de PHP/MySQL executada en aquest avenç**; revisió de fitxers, SHA, PR i checks de GitHub només. Base `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078`.

## Evidència tècnica existent i limitacions

| Evidència | Font | Resultat | Abast exacte |
| --- | --- | --- | --- |
| Integració v2 de la UC | [PR #14](https://github.com/orgmeriemprismacat-del/verifactu/pull/14) | fusionada 29/09; body refereix **537 PASS / 0 FAIL**, GitHub Actions/MySQL 8 | Històric del seu head/CI, no l'actual main |
| Revalidació documentada | [PR #93](https://github.com/orgmeriemprismacat-del/verifactu/pull/93) i [nota 02/10](../../../documentacio-pendent-validacio/07-uml-integrat/uc-111-revalidacio-postmerge-2026-10-02.md) | referència a **821 PASS / 0 FAIL** | Històric sobre `f26625b0...` |
| Reconciliació secretaria | [PR #130](https://github.com/orgmeriemprismacat-del/verifactu/pull/130) | body: **156 PASS / 0 FAIL** en MySQL 8 | Històric de la branca de la PR; no s'ha reproduït ara |
| Nou preflight | [PR #162](https://github.com/orgmeriemprismacat-del/verifactu/pull/162) | fusionada, script `preflight-novice-promotion.php` i prova de frontera | Existència del codi, **no prova executable del server real** |
| **CI del `main` llegit ara** | [job `uc111-tests`](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37874491012/job/113639819116) | **FAILURE**, SHA `3b50a7b5...` | No atribuir causa a UC-111: logs del job no disponibles per aquesta consulta |
| Execució més recent consultada | [run UC-111 09/10](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37874835769) | **FAILURE** en altre SHA | La cadena CI és actualment no concloent |

GitHub ha informat l'estat fallit del job actual però la descàrrega del log ha retornat `BlobNotFound`. No inventar el motiu ni declarar que els tests han fallat funcionalment. `get_commit_combined_status` ha retornat cap status; això **no invalida** el check-run fallit consultat per `/check-runs`.

## Runner existent i execució segura

- Workflow: `.github/workflows/uc111-integration.yml` (blob `64c43d9b`).
- Runner: `sif/tests/run-uc111-tests.php` (blob `d3d7863e`).
- Runner local: `sif/scripts/test-uc111-local.sh` (blob `71e9e79c`).
- Preflight read-only: `sif/scripts/preflight-novice-promotion.php` (blob `458019bc`).
- Reconciliador CLI: `sif/scripts/reconcile-novice-decisions.php` **només** `SIF_ENV=test` i base `sif_test*` (línies 19, 37–38).

**No executar** scripts mutadors contra entorns no aprovats. Conservar logs amb data UTC, SHA, PHP, MySQL, codi de retorn, nom dels tests i identitat de l'entorn sense secrets ni dades personals. Les instruccions d'entorn anteriors es poden consultar a la [guia de proves històrica](../../../documentacio-pendent-validacio/05-governanca-operacio/uc-111-execucio-proves-local-preproduccio.md).

## Matriu QA que falta tancar

| ID | Verificació | Criteri d'acceptació | Resultat d'aquest avenç |
| --- | --- | --- | --- |
| UC111-QA-01 | JASOM novice: alta i staging autoritatiu | Una operació `PENDING_VALIDATION`, titular i preu real | NO EXECUTAT |
| UC111-QA-02 | Evidència upload segura, autenticació, titular i CSRF | Només owner; MIME contingut, mida, hash, storage privat, retenció | **BLOQUEJAT: bridge web absent/no acreditat** |
| UC111-QA-03 | Decisió pending/approve/reject i rols | `VALIDAT=0` no obre gate; 1/2 només actor amb permís | Tests històrics; reexecució pendent |
| UC111-QA-04 | Same-origin, CSRF, POST, requestId | 403/405/422 sense efectes ni reenviament indegut | Tests històrics; navegador pendent |
| UC111-QA-05 | Fallada entre decisió legacy i projecció SIF | Resposta de pendent; reconciliació idempotent sense nova decisió | Tests històrics; incident simulat pendent |
| UC111-QA-06 | Parcial + total + callback duplicat | Cap grant parcial; dret i codi únics després del total | Tests històrics PR #14 |
| UC111-QA-07 | Segona matrícula mateixa persona | Conflicte sense dret addicional | No reexecutat |
| UC111-QA-08 | Reemborsament/rectificativa i import cobrament real | No dret sense factures/cash conciliat; auditoria completa | No reexecutat |
| UC111-QA-09 | Preparació i transport privat de correu | Codi no exposat; intent/retry sense duplicar; email real provat | NO VERIFICAT |
| UC111-QA-10 | Consulta / Modifica alumne, perfils i errors | Drets mínims, saldo, historial, sense secret/UUID intern al JSON | Tests històrics PR #125/#155; navegador pendent |
| UC111-QA-11 | Transferències i baixes derivades | Sense duplicació valor; enllaç factura/rectificativa auditable | Connectors E2E PENDENTS |
| UC111-QA-12 | Refund origen i recovery | Freeze/review/decisió externa i evidència abans de conseqüències | Connectors E2E PENDENTS |
| UC111-QA-13 | Preflight test/preproducció | Connexions, taules, secrets i permisos configurats sense exposició | Script present; no executat a entorn real |
| UC111-QA-14 | QA manual de navegador i correu | Captures anonimitzades + HTTP/status i correlation id | NO EXECUTAT |
| UC111-QA-15 | CI actual fixada a SHA sense errors | Runner UC-111 verd, resultat i logs adjunts | **BLOQUEJAT: check-run failure** |
| UC111-QA-16 | Compare original→còpia→directori destinatari | Diff mínim, includes/consumidors/responsables i no regressions | PARCIAL: només 4 parelles SHA i endpoints inventariats |
| UC111-QA-17 | Mateix `requestId` reutilitzat amb una altra inscripció/decisió | 409 per payload discordant, sense retornar èxit d'una altra acció | GAP estàtic: memòria de sessió indexa només `requestId` |

## Riscos i decisions

| Prioritat | Risc verificable | Resolució exigida |
| --- | --- | --- |
| **P0** | Upload de titulació original/còpia amb `move_uploaded_file`, extensió del client i URL divergent `resguards/` vs `carnets/` (blob `5719ff2b`, línies 24–38) | No copiar a `web/`. Dissenyar autenticació de matrícula, MIME inspeccionat, límits, política de privacitat, SIF storage i migració segura amb prova de propietat |
| **P0** | CI del main falla; motiu encara desconegut, log inaccessible | Recuperar logs GitHub, classificar infraestructura / tests, reparar en PR separat i reexecutar |
| P1 | A `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatProfessorNovell.php` (línies 81–87, blob `98c90c8f`) un `requestId` ja vist retorna l'èxit memoritzat sense comparar `idInsc`/`verificat` ni actor; el client normalment genera UUID nou, però no és una garantia del servidor | Comprovar fingerprint canònic de payload i context d'actor en reutilitzar la clau; 409 per conflicte; prova de reús amb paràmetres diferents abans de traslladar/integrar. |
| P1 | Codi d'intranet desenvolupat només a `codi-drive/` i `intranet/` objectiu no conté aquesta cadena | Mapa de dependències, includes, flags, compatibilitat entre UC abans de moure |
| P1 | No hi ha prova de hash ni versió de PROD de web/intranet/SIF | Inventari desplegament read-only, configuracions anonimitzades, prova visual de preproducció |
| P1 | Custòdia privada SIF no garanteix connexió amb el handler legacy | Contracte de pujada segur, migració metadades/evidències i test HTTP + filesystem |
| P1 | SMTP/outbox i secrets de preproducció no confirmats | Provar workers, clau/versió, HMAC i rotació sense secrets reals als logs |
| P1 | Semàntica fiscal/comptable de promoció, transferències i refunds no aprovada | Decisió formal de negoci/fiscalitat amb traçabilitat a UC dependents |
| P2 | Fitxes històriques contenen frases contradictòries (`MySQL pendent`, merge pendent, etc.) | Conservar-les històriques; només publicar fitxes recontrastades per SHA |

## Criteris de lliurament i resultat

Una UC-111 **entregable** exigeix: A111-01…12 amb fitxes consistents; contrast `original/`/còpia/`sif/` i desplegament; tots els fitxers dependents correctament ubicats; UML ACTUAL observat/FINAL per acció i pàgina; proves unitàries/integració, CI verda referida al SHA, evidència navegador, seguretat documental i decisions fiscal/comptables; PR revisades i merge només de canvis segurs.

**Veredicte d'aquest tall:** **PARCIALMENT VALIDADA, BLOQUEJADA PER CI I INTEGRACIONS NO ACREDITADES.** No és una certificació de producció, de conformitat fiscal ni de custòdia de titulacions.

## Revalidació puntual 16/10/2026 — `main@d86dbe48`

La lectura dels valors crus `VALIDAT` presentava coercions numèriques insegures en cinc lectors SIF (quatre serveis i el journal). La correcció i la cobertura sense BD estan documentades a [guard d'estat legacy i matriu UC-111 actual](2026-10-16-guard-estat-legacy-auditoria.md). Aquest apartat **no** declara superades les proves MySQL, el cutover de secretaria (503 a main), el bridge de titulació ni l'E2E; les evidències 09/10 de més amunt continuen essent històriques. Els deltes pendents de #915/#878/#817 es mantenen en les PR responsables, sense implementació competidora.

**P0 addicional de traça 16/10:** a `web/ajax/enviarInscripcio.php` l'alta `recent_titulat` es fa després del COMMIT (línies 872 i 880–887), sense comprovar `execute()`; documentat el risc de matrícula òrfena i la prova de fallada/retry al dossier vinculat. El fitxer WEB no es modifica per evitar col·lisió amb els fronts actius de matrícula.


**Continuació A111-01 16/10:** receptor HMAC PAY `/api/novice-promotion/stage.php` i adaptador WEB nou preparats amb portes OFF. Cal integrar-los al commit de matrícula des del front #1000/#973/#978 amb snapshot fiscal i identitat autoritatius; no crear grants ni consultar browser per imports. Detall, proves i dependències al [dossier de guard + staging](2026-10-16-guard-estat-legacy-auditoria.md).
