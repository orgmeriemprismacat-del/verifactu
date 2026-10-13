# UC-019 / UC-017 / UC-018 — Transport privat de notificacions de pagament (2026-10-14)

## Objectiu i propietari de cada efecte

**Límit transaccional:** Redsys/WEB/PAY confirma el rebut; el SIF persisteix `payment_transaction`, les atribucions, la factura quan correspon i la fila idempotent de `notification_outbox`. Només després del COMMIT, un procés independent prepara el correu. SMTP **mai** executa `registerPayment`, `issueInvoice`, liquidacions, recuperacions Redsys ni projecció WEB. Per tant, un error de correu no ha de tornar a intentar el cobrament.

Traça del codi consultat a `main`:
- CURS: `CoursePaymentNotificationService`, `COURSE_PAYMENT_CONFIRMED/v1`, per DS_ORDER, inscripció i facturació persistida.
- PACK: `PackPaymentNotificationService`, `PACK_RECEIPT_CONFIRMED/v1` (un rebut, múltiples assignacions de factura, incloent fraccions) i compatibilitat `PACK_PAYMENT_CONFIRMED/v1` anterior.
- REGAL comprat: `GiftPaymentNotificationService`, `GIFT_PAYMENT_CONFIRMED/v1`, comprador i factura, **no** confirma el bescanvi.
- REGAL reservat: `GiftReservationNotificationService`, dues comunicacions `GIFT_RESERVATION_*`; **no** és cobrament.
- REGAL bescanviat: `GiftRedemptionNotificationBundleService`, sis comunicacions independents `GIFT_REDEEM_*`; **no** factura ni cobra de nou el valor del regal.
- `NotificationOutboxDeliveryService`: `PENDING → SENDING → SENT/FAILED`, amb `notification_delivery_attempt`, bloqueig de fila i reclamació exclusiva. `SENDING` és ambigu: no es reintenta automàticament.

