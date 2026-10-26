# UC-047 — Estat vigent versionat i consum WEB

Data: 16/10/2026. **IMPLEMENTAT EN BRANCA #946; no integrat, verificat a entorn ni desplegat.**

## Abast i fonts fixades

Main revalidat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Parent d'aquest lot: `84d82173272f09ab0ff763a6fbb9472f2e7e3592` (journal), precedit de `6915822d849c20fedc7dbc14f5bea90536f4e4d6` (CLI). PR propietària #946, branca `audit/uc-047-postcommit-legacy-20261016`. El commit que conté aquest document fixa el codi d'aquest lot.

AGENTS, protocol DEC-GOV-2026-10-11-01, registre, dossiers previs i paths de **111 PR obertes** consultats. Cap altre front obert portava el verificador, serveis/respositoris del resum o `web/PagamentRegalAutomatic.php`. No s'ha atribuït a main feina candidata. La branca és 257 commits darrere del main revisat; requereix reconciliació i revisió abans d'integració. No s'ha fet merge/rebase ni copiat globalment main.

**Regla aprovada:** [DEC-UC047-STATE-2026-10-16-01](../../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md), Meriem «sí clar» a l'últim estat confirmat SIF, historial i reintents sense regressió.

**SUPERADA PER aquest lot:** proposta UC047-STATE-01 i bloqueig funcional del canvi legítim d'estat a [02](02-journal-i-recuperacio-2026-10-16.md), lock per petició i absència de lector estructurat. Es preserven l'històric, conflictes d'identitat/grup/pertinença i reobertura explícita REVIEW_REQUIRED.

## Recorregut comprovat al codi

1. Els sis CLI manual/Redsys CURS/PACK/GRUP i el wrapper `RedsysLegacySyncingProcessor` entren després del commit SIF. PACK/GRUP mantenen la fase monetària anterior al resum. No es repeteix emissió ni cobrament per recuperar UC-047.
2. Els camins anticipats CURS, SHARED_RECEIPT i WITHDRAWN_COURSE_DEBT ara refresquen el resum després del seu projector monetari. El guard exigeix èxit, UUID de factura/pagament i sessió SIF sense transacció abans de qualsevol projector. El refresc d'un pagament tracta **totes les factures assignades**, no només la primera.
3. `LegacySummaryRecoveryService` normalitza fonts INSCRIPCIO/REGAL, serialitza per UUID de factura amb GET_LOCK i rellegeix SIF.factura, SIF.fact_rels i, si pertoca, payment_allocation + payment_transaction CONFIRMED. Els estats del domini són PENDING, PARTIAL, PAID, OVERPAID, REFUNDED i PARTIALLY_REFUNDED.
4. `LegacySummaryRevisionRepository` confirma un cursor operatiu monotònic per factura. Canvi del hash de número/estat incrementa la revisió, fins i tot si l'estat torna legítimament a un valor anterior. Mateix estat conserva revisió; no és una versió fiscal ni historial de tots els moviments.
5. El journal confirma la petició immutable v2 (revisió, hash, pagament desencadenant i fonts) abans del resum. V1 existent continua recuperable; mai es reescriu el payload antic.
6. El verificador comprova InnoDB i bloqueja les files WEB en ordre. Manté el resum i notes històriques existents. `VersionedLegacySummaryRepository` escriu estat estructurat i historial en **la mateixa transacció WEB**; rebutja revisió antiga, divergència de la mateixa revisió i historial absent. Rellegim les postcondicions abans de commit.
7. Només després del commit WEB es confirmen els checkpoints per font UPDATED/ALREADY_SYNCED al SIF. El servei rellegeix l'estat SIF després del commit; si ha canviat, convergeix de nou, màxim tres passades. Canvi continu retorna 503.
8. Recuperació antiga rellegeix l'estat vigent i, després de verificar-lo, enllaça la petició anterior com SUPERSEDED. L'enllaç també està protegit contra retrocés de revisió; els items i events antics es conserven.
9. `web/inc/SifLegacySummaryReader.php` llegeix l'estat estructurat. `web/PagamentRegalAutomatic.php`, amb el cutover REGAL existent, deixa de prendre FACT_REL com a prova d'estat vigent si existeix projecció: PAID/OVERPAID pagat, avisos explícits per parcial/devolucions. No s'anuncia l'import original com a saldo pendent parcial. Zero projeccions conserva fallback històric; diverses factures per font o esquema inaccessible fallen explícitament. No es canvien drets acadèmics ni imports.
10. Notificació CURS s'encua després del resum verificat. UC-047 no genera PDF, factura, correu ni enviament AEAT. El worker existent propaga errors a la seva incidència general; el journal UC-047 no crea per si mateix errors_verifactu ni reobre jobs.

La sincronització és **eventual**: cap transacció distribuïda ni lock fiscal entre servidors. Un canvi després de l'última observació necessita refresc posterior. L'historial conserva els estats observats/projectats, no promet capturar transicions no observades.

## Errors i eines de recuperació

