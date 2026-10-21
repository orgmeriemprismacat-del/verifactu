# UC-058 — Enduriment de lliurament CURS: opt-in, retorn SMTP false i UUID

**Data:** 20/10/2026. **Propietari:** [PR #969](https://github.com/orgmeriemprismacat-del/verifactu/pull/969), sense crear una branca de worker paral·lela. **Main inicial contrastat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Els canvis nous encara són a candidata, no estan integrats ni desplegats.

## Troballes de codi

1. **Resultat SMTP no concloent:** el worker CURS precedent enviava `PHPMailer::send()` després d'un `claim` positiu i, si la crida retornava `false`, cridava `NotificationOutboxDeliveryService::complete(..., false, 'SMTP_SEND_FAILED')`. Un retorn posterior a haver intentat SMTP no prova que el proveïdor hagi rebutjat el missatge *abans* de l'acceptació. A diferència de l'excepció/timeout, la branca antiga convertia un resultat potencialment ambigu en un `FAILED` aparentment definitiu.
2. **Autorització del transport inconsistent entre consumidors:** `sif/scripts/run-payment-notifications.php`, ja a main, exigeix `SIF_NOTIFICATION_SMTP_ENABLED=1` i a PRE/PROD `SIF_NOTIFICATION_ALLOW_PRODUCTION=1` abans del transport real. `process-course-notification-outbox.php` tenia guard d'entorn i bústia QA, però no exigia aquests opt-in operatius, i podia reclamar/enviar un PENDING només per haver-se invocat el CLI en un entorn admès.
3. **Validació laxa de UUID CLI:** l'argument `[a-f0-9-]{36}` admetia cadenes de 36 caràcters amb guions en posicions arbitràries. La identitat de notificació ha de tenir exactament l'estructura UUID 8-4-4-4-12.

## Correcció selectiva implementada a #969

- **PENDING sense `--dry-run`**: abans d'obrir WEB, carregar PHPMailer o executar `claim`, comprovar `SIF_NOTIFICATION_SMTP_ENABLED=1`. A `preproduction` o `production` requerir addicionalment `SIF_NOTIFICATION_ALLOW_PRODUCTION=1`. Només es *llegeixen* aquests flags; no se n'activa cap. `development` exigeix encara `SIF_DEV_SMTP_TEST_RECIPIENT`; `test`/local/desconegut continuen exclosos de SMTP. Aquest guard **reutilitza** el criteri tècnic existent al worker suplementari; no aprova cap nou destí/activació.
- **SENT/SENDING/FAILED/CANCELLED i `--dry-run`**: continuen informatius, sense flag SMTP, WEB/PHPMailer per a terminals, `claim`, intents ni enviament. Dry-run només acredita plantilla i destinatari, no SMTP/hosting/factura/PDF.
- **Després de l'intent SMTP**: tant `send()` amb excepció com `send() === false` tornen `status=SENDING`, `reason=SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW`, `exit_code=2`; sense `complete(FAILED)`, sense reintent automàtic. Qualsevol fallada del lot després de `claim` provoca `BATCH_STOPPED`. Una relectura pre-SMTP definitivament discrepant segueix el contracte existent `FAILED/PRE_SEND_CONFLICT`, que sí que es pot acreditar sense haver enviat.
- **UUID**: regex CLI canònica. No canvia el format JSON del resultat nominal, la clau idempotent, el saldo històric, els imports, les factures ni la política de cancel·lació.

## Traçabilitat de codi i proves

| Fitxer | Estat en aquesta PR |
| --- | --- |
| `sif/scripts/process-course-notification-outbox.php` | Adaptat: autorització SMTP, UUID, fals negatiu posthandoff |
| `sif/tests/Contract/uc058-course-preclaim-pure.php` | Adaptat: marcadors d'ordre, dues autoritzacions i branca false sense `complete()` |
| `sif/tests/run-uc058-worker-preflight-pure.php` | Adaptat: PHP/PHPMailer/PDO sintètics sense socket amb proves de flags, UUID i false |
| `sif/scripts/README.md` i `documentacio/04-casos-us/UC-058/README.md` | Regla, límits, vigència i revalidació |
| `00-control/01-governanca/registre-decisions.md` | Preserva les decisions aprovades de lot/rebut del 16/10, a reconciliar additivament amb main nou |

**Revisió estàtica realitzada:** comprovació estructural de les branques, ordre opt-in → WEB → PHPMailer → claim → relectura SIF/WEB → SMTP, garantia que false retorna SENDING sense `complete`, test sintètic sense transport, i presència dels tests de regressió. Les comprovacions textuals **no són execució PHP**.

**NO EXECUTAT expressament:** lint PHP, runners PHP/Node natius, MySQL/locks, dues instàncies simultànies, SMTP fake en PHP, SMTP real, QA DEV, PDF/QR, Redsys, AEAT, E2E, hosting/FTP. Cal executar les proves pures en checkout aïllat quan s'aixequi l'ajornament, després separar MySQL i els gates de DEV/PRE.

## Dependències i condicions de tancament

- [#1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020) és l'inspector genèric read-only, diferent del consumidor CURS; `SENT` només indica acceptació del canal.
- [Issue #1165](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165): dues rutes de l'inspector absents del manifest PAY propietat de fronts de release; no crear una versió competidora.
- #903 rebut manual sense DS_ORDER, #976 GRUP i #902 ja integrada PACK/REGAL continuen amb els seus límits. El callback/productor CURS i `NotificationOutboxDeliveryService` canònics no es dupliquen.
- `original/` i `codi-drive/` queden immutables; no restaurar `MailSMTPComvive` amb `send()` al constructor, credencials ni escriptures fiscals antigues.

**Estat:** enduriment de codi CURS **IMPLEMENTAT EN BRANCA**, no provat PHP, no verificat ni desplegat. Sense merge, DDL, flags, SMTP, FTP o canvi d'entorn. UC-058 global no es dona per tancada.
