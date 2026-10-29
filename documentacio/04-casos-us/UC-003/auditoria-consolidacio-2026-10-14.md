# UC-003 — Auditoria i consolidació acotada, 14/10/2026

## 1. Tall, autoritat i límits

**Repositori:** `orgmeriemprismacat-del/verifactu`. **Baseline inicial de l'auditoria:** `78e6878c15b86092f80fc294c69df74a97a77d6c`. **Revalidació i nova base de consolidació (15/10/2026):** `main@d3a7f647770f2b9995502af99eb3f537f4d0399d`, que ja integra selectivament #898. És codi Git, no una fotografia de producció.

Nova lectura d'AGENTS, registre de decisions (blocs pertinents accessibles), protocol, README general/SIF/documentació, ENVIRONMENTS, instruccions de proves, plantilla de PR i dossiers UC-003. Aplicació del contracte d'operació dirigida de [fencing integrat](08-fencing-worker-integracio-2026-10-11.md), de DEC-GOV-2026-10-11-01 i de les regles vigents [DEC-FRAC-2026-10-11-01..06](../../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), referenciades també per la [matriu P1](../../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md).

**Abast efectivament revalidat:** entrada canònica, servei receptor, cua, worker, dispatcher, frontera CLI, sincronitzador i lectura del camí de liquidació CURS; mostres del checkout, callback i retorn WEB; comparació de procedència i reserva dels fronts oberts. La lectura de `RedsysCourseSettlementHandler` cobreix línies 1–230, no tots els seus auxiliars. No s'ha completat el tancament transitiu de totes les variants, generació PDF/QR, AEAT, transport SMTP ni administració d'incidències. No presentar aquests límits com a funcionalitat absent per defecte.

**Canvi executable:** només `sif/scripts/process-redsys-callback-queue.php`. No s'han mogut canals, modificat `original/` o `codi-drive/`, alterat cap servei fiscal compartit ni aplicat migracions. La revalidació no modifica cap decisió comercial o fiscal.

## 2. Regla vigent, no model històric

Un retorn del navegador no confirma diners. El callback canònic valida l'entrada i conserva notificació/cua; la liquidació correspon al worker. Un rebut confirmat no imposa una factura nova única: el camí CURS llegeix cobertura prèvia, assigna a les factures existents i emet només la part no coberta quan escau. Un rebut mixt conserva assignacions i un CHARGE. La regla compartida DEC-INT-PACK-GRUP-2026-10-12-01 no autoritza per si sola l'executor multi-receptor ni l'activació.

**SUPERADA PER aquesta revalidació:** les afirmacions d'absència del control `ok/uuid_factura/uuid_payment` i del fencing a `00-fitxa-funcional-quatre-estats.md` (§3.6 i P0-003-01/02) i a `03-proves-riscos-i-gates.md` (T-06/T-07, ports pendents), quan s'intenten aplicar al SHA nou. Els documents originals continuen conservats com a fotografies del 09/10; no s'eliminen motius, SHA ni resultats antics. La seva resta no queda revalidada automàticament.

## 3. Recorregut observat

