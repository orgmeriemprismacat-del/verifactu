# UC031 — Evidència de la implementació completada

**Integració posterior comprovada:** #1392 fusionada en `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`. [Rebut de main](../2026-10-28-integracio-main/main-integration-verified.json): 123/123 fonts executades i 185/185 fitxers necessaris amb els blobs previstos. Les bateries d'aquest directori no s'han repetit durant el merge; els PASS mantenen els seus hashes i entorns. **SUPERADA PER aquesta integració** la qualificació d'integració pendent del tall original següent.

Base main `ebc252d5fbe687741405b14262c1feddb821b272`. Composició sobre l'auditoria `00cb2042be913e8a36f488fee5cc5377a535c1e3`, publicada a la mateixa PR #1392. [Dictamen, regla i límits](../../../04-casos-us/UC-031/04-desenvolupament-complet-2026-10-28.md) i [procedència final/commits font](../../../04-casos-us/UC-031/05-consolidacio-implementacio-2026-10-28.json).

## Proves executades

PHP 8.3.6 amb PDO SQLite, DOM i mbstring. Dades exclusivament sintètiques, persistència SQLite en memòria i sessió/HTTP locals quan s'indica. Els helpers substitueixen sintaxi MySQL per SQLite i advisory locks per èxit sintètic; no qualifiquen concurrència, aïllament ni durabilitat d'InnoDB.

| Runner | PASS | FAIL | Tipus i evidència |
|---|---:|---:|---|
| sif/tests/run-uc031-producer-offline.php | 37 | 0 | Mètodes de productor, [log](producer-producer.log) |
| sif/tests/run-uc031-composition-diagnostic.php | 6 | 0 | Escenaris de composició, [JSON](producer-composition.json); 0 observacions |
| sif/tests/run-uc031-common-case.php | 6 | 0 | Runtime/store/source/service/executor reals, [log](producer-common-case.log) |
| sif/tests/run-uc076-common-closure-no-db.php | 19 | 0 | Assercions de cas durador i ACK perdut, [log](producer-common-closure.log) |
| sif/tests/run-uc076-offline.php | 36 | 0 | 34 runtime sense BD + 2 contractes estàtics, [log](producer-uc076-offline.log) |
| sif/tests/run-uc031-terminal-recovery.php | 40 | 0 | Certificat, integritat, FIFO, rollback i replay, [log](terminal-recovery.log) |
| sif/tests/run-uc031-read-model.php | 10 | 0 | Metrics/detail/summary reals sobre SQL, [log](read-model.log) |
| sif/tests/run-uc054-queue-alerts-pure.php | 76 | 0 | Política pura i comptadors, [log](run-uc054-queue-alerts-pure.php.log) |
| sif/tests/run-uc054-queue-head-no-db.php | 6 | 0 | PDO doubles del read model, [log](run-uc054-queue-head-no-db.php.log) |
| sif/tests/run-uc077-queue-sqlite.php | 18 | 0 | Worker/processor reals amb transport sintètic, [log](run-uc077-queue-sqlite.php.log) |
| sif/tests/run-uc077-recovery-clock-no-db.php | 12 | 0 | PDO doubles, [log](run-uc077-recovery-clock-no-db.php.log) |
| sif/tests/run-uc077-retry-clock-no-db.php | 11 | 0 | PDO doubles, [log](run-uc077-retry-clock-no-db.php.log) |
| intranet/tests/test-uc076-subsanation-workflow.php | 43 | 0 | Consumidor i SIF reals amb SQLite, [log](test-uc076-subsanation-workflow.php.log) |
| intranet/tests/test-uc076-invoice-selection.php | 26 | 0 | Selecció/serveis reals i read view sintètica, [log](test-uc076-invoice-selection.php.log) |
| intranet/tests/test-uc076-preview-recovery-contract.php | 35 | 0 | Consumidor real, respostes SIF sintètiques, [log](test-uc076-preview-recovery-contract.php.log) |
| intranet/tests/test-uc076-session-durability.php | 7 | 0 | Sessió PHP local, [log](test-uc076-session-durability.php.log) |
| intranet/tests/test-uc076-common-entry-http.py | 21 | 0 | HTTP/PHP/CSRF locals reals, autenticació/SIF sintètics, [log](test-uc076-common-entry-http.py.log) |

**No se'n publica una suma com a proves úniques:** set mètodes es comparteixen entre productor i offline UC076, i els escenaris/asser­cions/mètodes tenen granularitats diferents. El refresc final worker/consumidor inclou els mateixos 69 checks de workflow/selecció; només apareixen una vegada a la taula.

[Manifest de resultats i SHA256 dels logs](validation.json), [manifest productor](producer-manifest.json), [manifest final worker/consumidor](worker-consumer-final-manifest.json), [manifest de recuperació terminal](terminal-recovery-manifest.json) i [hashes de fonts executades](executed-source-hashes.json). Els manifests originals conserven les ordres i els paths temporals de l'execució; els logs necessaris estan en aquest mateix directori. Les fonts executades es fixen per hash, no per l'existència d'una classe.