- Indisponibilitat/lock ocupat: error transitori i RETRY quan existeix petició durable. Conflicte de font/identitat/grup o postcondició: REVIEW_REQUIRED; reobertura amb actor i motiu. La fase de captura del cursor pot fallar abans de crear petició.
- Rollback WEB no confirma items. Commit WEB amb ack SIF perdut es revalida idempotentment, inclòs canvi posterior d'estat.
- `php sif/scripts/recover-legacy-summary.php --projection=HASH`: inspecció de només lectura; aplicar/reobrir requereix les opcions explícites documentades a 02.
- `php sif/scripts/refresh-legacy-summaries.php --max=50`: selecció de factures conegudes, sense escriptures. `--apply` refresca un lot finit (1..200); rotació LAST_CHECKED_AT evita que una font fallida bloquegi les altres.
- `php sif/scripts/refresh-legacy-summaries.php --invoice=UUID`: recuperació dirigida, també si la caiguda va ser abans del primer journal/cursor. Afegir `--apply` només a entorn autoritzat; no crida el productor fiscal. No es combina invoice amb max.
- Ambdues CLI privades validen parella física DEV (sif_dev/web_dev), TEST fixture (sif_test/sif_legacy_test), PRE (sif_pre/web_pre). **Producció/entorn desconegut continuen bloquejats.** No s'ha programat cap cron ni activat flags. El refresc automàtic no descobreix factures sense cursor: necessiten replay del productor o UUID explícit.

## Consolidació i procedència

Classificació relativa al parent indicat; els dossiers 00/01/02 conserven els SHA i comparacions prèvies amb codi-drive/original. Diferència respecte de l'origen no implica defecte.

| Fitxer o lot necessari | Classificació i justificació |
| --- | --- |
| Sis CLI i recover-legacy-summary.php | Ja consolidats **a la candidata anterior**, no a main; contracte estàtic reexecutat |
| LegacySummaryProjectionJournal, LegacySummaryRecoveryService, LegacySyncPostCommitVerifier, LegacySyncService, RedsysLegacySyncingProcessor | Adaptats al codi canònic de #946; es preserven guards, checks monetaris, journal i procedència anteriors |
| LegacySummaryRevisionRepository, VersionedLegacySummaryRepository, refresh-legacy-summaries.php | Implementació canònica nova; manca real de cursor/estat ordenat/refresc, no restauració de via antiga |
| web/PagamentRegalAutomatic.php | Adaptat sobre blob canònic `b26cc6c77ef84b84237143b37962cd4a69404e9b`; preserva identificació, URL de cobrament i flag existent. Referència codi-drive consultada; no promocionada sense adaptar |
| web/inc/SifLegacySummaryReader.php | Implementació canònica nova, substitueix la deducció de l'estat vigent a partir de FACT_REL per a projeccions SIF |
| Migracions SIF 000048 i WEB 000047 | Noves, pendents d'aplicació autoritzada. Journal SIF 000047 ja preparat en el parent |
| Runners offline, versioned, WEB reader, fixtures i CourseTest | Adaptats/nous a la candidata; tests existents preservats i ampliats |
| CourseLegacyPaymentSyncService i PrismaPayUrls | Ja consolidats; llegits per executar proves, sense canvi en aquest lot |
| original/ i codi-drive/ | Referència històrica intacta; cap desenvolupament ni promoció cega |
| ConnexioBBDDSTMT del hosting | Pendent de determinar en entorn: absent del tree parcial/camí consultat. Lector reprodueix la interfície que usa la pàgina real; falta constructor/HTTP amb wrapper real |

No queda cap fitxer d'aquest lot pendent de promoció des de codi-drive. La promoció pendent és integració autoritzada de la candidata al main després de reconciliar-la, no còpia de fonts històriques.

## Proves executades

PHP 8.3.6, PDO sense drivers de BD; fixtures simulades. `php sif/tests/run-uc047-offline.php`: **exit 0, 135 etiquetes PASS, 0 FAIL**:

| Runner | Resultat |
| --- | --- |
| Contracte CLI (estàtic) | 23 PASS |
| Focalitzat + CourseTest real sobre doubles | 7 PASS |
| Versionat (inclou recuperació i verificador anteriors) | 75 PASS |
| Lector WEB i predicates de la pàgina real | 30 PASS |

Sintaxi: **37 fitxers PHP PASS**, incloses dependències sense canvis. CLI amb arguments invàlids: exit 2 abans de config/connexions (recovery buit; refresh max=0 i invoice invàlid).

Cobertura: parcial→pagat, devolucions i retorns legítims, reintents antics, mateix estat idempotent, revisions obsoletes, conflicte de hash/identitat, fonts/pagaments aliens, rollback i ack perdut, historial absent, actualització estructurada perduda, motor MyISAM rebutjat, canvi durant commit, canvi continu, cursor SIF restaurat antic rebutjat, múltiples factures d'un rebut, guard abans dels tres camins especials. CourseTest executa el wrapper i servei monetari CURS reals sobre PDO simulats.

**NO EXECUTAT:** MySQL real, DDL, FK/collation/permisos, concurrència multiprocés/deadlocks/GET_LOCK físic, pèrdua de connexió real, constructor/templates/HTTP REGAL, wrapper BBDD hosting, camins monetaris nominals shared/withdrawn complets, suite oficial/CI, cues/CLI fiscals complets, PDF/AEAT/Redsys/SMTP, DEV/PRE/PROD. No s'han executat verificacions d'entorn expressament ajornades. Els doubles no proven durabilitat física.

## Dependències i passos posteriors

#994 worker UC-003, #976 GRUP, #969 notificacions CURS, #902 PACK/REGAL, #918 UC-053 i #883 històric continuen fronts separats. #838 writer WEB.fact_rels és merged i d'un altre circuit. No s'ha implementat cap correcció competidora ni s'han modificat els seus serveis propietaris.

Ordre de preparació autoritzable: journal SIF 000047, cursor/enllaç SIF 000048 i taules WEB 000047 abans de carregar el codi que les necessita. Validar collation de FK amb factura.UUID_FACTURA, InnoDB de totes les taules tocades, permisos del projector (lectura origen + operatius SIF + resum/estat/història WEB) i lectura WEB del nou estat. Les migracions només estan escrites. No inclouen backfill, secrets ni modificacions de ledger/factura.

