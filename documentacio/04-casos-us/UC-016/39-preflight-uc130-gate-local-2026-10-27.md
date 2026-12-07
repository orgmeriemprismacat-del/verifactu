# UC-016/39 · Preflight fiscal anterior a UC-130 i gate local de lliurament (27/10/2026)

**Estat:** implementat només en branca DRAFT [PR #1350](https://github.com/orgmeriemprismacat-del/verifactu/pull/1350). **No** integrat a main; sense FTP, DDL, flags, Redsys, SMTP o AEAT. Aquesta correcció no crea una decisió fiscal: aplica DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT, DEC-FRAC i la titularitat UC-130.

## Defecte i canvi en producció

Després de l'enduriment dels selectors fiscals imbricats (UC-016/38), el circuit ordinari GRUP i PACK cridava el guard de UC-130 abans de la validació profunda de l'entrada. Amb PRISMA_UC130_ENABLED=1, un selector multireceptor explícit i no suportat podia iniciar lectures/locks d'autoritat comercial abans d'un 409 previsible. **No hi ha evidència d'un CHARGE incorrecte:** el rebuig ja existia abans de preparar la intenció Redsys.

Correcció acotada:
- `RedsysGroupPaymentIntentService::create()`: `SharedPaymentFractionIngressBoundary` i `SharedSingleRecipientWorkerBoundary` abans de `Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag()`.
- `RedsysPackPaymentIntentService::create()`: `SharedPaymentFractionIngressBoundary` abans de `Uc130LegacyCheckoutOwnershipGuard::withConfiguredLegacyIdpag()`.
- Els dos `createInternal()` **mantenen el segon guard**; els dos `createRecipientScoped()` del protocol UC088_V1 es conserven independents, sense mutació.
- Runner `run-uc016-group-ownership-and-fraction-gates-no-db.php`: dos casos nous amb UC-130 ON, PDO fals i comptatge tant de queries com d'`inTransaction()`. Necessiten execució nativa al checkout complet per certificar el resultat.

## Gate pre-DEV sense GitHub Actions

Nou `sif/scripts/uc016-predeploy-gate.cjs`, **d'ús local i no inclòs al paquet PAY/FTP**. Per executar des de l'arrel d'un checkout Git complet i net, amb Node 22+, PHP 8.4+ amb PDO i git:

```sh
node sif/scripts/uc016-predeploy-gate.cjs
```

El script:
1. Rebutja un checkout brut, sense SHA Git o amb runtime incorrecte.
2. Fa `php -l` dels serveis i runners, executa deu runners PHP sense BD i dues suites Node.
3. Executa el builder canònic `sif/scripts/build-pay-dev-overlay.cjs --require-complete` en un directori temporal, amb els inspectors PHP existents.
4. Exigeix `codeDependenciesComplete=true`, `readyToActivate=false`, cap dependència privada absent, arbres nets i SHA d'origen exacte; elimina el paquet temporal en tots els casos.
5. **No** realitza FTP, DDL, activació, cobrament, notificacions ni validació MySQL/Redsys/AEAT.

També es versiona `sif/tests/uc016-predeploy-gate-negative.test.cjs` i el workflow de UC-016 el comprova (a banda de mantenir el gate de builder ja existent).

## Evidència i GO/NO-GO

- **PROVAT LOCAL:** Node 22.16.0 `--check` dels dos JS, regressió negativa **4/4 PASS**: repo absent, checkout brut, PHP inexistent, repo net però incomplet. L'evidència [JSON 27/10](../../05-proves-i-evidencies/UC-016/2026-10-27-predeploy-gate-local-node22.json) conté SHA Git exactes; dues fonts revalidades via `git hash-object`.
- **PASS ESTÀTIC:** les crides fiscalment prohibides són abans del wrapper UC-130 als dos `create()`; es conserva el segon guard i la ruta UC088_V1.
- **NO EXECUTAT:** gate positiu de checkout complet, PHP amb les classes de producció reals per a les dues noves proves PDO falses, builder `--require-complete` real, MySQL 8 amb bloquejos, Redsys TEST signat, callback/worker, ledger/projecció WEB postcommit, outbox/SMTP, PDF/AEAT i HTTP DEV.

**Criteri per al GO tècnic limitat:** executar el gate local complet sobre el HEAD exacte i reconciliar qualsevol FAIL sense aprofitar-se dels jobs Actions que han retornat `steps=[]`. La revisió dels propietaris UC-015/016/088/130/047 i el desplegament/validació DEV segueixen separats. **PR #1350 DRAFT / NO-GO de release i de fusió automàtica.**
