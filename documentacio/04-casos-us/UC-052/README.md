> **BRANCA DOCUMENTAL SINCRONITZADA · 02/11/2026:** PR [#1418](https://github.com/orgmeriemprismacat-del/verifactu/pull/1418) reconciliada amb `main@5586b5c7e4a22498408641fbe9a637043572d3d8` mitjançant commit de branca `d1471daa9cbfefd93a7810565a46a27f31625067`. [Acta actualitzada](31-revalidacio-main-2026-11-02.md). GitHub ha confirmat **0 commits behind**, només els vuit dossiers i README com a diff; **OPEN/DRAFT i NO FUSIONADA a main**. La nota inferior que indica `main@dd9fb...` i 158 commits de retard descriu el tall **anterior a la reconciliació**, no el HEAD de la branca.

> **REVALIDACIÓ DOCUMENTAL NOVA · 02/11/2026 · MAIN `dd9fb575890413e0dae155faa0a2c60c76aef890`:** [31 — nou SHA, 158 commits, paritat dels blobs UC-052, 19 tests i manifest PAY](31-revalidacio-main-2026-11-02.md). El tall de 29/10 dels dossiers 24–30 es conserva com a històric i **no s'ha actualitzat automàticament**. El nucli UC-052 i el workflow mantenen els blobs revisats; el manifest PAY s'ha ampliat, preservant les quatre CLI i la migració de revocació. La PR documental [#1418](https://github.com/orgmeriemprismacat-del/verifactu/pull/1418) continua **DRAFT / NO MERGE**. No s'han executat proves noves, ni activat flags o desplegat.

> **ÍNDEX DOCUMENTAL UC-052 — auditoria 29/10/2026 (PR documental #1418, PENDENT DE MERGE):** [auditoria funcional, tècnica, fiscal, code/SQL/PR i traçabilitat](24-auditoria-documental-main-2026-10-29.md) · [UML vigent: casos, estats i ER](25-uml-actual-main-2026-10-29.md) · [matriu de 24 criteris d'acceptació i proves](26-matriu-acceptacio-proves-2026-10-29.md) · [contractes HTTP/CLI/transaccions](27-contractes-api-cli-i-fronteres-2026-10-29.md) · [procediment operatiu i recuperació segura](28-operacio-diagnostics-i-recuperacio-segura-2026-10-29.md) · [frontera VeriFactu/SIF i matriu de compliment](29-frontera-verifactu-i-matriu-compliment-2026-10-29.md) · [control de qualitat documental i tancament preparatori](30-control-qualitat-documental-i-tancament-2026-10-29.md). Tall auditat `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Els diagrames de classes, seqüència i activitat ja versionats més avall es **reutilitzen**; l'UML de `documentacio-pendent-validacio` és històric i conté controls de concurrència superats. Cap canvi de codi ni proves noves executades; **#1139** continua pendent de decisió. Aquesta nota i els documents enllaçats **només són en la PR mentre no es fusioni**. 

> **ESTAT CANÒNIC POSTMERGE · 18/10/2026 · UC-052:** [PR #1042](https://github.com/orgmeriemprismacat-del/verifactu/pull/1042) **FUSIONADA a `main`** amb merge SHA `05c581e17400cd6b28d122080385e503c733accb`. El codi privat de preflight, les proves sense BD, el contracte de release (quatre CLI + migració de revocació), el workflow i les evidències han quedat **IMPLEMENTATS EN MAIN**, no només en branca. Es preserven els blobs `preflight@7cb69022497217fd20a8b625735d6643eac4c975`, `runner@bc183dfd12875694e6f1782b97114d7a27288614` i contracte release `b8a59eff567453481ae1622c18020eab247964c1`. **SUPERADA PER aquest estat** qualsevol frase històrica inferior que classifiqui #1042 com a OPEN/DRAFT, no integrada o pendent de promoció. La recuperació del worker [#1043](https://github.com/orgmeriemprismacat-del/verifactu/pull/1043) i el receptor [#968](https://github.com/orgmeriemprismacat-del/verifactu/pull/968) també estan integrats; #976 (GRUP) continua separada. **PROVES:** 15/15 validacions estàtiques d'índexs al SHA candidat; el runner PHP actual de 38 casos i MySQL/E2E **NO EXECUTATS amb evidència acreditada** (els PASS locals antics corresponen a altres blobs); la CI de #1042 reportava `failure` amb `steps=[]`, no una fallada funcional reproduïda. **CONFIGURACIÓ / TEST / PRE / GO / DESPLEGAMENT:** NO verificats ni autoritzats per aquest merge. [Validació ajornada #1135](https://github.com/orgmeriemprismacat-del/verifactu/issues/1135), [callback/hosting #1085](https://github.com/orgmeriemprismacat-del/verifactu/issues/1085) i [decisió pendent #1139 sobre replay manual d'`INCIDENT`](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139). **Cap migració aplicada, FTP, flag ni cobrament executat. UC-052: desenvolupament propi integrat; NO-GO operatiu.**

> **REVALIDACIÓ D'IDENTITAT REDSYS · 18/10/2026 · main `055e37d75ff5981290f998a5560f0a9eaeb0a670`:** #968 (UC-051 receptor/REVIEW) i #1043 (UC-003 cleanup terminal) **JA FUSIONADES A MAIN**; queden **SUPERADES PARCIALMENT** les mencions anteriors d'aquestes PR com a pendents de promoció. #976 (GRUP) encara és un front independent obert. La PR [#1042](https://github.com/orgmeriemprismacat-del/verifactu/pull/1042) ara exigeix amb `information_schema.STATISTICS` **UNIQUE `redsys_payment_intent.DS_ORDER`, UNIQUE `redsys_notifications.DS_ORDER` i UNIQUE composta `redsys_signed_callback_evidence(DS_ORDER,PAYLOAD_HASH)`**, a més dels controls de cua, sis taules exactes i 37 columnes ja documentats. [Evidència de nou tall](evidencia-indexos-identitat-2026-10-18.json): **15/15** comprovacions **estàtiques** dels blobs Git amb el DDL i 7 casos nous de regressió PHP afegits (runner 31 casos, **NO EXECUTAT amb PHP natiu en aquest SHA**). L'intent de repetir el workflow del HEAD anterior `39077381830` ha fallat sense passos executats; no és un FAIL funcional de PHP. Les proves d'entorn romanen ajornades a #1135/#1085. [#1139](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139) és només la **DECISIÓ PENDENT** d'eventual replay manual de `INCIDENT` (cap executor activat). **No merge, migració, FTP, flags ni GO d'explotació.**

> **TALL VIGENT · 18/10/2026 · MAIN `3c5a869d487c6e66fc980ccf50a9700239af5a7f`:** **#1043 JA FUSIONADA** (correcció de `RELEASE_LOCK` abans/després de terminal); **SUPERADA PARCIALMENT** la classificació històrica de #1043 com a pendent en aquest README. #919, #994, CLI C02 i diagnòstics també estan integrats; #1042 és el front propi NO FUSIONAT. [Evidència exacta de 37 columnes](evidencia-lectors-custodia-schema-2026-10-18.json): preflight `042f72af753172ec6f970c318c5d7adc14e89d1a` i runner `02cb8d8462eaf64dd1de9945826a9684249a5741` comproven els camps consumits de `redsys_payment_intent`, revocacions, notificacions, cua i custòdia signada. **37/37 comparacions estàtiques PASS** amb DDL canònic; **els 7 nous casos negatius de PHP estan versionats però NO EXECUTATS** en aquest HEAD. Els 24+11 PASS locals de blobs anteriors són històrics, no se sumen. [#1139](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139) fixa la **DECISIÓ PENDENT** d'eventual replay manual `INCIDENT` (sense assumir que s'autoritza); #1135 i #1085 ja recullen validació física ajornada, sense duplicar-la. Altres fronts de codi #968 (receptor) i #976 (GRUP) continuen en PR. **UC-052 implementada majoritàriament però NO integrada completament ni verificable en entorn: NO-GO. Sense merge, DDL, FTP ni flags.**

> **TALL MÉS RECENT · 17/10/2026 — PRECHECK DE REVOCACIÓ + RELEASE (35 PASS locals):** [evidència de quatre blobs executats](evidencia-revocacio-release-2026-10-17.json). `RedsysSignedCallbackEvidenceRepository::assertWorkerMaySettle()` fa sempre un `LEFT JOIN redsys_payment_intent_revocation`; el preflight anterior no exigia aquesta taula, de manera que la comprovació estructural podia resultar erròniament positiva. Aquesta PR **ja corregeix** la verificació de sis taules exactes, inclosa `redsys_payment_intent_revocation.UUID_INTENT` i preserva la resta de checks/index/FK. El contracte del paquet PAY requereix les quatre CLI més `database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql` i prohibeix duplicats al manifest. **PROVAT REALMENT amb PHP 8.4.24, fitxers exactes de GitHub i git hash-object:** preflight 24 PASS/0 FAIL; release 11 PASS/0 FAIL; quatre lints PASS. Només fixtures sense BD ni secrets. **SUPERADA PARCIALMENT PER AQUEST TALL** l'evidència inferior de 22/7 i 24/7 comprovacions, sense perdre'n l'històric. La migració existeix i està al manifest; **no s'ha aplicat**. La PR #1042 està en branca; #1043/#968/#976 segueixen en altres fronts, replay manual d'INCIDENT sense decisió aprovada. **NO-GO de MySQL/E2E/desplegament i sense merge/DDL/flags.**

> **ACTUALITZACIÓ FUNCIONAL · 17/10/2026 · UC-052 preflight revocació:** [evidència exacta 24+7 PASS](evidencia-preflight-revocacio-2026-10-17.json). El worker `RedsysCallbackWorker` consulta sempre `redsys_payment_intent_revocation` mitjançant `assertWorkerMaySettle()`. La versió anterior del preflight validava cinc taules però no aquesta dependència obligatòria. La PR #1042 ara verifica **sis taules exactes** al mateix esquema i la columna `UUID_INTENT` de revocació; lectura `information_schema` sense efectes. **SUPERADA PARCIALMENT** la nota inferior de cinc taules i 22 proves: PHP 8.4.24 amb blobs Git idèntics (`preflight@6e1b68476d5aa0aaf2e1ce2874ab6a1ac6a8e447`, test `4b27d8314c8fe03d8353d47c7d2a147f9ec05c42`) **24 PASS / 0 FAIL**; gate de quatre CLI `88865c20ab943b1b3e7afc1c6e74452d83c6f7cd` **7 PASS / 0 FAIL**. Proves sintètiques executades localment, **MySQL real NO EXECUTAT**. Ja existeix [migració additiva](../../../sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql) i està declarada al manifest PAY actual; **no s'ha aplicat**. #1042 continua en branca sense merge, #1043/#968/#976 són altres fronts, replay manual d'`INCIDENT` segueix pendent de decisió. **NO-GO d'entorn i desplegament.**

> **REVALIDACIÓ EXECUTADA · 17/10/2026 — DESENVOLUPAMENT PROPI UC-052:** [dossier postmerge actualitzat](postmerge-revalidacio-gate-release-2026-10-17.md) i [22 comprovacions sintètiques exactes](evidencia-preflight-integritat-2026-10-17.json). Preflight privat `sif/scripts/preflight-redsys-callback-queue.php` blob `c99c482e260ebd754a6591e20e4393934e4fe468`: 5 taules, 19 columnes, índex únic notificació, índex de disponibilitat i FKs NOTIFICATION_ID/UUID_INTENT al mateix esquema. Runner blob `10258d69b34cf64e765dd09d5580173b3b73d84f`, 22 PASS/0 FAIL en PHP 8.4.24 amb codi Git exacte, 2 lint PASS. Aquest resultat **SUPERA PARCIALMENT** els recomptes previs 8/18 i no certifica MySQL real. Core, worker C02 i CLI ja són a main; preflight ampliat i gate de paquet en PR #1042 encara sense merge. #1043 (postterminal UC-003), #968 (callback anòmal UC-051) i #976 (composició GRUP) segueixen separades; replay manual INCIDENT encara pendent de decisió. **NO EXECUTAT / NO-GO d'entorn**; cap merge, desplegament, FTP, DDL o flag.

> **ESTAT DE DESENVOLUPAMENT ACTUALITZAT · 17/10/2026 · `main@489c2bcff4a1dae1b95c369c171e817f199a1142`:** Nucli Redsys, worker CLI C02, reaper/fencing i diagnòstics integrats a main. [Increment actual en PR #1042 i evidència de 18 proves](postmerge-revalidacio-gate-release-2026-10-17.md): preflight PAY fail-closed amb comprovació de 5 taules exactes, 19 columnes específiques de notificació/cua, índex únic de notificació, índex de jobs pendents i guard CLI; blobs `a6d1890bc7af9b2d740da7b3c616448d17ae393f` i `182bb9abdb5a256859c9032409b8e12c9ddd87ee`. PHP 8.4.24: 18 PASS/0 FAIL en fixtures; MySQL/E2E/CI acreditat NO EXECUTAT. Dependències propietàries no fusionades #1043 (cleanup postterminal UC-003), #968 (REVIEW/recepció UC-051) i #976 (composició GRUP); **replay manual INCIDENT pendent de decisió**. **SUPERADA PARCIALMENT** la classificació anterior «#919/#994/C02 només en PR»; conservar les fotografies històriques. Sense merge, deploy, FTP, dades, DDL ni flags. **NO-GO d'explotació.**

> **CONTINUACIÓ DE DESENVOLUPAMENT · 17/10/2026 · main `04f2d65dadc08b91f0449bb32157fe5e251b5dd2`:** [estat postmerge, correcció de preflight i proves exactes](postmerge-revalidacio-gate-release-2026-10-17.md). **C02/CLI corregida JA A MAIN** (blob `8d05b39845751d936058ed3b21fbce33f5613c08`), manifest PAY amb **4/4 eines UC-052**. **SUPERADA PARCIALMENT** la frase anterior que situava C02 o l'absència de CLI com a pendent d'integració. En aquesta PR es corregeix un defecte propi nou: `SHOW TABLES LIKE` donava falsos positius; el preflight ara comprova noms físics exactes i és read-only (**8/8 proves PHP simulades PASS**; control negatiu antic 0/8). **Pendent de codi aliè:** #1043 (release del lock després de terminal) i #968 (quarantena receptor); #976 continua oberta per composició. **Pendent de decisió:** rerun manual de `INCIDENT`. No hi ha validació de MySQL/E2E/hosting, merge ni desplegament. **NO-GO d'explotació.**

> **TALL POSTMERGE REVALIDAT · 17/10/2026 · main `89859625f94629c56d83649cf7c62358a962f22d`:** [dossier i matriu de procedència vigents](postmerge-revalidacio-gate-release-2026-10-17.md). **#919 i #994 ja estan FUSIONADES**; les seves indicacions antigues «només en branca» queden **SUPERADES PARCIALMENT PER aquesta revalidació**. **#976 continua OPEN/DRAFT**: la seva CLI corregeix l'error de bootstrap i la filtració de missatges, però el seu manifest aïllat omet health i inspect; cal reconciliar-lo amb main abans de promocionar. Un nou test i gate CI exigeixen les **quatre CLI** de l'UC-052. PHP 8.4 local: 7/7 fixtures de manifest i lint PASS; suite del repo, MySQL, Actions/hosting i E2E **NO EXECUTAT**. Cap merge/desplegament/DDL/flags. **UC-052 PARCIAL, NO-GO d'explotació**.

> **Revalidació addicional UC-052 · 16/10/2026 (main `d86dbe48`)**: [dossier d'auditoria i continuació selectiva](auditoria-complementaria-main-d86dbe-2026-10-16.md) i [evidència local](evidencia-observabilitat-main-d86dbe-2026-10-16.json). La inspecció read-only de #919 ara assenyala `PROCESSING` amb lease antic (`stale_processing_candidate`), però mai reencua un job. 20 controls PASS del runner exacte de #919, 10 controls locals addicionals amb fixture alternativa i 2 controls sintètics de manifest PASS; 3 lints de fonts Git PASS; **aquest lot no ha reexecutat els 87 PASS històrics**. El manifest PAY propietat de #976 encara omet les dues CLI de diagnòstic: [dependència documentada al propietari](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6217431073). #919/#976/#994 continuen candidates, no integrades. **SUPERADA PARCIALMENT** la foto anterior d'observabilitat, no la resta de l'històric, el gate de paquet ni les proves d'entorn. NO-GO.

> **Estat vigent 16/10/2026:** [recorregut base implementat en candidates](estat-desenvolupament-2026-10-16.md). C01/C02/C03 resolts; C02 publicat directament a #976. **87 comprovacions locals PASS / 0 FAIL**. Dependències #919/#976/#994 pendents d’integració expressament autoritzada; verificació d’entorn ajornada. Aquesta nota supera els pendents de codi C02 dels talls anteriors, no els seus fets històrics.

> **Continuació d’implementació 16/10/2026:** [correcció dels diagnòstics i estat pendent compartit](implementacio-diagnostics-2026-10-16.md). C01 resolt en aquesta branca; **56 PASS / 0 FAIL locals**. Preflight corregit; C02/worker compartit pendent; sense merge ni desplegament. Aquesta nota supera només el FAIL C01 de la reauditoria següent.

> **Reauditoria nova 16/10/2026:** [tall main ac7ca979, regressió de configuració i dependències](reauditoria-main-2026-10-16.md). **48 PASS / 1 FAIL reproduït**; desenvolupament pendent, cap integració o GO inferit dels informes anteriors.

# UC-052 · Operar la cua Redsys — auditoria canònica i consolidació selectiva

**Revisió:** 15/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`.
**Baseline fixada:** `main@6f72def5b5b638e0582733a174190da7717bd9c6`.
**Abast:** només la cua asíncrona Redsys, la seva operació, diagnòstic, incidències i dependències directes. **No** és una acreditació de tots els checkouts ni dels fluxos AEAT, PDF, cursos i comunicacions.
**Estat de la UC:** PARCIAL / NO-GO E2E i desplegament. El lot proposa un canvi a la CLI de salut, no altera el worker econòmic.

## 1. Regla vigent i fonts d'autoritat

Regles: `AGENTS.md`, `00-control/01-governanca/registre-decisions.md` (contracte asíncron Redsys i les decisions posteriors pertinents), `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md`, dossiers de [UC-003](../UC-003/README.md) i UC-008, i PR #587, #750, #898 i #901 **ja fusionades**. Les PR #211, #314, #340, #416 i #839 són fonts històriques o antecedents **no fusionats per si mateixos**; la seva recuperació fou selectiva.

**SUPERADA PER aquesta lectura de main, únicament en els punts comprovats:** la fitxa històrica `documentacio-pendent-validacio/07-uml-integrat/uc-052-operar-cua-redsys.md` quan atribueix al worker manca de `LOCKED_BY`/generació, absència de comprovació pre-effect i obertura d'incidència no atòmica. Ara `markProcessed`/`markRetry`/`markIncident` comparen `STATUS, LOCKED_BY, ATTEMPTS`, `assertClaimOwned` verifica abans del processador després del lock `DS_ORDER` i `moveToIncident` inclou el journal `OPEN` a la transacció. **No revalidem automàticament** la resta dels  diagrams o les afirmacions sobre projeccions i entorn. Es conserva íntegre l'històric, inclosa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-052.md` (esborrany `NOT_COMPLETE`).

La cua Redsys **no** és `fiscal_queue` d'AEAT (UC-009/054) ni la cua de documents. Una autorització amb signatura verificada només pot liquidar-se després de les comprovacions d'intenció, custòdia i estat. Cap retorn del navegador prova cobrament.

## 2. Inventari i procedència verificada

SHAs següents = **blob Git de main**, no versió desplegada:

| Fitxer executable (font canònica) | Blob SHA | Classificació i acció |
| --- | --- | --- |
| `sif/public/api/redsys/callback.php` | `15bf0259ffab16f13c4c5ee31626a3db17a25e14` | Ja consolidat; recepció i custòdia signada. No tocar (front compartit). |
| `sif/src/Service/RedsysCallbackService.php` | `16705b43a1a1bb77999e1ac601057953b753d56f` | Ja consolidat; validació i enqueue. |
| `sif/src/Service/RedsysCallbackWorker.php` | `3758593ff86ec2f136b22ac6612fe9a832befc94` | Ja consolidat, propietat de UC-003/008; cap implementació competidora. |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `c5fcbe6c8b15fb655657b7e10940fb39a41be920` | Ja consolidat; fencing i reaper amb lock per ordre. |
| `sif/src/Service/RedsysCallbackDispatcher.php` | `46ab4f38ab819494fc46670826b1a737c7d946aa` | Ja consolidat; despatx i validació snapshot. |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` | `9465957d4b90405398ce73223e9e507bd584b639` | Ja consolidat com a wrapper; l'efectivitat WEB per entorn no es dedueix del codi. |
| `sif/scripts/process-redsys-callback-queue.php` | `a0f2101ac95b373853a44537ad1767923b3b91b1` | Ja consolidat per #901, `--worker-id`, `--limit`, `--ds-order`, max 5 i classificació terminal. |
| `sif/scripts/preflight-redsys-callback-queue.php` | `362b03ced462b9119a9e10aef59fbdbe2e2c8c82` | Ja consolidat, només lectura, sense acreditar desplegament. |
| `sif/scripts/verify-redsys-callback-queue-health.php` | `406dcb8356e207b9b6932a3b4ab6c8b5dfb6d6d1` | **Adaptat en aquesta branca:** parser estricte abans de config, consulta SQL inalterada. |
| `sif/tests/Integration/RedsysCallbackQueueHealthScriptTest.php` | `360cf72adb88758a44bfb44e20014ced56a1697f` | Ja consolidat (requereix MySQL); no executar fora d'una BD de tests aïllada. |
| `sif/tests/run-uc052-health-cli-no-db.php` | nou | **Creat en branca**, prova aïllada de la CLI sense BD ni secrets. |

**Contrast de procedència:** `original/web/realitzaPagamentAutomatic.php` (blob `16400aaf2cd450391629a27af55cbbd1011a5bed`) i `codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php` (blob `ac472b2073243441d1a74fcc7b7eb26e115da42d`) són callbacks WEB històrics, no workers Redsys canònics. Classificació: **substituït com a via de liquidació automàtica SIF; no promocionar**. La còpia codi-drive incorpora validacions que l'original no tenia; ser diferent de l'original **no** significa ser incorrecta. No copiar-la a `sif/` ni reinstaurar escriptures a `gestio.factures`, secrets o mutacions del callback. L'estat efectiu del hosting queda **pendent de determinar**.

Migracions **ja presents** a main: `2026_06_19_000002_create_redsys_payment_intent.sql`, `2026_06_19_000003_create_redsys_callback_queue.sql`, `2026_06_19_000004_harden_redsys_notifications.sql`, `2026_10_14_000001_add_redsys_signed_callback_evidence.sql`. **No** s'executa cap migració en aquest lot.

## 3. Recorregut executat per codi (auditoria estàtica)

| Tram | Productor/consumidor | Dades, autorització, persistència i conseqüència |
| --- | --- | --- |
| 1. Intent | Checkout/servei de la variant → `redsys_payment_intent` | Es congelen `DS_ORDER`, `UUID_INTENT`, `SOURCE_TYPE`, `SOURCE_ID`, `SNAPSHOT_JSON`, import/divisa/terminal. L'alta de cada variant s'audita en la seva UC, no es presumeix completa aquí. |
| 2. Entrada | POST `/api/redsys/callback.php` → `RedsysSignatureValidator` | MAC i comerç; `RedsysOrderCriticalSection` serialitza per ordre; `RedsysSignedCallbackEvidenceRepository` custodia el rebut verificat sense crear factura. La clau V1 retirada i contradiccions van a REVIEW. |
| 3. Enqueue | `RedsysCallbackService::receiveCallback` → repositoris | Transacció per intenció i notificació, contrast import, divisa i terminal, `redsys_notifications` i `redsys_callback_queue`. VALIDATED nou → únic job; KO → ERROR sense job; intent expirat/non-PENDING → REVIEW; replay retorna job existent, no reconstrueix silenciosament un job desaparegut. |
| 4. Consumidor | CLI `sif/scripts/process-redsys-callback-queue.php` | Només CLI; worker ID obligatori, límit 1..100 i possible `--ds-order` exacte; guard de producció requereix autorització explícita. Fabrica dispatcher i wrapper, no canvia la política d'activació. |
| 5. Claim i reaper | `RedsysCallbackQueueRepository` | `QUEUED/RETRY` amb `AVAILABLE_AT`; `SELECT ... FOR UPDATE`, `PROCESSING`, `ATTEMPTS+1`, `LOCKED_AT/BY`; commit abans de negoci. Reaper >15 min recupera per `DS_ORDER`, sense robar el lock d'una sessió viva. |
| 6. Processament | `RedsysCallbackWorker` → `RedsysCallbackDispatcher` → handler | Lock d'ordre; `assertClaimOwned` i `assertWorkerMaySettle` abans d'efectes; es rebutja tipus/snapshot invàlid; handlers revaliden i creen/reutilitzen l'efecte econòmic SIF segons variant. |
| 7. Projecció | `RedsysLegacySyncingProcessor` | Després del resultat SIF, segons variant, `LegacySyncService`, `CourseLegacyPaymentSyncService`, projeccions compartides i outbox de notificacions. Fracàs aquí exigeix reconciliació/replay idempotent, no segon cobrament. |
| 8. Terminal | Worker → queue repo | `PROCESSED` només `ok===true`, `uuid_factura` i `uuid_payment` vàlids; desa `RESULT_JSON` i UUIDs, **conserva fila**. `RETRY` o `INCIDENT` tenen CAS per propietat; motius d'error redactats. |
| 9. Observabilitat | `verify-redsys-callback-queue-health.php`; incidències `/api/incidents/manage.php` | Health només SELECT: backlog, stale, sense propietari, terminals incomplets, incidències. Endpoint d'incidències requereix autenticació d'API interna i permisos del `IncidentLifecycleService`; gestionar incidència **no** equival a reencuar job. |

### Errors i recuperació

- **Retorn del navegador abans de callback:** no prova el pagament. L'entrada Redsys i la cua són autoritatives per al processament; UI de retorn/consulta és dependència de canal separada.
- **KO / signatura no fiable / ordre aliena / duplicat contradictori:** ERROR, REVIEW o denegació segons situació; una custòdia de rebut signat no és assentament econòmic. No liquidar REVIEW automàticament.
- **Excepció funcional `SifException` 409/422:** `INCIDENT`, journal `OPEN`, sense reintent automàtic. **No** habilitar un botó de replay directe només per resoldre la incidència.
- **Excepció tècnica:** `RETRY` al cap d'1/5/15/60 min segons número d'intent; al màxim 5 configurat en el CLI, `INCIDENT`. El guard `maxAttempts` és injectable si un altre consumidor el instancia.
- **Claim obsolet i doble worker:** `LOCKED_BY+ATTEMPTS` i `assertClaimOwned` abans del processador; `StaleRedsysJobClaimException` no muta el job del propietari nou.
- **Commit econòmic però caiguda abans de terminal/projecció:** recuperació idempotent dels UUID i efectes, sense segona F1/CHARGE. Existeix prova de recuperació CURS a `ReviewedCourseReceiptSettlementTest` i del reaper a `RedsysIngressRecoveryTest`; no s'executen aquí amb MySQL.
- **Document, AEAT o correu pendent:** no reconvertir `PROCESSED` en promesa de PDF READY, AEAT ACCEPTED, matrícula activa o correu lliurat. Recuperar per la cua/projecció corresponent.

## 4. Diagrames ACTUAL de codi (no de producció desplegada)

### Classes i dependències

```mermaid
classDiagram
  class RedsysCallbackService {
    +receiveCallback(PDO, payload, verified)
  }
  class RedsysCallbackWorker {
    +runOne(PDO, workerId, now)
    +runOneForDsOrder(PDO, order, workerId, now)
  }
  class RedsysCallbackQueueRepository {
    +claimNext(PDO, workerId, now)
    +claimByDsOrder(PDO, order, workerId, now)
    +assertClaimOwned(PDO, id, workerId, attempts)
    +recoverStaleLocks(PDO, now)
    +markProcessed(PDO, id, result, now, workerId, attempts)
    +markRetry(PDO, id, nextAt, error, workerId, attempts)
    +markIncident(PDO, id, error, workerId, attempts)
  }
  class RedsysCallbackDispatcher {
    +process(PDO, job)
  }
  class RedsysLegacySyncingProcessor {
    +process(PDO, job)
  }
  class IncidentRepository {
    +openDetailedWithJournal(PDO, details, actor)
  }
  RedsysCallbackService --> RedsysCallbackQueueRepository : enqueue
  RedsysCallbackWorker --> RedsysCallbackQueueRepository : lease and terminal
  RedsysCallbackWorker --> RedsysLegacySyncingProcessor : process
  RedsysLegacySyncingProcessor --> RedsysCallbackDispatcher : dispatch
  RedsysCallbackWorker --> IncidentRepository : atomic journal
```

### Seqüència ACTUAL

```mermaid
sequenceDiagram
  participant R as Redsys
  participant H as Callback POST
  participant J as Journal signat
  participant Q as Queue
  participant W as Worker
  participant P as Handler SIF
  participant L as Projecció / outbox
  R->>H: Callback signat
  H->>J: Custòdia després MAC sota lock DS_ORDER
  alt VALIDATED primer i intent vigent
    H->>Q: Transacció, enqueue únic
  else ERROR o REVIEW o replay
    H-->>R: No crear segon job
  end
  W->>Q: Recuperar locks i claim FOR UPDATE
  Q-->>W: Job PROCESSING generació ATTEMPTS
  W->>W: Lock DS_ORDER; assertClaimOwned; assertWorkerMaySettle
  alt Claim vigent
    W->>P: Snapshot immutable via dispatcher
    P-->>W: UUID factura i payment, o excepció
    W->>L: Projecció postcommit segons variant
    alt Resultat complet
      W->>Q: PROCESSED amb fencing
    else Error funcional / intents esgotats
      W->>Q: INCIDENT + journal OPEN atòmic
    else Error tècnic
      W->>Q: RETRY amb fencing
    end
  else Claim superat o rebut en REVIEW
    W-->>W: Bloqueig sense nou efecte
  end
```

### Activitats ACTUAL i límit FINAL

```mermaid
flowchart TD
 A[Callback autenticat] --> B{Autorització vàlida?}
 B -- No --> C[ERROR / REVIEW, sense job facturable]
 B -- Sí --> D[Enqueue únic]
 D --> E[Claim + lock ordre]
 E --> F{Claim i custòdia coherents?}
 F -- No --> G[Bloqueig o incidència sense cobrar]
 F -- Sí --> H[Liquidació i projecció]
 H --> I{Resultat vàlid?}
 I -- Sí --> J[PROCESSED i resultat immutable]
 I -- Error tècnic recuperable --> K[RETRY temporal]
 I -- 409 422 o màxim --> L[INCIDENT amb journal OPEN]
 K --> E
 J --> M[Processos independents PDF AEAT i notificacions]
```

**FINAL condicionat:** les futures operacions de revisió/reencuat manual amb permís explícit, verificació d'efectes SIF i conciliació de canal no es donen per implementades o aprovades simplement per existir una pantalla d'incidències. No s'introdueix cap mutació SQL manual de `INCIDENT`.

## 5. Proves i evidència d'aquest lot

**Nou defecte reproduïble en lectura de codi main:** el health acceptava `--other`, duplicats i `--stale-after-minutes=15junk` (cast parcial), podia ignorar l'argument i carregar config. Aquesta branca corregeix només la validació d'entrada, **abans de carregar config/BD**, sense alterar la consulta de salut ni retornar un fals GO econòmic.

- **Prova nova:** `php sif/tests/run-uc052-health-cli-no-db.php`; 20 invocacions reals de la CLI dins una fixture privada amb autoload/config falsos, assertions de rebuig abans de config/connexió i acceptació de valors 1..1440. No carrega secrets ni MySQL.
- **Integració existent:** `RedsysCallbackQueueHealthScriptTest`, `RedsysCallbackWorkerTest`, `RedsysAsyncFlowTest`, `RedsysIngressRecoveryTest` i `RedsysCallbackQueueScriptTest`. `TestDatabase::fresh()` modifica/esborra dades **només en BD descartable SIF_ENV=test**; no executar en DEV, PRE o PROD.
- **Gates posteriors NO EXECUTATS:** MySQL8 dos workers simultanis, recuperació real després del commit, funcionalitat de totes les variants, credencials i connexions SIF/WEB dels entorns, health SIF sobre hosting, cron/timer/observabilitat, E2E Redsys sandbox, AEAT, outbox SMTP i documents.
- **PASS executat localment el 15/10/2026:** PHP CLI 8.4.24, `php -l` dels **dos blobs exactes publicats**: 2 PASS, 0 FAIL. `php sif/tests/run-uc052-health-cli-no-db.php`: **20 PASS / 0 FAIL** sobre health blob `10affdf00f972a76bed5bb09db99683648446ee8` i test blob `b8cf02e2e33db409911943a4940c38a6c6469793` (`git hash-object` verificat localment contra GitHub). Sense autoload real, credencials, connexió ni mutació SQL.
- **Reproducció del defecte anterior (FAIL esperat):** exactament el mateix runner sobre health blob `406dcb8356e207b9b6932a3b4ab6c8b5dfb6d6d1` de main: **4 PASS / 16 FAIL**, perquè les opcions desconegudes/duplicades, casts parcials i alguns valors invalidats arriben a carregar la configuració. La fallada només és la prova negativa del codi antic; **no** és una fallada de la correcció.
- Evidència estructurada: [`evidencia-cli-2026-10-15.json`](evidencia-cli-2026-10-15.json). La CI remota, MySQL i preproducció no s'han executat ni inferit d'aquest PASS.

## 6. Dependències i límits de la consolidació

| Punt | Propietat / estat |
| --- | --- |
| Callback signat i quarantena / lock per ordre | Integrats selectivament via #898; no duplicar #839. |
| CLI principal i classifier del worker | Integrats via #901; no retroportar #211/#340. |
| Eina de salut SELECT-only | Integrada via #750, reparació de parser d'aquesta branca. |
| Panell SIF | `/api/incidents/manage.php` és gestió autenticada d'incidències, **no** un endpoint genèric de replay de cua. Disseny operatiu de revisió/replay autoritzat pendent de verificar/decidir. |
| Projeccions WEB i alta acadèmica (UC-047/053), reprocessament documental (UC-055) | Dependències transversals; no demostrar-les amb un estat PROCESSED. |
| Activació de variants/fiscalitat/fraccionament | Governada per decisions vigents i UC de cada venda. Wiring CLI no autoritza desplegament. |

**Criteri de tancament UC-052:** verificar la prova CLI en SHA final; proves MySQL atòmiques/concurrents i recuperació efectiva sense duplicació; confirmar operació seguretat i recorregut d'incidències; evidència de worker al hosting i integracions postcommit; autorització de canvi/desplegament separada. **Cap merge, FTP, migració, flag o activació** formen part d'aquest lot.


## 7. Addenda executada 16/10/2026 — consulta operativa acotada d'un DS_ORDER

**Tall contrastat:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` (12 commits després de la base inicial d'aquesta PR al moment de revisar); la PR #919 encara és **draft, no fusionada**, amb diffs de fitxer sense solapament directe al tall. No deduir d'això que la integració/CI està verificada. Aquest addenda no redefineix els criteris fiscals ni autoritza cap canvi productiu.

**Buit objectiu reparat:** el health de la cua té comptadors agregats i el panell d'incidències disposa de `list/view/summary`, però no hi havia una consulta limitada al job d'un `DS_ORDER` concret a l'operació de la cua. Aquesta consulta de diagnòstic no havia de convertir-se en un reencuat automàtic.

**Nou codi executat en branca:**
- `sif/scripts/inspect-redsys-callback-queue.php` (blob `4a834b3093ac5e626b69488081935bf49380d11f`): **CLI de només lectura**, sense URL pública ni flag; exigeix exactament `--ds-order=ORDER` (ASCII alfanumèric, 4..40) abans de carregar autoload/config. Executa un `SELECT` preparat amb doble comparació exacta del DS_ORDER, `JOIN` de notification/intent, ordena pels darrers jobs i limita a 50 files mostrades (+1 per indicar truncament). No fa `claim`, `UPDATE`, `INSERT`, `FOR UPDATE`, API Redsys ni liquidació.
- `sif/tests/run-uc052-inspect-cli-no-db.php` (blob `829ac9b3e57d9e1961a6641df47b079f1047acfb`): **20 casos** sense credencials ni BD real; exercita fitxers reals en fixture privada, validador fail-closed abans de config, `DS_ORDER` exacte, lligam de paràmetres, només SELECT, variants TROBAT/ABSENT/ERROR i ocultació de dades sensibles.
- [Evidència executada](evidencia-inspeccio-cli-2026-10-16.json): PHP CLI 8.4.24, dos `php -l` **PASS**, runner `20 PASS / 0 FAIL` (exit 0). Els blobs Git locals coincideixen amb els retornats per GitHub per aquesta PR. **NO EXECUTAT**: MySQL real, servei hosting ni E2E/concurrència.

**Ús operatiu, només si l'entorn i l'accés ja han estat autoritzats (no executar ara a DEV/PRE/PROD):**
```text
php sif/scripts/inspect-redsys-callback-queue.php --ds-order=ORDER
```
La sortida JSON conté `read_only=true`, `settlement_verified=false`, `ok` com a **èxit de consulta** (NO com a pagament confirmat), `found`, `count`, `truncated` i la llista mínima `jobs`: job/intent UUID, variant, estat, intents, horaris, presència de propietari/error (booleans), UUID de factura/pagament si disponibles i `requires_review` per incidència, `PROCESSING` sense propietari o terminal incomplet. El SELECT calcula `HAS_ERROR` i `HAS_OWNER` amb `CASE/LENGTH/TRIM`, de manera que el PHP no recupera ni els textos `LAST_ERROR` ni la identitat `LOCKED_BY`. No inclou `SNAPSHOT_JSON`, resposta bancària, secrets, PAN/CVV ni dades fiscals. `found=false` no significa pagament denegat i `PROCESSED` no demostra projecció/AEAT/PDF/SMTP.

**Frontera de decisió pendent, sense implementar mutació:** la revisió/assignació/resolució del registre a `/api/incidents/manage.php` no és un reencuat de `redsys_callback_queue`. Abans de qualsevol replay manual, cal acordar actor/rol permès, evidència de notificació signada i intent vigent, comparació d'efectes fiscals/ledger/projeccions, lock per DS_ORDER, CAS/fencing del job, journal auditable i regla d'idempotència; quan ja existeix cobrament/factura, ha de derivar-se a conciliació, no crear-los de nou. **PENDENT DE DECISIÓ i de prova**; no afegir botó de replay ni mutacions SQL manuals amb aquesta PR.

**Límits de finalització:** funcionalitat nova documentada i testada sense BD, però continua **UC-052 PARCIAL**. Cal integrar selectivament aquesta PR quan s'autoritzi, provar el `SELECT` a MySQL 8 descartable i verificar amb evidències de l'entorn autoritzat la concurrència, recuperació postcommit i supervisió efectiva. Els controls operatius de `INCIDENT` no queden resolts per l'existència d'aquesta CLI.

**Precisió de recompte (18/10/2026):** el runner actual té **32 escenaris explícits i 6 absències de taula generades dinàmicament: 38 casos PHP preparats**. Les xifres anteriors de 31 casos eren un recompte estàtic incomplet, **SUPERAT PER aquest inventari**. La correcció del nombre **no implica haver executat** la suite nativa del nou SHA; es conserven els PASS històrics només per als blobs corresponents.
