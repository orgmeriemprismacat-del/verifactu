# Control concurrent · UC-014 · Auditoria de reconciliació 2026-10-09

**Repositori:** `orgmeriemprismacat-del/verifactu` · **base main:** `a3f576f8cd0b55eb55b566a14543aaab14440860` · **branca pròpia:** `audit/uc-014-reconciliacio-main-2026-10-09`.

## Decisió i abast executat

1. Represa sense duplicar PR #118/#172/#245/#273 ja integrades.
2. Contrastat `original/web/` immutable, dues variants `codi-drive/`, `sif/` sobre main i dos heads pendents #227/#293. **Cap producció** assumida a partir del repositori.
3. Creat nou paquet **documental** acotat a `documentacio/04-casos-us/UC-014/`: README funcional, UML ORIGINAL/MAIN/FINAL i matriu de traçabilitat/proves; els UML històrics queden intactes dins `documentacio-pendent-validacio/`.
4. Cap PHP, JS, SQL, workflow, `original/`, `codi-drive/` o `sif/` modificat per aquesta branca. La proposta d'incorporació selectiva a `web/` requereix comprovar diàlegs i mètodes consumidors amb els equips UC-063/UC-111.

## Troballes

- `RedsysCallbackQueueRepository.php@8f0f0b7547da...` (MAIN) fa `markProcessed/markRetry/markIncident` amb condició `STATUS=PROCESSING` però no `LOCKED_BY+ATTEMPTS`. Candidat #227 `26306b3a145f...` incorpora fencing; compatible només després de revalidar call-sites i tests.
- `RedsysCallbackWorker.php@122f305eec43...` (MAIN) no incorpora el control `STALE_ATTEMPT` vist a #227 `29a5f8a876d3...`.
- El core CURS de #245 sí és a main: `CoursePaymentCommercialStager`, operació-participant-línia i `RedsysCoursePaymentIntentService::create()`; no tornar-ho a incorporar.
- `original/web/realitzaPagamentAutomatic.php` i les còpies del pont són **diferents**; sense confirmació del servidor desplegat no es pot identificar cap d'elles com a producció.
- La PR #293, propietària UC-063, revalida `RedsysPaymentIntentService.php` i MySQL; no sobreescriure-la.
- GitHub Actions del head #227 consta `failure`, sense prova verificable d'aquest head; no equiparar amb suites verdes històriques.

## Decisió de PR/merge

Aquesta branca ha de conservar un diff **només documental** i pot integrar-se independentment un cop verificades rutes, anchors/diagrames, absència de col·lisió a main i revisat el contracte de la fitxa. No fusionar #227 ni #293 com a efecte lateral. No fer desplegament ni modificar secrets.

## Pendents propietari / prova

| Prioritat | Canvi | Propietari lògic | Gate |
|---|---|---|---|
| P1 | Fencing de cua/reclamació i resultat complet CURS | UC-014 + UC-003/051/052 | PHP/MySQL + worker stale concurrent |
| P1 | Tokens i frontera checkout web, 503/410, host | UC-014 pont + UC-111 | PHP lint + unit/integ + navegador |
| P1 | Col·lisió DS_ORDER i col·lació | UC-063 #293 | dues connexions MySQL reals |
| P1 | Factura prèvia + CHARGE únic | UC-004/UC-014 | E2E factura 120, parcial 50+70 |
| P2 | Completar encaix de documentació d'origen amb paths canònics; render UML | UC-014 documental | revisió de fonts i PlantUML |
| Operació | preproducció Redsys, credencials, drain/cutover, transport outbox | responsables SIF + UC-058 | proves i sign-off; **NO PRODUCCIÓ** |

**Estat:** DOCUMENTAT en aquesta branca; funcionalitats SIF IMPLEMENTADES a main; proves actuals i desplegament NO VERIFICATS. Les fonts de detall són `documentacio/04-casos-us/UC-014/{README.md,02-uml-actual-final.md,03-tracabilitat-proves-i-decisions.md}`.
