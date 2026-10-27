# UC-016/41 — source_type estricte abans del guard UC-130 (27/10/2026)

**Àmbit:** GRUP UC-016 i simetria PACK UC-015; només els entrypoints legacy `create()`. Candidata apilada sobre PR #1350, **no a main**, no activada ni desplegada. No crea una regla fiscal nova: reforça la identitat del canal i preserva la decisió de receptor únic per cobrament, els controls UC-088/UC-130 i DEC-FRAC.

## Defecte contrastat en codi
- `RedsysGroupPaymentIntentService::create()` assignava internament `source_type=GRUP` però no rebutjava una clau d'entrada explícita `source_type=PACK`. La petició podia arribar a `Uc130LegacyCheckoutOwnershipGuard` abans de detectar la discrepància.
- `RedsysPackPaymentIntentService::create()` comprovava el tipus exclusivament dins de `createInternal()`, després del guard de titularitat UC-130.

## Correcció real
1. GRUP conserva la compatibilitat amb callers legacy que **no** envien `source_type`; si el camp és present, exigeix literalment `GRUP` abans de consultar UC-130. No reutilitza aquesta ruta per a ordres PACK.
2. PACK anticipa la mateixa comprovació que ja feia `createInternal()` (cadena, `strtoupper(trim(...)) === PACK`) per rebutjar abans dels locks i conserva el guard intern per defensa addicional.
3. El runner existent `sif/tests/run-uc016-group-ownership-and-fraction-gates-no-db.php` incorpora dos casos: font `PACK` enviada al legacy GRUP i font `GRUP` enviada al legacy PACK, amb UC-130 ON; exigeix 422, zero SQL, zero crides a `inTransaction()`. El runner encara requereix **execució nativa sobre checkout privat complet**.

## Evidència i estat
- **IMPLEMENTAT:** dos serveis executables i un runner de regressió, commits independents a GitHub.
- **INSPECCIÓ ESTÀTICA:** s'ha rellegit el contingut dels tres blobs després del commit; les comprovacions de tipus són anteriors al wrapper UC-130 i les dues noves proves són presents.
- **NO PROVAT NATIVAMENT AQUÍ:** PHP lint i el runner real (el checkout privat complet no està disponible al runtime local); no etiquetar els casos nous com PASS.
- **NO VERIFICAT EN ENTORN:** concurrència MySQL8, Redsys TEST, callback, worker, ledger/outbox i HTTP WEB/PAY-DEV.
- **NO FUSIONAT NI DESPLEGAT:** cap modificació a `main`, FTP, DDL, flags, SMTP, AEAT o cobraments.

## Dependències pendents fins a DESENVOLUPAMENT COMPLET
La revisió de #1350 i #1364/#1328 confirma que no n'hi ha prou amb aquest canvi: manca la reconciliació efectiva de l'oferta UC-091/UC-118 amb el saldo SIF bloquejat, execució del gate positiu `node sif/scripts/uc016-predeploy-gate.cjs`, del builder `--require-complete`, les regressions reals del HEAD i validacions MySQL/Redsys/HTTP separades. La branca `integration/uc091-uc016-locked-preflight-20261027` conté una barrera pre-intenció per a aquesta dependència, encara divergent de #1350; no s'ha duplicat ni arrossegat sense conciliar.

**Resultat:** correcció parcial de defensa aplicada; UC-016 general **encara NO és DESENVOLUPAMENT COMPLET**. La integració, validació fiscal que pertoqui, proves d'entorn i desplegament són decisions separades.