| Tram | Productor/consumidor real | Persistència, sortida i límit |
|---|---|---|
| Preparació | `web/pagina_efectuar_pagament_automatic.php` → `PrismaPayUrls`, `CourseCheckoutPostGuard`, gate acadèmic i intenció UC-063 | Els primers 110 renglons comproven destí HTTPS, host PAY i ruta exacta `/api/redsys/callback.php`, tall/drenatge i autorització abans de crear intenció. El flux complet del formulari i tots els includes no s'han executat aquí. |
| Recepció HTTP | `sif/public/api/redsys/callback.php` → `RedsysSignatureValidator::decodeAndVerify` → `RedsysCallbackService::receiveCallback` | Només POST; no-store; configura comerciant. Cap crida d'emissió ni de registre de cobrament en aquest endpoint. La criptografia no s'ha provat dinàmicament en aquest lot. |
| Validació i cua | `RedsysCallbackService` → repositoris d'intent, notificació, cua i incidència | Transacció; intenció bloquejada; contrast import/moneda/terminal. Resposta 0..99 VALIDATED; denegació ERROR sense job; primera autorització d'intent no PENDING/caducat passa a REVIEW. Replay retorna el job existent, no recrea un job desaparegut. |
| Consum CLI | `process-redsys-callback-queue.php` → `RedsysCallbackWorker` | Argumentació estricta abans de configurar/obrir BD; identitat obligatòria, mode general o DS_ORDER explícit. Després configura SIF **i** connexió legacy. Limitació productiva preexistent preservada. |
| Claim i execució | `RedsysCallbackQueueRepository` → worker → `RedsysLegacySyncingProcessor` → dispatcher | Reclamació transaccional QUEUED/RETRY disponible, CAS amb rowCount, intent de claim numerat. Dispatcher valida SOURCE_TYPE/snapshot i exigeix un handler registrat. |
| CURS | `RedsysCourseSettlementHandler` → `PaymentService` o emissor `RedsysCourseReceiptIssuer` | Revalida intent i notificació, bloqueig per matrícula, reconcilia CHARGE existent en replay. Resol saldo/cobertura, factura prèvia i rebut mixt; propaga `invoice_allocations`. No s'ha executat MySQL ni el subgraf fiscal complet. |
| Altres variants | Wiring de PACK, GRUP, REGAL i USOC al CLI; WITHDRAWN_COURSE_DEBT condicionat pel flag existent | Inventari de consumidors, **no** certificat de funcionalitat de cadascun. No activar cap variant ni aprovar multi-receptor a partir d'aquest wiring. |
| Postcommit | `RedsysLegacySyncingProcessor` → serveis de projecció CURS/compartida/legacy; outbox CURS en el camí pertinent | Primer torna el resultat del processador interior. Després projecta WEB i, segons el camí, encua notificació. Una excepció encara retorna al tractament RETRY/INCIDENT del worker. |
| Terminal | Worker → `markProcessed` o `markRetry`/`markIncident` | PROCESSED exigeix `ok===true` i UUIDs no buits en worker **i** repositori. Les transicions comproven ID, PROCESSING, LOCKED_BY i ATTEMPTS. El journal d'incidència i la transició terminal comparteixen transacció. |
| Documents/notificació | Dependències UC-001/UC-019 i writer WEB #838, fora del delta CLI | Un UUID de factura i PROCESSED **no proven** PDF/QR READY, lliurament SMTP, acceptació AEAT ni projecció `WEB.fact_rels`. Cal contrastar aquests consumidors, no inferir-los d'una classe. |
| Retorn OK | `web/respostaOkPagamentAutomatic.php` → JS `mostrarRespostaOkPagamentAutomatic.min.js` | Mostra «pendent de confirmació» i evita afirmar PAID. El JS llegit tracta capçalera/peu, no consulta l'estat econòmic. No és un circuit complet de consulta/recuperació del pagament. |

```mermaid
sequenceDiagram
  participant R as Redsys
  participant H as Callback SIF
  participant Q as Intenció / notificació / cua
  participant C as CLI i worker
  participant P as Dispatcher i liquidació
  participant W as Projecció WEB / outbox
  R->>H: POST signat
  H->>Q: Transacció: contrast i recordReceived
  alt VALIDATED nou
    H->>Q: Enqueue únic
  else ERROR / REVIEW / replay
    H->>Q: Estat o job existent, sense nova liquidació HTTP
  end
  C->>C: Validar arguments abans de config/BD (delta del lot)
  C->>Q: Recuperar lock i reclamar general o DS_ORDER
  C->>P: Processar snapshot
  P-->>C: Resultat econòmic
  C->>W: Projecció postcommit segons variant
  alt Resultat complet i claim vigent
    C->>Q: PROCESSED amb fencing
  else Error tècnic / funcional
    C->>Q: RETRY o INCIDENT amb fencing
  end
```

El diagrama representa el camí compartit llegit; no afegeix un sender SMTP, un generador documental o una ruta administrativa no comprovats.

## 4. Errors i recuperació