Ordres reproduïbles des de l'arrel del repositori:

```bash
php sif/tests/run-uc031-producer-offline.php
php sif/tests/run-uc031-composition-diagnostic.php
php sif/tests/run-uc031-common-case.php
php sif/tests/run-uc031-terminal-recovery.php
php sif/tests/run-uc031-read-model.php
php sif/tests/run-uc076-common-closure-no-db.php
php sif/tests/run-uc076-offline.php
php sif/tests/run-uc054-queue-alerts-pure.php
php sif/tests/run-uc054-queue-head-no-db.php
php sif/tests/run-uc077-queue-sqlite.php
php sif/tests/run-uc077-recovery-clock-no-db.php
php sif/tests/run-uc077-retry-clock-no-db.php
php intranet/tests/test-uc076-preview-recovery-contract.php
php intranet/tests/test-uc076-subsanation-workflow.php
php intranet/tests/test-uc076-invoice-selection.php
php intranet/tests/test-uc076-session-durability.php
python3 intranet/tests/test-uc076-common-entry-http.py
```

## Revisió estàtica i preparació de paquet

**PASS:** lint dels 34 PHP canviats/nous del lot; [resultats i hashes](lint.json). Autoload real de les tres classes noves [PASS](autoload.log). Manifest PAY: exactament tres addicions, zero eliminacions i 1.294 entrades SIF; clausura de 1.058 PHP/SQL canònics contra l'arbre GitHub fixat. [Inspecció de manifest i propietat](packaging-inventory-review.json). La nota d'autoload pendent d'aquesta inspecció inicial queda superada pel log posterior d'aquest directori; build complet i generació de release no executats.

**PASS addicional de 3 contractes de fonts UC054**, separats dels escenaris runtime: [manifest](uc054-static-summary.json), [fallada inicial per SQL inline obsolet](uc054-static-before.log) i [log final](uc054-static-after.log). El test comprova la delegació comuna de metrics/worker/claim al selector, FIFO condicionat al certificat, lectura sense dades fiscals, HOLD i pressupost d'intents. No executa API, BD ni entorn.

La consulta de rutes, precedència de fonts, propietat de PR, comparació codi-drive/original, política AEAT, dependències i preservació d'històric és revisió estàtica. No es presenta com a prova d'entorn ni com una execució del monòlit legacy.

[Publicació dels quatre fronts i lectura dels 175 blobs](source-publication-verification.json): tots coincideixen amb les fonts preparades. [Ports de dependència i variants de manifest](source-dependency-ports.json): còpies exactes de main o del propietari del mateix increment, amb base i SHA; cap merge. [Enllaços i preservació documental](documentation-check.json): les notes de l'increment són additives i els enllaços nous resolen; dues referències UC130 ja absents del main fixat es conserven fora d'abast.

## Fallades reproduïdes i correccions

- L'[auditoria anterior](../2026-10-28/uc031-composition.json) conserva 3 PASS / 2 FAIL / 1 observació. La [sonda final](producer-composition.json) comprova sis acceptacions del contracte corregit i retorna exit 0.
- [Gate comú abans de corregir-lo](common-closure-before-fix.log): l'expectativa antiga PENDING/0→COMPLETED no corresponia al contracte nou. Ara exigeix revisió duradora sense aprovació/execució/certificat; ACCEPTED/REJECTED conserven els seus recorreguts i ACK perdut.
- La prova de rollback de certificat va detectar que SQLSTATE 23000 es traduïa erròniament en un missatge genèric de duplicat. El writer conserva ara la PDOException original si no existeix un resultat idempotent complet. Test final PASS amb rollback i recuperació.
- La fixture del worker necessitava representar la taula d'auditoria ja existent al producte. No s'ha afluixat el runtime quan falta la taula: falla sense claim ni transport. Les dependències absents del checkout parcial es van completar amb blobs exactes de main, sense canvis de producte.

## NO EXECUTAT / ajornat

MySQL/InnoDB real, locks, aïllament, concurrència i durabilitat; hosting i login real; HMAC/TLS entre hosts; navegador Chromium; AEAT TEST/PRE/PROD, certificats i evidències externes; PDF/QR/SMTP d'entorn; build complet, manifest de release, FTP, migracions, desplegament i activacions. La prova de SerialWorker usa transport sintètic i no estableix acceptació AEAT. El circuit no envia correus ni regenera factures com a efecte de la subsanació.

Es respecten #1309/#712/#723. Cap prova ajornada s'ha declarat PASS. CI remota no acreditada ni forçada; la fotografia de l'auditoria amb jobs sense passos es manté separada dels resultats locals. Només el codi en candidata té la qualificació DESENVOLUPAMENT COMPLET, dins de l'abast documentat.
