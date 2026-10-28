# UC090 — Desenvolupament de codi complet, integració condicionada — 28/10/2026

**Decisió:** `EXEC-UC090-DESENV-COMPLET-INTEGRACIO-2026-10-28-01`; acord funcional vigent `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`. **Codi complet en candidata PR #1295, SHA 10f9807c5f8ee43752831107ae8d67367eb4ba61.** La qualificació d'integració a main només es pot donar després de verificar el merge; no és equivalent a prova d'entorn.

## Flux funcional implementat

**Web/pagament previ:** el descompte es valida abans d'emetre l'enllaç de cobrament; no es reescriu el DS_ORDER ni una F1 consolidada. **Excepció UC090 postpagament:** Secretaria obre sol·licitud, prova documental privada, preu original complet i concessió. Contracte CURS/PACK/GRUP amb F1 múltiples i fraccions; cap pagament confós amb el preu global. La reducció és humana per línia fiscal via UC074 i execució de la rectificativa immutable amb UC005 per cada F1. Si només baixa el deute pendent, no es crea saldo ni REFUND.

**Titulars:** verificació externa bancària/comptable del cobrament, reserva atòmica per `UUID_MOVEMENT`, exclusió permanent del FIFO, imputació revisada N:M, identitat/representació del pagador legitimada via Moodle HMAC i mandat de Secretaria separat. Cap consentiment inferit d'un rol o d'un correu.

**Tria individual i efecte:** consentiment privat immutable REFUND o CREDIT_BALANCE, sense opció per defecte. El servei de previsualització assegura el preu, tots els ACK UC005 i els lots no consumits. La ruta de CREDIT usa el writer canònic UC029 i N sortides exactes `CREDIT_CREATE`; la ruta REFUND només registra una devolució externa ja acreditada, amb importador/custòdia Ed25519 i HMAC independents, via UC028 `PaymentService`, N `REFUND_EXIT` i les mateixes fonts exactes. Un sol COMMIT inclou el ledger, certificat immutable terminal, outbox i auditoria.

**Recuperació:** replay del repartiment congelat no revalora fons ja gastats; confirmació de saldo/devolució amb `REQUEST_ID` original verifica certificat/efecte, no emet diners nous. El worker SMTP fa claim i COMMIT abans d'enviar; si hi ha dubte d'ACK extern no reenvia automàticament, sinó prova privada i conciliació manual. El receptor és contacte verificat del pagador i a DEV el transport està subjecte a redirecció QA.

## Dues correccions de tancament

1. `LateDiscountFamilyPayerAllocationJournal::capture` detecta el pla congelat abans del recàlcul, valida l'assignació exacta amb `LateDiscountFamilyPayerCapturedReplay` i preserva les reserves. És essencial quan pagador A ja ha liquidat i B només vol consultar o repetir la captura. Commit `3d716d583175907872c91c04bbef5c66d8854c07`.
2. `LateDiscountFamilyExactFundExitWriter::verify` revisa la procedència a les dues direccions; un lot reservat no pot tenir un altre consumidor mentre el certificat terminal continuï afirmant que és únic. Commit `aa8b62576c512fa421f8d1b5e4134f1c2a58692b`; test escrit en `10f9807c5f8ee43752831107ae8d67367eb4ba61`.

## Evidència de desenvolupament

**168 PASS / 0 FAIL PHP 8.4.24**, 9 runners nadius contra fonts recuperades de la PR i seus SHA GitHub; inclou 28 regressions de writer N:F1, 20 del replay, 21 de signatures bancàries i 18 d'importador. `php -l` dels quatre fitxers font/test nous PASS. **12/12 contractes de wiring** comprovats sobre SHA de GitHub. [Evidència detallada](../../05-proves-i-evidencies/UC-090/2026-10-28-tancament-codi-natiu.md). La CI remota `failure` sense passos/logs recuperables no és PASS ni identifica defecte PHP concret.

La integració de `main@ab65afea8a6fbf55f2415f5cb43deccd30980f7a` a la candidata ja consta en el commit `01d82312f395f4fb8f72ea6dc957c2f92b0bc4a6`, `behind=0` al tall de codi. Les fonts compartides UC028/029, `EnrollmentFundMovementRepository` i `RefundRegistrationMonetaryLineage` s'han preservat; el guard UC090 no substitueix els escriptors canònics.

## QA i activació, independents

`#1403` conserva MySQL8/migracions reals, concurrència física, endpoints HMAC a PAY-DEV, flux total WEB→SIF, contactes SMTP, banc/PSP extern, tests HTTP, AEAT, desplegament i certificació en entorn. Són tasques **pendents d'executar**, no peces de codi necessàriament absents. **PENDENT VALIDACIÓ FISCAL** per casuística especial. Els SQL 000106–000114 són additius **preparats, no aplicats**. Flags/credencials OFF. Cap transferència, correu, factura o remissió real. Fusió autoritzada només del codi si es verifica base i cap de PR.