- **Opció CLI incorrecta:** corregit en aquesta branca. Es rebutgen opcions desconegudes, arguments posicionals/separats, duplicats, objectiu buit i límit no enter canònic. Sortida 1 amb Usage, abans de `config/sif.php` i de qualsevol connexió.
- **KO o intenció caducada:** ERROR no encua; autorització tardana/no PENDING passa a REVIEW. No confondre retorn KO del navegador amb notificació bancària. La pantalla KO, recàrrega i caducitat del formulari no s'han exercitat amb HTTP en aquest lot.
- **Duplicat/contradicció:** replay canònic reutilitza; errors poden fer rollback. La custòdia durable de tots els rebuts signats desconeguts/contradictoris i el bloqueig de liquidació posterior són feina #839, no una propietat atribuïble al main revisat.
- **Lock caducat:** recuperació als 15 minuts; selecció dirigida amb igualtat binària de DS_ORDER. Fencing terminal ja integrat. No desfà efectes econòmics previs; #839 afegeix `assertClaimOwned` abans del processador i exclusió per ordre. Cal prova real amb dos workers.
- **Error després de commit SIF:** conservar UUID i idempotència, no iniciar un segon cobrament per arreglar WEB/correu. El wrapper propaga errors: SifException 409/422 o cinquè intent → INCIDENT; altres errors → RETRY amb 1/5/15/60 minuts. No tots els errors de projecció són reintents automàtics.
- **INCIDENT:** el CLI dirigit només reclama QUEUED/RETRY, no força la reactivació d'INCIDENT. El procediment administratiu autoritzat de resolució no queda validat aquí; no afegir un bypass ni una actualització SQL manual.
- **Retorn abans del callback:** no mostra PAID ni torna a cobrar automàticament. Falta demostrar al recorregut pertinent la consulta d'estat, la notificació efectiva o la resolució operativa; el text informatiu no substitueix aquest consumidor.

## 5. Procedència i classificació dels fitxers mostrejats

Els SHA són **blobs Git** al tall, no hashes de desplegament. La llista fixa les peces revisades; no és inventari exhaustiu de tota dependència transitiva.

