# P1 callbacks: continuació dels guards i cobertura CI

Data: 14/10/2026. PR #839, branca `fix/legacy-redsys-verified-custody-20261014`.
Base d'aquesta continuació: `4fd16eec209efaa1d5ca98eabf0c143e1ed0a0c5`.
No es modifica main ni es desplega a FTP, DEV, PRE o PROD. Cap operació bancària, SMTP, AEAT ni migració de dades reals.

## Defecte de codi corregit

La recuperació dirigida i el worker no validaven el mateix domini d'identitat que el bloqueig `DS_ORDER`. Per exemple, una ordre massa curta o amb separadors arribava a consultar PDO abans de ser rebutjada. Amb una connexió indisponible això podia produir un error d'infraestructura en lloc del rebuig de validació; en el repositori, una cerca dirigida podia començar una transacció innecessària.

`RedsysCallbackWorker::runOneForDsOrder`, `RedsysCallbackQueueRepository::claimByDsOrder` i `recoverStaleLockByDsOrder` ara validen abans de qualsevol accés PDO el mateix patró intern del bloqueig: 4–40 caràcters ASCII alfanumèrics. Es preserva el trim anterior i la compatibilitat amb les identitats internes ja encuades. NO es relaxa el contracte públic de Redsys ni la validació criptogràfica de l'entrada HTTP.

## Dobles de prova actualitzats, sense relaxar guards

El doble `Uc003LostClaimStatement` no implementava `fetchColumn` ni `fetchAll`; després d'incorporar la recuperació per ordre i els bloquejos, les crides global i dirigida acabaven amb `PDOStatement object is uninitialized`. La fila simulada tampoc contenia `DS_ORDER` i el test d'èxit comprovava l'última consulta, que ara és l'alliberament del bloqueig i no l'UPDATE de la cua.

S'ha substituït per `Tests/Support/RedsysGuardPdo`, que només simula consultes previstes i rebutja SQL inesperat. Es conserven els onze casos anteriors, s'amplien els casos d'entrada malformada i s'afegeix un dotzè cas: reserva substituïda després del commit, sense executar el processador i alliberant el bloqueig.

El cas correcte comprova explícitament aquesta seqüència: commit de reserva → bloqueig d'ordre → propietari vigent → intenció → evidència → processador → PROCESSED → alliberament. Els dobles registren l'última escriptura de la cua independentment de l'alliberament posterior.

Les proves pures construeixen el worker per reflexió amb cua/processador/generació coneguts, com ja fa el runner offline de recuperació. Les dependències d'incidències i redacció queden intencionadament sense inicialitzar: accedir-hi en aquests camins d'èxit o reserva perduda és una fallada de prova, no un reintent que pugui amagar un error del doble. No s'està provant el constructor, persistència d'incidències ni liquidació fiscal amb aquest mecanisme.

## Evidència local executada

PHP CLI 8.4.24. Fitxers de producció originals i fitxer de proves antic contrastats amb els SHA Git blob de la base abans de modificar-los.

| Execució | Resultat |
|---|---|
| Reproducció amb el doble PDO antic | Errors `object is uninitialized` en recuperació global i dirigida |
| Suite ampliada amb el codi de producció anterior | 10 PASS / 2 FAIL: validació prèvia de worker i repositori |
| Suite ampliada amb la correcció | 12 PASS / 0 FAIL |
| Suite existent de quarantena, replay i recuperació | 8 PASS / 0 FAIL |
| Lint dels 5 PHP nous/modificats | Sense errors |
| Workflow YAML i tots els blocs Bash | Parseig correcte i `bash -n` correcte |
| Bucle PHP del workflow, executables sintètics | 2 PASS: primer test fallit continua els 5 i retorna error; tots correctes retorna èxit |

```sh
php sif/tests/run-uc003-guard-unit.php
php sif/tests/run-redsys-ingress-concurrency-offline-tests.php
```

Les 20 proves PHP anteriors no són 20 proves MySQL. La suite de recuperació inclou un contracte estàtic HTTP, i les proves de cua simulen PDO/processador. Les dues proves del bucle Bash validen l'orquestració amb executables sintètics, no les suites de signatures ni Node.

## Workflow corregit

El workflow afegit a la base no invocava `run-redsys-ingress-concurrency-offline-tests.php`. Ara l'inclou juntament amb el runner UC-003 i les tres suites PHP legacy ja previstes. Una fallada d'una suite no impedeix executar les restants, però el pas continua retornant error. Node pot executar els seus contractes després d'una fallada PHP si checkout i configuració Node han acabat correctament. No s'ha afegit `continue-on-error`.

Es conserven resultats TSV, logs individuals, lint i SHA del checkout provat; el job MySQL conserva preflight i log d'integració. Els artifacts tenen noms per execució/intent i retenció de set dies. Cap secret de producció s'incorpora al workflow; MySQL segueix sent un servei efímer amb `sif_test_redsys` local i credencial sintètica.

## Estat de la CI consultada, no confondre amb les proves locals

A la base `4fd16ee`, el workflow `P1 Redsys executable verification`, run `38540779826`, figura amb el job inicial `01 Runner allocation (no DB)` fallit; els jobs PHP/Node i MySQL figuren `skipped`. La consulta de passos ha retornat una llista buida i la de logs, `BlobNotFound`. No hi ha evidència que s'hagin executat les suites ni prou informació per atribuir la causa arrel a facturació del compte, al runner o al codi.

El workflow modificat s'ha comprovat localment pel que fa a estructura i bucle de proves; això no acredita l'execució allotjada per GitHub. Aquesta nota no anuncia resultats futurs.

## Pendents separats

**A — Codi/revisió/integració:** revisar i integrar el conjunt de la PR; executar les altres suites de signatures i wiring no executades en aquesta continuació; no declarar la recuperació econòmica històrica completada perquè existeixi custòdia o preview. Les correspondències ambigües continuen exigint un procediment autoritzat, no una nova factura automàtica.

**B — Entorn/dades:** executar les proves MySQL preparades i l'E2E DEV/PRE amb WEB, SIF i legacy separats; disposar de diagnòstic del runner; comprovar configuració real i evidència independent de l'adquirent per als cobraments antics que requereixin conciliació. Aquest entorn local segueix sense driver PDO MySQL ni servidor MySQL.

No es modifica el journal, les signatures, els imports, factures, assignacions ni estat històric VERIFIED. Aquesta continuació no concedeix GO de desplegament i no substitueix els pendents del document `CALLBACKS-P1-RECOVERY-GUARDS-2026-10-14.md`.
