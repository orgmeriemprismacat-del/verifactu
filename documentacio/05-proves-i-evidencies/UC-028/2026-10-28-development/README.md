# UC-028 — Evidència de la continuació de desenvolupament

**VIGÈNCIA — SUPERADA PER [dossier 07](../../../04-casos-us/UC-028/07-tancament-desenvolupament-2026-10-28.md):** el patch de #903 és a la candidata. Els **72 PASS** provenen del mateix blob de ledger, assajat prèviament amb PDO simulat; no s'ha tornat a executar MySQL ni CI. El manifest històric `overall_development_complete=false` continua com a fotografia anterior; [estat de compleció](owner-coordinated-release.json).

**Codi de base:** `main@ebc252d5fbe687741405b14262c1feddb821b272`.  
**Main reconsultat final:** `d459ac45a1407994ea21a64aa3b97f054659518d`.  
**Publicació:** [PR #1390](https://github.com/orgmeriemprismacat-del/verifactu/pull/1390), branca `audit/uc028-consolidacio-20261028`; no merge ni desplegament.

## Resultats executats del candidat actual

| Conjunt | Resultat | Abast real i evidència |
| --- | --- | --- |
| Regressió transaccional inicial, preservada | **40 PASS / 0 FAIL** | Classes productives i PDO/events simulats; [log original](refund-transaction-no-db.txt). Sense canvis posteriors en aquells dos serveis. |
| Prova signada i custòdia | **34 PASS / 0 FAIL** | Verificador real amb extensió opcional de drets per UUID; [log](refund-evidence-course-change-no-db.txt), [manifest](refund-evidence-course-change-manifest.json). |
| Lector CourseChange | **42 PASS / 0 FAIL** | Snapshots, decisions/classificador, efectes i titularitat; SQL simulat. [Log](refund-binding-course-change-no-db.txt), [manifest](refund-binding-course-change-manifest.json). |
| Lector Cancellation | **41 PASS / 0 FAIL** | Cas/revisions, efectes, guards fiscals i destí únic; SQL simulat. [Log](refund-binding-cancellation-no-db.txt), [manifest](refund-binding-cancellation-manifest.json). |
| Workflow i procedència final | **61 PASS / 0 FAIL** | Nucli i productors econòmics canònics amb PDO simulat, mapa immutable i claims; [log](refund-workflow-producer-bindings-no-db.txt), [manifest](refund-workflow-producer-bindings-manifest.json). |
| Comunicació i recuperació final | **40 PASS / 0 FAIL** | Rebut complet, assignacions, claims, procedència i fonts; cap transport dins la transacció. [Log](refund-notification-producer-bindings-no-db.txt), [20 hashes](refund-notification-producer-bindings-manifest.json). |
| Productor independent offline | **37 PASS / 0 FAIL** | CLI real, política/claus efímeres i drets de crèdit signats; [log](independent-attestor-course-change-validation.log), [manifest](independent-attestor-course-change-validation.json). |
| Frontera PHP Intranet, preservada | **59 PASS / 0 FAIL** | Client HMAC i validacions reals, sessió/ACL sintètiques. Fonts d'aquell tall sense canvis; [log](intranet-validation.log), [manifest](intranet-validation.json). |
| Navegador/HTTP loopback, preservat | **13 PASS / 0 FAIL** | Pàgina/proxy PHP i JS/Chromium reals; SIF i sessió sintètics. Mateixa evidència Intranet. No reexecutat innecessàriament. |
| Repositori compartit main i #903 intactes | **FAIL funcional reproduït** | Un REFUND indirecte anterior impedeix el consum posterior; control directe PASS, rollback i zero commits. [Prova inicial](shared-consumer-dependency.json); el nucli final manté els casos de rebuig de main. |
| MAIN + hunk #903 només en còpia temporal | **72 PASS / 0 FAIL** | Regressions, recorreguts CourseChange/Cancellation i rebutjos; [log](owner-handoff-903-main-producer-bindings-no-db.txt), [56 fonts i manifest](owner-handoff-903-main-producer-bindings-manifest.json). **Proposta NO APLICADA.** |
| Control separat de CREDIT_CREATE amb scope | **1 PASS de reproducció; capacitat funcional FAIL** | Sense REFUND, traspàs ordinari 100 → crèdit amb scope 90 rebutjat 409. Cap nou commit i rollback íntegre; [log](unscoped-course-credit-producer-bindings-no-db.txt), [manifest](unscoped-course-credit-producer-bindings-manifest.json). No és error introduït pel retorn ni corregit pel hunk. |
| Lint PHP final | **49/49 PASS** | Fonts pròpies congelades, [log](global-php-lint-producer-bindings.txt), [hashes i resultats](global-php-lint-producer-bindings.json). |

No se sumen recomptes de suites que reutilitzen casos. L'assaig temporal inclou
regressions del nucli i no converteix el consumidor publicat en compatible.
La creació econòmica de Cancellation executa el servei i repositoris reals;
la factura/rectificativa preexistent i l'aplicació posterior de crèdit a una
tercera factura són persistències de fixture. No s'ha executat l'emissor UC005,
el productor complet d'aplicació de crèdit ni el procés acadèmic complet.

### Evidència històrica preservada i regressions reproduïdes

Les primeres execucions de [signatures26](refund-evidence-no-db.txt),
[workflow44](refund-workflow-no-db.txt), [notificacions32](refund-notification-no-db.txt),
[atestador35](independent-attestor-validation.log) i [proposta owner52](owner-handoff-903-no-db.txt)
es conserven amb els seus manifests. El workflow va passar també pels talls
[52](refund-workflow-course-change-no-db.txt) i [54](refund-workflow-course-change-replay-no-db.txt).

El compositor intermedi local que només comprovava procedència va donar
**36 PASS / 4 FAIL** davant les noves regressions de rebut/assignacions/claims;
el candidat corregit va donar 40 PASS. [Evidència abans/després](refund-notification-complete-result-manifest.json),
amb baseline i candidat identificats: el baseline no és el commit b75318.
El helper del hunk compartit també ometia claims: [reproducció](refund-workflow-claim-helper-baseline.txt)
i nova regressió amb tres variants al nucli61. Ara reutilitza la mateixa
verificació completa del workflow. La revisió independent ha comprovat que
el camí no invoca writers compartits ni produeix recursió.

PHP **8.3.6**, Node **24.22.1**, Chromium Headless **156.0.8078.73**. Els binaris
temporals i les dades de fixture no formen part de la release. Els tests amb
PDO simulat comproven les fronteres de servei i la coherència dels efectes
representats; no proven el planificador SQL, locks de MySQL o concurrència
de dues connexions.

Els controls d'error són deliberats: el runner del bloqueig compartit retorna
exit `1` quan reprodueix el defecte. No es compta com a suite verda. Els 72 PASS
de la proposta actual no substitueixen el FAIL de les versions publicades del ledger.

## Ordres reproduïbles sense BD ni serveis externs

```sh
php sif/tests/run-uc028-refund-transaction-no-db.php
php sif/tests/run-uc028-evidence-no-db.php
php sif/tests/run-uc028-course-change-binding-no-db.php
php sif/tests/run-uc028-cancellation-binding-no-db.php
php sif/tests/run-uc028-workflow-no-db.php
php sif/tests/run-uc028-refund-notification-no-db.php
php tools/uc028/tests/test-independent-attestor.php
PHP_BIN=php CHROMIUM_EXECUTABLE=/path/to/chromium bash intranet/tests/run-refund-registration.sh
php tools/uc028/tests/reproduce-shared-consumer-dependency.php
```

El darrer comandament té el resultat FAIL reproduït indicat. L'assaig positiu
del front owner exigeix preparar separadament una còpia exacta del ledger main
i aplicar-hi el [hunk documental reconciliat](../../../../tools/uc028/owner-handoff-903-main.patch),
sense canviar el fitxer canònic del checkout. Ordres i verificació de blobs al
[README de l'eina](../../../../tools/uc028/README.md). No s'ha executat cap
`TestDatabase`, migració, MySQL, import amb dades reals ni SMTP.

La comprovació directa de l'endpoint amb GET retorna 405 abans de configurar
BD. Els arguments invàlids de l'importador retornen ús/exit 2 abans del runtime.
Són comprovacions natives acotades; el circuit HTTP PAY autenticat amb BD real
continua pendent de l'entorn.

## Revisió estàtica, procedència i publicació

- [Cobertura estàtica final del runtime](runtime-overlay-producer-bindings-review.json):
  **48 referències PHP directes i 6 dependències transitives concretes**,
  cap dependència absent. No és prova d'un paquet desplegat.
- [Coherència dels hashes finals](final-evidence-source-consistency.json):
  **250 correspondències de fonts i manifests, zero discrepàncies**; són
  comparacions de bytes, no 250 proves funcionals noves.
- [Manifest individual de consolidació](development-manifest.json): cada fitxer
  propi, classificació, procedència, blob Git i SHA-256. Exclou el seu propi hash.
- [Overlay PAY/Intranet](../../../../intranet/config/refund-registration-deployment.json):
  **22 addicions PAY, 2 replacements inicials, 41 dependències PAY i 19 pins
  Intranet**. Composició estàtica de 1.294 entrades de main amb les 22 addicions:
  **1.316 entrades**; 17 serveis nous UC028. Signador offline exclòs del runtime.
- [Primer avanç de main](main-refresh.json), 6 commits / 28 paths, i
  [refresc posterior](main-refresh-producer-bindings.json), 17 commits / 299 paths.
  **82 paths de dependències UC028 sense canvis** en el darrer increment.
  El [darrer refresc](main-last-documentation-refresh.json) fins a d459ac45
  són 4 commits / 26 documents, sense codi ni manifest runtime modificats.
  Es conserva el registre de decisions final exactament, afegint l'entrada pròpia.
- [Dossier 03](../../../04-casos-us/UC-028/03-desenvolupament-recorregut-complet-2026-10-28.md)
  i [dossier 06](../../../04-casos-us/UC-028/06-procedencia-monetaria-2026-10-28.md):
  cobertura, errors i dependències reals; l'històric inicial es conserva a la
  carpeta d'evidències anterior.

Els fitxers canònics materialitzats només per executar aquest checkout parcial
no es publiquen com a novetats. El ledger compartit, PaymentService,
TransactionRunner, el client HMAC compartit i l'executor de canvi de curs es
preserven. `original/` i `codi-drive/` no s'han modificat.

## Estats que no s'han d'assimilar

**IMPLEMENTAT EN CANDIDATA:** font/productor, canal general, consum directe i
de saldo, procedència, auditoria, recuperació, comunicació i protecció de la
dependència compartida. **DESENVOLUPAMENT COMPLET GLOBAL: NO**, perquè un nou
REFUND_EXIT indirecte encara depèn de codi del front #903. Els lectors
CourseChange/Cancellation ja estan implementats; dades sense origen, dret o
vincle autoritatiu continuen rebutjades. La limitació separada de CREDIT_CREATE
amb scope no es confon amb el defecte de REFUND. Proposta temporal provada no
equival a fitxer owner publicat o integrat.

**NO EXECUTAT:** MySQL/schema/permisos efectius, dues connexions, deadlocks i
ACK de xarxa real; font independent i prova bancària/consentiments/contactes
reals; HMAC entre hosts amb sessió corporativa; SMTP i lliurament real; hosting,
FTP, migracions, activació de flags i desplegament. Seguiment específic a
[#1396](https://github.com/orgmeriemprismacat-del/verifactu/issues/1396).

## Publicació anterior verificada i CI històrica del commit b75318

Commit de desenvolupament publicat: `b75318acf7ec029c6233ea1e3042f5c1dbb68f8f`.
Els **76 fitxers** del lot s'han rellegit de GitHub i els 76 blobs coincideixen
amb els preparats; cap error de verificació. La branca continua oberta/draft,
sense merge. [Evidència individual i CI](publication-ci.json).

**CI REMOTA del commit de codi: FAIL; proves NO EXECUTADES.** Els 21 workflows
consultats acaben en failure; els 29 jobs tenen `steps=[]` i `logs_url=null`.
És coherent amb el patró d'arrencada/plataforma documentat a #235, sense
determinar-ne una causa específica. No hi ha cap PASS remot ni s'ha reintentat
cap workflow. Les comprovacions d'un eventual commit posterior de documentació
s'identifiquen separadament a la PR; aquests IDs corresponen només al commit
de codi indicat.

El defecte i la proposta coordinada, amb els SHA i les proves, s'han afegit a
[#739](https://github.com/orgmeriemprismacat-del/verifactu/issues/739) conservant
l'històric. Aquesta publicació no aplica el patch al front #903 ni converteix
la proposta provada en una dependència integrada.


## Publicació d'aquesta continuació

El SHA de la continuació amb els lectors i les comprovacions completes, la
verificació dels blobs remots i la CI corresponent es fixen al cos de la
[PR #1390](https://github.com/orgmeriemprismacat-del/verifactu/pull/1390). El
manifest identifica els bytes locals preparats i provats; el fitxer
`publication-ci.json` continua corresponent únicament a b75318 i no s'atribueix
al nou commit. Publicar no implica integrar main, habilitar el runtime ni
aplicar cap dels dos hunks documentals al front #903.


### Branca reconciliada, mateix codi provat

L'increment de lectors es va publicar a `6b3e204efff66a243cc79dfe8822a1bb3de6e5a1`
i se'n van verificar 69/69 blobs. El conflicte posterior de PR amb main s'ha
resolt preparant un commit amb únic pare d459ac45 i preservant els blobs del
codi i les proves. L'arxiu `archive/uc028-pre-main-20261028-6b3e204` conserva
els cinc commits anteriors. [Inventari](branch-main-reconciliation.json).
La revisió de la base no substitueix una prova d'entorn i no aplica #903.
