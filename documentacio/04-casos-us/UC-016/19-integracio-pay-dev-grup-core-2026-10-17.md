# UC-016 · Consolidació PAY-DEV / WEB-DEV GRUP i rebut privat · 17/10/2026

## Origen i límit

Continuació autoritzada expressament de la preparació d'entorns i la integració de codi. Base de la candidata: `main@89859625f94629c56d83649cf7c62358a962f22d` (consumer #902 ja fusionat). Font de deltes acotats: [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), HEAD fixat `a3043d6e317cfdce9bbfa049ed4d7c895b6462f9`. No fusionar tot #976: també conté UC-112, USOC, migració de retirada i altres fronts concurrents.

No es reemplacen `RedsysGroupInvoiceService` ni els productors de rebut ja incorporats a `main`; el seu blob s'havia comprovat idèntic a #976. Segons AGENTS, només promoure fitxers de codi canònic `sif/` i `web/`, mai `original/` o `codi-drive/`.

## Codi implementat a la candidata

- SIF `LegacyGroupSnapshotRepository`: import canònic prevalidat **abans** del primer SELECT, sense `float` ni arrodoniment.
- SIF `LegacyGroupInvoicePayloadBuilder`: totals exactes en cèntims amb `DecimalAmount`, sumes i límits comprovats.
- SIF `GroupPaymentNotificationService`: UUIDs i imports de rebut fiscal controlats, límit de suma i cap fals cobrament final.
- WEB `SifRedsysGroupIntentClient`: configuració cURL verificada, imports/saldos/deute de la intenció coherents abans de redirigir a Redsys.
- SIF `SharedDeclaredPayerIdentityPolicy` (**nou**), `SharedAtomicIntentConfirmationGate` i `SharedReceiptCheckoutPayerResolver`: exactament un classificador PERSON/ENTITY de pagador declarat **abans del banc i al settlement**, sense reescriure evidència congelada.
- CLI `process-redsys-callback-queue.php`: config, autoload i error runtime dins un `try/catch` amb error constant sanejat, sense imprimir credencials.
- Consumidor suplementari SMTP: `GROUP_RECEIPT_CONFIRMED` s'incorpora a `PrivatePaymentNotificationWorker` (no a CURS). `NotificationMailComposer` exigeix responsable únic per `respGrups.IDPAG`, hash del destinatari congelat, `RECEIPT_ONLY`, inscripcions immutables i suma exacta de les assignacions amb `payment_transaction` `CHARGE/CONFIRMED` coherent. **No adjunta PDF ni comunica números de factura individuals al responsable**, que no obté automàticament autorització fiscal per les altres inscripcions. El missatge confirma només el cobrament.
- `run-uc019-supplemental-pure.php` conserva l'exclusió de CURS i adapta explícitament els templates autoritzats.

## Manifest i proves

- `sif/config/pay-domain-deployment.json`: 869 → **888** entrades SIF a la candidata, afegint 19 fonts que ja existeixen a `main` o són d'aquest lot (inclosa la política de pagador), sense eliminar les entrades del consumer #902 ni el classificador #994, diagnostics #919 i bridges #838. Les migracions SQL es declaren com a **fitxers de release, no s'executen**.
- Runners i proves portades de #976: precisió del payload, prevalidació de snapshot amb PDO sintètic, cURL doble WEB, pagador PACK/GRUP, rebut grup i CLI errors UC052.
- `run-uc016-group-private-notification-no-db.php` (**nou**): PDO sintètic, èxit sense adjunts, destí/recipient immutable, comprovacions negatives de pagament, import, abast i destinatari, sense SMTP/HTTP/MySQL.
- `run-pay-dev-grup-core-release-contract.php` (**nou**): contracte read-only de fitxers de release, consumidor GRUP i flag SMTP OFF.
- Workflow `.github/workflows/pay-dev-grup-core-no-db.yml`: PHP lint, runners purs, contractes UC003/052/GRUP; cap connexió real ni enviament.
- **No atribuir PASS de PHP** fins que el workflow tingui passos executats o un checkout local s'hagi provat. Les verificacions estàtiques no acrediten CI, build complet ni E2E.

## Límits conscients i següents passos

1. #976 es manté oberta per altres deltes (UC112, USOC, reús/caducitat, etc.); cap restauració massiva de la branca antiga.
2. `SIF_NOTIFICATION_SMTP_ENABLED` resta OFF per defecte. Un `--send-real` requereix habilitació d'entorn; a PRE/PROD s'exigeix també `SIF_NOTIFICATION_ALLOW_PRODUCTION=1`. Cap SMTP ni missatge real d'aquest lot.
3. El paquet WEB/PAY complet exigeix `node sif/scripts/build-pay-dev-overlay.cjs <sortida> --require-complete` i verificació de tots els paths/fonts/sha, no només aquest subconjunt.
4. `sif_dev` existeix; **no** executar bootstrap destructiu ni reintroduir migracions existents. Validar ledger read-only abans del runner. Cap FTP, phpMyAdmin, flag, cron, certificat, AEAT ni Redsys sandbox modificat.
5. La lectura de l'email del responsable a SMTP és read-only; si canvia després de congelar el hash, l'outbox queda en revisió, no s'inventa ni envia a un altre receptor.
6. Falta evidència de MySQL 8 en entorn aïllat, doble worker/conciliació, retorna CURS/GRUP, Redsys E2E, custòdia PDF/QR i preflight de PAY-DEV/WEB-DEV per declarar el lliurable operatiu.

**Estat funcional d'aquest lot:** implementació de codi preparat per integrar a `main`; tests de xarxa, BD i servidor no executats. **NO-GO d'activació**.
