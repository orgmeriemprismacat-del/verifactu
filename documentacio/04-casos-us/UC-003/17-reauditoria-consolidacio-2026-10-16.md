# UC-003 — Reauditoria i consolidació del resultat del worker (16/10/2026)

> **Continuació del mateix encàrrec:** [18 — Implementació final del contracte del nucli](18-completament-nucli-2026-10-16.md). Els 90 PASS i els blobs d'aquest document corresponen al primer commit de #994, `dd7a8e9acc178d7072e6b9bb1b0225734eec32d3`. El segon increment afegeix validació terminal abans de persistir i 19 escenaris de recuperació: **109 comprovacions locals PASS**, desenvolupament del nucli implementat en la mateixa branca, integració i proves d'entorn separades.

## Tall i abast

Repositori `orgmeriemprismacat-del/verifactu`, **main revisat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`**. Revisió nova; no es dona per executada l'auditoria anterior. Abast: recepció Redsys PAY/SIF, custòdia, correlació, cua, worker, dispatch, frontera dels handlers, liquidació/replay CURS, postcommit i consumidor CLI. Les variants PACK/GRUP/REGAL/USOC s'inspeccionen com a dependències, sense certificar el seu checkout complet.

Llegits AGENTS, README general/documentació/SIF, ENVIRONMENTS, README de proves, plantilla de PR, registre de decisions, protocol DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01..06 i dossier UC-003. Les regles de fraccionament, cobertures, reús de factures i separació entre codi/prova/desplegament es conserven. La correcció restaura la compatibilitat del contracte executable; no introdueix política comercial/fiscal nova.

**#966**, HEAD `ae913b93b98c28476c595889f4d951b75115c60d`, és OPEN/DRAFT documental. La decisió DEC-GOV-UC-DEV-2026-10-16-01 i la certificació de desenvolupament hi són **en branca**, no a main. El seu «sense proves, tret d'encàrrec separat i explícit» es contrasta amb aquest encàrrec explícit de proves disponibles: només s'executen runners locals sense connexions. **MySQL, concurrència real, HTTP/Redsys i E2E continuen ajornats**. No es dispara manualment cap workflow ni es toca un entorn.

## Regla i defecte reproduït

El retorn del navegador no acredita diners. El callback autentica i conserva evidència/notificació/cua; el worker liquida. `ok===true` i UUIDs no buits són obligatoris abans de PROCESSED. El fencing `ID + PROCESSING + LOCKED_BY + ATTEMPTS`, lock per DS_ORDER i guard abans del processador continuen vigents.

**UC003-RESULT-20261016:** `InvoiceService::withStatusProjection()` retorna `status` com a matriu fiscal (`invoice/payment/aeat/...`). El camí CURS que emet factura propaga aquesta matriu; el bridge compartit de main també ho fa. `RedsysCallbackWorker` la persistia i retornava després de `markProcessed`. A continuació, el CLI crida `RedsysWorkerResultClassifier::classify()`, que espera `status` textual: warning `Array to string conversion` i `UnexpectedValueException`. **Pot haver-hi PROCESSED i efectes SIF confirmats encara que el CLI surti amb error**, i el lot es talla abans de donar els comptadors normals. No és prova que el cobrament s'hagi revertit ni motiu per tornar a cobrar.

La regressió nova executa worker, repositori i classificador reals amb PDO/processador simulats. Amb worker original: **11 PASS / 1 FAIL**, inclòs aquest error. Amb correcció: **12 PASS / 0 FAIL**. La reproducció és de frontera, no emissió fiscal ni MySQL reals.

**Correcció canònica:** immediatament després del guard de resultat i abans de `markProcessed`, si `status` és una matriu, el worker la conserva íntegra a `fiscal_status` i retorna/persisteix `status='PROCESSED'`. Els resultats sense status, RETRY/INCIDENT, UUIDs, assignacions, claus d'idempotència, transaccions fiscals i fencing es preserven. Els serveis fiscals continuen amb el seu contracte anterior; la conversió només és a la frontera de cua. La projecció no acredita PDF READY, acceptació AEAT ni lliurament SMTP.

## Recorregut contrastat, errors i recuperació

| Tram | Codi/consumidor i persistència | Errors i límit de recuperació |
| --- | --- | --- |
| Productor | UC-063 i variants creen `redsys_payment_intent`, DS_ORDER, import/moneda/terminal i snapshot. `RedsysPaymentIntentService` valida ordre literal 4–12 alfanumèrics amb quatre dígits inicials, EUR i terminal 1–3 dígits. | La promoció selectiva de #960 **ja és a main** en `2a9852a77d4fc60875759f567464c053610cf4eb`; no tornar-la a implementar. #968 tracta separadament l'entrada genèrica de canals. |
| HTTP | `/api/redsys/callback.php` → `RedsysSignatureValidator`. POST, comerciant, signatura V1/V2; lock de sessió `RedsysOrderCriticalSection`. | Signatura invàlida no autoritza liquidació. Clau V1 retirada, si configurada, només per custòdia/quarantena. No s'ha executat criptografia/HTTP en aquest lot. |
| Custòdia | `RedsysSignedCallbackEvidenceRepository::archiveVerified`, commit independent de `redsys_signed_callback_evidence`. | La restricció de clau retirada és durable des del primer commit. Duplicat no rebaixa REVIEW; contradicció, desconegut o error de correlació → quarantena/incidència segons endpoint. |
| Correlació | `RedsysCallbackService`, repositoris d'intent/notificació/cua. Transacció, intent bloquejat, import exacte, moneda i terminal; DS_ORDER contrastat literalment. | Denegació ERROR sense job. Primera autorització caducada/no PENDING → REVIEW i journal. Replay reutilitza notificació/job; no recrea job desaparegut. |
| Claim | CLI estricte → recuperació general/dirigida → `claimNext`/`claimByDsOrder`. CAS i commit abans de processar; ordre dirigida amb comparació binària. | Invocació incorrecta rebutjada abans de configuració/BD. Reaper >15 min només recupera si pot obtenir el mateix lock DS_ORDER; no roba una feina viva. |
| Preefectes | Worker obté GET_LOCK, revalida propietari/generació i `assertWorkerMaySettle` abans del dispatcher. | Claim obsolet no invoca processador ni publica incidència del propietari nou. Prova local simulada; exclusió entre sessions MySQL no executada. |
| Dispatch | `RedsysCallbackDispatcher` → handler registrat segons SOURCE_TYPE/snapshot. CLI connecta els serveis CURS/PACK/GRUP/REGAL/USOC i, amb gate existent, WITHDRAWN_COURSE_DEBT. | Snapshot invàlid o variant sense handler falla. Wiring no és acceptació funcional de cadascuna de les UC. |
| CURS | `RedsysCourseSettlementHandler` revalida snapshot/intent/rebut i lock per inscripció; consulta CHARGE preexistent, cobertura i saldo. `PaymentService` cobra cobertura existent; `RedsysCourseInvoiceService`/`InvoiceService` emeten només part no coberta. | Replay reconcilia CHARGE/assignacions, `course_payment_fiscal_link`, `course_payment_fiscal_allocation` i fons; imports/pagador/orígens incompatibles fallen tancats. Un rebut mixt conserva un CHARGE. No s'ha executat aquesta liquidació amb MySQL. |
| Postcommit | `RedsysLegacySyncingProcessor` → `CourseLegacyPaymentSyncService`, `SharedReceiptLegacyProjectionService` o sync variant; outbox CURS amb `CoursePaymentNotificationService`. | La projecció rere commit es reprèn amb el rebut persistent. No es crea una segona factura/pagament per arreglar WEB/correu. 409/422 són funcionals i poden acabar en INCIDENT; no tots els errors externs es reintenten automàticament. |
| Terminal | Worker valida resultat, **normalitza projecció fiscal en aquest canvi**, persisteix PROCESSED amb fencing; classificador alimenta comptadors CLI. | Errors tècnics → RETRY 1/5/15/60 min; 409/422 o màxim 5 intents → INCIDENT i journal atòmic. Error antic del classificador podia produir sortida CLI KO amb cua ja PROCESSED. |
| Documents | `InvoiceService::withPdfJob` prepara job PDF idempotent en transacció; `factura_documents`/cua documental i `fiscal_queue` són consumidors separats. | No s'ha executat renderer, custòdia PDF/QR, transport AEAT ni recuperació documental; #928/#977 i UC-001/078 conserven el seu abast. |
| Notificació/retorn | Outbox no és enviament. #902 consumidor complementari PACK/REGAL; #969 correu CURS. `RedsysCoursePaymentStatusService` llegeix STATUS/UUIDs de cua, no la matriu RESULT_JSON.status. Retorn WEB inspeccionat és informatiu. | Consulta completa/navegador a #885, fora del delta. La resolució d'INCIDENT no equival a replay: #919 inspecciona cua, no autoritza INCIDENT→RETRY. REGAL #837 continua APARCAT. |

```mermaid
flowchart TD
  A["Callback signat"] --> B["Custòdia durable i correlació"]
  B --> C{"Autorització liquidable?"}
  C -->|No| D["ERROR / REVIEW i incidència"]
  C -->|Sí| E["Cua i claim confirmat"]
  E --> F["Lock DS_ORDER i guard preefectes"]
  F --> G["Handler, liquidació i postcommit"]
  G --> H{"Resultat complet?"}
  H -->|Sí| I["status PROCESSED; fiscal_status conservat"]
  I --> J["Persistir amb fencing i comptar al CLI"]
  H -->|No / excepció| K["RETRY o INCIDENT amb fencing"]
