# Desena passada de PR — AEAT i incidències

DEC-PR-HYGIENE-2026-10-12-01. Main observat `976985c2d86fc5a25ca2fa92efa81e05b57d9eb7`. Manifest de 158 rutes font amb tots els blobs, heads i branques preservats.

| PR | Dictamen | Continuació |
|---|---|---|
| #324 | Font íntegrament idèntica: 8/8 blobs a main | API/readmodel/preflight main |
| #313 | 14/15 exactes; runner és subconjunt ordenat del main | ledger/migració/context worker main |
| #316 | 5/6 exactes; prova és subconjunt ordenat del main | reconciliació/evidència main |
| #213 | Arxiu administratiu; deltes pendents | #732, main i #331 |
| #236 | Arxiu administratiu; deltes pendents | #733, main i #315 |
| #331 | CONSERVADA OBERTA | 8 rutes intranet absents de main |
| #315 | CONSERVADA OBERTA | 10 rutes intranet absents de main |

[Manifest i comparacions](historic/PR213-236-313-316-324-331-315-fonts-2026-10-12.json).

## Evidència de blobs

| PR | Rutes | Idèntiques | Absents | Diferents |
|---|---:|---:|---:|---:|
| #213 | 45 | 31 | 2 | 12 |
| #236 | 66 | 1 | 25 | 40 |
| #313 | 15 | 14 | 0 | 1 |
| #316 | 6 | 5 | 0 | 1 |
| #324 | 8 | 8 | 0 | 0 |
| #331 | 8 | 0 | 8 | 0 |
| #315 | 10 | 0 | 10 | 0 |

codi-drive/intranet-actual mapat a intranet/ només per comparació. Absència de path no prova manca funcional global. Totes les línies no buides de les fonts diferents de #313 i #316, normalitzades per espais de marge, es conserven en la mateixa seqüència a main (68/68 i 729/729), així com tots els afegits dels patches. Codi, documents, schema, ledger i migració #313 són blobs exactes; només runner ampliat. Serveis de #316 exactes; només test ampliat. Això prova cobertura de fonts, **no PASS de suites ni acceptació operativa**.

## Fonts amb deltes pendents

### #213 → #732

45 rutes de #213: 31 blobs exactes, 12 diferents, 2 absents a main canònic. Els 2 absents són pàgina i JS d'intranet; #331 conserva una candidata de 8 rutes, totes absents de main al tall. No tancar #331 ni considerar el panell integrat.

- Ports #313/#316/#324 contrastats: ledger+migració RELEASE_ID+context transport, reconciliació DB↔bundle i API/readmodel/preflight presents a main. #324 té 8/8 blobs exactes; #313 14/15 exactes més runner que conserva totes les línies ordenades; #316 5/6 exactes més test que conserva totes les línies ordenades. És prova de cobertura de fonts, no de tests executats.
- Revisar les 12 diferències de #213 (workflow, config/README/templates INI, preflight CLI, SerialWorker, 3 proves i runner) contra els guards/serveis actuals. No reemplaçar templates/env o worker fiscal més nous amb l'històric.
- Preservar runtime SIF_AEAT_MODE, endpoint TEST/PROD canònic, production disabled per defecte, parser INI real, release_id, checks requerits/schema/F3, ready_to_send després de gate i errors redaccionats. Vincular cada delta a codi/prova actual o recuperació selectiva.
- Panell #331 necessita client/bridge/actor/rol/CSRF/HMAC/menu i runtime intranet complet. L'overlay no és intranet desplegable independent.
- Evidència històrica CI #133/#184/#192 no és prova del main actual; falta suite del SHA final, acceptació PRE, enviament/conciliació AEAT TEST i evidències amb custòdia. #725 és runbook, no prova operativa.
- Documentació #213 majoritàriament és font conservada exacta a main, però els estats de preparació s'han de distingir de cobertura integrada. No declarar AUDIT_CLOSED_OPERATIONALLY ni producció qualificada.

### #236 → #733

66 rutes contrastades: 1 blob exacte, 25 absents, 40 diferents. Mapatge codi-drive/intranet-actual → intranet només per comparació. #315 continua oberta; les seves 10 rutes són absents de main. No s'ha auditat funcionalment tot #236 ni es declara absorció íntegra.

- Extreure/rastrejar deltes de lifecycle ASSIGN/ADD_EVIDENCE/RESOLVE, conflicte d'una incidència activa contra RESOLVE idempotent de cicle anterior, concurrència, rollback i coherència amb AEAT/worker/journal actuals.
- Preservar binding exacte d'entorn/host/path HMAC, HTTPS, ports/query/credentials, retorns/deep-links same-origin, sense fallback PROD. Les proves antigues de sessió/bridge/client als paths absents s'han de mapar al codi actual/candidata.
- #315 porta selectivament frontera intranet, endpoints POST/sessió/rols/CSRF i proves, però no tots els deltes SIF/AEAT de #236. Els preflights bridge/menu de #236 encara absents als paths canònics; decidir procediment d'execució compatible amb FTP i la instal·lació real, sense exigir Bash a Meriem ni presentar-lo com executat.
- Revisar SIF_INTRANET_BASE_URL, query max results, runtime git revision esperada, TTL de sessió, freshness i evidència redaccionada contra configuració vigent.
- Mapar documents UC008 reorganitzats i proves/evidència de gestor/panell. Verificar validate-uc008-evidence amb menu.bridge, preproduction/pay-pre i sense secrets; no generar ok=true fictici.
- Cal runtime intranet complet, menú/rols, PAY-DEV/TEST preparats, suite PHP/MySQL/concurrència i E2E operatiu. El baseline 1343 PASS històric no acredita aquest SHA ni el hosting. No desplegar l'overlay sol ni sobreescriure workers fiscals actuals.

## Tractament i límits

Tancar primer els ports fills #324/#316 i després #313; comprovar altres bases dependents abans. Les candidates #331/#315 mantenen head i no es fusionen. Bodies actualitzades per distingir codi ja present de dependències operatives.

Fonts #213/#236 no es declaren absorbides; issues oberts fins reconciliar deltes. Verificar CLOSED/no-MERGED, mateix head, branch existent, issues oberts i manifest versionat. No PHP/MySQL/JS/E2E ni enviament AEAT executats, no DDL, secrets, flags ni desplegament. Les decisions fiscals vigents no es modifiquen.
