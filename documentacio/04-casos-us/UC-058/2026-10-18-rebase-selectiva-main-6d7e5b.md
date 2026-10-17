# UC-058 · Reconstrucció selectiva de la PR #969 sobre main (18/10/2026)

**Main base:** `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`. **Font candidata anterior:** [#969](https://github.com/orgmeriemprismacat-del/verifactu/pull/969) @ `fcdc879fcf33d2548b53a648577750b0c07a04a5`, arxivada intacta a `archive/uc058-course-pre-rebase-20261018-fcdc879f`. **Resultat:** mateixa PR #969 rebasada additivament, sense segon worker ni merge a main. Compare base/head i SHA final verificables a GitHub. El cas global i l'entorn continuen separats.

## Abast reconstruït i propietat

- Es conserven exactament els blobs originaris de #969 per als sis PHP (worker, servei productor, dos contractes i dos runners) i els cinc dossiers històrics. S'importa el `sif/scripts/README.md` de la candidata perquè el seu blob base havia quedat sense canvis en main.
- `documentacio/04-casos-us/UC-058/README.md` rep una nota additiva d'estat vigent; els antecedents resten visibles i s'indiquen `SUPERADES PER` les afirmacions superades.
- `00-control/01-governanca/registre-decisions.md` **no** es restaura de la branca antiga: es conserva exactament el registre de main i s'hi afegeixen només `DEC-UC058-BATCH-PRECLAIM-2026-10-16-01` i `DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02` tal com consten aprovades i registrades a #969. No s'atorga aprovació nova a aquesta sessió. Es documenta l'estat d'integració de les dependències posteriors.
- `original/`, `codi-drive/`, altres pagaments i manifest compartit **intactes**.

## Contracte executable candidat CURS

`sif/scripts/process-course-notification-outbox.php`: en `PENDING`, exigir `TEMPLATE_VERSION=v1`, guarda d'entorn normalitzat, validació WEB del destinatari hash, bústia QA DEV i render abans del `claim`; `--dry-run` explícit sense mailer ni intent; lot de fins a vint UUID únics i errors preclaim informatius sense mutar `PENDING/NEXT_ATTEMPT_AT`; parar davant fallada des del claim. La consulta terminal segueix read-only sense SMTP. `SENDING` ambigu no s'envia un segon cop. `CoursePaymentNotificationService` conserva la fotografia monetària del primer rebut en replay: rebut històric clarament identificat, sense fer servir el saldo vigent ni relaxar la resta del contracte idempotent.

**Límits:** el lot fix de 20 pot repetir els mateixos 20 invàlids entre invocacions; no hi ha quarantena ni garantia de progrés més enllà del límit. `DRY_RUN_READY` no acredita SMTP, documental, `CHARGE` o concurrència. El correu CURS no adjunta PDF. No s'habilita transport nou ni s'alteren flags.

## Dependències sense duplicació

- **#902 FUSIONADA**, merge `89859625f94629c56d83649cf7c62358a962f22d`: transport addicional PACK/REGAL integrat, sense competència CURS. El worker genèric main admet també `GROUP_RECEIPT_CONFIRMED`, però el productor i el cutover GRUP complet segueixen les seves PR i les verificacions pròpies.
- **#903 OBERTA**, HEAD `71fc5d09bf390f410d395ea0e554c40df4c25716`: notificació de rebut manual `MANUAL_COURSE_RECEIPT` sense `DS_ORDER`. No modificar-ne productor/compositor/worker, no usar DS_ORDER fictici.
- **#976 OBERTA**, HEAD `828ee0d9aa75c7b1e8f2277bdcc3bc63751a721a`: GRUP i recuperació de dependències de pagament.
- **#1020 OBERTA**, inspector d'estat genèric només lectura: complement, no consumidor de notificacions ni substitut del worker CURS. Manifest PAY compartit segueix sense aquestes dues rutes del lector; cal conciliació posterior per propietari del manifest.
- UC-111 i `NotificationOutboxDeliveryService` integrats, amb locks d'ordre i `SENDING` conservadors; sense tocar-ne els fitxers. La safata INTRANET i altres templates requereixen la seva evidència.

## Correcció de consistència entre claim i SMTP (18/10/2026)

**Defecte detectat per revisió estàtica:** el worker CURS feia el preflight de `notification_outbox` i `WEB.inscripcions` abans de `NotificationOutboxDeliveryService::claim()`, però quan el claim es confirmava com a `SENDING`, enviava el missatge preparat sense revalidar els camps immutables o la identitat de destinatari. Un canvi entre preflight i claim podia generar un enviament desfasat a una adreça ja no autoritzada. El consumidor suplementari de main (`PrivatePaymentNotificationWorker`) ja disposa de comprovació postclaim comparable.

**Correcció acotada, propietat #969:** `sif/scripts/process-course-notification-outbox.php` amplia la lectura de la fila amb `IDEMPOTENCY_KEY` i `CORRELATION_ID`. Un cop claim confirma `should_send=true`, rellegeix la mateixa fila SIF i exigeix `STATUS=SENDING`, valors idèntics de UUID, idempotència, correlació, tipus/versió de plantilla, receptor, hash, payload i UUIDs fiscals. Torna a consultar la inscripció WEB exacta `ID/IDPAG` i contrasta email i nom amb els que serviren per construir la plantilla. **Només si les dues relectures concorden pot cridar `PHPMailer::send()`.**

Si qualsevol consulta o dada falla després de claim però abans d'entrar a SMTP, el worker intenta `complete(..., accepted=false, error_code=PRE_SEND_CONFLICT)`, deixa la notificació a `FAILED` i retorna `PRE_SEND_CONFLICT_REQUIRES_REVIEW` sense SMTP, cap reenviament automàtic i aturant el lot. Si fins i tot la persistència de la fallada falla, conserva el `SENDING` conservador i exigeix conciliació; no declara lliurat el correu. Aquesta és una validació optimista addicional, **no pas una transacció atòmica SIF–WEB–SMTP** ni una garantia que el contacte no pugui canviar després del segon SELECT.

**Revisió estructural V8 executada:** 30 controls PASS / 0 FAIL sobre blobs GitHub (ordre claim→relectura→SMTP, comparació de camps, resultat conservador, patrons del runner sintètic). [Evidència d'execució](../../05-proves-i-evidencies/UC-058/2026-10-18-course-postclaim-structural-v8.json). Aquesta verificació textual **no valida ni executa PHP**, ni una BD/SMTP real.

**Regressions escrites:** `sif/tests/Contract/uc058-course-preclaim-pure.php` exigeix ordre claim → relectura SIF → relectura WEB → tractament de fallada → SMTP. `sif/tests/run-uc058-worker-preflight-pure.php` amplia el runner sintètic amb claim positiu, deriva del payload SIF després del claim, canvi del correu WEB després del claim i cas estable que arriba només a un `send()` sentinella local sense xarxa. Com que l'execució PHP de la UC està expressament ajornada, **proves escrites però NO EXECUTADES**; la inspecció textual remota s'ha de reportar separat de la prova nativa.

**Abast preservat:** no toca cap escriptor fiscal, `NotificationOutboxDeliveryService`, `PrivatePaymentNotificationWorker`, #903 de rebut manual, #976 GRUP, dades, migracions, flags, `original/` ni `codi-drive/`. Cap merge, FTP o desplegament.

## Proves i límits d'autorització

**Revisió estàtica:** comparació de SHA/blobs per 14 rutes #969 amb main. **Revalidació executada:** 25 assercions V8 estructurals PASS / 0 FAIL sobre nou HEAD en branca; [evidència versionada](../../05-proves-i-evidencies/UC-058/2026-10-18-course-rebase-v8.json). No són execució PHP. Main dels 5 fitxers CURS preexistents (README/docs/worker/servei/tests) no havia integrat aquestes modificacions i es reaplica l'única candidatura propietària. El registre compartit s'ha fusionat additivament sobre main, sense perdre decisions noves. Els sis PHP candidats es preserven exactes del HEAD de #969, sense editar lògica aprovada.

**NO EXECUTAT per ajornament expressament vigent:** `php -l`, runners/contractes PHP, MySQL8 i bloquejos reals, SMTP, falsos positius de replay sota concurrència, Redsys, PDF/QR, AEAT, E2E o hosting. Proves definides a `sif/tests/run-uc058-worker-preflight-pure.php`, `sif/tests/run-uc058-replay-pure.php`, `sif/tests/Contract/uc058-course-preclaim-pure.php` i `CoursePaymentNotificationContractTest` sense atribuir PASS de runtime.

**Estats:** decisions ACORDADES (documentades en branca), IMPLEMENTAT EN BRANCA, NO PROVAT PHP, NO VERIFICAT en entorn, NO DESPLEGAT. **Sense merge de PR, DDL, FTP ni activació de flags.**
