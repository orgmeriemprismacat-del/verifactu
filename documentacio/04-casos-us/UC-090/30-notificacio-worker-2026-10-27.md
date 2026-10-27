# UC-090 · SMTP transaccional, batch privat i control d'ACK (27/10/2026)

**Implementat en la PR #1295, sense integrar a `main`, ni aplicar migracions ni activar cap transport. DESENVOLUPAMENT GLOBAL PENDENT.**

## Codi nou

- `sif/src/Service/LateDiscountNotificationMessage.php`: tres plantilles fixes per `CHOICE_REQUESTED`, `CHOICE_RECORDED` i `SETTLEMENT_VERIFIED`; no inclou imports, documents, NIF ni dades bancàries. Una elecció registrada no es presenta com una devolució executada. Un resultat terminal només es notifica si existeix el certificat canònic de liquidació.
- `sif/src/Service/LateDiscountNotificationWorker.php`: worker privat **DEV-only**, autoritza destinatari i representació llegint `uc090_payer_mandate`, vinculació d'identitat vigent, revisió de prova privada i hash immutable. Reutilitza `LateDiscountNotificationDeliveryJournal` i el transport `NotificationPhpMailerTransport` existent. L'ordre de locks és matrícula → context/pagador → tria → outbox. `SENDING` es confirma amb COMMIT abans de SMTP. Una caiguda o timeout SMTP no es tracta com un error segur ni es torna a enviar: queda `SENDING_REVIEW_REQUIRED`. Una acceptació SMTP és **acceptació del servidor**, no lliurament a bústia.
- `sif/src/Service/LateDiscountNotificationBatch.php`: consumeix només files `PENDING` vençudes, màxim 100 per passada, sense segones emissions sobre estats ambigus.
- `sif/scripts/process-uc090-notifications.php`: CLI privat i opt-in. `--batch --limit=20` o `--case=... --event=CHOICE_REQUESTED`; l'enviament real exigeix també `--send`. Abans de qualsevol PDO/SMTP comprova `SIF_ENV=development`, `SIF_UC090_NOTIFICATION_WORKER_DEV_ENABLED=1` i, per enviar, `SIF_UC090_NOTIFICATION_REAL_SEND_ENABLED=1`. El transport DEV redirigeix a `SIF_DEV_SMTP_TEST_RECIPIENT`. No exposar dins de `public/` ni habilitar cron/productiu sense validació.

El CLI recupera secrets a través de `config/load-runtime-secrets.php` abans d'avaluar els flags, com els workers de `main`. No s'utilitza cap adreça de correu del navegador ni un flag `verified=true` proporcionat per l'usuari.

## Comprovacions locals efectuades

- PHP 8.4.24: `LateDiscountNotificationWorkerContractTest.php` **24 PASS, 0 FAIL**. PDO/SMTP simulats: dry-run sense modificació, commit abans de transport, dos commits separats per reclamar i enregistrar ACK, sense reintents sobre `SENDING`, errors de proveïdor incerts i fonts revocades.
- PHP 8.4.24: `LateDiscountNotificationBatchContractTest.php` **11 PASS, 0 FAIL**. Selecció de lots acotats, errors SQL, fallades per esdeveniment, mètode/entorn desactivats.
- Sintaxi PHP: els set fitxers del lot passen `php -l` (plantilles, worker, batch, CLI i dos tests; comprovació segons el tall del codi).
- SHA blobs contrastats amb els fitxers publicats a la branca. **No executat**: BD MySQL 8, integració SMTP amb proveïdor, concurrència física, HTTP, configuració del hosting ni E2E. `SENDING` incert continua necessitant recuperació amb evidència externa; cap reintent automàtic.

## Límits funcionals que continuen pendents

Aquest lot tanca la **implementació de dispatch SMTP DEV intern** per als tres esdeveniments, no la totalitat UC-090. Encara requereix: completitud P0-B per a tots els ingressos WEB/PAY, conciliació i fiscalitat multifactura/compartida P0-C/D, execució de REFUND sobre efecte bancari real i la seva acreditació canònica P0-E, recuperació manual amb prova externa de l'ACK i anàlisi d'integració amb `main`. La part de saldo i canal autenticat de pagador ja existeixen en PR, però només admeten el perímetre comercial/fiscal verificat (F1 d'un sol curs complet i pagador directe); no inferir suport N:M.

No canvia la decisió `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`. Sense fusió a main, cap SQL executat, cap flag activat, cap transferència, cap crèdit nou i cap correu enviat.
