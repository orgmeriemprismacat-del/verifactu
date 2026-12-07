# UC-003 — Classificador de terminal: estats textuals estrictes (16/10/2026)

## Tercer increment — manifest PAY resolt en candidata #976 (sense merge)

**Nou tall reconsultat:** `main@5de30febb4c2ee367a876786988bafc632381a51` (16/10/2026), després de 156 commits respecte de `ac7ca979...`; no hi ha superposició de paths amb #994 o #1014, segons comparació GitHub. `main` encara conserva el manifest anterior que ometia tres dependències.

**Correcció feta per un altre front, no duplicada:** `#976@740ff7c8431f60ad03fb9a9f21ee47108d939479`, manifest `sif/config/pay-domain-deployment.json@7834898f0cffdb6eb969fd3b375addb4180ac0e6`. Aquest manifest **sí** que inclou `RedsysWorkerResultClassifier.php`, `WebInvoiceRelationOutbox.php` i `WebInvoiceRelationWriter.php`. Comparació read-only de l'arbre exacte de #976 contra els manifests:

| Predicat estàtic | Resultat al HEAD #976 |
| --- | --- |
| Fitxers PHP `src/`, `public/api/` i SQL `database/migrations/` requerits | 684 declarats, 0 omissions |
| Entrades `sifFiles` | 879, 0 duplicats, 0 absents al mateix arbre |
| Entrades `webFiles` | 123, 0 absents al mateix arbre |
| Entrades `webRuntimeFiles` | 633, 0 absents al mateix arbre |

Això **supera parcialment** l'observació històrica de l'addenda 19 de #994 que presentava el manifest de #976 com a FAIL. La fotografia anterior segueix essent certa per al SHA antic, però no per aquest HEAD nou. **NO EXECUTAT**: builder real `build-pay-dev-overlay.cjs --require-complete`, inspectors de dependències, proves PHP/MySQL ni desplegament. No certificar package GO sense aquests checks. Coordinació enregistrada en comentaris de PR #994 i #976; cap fitxer propietari de les altres PR s'ha modificat aquí.

---

## Segon increment — invariant al repositori de cua i regressió offline

**Revalidació de main el 16/10/2026:** `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`, 24 commits després de la base d'aquesta PR. El comparador de commits no identifica cap fitxer UC-003/SIF afectat en aquest avanç. El `RedsysCallbackQueueRepository.php` canònic conserva el blob `c5fcbe6c8b15fb655657b7e10940fb39a41be920` abans del canvi; no s'ha copiat ni restaurat un fitxer antic.

**Defecte addicional de la mateixa frontera:** `markProcessed()` comprovava `ok` i UUIDs, però un consumidor que saltés el worker podia persistir `status=false`, `status=DONE`, `status=RETRY` amb `ok=true` o una projecció fiscal no normalitzada com a `PROCESSED`. És un invariant propi de la persistència, independent de la conversió del worker #994.

**Correcció publicada a la mateixa PR:** `sif/src/Repository/RedsysCallbackQueueRepository.php` (blob `c5fcbe6c` → `2d46056012135c5a491ce6d4b0ce82dbe69f9042`) reutilitza `RedsysWorkerResultClassifier` i rebutja un terminal incompatible com a conflicte 409 **abans del JSON i de qualsevol UPDATE**. Es preserven la comprovació existent `ok+UUIDs`, el `LOCKED_BY + ATTEMPTS`, la serialització `RESULT_JSON` i les signatures del repositori. No hi ha noves escriptures fiscals, flags o migracions.

El classificador, el guard del repositori i la normalització del worker #994 són **tres capes complementàries**, no una substitució mútua. Si es fusionés només aquesta PR abans de #994, un handler legítim que retorni una matriu fiscal a `status` podria arribar a INCIDENT en lloc de PROCESSED. **Ordre obligatori d'integració: reconciliar/promocionar #994 i després provar la compatibilitat amb aquesta PR abans de qualsevol GO.** No fusionar aquesta PR aïlladament com a solució completa.

Fitxers nous del segon increment:
- `sif/tests/run-uc003-queue-terminal-contract.php` · blob `dcabeed5965fd5ed0616e172f324faffd793e23f`: 18 comprovacions sense connexió sobre el repositori de producció i dobles PDO.
- `.github/workflows/uc003-terminal-invariant.yml`: lint de quatre fitxers PHP i execució dirigida dels runners de classificador/cua, sense MySQL ni secrets.

### Evidència separada, sense inflar els PASS

