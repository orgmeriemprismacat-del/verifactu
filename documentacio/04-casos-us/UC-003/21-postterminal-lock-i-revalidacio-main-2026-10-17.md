# UC-003 — Revalidació postintegració i error d'alliberament del lock (17/10/2026)

## Consolidació de la passada actual — 10 PASS exactes i dues fases del lock

La correcció del worker en [PR #1043](https://github.com/orgmeriemprismacat-del/verifactu/pull/1043) s'ha ampliat de manera acotada: un `RELEASE_LOCK` fallit **abans o després** de `markProcessed` no ha de provocar una segona transició de cua. Ara `terminalPersisted` identifica exclusivament l'èxit ja persistit, mentre que `lockReleaseFailed` propaga un error de cleanup *preefecte terminal* i deixa el job `PROCESSING` per a recuperació governada pel reaper/lock del mateix `DS_ORDER`. Aquest comportament evita que una connexió amb lock incert continuï processant feines. No es passa un error de negoci ocult per un PASS; l'error operacional es propaga al CLI.

**Evidència local exacta, PHP 8.4.24:**
- Worker PHP de producció, **Git blob `0d87c9cdd9c360778e6c5481c5d7be4b359e51ca`** (últim commit, comentari de recuperació actualitzat): `php -l` PASS.
- Runner aïllat incorporat a `sif/tests/run-uc003-postterminal-release-no-db.php`, **Git blob `e8d3e01549324ef3c613e7eec21c9516500cd4c0`**: `php -l` PASS.
- Execució literal del runner Git sobre el worker Git (amb dobles de repositoris, connexió PDO, lock, classificador i processador econòmic): **10 PASS / 0 FAIL**. Comprova resultat ja PROCESSED, cinquè intent, errors de cleanup abans del terminal en primer i últim intent, retorn normal, RETRY tècnic normal i claim obsolet. Ambdues empremtes calculades amb `git hash-object` local coincideixen amb els blobs publicats per GitHub.
- El workflow `.github/workflows/uc003-redsys-guard-unit.yml` inclou ara el runner de 10 casos i el contracte de manifest, amb `php -l`, sense MySQL. **NO EXECUTAT en Actions:** els jobs CI anteriors fallen abans de fer passos; el rerun del job `guard-unit` (run `38979631618`, intent 2) també ha fallat sense executar PHP. La suite canònica de **20 escenaris** i les proves MySQL/HTTP continuen NO EXECUTADES.

**Packaging en `main@04f2d65dadc08b91f0449bb32157fe5e251b5dd2`:** `sif/config/pay-domain-deployment.json` (blob `ed6511e40884ec3a30455ffbce048158e8d9900f`) declara **693 de 693** fitxers PHP/SQL obligatoris, 891 entrades SIF, sense duplicats. El contracte UC-003 de release declara 23 paths del nucli + 2 de projecció; contrast estàtic sobre el JSON dona **25/25**, sense omissions. **SUPERADA PER aquest SHA** la fotografia del dossier que descrivia 15 i després 3 omissions. Aquest control **no és** l'execució del runner PHP, del builder complet ni dels inspectors de release; no acredita desplegament.

**Estat real:** codi del nucli integrat prèviament (#994/#1014), correcció residual i proves dirigides en la PR #1043 (OPEN/DRAFT, no a `main`). Altres fronts #968 (receptor), #946 (postcommit WEB), #976 (GRUP i CLI) i #966 (documentació) continuen amb estat propi; aquesta PR no els modifica. Sense merge, migracions, FTP, activacions ni operacions econòmiques.

---

## Revalidació final del lot — proves exactes i manifest ja complet en main

**Tall reconsultat:** `main@04f2d65dadc08b91f0449bb32157fe5e251b5dd2` (17/10/2026). El worker, runner canònic de recuperació i workflow UC-003 no han estat modificats a `main` entre la base d'aquest lot i aquest SHA, segons comparació de fitxers. La PR #1043 continua OPEN/DRAFT i no integrada.

### PASS acreditat per bytes canònics de GitHub

- `sif/src/Service/RedsysCallbackWorker.php`, **blob exacte `4d07ff360bc5719946a7693ec05fc9ec096ca5df`** materialitzat localment, SHA recalculat amb `git hash-object`.
- `sif/tests/run-uc003-postterminal-release-no-db.php`, **blob exacte `45f251aef69c2f998001acefb3f5bbb73a26ec74`** verificat contra el mateix fitxer local.
- En PHP **8.4.24**, `php -l` dels dos fitxers: **PASS**; `php sif/tests/run-uc003-postterminal-release-no-db.php`: **8 PASS / 0 FAIL** (inclou el cas terminal al cinquè intent). Executa el **worker de producció real**, substituint només repositori/PDO, servei econòmic, lock, redactor i classificador amb dobles de prova dins del runner. No obre configuració ni MySQL.
- El control negatiu anterior sobre la versió sense guarda postterminal reprodueix la fallada. No s'ha executat de nou després de l'ampliació a vuit casos i no es presenta com un control negatiu actual complet.
- Aquest resultat **SUPERÀ PER aquest SHA** la limitació històrica anterior del dossier que només havia pogut reconstruir parcialment el worker i comparar un fragment FNV-1a. El resultat de **7 PASS** queda com a antecedent; l'evidència final de l'arnés autònom és **8 PASS**.

La suite canònica principal `run-uc003-worker-recovery-no-db.php` conté **20 escenaris**, però l'execució completa segueix **NO EXECUTADA** perquè no hi ha un checkout íntegre del repositori en el contenidor disponible. El workflow ja ha estat ampliat en #1043 per llançar ambdós runners quan CI funcioni. El rerun **només** del job de guard UC-003, run `38979631618`, intent 2, ha tornat a acabar en failure amb cap pas executat: **FAIL d'infraestructura, no resultat de les proves PHP**.

### Manifest PAY: omissió de codi eliminada en main (verificació estàtica)

`main@04f2d65...`, `sif/config/pay-domain-deployment.json` blob `ed6511e40884ec3a30455ffbce048158e8d9900f`: **693/693** PHP/SQL obligatoris presents a `sifFiles`, **891 entrades SIF** i **0 duplicats**. La llista anterior de tres omissions GRUP, i abans de quinze omissions, queda **SUPERADA PER aquest nou tall**: no és correcte seguir-la com a bloqueig actual de declaracions. Però això no certifica un **paquet executable complet**: el builder, els inspectors i les dependències de WEB no s'han executat sobre aquest checkout, i queda la validació de release.

No s'ha editat cap fitxer propietari de #976, #946, #968 o #966. No s'ha fusionat codi, desplegat, executat DDL, canviat flags ni cridat Redsys, AEAT o SMTP.

---

## Verificació acotada de l'extracte PHP local

La còpia PHP utilitzada a l'arnés de 7 casos es va reconstruir manualment, però **el fragment crític** entre `private function processClaimedJob(` i `if ($exception instanceof StaleRedsysJobClaimException)` es va contrastar amb la branca: **2.222 bytes i empremta FNV-1a 32 `45fb210f`** als dos costats. És una empremta no criptogràfica i **no certifica el blob complet** del fitxer reconstruït. El test comprova realment el camí de decisió postterminal amb PDO, repositori i servei de lock simulats; no substitueix el runner canònic ni MySQL.

---

## Addenda — avenç concurrent del manifest PAY, 17/10/2026

**Reconsulta posterior:** `main@907d07c1ca3dad0d71f5679bde8fe27ccdd70424`; el manifest `sif/config/pay-domain-deployment.json` ha avançat al blob `ae24f6b95d7f18f3984fab3423a0aab5cda584a2`. El nou tall té **693** fitxers PHP/SQL obligatoris, dels quals **només 3** no consten a `sifFiles`:

```text
public/api/redsys/group-status.php
src/Service/RedsysGroupPaymentStatusPolicy.php
src/Service/RedsysGroupPaymentStatusService.php
```

El manifest declara 888 SIF + 124 WEB + 645 WEB runtime; cap ruta declarada inexistent i cap duplicat SIF. **SUPERADA PARCIALMENT** la fotografia de 15 omissions del baseline `89859625...` d'aquest dossier: és evidència històrica correcta per aquell SHA, **no el bloqueig actual**. Les tres omissions noves són de GRUP (front propietari #976); no es fan canvis competidors al manifest. El builder complet i els inspectors continuen **NO EXECUTATS**; 3 absències documentals de runtime són suficients per impedir qualificar el paquet com a complet. Un nou merge pot tornar a alterar l'inventari.

El worker `RedsysCallbackWorker.php` i el runner de recuperació no han canviat entre `main@89859625...` i aquest tall, segons compare de paths. La PR #1043 continua separada i sense autorització de merge. GitHub Actions del seu HEAD dóna failure amb job `guard-unit` **sense passos** (run `38976581071`, job `117227367903`): això no executa els 20 escenaris.

---

## Tall i governança

- **Repositori:** `orgmeriemprismacat-del/verifactu`.
- **Base immutable d'aquest increment:** `main@89859625f94629c56d83649cf7c62358a962f22d`. Contrastats `AGENTS.md`, `00-control/01-governanca/registre-decisions.md`, protocol DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01..06, dossier UC-003 i PR relacionades.
- **Fet rellevant verificat:** #994 (worker normalització terminal), #1014 (classificador i guard de persistència), #902 (consumer/manifest) i #860 (builder) ja consten **merged**. Els blobs de `main` són l'autoritat de codi, no els textos de PR anteriors.
- **Fora de l'abast:** fiscalitat de variants, executor multi-receptor, correus, operació manual d'incidències, instal·lació de BD, deploy i flags. Cap regla fiscal/comercial nova ni decisió aprovada inventada.

## Defecte residual reproduïble: resultat terminal confirmat, però falla RELEASE_LOCK

`RedsysCallbackWorker::processClaimedJob()` manté el lock `DS_ORDER` durant el processament. Si `markProcessed()` té èxit i després `RedsysOrderCriticalSection::release()` llança una excepció, el `finally` sobreescriu el `return`. **Abans d'aquesta correcció**, el `catch` del worker tractava l'error d'alliberament com si el cobrament no hagués acabat: intentava `markRetry()` (o `markIncident()` en l'últim intent). El fencing acaba rebutjant aquesta segona transició perquè la fila ja és `PROCESSED`. Això pot emmascarar l'error real amb una excepció de claim obsolet i comporta una escriptura addicional innecessària; no és evidència que s'hagi revertit el CHARGE.

**Canvi propi a la mateixa frontera:** `sif/src/Service/RedsysCallbackWorker.php` (blob `9ed38792d5c23dbac187b4b8b2e27320b38388e6` → `4d07ff360bc5719946a7693ec05fc9ec096ca5df`) separa `terminalPersisted` del cleanup. El flag es fixa **només després del retorn satisfactori de `markProcessed`**. Si el `finally` falla després d'aquest punt, el worker propaga l'error sense tornar a invocar cap transició `RETRY`/`INCIDENT`. No es retorna un fals èxit silenciós, no esborra el rebut, no reemet la factura ni intenta recuperar un lock desconegut.

**Límit expressament mantingut:** si hi ha una fallada o resultat d'escriptura desconegut *abans* del retorn de `markProcessed`, aquest flag no acredita commit i s'apliquen les regles existents de fencing, conciliació i recuperació. L'alliberament real en MySQL i la pèrdua de connexió no s'han simulat amb dues sessions.

## Recorregut i estats de codi

| Tram/fitxer | Estat al SHA base | Canvi o límit |
| --- | --- | --- |
| `sif/public/api/redsys/callback.php` → validació, evidència signada, notificació i cua | Integrat a main | Canvis d'entrada/quarantena de #968 encara **en branca**; no duplicats |
| `RedsysCallbackQueueRepository` → claim, generació, fencing, resultat terminal | Integrat per #600/#602/#898/#1014 | Preservat; cap canvi de SQL/DDL |
| `RedsysCallbackWorker.php` → bloqueig DS_ORDER, preefectes, liquidació, terminal | Integrat #994 | **Adaptat en aquesta PR** només per error postterminal de RELEASE_LOCK |
| `RedsysWorkerResultClassifier.php` | Integrat #1014 | No modificat |
| `RedsysLegacySyncingProcessor.php` i projeccions postcommit | Integrat parcial | La PR #946 ja n'és propietària per l'extensió de la projecció i validació del CHARGE confirmat. No competir |
| `sif/scripts/process-redsys-callback-queue.php` | Integrat | El sanititzat de fallades d'arrencada/CLI és de #976, encara branca; no duplicar |
| `sif/tests/run-uc003-worker-recovery-no-db.php` | Integrat #994 | **Adaptat** amb un cas nou de release després de PROCESSED: 19→20 escenaris |
| `web/realitzaPagamentAutomatic.php` | Canònic amb cutover i drenatge; no PROD verificat | Còpia de `codi-drive/web-actual` **substituïda** per al circuit SIF, no importar INSERT fiscals antics |
| `original/web/realitzaPagamentAutomatic.php` | Històric immutable | No editar, no copiar secrets ni vies fiscals retirades |
| Documents/SMTP/AEAT/WEB.fact_rels | Consumidors separats | Ni `PROCESSED` ni aquesta correcció proven lliurament |

**SUPERADA PER aquesta revalidació:** la descripció de #994/#1014 com a codi pendent d'integrar o el manifest amb les tres dependències de classe absents **a main**. Els documents 17–20 conserven correctament els seus SHA històrics; no s'eliminen ni es donen per revalidats íntegrament. El README UC-003 de #966 segueix reservat a aquell front documental.

## Proves i oracles

1. **Nou test publicat al runner existent:** un PDO simulat provoca que `RELEASE_LOCK` retorni 0 després d'un `markProcessed()` reeixit; comprova una sola transició terminal, fiscal_status conservat, error de cleanup no emmascarat, cap RETRY/INCIDENT ni journal, i una sola crida al processador. El recompte esperat del runner puja de **19 a 20**; no s'han relaxat els 19 casos anteriors.
2. **Execució local complementària:** arnés PHP aïllat sobre una còpia reconstruïda del worker de la branca amb dependències simulades: **7 PASS / 0 FAIL**; el control negatiu desactivant la nova guarda falla com s'esperava. La còpia local reconstruïda **no ha estat verificada byte a byte contra el blob Git**, de manera que aquests set resultats són una comprovació de comportament de frontera, no una certificació de l'arbre canònic ni de la suite de 20 tests.
3. **Lint local:** la còpia reconstruïda del worker i l'arnés auxiliar passen `php -l`. **NO EXECUTAT:** lint dels PHP directament des del checkout Git d'aquesta PR, runner complet de 20 escenaris sobre aquesta PR, MySQL/InnoDB real, dues sessions, retorn HTTP, TPV sandbox, PDF/QR, AEAT, correus i hosting. Els failures anteriors de GitHub Actions amb `steps=[]` no són proves PHP fallides ni PASS.

### Comandes reproduïbles després de checkout (sense BD)

```sh
php -l sif/src/Service/RedsysCallbackWorker.php
php -l sif/tests/run-uc003-worker-recovery-no-db.php
php sif/tests/run-uc003-worker-recovery-no-db.php
php sif/tests/run-uc003-result-classifier.php
php sif/tests/run-uc003-queue-terminal-contract.php
```

## Paquet PAY: revisió del manifest *de main*, no de l'entorn

A `main@89859625...`, el manifest `sif/config/pay-domain-deployment.json` (blob `7f9f0398a4045798707152f1b5e1088b0a841efe`) ja conté **les tres dependències** que mancaven a #994. Contrastant el manifest amb l'arbre Git recursiu del mateix SHA (sense executar el builder):

- 869 fitxers SIF, 124 WEB i 645 WEB runtime declarats: **0 rutes inexistents**, 0 duplicats per col·lecció.
- El builder exigeix tots els PHP de `src/` i `public/api/`, i els SQL de `database/migrations/`: 689 fitxers requerits, **15 no declarats**. Per tant, no afirmar que el paquet és complet o que `--require-complete` pot donar PASS. El builder `6f69d0e6c44c805470489ff02159e6eee965606b` refusa omissions de runtime abans de crear sortida.
- La #976 (HEAD observat `a3043d6e317cfdce9bbfa049ed4d7c895b6462f9`) és propietària del manifest i es basa en un arbre més antic: la comparació dins del seu HEAD cobreix 684 fitxers requerits. **No s'ha editat el manifest ni creat una branca competidora.**

Rutes actualment pendents de declarar al manifest canònic (atribuir als seus fronts, no al runtime nou UC-003):

```text
database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql
database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql
src/Repository/UsocAffiliateDiscountSnapshotReader.php
src/Repository/UsocApprovedContractQuoteReader.php
src/Repository/UsocWebEnrollmentClassificationReader.php
src/Service/CapacityQuantityGuard.php
src/Service/SharedReceiptFiscalDocumentReader.php
src/Service/SharedReceiptFiscalDocuments.php
src/Service/SharedSingleRecipientWorkerBoundary.php
src/Service/StudentBalanceSummaryService.php
src/Service/UsocFundedCourseAmounts.php
src/Service/VerifiedCourseIntentRetirementService.php
src/Service/VerifiedIntentRetirementService.php
src/Service/VerifiedSharedIntentRetirementPolicy.php
src/Service/VerifiedSharedIntentRetirementService.php
```

## Pendents i límit de tancament

- **Pendent propi d'aquesta PR:** revisió de la correcció i execució del runner complet en un checkout materialitzat. La PR no és un merge autoritzat.
- **Altres fronts:** #968 receptor/quarantena, #946 projecció WEB, #976 CLI/manifest i #966 certificació documental. Registrar dependències per fitxer/prova, no copiar-ne la implementació.
- **Configuració i dades:** comprovar esquema `sif_test` descartable, `redsys_signed_callback_evidence`, `redsys_payment_intent`, `redsys_callback_queue`, `payment_transaction` i `payment_allocation`, claus i URL sandbox en espai privat, flags i cron; no executar DDL ni activar res en aquest lot.
- **Proves finals expressament ajornades:** concurrència real amb dos workers, autoritzacions/denegacions/duplicats sandbox, replays postcommit, documents i notificacions. Preservar evidència per SHA; cap resultat d'entorn s'infereix de GitHub.

**Estat:** UC-003 amb nucli comú integrat a main i un fix residual proposat **en branca**, però **NO COMPLETADA com a release** i sense GO PRE/PROD. Cap merge, FTP, desplegament, migració, secrets ni flags.