El client i les API firmades de reserva/bescanvi REGAL encara governen **SMTP directe de WEB** després de claim. **No activar alhora el nou consumer i el sender WEB per a aquests dos fluxos.** Amb `SIF_NOTIFICATION_GIFT_DELIVERY_CUTOVER` absent/0, el nou worker exclou `GIFT_RESERVATION_*` i `GIFT_REDEEM_*` dels enviaments reals; el dry-run els pot previsualitzar. El canvi a 1 exigeix primer deshabilitar contractualment els enviaments del codi WEB i validar la paritat de plantilles (especialment resguards/confirmació d'inscripció). Fins aleshores **NO-GO per al cutover de REGAL reserva/bescanvi**.

## Executable privat

`sif/scripts/run-payment-notifications.php` **només CLI**. Sense `--send-real` fa dry-run **sense reclamar, mutar o enviar**.

```bash
php sif/scripts/run-payment-notifications.php --limit=25
php sif/scripts/run-payment-notifications.php --uuid=<UUID>
# Només després de configurar secrets i executar les proves:
php sif/scripts/run-payment-notifications.php --limit=25 --send-real
```

La configuració sensible es carrega des de `sif/config/load-runtime-secrets.php` amb el fitxer INI privat que ja utilitza PAY. Variables obligatòries per a SMTP: `SIF_NOTIFICATION_SMTP_ENABLED=1`, `SIF_NOTIFICATION_PHPMAILER_SRC` (ruta **absoluta** al directori `src` de PHPMailer; no es carreguen classes SMTP antigues ni s'usa `mail()`), `SIF_NOTIFICATION_SMTP_HOST`, `SIF_NOTIFICATION_SMTP_PORT`, `SIF_NOTIFICATION_SMTP_SECURITY=tls|ssl`, `SIF_NOTIFICATION_SMTP_USER`, `SIF_NOTIFICATION_SMTP_PASSWORD`, `SIF_NOTIFICATION_SMTP_FROM`; opcionals `SIF_NOTIFICATION_SMTP_FROM_NAME`, `SIF_NOTIFICATION_SMTP_TIMEOUT`. Per a `SIF_ENV=production` cal a més `SIF_NOTIFICATION_ALLOW_PRODUCTION=1`.

La resolució del destinatari compara l'email actual de `gestio.regal` / `gestio.inscripcions` amb el SHA-256 fiscal de l'outbox. Mai es permet modificar adreces per petició HTTP al runner ni enviar missatges a un destinatari que no coincideix. En un PACK amb més d'una inscripció, si apareixen destinataris diferents, es bloqueja per revisar la política comercial del receptor (sense elegir arbitràriament el primer). El PDF només s'adjunta quan `factura_documents` té `TIPUS='PDF'`, `ESTAT='READY'`; se'n verifica hash i confinament dins `SIF_DOCUMENT_ROOT`. Les plantilles no contenen codis de regal, credencials o tokens de PAY. `UC-012` i `UC-111` conserven el seu circuit separat, sense fallback SMTP genèric.

## Semàntica dels resultats i reintents

| Resultat | Persistència | Acció segura |
|---|---|---|
| `SIMULATED_READY` | Sense mutació | Revisar la plantilla abans d'habilitar SMTP |
| `WAIT_DOCUMENT` | Continua `PENDING`; amb mode real s'ajorna 5 min | Reexecutar després del document worker; sense correu anticipat |
| `SENT` | Intent `SENT` i outbox `SENT` | No reemetre ni tornar a cobrar; vol dir SMTP acceptat, no correu lliurat |
| `FAILED_PRE_SEND` | Intent i outbox `FAILED` | Corregir la causa; reencuar només amb identificació de l'operador |
| `AMBIGUOUS_REVIEW` | `SENDING` | Comprovar registre del servidor SMTP pel Message-ID; cap reintent automàtic |
| `ACCEPTED_UNRECORDED_REVIEW` | Pot seguir `SENDING` | SMTP ha acceptat però SIF no ha persistit resultat: conciliació humana |
| `LEGACY_GIFT_DELIVERY_OWNER` | Sense mutació | WEB continua essent l'únic sender de reserva/bescanvi |
| `UNSUPPORTED_TEMPLATE_REVIEW` | Sense mutació | Correu fora d'abast de la plantilla aprovada; no enviar |

Per a fallada inequívocament **anterior** a SMTP (`ERROR_CODE=PRE_SEND_CONFLICT`) i després de reparar la dada:

```bash
# Requereix SIF_NOTIFICATION_RETRY_ENABLED=1; a PROD, també SIF_NOTIFICATION_ALLOW_PRODUCTION=1.
php sif/scripts/run-payment-notifications.php \
  --requeue-pre-send=<UUID> --operator=<ID_OPERADOR> --reason=SOURCE_RECONCILED
```

`NotificationPreSendRetryService` bloqueja l'outbox i l'últim intent, audita operador/motiu a `ERROR_DETAIL`, i torna a `PENDING` **només** des de `FAILED` amb últim `PRE_SEND_CONFLICT`. Un timeout, `SENDING`, `SENT` o un error SMTP amb resultat dubtós no passen mai aquest guard. No hi ha reintents de CHARGE, factura ni Redsys.

## Evidències simulades (cap correu real)

`sif/tests/Integration/PrivatePaymentNotificationWorkerTest.php` utilitza un transport fake i una BD aïllada `sif_test*`: dos workers contra el mateix UUID; timeout; acceptació SMTP seguida de caiguda; PDF encara pendent; compra versus reserva REGAL; dry-run; recuperació explícita només pre-SMTP; propietari WEB sense cutover. Complementa `NotificationOutboxDeliveryServiceTest` existent.

**Pendent de verificar després d'integrar i desplegar:** PHP lint, execució MySQL d'aquestes proves en l'entorn TEST, paritat final amb els correus legacy (en particular bescanvi), disponibilitat i versió de PHPMailer en la ruta privada, connexió SMTP de proves amb servidor que capturi correus, DNS i identificador de missatge, conciliació amb el proveïdor en caigudes i prova E2E PAY→SIF→PDF→SMTP. Cap evidència d'aquest document implica que SMTP real estigui activat a PRE/PROD.