A DEV/PRE cal comprovar amb dades sintètiques: pagament parcial/complet, devolució, mateix UUID amb diverses fonts, rebut compartit amb diverses factures, dos processos i reintent antic, crash abans de journal i després de commit WEB, caiguda SIF/WEB, conflicte grup i reobertura; després HTTP REGAL amb la configuració existent sense activar-la en aquest lot, notificacions idempotents i absència de nova emissió/cobrament. Producció i eventual programació del refresc necessiten revisió/configuració autoritzada separada.

**DOCUMENTAT: sí. IMPLEMENTAT EN BRANCA: sí, regla aprovada inclosa. PROVAT LOCALMENT: PASS acotat. VERIFICAT A ENTORN / INTEGRAT / DESPLEGAT: no.** UC-047 global no es declara acabada per aquests PASS locals. Cap merge, FTP, migració aplicada, flag ni correu.


## Addenda independent de compatibilitat mysqli i release — 16/10/2026

**Tall comprovat:** main `d86dbe48e24dc3156296b071f99cc0354ad4f418`; #946 HEAD anterior `1579155deca390e8cf64db44ef6db05648faa41a`. L'estat anterior de la secció de proves queda conservat com a fotografia del seu HEAD, no com a resultat de reexecució d'aquest nou lot. Aquest canvi es fa **a la mateixa PR #946**, sense implementació competidora, merge, migració o deploy.

### UC047-MYSQLI-01: incompatibilitat de la lectura WEB (corregida en aquesta candidata)

- `web/ConnexioBBDD_PreparedStatment.php` de main, blob `42776e8d4d7967203fdb254c3fdbac3ec254749d`, retorna un `mysqli_stmt` natiu de `prepare()`.
- `web/inc/SifLegacySummaryReader.php` cridava `$statement->num_rows()`, i la pàgina `web/PagamentRegalAutomatic.php` ho feia dues vegades abans d'entrar al lector. L'API nativa proporciona la **propietat** `$statement->num_rows` després de `store_result()`. El doble de prova anterior afegia un mètode inexistent i produïa un fals PASS de compatibilitat.
- Adaptats tots tres llocs de lectura a la propietat; el doble `Uc047WebReadStatement` ara ofereix la propietat `readonly` i cap mètode fictici. Test de contracte estàtic contra el constructor de la pàgina real. No es modifica la procedència legacy ni es restauren vies fiscals.
- **Reproducció local:** PHP 8.4.24, còpia exacta del lector del HEAD anterior i doble amb forma `mysqli_stmt`: `Call to undefined method NativeLikeStmt::num_rows()`. Amb la substitució puntual del lector: 3 estats (PENDING/PAID/REFUNDED) i absència de files PASS sobre un doble de propietat; lint dels dos lectors copiats PASS. No hi ha extensió `mysqli` ni BD en aquest executor: **NO és una prova real del constructor mysqli/HTTP ni reexecució de la suite #946**.

### UC047-RELEASE-01: manifest incomplet (NO CORREGIT; front propietari)

- `sif/config/pay-domain-deployment.json` és una allowlist. Blobs examinats: main `c1d4e4d2e8cdb4696edaf2f9117a37e2e5d70082`; #946 `9a98b9ca1954be7e94ac27c76c20ec0620cd7940`. Cap dels dos declara `src/Service/LegacySummaryRecoveryService.php`, `src/Service/LegacySyncPostCommitVerifier.php`, `src/Repository/LegacySummaryProjectionJournal.php`, `src/Repository/LegacySummaryRevisionRepository.php`, `src/Repository/VersionedLegacySummaryRepository.php`, `scripts/recover-legacy-summary.php`, `scripts/refresh-legacy-summaries.php` ni el WEB `inc/SifLegacySummaryReader.php`.
- `sif/scripts/build-pay-dev-overlay.cjs`, main blob `fbfd397803501acb3982136f81e038da160ca3cf`, rebutja explícitament un `src/*.php` no declarat i copia fitxers WEB enumerats. Per tant **FAIL de contracte estàtic de paquet** al tall; no s'ha executat el builder ni generat cap release. El diagnòstic és compatible amb la verificació independent del manifest de #994.
- **No s'edita el manifest en aquest lot**, perquè els fronts de composició #976/#902 i el builder #860 ja el gestionen. Cal incorporar aquestes dependències mantenint la resta de l'allowlist, verificar la paquetització i les dependències HTTP abans de publicar.
- #994 (worker), #976 (GRUP), #969 (CURS), #902 (PACK/REGAL), #918 (diagnòstic UC-053) i #883 (migració històrica) romanen dependències separades als seus respectius estats; aquest canvi no toca els seus serveis, flags ni fluxos monetaris.

**Resultat d'aquest lot:** correcció de compatibilitat mysqli dins #946 i prova de regressió ajustada; manifest FAIL en revisió estàtica i pendent del front responsable. Tests propis complets/CI/DDL/MySQL/HTTP/DEV/PRE/PROD **NO EXECUTATS**; els 135 PASS publicats al commit previ no s'han reexecutat. **UC-047 continua NO-GO** fins a conciliació amb main (PR dirty), composició i proves reals. La decisió DEC-UC047-STATE-2026-10-16-01 es conserva sense cap canvi de criteri.

## Reconciliació 17/10/2026 sobre main actual; canvis de checkout i verificació de paquet

