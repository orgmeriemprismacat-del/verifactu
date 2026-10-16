# UC-052 — revalidació independent postmerge i contracte de paquet PAY (17/10/2026)

**Tall fixat:** `main@89859625f94629c56d83649cf7c62358a962f22d` (commit de 16/10, 22:16 UTC). **Abast exclusiu:** operació de `redsys_callback_queue`, recepció i custòdia que l'alimenten, claim/reaper/worker/terminal, diagnòstic, incidència i paquet de les CLI. No certifica les vendes, les emissions, AEAT, SMTP, PDFs ni el hosting. Verificació independent del tall: es tornen a llegir fonts i PR; les captures d'auditories anteriors no s'assumeixen vigents.

## Decisions i propietat

- `AGENTS.md`, `00-control/01-governanca/registre-decisions.md` (19 i 20/06/2026: contracte asíncron Redsys), `PROTOCOL-DECISIONS-2026-10-11.md` i dossiers UC-003/051/052 llegits. Per a la caducitat i un nou intent, `DEC-UC112-RENEWAL-2026-10-16-01` exigeix comprovació bancària prèvia. **No es pren cap nova decisió comercial/fiscal ni s'autoritza replay manual.**
- [#919](https://github.com/orgmeriemprismacat-del/verifactu/pull/919): **MERGED**, 16/10/2026 22:04:48 UTC, `e0e3a7e4cd5ee5ccf226183185b65e52c8a7b5ef`. Els diagnòstics i els seus runners ja són a **main**.
- [#994](https://github.com/orgmeriemprismacat-del/verifactu/pull/994): **MERGED**, 16/10/2026 22:03:32 UTC, `523c45830939b9b4db3fdb9f6c5e81ef2516e317`. La normalització/validació terminal del worker ja és a **main**.
- [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976): **OPEN/DRAFT**, HEAD `a3043d6e317cfdce9bbfa049ed4d7c895b6462f9`, encara **no** integrat. Propietària del script CLI principal i del manifest compartit, així com del seu test `run-uc052-worker-cli-errors-no-db.php`. No duplicar ni fusionar sense autorització.
- Aquest lot només amplia el **test de contracte de les quatre CLI** i el seu **gate CI**, i publica la fotografia documental postmerge. No modifica cap fitxer de #976, `original/` ni `codi-drive/`.

**SUPERADA PARCIALMENT PER aquesta revalidació:** les notes superiors de `UC-052/README.md`, `estat-desenvolupament-2026-10-16.md` i `auditoria-complementaria-main-d86dbe-2026-10-16.md` que classifiquen #919 i #994 com a *només en branca*. Continuen vigents com a fotografies històriques dels seus SHA, proves i decisions; no queden superades les reserves sobre #976, MySQL, operació, replay manual o desplegament.

## Recorregut real comprovat per lectura del codi

1. **Productor / intent:** el canal crea una intenció Redsys SIF amb `DS_ORDER`, `UUID_INTENT`, variant i snapshot congelat a `redsys_payment_intent` (la política de cada venda pertany a la seva UC).
2. **Entrada i custòdia:** `POST /api/redsys/callback.php` valida MAC/comerç i passa pel lock `DS_ORDER`; `RedsysSignedCallbackEvidenceRepository` custodia el rebut verificat en transacció independent. Contradiccions o REVIEW no són cobraments confirmats.
3. **Notificació i cua:** `RedsysCallbackService::receiveAuthorizedCallback` revalida import/divisa/terminal/estat sota transacció, persisteix `redsys_notifications` i encua **una** fila per notificació VALIDATED. KO queda sense job automàtic; replays coherents no creen nous efectes. Cap retorn del navegador substitueix aquest camí.
4. **Consumidor:** `sif/scripts/process-redsys-callback-queue.php`, privat i CLI, admet `--worker-id`, `--limit` (1..100) i opcionalment `--ds-order` exacte; l'activació en producció necessita el seu guard explícit. La versió a main conserva **un error d'arrencada i redacció** que #976 corregeix en branca.
5. **Claim/recuperació:** `RedsysCallbackQueueRepository` reclama `QUEUED/RETRY` vençuts amb `FOR UPDATE`, fixa `PROCESSING`, `LOCKED_BY/LOCKED_AT`, incrementa `ATTEMPTS`; el reaper de 15 minuts agafa el mateix lock d'ordre abans de retornar leases realment abandonats a RETRY. `assertClaimOwned` i `assertWorkerMaySettle` tornen a comprovar propietat i custòdia abans d'efectes.
6. **Processament econòmic:** `RedsysCallbackDispatcher` tria el handler de variant i rebutja snapshot invàlid. `RedsysLegacySyncingProcessor` projecta o deixa rastre de sincronització postcommit segons variant; repetir després d'un crash ha de recuperar efectes idempotents, mai tornar a cobrar sense verificar.
7. **Terminal:** `RedsysCallbackWorker` de main normalitza `status` fiscal com a `fiscal_status`, comprova `ok` i UUIDs amb `RedsysWorkerResultClassifier`, i només llavors permet `PROCESSED`. Els `409/422` o exhauriment (màxim 5 a la CLI) van a `INCIDENT` + journal `OPEN` en la mateixa transacció; errors tècnics fan RETRY a 1/5/15/60 minuts, sota fencing.
8. **Consulta i incidència:** `verify-redsys-callback-queue-health.php` agrega estat, leases abandonats i terminals incomplets; `inspect-redsys-callback-queue.php --ds-order=...` consulta un sol ordre amb SELECT preparat, paginació limitada, redacció i senyal `stale_processing_candidate`. `/api/incidents/manage.php` ofereix operacions autenticades d'incidència, **no un replay de la cua**. `ok=true` d'una consulta no significa cobrament, PDF, SMTP ni acceptació AEAT.

**Límits de recuperació:** un `INCIDENT` o `REVIEW` no pot passar a RETRY mitjançant una acció improvisada; prèviament cal decisió d'actor, custòdia de rebut signat, verificació de factura/CHARGE i projeccions, lock/CAS, idempotència i journal. Els documents fiscals, AEAT, el correu i l'estat acadèmic tenen executors/gates independents.

## Inventari de codi i procedència (SHA de blob, no hosting)

| Font | Main (blob) | Classificació / acció |
| --- | --- | --- |
| `sif/public/api/redsys/callback.php` | `15bf0259ffab16f13c4c5ee31626a3db17a25e14` | Ja consolidat; recepció. |
| `sif/src/Service/RedsysCallbackService.php` | `fbbbe4430615c08f9d7e659bae877c82e54a1221` | Ja consolidat; transacció i enqueue. |
| `sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php` | `b96637a22f49f4252aff313ed9676ae888a46671` | Ja consolidat; custòdia / REVIEW. |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `2d46056012135c5a491ce6d4b0ce82dbe69f9042` | Ja consolidat; claim, fencing, terminal, reaper. |
| `sif/src/Service/RedsysCallbackWorker.php` | `9ed38792d5c23dbac187b4b8b2e27320b38388e6` | Ja consolidat, correcció #994 integrada. |
| `sif/src/Service/RedsysWorkerResultClassifier.php` | `05e865b069ee58a59d9d72e2f00843bae073d105` | Ja consolidat; classificació terminal. |
| `sif/src/Service/RedsysCallbackDispatcher.php` | `46ab4f38ab819494fc46670826b1a737c7d946aa` | Ja consolidat; rutes de handler. |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` | `9465957d4b90405398ce73223e9e507bd584b639` | Ja consolidat; projecció postcommit. |
| `sif/scripts/verify-redsys-callback-queue-health.php` | `54eed805c12b96a0ea3f6350096c9a80ded28aee` | Ja consolidat després de #919. |
| `sif/scripts/inspect-redsys-callback-queue.php` | `e0e9556538a91e16c0ff654bcc7d70c7bfaa4119` | Ja consolidat després de #919; només lectura. |
| `sif/scripts/preflight-redsys-callback-queue.php` | `c124cde1ed371d53c4e4e8843ba2b215a46a119a` | Ja consolidat després de #919. |
| `sif/scripts/process-redsys-callback-queue.php` | `17cc36476afbdb97685502893b78b419cbc07ad3` | **Pendent de promoció des de #976**: blob corregit `8d05b39845751d936058ed3b21fbce33f5613c08`. La versió main carrega l'autoload/config fora del `try` i exposa `$exception->getMessage()`. |
| `sif/config/pay-domain-deployment.json` | `7f9f0398a4045798707152f1b5e1088b0a841efe` | Main declara les quatre CLI i dependències del classificador; **no reemplaçar** pel blob candidat de #976 `7834898f0cffdb6eb969fd3b375addb4180ac0e6`, que n'omet health i inspect. Front propietari #976. |
| `sif/tests/run-uc052-release-manifest-contract.php` | anterior `340b90f960806ba9cef31ab921dd6b08b588e487` | **Adaptat en aquest lot**: verifica les **quatre** CLI i falla tancat amb manifest incomplet. Nou blob `88865c20ab943b1b3e7afc1c6e74452d83c6f7cd`. |
| `.github/workflows/uc052-queue-diagnostics-no-db.yml` | anterior `76b17dbcec9baea45f3c060744b112d08326b243` | **Adaptat en aquest lot**: ara dispara per manifest i worker, i executa el contracte read-only a PHP 8.2/8.4 abans dels 48 casos preexistents. |

**Contrast legacy:** `original/web/realitzaPagamentAutomatic.php` blob `16400aaf2cd450391629a27af55cbbd1011a5bed` versus `codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php` blob `ac472b2073243441d1a74fcc7b7eb26e115da42d`. El segon té guàrdies de cutover addicionals; **diferent no vol dir incorrecte**. Ambdós són font històrica, **substituïda com a via de liquidació fiscal** pel callback SIF i el worker: no copiar al runtime, ni tornar a escriure factures legacy. La seva versió real desplegada no s'ha inspeccionat (**pendent de determinar**).

## Correcció i proves del lot postmerge

- Codi consolidat en branca: contracte `sif/tests/run-uc052-release-manifest-contract.php` i workflow de diagnòstic; **no** es modifica el manifest del propietari ni el worker.
- Test de release sobre **main**, revisió estàtica de la llista `sifFiles`: quatre CLI **declarades**. Control del manifest a #976, revisió estàtica: **dues absents** (health i inspect), defecte de composició encara pendent dins del propietari. El builder `sif/scripts/build-pay-dev-overlay.cjs` empaqueta a partir de `sifFiles` i pot rebutjar fonts runtime no declarades. Cap build físic executat.
- **PROVES EXECUTADES localment, PHP CLI 8.4.24:** `php -l` sobre el blob exacte nou, **PASS**. Runner de manifest exercit amb 7 casos sintètics i assercions d'exit/status: complet (0), falten diagnòstics (1), falta worker (1), tipus incorrecte (1), buit (1), JSON malformat (1), arguments sobrants (2): **7 PASS / 0 FAIL**. Font local `git hash-object=88865c20...` igual a GitHub. No PDO, config real, dades ni serveis.
- **Revisió estàtica:** lectura de classes/rutes i dues variants del manifest. Les 48 proves del workflow preexistent i les suites històriques 20+20+8, proves UC-003/worker i tests MySQL **NO s'han reexecutat aquí**. Els seus PASS anteriors són evidència històrica d'altres SHA.
- **NO EXECUTAT:** suite PHP sencera del repo (no hi ha checkout autenticat local disponible), GitHub Actions amb passos acreditats al HEAD d'aquest lot, MySQL 8 descartable, dos workers concurrentment, crash real després del commit, bundle físic, APIs de DEV/PRE/PROD, Redsys sandbox, SMTP, PDF/QR i AEAT. No interpretar checks buits de CI com a PASS.

## Dependències, dades i criteri de tancament

1. **Codi pendent d'un altre front:** #976 ha de reconciliar el seu `process-redsys-callback-queue.php` corregit amb l'actual `main` i el seu manifest sense perdre les dues CLI i les dependències de #994, #902 i altres commits posteriors. Test/gate de release d'aquest lot com a barrera, no implementació competidora.
2. **Decisió pendent:** procediment d'inspecció/autorització de qualsevol rerun manual d'`INCIDENT`. No s'ha creat endpoint, botó ni mutació.
3. **Dades i configuració d'entorn:** confirmar esquema físic `redsys_payment_intent`, `redsys_notifications`, `redsys_signed_callback_evidence`, `redsys_callback_queue`, `incident`/journal i outboxes, connexions `sif_dev`/`sif_test`/`sif_pre`/`factures` i WEB del mateix entorn; secrets Redsys/merchant/terminal únicament al runtime privat, permisos de CLI, guard productiu, scheduler, logs i alertes. Cap DDL aplicat en aquest lot.
4. **Proves d'entorn ajornades:** MySQL descar­table amb crashes/locks/fencing/concurrència i canvis d'estat, callbacks signats/contradictoris/replay, recuperació postcommit per variants, control dels snapshots, sincronització WEB/outbox, i verificació física del paquet PAY i de l'accés privat. No declarar GO abans de les evidències autoritzades.

**Estats independents al tall:** DOCUMENTAT (dossier i aquest canvi) · IMPLEMENTAT A MAIN (nucli, diagnòstics i terminal; **CLI de #976 encara pendent**) · PROVAT (només el nou test de contracte amb fixtures i evidències històriques) · VERIFICAT A ENTORN (**NO**) · DESPLEGAT (**NO**). **UC-052 NO TANCADA / NO-GO d'explotació.** Sense merge, FTP, migració, flags, execució de cobrament ni modificació de `original/` o `codi-drive/`.
