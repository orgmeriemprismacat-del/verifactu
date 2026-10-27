# UC-111 A111-04 — Conciliació de concessió postpagament amb CLI privat desactivat

**Codi d'origen revisat:** `main@907d07c1ca3dad0d71f5679bde8fe27ccdd70424`, 17/10/2026. Estat de la candidata: **IMPLEMENTAT EN BRANCA, NO-GO funcional i operatiu**. No executa cap transacció SIF en la preparació, no canvia `main`, `original` ni `codi-drive` i no pressuposa integrades les PR obertes.

## Regla funcional i responsabilitats

Regla aprovada `00-control/01-governanca/DEC-USOC-JASOM-SALDOS-2026-10-15-01`: una aprovació manual JASOM no crea un saldo. Només després de factures íntegrament emeses, cobraments `CONFIRMED` i assignats sense excés, i concordança d'actor/titular/operació, es concedeix un únic dret nominatiu. El codi no és obligatori per consumir el saldo; no es creen diners a `credit_balance` ni cobraments bancaris nous.

`NovicePromotionGrantService::issueForOperation()` (`370dc6fc...` a la base) i `NovicePromotionGrantReconciler::run()` (`4ead7a8a...`) ja són canònics. No se'n dupliquen les regles SQL i monetàries. El script històric `sif/scripts/reconcile-novice-promotions.php` (`75d3a00e...`) continua restringit a TEST; **no es modifica ni se substitueix**.

Nova superfície privada **només CLI**:

- `sif/scripts/process-novice-grants.php`: `--preview` per defecte **no connecta a cap BD** i informa exclusivament del mode, límit i entorn. `--execute --limit=N` requereix `SIF_NOVICE_GRANT_EXECUTION_ENABLED=1` i `SIF_ENV=test|development|preproduction|production`; per PROD requereix a més `SIF_NOVICE_GRANT_PRODUCTION_ENABLED=1`. Cap flag s'ha activat ni planificador configurat. Les credencials reals venen de `sif/config/sif.php`, que aplica el guard canònic de bases de dades.
- `sif/src/Service/NovicePromotionGrantExecutionGate.php`: valida CLI i verifica `SELECT DATABASE()` immediatament abans de cridar el conciliador: TEST = `sif_test` o fixture `sif_test_*`; DEV = `sif_dev`; PRE = `sif_pre`; PROD = `factures`. Un sol batch limitat a 1–500; sense loop automàtic ni reintents de resultats incerts.
- Sortida de l'execució: **només agregats** `candidates`, `issued`, `reused`, `conflicts`, `errors`, `ok`. El reconciliador pot conservar `failed_operation_refs` per a una recuperació controlada, però cap UUID, DNI, email, clau o SQL s'envia a stdout/stderr. Quan `conflicts/errors > 0`, es retorna codi 2 per revisió manual. Un error inesperat retorna codi 3 genèric.

## Dependències i límits reals

- **A111-01:** la matrícula WEB `recent_titulat` encara s'afegeix després del commit al writer compartit; cap staging complet mentre #1018 i #1000/#973/#978 no es coordinin. No generar un dret per un callback Redsys, una flag del navegador ni una fila fabricada.
- **A111-02:** custòdia privada de la titulació #965 i pont #1044, amb autenticació WEB pendent. La preparació documental no és aprovar titulació.
- **A111-03:** #915 (preclaim durable abans de WEB, projecció, notificació i transport privat). Fins que el SIF mostri `discount_validation.STATUS='VALIDATED'`, el conciliador no selecciona l'operació. El worker **no aprova** ni reconcilia decisions mancants.
- **A111-05:** el lliurament de codi/outbox és separat i opcional; aquest CLI no envia SMTP ni prepara tokens. Els A111-06…12 continuen utilitzant els serveis existents i les seves recuperacions, pendents de connectar/verificar a canals finals.
- **Avís d'operació:** `NovicePromotionGrantReconciler::run` utilitza `ORDER BY` + `LIMIT` sense paginació de conflictes persistents. Si hi ha més de N casos bloquejats repetidament, els posteriors poden quedar fora del lot; cal revisió operativa. Aquest script és un **batch manual supervisat**, no un worker autònom sense límits ni garantia de progrés global.
- La política `SIF_ENV` + flag + `--execute` regula el comportament **del codi**; no substitueix una autorització real de migració/PROD, ni una decisió de fiscalitat o de desplegament. Per a PROD, els flags només s'han de configurar després del GO formal extern.

## Proves i evidència

`php -l` dels tres PHP i `php sif/tests/run-uc111-grant-execution-gate-offline.php` cobreixen sintaxi, 4 entorns, flags, `--execute`, límits, bases de dades autoritzades i sanejament de resultats **sense PDO**. Cal conservar el nombre PASS real i el SHA del commit quan es publiqui. No s'han executat MySQL, Redsys, fiscalitat, AEAT, HTTP, SMTP, dues sessions ni E2E; estan expressament reservats a la fase operativa.

**Veredicte:** camí privat A111-04 preparat, no activat. Els drets comercials no queden acreditats fins que hi hagi staging/autenticació/decisió post-projecció integrats i prova real de cobrament íntegre.


## Addenda 17/10/2026 — comptabilitat estricta del lot

Al `NovicePromotionGrantExecutionGate::safeSummary()` ja no és suficient que la suma `issued + reused + conflicts + errors` sigui inferior o igual a `candidates`: **ha de ser exactament igual**. Un candidat sense resultat és una execució incerta i falla amb `UC111_GRANT_RESULT_INCONSISTENT` (503), mai `ok=true`. Aquesta correcció només endurix el resum d'operació i no altera el servei de concessió, imports, estat dels drets, SQL, flags ni cap instal·lació. S'afegeixen regressions per lots parcials de 1/2, 0/1 i lot realment buit (0/0). El processador manté resposta genèrica i cap UUID a stdout/stderr.
