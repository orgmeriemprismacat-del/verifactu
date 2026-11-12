# UC-029 — Lectura SIF-DEV de saldo persistent, titular verificat (12/11/2026)

**Estat:** IMPLEMENTAT NOMÉS EN BRANCA, **NO-GO** per checkout públic, flags OFF, cap desplegament ni operació econòmica real.

**Governança:** continuació tècnica limitada de DEC-WEB-CREDIT-BALANCE-MODES-2026-11-03-01, issues [#1494](https://github.com/orgmeriemprismacat-del/verifactu/issues/1494) i [#1619](https://github.com/orgmeriemprismacat-del/verifactu/issues/1619). No modifica la decisió fiscal, ni autoritza una nova font de diners.

**Dependència STACKED:** PR [#1598](https://github.com/orgmeriemprismacat-del/verifactu/pull/1598): pont de titularitat Moodle→WEB→SIF i migració credit_holder_identity_binding (encara DRAFT). La factura i compensació atòmiques internes de [#1650](https://github.com/orgmeriemprismacat-del/verifactu/pull/1650) són dependència posterior, no integrada aquí.

## Canvis preparats

- sif/src/Service/Uc029DevVerifiedCreditBalanceReader.php: lector estricte, només sif_dev i development. Verifica en SIF una vinculació **prèviament** acreditada, no la dedueix del DNI, correu ni formulari WEB. Filtra el crèdit sintètic etiquetat DEV_FIXTURE / SOURCE_ID=20261112 / titular 00000000T / ACTIVE / revisió no vençuda. Separa import monetari de promocions i retorna cèntims i comptador, cap NIF/UUID.
- sif/public/api/credits/eligible-balance.php: POST signat, HMAC específic i actor exacte WEB_UC029_BALANCE amb rol WEB_CREDIT_BALANCE_READ, HTTPS PAY-DEV, BD física sif_dev, curs configurat al servidor; anti-replay via InternalApiAuthenticator. Cap endpoint AJAX públic.
- web/app/inc/Uc029DevVerifiedBalanceSifClient.php: adaptador PRIVAT WEB→PAY amb HMAC, TLS i host estrictes, resposta minimitzada. **No està connectat a WEB**: només podrà invocar-lo una futura sessió WEB vinculada inequívocament al navegador i usuari Moodle.
- sif/config/pay-domain-deployment.json inclou dependències PAY de la branca d'identitat i d'aquest lector. La plantilla de configuració manté els flags OFF.

## Fixture manual persistent de 35 € a sif_dev

Executar SQL **només a sif_dev**, després de revisar la identitat sintètica. No s'ha aplicat al hosting. Aquest crèdit existeix a MySQL, però **no és evidència d'un cobrament bancari ni un dret fiscal recolzat**.

~~~sql
INSERT INTO sif_dev.credit_balance (
  UUID_CREDIT, HOLDER_TYPE, HOLDER_ID, HOLDER_NIF_CIF, HOLDER_NOM_RAO,
  IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID, REVIEW_AFTER, ESTAT
)
SELECT UUID(), 'PERSON', NULL, '00000000T', 'ALUMNE PROVA SALDO DEV',
       35.00, 35.00, 'DEV_FIXTURE', 20261112, '2027-12-31', 'ACTIVE'
WHERE NOT EXISTS (
  SELECT 1 FROM sif_dev.credit_balance
  WHERE SOURCE_TYPE='DEV_FIXTURE' AND SOURCE_ID=20261112 AND HOLDER_NIF_CIF='00000000T'
);
~~~

~~~sql
SELECT UUID_CREDIT,HOLDER_NIF_CIF,IMPORT_ORIGINAL,IMPORT_DISPONIBLE,
       SOURCE_TYPE,SOURCE_ID,ESTAT,REVIEW_AFTER
FROM sif_dev.credit_balance
WHERE SOURCE_TYPE='DEV_FIXTURE' AND SOURCE_ID=20261112
  AND HOLDER_NIF_CIF='00000000T';
~~~

**No crear cap vinculació credit_holder_identity_binding inventada o a partir d'un DNI autoconsignat.** Aquest lector només retorna l'import quan hi ha una vinculació Moodle→titular de prova prèviament verificada per l'operador autoritzat, amb prova privada i migració aplicada. El circuit d'aprovació efectiu encara no existeix a PR #1598. Sense vinculació vàlida es denega.

## Configuració privada: totes les funcionalitats OFF

PAY/sif_dev: SIF_UC029_DEV_BALANCE_READ_ENABLED=0, HMAC independent SIF_UC029_BALANCE_KEY_ID + SIF_UC029_BALANCE_HMAC_SECRET, SIF_UC029_BINDING_PEPPER i SIF_UC029_EXPECTED_CAMPUS_ORIGIN provinents de PR #1598, SIF_UC029_DEV_BALANCE_COURSE_CODE per codi de curs de prova.

WEB/web_dev: WEB_UC029_DEV_BALANCE_READ_ENABLED=0, WEB_UC029_BALANCE_KEY_ID i WEB_UC029_BALANCE_HMAC_SECRET iguals als de PAY d'aquest únic rol, WEB_UC029_SIF_BASE_URL=https://pay-dev.prisma.cat, WEB_UC029_DEV_BALANCE_COURSE_CODE i l'origen Moodle DEV verificat.

Claus privades fora de public, mai a Git. **No activar encara**: manca el pont de sessió browser-bound. No reutilitzar SIF_INTERNAL_API_SECRET ni claus del pont d'identitat.

## Validació a executar

~~~shell
php -n sif/tests/run-uc029-dev-verified-credit-balance-pure.php
php -n web/tests/uc029_dev_balance_client_pure.php
php -l sif/src/Service/Uc029DevVerifiedCreditBalanceReader.php
php -l sif/public/api/credits/eligible-balance.php
php -l web/app/inc/Uc029DevVerifiedBalanceSifClient.php
~~~

Proves versionades, però PHP/MySQL8/HTTP/FTP/Moodle no executats al hosting. Escenaris: titular inexistent/revocat/aliè, curs equivocat, saldo 0, revisió vençuda, lectura truncada >100, timeout, HMAC incorrecte, nonce reutilitzat, PRE/PROD i canvi de BD.

## NO-GO del checkout econòmic

Aquest pas **no** habilita WEB_CREDIT_BALANCE_MODE=real ni elimina COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE. Tampoc descompta saldo, genera factures o crea Redsys. Pendents:

1. Sessió WEB autenticada i vinculada al mateix navegador, Moodle real, state anti-login-CSRF i revocació.
2. Elegibilitat de crèdits **econòmicament recolzats**, origen i dret d'ús acreditats. DEV_FIXTURE és només lectura sintètica, no dret monetari fiscal confirmat.
3. Alta web_dev.inscripcions + IDPAG i consentiment fiscal del comprador; factura/COMPENSATION dins SIF segons UC069/#1650; projecció WEB postcommit recuperable.
4. PAY Redsys TEST només pel pendent, 0 € sense DS_ORDER, replay/locks, notificacions, PDF i AEAT TEST.
5. MySQL8 real, HMAC/HTTPS, navegador, permisos i acceptació funcional abans de merge/deploy. **Cap PRE ni PROD**.

### Resultat econòmic final esperat (NO verificat encara)

Curs 90 €; crèdit elegible 35 €; es demanen 20 €: factura contractual 90 €, COMPENSATION=20 € a payment_transaction/payment_allocation i enrollment_fund_movement, saldo restant 15 €, inscripció WEB conciliada, Redsys TEST=70 €. Repetició exacta sense nova factura, compensació ni cobrament. Actualment aquest E2E no està preparat.