**Base revalidada:** `main@907d07c1ca3dad0d71f5679bde8fe27ccdd70424`. **Font immutable de la PR #946:** `de6637fd6ecf625f58882816c66e5ee7dd8e2642`; còpia d'auditoria `archive/uc047-before-main-reconcile-20261017-de6637fd`. La candidata es reconstrueix **sense merge** sobre el main recent: 39 fitxers UC-047 identificats, 12 compartits tenen blob idèntic al merge-base i main, 26 són nous a ambdues bases, i **únic conflicte real** `00-control/01-governanca/registre-decisions.md`, resolt afegint només DEC-UC047 a la versió completa actual de main. No es copien versions antigues del registre. Cap fitxer de `original/` o `codi-drive/` modificat.

**UC047-WEB-SENTINEL-01 — corregit en branca:** `web/PagamentRegalAutomatic.php::mostrar()` descartava qualsevol estat SIF projectat quan `FACT_REL = -1` (sentinella legacy). El nou guard presenta estat SIF estructurat quan existeix, independentment de FACT_REL, i només conserva sentinella històrica quan no hi ha projecció. No concedeix dret acadèmic. El contracte de pàgina comprova sintàcticament aquest guard, **no equival a prova HTTP en el hosting**.

**UC047-CI-01:** workflow dedicat `.github/workflows/uc047-offline.yml` de lint + runner `run-uc047-offline.php`, i job separat que executa el nou contracte `sif/tests/Contract/uc047-release-manifest-contract.php`. El gate de paquet té un **FAIL esperat i no maquillat** mentre els manifestos de #976/#902 no declarin els serveis operatius i el lector WEB. No es modifica el manifest propietat d'altres fronts. L'existència del workflow tampoc certifica que GitHub Actions hagi executat cap job ni PASS de la suite.
 
**Abast de la reconstrucció:** codi original de #946 preservat per SHA a tots els fitxers excepte el registre adaptat, el guard WEB, el test de guard i aquesta addenda. Només dues incorporacions noves: workflow UC-047 i contracte de release. Les dues migracions SIF 000047/000048 i WEB 000047 segueixen **sense aplicar**; no E2E, no flags, no merge ni desplegament. Objectiu d'aquesta composició: eliminar divergència de base sense competir amb fronts fiscals, Redsys, notificacions o release.

## UC047-WEB-CLEANUP-02 i validacions executades (17/10/2026)

**Correcció en branca:** `ConnexioBBDDSTMT::prepare()` pot deixar `sentencia=false` si la taula no existeix o falla la BD. `SifLegacySummaryReader::read()` llança un 503 segur, però el `finally` de `web/PagamentRegalAutomatic.php` cridava `closeStmt()` sobre false, substituint el 503 per un error PHP. La reparació verifica que `sentencia` és un objecte abans de tancar el statement i garanteix `desconectarBD()` fins i tot si tancar-lo falla. No s'ha alterat el connector WEB compartit; s'ha ampliat el test de contracte de pàgina. Prova de constructor real/HTTP encara no executada.

**Local PHP 8.4.24 i SHA exactes:** lector WEB del candidat (Git blob `ac65560711313e24fffb6725f8253804c270f28a`) `php -l` PASS i **18/18** proves independents de sis estats, lectura pagat/pendent, fila absent, múltiples files, hash invàlid, ID invàlid i errors de `prepare/execute` amb doble de propietat `num_rows` (sense mysqli/BD real). Contracte de manifest (blob `156b8b07c1ac79633a9adb1924d4e7d745daa750`) `php -l` PASS, manifest sintètic incomplet exit 1 esperat amb vuit dependències i manifest sintètic complet exit 0 PASS. No s'ha tocat el manifest real.

**GitHub Actions:** workflow `UC-047 SIF WEB postcommit and release contract`, run `38977574800`, HEAD `0e0e3f890fbab4fd79a12a5e7d5efc513e70e995`: els dos jobs finalitzen `failure` amb zero passos i sense logs (`BlobNotFound`). Altres workflows del mateix HEAD fallen igual. No és execució fallida dels tests PHP; els tests de suite UC-047 del HEAD nou **NO EXECUTATS** a GitHub. No atribuir-hi els 135 PASS de la candidata anterior. Percepció de GitHub de la causa exacta del no-arrencada pendent de suport/administració.

**NO-GO pendent:** manifest compartit propietat #976, MySQL/DDL/GET_LOCK/HTTP, validació d'entorn, i integració autoritzada. No merge, deploy, flags ni migració executats.

## UC047-ENTRY-01 · Sense bypass del journal + proves canòniques (17/10/2026)

`LegacySyncService::syncAfterSifSuccess` ara rebutja amb conflicte 409 l'absència del PDO SIF **abans de cap consulta o escriptura WEB**. La signatura conserva el paràmetre opcional per compatibilitat de crida però no executa cap projecció no versionada. Els sis CLI i el wrapper Redsys ja lliuren la connexió SIF; les proves de baix nivell usen explícitament `LegacySyncPostCommitVerifier`. Això aplica la regla aprovada DEC-UC047-STATE-2026-10-16-01: journal i revisió són obligatoris per a l'entrada operativa.

`GiftLegacySyncProjectionTest` deixa de llegir/afirmar el codi de `codi-drive/` i comprova el consumidor canònic WEB, el predicat real del lector, el verificador aïllat i la denegació d'entrada sense SIF amb zero SQL. En `web/PagamentRegalAutomatic.php`, la vista de transferència desactivada retorna ara `''` en lloc de la variable `$mostrar` sense inicialitzar; afegida regressió a `run-uc047-web-reader-no-db.php`. No s'habilita transferència, flag o checkout.

