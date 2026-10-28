# UC-028 — Evidència d'auditoria i correcció, 28/10/2026

**Base:** `main@ebc252d5fbe687741405b14262c1feddb821b272`.
**Execució:** `EXEC-UC028-AUDITORIA-CONSOLIDACIO-2026-10-28-01`.
**Resultat del sublot:** 40 proves PASS sobre la candidata; 14 fallades reproduïdes sobre els dos serveis originals de main. **Estat de la UC completa: PARCIAL.**

## 1. Què s'ha executat

PHP natiu **8.3.6**, extensió mbstring disponible. No hi ha drivers PDO en aquest runtime: la persistència SQL i els savepoints es representen amb PDO/PDOStatement simulats i una implementació de `PaymentActionEventWriter` dins les proves. No s'ha iniciat MySQL ni invocat TestDatabase, migracions, hosting, banc, AEAT o correu.

S'executen les classes productives reals de `ManualRefundService`, `ManualRefundActionService`, `PaymentService`, repositoris de pagaments/fons/factura, builder/validator, `TransactionRunner`, `PaymentActionGateway` i `PaymentActionAttempt`. No s'han substituït aquests serveis per stubs amb el mateix namespace. La simulació SQL rebutja consultes inesperades i modela estat persistent, transaccions, savepoints i fallades; comprovar-la no acredita SQL/locks reals.

El bootstrap canònic només afegeix la configuració sintètica de tests al procés PHP. No es canvia configuració efectiva d'aplicació ni s'activa cap flag.

| Comprovació | Resultat | Evidència |
| --- | --- | --- |
| Mateixes 40 proves carregant els dos serveis originals de main abans de l'autoload | **FAIL: 26 PASS / 14 FAIL**, exit 1 esperat per reproduir defectes | [baseline.txt](baseline.txt) |
| Mateixes proves amb els serveis candidats finals | **PASS: 40 PASS / 0 FAIL**, exit 0 | [fixed.txt](fixed.txt) |
| Lint dels dos serveis, nou test i runner | **PASS: 4/4** | [lint-and-diff.txt](lint-and-diff.txt) |
| `git diff --check` sobre els canvis productius i comprovació de whitespace del lot a publicar | **PASS** | [lint-and-diff.txt](lint-and-diff.txt) |
| Identitat de 63 fonts materialitzades sense canvi respecte del tall main | **PASS: 63/63** | [source-manifest.json](source-manifest.json) |
| PHP/drivers/extensions utilitzats | **COMPROVAT** | [runtime.txt](runtime.txt) |
| Inventari de propietat de paths de les PR obertes | **REVISIÓ ESTÀTICA: 192/192, zero errors** | [open-pr-overlaps.json](open-pr-overlaps.json) |
| Refresc de main i fronts abans de publicar | **REVISIÓ ESTÀTICA: mateix main, cap solapament nou** | [final-owner-refresh.json](final-owner-refresh.json) |
| Integració MySQL, concurrència, HTTP entre hosts, banc/Redsys, fiscalitat i notificacions | **NO EXECUTAT** | Gates i proves posteriors al dossier |
| Suite completa i branques dependents | **NO EXECUTAT en aquest lot** | Aquest conjunt no les substitueix |
| CI automàtica sobre el commit de codi `60fd0dfb0327c9bd87f3de52ece41fc8272b9556` | **FAIL d'Actions; tests NO EXECUTATS:** 14 workflows / 18 jobs, tots amb `steps=[]` i sense logs | [publication-ci.json](publication-ci.json); patró de la [incidència #235](https://github.com/orgmeriemprismacat-del/verifactu/issues/235) |

El log FAIL de baseline es conserva expressament: no és una fallada pendent dels fitxers candidats. Els defectes documentats als fronts #905/#1295 sí que continuen pendents del seu propietari/integració.

## Publicació i límit de CI

