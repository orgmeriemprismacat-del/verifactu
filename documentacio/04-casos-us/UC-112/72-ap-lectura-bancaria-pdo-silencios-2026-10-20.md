# UC-112/72 · Alumne PrisMa: lectura bancària amb PDO silenciós, fail-closed

**20/10/2026 — implementat en la candidata [#1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181), no fusionat a `main`, sense desplegament. UC-112 continua PARCIAL / NO-GO E2E.**

## Regla vigent i recorregut

La decisió [DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md) només autoritza una nova ordre després de verificar expressament al banc el tancament definitiu sense cobrament de l'anterior. La matrícula UC-106 es conserva; UC-115 continua **PAUSADA**.

El checkout AP `PrismaStudentCourseCheckoutService::stageAndCreateIntent()` pren transacció i lock SIF de matrícula, revisa retirades verificades CURS/USOC, consulta la seva relació de notificacions/CHARGE amb `assertNoUnsettledIntent()` i, només si aquest gate i el de cinc fonts bancàries són coherents, prepara la nova operació/intent. No pot inferir saldo buit d'una consulta que ha fallat.

## Error reproduït abans del canvi

En el blob `PrismaStudentCourseCheckoutService.php@7e077fd139c2ba7e28eb51c907b7107105a71223`, `assertNoUnsettledIntent()` feia `$stmt->execute()` sense comprovar el retorn i després `foreach ($stmt->fetchAll(...))` directament. Sota `PDO::ERRMODE_SILENT`:

- `prepare()=false`: `Error` PHP no controlat, no error normalitzat.
- `execute()=false`: podia passar per zero intencions pendents i continuar el checkout.
- `fetchAll()=false`: `foreach(false)` emetia un avís i podia deixar continuar el checkout.

**Reproducció PHP 8.4.24 nativa**, text exacte del mètode extret del GitHub autenticat, 4.935 caràcters i FNV-1a `709d461c`, en classe de prova amb PDO/PDOStatement sintètics: **3 PASS / 3 FAIL**. Cap DB ni TPV real utilitzat.

## Correcció selectiva a #1181

Servei `sif/src/Service/PrismaStudentCourseCheckoutService.php`:

- **Abans** `7e077fd139c2ba7e28eb51c907b7107105a71223`; **després** `73c5af67d8f069e144ba1eb6881392dd48e5069a`, commit [`7970ecb8`](https://github.com/orgmeriemprismacat-del/verifactu/commit/7970ecb840149002ad392ebd579bd30883c422bf).
- `prepare()=false`, `execute()!==true` o `fetchAll()` no-array ⇒ `SifException::unavailable` (**503**, sense avançar al `DS_ORDER` següent).
- Una `PDOException` llançada en preparar/executar/recuperar el ledger també es tracta com a indisponibilitat 503, sense exposar SQL, credencials ni dades.
- Es manté literalment l'SQL de signatura/IDPAG, el `DS_ORDER` binari, la semàntica de `PENDING`, `REVIEW`, `CANCELLED`, la retirada bancària i la validació posterior. El caller preserva el seu `catch(Throwable)` de rollback de la transacció.

**Regressions publicades al runner existent** `sif/tests/run-uc112-specialized-bank-reuse-no-db.php@1cf815c1b8ba1e4306ac3cf8ac1acadead837505` (commit [`0d91fd12`](https://github.com/orgmeriemprismacat-del/verifactu/commit/0d91fd12609fc0b904456f882d098e3a9a0348ac)): sis modes de fallada PDO (tres `false` i tres excepcions), més la comprovació ja existent d'error SQL. La simulació de `fetchAll=false` utilitza `#[ReturnTypeWillChange]` en el fake, no modifica el tipus retornat pel runtime real.

## Proves executades, separades de les ajornades

| Prova | Estat | Abast |
| --- | --- | --- |
| PHP 8.4.24 sobre mètode original del nou blob, 5.730 caràcters, FNV `f803b04e` | **9 PASS / 0 FAIL**, `php -l` PASS | Classe isolada amb PDO/PDOStatement sintètics: consulta neta, sis fallades, mateix `PENDING` i `REVIEW` |
| Mutació local que inverteix `is_array` | **5 PASS / 4 FAIL esperats** | Detecta fals buit a `fetchAll`; mutant no publicat |
| Contracte JS original `uc112-pre-tpv-frozen-snapshot-contract.cjs@8740442e2ba4bae065f340daaf9d6f4f24f3a284` | **57/57 PASS** + **6/6 fixtures PASS** | Executat en V8 amb 20 fonts exactes GitHub i accés virtual a fitxers; no Node CLI |
| Dos mutants del contracte (invertir `is_array` i suprimir `fetch_false` del fake) | **56/57, 1 FAIL esperat cadascun** | Només còpies virtuals, fonts restituïdes |
| Runner PHP especialitzat complet actualitzat / gate de 38 subprocessos en checkout íntegre | **NO EXECUTAT** | No confondre les 9 comprovacions focalitzades amb l'execució del runner publicat |
| MySQL8 de dues sessions, Redsys, banc, CHARGE, AEAT/PDF/QR, SMTP, DEV/PRE i paquet físic | **NO EXECUTAT** | Entorns/autoritzacions i validació independent |

[Evidència exacta SHA, mutacions, resultats i límits](../../05-proves-i-evidencies/UC-112/2026-10-20-ap-silent-pdo-failclosed-native.json).

## Dependències que NO es dupliquen

El guard de cinc fonts `RedsysPaymentIntentService::assertNoBankEvidenceForReuse()` del main/candidata també té punts de `execute()` sense comprovació de retorn en mode PDO silenciós; en proves focals del mètode exacte (1.986 caràcters, FNV `fdc9d722`) es reprodueix **3 PASS / 4 FAIL** del contracte 503. És un **defecte del servei compartit sota el front propietari GRUP #976**, comunicat a [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6285066129), **sense una altra implementació competidora** aquí. El repositori `RedsysPaymentIntentRepository::findUnnotified()` de #976 ja té una correcció pròpia per als retorns falsos PDO, encara pendent de reconciliació amb #1181; el seu JOIN `DS_ORDER` sense `BINARY` continua com a dependència. No donar GO al reús bancari integral fins a consolidar i provar aquests dos elements.

**SUPERADA PER aquest dossier** únicament la interpretació que una consulta AP no finalitzada equival a manca d'intents Redsys. No altera cap decisió fiscal, bancària o acadèmica aprovada. Sense merge a main, migració, flags, FTP, dades, correus, cobrament ni desplegament.
