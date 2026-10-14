# UC-019 — Validació parcial i bloqueig CI (14/10/2026)

**Abast:** PR #841, `feat/private-payment-notification-runner-20261014`. La comprovació d'aquest document no és una validació E2E ni habilita PRE/PROD.

## Prova executada en entorn aïllat local

**Motor:** PHP CLI 8.4.24; extensions disponibles `PDO` i `openssl`. **Absents:** `pdo_mysql`, `mbstring`, servidor MySQL de proves; per tant `sif/tests/run-payment-notification-tests.php` encara **NO executat**.

Els cinc arxius d'origen es van recuperar de GitHub, es van comparar amb els blob SHA de la branca mitjançant `git hash-object`, i es va executar `php -l` sobre una còpia de bytes idèntics:

| Fitxer sota `sif/` | Blob Git verificat | Resultat |
| --- | --- | --- |
| `tests/Support/ConcurrentNotificationClaimWorker.php` | `90040af0206ab91e6018a6131c15ee39db0ba9f2` | `No syntax errors detected` |
| `src/Service/NotificationMailTransportInterface.php` | `7c84e0c7ea65c37d17a8d1983c793fe040868392` | `No syntax errors detected` |
| `src/Service/NotificationManualAcceptanceReconciliationService.php` | `07c191abbc1aeaea867fb340587d0d862d55bb8c` | `No syntax errors detected` |
| `src/Service/NotificationPreSendRetryService.php` | `7c232979dfbd88e6de302f04335f46a32dc8fee6` | `No syntax errors detected` |
| `src/Service/NotificationPhpMailerTransport.php` | `82da4915a18400459bc1047dc94d902432a7d3d2` | `No syntax errors detected` |

**Resultat de runtime pur (4/4 PASS):** en un procés PHP sense servidor SMTP ni connexió SQL, les classes reals anteriors rebutgen (1) configuració SMTP incompleta; (2) ruta PHPMailer relativa; (3) reencua manual sense identitat d'operador vàlida; (4) conciliació SMTP sense evidència vàlida. Cap correu enviat i cap moviment SIF creat. Aquesta prova **no cobreix** les transicions SQL, els locks reals ni el renderitzat amb BD.

**Correcció integrada només en branca durant aquesta revisió:** el nou worker compara `NEXT_ATTEMPT_AT` i programa `WAIT_DOCUMENT` amb Europe/Madrid, igual que `NotificationOutboxDeliveryService::claim`, encara que el servidor MySQL utilitzi UTC. Prova de regressió afegida al suite. També s'ha afegit un test realment concurrent amb dos processos PHP CLI i dues connexions MySQL (fins ara només hi havia dues reclamacions seqüencials).

## GitHub Actions

El workflow focalitzat `UC-019 payment notification fake SMTP` (run `38539242217`) es va reexecutar explícitament; intent 2 també retorna `failure` sense cap pas als jobs (`steps=[]`). Els nous commits tornen a disparar workflows que fallen amb el mateix patró, també observat al `main` actual. **No hi ha evidència que PHP o els asserts s'hagin executat en aquestes runs**. No adjudicar el resultat a una prova fallida de codi sense logs.

## NO-GO acotat

- **No verificat:** `php -l` de la resta d'arxius de la PR, integració MySQL `sif_test*`, dos workers simultanis reals, document pendent→READY, SMTP capture, paritat exacta de les sis plantilles de bescanvi, E2E WEB→PAY→SIF→PDF.
- **No fet:** merge a `main`, flags SMTP real, cron, FTP, manipulació de BDs remotes o envia de correus.
- **Acció externa necessària:** restablir assignació de GitHub Actions runner o un entorn PHP 8.4 + `pdo_mysql` + `mbstring` + MySQL 8 amb `sif_test*` aïllat, i executar `php sif/tests/run-payment-notification-tests.php`. Després revisar el resultat complet de la suite i el cutover de REGAL abans del GO.

## Hardening addicional sobre la branca

- `NotificationPreSendRetryService` ja no comprova només l'últim intent abans de reencuar; comprova també que **tots** els intents anteriors són `FAILED` amb `PRE_SEND_CONFLICT`. Si hi ha un `SENDING`, `SENT` o un resultat SMTP desconegut a l'històric, rebutja l'acció sense fer SMTP ni tocar el cobrament.
- S'ha repetit `php -l` sobre el blob nou `7c232979dfbd88e6de302f04335f46a32dc8fee6`, verificat amb `git hash-object`; PASS.
- Afegit cas de regressió MySQL que injecta un intent històric acceptat en una notificació amb última fallada pre-SMTP. **Preparat, no executat** per manca de PDO MySQL.
