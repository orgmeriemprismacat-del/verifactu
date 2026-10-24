# UC-002/UC-023 — Handoff de revisió bancària humana, sense registrar cobrament

**24/10/2026** · implementació staged de la interacció entre el formulari `Passar pagaments`, la matrícula WEB, l'operació SIF observada i el servei d'auditoria `ManualBankHumanReviewActionGateway`.

## Què s'ha implementat

1. `uc023HumanBankReview.php`: **HTTP 503 incondicional abans dels includes**. El futur POST és només `RECORD_BANK_REVIEW`. Revalida sessió, rol d'edició i CSRF/origen; rebutja qualsevol `uuid_operation`, `idpag`, `command_id`, actor o «MAC bancària» aportats pel navegador. Llegeix `IDPAG` original a WEB i obté la lectura SIF HMAC única mitjançant `resolveUc023EnrollmentScope`.
2. `PassarPagamentsUc023FormPolicy::normalize` existent comprova import decimal, data, origen TPV/BBVA/Caixa, referència, confirmació humana i mode de facturació, sense autoritzar fiscalitat. El cas TPV deriva a UC-025, no s'envia a registre bancari.
3. `Uc023BankReviewSessionJournal`: genera UUIDv4 **només al servidor** per actor/operació/matrícula/IDPAG/import/banc/referència/data. Desa `DISPATCH_UNCONFIRMED` abans del primer dispatch SIF HMAC, i bloqueja un segon intent amb la mateixa identitat, encara que s'hagi perdut l'ACK. SIF manté el ledger durable/review key i el control original a `ManualBankHumanReviewRepository`; la sessió no el substitueix.
4. Handoff a `PassarPagamentsUc023ConsumerAdapter` ja existent, que signa amb `SifUc023HumanBankReviewClient`, revalida al SIF l'operació `CURS_PAYMENT` sota transacció i registra **només la declaració humana** i la seva auditoria. No produeix `CHARGE`, F1, PDF ni confirmació fiscal.
5. `uc023-human-bank-review.js`: acció diferent de «Registrar cobrament», habilitada només després d'un context SIF observat, confirmació dels valors i transferència (TPV no és comprovació bancària manual). Només permet un POST per instància i exigeix un `uuid_review` de l'ACK; timeout, 503 o resposta contraditòria mantenen `REVIEW_UNCONFIRMED`, sense retry automàtic.
6. La resposta final, si s'autoritza futurament, declararà `bank_provider_signed=false`, `fiscal_receiver_confirmed=false` i `economic_mutation_performed=false`. Una verificació de Secretaria no és un certificat bancari ni una factura.

## Proves i barreres

S'han versionat `uc023-bank-review-session-journal-pure.php`, `uc023-human-bank-review-composition-no-db.php` i `uc023-human-bank-review-no-browser.test.cjs`. **NO EXECUTATS en aquest tall**, per l'ajornament de validació conjunta #1239. La prova SIF/MySQL8 ha de confirmar col·lisions entre referències de comptes, replay de `REVIEW_KEY`, dues sessions, bloqueigs, ACK perdut i coherència amb la primera F1. El modal i els GET econòmics antics romanen a 503/410; les dues API de revisió/lectura, també 503. No flags ON, DDL aplicada, SMTP, FTP ni cobrament real.

## Punt funcional encara no resolt

**Queda integrar la confirmació fiscal autoritativa del receptor** al SIF (original, entitat guardada o dades alternatives), amb fingerprint i relectura sota locks, abans de l'emissor `ManualFirstFractionApprovedSettlement` i/o l'assignació sobre F1 existent. El `SAVE_SEND` de notes d'UC-002 és un correu d'acord separat d'UC-058, pendent #1237. No marcar conjunt UC-002/023/047/058 implementat completament ni acceptat en aquest estat.
