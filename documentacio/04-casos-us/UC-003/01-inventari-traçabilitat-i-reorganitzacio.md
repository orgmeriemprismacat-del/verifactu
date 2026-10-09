# UC-003 — Inventari, matriu de traçabilitat i reorganització

**Baseline:** `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. Els SHA següents són blobs Git reals de `main` (no SHA-256 de desplegament). Línies de la versió observada; referenciar sempre el commit quan es tornin a revisar. Documentació d'aquesta UC a `UC-003/`, sense tocar UC-001.

## 1. Inventari executable i procedència

| Fitxer / SHA blob abreujat | Pàgina/acció, mètode | Estat i decisió |
|---|---|---|
| `original/web/pagina_efectuar_pagament_automatic.php` — `8f3487a2` | L84–143: merchant params, L166–172: formulari POST TPV | ORIGINAL; intacte |
| `original/web/realitzaPagamentAutomatic.php` — `1d0f62ea` | L41–55: callback llegat; L248–280: `INSERT` factura i `UPDATE inscripcions` | ORIGINAL; immutable, NO copiar |
| `original/web/inc/apiRedsys.php` — `68836381` | `RedsysAPI` i signatures (L24–194) | ORIGINAL immutable |
| `original/web/js1619773569/mostrarEfectuarPagamentAutomatic.js` — `dd37efec` | `efectuarPagament()` L127; AJAX error L163–168 | ORIGINAL; no copiar si no canvia |
| `codi-drive/web-actual/js1619773569/mostrarEfectuarPagamentAutomatic.js` — `dd37efec` | Mateix SHA que ORIGINAL | Còpia idèntica; **descartar com a candidat a web/**, conservar procedència |
| `codi-drive/web-actual/pagina_efectuar_pagament_automatic.php` — `9b291ea0` | gates L8–47, configuració TPV L151–215 | Candidat web: abans cal mapa de consumidors, deployment i comparació amb pay i #211 |
| `codi-drive/web-actual/realitzaPagamentAutomatic.php` — `ac648c72` | gate L3–14; signatura/config L43–108; encara té SQL llegat | Còpia de contrast; **no promoure com a callback final** |
| `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php` — `a3a56208` | gates callback/host L8–75; intent SIF L223–239; TPV L263–295 | Candidat desplegament pay, NO migrar a `web/` sense verificar destí real |
| `codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php` — `ac472b20` | llegat gated L2–15, comprovacions L42–105 | Còpia de contrast; desactivar/desplegar només amb prova cutover |
| `sif/public/api/redsys/callback.php` — `3c757c61` | L15–36 callback POST, `decodeAndVerify`→`receiveCallback` | IMPLEMENTAT main; conservar `sif/` |
| `sif/src/Service/RedsysSignatureValidator.php` — `f4fb1bf7` | `decodeAndVerify` L16 i signatura | IMPLEMENTAT; SIF compartit |
| `sif/src/Service/RedsysCallbackService.php` — `da9412e7` | `receiveAuthorizedCallback` L30–92, validacions L94–170 | IMPLEMENTAT; conservar |
| `sif/src/Repository/RedsysNotificationRepository.php` — `e71ab197` | `recordReceived` L23–90, contradicció 409 | IMPLEMENTAT; conservar |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` — `8f0f0b75` | `claimNext` L50–96, `markProcessed` L98–122, `markRetry` L124–141, `markIncident` L143–155 | IMPLEMENTAT però P0 fencing; branches #211/#267 |
| `sif/src/Service/RedsysCallbackWorker.php` — `122f305e` | `runOne` L21–61, incident L63–101 | IMPLEMENTAT però P0 contracte terminal |
| `sif/src/Service/RedsysCallbackDispatcher.php` — `46ab4f38` | `process` L27–45, resol `SOURCE_TYPE` i snapshot | IMPLEMENTAT |
| `sif/scripts/process-redsys-callback-queue.php` — `fb6a64fe` | CLI L72–85, wiring variants L104–161, loop L169–191 | IMPLEMENTAT; no executar en producció |
| `sif/src/Service/RedsysCourseInvoiceService.php` — `8f4694a3` | `issueFromIntentSnapshot` L31, post-commit L77 | MAIN; #211 modifica la reutilització UC-004 |
| `sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql` — `3f8dafc3` | intenció, `DS_ORDER UNIQUE`, snapshot | MIGRACIÓ versionada, aplicació BD real NO VERIFICADA |
| `sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql` — `354a08d9` | job, `LOCKED_BY`, `ATTEMPTS`, UUIDs resultat; `NOTIFICATION_ID UNIQUE` | Migració versionada, execució NO VERIFICADA |
| `sif/database/migrations/2026_06_19_000004_harden_redsys_notifications.sql` — `5f7f492e` | moneda, terminal, signature/version/payload hash | Migració versionada, execució NO VERIFICADA |
| `sif/tests/Integration/RedsysCallbackWorkerTest.php` — `d53c1cfa` | testos del worker main, L50–245 | EXISTENTS al Git; no executats en aquesta auditoria |