| Exercici | Resultat | Abast exacte |
| --- | --- | --- |
| Classificador + runner del primer increment | 17 PASS / 0 FAIL | Fonts PHP amb blob exacte; no DB |
| Runner nou amb `markProcessed()` **sense** guard (control negatiu) | 8 PASS / 10 FAIL · exit 1 | Mètode de repo extret en arnés aïllat, no tot el repositori |
| Mateix runner amb guard corregit | **18 PASS / 0 FAIL · exit 0** | Mateix arnés amb classe real de classificador (blob `05e865b0` verificat), mètode de repositori reproduït fidelment i test *byte a byte* del blob Git `dcabeed59` |
| `php -l` classe de classificador, mètode de repositori extret i runner nou | **3 PASS** | Sintaxi del subconjunt materialitzat, no tot l'arbre Git |
| GitHub Actions PR #1014, workflow terminal | **FAIL d'infraestructura / 0 passos** | Run `38961251123`, job `117176574524`, `steps=[]`; no s'ha executat PHP a Actions ni es presenta com una prova fallida de codi |
| Checkout íntegre final, suite completa PHP/MySQL amb dues sessions i E2E | **NO EXECUTAT** | Validació d'entorn expressament ajornada; no hi ha resultats nous per acreditar |

Aquest segon increment va directament a la PR #1014, sense crear una implementació competidora a #994, #976, #902 ni #860. Les tres dependències de manifest ja comunicades als fronts propietaris segueixen **pendents**, no es relaxa el builder. Els SHA de la branca són evidència de DESENVOLUPAT, no de main, hosting o PROD.

---

**Auditoria nova acotada**, sense considerar validacions antigues com a PASS actual. **Base immutable:** `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`. AGENTS.md, protocol `DEC-GOV-2026-10-11-01`, registre canònic, decisions `DEC-FRAC-2026-10-11-01..06`, dossier UC-003 i PR #600/#602/#898/#901/#966/#994/#976/#902/#860 contrastats. No s'aprova cap nova regla comercial o fiscal: és un reforç del contracte terminal existent.

## Defecte propi, reproducció i resolució

El classificador integrat `sif/src/Service/RedsysWorkerResultClassifier.php` (blob inicial `925dee3e61c29d1b0be06280ae6da338add6d783`) convertia qualsevol `status` no nul amb `(string)`. Això té dues conseqüències observables amb `ok===true` i dos UUIDs vàlids:

- `status=false` es converteix en `''` i retorna **PROCESSED**, en lloc de rebutjar un tipus invàlid. La reproducció negativa amb PHP 8.4.24 retorna `false: ACCEPTED: PROCESSED`.
- `status=[]` o una matriu de projecció fiscal genera un warning de conversió abans de rebutjar-se; objectes no convertibles provoquen un Error en lloc de l'excepció de contracte. Un consumidor que capturi només `UnexpectedValueException` no obté una fallada previsible.

**Canvi de codi:** el classificador accepta només `status` nul/absent o `string`; els tipus no textuals es rebutgen amb `UnexpectedValueException` abans del cast. Es preserven el tractament ja existent de `PROCESSED`, `RETRY`, `INCIDENT`, l'espaiat textual històric, `ok` i els UUIDs exigits. No es canvien la cua, les factures ni el processador.

La **PR #994** (`8a490c8e3e452db1742441c437ba773bae659e06`, oberta i no fusionada al tall) normalitza al *worker* les projeccions fiscals de `status` abans de marcar PROCESSED. És una correcció diferent i imprescindible per evitar el PROCESSED persistent amb sortida CLI errònia: **aquest canvi defensiu al classificador NO la substitueix**. El classificador continua exigint que el worker li passi un terminal ja normalitzat. No s'han editat els fitxers de #994.

## Recorregut i frontera

`POST /api/redsys/callback.php` → validador de signatura i journal signat → `RedsysCallbackService` → notificació i `redsys_callback_queue` → claim / lock per `DS_ORDER` → `RedsysCallbackWorker` → dispatcher i handler fiscal → `RedsysLegacySyncingProcessor` (projecció i outbox postcommit) → terminal amb fencing → `process-redsys-callback-queue.php` → `RedsysWorkerResultClassifier` per comptabilitzar l'estat CLI.

- Error de signatura/correlació: no s'ha de liquidar HTTP. ERROR/REVIEW i evidència tenen contractes propis; no es modifiquen.
- Claim caducat o robat: fencing `LOCKED_BY + ATTEMPTS`; els locks i el reaper resten íntegrament en #898/#602 i codi integrat.
- Error tècnic: RETRY 1/5/15/60 min; error funcional 409/422 o intents esgotats: INCIDENT i journal. Cap camí d'aquest canvi fa reencua manual ni duplica un cobrament postcommit.
- Classificació terminal: el CLI només pot comptar `PROCESSED` amb resultat complet i tipus vàlid. **En el main inicial el worker encara pot persistir PROCESSED abans de descobrir un `status` fiscal no textual al CLI; depèn de #994.** No declarar aquest problema resolt només pel classificador.
- Els documents PDF/QR, AEAT, missatges SMTP, `WEB.fact_rels` i retorn navegador són consumidors separats. Cap `PROCESSED` n'acredita l'entrega.

## Inventari de procedència (SHA de blob al tall)

