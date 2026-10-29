# UC-112/74 · Cinc fonts bancàries: PDO silenciós fail-closed

**Tall:** 20/10/2026, PR integradora #1181 `884fd34fcc07abcd6b47b6b5c28800f6dd4e4ad4` abans d'aquest commit. **Regla aprovada:** DEC-UC112-RENEWAL-2026-10-16-01; mai reobrir un TPV sense prova bancària definitiva d'impagament.

## Defecte executiu corregit
`RedsysPaymentIntentService::assertNoBankEvidenceForReuse()` consultava cinc fonts (journal signat, notificacions, transaccions, reclamació externa i cua) sense comprovar si `prepare` o `execute` fallaven silenciosament, ni distingir `fetchColumn(false)` per absència legítima del mateix resultat per error SQL. El defecte afectava tant el replay genèric com les recuperacions especialitzades CURS/USOC/AP i les ordres retirades.

S'ha afegit un únic `assertBankEvidenceSourceEmpty()` al servei existent. Requereix `prepare/execute=true`; `fetchColumn=false` només és absència amb SQLSTATE `00000` o `02000`; `PDOException`, error SQLSTATE o `null` → **503 fail-closed**. Una fila positiva conserva **409** i el motiu original de la font. Preservats `FOR UPDATE`, comparació binària de `DS_ORDER`, clau `DS_ORDER|` del claim i `UUID_INTENT` de la cua. Cap transacció econòmica, factura ni retirada s'ha inventat.

## Regressions i límits
El runner canònic `run-uc112-specialized-bank-reuse-no-db.php` incorpora **5 fonts × 6 modalitats** de fallada `prepare/execute/fetch` silent/exception, repetides per a **CURS i USOC_ALUMNE = 60 asserts**, més verificació de recuperació del cas net per canal. La prova PDO sintètica informa `errorCode()=HY000` quan `fetch=false` és error, i `00000` quan és absència legítima; no perd la reparació del mock de #976. Els errors PDO anteriorment esperats com a `PDOException` al tester ara es classifiquen **503**, que és el nou contracte segur.

**Proves:** regressions versionades en el mateix canvi, sense executar encara el runner original complet; revisió estructural del nou codi PASS. PHP `php -l` dels fitxers complets en checkout, MySQL8, Redsys i E2E **NO EXECUTATS**. Cal revalidar el HEAD i fer passar el gate de 16/41 subprocessos abans d'autoritzar qualsevol integració. #976 continua font del repositori ja compost, UC-115 PAUSADA. Sense merge, DDL, flags ni deploy.

## Compatibilitat dels runners genèrics amb el nou 503 · 20/10/2026

La prova `run-uc112-generic-bank-custody-replay-no-db.php` heretada de la integració anterior esperava `PDOException(1146)` per una taula signada absent i invocava `errorCode()` sobre un PDOStatement sintètic no inicialitzat. Adaptat al contracte nou **503 fail-closed**, retornant SQLSTATE sintètic explícit `00000` en consultes buides i `HY000` en errors de `fetchColumn`. Sis regressions noves comproven `prepare/execute/fetch=false` en replay ordinari i recuperació de duplicat **1062**, sempre 503 amb rollback. **No** s'altera la prova que exigeix propagar el PDOException original quan la col·lisió MySQL 1062 no correspon al mateix DS_ORDER. El runner especialitzat també actualitza l'esperat per a un `payment_transaction` fallit a 503. **Canvis versionats, execució dels dos runners complets NO EXECUTADA en aquest tall**; tests d'entorn també pendents.

## Execució nativa focalitzada del mètode exacte i ampliació de regressions · 20/10/2026

El mètode de producció **`assertBankEvidenceSourceEmpty()`** del blob `eb87465b0e1dd666bc0e830b1acf7372bbcfc555` s'ha extret **literalment** a un arnès PHP CLI 8.4.24 sense dependències remotes. **Identitat comprovada:** 1131 caràcters, FNV-1a32 `1087826537` tant al fragment local com a la font GitHub. **Sintaxi del harness PASS; execució real: 12/12 PASS, 0 FAIL**, amb `PDO`/`PDOStatement` simulats: `prepare/execute=false`, excepcions a prepare/execute/fetch/errorCode, `fetch=false` amb SQLSTATE d'error, `fetch=null`, consulta buida amb SQLSTATE `00000/02000`, SQLSTATE absent i evidència existent (409). Mai no apareix el missatge SQL privat al resultat. És un test de **mètode productiu extret** i no un E2E ni una execució del runner complet.

El runner especialitzat versionat ha incorporat els tres casos negatius que faltaven per font: `fetch_null`, `fetch_missing_state` i `errorcode_throw`. Això eleva el contracte pendent d'executar a **5 fonts × 9 fallades × 2 canals = 90 asserts**, més les dues comprovacions de recuperació neta. La cardinalitat descriu proves *escrites*, no tests PHP del runner executats. Els històrics 60 queden **SUPERATS EN COBERTURA DE FONT**, no canvien els resultats anteriors; encara cal executar el runner natiu complet i el gate 16/41 sobre checkout íntegre, MySQL i Redsys.

## Comptador de regressions PDO del replay genèric · 20/10/2026

**Defecte de la suite corregit en candidata:** `run-uc112-generic-bank-custody-replay-no-db.php` continuava amb `exit(... $passed === 29 ...)` després d'afegir sis comprovacions de PDO a la via ordinària i a la recuperació MySQL 1062. Per tant una execució amb totes les proves verdes hauria acabat en `exit 1`. El commit `c88d2a96f3e456c31ec939b4e2f7650b5a69734b` fixa el recompte a **35**, mantenint el requisit que no hi hagi cap `FAIL`. El commit `4c9257bdd4eb9d804e56722ac8946b3c59be2e7e` incorpora regressió de font a `uc112-pre-tpv-frozen-snapshot-contract.cjs`: el comptador 29 o l'absència del ramal 1062 fallen.

**Comprovació estàtica sobre GitHub:** 22 emplaçaments de `$check(` al PHP, 8 execucions addicionals dels dos bucles previs de cinc fonts, i 5 addicionals del nou bucle `3 × 2`: **22 + 8 + 5 = 35**. **Execució aïllada:** 3/3 fixtures Node del nou predicat de comptabilitat PASS; 13/13 casos PHP de les funcions de triestat del runner amb els nous denominadors 16/41 PASS. **No** s'ha executat el PHP de replay original de 35 casos ni els 16/41 subprocessos sobre checkout complet, MySQL8 o Redsys. Aquest és un error de **test/comptabilitat**, no una nova decisió funcional, fiscal o de banc.

[Evidència triestat del recompte](../../05-proves-i-evidencies/UC-112/2026-10-20-generic-replay-cardinality-35.json).