**PRs de procedència:** #156 (fitxa v2, hardening), #209 (fencing+cobertura), #211 (fitxa v2.3, curs/pack/grup/usoc, test runner/workflow i runbook), #267 (fencing `LOCKED_BY/ATTEMPTS` + `--ds-order`); coexistència no equival a compatibilitat. #240 (GRUP), #221 (UC-004), #215 (UC-002), #271 (token frontera PACK/GRUP) tenen abast compartit i són simultanis.

## 2. Matriu UC → pàgina/acció → codi → BD → diagrama → prova

| ID | Superfície / acció | Codi main | Dades/contracte | UML | Prova/evidència |
|---|---|---|---|---|---|
| A003-01 | Checkout `pagina_efectuar_pagament_automatic.php`: confirmar i enviar TPV | original/codi-drive; intenció `sif/public/api/redsys/course-intent.php` | `redsys_payment_intent` | SEQ-CHK, ACT-CHK | boundary UC-014/063; NO RUN |
| A003-02 | Callback `/api/redsys/callback.php`: verificar signatura | `RedsysSignatureValidator::decodeAndVerify` L16 | envelope, merchant_code | SEQ-CB, ACT-CB | `RedsysCallbackTest`; NO RUN |
| A003-03 | Callback: contrastar import, moneda i terminal | `RedsysCallbackService::receiveAuthorizedCallback` L30–92 + `assertMatchesIntent` L132 | `redsys_payment_intent` + `redsys_notifications` | SEQ-CB | `RedsysAsyncFlowTest`; NO RUN |
| A003-04 | Callback: deduplicar/enqueue | `RedsysNotificationRepository::recordReceived` L23; `RedsysCallbackQueueRepository::enqueue` L14 | unique `DS_ORDER`, `NOTIFICATION_ID` | SEQ-CB, ACT-CB | `RedsysCallbackTest`; NO RUN |
| A003-05 | Worker CLI: claim/recuperar locks | `RedsysCallbackWorker::runOne` L21; `QueueRepository::claimNext` L50 | `redsys_callback_queue` | SEQ-WK, ACT-WK, EST | `RedsysCallbackWorkerTest`; NO RUN |
| A003-06 | Worker: dispatch CURS/PACK/GRUP/REGAL/USOC | `RedsysCallbackDispatcher::process` L27–45; `process-redsys-callback-queue.php` L104–161 | `SOURCE_TYPE, SNAPSHOT_JSON` | SEQ-WK, CLS | regressió variant; NO RUN |
| A003-07 | Worker: factura/pagament i cobertura | `RedsysCourseInvoiceService::issueFromIntentSnapshot` L31; `InvoiceService` compartit | `factura`, `payment_transaction`, `invoice_before_payment_coverage` | SEQ-WK, CLS | tests #211 no integrats; NO RUN |
| A003-08 | Worker: terminal/retry/incident | `QueueRepository::markProcessed/markRetry/markIncident` L98–155; `Worker::moveToIncident` L63 | `redsys_callback_queue`, `errors_verifactu` | SEQ-WK, ACT-WK, EST | main test preexistent; GAP P0 |
| A003-09 | Retorn del navegador OK/KO, ajuda/estats | `original/web/respostaOkPagamentAutomatic.php`, `respostaKoPagamentAutomatic.php`; còpies pay | no acredita pagament per si sol | ACT-CHK | provar status autoritatiu, NO RUN |
| A003-10 | Backoffice incidències/reprocessat | `IncidentRepository`, UC-052/081 | `errors_verifactu` | EST | rol, traça, reprocessat, NO RUN |

La presència de CSS, menús, modals, botons o endpoints d'altres variants **no s'ha verificat exhaustivament** en aquesta passada. La seva verificació queda consignada com a pendent; no es dona per feta amb aquest inventari.

## 3. Política de trasllats

- `original/`: **cap fitxer** a modificar.
- `sif/`: **cap duplicació ni trasllat**. Correccions futures exclusivament a la font existent, després de conciliar #211/#267/#221/#215/#240.
- `codi-drive/`: **cap trasllat massiu**. `web/` només rebrà deltes funcionalment necessaris quan estiguin comparats amb `original/`, provats i quan la ubicació de runtime estigui provada.
- Asset JS de checkout idèntic ORIGINAL/`codi-drive/web-actual` per SHA `dd37efec...`: cap motiu per duplicar-lo.
- `intranet/`, `intranet-alumne/` i `intranet-tutor/`: cap fitxer UC-003 incorporat en aquest lot per manca de dependència específica acreditada.
- `documentacio-pendent-validacio/` preservada; només s'afegeix documentació contrastada a `documentacio/04-casos-us/UC-003/`.
- La qüestió de la carpeta `pay.prisma.cat` s'ha de resoldre en el mapa de desplegament, sense inventar un destí a les quatre carpetes de canal.

## 4. Evidència de presència vs. runtime

**Documentat**: aquest inventari i el dossier històric #211. **Implementat**: fitxers i mètodes observats al commit indicat. **Provat**: existeixen testos, però **cap test nou executat en aquest lot**. **Verificat**: només consistència estàtica dels snippets/rutes/SHA. **Desplegat**: **NO VERIFICAT**. No s'atribueixen rangs de línies a versions futures.