```

## Codi integrat, branca i procedència

PR comprovades per API, amb SHA de merge real: #602 `f7179fd9ea0994fa031c1a29b9654db35f3232b7`, #635 `377071d6df1d224e75a34d38f8c5179ef87bff38`, #638 `1ed2cf15a33a44ce47a10246b5c0e96589b41e2b`, #875 `46439fa7fc3927cc236812608a6ee2fd4a27fe32`, #898 `d3a7f647770f2b9995502af99eb3f537f4d0399d`, #901 `d2ce24affc851bea13b449323e6aaa77aab842ba`, #835 `3563a81dd50bb685c123d277e6b64abcdc294973`, #838 `9539fa74eddb3e400434df3e6d68ed56f3698fe5`. Tots consten merged. Les branques antigues #156/#211/#314/#340 no són paquets a restaurar.

| Fitxer, blob Git de main | Classificació per aquest lot |
| --- | --- |
| `sif/public/api/redsys/callback.php` · `15bf0259ffab16f13c4c5ee31626a3db17a25e14` | Ja consolidat; no es duplica recepció. |
| `RedsysSignatureValidator.php` · `9bdcb779cfc40b205ee7330674596a3560605bb8` | Ja consolidat, lectura estàtica; signatura no executada aquí. |
| `RedsysCallbackService.php` · `fbbbe4430615c08f9d7e659bae877c82e54a1221` | Ja consolidat. |
| `Repository/RedsysSignedCallbackEvidenceRepository.php` · `b96637a22f49f4252aff313ed9676ae888a46671` | Ja consolidat; custòdia i guard simulats. |
| `Repository/RedsysCallbackQueueRepository.php` · `c5fcbe6c8b15fb655657b7e10940fb39a41be920` | Ja consolidat; no canvi runtime al repositori. |
| `RedsysOrderCriticalSection.php` · `d7982ef2ac7156f0e960a2ac1127f144589f8d75` | Ja consolidat; lock real pendent d'entorn. |
| `RedsysCallbackWorker.php` · `3758593ff86ec2f136b22ac6612fe9a832befc94` | **Adaptat en branca**, normalització de resultat; blob final a l'evidència. |
| `sif/scripts/process-redsys-callback-queue.php` · `a0f2101ac95b373853a44537ad1767923b3b91b1` | Ja consolidat, preservat; #976 n'ocupa el wiring GRUP. |
| `RedsysWorkerResultClassifier.php` · `925dee3e61c29d1b0be06280ae6da338add6d783` | Ja consolidat, contracte textual preservat. |
| `RedsysCallbackDispatcher.php` · `46ab4f38ab819494fc46670826b1a737c7d946aa` | Ja consolidat. |
| `RedsysCourseSettlementHandler.php` · `4e017c7c3ad8da5db3d1f7f2ae28358310894e74` | Ja consolidat, llegida implementació completa; auxiliars fiscals no certificats exhaustivament. |
| `RedsysCourseInvoiceService.php` · `fe1dabfcd694cc8cdea72980c795b6af461d4b2b` | Ja consolidat; manté status fiscal als callers interns. |
| `InvoiceService.php` · `c3fa418373b14752b1ad90b1e86c2776dfcd6127` | Ja consolidat; contrastats emissió/fracció, PDF job i withStatusProjection, sense modificar servei compartit. |
| `RedsysLegacySyncingProcessor.php` · `9465957d4b90405398ce73223e9e507bd584b639` | Ja consolidat; projecció/notificació abans de normalització terminal. |
| `CourseLegacyPaymentSyncService.php` · `496bb255a99dd1727abbf7968759c792eea455ba` | Ja consolidat; lectura de frontera postcommit. |
| `CoursePaymentNotificationService.php` · `945c7c8be60f951d1670d2df5d994d5e27c587fb` | Ja consolidat; canvi de replay reservat a #969. |
| `SharedReceiptWorkerBridge.php` · `2d6581202830ef60042a9deab9b46256796f6463` | Adaptació addicional **pendent de promoció #962**, no modificada aquí. |
| `web/pagina_efectuar_pagament_automatic.php` · `361cfe89ca969c24c8742a84da45db31609c5d6e` | Adaptat canònic; mostra 1–110 contrastada, #885 en curs. |
| `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php` · `a3a5620864a31368edae63c0cd378f57c8ea87aa` | Substituït com a font desplegable pel canònic; gates/URLs 1–75 comparats. Diferència no implica incorrecció. |
| `web/realitzaPagamentAutomatic.php` · `25dec43354acb7d369650c93e8800129b2ee87d4` | Adaptat, **encara conté via legacy** sota gates; 410 quan tall+drenatge. No declarar retirada física total. |
| `codi-drive/web-actual/realitzaPagamentAutomatic.php` · `ac648c72925675afa451a1c80a940a9ce0329171` | Substituït per al circuit SIF; mostra 300–337 conserva INSERT factures/UPDATE inscripcions. No promoure. |
| `original/web/realitzaPagamentAutomatic.php` · `16400aaf2cd450391629a27af55cbbd1011a5bed` | Històric immutable; mostra 240–280 confirma escriptura fiscal antiga. No copiar ni reproduir secrets. |
| `web/respostaOkPagamentAutomatic.php` · `a23760921f405a2e936d447224324ca19ba37844` | Adaptat, preservat; referència consulta JS no implica navegador verificat. |
| Includes/assets i subgrafs de totes les variants no inspeccionats transitivament | **Pendent de determinar** fora de la frontera auditada; no qualificats d'absents ni complets. |

Els noms de classe sense prefix de carpeta són `sif/src/Service/`. Cap fitxer segur necessari de codi-drive ha quedat identificat per promoure fora dels fronts actius; la consolidació és sobre el worker canònic, sense restaurar mutadors antics. Els tests obsolets s'adapten, no es retiren ni es rebaixen assercions.

## No competència i dependències pendents

| Front / HEAD observat | Reserva i estat real |
| --- | --- |
| #962 · `477a20406560a09c3128502e1ec09039702ba989` | Bridge/document reader/guard multireceptor i projecció N documents, no worker/classificador. La correcció local de status del bridge és compatible però **no cobreix CURS**: aquí es corregeix exclusivament la frontera comuna. No s'han editat els seus fitxers. Continua pendent executor N F1 noves / 1 CHARGE i confirmació fiscal individual. |
| #976 · `80818ba7fbb5dbbacdeca8e2db72b7f795b9d79f` | Unificació GRUP, outbox i wiring CLI; no modificar CLI/GroupInvoiceService ni els seus tests d'integració. El test `RedsysGroupWorkerEndToEndTest` canviat aquí no consta a la seva llista de paths, ni a #862/#882/#872/#856 consultades. |
| #966 · `ae913b93b98c28476c595889f4d951b75115c60d` | Certificació/README/governança; no s'editen per competir. **Cal reconciliar la certificació** amb el defecte del worker reproduït i amb #960 ja promoguda. |
| #919 · `28b2087bebbb1fdf6fcbfce132d128a05522f8bb` | Diagnòstic/inspecció read-only; no reencua INCIDENT. |
| #902 · `7bd5c3344b1dd2eb8cb10776cbb77b44ed3b34e1` i #969 · `bfcd02a8ac7f6899e2cb66c337d5c6361f45c504` | Consumers SMTP complementari i CURS; no es desenvolupen senders competidors. |
| #885 · `a86de5f8436742b72bc2bca6dce276a74a80317f` | Sessió/intenció/retorn d'estat CURS WEB/PAY. Cap fitxer de canal modificat aquí. |

Llistes de paths també contrastades de #968/#917/#903/#884. No hi ha solapament directe amb els fitxers del delta propi en les llistes revisades. Els heads fixen l'observació; una futura actualització exigeix nou contrast.

## Proves executades i límits

PHP CLI **8.3.6**, fonts exactes materialitzades des de GitHub en subconjunt local, autoload original; sense checkout Git autenticat complet. Els 61 blobs inicials de codi/tests/autoload han estat verificats byte a byte contra SHA Git, més dependències IncidentRepository/SensitiveDataRedactor originals. PDO i processador de negoci són dobles explícits, no substitucions dels serveis productius. [Evidència JSON amb stdout/stderr, controls negatius i hashes](evidencia-reauditoria-2026-10-16.json).

| Ordre / comprovació | Resultat |
| --- | --- |
| `php sif/tests/run-uc003-guard-unit.php` | **12 PASS / 0 FAIL**, inclosa projecció fiscal fins a persistència + classificador. |
| `php sif/tests/run-uc003-cli-boundary.php` | **36 PASS / 0 FAIL**, CLI exacte blob `a0f2101…`; connexió interceptada abans de PDO. |
| `php sif/tests/run-uc003-result-classifier.php` | **12 PASS / 0 FAIL**. |
| `php sif/tests/run-uc003-claim-acquisition-pure.php` | **16 PASS / 0 FAIL** després de passar workerId/attempts reals i comprovar binding. Baseline original: fatal ArgumentCountError després de 8 PASS. |
| `php sif/tests/run-redsys-ingress-concurrency-offline-tests.php` | **8 PASS / 0 FAIL**, simulació de custòdia/quarantena/reaper/claim, no concurrència MySQL. |
| `php sif/tests/run-uc003-covered-invoice-contract.php` | **6 PASS / 0 FAIL**, contracte pur, no pagament real. |
| Runner guard original amb dependències originals | **9 PASS / 2 FAIL**, doble PDO anterior als locks actuals. Corregit sense retirar guards. |
| Runner guard adaptat amb worker main original | **11 PASS / 1 FAIL**, defecte `status` reproduït; candidat **12/12 PASS**. |
| `php -l`, subconjunt de 64 PHP materialitzats | **64 PASS**, inclosos worker i test GRUP adaptat. No és lint del repositori complet. |
| Test MySQL GRUP canviat a `fiscal_status.payment` | **SINTAXI PASS / EXECUCIÓ NO EXECUTADA**. No s'altera l'assert de PAID ni els imports. |
| CI remota / MySQL / dues sessions / liquidació real / HTTP / Redsys / PDF/QR / AEAT / SMTP / hosting | **NO EXECUTAT** en aquest lot. No es reutilitzen PASS històrics per al nou SHA. |

Total local: **90 comprovacions PASS**, de granularitats diferents (mètodes, casos i asserts), no 90 E2E. El workflow guard existent incorpora el runner pur obsolet reparat, perquè torni a detectar incompatibilitats de signatura.

## Estat i treball posterior

**DOCUMENTAT:** aquest tall i l'evidència nova en la mateixa branca. **IMPLEMENTAT:** normalització de resultat i adaptació de proves, candidats fins a integració autoritzada. **PROVAT:** els sis runners offline anteriors. **VERIFICAT:** regressió de frontera i hashes, no funcionament fiscal integral. **DESPLEGAT:** no.

**Desenvolupament pendent a main:** integrar/revisar aquesta correcció del worker; reconciliar la certificació #966, que no pot amagar un defecte de codi sota «falten proves». Els altres fronts continuen amb els seus propis pendents, especialment #962/#976, notificacions i retorn. No es declara UC-003 acabada per haver acabat aquest informe ni s'imputa al nucli tot el backlog de les UC consumidores.

**Configuració/dades/proves posteriors:** preflights i esquema real, credencials Redsys per entorn sense versionar-les, cutover/drenatge legacy, supervisors/cron, drets del worker, flags WEB–SIF i cues; proves MySQL aïllades amb dues connexions, reclaims >15 min, replay després de commit, correlació exacta, variants/assignacions, caiguda WEB i recuperació; E2E sandbox i consum documental/AEAT/SMTP. Verificar dades migrades és diferent del writer de dades noves; no es presenta la migració històrica com a absent. Sense autorització d'aplicar DDL, dades o flags.

**SUPERADA PER aquesta addenda**, només per als punts revalidats: l'absència del fencing/guards dels dossiers històrics, la dependència de format DS_ORDER presentada encara pendent a #966 i la conclusió «cap defecte propi identificat» quan s'aplica al nou defecte reproduït. Es conserven els documents i els seus SHA/resultats històrics. No s'edita el README perquè el porta #966; cal enllaçar-hi aquesta addenda en reconciliar aquell front.

**NO-GO d'explotació:** sense merge, desplegament, FTP, migració de BD, enviament de correus, operació econòmica ni activació de flags.
