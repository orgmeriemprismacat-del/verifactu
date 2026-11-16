# DEC-UC058-CORREU-DENEGAT-PARITAT-ORIGINAL-2026-11-16-01 — Recuperació del contingut, firma i redirect DEV

**Data:** 16/11/2026.
**Origen i confirmació:** correcció expressament reclamada per la responsable del projecte, després d'una prova del nou worker: el correu rebut no era com l'original, no incorporava la firma PrisMa habitual, la redirecció no començava per «Prova DEV · destinatari original previst: [correu]» i l'assumpte mostrava «· comprador».
**Decisió:** recuperar la presentació dels tres tipus de denegació CURS/PACK/GRUP sense revertir el worker dedicat de `DEC-UC058-WORKER-DENEGATS-2026-11-15-02`, sense canviar el circuit bancari ni els correus de cobrament confirmat.

## Font i paritat

- `original/web/realitzaPagamentAutomatic.php`, `realitzaPagamentPackAutomatic.php` i `realitzaPagamentGrupAutomatic.php`: assumpte del comprador `Pagament denegat - <codi curs> - <ordre>`, salutació, avís de denegació, requadre de dades (curs/pack, edició, import, data/hora, comanda i resultat), alternatives de pagament amb targeta/transferència, recordatori de pagament segur, justificant, consulta i salutació final.
- `original/web/MailSMTPComvive.php`: afegeix a tots els correus `Departament de Formació`, nom complet de l'entitat, telèfons, web, cinc xarxes socials amb imatge i avís legal RGPD/LOPD. Al SIF aquesta firma ja està centralitzada a `OriginalPaymentMailTemplate::signature()`.
- El worker anterior enviava HTML pla sense aquesta firma i mostrava `Pagament denegat · COMPRADOR · PrisMa · ...` al correu CURS. Aquesta regressió s'ha de corregir.

> **Actualització aprovada 16/11/2026:** l'excepció descrita més avall de no incloure IBAN ni reconstruir URL de pagament ha estat **SUPERADA PER [DEC-UC058-KO-ASSUMPTE-IBANS-REINTENT-2026-11-16-02](DEC-UC058-KO-ASSUMPTE-IBANS-REINTENT-2026-11-16-02.md)**. Recuperar exactament els IBAN de les plantilles actuals del checkout i generar l'enllaç xifrat correcte de PAY abans d'SMTP. Cap exemple de codi de curs s'ha de convertir en el codi real de l'assumpte. La resta de regles (firma, banner, idempotència, worker únic) continuen vigents.

## Regles exactes de la correcció

1. Els compositors dels tres canals utilitzen **`OriginalPaymentMailTemplate::denied()`**, que comparteix el mateix HTML, layout i firma que els correus positius ja aprovats.
2. El subject del comprador i del Resguard ha de ser `Pagament denegat - <codi> - <ordre>`, sense etiquetes internes `COMPRADOR`, `RESPONSABLE_GRUP` ni `RESGUARD`. El subject de Gestió manté l'estil de l'avís intern `Pagament TPV Denegat: <codi> | <ordre>`; tampoc mostra el rol tècnic.
3. En DEV redirigit a QA, **la primera línia visual de l'HTML i del text** de les denegacions és `Prova DEV · destinatari original previst: <email-original>`. Continua sortint el prefix `[DEV]` a l'assumpte que ja imposa el transport. La redirecció real només va a `SIF_DEV_SMTP_TEST_RECIPIENT`.
4. Per no alterar altres avisos SIF, el transport accepta el selector de presentació **constant de codi** `dev_qa_banner=ORIGINAL_PAYMENT` que només retornen els dos compositors de denegació. Els altres missatges continuen utilitzant la capçalera `Simulació DEV. Destinatari previst: ...`. El worker compara el selector abans i després del claim SMTP.
5. Data/hora en el requadre només quan procedeix dels paràmetres Redsys en base64 i el seu SHA-256 coincideix amb el custodiat, i la comanda i resposta corresponen a la notificació bancària validada. Si no existeix data/hora verificable, ometre el camp; mai posar l'hora del cron.
6. El text sobre targeta, transferència, pagament segur, comprovant i consulta segueix l'original, amb l'única excepció de no publicar els **IBAN de 2026 del codi vell** ni crear URLs de pagament AES/IDPAG des d'un correu: no es poden garantir vigència, revocació ni permisos en aquest punt. El text indica com recuperar un enllaç vàlid i contactar amb Secretaria per les dades bancàries actuals. Tampoc es promet un termini de liquidació bancària no verificat.
7. Preservar estrictament les nou plantilles/outbox idempotents, els destinataris congelats, el cron negatiu, els controls signats, els registres `SENT/SENDING` i les factures/CHARGE/AEAT. No desar ni imprimir adreces reals ni PII en el log del cron.

## Proves i desplegament

- Test pur: `sif/tests/run-uc058-denied-original-mail-no-db.php`: subject sense rols, salutació i requadre, 5 icones i text legal, QR/IBAN enllaços inexistents, banner DEV al principi, dates firmades, CURS/PACK/GRUP, Gestió, i estats intermedis bloquejats.
- Test de CURS amb PDO fals: `run-uc058-course-legacy-notice-composer-no-db.php`, i test estructural de worker: `run-uc058-denied-worker-contract-no-db.php`.
- `run-uc058-implementation-offline.php` incorpora els nous tests.
- **Estat:** DOCUMENTAT i IMPLEMENTAT EN BRANCA de correcció; proves PHP/MySQL8/Redsys/SMTP/recepció QA/FTP encara no acreditades. Integrar el codi a main no equival a desplegar-lo ni a confirmar que s'ha enviat un mail. Aturar el worker durant la substitució de compositors si hi ha un `SENDING` ambigu; no reintentar-lo automàticament.

## Fitxers afectats

`OriginalPaymentMailTemplate.php`, `CourseLegacyNoticeComposer.php`, `RedsysDeniedPaymentNoticeComposer.php`, `RedsysDeniedPaymentNoticeEvidence.php`, `RedsysDeniedPaymentNoticePolicy.php`, `NotificationPhpMailerTransport.php` i `PrivatePaymentNotificationWorker.php`, amb els seus tests i documentació.