| Fitxer | Blob | Classificació i actuació |
|---|---|---|
| `sif/public/api/redsys/callback.php` | `1eebe21a123457e2281e1eb41684ea5e576356fd` | Ja consolidat com a entrada SIF; ampliació reservada a #839. |
| `sif/src/Service/RedsysCallbackService.php` | `16705b43a1a1bb77999e1ac601057953b753d56f` | Ja consolidat; lectura del flux i alternatives. |
| `sif/src/Service/RedsysCallbackWorker.php` | `1f98f973feb9e4025bca17912829970a1106435f` | Ja consolidat per contracte terminal; preflight addicional només a #839. |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `23d49386d24a9155891e7e88c3e187fc70b435d6` | Ja consolidat per fencing/DS_ORDER; no modificar en competència amb #839. |
| `sif/scripts/process-redsys-callback-queue.php` | `87878f719dfe513c759116a49456341a4d13c9f1` | Adaptat per aquest lot. Comparació exacta de bytes; wiring econòmic intacte. |
| `sif/src/Service/RedsysCallbackDispatcher.php` | `46ab4f38ab819494fc46670826b1a737c7d946aa` | Ja consolidat; valida handler i snapshot. |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` | `9465957d4b90405398ce73223e9e507bd584b639` | Ja consolidat; no equival al writer durable `WEB.fact_rels` de #838. |
| `sif/src/Service/RedsysCourseSettlementHandler.php` | `4e017c7c3ad8da5db3d1f7f2ae28358310894e74` | Ja consolidat; lectura parcial 1–230, resta pendent de contrast transitivament. |
| `web/pagina_efectuar_pagament_automatic.php` | `ffefd4c21c226936cc280d7a35d3a0e649f93a30` | Adaptat canònic: 1–110 inclou PrismaPayUrls, host/ruta exacta i handoff. No sobreescriure amb la còpia PAY. #839 ocupa aquest fitxer. |
| `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php` | `a3a5620864a31368edae63c0cd378f57c8ea87aa` | Substituït com a font desplegable pel canal canònic; comparats 1–75 (gates/URLs). No és incorrecte pel simple fet de diferir. Sense promoció cega. |
| `web/realitzaPagamentAutomatic.php` | `25dec43354acb7d369650c93e8800129b2ee87d4` | Adaptació encara amb mutadors legacy; gate 410 amb tall complet. Substitució pendent de promoció/integració #839, no nova implementació aquí. |
| `codi-drive/web-actual/realitzaPagamentAutomatic.php` | `ac648c72925675afa451a1c80a940a9ce0329171` | Substituït per al camí SIF; mostra 300–337 conté INSERT factures/UPDATE inscripcions. NO promocionar mutadors. |
| `original/web/realitzaPagamentAutomatic.php` | `16400aaf2cd450391629a27af55cbbd1011a5bed` | Referència immutable: mostra 240–280 confirma els mateixos tipus d'escriptura antiga. Cap secret reproduït, cap canvi. |
| `web/respostaOkPagamentAutomatic.php` | `aac3493ff42743148e6e19d21c77f5bfea9106b1` | Adaptat i present; només retorn informatiu en el perímetre llegit. |
| `web/js1619773569/mostrarRespostaOkPagamentAutomatic.min.js` | `7e4812a82ede4fc03a01973bbad6d1ae606d4f07` | Dependència canònica llegida; AJAX capçalera/peu, no consulta PAID. |
| Includes, AJAX, CSS i altres assets de retorn/checkout no llegits transitivament | No fixats en aquesta passada | Pendent de determinar, no qualificats d'absents. Un asset idèntic a original pot ser necessari: **SUPERADA PER aquest criteri** la regla restrictiva d'exclusió per identitat de l'inventari històric, §§1/3. |

No hi ha cap port segur de codi-drive identificat fora dels fronts actius en aquesta mostra. El delta executable és una correcció sobre el canònic, no una restauració fiscal legacy ni una afirmació de consolidació completa dels canals.

## 6. Defecte reproduït i correcció

**UC003-CLI-01:** el parser ignorava una opció desconeguda. Amb `--worker-id=uc003-test --ds-oder=1234TEST` arribava a la frontera de connexió amb `targeted=false`, `limit=25` i ordre buida. `--dry-run`, que no existeix, també permetia continuar. Els duplicats sobreescrivien l'opció i valors com `--limit=1oops` es convertien a enter.

S'ha conservat la sintaxi `--nom=valor`, el límit per defecte 25, el rang 1..100, el trim i el límit preexistent d'ordre de 40 bytes. Ara es rebutgen opcions desconegudes/duplicades i límits no canònics **abans de carregar configuració**. No s'imprimeix el valor invàlid, no s'afegeix un mode dry-run i no es flexibilitza el gate productiu. La secció des de `try { $db = ConnectionFactory::make($config);` fins al final és idèntica byte a byte a main.

## 7. Proves executades i evidència

Entorn local: PHP **8.4.24 CLI**, `PDO::getAvailableDrivers()=[]`; conjunt de fitxers seleccionats, no checkout complet. El CLI baseline s'ha reconstruït des de la lectura GitHub i el blob calculat coincideix exactament amb `87878f7…`. No s'ha fet servir una reimplementació del parser. L'autoload real (`90a706911186688d3f4e81cdcd3ef137dddadbd8`) s'ha llegit: registra l'autoloader i no carrega configuració ni obre BD.

`php sif/tests/run-uc003-cli-boundary.php` copia **tot el CLI** a un directori privat temporal; substitueix únicament autoload/config per fixtures i intercepta `ConnectionFactory::make` amb una sortida sentinella abans de crear PDO. Subprocessos `PHP_BINARY -n`, entorn mínim sense secrets heretats; gate productiu forçat a OFF a la fixture; neteja al final. Les 32 comprovacions no executen el dispatcher ni cap efecte econòmic.

| Comprovació | Resultat d'aquest lot |
|---|---|
| Mateix runner sobre bytes de baseline | **FAIL de regressió reproduït:** 7 PASS, 25 FAIL. Dels 25: 15 arguments invàlids arribaven a la frontera BD simulada; 10 es rebutjaven però carregaven configuració abans. No són 25 errors econòmics provats. |
| Mateix runner sobre CLI corregit | **PASS: 32/32**, inclosos objectiu mal escrit, fals dry-run, duplicats, límits, ordre dirigida exacta, normalització existent i producció bloquejada. |
| `php -l` CLI i runner | **PASS: 2/2**. |
| Preservació del wiring econòmic | **PASS estàtic:** cua, handlers, transaccions, flags econòmics i comptadors després de la primera connexió no han canviat. |
| Runner existent `run-uc003-guard-unit.php` (11 proves) | **NO EXECUTAT aquí**; llegit i identificat, però no s'han materialitzat totes les seves dependències. No necessita MySQL; no atribuir-ne l'omissió a pdo_mysql. |
| Suite completa, MySQL, concurrència, HTTP i entorns | **NO EXECUTAT**; manca checkout complet/driver i no hi ha autorització per migracions o accés a entorns. |
| CI del nou canvi | Consultar el HEAD publicat; el resultat local no es presenta com a CI PASS. |

Reproducció del contrast, sempre amb el runner aïllat i mai executant el CLI antic directament:

```sh
mkdir -p .codex-temp/uc003
git show 78e6878c15b86092f80fc294c69df74a97a77d6c:sif/scripts/process-redsys-callback-queue.php > .codex-temp/uc003/main-cli.php
php sif/tests/run-uc003-cli-boundary.php .codex-temp/uc003/main-cli.php
# Esperat al baseline: exit 1, 25 FAIL de regressió.
php sif/tests/run-uc003-cli-boundary.php
# Esperat al delta: exit 0, 32 PASS.
```

L'[evidència JSON](evidencia-cli-2026-10-14.json) conserva els hashes exactes i el stdout abans/després. El workflow específic executa lint i el runner nou, sense MySQL ni secrets. No substitueix la suite SIF.

## 8. Dependències de codi reservades a altres fronts

| PR / SHA observat | Fitxer o frontera | Defecte/acceptació pendent i tractament |
|---|---|---|
| #839 · `4ceea0efa037399eeabf02729420502fedf8e857` | Callback HTTP, Worker, QueueRepository, signatura i custòdia | Lectura directa del worker de branca 1–140: GET_LOCK per ordre, assertClaimOwned abans d'efectes, assertWorkerMaySettle i finally release. Blob `c46b68519c676981c985e8b25db0f3ffa91a379c`. Encara no és main. Provar contradiccions signades, intent revocat, lapse/reclaim i replay; NO duplicar aquests fitxers. |
| #838 · `a34ace7af463409bf9fb43616672c80bd8edb37b` | InvoiceRepository, outbox/writer `WEB.fact_rels` | Writer nou i recuperació postcommit; llista de fitxers contrastada, implementació no certificada en aquest lot. Provar caiguda WEB sense segona emissió. La migració històrica informada com a feta és una qüestió diferent. |
| #841 · `a0b87f873dce7c17464d86c9dc7637a150563c91` | Runner SMTP, composer, transport i worker privat | Consumer i recuperació d'acceptació ambigua; llista de fitxers contrastada. No afirmar lliurament perquè hi hagi outbox. No crear sender competidor. |
| #835 · `c777c30b60cd96d2d0750f12d8b59c47ff38102a` | Snapshot/builder CURS, imports, descomptes i projecció | Precisió i cobertura de fraccions; llista de fitxers contrastada. Proves de rebut mixt 30+20 i fraccions petites corresponen a aquest front. |
| #861 · `4f4e1a667b25cc95df469df938d6d3e3d5a1f507` | SharedAtomicIntentConfirmationGate / payer resolver | Identitat classificable abans del cobrament compartit; no s'ha reimplementat la política. |
| #856 · `4a4dd6c4ee3f94cad7fee22b37b9b845ad2ec581` | PACK/GRUP multi-receptor | Guard/preflight en branca no equival a executor N-F1/1 CHARGE ni a GO. |
| #852 · `14a38ecf90262b98bfeb741b242d854d535b1302` | Assumpció escolar excepcional | Llista de fitxers contrastada; separar del GRUP ordinari. No bloquejar tota compra GRUP pel seu estat. |
| #837 · `38702e7f6657b93ccf4a1f5ab1c8a218c9794f5f` | REGAL UC-017/018 | PR declarada APARCADA; no s'han reprès les verificacions ajornades ni activat el cutover. |

Estats de PR segons la consulta, no permisos d'integració ni proves dels seus caps. El delta CLI no apareix a les llistes de fitxers revisades de #839/#838/#841/#835/#852/#856/#861. No s'ha fet merge ni incorporació selectiva dels seus commits. Els PR documentals transversals #851/#859/#860/#843 es mantenen fora del canvi: no s'editen els seus índexs ni AGENTS.

## 9. A) Codi/decisions i B) entorn, separats

**A — Per acabar el codi del recorregut:** integrar de forma revisada el delta CLI i els fronts realment necessaris; acabar/verificar custòdia i preflight #839, writer #838 i notificacions #841 segons variant; tancar la revisió transitiva de retorn/consulta d'estat, documents i administració; resoldre executor/confirmació fiscal multi-receptor només quan la variant en depengui. Els pendents de la intranet completa no bloquegen automàticament UC-003 ni P1. No reobrir F3/R2/R5 ni inventar política de factura única a partir de l'històric.

**B — Configuració/dades/proves posteriors:** parelles WEB–PAY del mateix entorn, claus i signatures/rotació privades, flags de tall coherents però **sense activar-los aquí**, permisos CLI/BD, ledger i esquema real només sota autorització, dades ja migrades contrastades sense repetir bootstrap. MySQL amb dues connexions, callback signat/KO/duplicat/tardà, caiguda postcommit, cancel·lació, PDF/QR i custòdia verificats, SMTP controlat i acceptació AEAT quan pertoqui. No interpretar les notes antigues sobre dumps buits com a migració actual pendent. TALLER aparcat segons matriu P1 i REGAL segons #837 no es reactiven en aquest lot.

**DOCUMENTAT:** nou dossier i vigència de l'índex UC. **IMPLEMENTAT:** delta CLI i runner en la branca del lliurament. **PROVAT:** 32 comprovacions aïllades i lint indicats, més preservació de bytes. **VERIFICAT:** només perímetre estàtic/executable declarat. **DESPLEGAT:** no. **UC-003: PARCIAL, sense GO d'activació.**

## 10. Continuació — classificació terminal del CLI

S'ha detectat que el CLI comptava qualsevol resultat que no fos literalment `RETRY` o `INCIDENT` com a `processed`. Això era massa permissiu: un resultat ambigu o incomplet podia inflar el comptador encara que el worker canònic ja protegeixi `markProcessed`.

Correcció acotada: nou `RedsysWorkerResultClassifier`. Es conserva el contracte real del worker, on un èxit normal pot no portar `status=PROCESSED`; per tant l'èxit es reconeix per `ok===true` més `uuid_factura` i `uuid_payment` no buits. `RETRY` i `INCIDENT` exigeixen `ok===false`. Estats desconeguts, minúscules, UUID absents o resultats ambigus fallen tancat i el CLI surt amb error en lloc de comptar-los com a processats.

Prova pura executada amb PHP 8.4.24: `php sif/tests/run-uc003-result-classifier.php` → **12 PASS / 0 FAIL**, exit 0. `php -l` del classificador i del runner: **2/2 PASS**. No usa PDO ni BD. El workflow UC003 s'ha ampliat per lintar i executar aquesta regressió; l'execució remota continua subjecta al problema de runners sense passos.

També s'ha corregit un comentari runtime obsolet que deia que l'emissor parcial «viu a #622»: #622/#631 van quedar substituïdes i la integració selectiva es va consolidar via #655. És una correcció de vigència documental dins del codi, no un canvi d'emissor ni de política.

**Límit:** no s'ha modificat `RedsysCallbackWorker`, `RedsysCallbackQueueRepository`, callbacks ni settlement; #839 continua sent l'únic front del preflight addicional abans d'efectes. MySQL, dos workers, callback real i recuperació postcommit continuen NO EXECUTATS en aquest increment.


## 11. Revalidació 15/10 — #898 integrat i cobertura de concurrència/postcommit

El front que abans estava reservat a #839 ha canviat d'estat: **#839 ha estat SUPERADA PER #898**, i la integració selectiva de #898 ja consta a `main` al commit `d3a7f647770f2b9995502af99eb3f537f4d0399d`. Aquesta revalidació no porta codi de #898 a la branca UC-003; només actualitza l'estat i comprova que els invariants buscats existeixen al codi canònic actual.

### Garanties ara integrades a main

- `RedsysCallbackWorker` adquireix un lock per `DS_ORDER`, torna a comprovar `assertClaimOwned()` **abans** d'invocar el processador i consulta `RedsysSignedCallbackEvidenceRepository::assertWorkerMaySettle()`.
- `RedsysCallbackQueueRepository::assertClaimOwned()` exigeix ID, `PROCESSING`, `LOCKED_BY` exacte i `ATTEMPTS`.
- Els dos reapers de stale locks comparteixen el lock per ordre; una ordre que encara està essent processada no es recupera només perquè `LOCKED_AT` sigui antic.
- La recepció SIF custodia evidència signada durable abans de la liquidació canònica i serialitza ingress/worker amb el mateix lock.
- La integració no converteix una evidència signada en CHARGE/F1 per si sola; els casos de review continuen fail-closed.

Blobs observats al commit integrat: worker `3758593ff86ec2f136b22ac6612fe9a832befc94`, queue repository `c5fcbe6c8b15fb655657b7e10940fb39a41be920`.

### Proves existents que cobreixen els riscos revisats

`sif/tests/Integration/RedsysIngressRecoveryTest.php` incorpora, entre altres, `testBothReapersRespectLiveOrderLockAndRecoverAfterRelease` i `testResumedSupersededWorkerNeverInvokesProcessor`. Això cobreix específicament el worker obsolet que reprèn després d'un reclaim i exigeix **0 invocacions del processador**.

La suite `ReviewedCourseReceiptSettlementTest.php`, ja a main, conté `testFailureAfterCommitRecoversWithPersistedReceipt`: injecta una fallada després del commit del rebut, espera `RETRY`, torna a processar i exigeix reutilització idempotent, **1 factura, 1 payment_transaction i 50,00 EUR de fons**, sense segona emissió ni segon CHARGE. També conté concurrència de rebut duplicat exactament una vegada i protecció contra sobrecobrament de dos rebuts concorrents.

Per tant, **no falta implementar una segona versió d'aquests guards ni una nova prova equivalent en #901**. El pendent real és d'execució/evidència del SHA actual i de variants no cobertes pel cas CURS.

### Estat de prova d'aquesta revalidació

- Lectura directa dels blobs i dels tests a `main@d3a7f647...`: **PASS estàtic** per presència, ordre dels guards i oracles.
- `fetch_commit_workflow_runs(d3a7f647...)`: cap run PR retornat pel connector; **NO EXECUTAT / NO ACREDITAT** com a CI d'aquest merge.
- MySQL real de les proves anteriors, dos processos i recuperació postcommit sobre aquest SHA: **NO EXECUTAT en aquesta sessió**.
- No s'atribueixen a aquest tall els PASS locals històrics de #655 ni les proves escrites de #898 com si s'haguessin reexecutat ara.

### Conseqüència per la PR #901

La #901 continua necessària perquè el `process-redsys-callback-queue.php` de `main@d3a7f647...` conserva el blob antic `87878f719dfe513c759116a49456341a4d13c9f1`: parser permissiu, comentari #622 obsolet i comptatge terminal permissiu. #898 **no toca aquest CLI**. Per tant el delta de #901 no competeix amb la integració de #898, però abans de qualsevol fusió s'ha de reconciliar formalment amb el main actual i revalidar el diff final.

**UC-003 continua PARCIAL:** guards de concurrència integrats; proves de recuperació/postcommit escrites; execució MySQL/CI actual i acceptació d'entorn pendents. Sense GO PRE/PROD.

### Contraposició final #901 vs main integrat

La comparació `main@d3a7f647... → #901` queda `ahead`, `behind_by=0`, amb **8 fitxers** i cap modificació de `RedsysCallbackWorker`, `RedsysCallbackQueueRepository`, callback SIF, journal signat o lock per ordre. L'únic executable existent modificat és el CLI; la resta són classe auxiliar, runners, workflow i documentació UC-003.

S'ha detectat i corregit durant aquesta contraposició un desajust de frontera: el worker integrat per #898 exigeix `DS_ORDER /^[A-Za-z0-9]{4,40}$/`, mentre el primer candidat CLI només comprovava no-buit/≤40. #901 aplica ara exactament el mateix patró **abans de config/BD**. El runner incorpora casos negatius per ordre de 3 caràcters, guió i espai intern, i cas positiu de longitud mínima 4.

**Qualificació tècnica:** delta coherent amb el main revisat i sense implementació competidora. **Prova del blob final rebasat:** pendent d'execució, perquè GitHub Actions ha fallat dos cops amb `steps=null`; no es converteixen els PASS previs en PASS del blob final. Això és un pendent d'evidència, no un defecte reproduït del codi final.
