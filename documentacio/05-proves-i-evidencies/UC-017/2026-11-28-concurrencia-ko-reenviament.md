# UC-017 · Concurrència KO i reenviament (28/11/2026)

Refs #1916, #2038, #2035, #2033, #2028, PR #2032. Base de treball `4e8b707936f525157c92ab17fd7daf876804d477` (branca #2032, no main). Es preserva DEC-UC017-UC018-REPRESA-2026-11-23-01 i el contracte candidat DEC-UC017-PDF-REGAL-POSTPAGAMENT-2026-11-28-01. No canvis de política fiscal, vigència, permisos, destinataris ni gates. Cap nova decisió funcional aprovada.

## Delta candidat

- GiftCardRecoveryService, PaidGiftCardService i RedsysGiftPaymentIntentService exigeixen ACK exacte de RELEASE_LOCK; no retornar èxit si l'alliberament no s'acredita. El commit anterior podria ser durable: recuperar per identitat/command_id existent, no crear un altre intent ni un altre reenviament a cegues. Si la sessió conserva un lock, cal tancar-la/reconciliar; el canvi no garanteix que el servidor hagi alliberat una connexió amb error. L'excepció d'alliberament pot prevaler sobre l'error anterior; no és prova de rollback.
- RedsysGiftPaymentIntentServiceTest: dues connexions locals diferents, una amb DS_ORDER antic bloquejat. El checkout amb cutover ON ha de fallar sense mutació/retirement ni lock de font residual. Després d'alliberar el DS_ORDER continua la verificació d'autenticació negativa existent.
- RedsysGiftWorkerEndToEndTest: dues connexions locals diferents, compra/CHARGE/dret/outbox reals en MySQL sintètic, targeta PDF fictícia i transport espia. Mateix command_id replay; actor diferent conflicte; altra ordre mentre PENDING/SENDING conflicte; worker 2 entra durant el transport del worker 1, observa SENDING, no envia. Després de SENT acreditat una nova ordre explícita és possible. Asserts d'un únic audit SUCCEEDED, bytes idèntics, cap factura/CHARGE/dret extra. El mock legacy no és una BD WEB real.

## Execució i límits

- DOCUMENTAT i IMPLEMENTAT EN BRANCA: sí. PROVAT amb MySQL: NO. VERIFICAT DEV/PRE: NO. DESPLEGAT: NO.
- L'entorn de treball té PHP CLI però no driver pdo_mysql ni servidor MySQL local operatiu. No executar aquest fixture contra hosting ni dades reals. TestDatabase protegeix el reset (SIF_ENV=test, localhost, sif_test*); la segona connexió s'obre abans de simular gates DEV. No executar dues suites destructives alhora sobre la mateixa BD.
- Executar les suites d'integració existents de RedsysGiftPaymentIntentServiceTest i RedsysGiftWorkerEndToEndTest en el checkout complet amb MySQL8 aïllat, després lint i regressions no-db. Validar l'ACK de RELEASE_LOCK amb injecció de 0/NULL/error i comprovació de tancament/reutilització de connexió.
- Aquestes regressions preparades no acrediten la cursa de dos retirements vàlids, un OK tardà contradictori, caiguda entre retirement/attach/commit, KO vs SMTP, consum/revocació/caducitat entre revalidació i SMTP, ni concurrència de publicació física. No mantenir una transacció fiscal oberta durant SMTP. L'enviament extern no és atòmic amb el canvi d'estat; la política exacta d'aquesta frontera continua pendent de revisió.
- Resta pendent també render Dompdf real i QA HTTP/Redsys/SMTP d'entorn. NO-GO, no fusionar a main, no activar flags, no DDL ni FTP per aquest tall.

## Reconciliació sobre main (28/11/2026)
Base `f4c855bd55f7b63e39b7959dfcbd9f4ab77187e3`; #2032 integrada. Sis fitxers: els nou hunks de codi/proves coincideixen unívocament amb els contextos de main i es reapliquen sense importar fitxers complets de la branca anterior. Proves reals i CI ajornades; no GO operatiu. #2078 toca també recuperació; preservar-ne el delta quan es conciliï.


## Autorització de continuació i revisió prèvia a integració
La responsable respon «CONTINUA» al pas proposat explícitament d'integrar #2053 a main, amb proves globals ajornades. Se supera el NO-GO de fusió de codi d'aquesta candidata, no el NO-GO operatiu. Contrast amb main `451a7eadda78a5771674175897fb4e3845e4cdf0`: quatre fitxers PHP/proves idèntics a la reaplicació dels hunks; GiftCardRecoveryService combina exactament el delta RELEASE_LOCK amb document_status de #2078 (contrast del merge sintètic). Cap nova regla comercial, fiscal o de permisos. No PHP/MySQL/CI/SMTP/FTP/DDL/flags; mantenir les proves pendents. Estat d'integració a confirmar pel resultat GitHub.
