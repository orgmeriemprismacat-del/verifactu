# UC-090 · Continuació del 27/10/2026 — decisió del pagador i outbox

**Estat: implementació parcial publicada en PR #1295; UC-090 global DESENVOLUPAMENT PENDENT.** Sense deploy, DDL, SMTP, acció bancària ni saldo activat.

Aquest increment afegeix `LateDiscountVerifiedPayerChoiceApplication` a `sif/src/Service` i el test contractual `LateDiscountVerifiedPayerChoiceApplicationContractTest` a `sif/tests/Unit`.

El servei **no rep import ni pagador del navegador**. Exigeix principal servidor autenticat de tipus PERSON o VERIFIED_REPRESENTATIVE; reclama transacció pròpia SIF i rellegeix `LateDiscountPostFiscalReconciliation` sota els bloquejos fiscals. No admet deute sense superàvit ni pagador sense titularitat bancària acreditada. Bloqueja l'expedient `uc090_late_discount_choice` i exigeix coincidència d'ID, font immutable, pagador, fingerprint, import i estat; després crida `LateDiscountChoiceJournal::choose()` amb una closure privada de consentiment que ha de retornar identitat autenticada, tipus principal, mandat legitimat i prova de consentiment vinculada. `LateDiscountNotificationCoordinator::chooseAndQueue()` grava tria i intenció de notificació en la mateixa transacció. Si falla una verificació o l'outbox, s'exigeix rollback; un COMMIT incert no es comunica com a èxit.

**Els següents adaptadors NO estan implementats per aquest lot:** canal client amb sessió autenticada i comprovació de representació, persistència/lectura privada del consentiment real i recuperació, executor UC028/029/105 vinculat a lots individuals, certificat terminal, dispatcher SMTP, circuits multifactura i PACK/GRUP, guards prepagament consolidats. La closure privada és una frontera obligatòria, no un lector operatiu; no activar aquest servei amb dades POST o amb un `verified=true` aportat pel navegador.

**Evidència de proves:** runner PHP contractual publicat però **no executat en aquesta sessió**. Tampoc s'han executat php -l sobre aquests fitxers, MySQL 8 ni E2E. No atribuir PASS d'altres talls als dos fitxers d'aquest increment. Els SHA reals de GitHub s'han de conservar al resum de PR. Aquest document no declara desenvolupament complet ni substitueix DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.

**Dependències:** PR #1296 (UC074) i PR #880 (UC005) continuen en branca; no importar codi d'altres propietaris ni fusionar a main sense conciliació.
