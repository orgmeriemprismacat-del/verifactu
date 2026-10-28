# UC-090 · Execució N:M, recuperació, col·lector independent i reconciliació — 28/10/2026

**PR:** [#1295](https://github.com/orgmeriemprismacat-del/verifactu/pull/1295), branch `audit/uc090-late-discount-line-preview-20261024`. **Estat:** codi candidat publicat, NO certificat com a DESENVOLUPAMENT COMPLET per manca de regressions de les peces acabades de crear. Main no modificat ni deploy realitzat.

## Recorregut implementat en branca

WEB/PAY bloqueja pagaments pendents d'aprovació i guarda el preu original. El recorregut posterior UC090 valida concessió, F1s, pagaments confirmats, correccions de cada factura via UC074/UC005, i conserva les reserves immutables per pagador i `UUID_MOVEMENT`. El portal Moodle signat autentica cada pagador/representant i custodia la seva elecció amb prova privada.

La previsualització N:M llegeix **la mateixa font** sota FLOW locks, valida la signatura privada, els ACK fiscals complets i els lots confirmats i no consumits. Calcula `plan_hash` i parts `F1 → UUID_MOVEMENT → cèntims`. No reparteix l'import automàticament entre titulars ni inventa diners; una reducció només de deute no passa a liquidació.

### CREDIT_BALANCE

`LateDiscountFamilyCreditSettlementService` crea un crèdit amb el writer canònic UC029 `CreditBalanceService::createCreditInTransaction`, sense activació del FIFO genèric, i després `LateDiscountFamilyExactFundExitWriter` grava N `CREDIT_CREATE` i `CONSUMES` exactes (idempotents per F1) en la **mateixa transacció**. Verifica titular legal, import, fonts, certificat terminal immutable i outbox per pagador. `status` rellegeix el certificat amb el `REQUEST_ID` original, inclosa la recuperació amb sessió perduda. Cap crèdit s'assigna a l'alumne quan el pagador acreditat és un altre.

### REFUND

El retorn extern **ha d'haver sortit realment** abans d'arribar a PAY. Un col·lector bancari independent signa Ed25519 el pagador, import, hash del pla, compte/destinació provats i comprovant. El CLI privat i el nou endpoint `family-import-refund.php` amb HMAC independent només validen/custodien el document, sense clau privada del proveïdor a PAY, ni donar una ordre de transferència. `LateDiscountFamilyAttestedRefundSettlementService` rellegeix aquest atestat, registra el `payment_transaction` REFUND canònic UC028 amb N assignacions F1, consumeix exactament els lots previstos, comprova el temps bancari UTC/CET i grava terminal, auditoria i outbox en una sola transacció. Replays/status verifiquen també el REFUND registrat i les claims bancàries originals.

### Notificació i ACK incert

`LateDiscountFamilyNotificationContactService` custodia un correu verificat del pagador/representant amb prova privada i grant separat; no es dedueix del destinatari de factura. El worker DEV `LateDiscountFamilyNotificationWorker` reclama `SENDING` i confirma el COMMIT **abans d'SMTP**. Si el canal falla o el segon COMMIT és incert, no fa cap reintent automàtic. `LateDiscountFamilyNotificationReconciliationService` exigeix comprovant privat d'acceptació externa i revisió autoritzada, grava l'ACK de l'intent original i audita el resultat, **sense tornar a enviar**.

### Control de procedència creuat

La mateixa reserva immutable bloqueja el FIFO d'`EnrollmentFundMovementRepository` i el selector genèric de `RefundRegistrationMonetaryLineage`. El flag OFF en DEV no allibera una captura anterior; a producció, sense captures familiars possibles, conserva els circuits habituals. Els imports són decimals exactes i les mutacions d'identitat/propietari/confirmació revaliden abans d'executar.

## Integració amb main

Fusionat **main dins la branca**: `01d82312f395f4fb8f72ea6dc957c2f92b0bc4a6`. Els 49 commits de main aportaven 740 fitxers modificats exclusivament a main i només dos solapaments reals: `registre-decisions.md` i `EnrollmentFundMovementRepository.php`. Reconciliats de forma explícita, conservant l'hunk UC028 de procedència indirecta i el guard UC090 FIFO. El nou `RefundRegistrationMonetaryLineage.php` procedent de main conserva el seu codi més el guard UC090. Verificació posterior: **behind=0**. No s'ha fusionat la PR #1295 cap a main.

## SQL preparats, sense execució

- `2026_10_28_000111_uc090_family_credit_settlement.sql`: terminal immutable i outbox, rol separat de crèdit.
- `2026_10_28_000112_uc090_family_refund_attestation.sql`: atestat extern Ed25519 i rol de devolució.
- `2026_10_28_000113_uc090_family_notification_contact.sql`: comprovació privada del contacte SMTP.
- `2026_10_28_000114_uc090_family_notification_reconciliation.sql`: acceptació revisada d'un enviament incert.

Dependències: 000106–000110, fonts originals fiscal/rebuts, grants específics, credencials separades i entorns DEV. Els `CREATE IF NOT EXISTS` no substitueixen diagnòstics de taules preexistents: migració real a auditar en el xat específic. Cap DDL aplicat ni activació de flags/secrets.

## Qualificació i proves

Comprovació en aquesta sessió: presència a GitHub dels 14 fitxers PHP principals (14/14), verificació aproximada de delimitadors (14/14) i arbre Git/canvis preservats; **no s'ha executat `php -l`, els nous tests PHP signatura i recuperació, MySQL8 ni HTTP/SMTP/PSP**. Els tests de codi preexistents descriuen altres SHAs, no els d'aquest cap. No es pot afirmar CI PASS ni comportament real del nou codi; s'han de registrar resultats abans de canviar l'estat a DESENVOLUPAMENT COMPLET o integrar diners a main.

Regressions imprescindibles de codi: (a) pagador únic F1, (b) N factures/N fraccions, (c) PACK/GRUP dos titulars, (d) pagament inferior al nou preu: només baixa deute, (e) consentiment diferent o caducat, (f) dos cases sobre el mateix lot, (g) credit/refund duals/replays i ACK desconegut, (h) Ed25519 fals/adulterat, (i) notificació incerta sense reenviar, (j) concurrència i compatibilitat UC028/029, (k) import bancari HTTP HMAC separat de staff/campus.

**Queda fora d'aquesta verificació de codi** (issue #1403): dades reals MySQL8, DEV HTTP interhost/hosting, proveïdor bancari i SMTP real, AEAT, FTP i proves completes end-to-end. La falta d'aquestes validacions d'entorn no és, per si sola, falta de codi; la manca de test dels nous serveis sí impedeix certificar-los sense inventar evidència.

**No merge a main, no FTP, DDL, flags, bank, crèdits ni correus.**
