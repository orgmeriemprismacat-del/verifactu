# DEC-UC014-REDSYS-DENEGAT-REINTENT-2026-11-16-01 — Permetre un nou TPV després de denegació final signada

**Data:** 16/11/2026
**Motivació:** la responsable informa que, després de provar un pagament denegat i reobrir l'enllaç de pagament del correu, PAY-DEV retorna: `No podem preparar aquest pagament ara mateix... referència 9ee6b0cb3319e596`. La referència es genera a `pagina_efectuar_pagament_automatic.php` (UC014, abans d'obrir Redsys). **No és un codi bancari** i no revela per si sola la causa exacta. La correlació amb Apache `UC014_SIF_COURSE_CHECKOUT_FAILED trace=9ee6b0cb3319e596 phase=... reason=...` continua pendent.

## Diagnòstic de codi i causa potencial comprovada

- `RedsysCallbackService` emmagatzema un callback Redsys signat i denegat amb `redsys_notifications.STATUS='ERROR'`. No programa cap CHARGE ni factura.
- `RedsysPaymentIntentRepository::findUnnotifiedBySource` exclou totes les comandes que ja tenen una notificació bancària, inclosa una `ERROR` definitiva. No detecta per si sol que la comanda es pot substituir.
- El `commercial_operation` original segueix habitualment en `INTENT_CREATED` amb `UUID_INTENT` antic; quan el client intenta tornar a pagar, `RedsysCoursePaymentIntentService::existingIntentResult` troba la notificació, o `CoursePaymentCommercialStager` conserva l'enllaç, i exigeix conciliació. El comportament era segur però incomplet per a un KO definitiu.
- `VerifiedIntentRetirementService` (UC112, caducitat i comprovació externa sense callback) **rebutja explícitament qualsevol notificació**; no es pot reutilitzar per marcar com a impagada una comanda que té evidència signada de denegació.

## Decisió: dues classes de conciliació, un ledger durador

1. Només per al checkout normal **CURS de PAY-DEV**, després d'obtenir el `GET_LOCK('sif:uc014:course:ID_INSC')`, abans de buscar intents pendents: `SignedDeniedCourseIntentRetirement` inspecciona el mateix IDPAG i curs. Si no hi ha cap ordre prèvia finalment denegada vinculada a l'operació, **no fa res** i conserva el codi actual.
2. Si existeix **un únic** intent `PENDING`, `CURS`, associat exactament a l'operació comercial en `INTENT_CREATED` i amb `redsys_notifications.STATUS='ERROR'`, adquireix també el **mateix lock de DS_ORDER** que callback/worker i obre una transacció InnoDB. Rellegir i bloquejar: `enrollment_payment_flow_lock`, `redsys_payment_intent` i `commercial_operation`.
3. `SignedDeniedCourseIntentProof` exigeix:
   - resposta final de Redsys signada (codis 0101–0299, 9754 o 9915), `SIGNATURE_VALID=1` i `redsys_signed_callback_evidence` **una sola** entrada `CAPTURED` amb mateix DS_ORDER exacte, hash, codi i import;
   - coincidència amb snapshot congelat, curs, IDPAG, import, moneda, terminal i única operació comercial;
   - **cap** `payment_transaction`, `payment_external_receipt_claim`, `redsys_callback_queue` ni `course_payment_fiscal_link` d'aquell ordre;
   - cap altra comanda CURS/USOC del mateix alumne pendent, en REVIEW, autoritzada sense confirmar, o denegada encara sense retirar.
4. En **una única transacció** s'insereix la prova al ledger existent `redsys_verified_intent_retirement`, amb `VERIFIED_BY='REDSYS_SIGNED_DENIAL'` i `BANK_REFERENCE='SIGNED_REDSYS_DENIAL:<DS_ORDER>'`, es passa exclusivament la intenció antiga a `CANCELLED` i l'operació comercial a `READY_FOR_PAYMENT` / `UUID_INTENT=NULL`. No s'esborra la notificació de Redsys ni cap història. No es crea cap factura, cobrament o ordre nova en aquest pas.
5. El checkout reprèn el circuit original: valida saldo SIF, factura prèvia, preu, descomptes, pagador, facturació, exclusió de curs i marcs de concurrència. **Genera un DS_ORDER nou**, amb nou `UUID_INTENT` i la mateixa operació comercial amb informació fiscal intacta.
6. A partir d'ara, cada checkout posterior que trobi una jubilació de tipus `REDSYS_SIGNED_DENIAL` torna a comprovar la mateixa notificació, hash i absència de cobrament **sota la transacció/locks existents**. Una autorització tardana o prova contradictòria bloqueja nous pagaments i exigeix revisió; no converteix mai un callback contradictori en impagament.
7. **No es canvia** el worker de correu denegat, els IBAN/URL de correu (UC058), callback Redsys, les factures/AEAT, ni la via administrativa de retirades per venciment i confirmació externa **sense notificació** (UC112), que continua exigint caducitat i cinc fonts buides.
8. La via automàtica es limita a `SIF_ENV=development` i un únic CURS; PACK, GRUP, USOC, PRE i PROD mantenen el bloqueig actual fins a la seva acceptació específica. Sense cap flag nou, però només és efectiva un cop desplegat el nou codi.

## Validació i operativa

- Tests de codi preparats: `run-uc014-signed-denial-retry-no-db.php` (prova bancària amb PDO fals), `run-uc014-signed-denial-retirement-fakepdo.php` (transaccions, commit, rollback, idempotència), `run-uc014-signed-denial-retry-wiring-no-db.php` (scope/locks/callback intacte) i `run-uc014-signed-denial-retry-offline.php` (PHP lint i aquests tests). Connectat al gate UC058.
- **PENDENT**: executar els tests PHP al checkout real; MySQL8 amb un KO signat 0190, fals REVIEW, dues notificacions contradictòries, un cobrament preexistent, cancel·lació de curs i dos POST simultanis; test Redsys sandbox, FTP/Comvive i recuperació de la traça HTTP.
- Cap migració nova: usa el ledger de `2026_10_16_000001_add_verified_course_intent_retirement.sql`; és **requisit** que la migració sigui a `sif_dev`. Si falta, fail-closed i no pas una cancel·lació silenciosa.
- SENSE APLICAR AL SERVIDOR: pujar el codi a GitHub o fusionar la PR no modifica PAY-DEV. Fins a provar la denegació signada i les fonts de cua/CHARGE, no s'afirma que la referència `9ee6b0cb3319e596` correspongués exactament a aquest bloqueig.

**Resultat esperat:** CURS amb resultat bancari definitivament denegat → un nou TPV permet pagar, sense reutilitzar DS_ORDER anterior; error SIF/503, signatura dubtosa, cobrament confirmat o estat REVIEW → cap nova autorització bancària i diagnòstic controlat.
