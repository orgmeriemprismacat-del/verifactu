# UC-058 · Consolidació de desenvolupament CURS sobre main@0e2d556e

**Data:** 20/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`. **Main de base:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. **Font de la mateixa PR #969:** `099a9f39769b3175dba9535c4738362a5446c1f9`, conservada a `archive/uc058-course-pre-rebase-20261020-099a9f39`. **Cap merge ni desplegament.**

## Comparació canònica i adaptacions

Del main anterior `4373d23079c819a4cda4d4c48468ed105eaf46a3` al nou, els canvis concurrents corresponen a altres fronts; no han substituït els fitxers propis CURS. S'han transportat selectivament els 20 fitxers funcionals/documentals de la font #969. Els PHP i tests es preserven amb blobs exactes; `documentacio/04-casos-us/UC-058/README.md` incorpora una nota de vigència i `00-control/01-governanca/registre-decisions.md` es reconstrueix additivament sobre el **blob main actual `fd9149ae82170c54cc174c7e6f7acbd4b96b0712`**. Les dues decisions UC058 acordades, `DEC-UC058-BATCH-PRECLAIM-2026-10-16-01` i `DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02`, apareixen només una vegada cadascuna en la candidata, sense perdre les decisions externes a la UC.

Codi rellevant:
- `sif/scripts/process-course-notification-outbox.php` blob font `50a06533d96619b5d0bfd60fc31d603129e0ed48`: lot, dry-run, gates operatius, UUID canònic, relectura postclaim i SMTP ambigu.
- `sif/src/Service/CoursePaymentNotificationService.php` blob `1203153a67ea95d7d502e8fe83210497f621d4fe`: replay històric amb fotografia acumulativa conservada.
- `sif/tests/Contract/uc058-course-preclaim-pure.php` blob `dfdf6e9288a221f2542e6589207454b9819eeffc`: ordres, gates i false posthandoff.
- `sif/tests/run-uc058-worker-preflight-pure.php` blob `227217d4ad117c5de7d9fa5a9878367416a76f64`: PDO i PHPMailer sintètics, opt-in, resultat fals, sense socket.
- `sif/tests/run-uc058-replay-pure.php` i `CoursePaymentNotificationContractTest.php` mantenen controls de replay, import, identitat i idempotència.

## Recorregut i errors

`process-redsys-callback-queue.php` (PAY) → `RedsysLegacySyncingProcessor` (post-SIF) → projecció WEB → `CoursePaymentNotificationService::enqueue` → `notification_outbox` → worker CLI privat CURS → preflight versió, entorn, flags, destinatari i plantilla → `NotificationOutboxDeliveryService::claim` → `notification_delivery_attempt` → segona relectura SIF/WEB → PHPMailer → `complete(SENT)` **només amb acceptació positiva acreditada**.

Terminal `SENT/SENDING/FAILED/CANCELLED`: només consulta, sense WEB/SMTP/claim; `SENDING` sempre ambigu. `PENDING` amb versió/recipient/configuració invàlid: error preclaim sense alterar fila. Sense UUID, el lot és fixat a 20 venciments; error preclaim → informar i continuar, error des de l'inici de claim → aturar. `--dry-run` observa plantilla/identitat i no pretén validar un enviament real.

**Canvi nou 20/10:** `SIF_NOTIFICATION_SMTP_ENABLED=1` és necessari per a qualsevol enviament CURS; `SIF_NOTIFICATION_ALLOW_PRODUCTION=1` també a PRE/PROD, com al worker suplementari existent. No es posen a 1 des del codi. Si `send()` retorna `false` o llença excepció després del handoff, `SENDING` es preserva sense completar `FAILED`, perquè pot haver acceptació remota. Una discrepància SIF/WEB coneguda abans del handoff sí que es pot completar `FAILED/PRE_SEND_CONFLICT`. No existeix transacció distribuïda entre WEB–SIF–SMTP. El correu de pagament CURS no incorpora PDF, i el saldo mostrat és una fotografia històrica.

## Dependències alienes que no s'han duplicat

[#1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020) conserva inspector privat; [issue #1165](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165) coordina els dos paths que falten al manifest PAY. #903 és el rebut manual sense DS_ORDER, #976 el productor/transport GRUP, i #902 ja integrada proporciona worker PACK/REGAL. No s'ha editat manifest, `original/`, `codi-drive/`, decisions fiscals d'altres UC, secrets ni escriptors fiscals.

## Estat de proves i gates

**Revisió estàtica:** paritat de blobs, comprensió del flux, guards abans de WEB/claim, relectura preSMTP, resultats ambigus i persistència íntegra del registre de decisions. Les proves PHP de regressió han estat *escrites i versionades*, no executades. El test Node natiu del manifest de #1020 tampoc no s'ha executat.

**NO EXECUTAT per ajornament:** `php -l`, runners PHP, MySQL/dues connexions, PHPMailer sintètic en execució, SMTP real, PDF/QR, Redsys, AEAT, hosting, FTP i E2E. Cal distingir aquest deute de validació d'un defecte de codi pendent. L'abast CURS queda desenvolupat **en candidata**, però **NO integrat ni autoritzat per activar**. UC-058 global només es podrà qualificar després de reconciliar les dependències i completar els gates d'entorn.

**NO merge, NO DDL, NO flags, NO FTP, NO deploy.**
