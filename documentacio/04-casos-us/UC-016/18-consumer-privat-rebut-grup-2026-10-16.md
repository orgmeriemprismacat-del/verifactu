# UC-016 — Rebut GRUP al consumer SMTP privat d'UC-019

> **ESTAT VIGENT 17/10/2026 · SUPERADA PER** [UC-016/20, reauditoria del consumer de main](20-reauditoria-consumer-grup-main-2026-10-17.md). Les PR #902, #1002 i #1041 **ja estan fusionades a main**; el mailer GRUP ja és canònic. La PR #1017 ha deixat de proposar un compositor o allowlist alternatius: conserva el compositor/worker/CLI/manifests de main i només afegeix `GroupReceiptMailPolicy::assertCommittedAllocations()` (guard del ledger persistit). Proves exactes noves: **32 PASS / 0 FAIL** PHP local, runner i blòbs versionats. Els paràgrafs històrics d'aquesta fitxa sobre #902 pendent, política `prepare()`, 16/18 PASS o un segon compositor estan **SUPERATS**, però es preserven per traçabilitat. Proves MySQL/SMTP/E2E no executades; no merge ni deploy.

> **TANCAMENT DE LA REGRESSIÓ DE RELECTURA 17/10/2026 (estat més recent):** la primera relectura de `payment_allocation` assumia erròniament una fila física per factura. Aquesta restricció està **SUPERADA PER** la versió del servei `GroupReceiptMailPolicy.php` blob `e5bc248335940bdd3617da5f8ff265e9e6c40931` (PR #1017). Ara agrupa **totes** les files del ledger per `UUID_FACTURA`, suma `IMPORT_ASSIGNAT` en cèntims enters i exigeix correspondència exacta de la cobertura fiscal congelada, amb `TIPUS_ASSIGNACIO=INVOICE_PAYMENT`. Admet 101 files físiques repartides entre dues factures, sense límit numèric fictici, i bloqueja discordances, imports invàlids, duplicació econòmica i factures alienes **abans** de preparar un enviament SMTP. Prova PHP 8.4.24 sobre **blobs Git idèntics**, amb PDO simulat: **18 PASS / 0 FAIL**, inclosos dos nous positius per fraccions i 101 files i onze negatius. `php -l` del servei i de la prova aïllada: PASS. Les vuit negatives i dos positius també estan incorporats al runner complet de GitHub, però **aquest runner complet encara NO EXECUTAT després de l'adaptació**. [Evidència nova datada](../../05-proves-i-evidencies/uc016-group-mail-2026-10-17-split-allocations.json). La prova de 16/16 del bloc històric següent queda **SUPERADA PER** aquest canvi concret; no esborrem les evidències històriques. MySQL real, SMTP, CI, navegador i E2E: NO EXECUTAT.
>

> **REVALIDACIÓ 17/10/2026 (estat vigent, SUPERADA PARCIALMENT l'avaluació del 16/10):** `main@89859625f94629c56d83649cf7c62358a962f22d` incorpora **#902 fusionada** (consumer SMTP privat) i el productor de GRUP (blob `92b5fcba07c3cc31504974c9b790be784a1593de`). La [PR #1017](https://github.com/orgmeriemprismacat-del/verifactu/pull/1017) s'ha reorientat a **base `main`**, sense fer merge. La indicació històrica més avall «#902 pendent» / «apilada» és **SUPERADA PER** aquesta revalidació.
>
> **Reforç executable 17/10:** `GroupReceiptMailPolicy` rellegeix ara `payment_allocation` per `UUID_PAYMENT` després de confirmar `payment_transaction` i compara **N files, UUID de factura, `IMPORT_ASSIGNAT` exacte i `TIPUS_ASSIGNACIO=INVOICE_PAYMENT`** amb l'outbox immutable; qualsevol discrepància bloqueja l'SMTP i deixa revisió/pretransport, sense crear cap cobrament. Test pur local sobre el **blob Git exacte `de8d22ea68e1d42d0bb3ade552a4fa01bb004ec9`** + `DecimalAmount@1cc97a4`: **16 PASS / 0 FAIL**, lint PASS, PDO simulat, cap SMTP. Les vuit regressions negatives corresponents han quedat afegides al runner complet, **encara no reexecutat** després del canvi.
>
> **Manifest/dependència de release:** el manifest de #1017 s'ha retornat **byte-idèntic al de main** (blob `7f9f0398a4045798707152f1b5e1088b0a841efe`) per evitar competir amb la PR propietària [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976). Cal afegir-hi `src/Service/GroupReceiptMailPolicy.php` en la reconciliació del manifest propietari; això **no és un fitxer encara desplegable a PAY**. No es modifica cap flag/BD/migració. [Evidència datada i separació de proves](../../05-proves-i-evidencies/uc016-grup-mail-2026-10-17-relectura-ledger.json).
>

**Data:** 16/10/2026. **Base dependent:** PR #902, `7bd5c3344b1dd2eb8cb10776cbb77b44ed3b34e1`. **Revalidació posterior:** `main@d86dbe48e24dc3156296b071f99cc0354ad4f418` ja conté `GroupPaymentNotificationService.php` (blob `92b5fcba07c3cc31504974c9b790be784a1593de`) i la crida del worker GRUP (`RedsysGroupInvoiceService.php` blob `fd2223195e262d8f11fa9898c3cd211775a0a0df`). La PR #976 continua oberta amb enduriments addicionals al productor/moneda (`56b71c993914d16af7b48ed0678032002477866c` a la branca revisada); **no** s'han de comptar aquests enduriments com a integrats. **Retorn navegador:** PR #1002, independent.

## Decisions vigents i propietat

Es mantenen DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01..06, DEC-INT-PACK-GRUP-2026-10-12-01 i DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01, segons el registre canònic de `00-control/01-governanca/`. La factura única per IDPAG és **SUPERADA PER** DEC-INT-PACK-GRUP-2026-10-12-01. El responsable del grup no és necessàriament el receptor fiscal, ni el pagador bancari ni el titular verificat dels fons. No es crea cap decisió fiscal nova.

La PR #902 és **propietària** del consumer privat existent (`NotificationMailComposer`, `PrivatePaymentNotificationWorker`, `run-payment-notifications.php`, transport PHPMailer i reintents). Aquesta candidata no és un worker competidor: és una PR **apilada damunt #902**, no damunt main. Coordinar la seva integració després de #902; mai aplicar-ne el patch a main sense les dependències.

## Recorregut i recuperació

1. El productor **ja cablejat a main** crea l'outbox `GROUP_RECEIPT_CONFIRMED/v1` dins la transacció d'un CHARGE real, amb destinatari `RESPONSABLE_GRUP`, `UUID_FACTURA=null`, `UUID_PAYMENT`, correlació `REDSYS|DS_ORDER`, `confirmation_scope=RECEIPT_ONLY`, `invoice_allocations` i hash del correu original de `respGrups`. La PR #976 conserva un reforç del parser fiscal i proves que continuen en branca.
2. El **mateix** `PrivatePaymentNotificationWorker` de #902 incorpora només el codi GRUP a `APPROVED_CODES`. No toca COURSE ni els mailers WEB, ni fa efectes fiscals, ni obre un altre circuit SMTP.
3. `NotificationMailComposer` delega la plantilla GRUP en el nou `GroupReceiptMailPolicy`, que exigeix exactament tipus d'outbox, versió (comprovada pel compositor), identitat d'ordre i CHARGE, import canònic en cèntims, suma positiva de N assignacions i origen GRUP.
4. El consumidor consulta `payment_transaction` del SIF: el pagament original ha de ser `CHARGE / CONFIRMED` i conservar `UUID_PAYMENT`, `DS_ORDER`, `IDPAG` i import exactament coincidents. Un REFUND, PENDING o payload manipulat no autoritza l'email.
5. L'adreça es resol de nou des de `respGrups.CORREU` per IDPAG i s'exigeix una única fila; ha de coincidir amb `RECIPIENT_HASH` en SHA-256. No s'infereix de l'alumne, del pagador PAY o de cap document fiscal.
6. Les ID d'inscripció congelades han de ser vàlides, no buides ni duplicades. **No** es revalida que les matrícules encara siguin avui al mateix grup: una baixa o canvi acadèmic posterior al CHARGE no anul·la un rebut històric; el scope es va verificar abans del commit per #976.
7. El contingut diu explícitament que es tracta **només d'aquest rebut**, no de la liquidació de tot el grup. Sense `UUID_FACTURA` ni `invoiceIds`, no mostra números de factura ni adjunta PDF a un responsable que no estigui fiscalment autoritzat. Els documents segueixen les autoritzacions d'UC-007/SIF.
8. Es conserven el dry-run per defecte, flags d'enviament real, SECRET SMTP privat, fencing d'enviament, relectura del destinatari abans de SMTP, errors pretransport recuperables manualment i estat ambigu `SENDING` sense reenvio automàtic de #902. Mai no es repeteix un CHARGE per recuperar un correu.

## Fitxers i procedència

| Fitxer | Classificació |
| --- | --- |
| `sif/src/Service/GroupReceiptMailPolicy.php` | Nou en aquesta branca dependent, validació i composició GRUP |
| `sif/src/Service/NotificationMailComposer.php` | Adaptat **sobre #902**, sense segon composer |
| `sif/src/Service/PrivatePaymentNotificationWorker.php` | Adaptat **sobre #902**, afegit un codi aprovat |
| `sif/scripts/run-payment-notifications.php` | Adaptat **sobre #902**, conserva un sol CLI |
| `sif/config/pay-domain-deployment.json` | Adaptat **sobre #902**, incorpora una vegada el nou executable |
| `sif/tests/run-uc016-group-receipt-consumer-no-db.php` | Runner nou amb PDO simulat sense connexió |
| `.github/workflows/uc016-group-mail-no-db.yml` | Lint i runner PHP 8.4, cap BD/SMTP |
| `GroupPaymentNotificationService.php` i cobrament de GRUP | Productor ja present a main; enduriments #976 pendents i no modificats |
| `web`, retorn GRUP, enllaços i formulari | Reservats a #1002; no modificats |

No s'ha modificat `original/` ni `codi-drive/`. No s'han restaurat callbacks o enviadors legacy.

## Proves i pendents

- **PASS local:** PHP CLI 8.4.24, sintaxi dels dos PHP propis, **36 PASS / 0 FAIL** amb PDO simulat i parser monetari equivalent al de main. Inclou saldo i CHARGE, fiscalitat privada, destinataris, imports, dades incoherents i baixa posterior. La font publicada del runner està preparada; aquest PASS local no s'ha confós amb execució CI remota de cada blob.
- **Revisió estàtica PASS:** composició a partir d'un sol worker i constructor; manifest només una entrada; GRUP no crea annexos fiscals ni un segon SMTP.
- **NO EXECUTAT:** CI amb passos acreditats, MySQL real, dues connexions/workers, SMTP fake amb BD real, proveïdor SMTP, PDF/QR, AEAT, navegador, Redsys sandbox, entorns i E2E.
- **Pendents de dependència:** #902 encara no integrada; la base d'outbox GRUP sí és a main però els enduriments de #976 no estan integrats; #1002 retorn GRUP en branca; #856 no implementa N F1/1 CHARGE multireceptor. Preu/descompte congelat per participant i proves 80+120, 50+40, rebut mixt 30+20, replay, postcommit i correu real no acreditats.
- Les proves d'entorn expressament ajornades segueixen ajornades. La migració històrica del 13/10 ja estava poblada; no confondre-la amb el writer de noves dades.

**Estats:** documentat i implementat en **PR dependent**, proves locals pures PASS, no integrat, no desplegat. UC-016 **NO TANCADA / NO-GO PRE/PROD**. Cap merge, FTP, DDL, migració, flag, credencial ni enviament SMTP real.