**Proves d'entorn ajornades i no acreditades aquí:** suite completa després d'aquest canvi, MySQL 8, DDL, locks, HTTP/constructor real, Redsys/SMTP/AEAT, DEV/PRE/PROD. El manifest compartit PAY encara és una dependència de la PR propietària #976: el contracte `uc047-release-manifest-contract.php` ha de continuar FAIL si no declara els set paths SIF i el lector WEB. Cap merge ni desplegament.

## Consolidació UC047-ENTRY-01 sobre main del 17/10/2026

Reconciliació selectiva: `main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd`, font `9a9047f85545b5fb569eb5a4528bb82de03b9383` i 41 fitxers revisats. S'han respectat literalment les fonts dels 12 paths preexistents a main i s'han transportat les adaptacions ja provades parcialment en branca; les 28 peces noves són específiques d'UC047. El registre transversal s'ha reconstruït a partir del main recent afegint només DEC-UC047, sense perdre les decisions concurrents. Branques d'arxiu preserven els HEAD anteriors. No s'ha fet merge de PR ni activat codi a l'entorn.

El nou rebuig de `syncAfterSifSuccess` sense SIF PDO, els tests canònics i la vista REGAL desactivada amb retorn definit són en aquest lot. Les proves sobre el HEAD compost encara són **NO EXECUTAT** per manca d'executor GitHub Actions funcional; les proves d'entorn continuen ajornades. La configuració de release de #976 és una dependència de codi compartida no promocionada aquí. No SQL aplicat, secrets, FTP, flags ni deploy.

## 18/10/2026 — UC047-POSTFLIGHT-SCOPE-01 · Verificació posterior al commit WEB

**Defecte detectat en relectura del codi:** `LegacySummaryRecoveryService::project()` escrivia `VERIFIED` al journal abans de revalidar el SIF i, després, només comprovava `ESTAT_COBRAMENT`. Durant la transacció WEB podia desaparèixer o canviar la pertinença de `fact_rels` o la confirmació/assignació de `UUID_PAYMENT`; l'estat econòmic podia conservar el mateix valor, fent que el journal afirmés un èxit per una font que ja no era vàlida.

**Canvi acotat a #946:** després del commit WEB, repetir `assertSource()` (factura i número, estat, fonts i pagament desencadenant) **abans** del checkpoint `VERIFIED`. Si la validació falla amb 409/422, registrar `REVIEW_REQUIRED` per totes les fonts i exigir reobertura explícita; si falla per una indisponibilitat, `RETRY`. WEB pot haver confirmat el seu resum: no es promet rollback interservidor i la recuperació revalida SIF/WEB sense emetre factura o crear cobrament. Un canvi legítim de `ESTAT_COBRAMENT` manté la convergència limitada a tres observacions i revisions creixents.

**Regressions incorporades a `sif/tests/run-uc047-versioned-no-db.php`:** font retirada després del commit WEB (REVIEW_REQUIRED), pagament confirmat desvinculat després del commit (REVIEW_REQUIRED) i error transitori del SIF a la postverificació (RETRY i recuperació sense nova història WEB). Els dobles de PDO no acrediten l'aïllament/locks de MySQL; les noves regressions **no s'han executat encara en aquest HEAD**. 

**Representació UML revalidada:** [04-sequencia-postcommit-i-errors-2026-10-18.md](04-sequencia-postcommit-i-errors-2026-10-18.md). L'UML històric de `documentacio-pendent-validacio/` es conserva com a antecedent parcialment superat. Cap migració, merge, flag ni desplegament autoritzat.

## 18/10/2026 — reconciliació selectiva després del postflight

**Nou parent de la candidata:** `main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`. **Font immutable abans de reconstruir:** `22d528a6090e0dfb89515e52c0ca0e510f467355`, arxivada a `archive/uc047-before-postflight-rebase-20261018-22d528a6`. Els **42 paths** UC-047 s'han comparat contra el main del tall anterior `eedccad53b4b5a67bbdd7dc786590c71ec746fcd`: **0 canvis competidors** als 41 paths diferents de `registre-decisions.md`. La nova candidata trasllada selectivament els 42 blobs i només reconstrueix el registre des del main vigent afegint DEC-UC047. Això **no és un merge a main** ni s'ha alterat la PR propietària del manifest.

**Propietat de la correcció:** `LegacySummaryRecoveryService` revalida `factura`, `fact_rels` i `payment_allocation/payment_transaction` després del commit WEB i abans del checkpoint `VERIFIED`, amb les regressions de font/pagament retirats i caiguda SIF disponibles en branca. No s'ha executat el nou runner real sobre aquest commit. MySQL/locks, HTTP REGAL i operació d'entorn continuen NO EXECUTAT, i cap DDL, flag, cron ni desplegament autoritzat.

## 18/10/2026 — UC047-HISTORY-CHAIN-01 · Historial predecessor obligatori

**Defecte de persistència corregit:** `VersionedLegacySummaryRepository::apply()` comprovava el registre d'historial de la mateixa revisió en cas de reintent, però **en avançar de revisió** podia insertar la fila nova encara que faltés l'historial de la revisió WEB que fins aquell moment era vigent. Això permetia amagar una eliminació/corrupció de l'històric. Ara valida `VERSION_NO` (nombre positiu), número/estat/hash de la fila vigent i comprova el **registre d'història anterior amb la mateixa identitat i valor** abans de qualsevol INSERT/UPDATE d'una revisió nova. La incoherència retorna conflicte 409, rollback WEB i `REVIEW_REQUIRED` al journal; no es recrea automàticament l'històric absent.

