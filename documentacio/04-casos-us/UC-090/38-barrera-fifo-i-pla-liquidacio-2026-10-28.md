# UC-090 · Barrera FIFO persistent i pla monetari certificat, 28/10/2026

**Estat de lliurament:** codi publicat a PR #1295, DRAFT i **desenvolupament global pendent**. Base d'aquesta documentació: `80faa5628871515d2c40e889cc0f95696ba41311`. Sense merge, DDL, flags, diners, SMTP o AEAT.

## 1. Comprovació monetària que faltava

La taula candidata de reserves `uc090_family_payer_lot_reservation` ja impedia reservar el mateix UUID en dues UC090, però altres transaccions genèriques podien consumir aquells originals mitjançant FIFO. La nova `LateDiscountFamilyReservedLotFence`, consumida per `EnrollmentFundMovementRepository::ensureSingleConsumerProvenance`, exclou cada `EXTERNAL_ALLOCATION` reservada del repartiment automàtic. No accepta cap camp web que es pugui usar per desactivar la comprovació.

La consulta protegida de presència de taula no converteix un flag desactivat en diners disponibles: **si ja s'ha fet una captura, la reserva continua vigent amb el flag OFF**. Una instal·lació sense el DDL admet el camí preexistent quan la capacitat està OFF; si la capacitat està ON i la taula no existeix, o les metadades són incertes, la transacció es rebutja.

## 2. Previsualització monetària familiar N:M

`LateDiscountFamilySettlementPartsPolicy` exigeix mandat congelat, tria privada autenticada del pagador, prova de cobrament original no consumit, mateixa identitat i import, pla fiscal complet, cèntims enters i línies exactes per F1. Separa les parts per factura i `UUID_MOVEMENT`, amb hash canònic determinista, mai d'acord amb l'ordre de resposta. Cap import, pagador, lot o consentiment es pot passar lliurement des del formulari per reconèixer un dret.

`LateDiscountFamilyPayerSettlementPreviewApplication` descobreix les matrícules compartides abans del lock, verifica de nou les identitats, la concessió, el certificat de consentiment del campus, l'ACL `UC090_SETTLE_FAMILY_PAYER`, els ACKs fiscals UC005 i els moviments sota FLOW. Fa `ROLLBACK` del preview. El client HMAC `SifInternalLateDiscountFamilyClient` incorpora la ruta `settlement-preview` i una nova pantalla de Secretaria l'exposa amb rol i CSRF independents. L'endpoint exigeix DEV `sif_dev`, credencial de personal separada de Moodle i flag propi OFF.

El valor de retorn manté `bank_refund_confirmed=false` i `financial_effect_authorized=false`: el consentiment acredita una elecció, no una transferència o saldo confirmat.

## 3. Històric i recuperació

`LateDiscountFamilyPayerChoiceJournal` permet que el consentiment ja registrat sigui consultable per l'actor autenticat encara que hagi vençut el termini per decidir. Si encara era `AWAITING_CHOICE`, no pot crear una elecció fora del període. La prova privada, mandat immutable, identitat actual i els hash de cobertura continuen validant-se.

## 4. Evidència local i línies vermelles

- PHP 8.4.24 CLI local: `LateDiscountFamilyReservedLotFenceFakePdoTest` **16/16 PASS**, incloent taula absent, feature ON/OFF, reserva antiga, lock, metadades fallides i corrupció de registre.
- PHP 8.4.24 CLI: `LateDiscountFamilySettlementPartsPolicyPureTest` **25/25 PASS** en aïllament amb helpers que reprodueixen les validacions de `LateDiscountFamilyData`, incloent 2 F1, idempotència de hash, floats, pagador aliè, línia incorrecta, import excedit, duplicitat i absència de consentiment.
- `php -l` correcte en els fitxers PHP de fonts/tests locals, aplicació i pàgina. **No** hi ha suite MySQL 8/HTTP funcional sobre el HEAD publicat ni CI PASS demostrada.
- Sense executar banc, operacions econòmiques, SQL, flags, correus, AEAT o FTP.

## 5. Mancances reals de desenvolupament

1. El pla **no és encara una operació econòmica**. Cal adaptar els serveis canònics de UC029 per crèdits i UC028 per retorn bancari extern confirmat perquè consumeixin exactament els lots reservats, amb N factures i més d'un pagador sense utilitzar la selecció FIFO. No modificar/duplicar números fiscals ni inventar imports.
2. Cal el certificat terminal i outbox recuperables **per CASE_ID de cada pagador**, distingint REQUESTED, ACH, error i COMMIT incert. El terminal d'una F1 directa no és el de la família.
3. Per REFUND N:M s'exigeix prova de sortida bancària independent amb destinació i import del titular legítim; no utilitzar el CLI existent com si signés des de PAY.
4. Reconciliar els canvis de `main` i revisar els controls transversals de procedència i UC028 abans d'autoritzar merge.
5. Les proves d'entorn i desplegament continuen separades a #1403.

**Conclusió:** SUBABAST IMPLEMENTAT; **UC-090 global DESENVOLUPAMENT PENDENT / NO-GO econòmic**, sense confondre les mancances de codi amb QA ajornada.