[PR #1390](https://github.com/orgmeriemprismacat-del/verifactu/pull/1390), esborrany obert. Commit de codi/dossier inicial: `60fd0dfb0327c9bd87f3de52ece41fc8272b9556`, parent directe del main fixat. Els 15 fitxers publicats es van tornar a llegir de GitHub i van coincidir byte a byte amb els preparats; els quatre PHP coincideixen amb els blobs provats del manifest. Main es mantenia a `ebc252d5fbe687741405b14262c1feddb821b272`.

Després de la publicació, els 14 workflows observats van retornar `failure`. S'han consultat els 18 jobs i, separadament, l'API de passos de cadascun: tots retornen `steps=[]`, sense logs. És el patró ja descrit a #235; no hi ha evidència que hagin arribat al checkout o als tests. La causa específica de plataforma/configuració no queda establerta per aquesta observació. **CI no és PASS i no és un error de test PHP/MySQL reproduït.**

Aquest afegit documental conserva els IDs de run/job del commit observat; no transfereix els resultats a futurs SHA. No s'han reexecutat workflows ni modificat permisos, facturació, configuració de runners o secrets. Quan es resolgui la incidència cal acreditar els checks del HEAD que s'hagi de revisar, mantenint separada qualsevol autorització de merge/desplegament.

## 2. Cobertura i reproducció dels defectes

Composició del conjunt: **23 proves noves** de frontera transaccional/manual, **12 proves existents** del builder i **5 proves existents** del TransactionRunner. Algunes proves executen diverses variants dins el mateix mètode; el recompte és de mètodes de test, no de peticions HTTP ni de casos al hosting.

| Bloc | Comportament que s'ha comprovat |
| --- | --- |
| Alta i selectors | UUID/número visible, import exacte, refund/assignació/claim, estat de cobrament i procedència completa sobre lots sintètics 20+80. |
| Propietat de la transacció | Èxit propi i aliè; cap commit aliè ni BEGIN ni canvi de connexió pel camí intern heretat sense origen. |
| Errors econòmics | Error de lectura/inserció de fons, segona fila de procedència i saldo insuficient de la mateixa factura malgrat saldo global suficient: després que el caller capturi i confirmi altra feina, no queda cap subprocés parcial. |
| Idempotència/reús | Mateixa clau i altra clau amb el mateix rebut extern retornen el mateix UUID. Reparació de procedència fallida preserva REFUND preexistent i desfà només els canvis parcials. |
| BEGIN/COMMIT/ACK | No èxit si BEGIN/COMMIT retorna false; neteja quan segueix activa la transacció; ACK perdut després de durabilitat no repeteix el writer. |
| UC086 | Parella REQUESTED/terminal amb UUID únics i correlació; replay auditat; fallada de procedència conserva REQUESTED/FAILED; fallada després d'escriure SUCCEEDED reverteix economia i terminal provisional. |
| Redsys manual | `REDSYS`, espais i capitalització: 409, REQUESTED/REJECTED, zero diners; booleans `provider_verified`/`refund_confirmed` no eludeixen el guard. Replay històric rebutjat preservant estat. |
| Tipus del mètode | Stringable, enter, booleà i array: 422 auditat abans del writer. No es crida `__toString()` per normalitzar un objecte que podria eludir la frontera manual. |
| Compatibilitat | El builder genèric continua acceptant el payload Redsys per al consumidor que verifiqui el proveïdor. La prova del builder no prova aquesta verificació externa. |

Les 14 fallades de baseline cobreixen sis variants de persistència parcial/reparació, dues de transacció/connexió sense origen, tres d'inici/commit/ACK i tres de frontera manual Redsys/tipus. Les proves que ja passaven a main es mantenen per comprovar la compatibilitat dels comportaments exercitats.

## 3. Ordres reproduïbles

Des de l'arrel d'un checkout complet de la candidata, amb PHP 8.3 i mbstring:

```bash
php sif/tests/run-uc028-refund-transaction-no-db.php
php -l sif/src/Service/ManualRefundService.php
php -l sif/src/Service/ManualRefundActionService.php
php -l sif/tests/Unit/ManualRefundTransactionBoundaryTest.php
php -l sif/tests/run-uc028-refund-transaction-no-db.php
git diff --check
```

Per reproduir baseline **sense reemplaçar el checkout ni tocar la BD**, carregar els dos serveis originals abans del bootstrap. Els tests i la resta de dependències continuen sent els mateixos:

```bash
uc028_baseline_dir="$(mktemp -d)"
git show ebc252d5fbe687741405b14262c1feddb821b272:sif/src/Service/ManualRefundService.php > "$uc028_baseline_dir/ManualRefundService.php"
git show ebc252d5fbe687741405b14262c1feddb821b272:sif/src/Service/ManualRefundActionService.php > "$uc028_baseline_dir/ManualRefundActionService.php"
cat > "$uc028_baseline_dir/prepend.php" <<'PHP'
<?php
require __DIR__ . '/ManualRefundService.php';
require __DIR__ . '/ManualRefundActionService.php';
PHP
php -d "auto_prepend_file=$uc028_baseline_dir/prepend.php" sif/tests/run-uc028-refund-transaction-no-db.php
```

Última ordre baseline: exit 1 amb 26 PASS / 14 FAIL. Els blobs originals són `cf41203e3c743cd48adc18751a881773d35ed986` i `554fd8a526fbcafc64283c7962b6219802fbed24`. El manifest conserva els blobs exactes dels quatre PHP candidats finals i les ordres efectivament utilitzades al runtime temporal.

## 4. Què no acredita aquesta evidència

No valida sintaxi SQL contra MySQL, foreign keys/índexs desplegats, ordre de locks, deadlocks, dues peticions concurrents, credencials/ACL reals, titularitat o retorn bancari, resposta HTTP entre Intranet i PAY, recuperació de fases acadèmiques, lliurament de correu/PDF, enviament AEAT ni homologació fiscal.

Els tests d'integració existents que requereixen BD no s'han llançat sense entorn. Les verificacions ajornades de les UC dependents es mantenen ajornades i no es converteixen en PASS per aquestes proves. No s'han afegit migracions, activat flags, fet FTP, desplegat ni fusionat res.

Les dependències de codi i decisions continuen explicitades al [dossier de recorregut](../../../04-casos-us/UC-028/01-auditoria-recorregut-2026-10-28.md) i la procedència a la [matriu](../../../04-casos-us/UC-028/02-matriu-consolidacio-2026-10-28.md). El registre d'auditoria i els PASS del sublot no tanquen UC-028.
