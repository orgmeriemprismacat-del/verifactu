# UC-111 A111-04 — Consolidació de concessió postpagament #1046 (19/10/2026)

**Main contrastat:** `2e896a69ed75921cf65d157b1264f8590341eec5`, arbre `12cc1e74e4843dcc7f6fd946b56f555fb83e7342`. **PR font #1046:** `1b6a34184fac80e140bf6248074abb7dc6843756`. **Arxiu abans del moviment:** `archive/uc111-pr1046-before-main-reconcile-20261019`. Cinc fitxers exclusius de la PR **inexistents a main**; s'afegeix aquest dossier com a sisè path. No es restaura cap arbre antic, ni es modifica `original/` o `codi-drive/`.

## Norma vigent i dependències

`DEC-USOC-JASOM-SALDOS-2026-10-15-01` **ACORDADA**: la decisió de Secretaria de docent novell no dóna saldo immediat; la concessió és una única obligació promocional nominativa després de comprovar totes les factures emeses, imports facturats totals i pagaments monetaris realment confirmats/conciliats, amb control d'idempotència i caducitat. No és `credit_balance` ni un `CHARGE` bancari, i no genera per si mateix SMTP ni factura.

Aquest lot reaprofita `sif/src/Service/NovicePromotionGrantReconciler.php` i `NovicePromotionGrantService::issueForOperation()` **ja a main**. `sif/scripts/reconcile-novice-promotions.php` històric continua restringit a `sif_test` i no es reemplaça. El nou CLI és només una entrada administrativa manual protegida, no un segon algorisme ni un scheduler.

## Recorregut i controls

1. `php sif/scripts/process-novice-grants.php --preview --limit=N`: sense consultar config SIF, sense `PDO`, sense concessions; retorna `execution_performed=false`.
2. `--execute`: exigeix `SIF_NOVICE_GRANT_EXECUTION_ENABLED=1` abans de carregar credencials o obrir BD; en `SIF_ENV=production` exigeix també `SIF_NOVICE_GRANT_PRODUCTION_ENABLED=1`, i després comprova la BD física exacta (DEV `sif_dev`, PRE `sif_pre`, PROD `factures`, TEST `sif_test*` aïllada). **No s'ha activat cap flag**.
3. Només si tot és admissible crea `NovicePromotionGrantReconciler` i `NovicePromotionGrantService`, que són els propietaris de la comprovació econòmica. Batch manual amb límit 1–500, sense bucle o cron. Retorna només recomptes totals i `ok`, mai `failed_operation_refs`/identitats.
4. Conflictes, errors o suma incoherent `issued+reused+conflicts+errors != candidates` → fallada tancada i revisió. Repetició de cobrament/callback no crea un dret nou; la unicitat correspon al servei de domini, no a l'entrada CLI.
5. No enviar correu ni crear pagaments: el processador de notificacions és diferent, el transport AEAT/fiscal no depèn d'aquest flag.

**Dependències de codi:** font d'identitat/snapshot fiscal #1173, matrícula/outbox #1109 (DRAFT), receptor staging i guard estat #1018 (DRAFT), Secretaria/journal #915 (DRAFT i HTTP 503), evidències documentals #965/#1044 (DRAFT). Cap d'aquestes PR es considera integrada per tenir codi en branca. Cal revalidar replays, estats avançats, cobrament parcial, refund i E2E en entorn aïllat abans de GO.

## Blobs exactes promocionats

| Ruta | SHA Git font | Tractament |
| --- | --- | --- |
| `documentacio/04-casos-us/UC-111/2026-10-17-postpagament-worker-protegit.md` | `437d9062f5f141ec4763ee11770f61100c18f9e3` | font històrica del contracte |
| `documentacio/04-casos-us/UC-111/2026-10-18-reconciliacio-pr1046-grants.md` | `2a483b83e9027d7312538b25d195bdf8c2d685cc` | dossier històric preservat |
| `sif/scripts/process-novice-grants.php` | `228e757e04e55f14d345a2acdd9b880b7cdff7fc` | CLI nou, OFF per defecte |
| `sif/src/Service/NovicePromotionGrantExecutionGate.php` | `10af354e45032c6cffcc4f59e3ac159d3702ff3c` | gate pur nou |
| `sif/tests/run-uc111-grant-execution-gate-offline.php` | `4665458c65e162a78936e1d84106dec8e2754b50` | regressió reparada |

## Error real de prova corregit

El test anterior del gate creava un agregat amb 3 candidats (1 issued, 1 reused, 1 conflict) i, per provar l'èxit, posava només `conflicts=0`, deixant **2 resultats per a 3 candidats**. `NovicePromotionGrantExecutionGate::safeSummary()` retornava correctament `UC111_GRANT_RESULT_INCONSISTENT`, però el test esperava `ok=true`: **FAIL reproduït en execució nativa amb els blobs originals**. No s'ha relaxat el guard. Al mateix test, després de posar el conflicte a zero, s'ha transferit el candidat a `issued=2` i es manté `issued+reused+conflicts+errors===candidates`.

**Proves natives PHP CLI 8.4.24, sobre fitxers copiats byte a byte amb `git hash-object` coincident:**
- `NovicePromotionGrantExecutionGate.php` `10af354e45032c6cffcc4f59e3ac159d3702ff3c`; `run-uc111-grant-execution-gate-offline.php` `4665458c65e162a78936e1d84106dec8e2754b50`: **74 PASS / 0 FAIL**, lints **PASS**.
- `process-novice-grants.php` `228e757e04e55f14d345a2acdd9b880b7cdff7fc`: lint **PASS**. `SIF_ENV=development --preview --limit=37` retorna JSON `PREVIEW_ONLY`, `execution_performed=false`, `max_batch=37`, sense BD. `--execute` sense flag surt **codi 3** amb error neutre, abans de PDO. Amb `SIF_ENV=production`, flag genèric `=1` i segon flag absent, també surt **codi 3**, abans de PDO.

**NO EXECUTAT:** qualsevol `--execute` amb tots els flags, MySQL real/lock, HMAC/HTTP, Redsys/AEAT, test SIF complet, dades reals, SMTP, flags efectivament activats, DDL, DEV/PRE/PROD, deploy i E2E. No es pot declarar grant real ni `main` implementat sense merge.

## Estat i vigència

Documentació anterior de 17–18/10 preservada; **SUPERADA PARCIALMENT PER AQUEST DOSSIER** quant al head/main, el recompte antic de proves i el cas de fixture de suma inconsistent. No canvia la DEC vigent ni habilita PROD.

**DOCUMENTAT:** sí · **IMPLEMENTAT:** en PR #1046 · **PROVAT:** 74 PASS purs i gates CLI sense BD · **VERIFICAT entorn:** NO · **DESPLEGAT:** NO · **UC-111 acabada:** NO.