| Ruta | Blob de la base / sortida | Classificació |
| --- | --- | --- |
| `sif/src/Service/RedsysWorkerResultClassifier.php` | `925dee3e6` → `05e865b0` | **Adaptat en aquesta branca**, no a main |
| `sif/tests/run-uc003-result-classifier.php` | `93bd99e1` → `c4cf0022` | **Adaptat**: conserva 12 proves i n'afegeix 5 (nul, fals, array buit, matriu fiscal i objecte), escalant warnings |
| `sif/src/Service/RedsysCallbackWorker.php` | `3758593ff86ec2f136b22ac6612fe9a832befc94` | **Pendent de promoció #994** per normalització abans del terminal; no editat aquí |
| `sif/public/api/redsys/callback.php` | `15bf0259ffab16f13c4c5ee31626a3db17a25e14` | **Ja consolidat** |
| `sif/src/Service/RedsysCallbackService.php` | `fbbbe4430615c08f9d7e659bae877c82e54a1221` | **Ja consolidat** |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `c5fcbe6c8b15fb655657b7e10940fb39a41be920` | **Ja consolidat**, executori MySQL no verificat |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` | `9465957d4b90405398ce73223e9e507bd584b639` | **Ja consolidat** per aquest perímetre |
| `sif/scripts/process-redsys-callback-queue.php` | `17cc36476afbdb97685502893b78b419cbc07ad3` | **Ja consolidat**; adaptacions de CLI reservades a #976 |
| `web/realitzaPagamentAutomatic.php` | `25dec43354acb7d369650c93e8800129b2ee87d4` | **Adaptat** canònic, conserva via legacy sota gates, no és cutover desplegat |
| `codi-drive/web-actual/realitzaPagamentAutomatic.php` | `ac648c72925675afa451a1c80a940a9ce0329171` | **Substituït** per al circuit SIF; no promocionar els INSERT fiscals llegats |
| `original/web/realitzaPagamentAutomatic.php` | `16400aaf2cd450391629a27af55cbbd1011a5bed` | **Històric immutable**, no copiar, no reproduir secrets |
| `sif/config/pay-domain-deployment.json` | `c1d4e4d2e8cdb4696edaf2f9117a37e2e5d70082` | **Pendent d'adaptació al front propietari** #976/#902 i builder #860 |

La diferència de les còpies `codi-drive/` no és defecte del canònic: els guards, la separació WEB/PAY i les vies fiscals retirades tenen prioritat. Les dependències transitives i els entorns de les variants no inspeccionats íntegrament són **PENDENT DE DETERMINAR**, no absents.

## Evidència executada i límits

**PHP 8.4.24 CLI**, fonts reproduïdes byte a byte amb blob Git inicial idèntic a `925dee3e6` i `93bd99e1`, i blob candidat coincident amb `05e865b0` i `c4cf0022`. Només fitxers PHP de classificador/runner; sense connexions, secrets, BD ni simulacions econòmiques.

| Comprovació | Resultat |
| --- | --- |
| Runner original al blob de main | **PASS 12 / FAIL 0** (cobertura anterior, insuficient) |
| Runner ampliat contra el classificador de main, control negatiu | **PASS 13 / FAIL 4**, exit 1; defecte reproduït |
| Runner ampliat contra el classificador corregit | **PASS 17 / FAIL 0**, exit 0 |
| `php -l` classe i runner corregits | **PASS 2 / FAIL 0** |
| MySQL, dues connexions, HTTP/Redsys, settlement fiscal, PDF/QR, AEAT, SMTP, hosting i cron | **NO EXECUTAT**, ajornat; no fer connexions ni migracions |

Ordre de reproducció segura: `php sif/tests/run-uc003-result-classifier.php`; aquest runner no carrega configuració ni obre BD. El control negatiu es va fer en un directori de treball efímer aïllat, no contra `main` escrit ni contra un entorn.

## Dependències que impedeixen completar/autoritzar tota la UC

1. **#994** ha d'integrar-se, després de reconciliar-se amb main (102 commits de retard respecte del tall). No duplicar `RedsysCallbackWorker.php`, runners ni els dossiers 17–19.
2. El manifest PAY al tall no declara `src/Service/RedsysWorkerResultClassifier.php`, `src/Service/WebInvoiceRelationOutbox.php` ni `src/Service/WebInvoiceRelationWriter.php`. El builder aborta el paquet incomplet. **Reserva #976/#902/#860**; prova acotada `php sif/tests/run-uc003-release-manifest-contract.php` publicada en #994, FAIL als manifests observats. No editar manifest des d'aquesta branca.
3. **#966** és certificació documental en branca: reconciliar el text posteriorment sense declarar-lo integrat ni superar el dossier històric silenciosament. Les lectures del 09/10 que indiquen absència del fencing queden **SUPERADES PER** la integració #602 i la revalidació del 15/10; es conserva l'històric.
4. Cal comprovar la configuració real PAY/SIF, selectors de gateway i cutover, `redsys_callback_queue`/intents/journal, cron/worker, evidències de replay i autorització fiscal de les variants. **No s'ha comprovat ni activat cap flag.**

**Estat final d'aquest lot:** correcció executable i proves locals publicables, **no fusionada**, sense GO de UC-003, PRE ni PROD. Cap merge, FTP, desplegament, DDL, migració, canvi d'entorn, enviament de correu ni activació.
