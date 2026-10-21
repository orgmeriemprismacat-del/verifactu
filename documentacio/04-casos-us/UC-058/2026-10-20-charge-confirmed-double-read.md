# UC-058 — Prova de cobrament SIF confirmat abans del correu CURS

**Data:** 20/10/2026. **Propietari exclusiu:** [PR #969](https://github.com/orgmeriemprismacat-del/verifactu/pull/969), sobre `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Codi en **branca**, no integrat a `main` ni desplegat. Dossiers [guard SMTP](2026-10-20-guard-smtp-false-optin.md) i [reconciliació selectiva](2026-10-20-reconciliacio-main0e2d-curs.md).

## Defecte concret i justificació

Abans d'aquesta correcció, `process-course-notification-outbox.php` verificava la fila persistent de `notification_outbox`, el destinatari i la plantilla, però **no rellegia el registre econòmic de `payment_transaction`** abans de lliurar un `COURSE_PAYMENT_CONFIRMED`. Una fila d'outbox vàlida en aparença podia quedar desacoblada del cobrament SIF real. El worker suplementari integrat a `main` ja comprova `CHARGE/CONFIRMED/DS_ORDER` abans de notificar PACK/REGAL/GRUP: s'adopta la mateixa frontera per CURS, **sense crear un consumidor duplicat ni una regla fiscal nova**.

La garantia nova és deliberadament **read-only**, no dispara `issueInvoice`, `registerPayment`, `claim` bancari, cap migració, ni nova assignació fiscal.

## Regla i recorregut implementat

`assertConfirmedCourseReceipt(PDO $sifDb, array $row, array $payload)` es crida:
1. **Preclaim:** només en la via de lliurament real d'un `PENDING`, després de validar versió, entorn, autorització SMTP, destinatari WEB i sortida del `--dry-run`; abans de PHPMailer i del primer `claim`.
2. **Postclaim:** dins de la segona revisió optimista, després de rellegir el missatge `SENDING` i el destinatari WEB i **abans** de `PHPMailer::send()`.

Llegeix `payment_transaction` amb una consulta preparada filtrada per `UUID_PAYMENT` i exigeix:
- `TIPUS_MOVIMENT=CHARGE`, `ESTAT=CONFIRMED`, `METODE=REDSYS`;
- `DS_ORDER` de cobrament igual a l'ordre congelada, `IDPAG` igual a la matrícula, `UUID_PAYMENT` canònic;
- import `IMPORT` igual a `payload.payment_amount` en **cèntims enters exactes**, sense cap conversió a `float`;
- `CORRELATION_ID=REDSYS|DS_ORDER` i `IDEMPOTENCY_KEY=NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:DS_ORDER` inalterades.

En cas d'absència, corrupció o import discordant **abans** de `claim`, es comunica `PRECLAIM_FAILED` i `PENDING/NEXT_ATTEMPT_AT` continuen intactes; la política aprovada de lot de fins a 20 notícies informa i continua. Si el CHARGE deixa de coincidir **després** de `claim`, i abans d'invocar SMTP, l'intent reclamat es completa de forma conservadora com `FAILED/PRE_SEND_CONFLICT`, sense SMTP, i s'atura el lot. Un timeout, excepció o retorn `false` **després del primer handoff SMTP** continua `SENDING` ambigu sense segona tramesa automàtica.

**Límit preservat:** no existeix transacció distribuïda SIF–WEB–SMTP; les lectures postclaim redueixen la finestra però no la fan atòmica. `--dry-run` segueix acreditant només `TEMPLATE_AND_RECIPIENT_ONLY`, **no** consulta `payment_transaction`, no necessita credencials SMTP ni crea intents.

## Fitxers, proves escrites i procedència

- `sif/scripts/process-course-notification-outbox.php`: servei privat i dues validacions SIF de cobrament confirmat; sense mutacions fiscals.
- `sif/tests/run-uc058-worker-preflight-pure.php`: PDO sintètic ara distingeix SELECT d'outbox i de CHARGE; casos de CHARGE absent, estat pendent, ordre discordant, import discordant, deriva postclaim, dry-run que no consulta cobrament i camí estable amb **quatre SELECT SIF** abans d'SMTP. PHPMailer és una sentinella sintètica, mai socket real.
- `sif/tests/Contract/uc058-course-preclaim-pure.php`: exigeix dues invocacions de la validació, ordre preclaim/postclaim/SMTP, SQL només SELECT i comparació de CHARGE/importe/identitat.
- `documentacio/04-casos-us/UC-058/README.md` i `sif/scripts/README.md`: contracte de transport, límits, errors i estat.

**Revisió estructural:** codi/dossier/contracte dels blobs remots i ordre de les invocacions verificables. **NO EXECUTAT expressament:** PHP lint, test PDO/PHPMailer natiu, MySQL8, concurrència real, SMTP, Redsys, AEAT, PDF/QR, hosting o E2E. Aquest document **no acredita una suite verda**: cal executar les proves amb dades sintètiques/entorns aïllats quan s'aixequi l'ajornament.

## Dependències i separació de responsabilitats

- [#1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020): inspector genèric només lectura, no worker SMTP; manifest PAY bloquejat a [#1165](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165).
- #903: rebut manual `MANUAL_COURSE_RECEIPT` independent i sense `DS_ORDER`, no s'ha afegit cap ordre fictícia.
- #976: GRUP en un altre front; #902 PACK/REGAL ja a `main`. No es toquen propietats alienes.
- `original/` i `codi-drive/` continuen immutables. Cap secret, flag activat, DDL, FTP, merge ni deploy.

**Estat:** codi CURS reforçat dins #969; verificacions runtime i operatives pendents. **UC-058 global encara NO-GO** de lliurament.
