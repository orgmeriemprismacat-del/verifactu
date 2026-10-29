# UC-116 · Notificació privada i recuperable després de revisió (17/10/2026)

**Baselines:** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`, #1074@`91e232d011f4e7d40411ca06c5ae68dedeed7c22`, #1049, #972 i #958 són **candidates no integrades**. Aquest lot continua a la branca `feat/uc116-final-consumers-20261017`. **UC-116 PARCIAL / NO-GO**, cap merge ni migració o SMTP autoritzats.

## Regla revalidada, abast i protecció de dades

Fitxa històrica DEC116-01…05: Secretaria decideix manualment; el resultat no equival a cobrament, document fiscal, modificació retroactiva o autorització d'enviar un justificant a tercers. L'avís per correu només es pot generar **després** de projectar coherentment el resultat SIF cap a WEB. No revela si la petició correspon a discapacitat, família monoparental/nombrosa o violència, ni desglossa imports o causes privades. No adjunta justificants, PDF ni URLs amb bearer token. L'alumne necessita un canal separat i autenticat per accedir a la seva matrícula; si aquest accés s'ha perdut, Secretaria gestiona recuperació, no s'inventa un token.

## Implementació nova i recuperació

- `DiscountEvidenceNoticePlan`: contrast estricte entre `discount_evidence_work` final, `discount_validation`, operació documental no facturable, `inscripcions` i projecció WEB. APPROVED requereix `PROJECTED` + `VALID_DESC=1` + `APPLIED`; REJECTED exigeix `AWAITING_RECONFIRMATION` i matricula documental encara amb `VALID_DESC=0`. Valida destinatari WEB vigent, però l'outbox conserva **només hash** i payload genèric sense causa personal.
- `DiscountEvidenceNoticeQueueService`: llegeix fonts de les dues BD i usa `NotificationOutboxRepository` existent, que gestiona clau idempotent per matrícula. Transacció SIF; cap SMTP dins la transacció. Dry-run no encola. `queue-discount-evidence-notices.php`: CLI DEV, només `sif_dev`+`web_dev`, dry-run per defecte; `--apply` exigeix `SIF_UC116_NOTICES_ENABLED=1` (NO activat). Exclou idempotències ja encolades per evitar bloquejar lots posteriors. Repeticions conserven el mateix missatge.
- `DiscountEvidenceNoticeDeliverySource`: revalida abans de SMTP tant l'outbox com el journal SIF i l'estat WEB, el hash del destinatari i exactament les claus del payload; no assumeix que PENDING implica un destí encara correcte.
- `DiscountEvidenceNoticeContent`: plantilles de text/HTML genèriques, sense adjunts, links, preus, diagnòstics ni dades innecessàries.
- `process-discount-evidence-notices.php`: CLI DEV amb dry-run per defecte, `--send` exigeix `SIF_UC116_SMTP_DEV_ENABLED=1`, una bústia QA explícita, SMTP TLS, i el transport existent `NotificationPhpMailerTransport`. Reutilitza `NotificationOutboxDeliveryService` per marcar `SENDING` **abans** de la crida externa, i no reintenta automàticament una fallada SMTP amb resultat incert. Fallada de validació abans d'SMTP es registra com a FAILED; una acceptació incerta queda SENDING fins conciliació humana. Cap correu real executat.

## Proves locals

PHP 8.4.24, sense MySQL ni SMTP: `run-uc116-notice-plan-pure.php` **21 PASS**, `run-uc116-notice-queue-fakepdo.php` **11 PASS**, `run-uc116-notice-delivery-source-fakepdo.php` **13 PASS**, `run-uc116-notice-content-pure.php` **19 PASS**. Total **64 PASS / 0 FAIL** en fixtures sintètiques; lints PHP passats. El workflow additiu és publicat però la prova de GitHub Actions s'ha de revalidar al HEAD. Els PDO fake no proven SQL de MySQL ni la física de notificar o SMTP.

## Dependències i NO EXECUTAT

Les PR #950/#963 encara tenen el JavaScript de pujada i #996 els gates de cobrament. La Secretaria per a justificants és independent d'UC019, però depèn de grants explícits configurats i de la migració no executada #972. Les dues taules WEB d'oferta i acceptació són candidates #1049/lot nou; cal migració autoritzada i E2E. La retenció de tres mesos necessita decisió de final de mes, inventari de còpies antigues i proves de supressió/backup. **NO EXECUTAT**: MySQL, HMAC sobre HTTP amb sessió real, navegació, SMTP QA, entregabilitat, Redsys, E2E DEV/PRE, purga i backups. Cap merge, desplegament, FTP, execució de migració o flag.

**Documentació històrica preservada**, el nou document complementa els dossiers 07, 09, 10 i 11; no representa que una PR oberta ja estigui integrada a `main`.