**Regressions afegides a `sif/tests/run-uc047-versioned-no-db.php`:** falta de fila d'història de revisió 1 quan el SIF passa a revisió 2 i `VERSION_NO` WEB corromput; verificació que no s'afegeix cap fila nova ni es promou l'estat. Aquestes regressions estan preparades però **NO EXECUTADES** al nou HEAD en un executor real. No afecta dades fiscals ni la regla acordada DEC-UC047-STATE-2026-10-16-01.

## 18/10/2026 — UC047-WEB-STRICT-01 · mysqli estricte i secrets de BD

**Defecte reproduïble per contracte:** `mysqli_stmt` amb `MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT` pot llançar excepcions a `prepare`, `bind_param`, `execute`, `store_result` i `fetch`. El lector anterior només comprovava `false` i podia propagar diagnòstics de BD o un error PHP, en lloc del 503 sanititzat; també podia propagar `JsonException` en el càlcul de hash sobre dades textuals corruptes.

**Correcció en #946:** `web/inc/SifLegacySummaryReader.php` captura exclusivament els errors d'accés a dades i els normalitza a `SIF_SUMMARY_UNAVAILABLE` (503), sense convertir `0 files` en error ni amagar `SIF_SUMMARY_INVOICE_AMBIGUOUS` (409). `fetch` ha de retornar exactament `true` quan `num_rows=1`. La inconsistència de codificació JSON o hash roman `SIF_SUMMARY_CORRUPT` (409). Mai es dedueix cobrament d'una nota antiga per un error de consulta.

**Regressions afegides a `sif/tests/run-uc047-web-reader-no-db.php`:** excepcions de totes les fases del statement, `fetch=false`, filtratge de missatges sensibles i bytes UTF-8 invàlids. Són dobles de l'API mysqli, no connexions al hosting. El runner del nou commit està pendent d'execució; MySQL/HTTP i desplegament NO EXECUTATS. Cap canvi a `original/`, `codi-drive/`, secrets o permisos.

## 18/10/2026 — Evidència executable UC047-WEB-STRICT-01

**Prova local executada, no simulació documental:** PHP 8.4.24 sobre el **fitxer WEB real exacte** `web/inc/SifLegacySummaryReader.php`, hash Git blob `782bc2a5c16d9f93f771f110b473761b8c696b81` (contrastat amb `git hash-object` abans d'executar-lo). El runner autoproporcionat en aquesta PR `sif/tests/run-uc047-strict-reader-no-db.php` té hash blob `9f3bfd6d9d119fd0c919a0c460389b1c9753aea4` confirmat després d'executar-lo. Comandes:
```sh
php -l web/inc/SifLegacySummaryReader.php
php -l sif/tests/run-uc047-strict-reader-no-db.php
php sif/tests/run-uc047-strict-reader-no-db.php
```
**Resultat local:** dos `php -l` PASS i **26 PASS / 0 FAIL** del runner independent, sense MySQL, mysqli real, servidor WEB, SMTP ni dades de client. Es cobreixen sis estats i predicat pagat, zero/dues files, nou errors/retorns falsos de `prepare/bind/execute/store/fetch`, hash i UTF-8 corruptes i ID de font invàlid. Només una prova de contracte sobre doubles; no acredita l'entorn ni la suite principal.

**Integració al runner ordinari:** `run-uc047-offline.php` executa el nou fitxer en procés aïllat com a cinquè runner i el workflow hi fa lint. GitHub Actions continua sense passos executats al tall; **NO atribuir a CI ni a l'agregador complet els 26 PASS locals**. Aquest resultat no autoritza DDL, merge, deploy ni flags.

## 18/10/2026 — UC047-FACTREL-NULLZERO-01 · Relació històrica absent i grup SIF confirmat

**Dependència funcional aprovada però encara en branca:** [DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02](https://github.com/orgmeriemprismacat-del/verifactu/blob/integration/uc001-issue-document-web-20261016/00-control/01-governanca/DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md) (PR #939/#1015): `inscripcions.FACTURA_RELACIONADA` i `factures.factura_relacionada` comparteixen semàntica; `NULL`, zero i buit són absència legítima de factura/pagament del **registre legacy**, sense certificar absència d'una operació posterior al SIF. No es copia ni es declara integrada la decisió d'una altra PR.

**Defecte UC-047:** el verificador considerava `0` conflicte quan `fact_rels.FACTURA_RELACIONADA` del SIF aportava un grup positiu; `LegacySyncRepository` emprava `COALESCE(FACTURA_RELACIONADA, ?)`, que no assigna un nou grup a una fila on consta zero. La projecció podia acabar falsament en `REVIEW_REQUIRED` fins i tot amb SIF confirmat.

**Correcció acotada:** la lectura normalitza `NULL`/`0`/`''` i zeros inicials sense inventar pagament. Les referències positives i dins rang es comparen decimalment; negatives, textos invàlids, decimals, espais o desbordament fallen tancat amb conflicte/revisió operativa abans de modificar WEB. El repositori només emplena `FACTURA_RELACIONADA` si era SQL NULL/0 **i** el SIF li proporciona un valor positiu verificat; preserva els grups positius i el zero absent quan no n'hi ha un de nou. `PAGAMENT`, `A_PAGAR` i el ledger fiscal no s'alteren.

**Proves afegides:** `run-uc047-postcommit-no-db.php` per `NULL/0/'0'/'00'/''`, relació absent sense grup a assignar, grup positiu amb zeros inicials i valors malformats; mocks `SummaryDb` i `Uc047WebPdo` adaptats al CASE del SQL canònic. **NO EXECUTAT** el runner complet del nou HEAD fins tenir execució acreditada; la documentació/prova de la PR UC-001 propietària segueix separada. Sense merge, migració ni activació.

## 18/10/2026 — UC047-HISTORY-ORPHAN-01 · Estat WEB absent amb història existent

**Defecte de recuperació:** quan faltava `sif_legacy_summary_state` per una factura/font però hi havia files de `sif_legacy_summary_history`, la projecció podia tractar la font com a nova i insertar una revisió avançada sense reconèixer el trencament de la cadena d'història.

**Correcció #946:** amb transacció WEB pròpia i després dels locks, `VersionedLegacySummaryRepository::apply()` consulta existència d'història per UUID_FACTURA/SOURCE_TYPE/SOURCE_ID quan no troba estat actual. Amb història persistent retorna 409 i el journal registra `REVIEW_REQUIRED`; no recrea automàticament l'estat ni elimina les evidències. Una font realment nova, sense cap fila d'història, continua admissible encara que el cursor de factura ja tingui revisió superior a 1.

**Regressió:** `sif/tests/run-uc047-versioned-no-db.php` elimina només l'estat després d'una projecció vàlida, conserva l'històric i comprova que l'estat no es reconstrueixi; mocks `SummaryStatement` i `Uc047WebStatement` entenen la consulta d'existència. Les proves d'aquest nou HEAD **NO EXECUTADES** en MySQL ni en la suite global. No modifica factura/pagaments ni permisos; cap merge/DDL/deploy.

## 18/10/2026 — Execució local independent UC047-VERSIONED-PDO-01

**Evidència reproduïda durant aquesta revisió:** PHP 8.4.24. El codi executable de `VersionedLegacySummaryRepository.php` va ser copiat al banc de proves local byte a byte i contrastat amb `git hash-object = 1a4b0b8353eac76585876b01c1b5aaac6f7c7ba1`. També es van contrastar exactament `LegacySummaryRevisionRepository.php@f5586836d5d28f53d3e332eb2e2ea056da226d33` i `SifException.php@666b776e462322f5112b52908a178e9a026cc979`; **els tres lints PHP PASS**. Un banc sintètic local `PDO` amb commit/rollback simulat va executar **15 PASS / 0 FAIL** contra aquestes classes reals, sense MySQL: font nova que comença en revisió 4, reintent idempotent, avanç a revisió 5, reintent vell, col·lisió de mateixa revisió, història de revisió vigent absent, estat actual absent amb història present, `VERSION_NO` corrupte, hash corrupte i avanç legítim posterior amb història íntegra. La prova comprova la revisió **actualment aplicada** i el seu historial, no promet auditar automàticament totes les revisions històriques remotes.

**Distinció de proves:** això **no** és execució del runner `run-uc047-versioned-no-db.php` sencer ni prova SQL/MySQL/locks físics. El fitxer versionat d'aquest runner incorpora les regressions de cadena predecessora i estat orfe, pendents de reexecució a CI o a un entorn de desenvolupament amb repositori complet. Els 26 PASS locals independents del lector estan documentats en l'apartat `UC047-WEB-STRICT-01`. Total d'escenaris locals dirigits executats aquesta revisió: **41 PASS / 0 FAIL**, dues proves focalitzades sobre fonts exactes; no es sumen com si fossin la suite oficial.

## 18/10/2026 — UC047-GIFT-CLI-01 · REGAL manual i Redsys directes

**Defecte de cobertura:** `sif/scripts/process-manual-gift.php` i `sif/scripts/process-redsys-gift.php` acabaven amb `legacy_sync_executed=false` incondicional, tot i rebre `legacy_sync.relations` del productor fiscal SIF. El worker Redsys normal utilitza `RedsysLegacySyncingProcessor`, però aquests dos punts d'entrada directes podien deixar el resum REGAL sense projecció.

**Correcció limitada a UC-047:** amb `--sync-legacy` **optatiu i desactivat per defecte**, els dos scripts validen `ok=true`, UUID factura i número no buits, relacions i absència de transacció oberta abans de cridar el mateix `LegacySyncService::syncAfterSifSuccess(..., sifDb, uuidPayment)` que els altres canals. Només després del resultat durable `VERIFIED` marquen `legacy_sync_executed=true`; un error no desfa el commit SIF, i la recuperació és `recover-legacy-summary`/`refresh-legacy-summaries --invoice`, **mai una reemissió ni un CHARGE com a compensació**. Es manté la restricció d'entorn existent i no s'ha activat cap flag ni executat cap script amb dades reals.

**Proves i propietats:** el contracte `sif/tests/Contract/uc047-cli-projection-contract.php` s'amplia als dos scripts i comprova set paràmetres, sessió SIF, bandera optativa i propagació de resultat. Lint dels dos PHP, execució completa de CLI, E2E GIFT i notificacions **NO EXECUTATS** en aquesta revisió. L'ordre de l'outbox REGAL i els seus reintents pertany al front notificacions UC-017/019; no s'ha creat cap segon transport.

## 18/10/2026 — Reconciliació selectiva amb main actual després de REGAL

**Pare revisat:** `main@055e37d75ff5981290f998a5560f0a9eaeb0a670`. **HEAD candidat anterior preservat:** `8aeaf481f07c3e52b85f5b4d1bce91d061c03f9a`, branca d'arxiu `archive/uc047-pre-20261018-main-reconcile-8aeaf481`. El contrast per fitxer dels 46 paths de la PR #946 contra el merge-base anterior `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6` mostra **0 col·lisions de codi**: únicament el registre transversal `registre-decisions.md` exigeix reconstrucció a partir de main, conservant tots els seus canvis i afegint només la decisió UC047 que encara és en branca.

La candidata resultant trasllada selectivament els fitxers UC047 sobre la base actual, **sense merge a main, sense promocionar `original/` o `codi-drive/`, ni tocar el manifest propietat de #976**. La codificació del lector mysqli, la interpretació de FACTURA_RELACIONADA, la protecció de la història WEB i les dues CLI REGAL optatives queda preservada per blobs revisats. Els 41 PASS locals de PHP 8.4.24 proven només dos mòduls amb dobles i no acrediten el nou HEAD complet. Pendents de suite, manifest, MySQL/HTTP i proves d'entorn sense activar.

## Reconciliació sobre main 18/10/2026 · Writer WEB separat

**Parent del nou candidat:** `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. **Font d'auditoria preservada:** `b64d3f4e095d59e8b6e0c848e2e9fef3321a5fd3` a `archive/uc047-before-web-writer-main-reconcile-20261018-b64d3f4`. Els 49 paths de la PR #946 s'han comparat amb el main anterior `055e37d75ff5981290f998a5560f0a9eaeb0a670`: **cap modificació competidora** als fitxers UC047 excepte la divergència transversal de `registre-decisions.md`. El registre s'ha reconstruït únicament a partir de main amb la decisió UC047 vigent de la PR; no es sobreescriuen decisions d'altres fronts.

**Credencials dedicades:** `Uc047LegacyWebWriterConnection.php` implementat i connectat als vuit CLI directes i a `recover/refresh --apply`. Proves locals EXECUTADES amb PHP 8.4.24 sobre hashes Git exactes `8a1e2a5554bcac191a899ec3f79ee94e29c8ed41` (classe) i `6d8b0c54764b843c80db6d1df249e3973bbe1af2` (runner): **14 PASS / 0 FAIL**, dos `php -l` PASS. Això verifica només la frontera pura i la denegació prèvia a obrir PDO; cap permís real ha estat creat ni provat. El manifest exigeix ara **8 fonts SIF + 1 WEB**, encara fora del manifest canònic.

**NO-GO explícit del worker:** `process-redsys-callback-queue.php` és propietat de #976 i encara passa el lector `$legacyDb` als projectors; [comentari coordinador a #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6244153711). No s'han editat aquest bootstrap ni els projectors monetaris propietaris; falta injecció separada dels comptes d'escriptura i verificació de privilegis. Cap merge, DDL, flags, FTP ni desplegament.

## 18/10/2026 — UC047-WRITER-REAL-01 · Lector PAY diferent del writer WEB

**Defecte estructural confirmat:** les credencials `SIF_LEGACY_DB_*` estan designades per **lectura** de WEB segons `ConnectionFactory.php`, `ENVIRONMENTS.md` i DEC-BD-CREDENCIALS-2026-10-15-01. Els projectors UC047 escrivien a WEB amb aquesta connexió. Codi corregit sense donar privilegis al lector: `src/Database/Uc047LegacyWebWriterConnection.php`, `SIF_UC047_WEB_WRITE_*` independents i OFF per defecte, àmbit DEV/TEST/PRE i destí idèntic al reader. Els vuit CLI directes i `recover/refresh --apply` obren el writer per al resum; dry-run no obre writer. [Contracte i límits](05-frontera-credencials-escriptura-web-2026-10-18.md).

**Prova de frontera EXECUTADA localment:** PHP 8.4.24, 14 PASS / 0 FAIL i 2 lint PASS sobre fitxers byte-identificats com a blobs Git `8a1e2a55...` i `6d8b0c54...`. Comprova OFF, credencial de compte diferent, DSN coherent, impossibilitat de copiar secrets de SIF/INTRA, entorns autoritzats, transacció lectora oberta i fallada abans de fer cap SQL. No comprova privilegis reals ni l'activació de flags en hosting.

**Contracte complementari preparat, NO EXECUTAT:** quan un `UPDATE` de `inscripcions` o `regal` retorna `false` en PDO silenciós, el repositori ara genera 503 i el verificador ha de revertir el batch; proves `run-uc047-postcommit-no-db.php`. El bootstrap del callback Redsys i els escriptors de moviments comercials encara requereixen treball dels fronts propietaris, no s'ha modificat #976. El contracte de release espera 8 fitxers SIF + 1 lector WEB. No merge, ni DDL, ni SMTP, ni FTP, ni flags.

## 18/10/2026 — UC047-GIFT-ACK-GATE

Els CLI GIFT manual/Redsys optatius ara exigeixen explicitament `status=VERIFIED` i `projection_key` SHA256 vàlida abans de declarar `legacy_sync_executed=true`. Aquest guard no afegeix cap factura/cobrament ni activa l'opció; evita un fals èxit si un consumidor futur canvia el retorn del projector. Contracte CLI actualitzat. Proves PHP del nou HEAD **NO EXECUTADES**.

## 18/10/2026 — reconciliació de l'ACK REGAL amb main

**Font immutable del rebase:** `43d81f284bce22026923cda5ca47d77384eb7613`, preservada com `archive/uc047-gift-ack-before-main-reconcile-20261018-43d81f`. **Nou pare:** `main@f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc`. Els 49 paths d'UC047 tenien 0 col·lisions de codi amb el main actual excepte el registre de decisions transversal; el registre incorpora el contingut canònic actual més DEC-UC047, sense sobreescriure l'històric. S'ha preservat complet el commit concurrent `43d81f284bce22026923cda5ca47d77384eb7613`: GIFT manual/Redsys exigeix `status=VERIFIED` i `projection_key` SHA256 abans d'acceptar l'ACK, amb test de contracte. Només documentat/implementat; E2E i CI d'aquest HEAD **NO EXECUTATS**. No merge, DDL, flags ni desplegament.
