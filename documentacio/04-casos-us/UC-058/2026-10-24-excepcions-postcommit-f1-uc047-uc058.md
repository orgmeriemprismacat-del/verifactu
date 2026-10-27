# UC-058 — contenció d'excepcions postcommit del primer rebut manual (24/10/2026)

**Codi de referència:** `main@175bb506144a2b13223f310a83e5a79e8eb4536f`; candidata existent [#1221](https://github.com/orgmeriemprismacat-del/verifactu/pull/1221). No es fa merge ni s'activen funcionalitats.

## Defecte detectat per lectura

A `Uc023FirstManualSettlementDispatcher::execute()`, un cop `ManualFirstFractionApprovedSettlement::executeHumanReviewed()` havia retornat una F1 i un CHARGE confirmats, la projecció WEB UC-023 disposava d'una protecció exterior contra excepcions. En canvi, la construcció/invocació de `Uc047PostcommitInvoiceSummaryRuntime` i `Uc023PostcommitManualNoticeRuntime` es feien **fora de try/catch** al dispatcher. Els dos serveis gestionen errors operatius propis, però no garanteixen contenir una excepció de càrrega/instanciació o una `Throwable` inesperada. Això podia fer que l'endpoint descrivís com a error una operació fiscal/monetària **ja confirmada**, induint una repetició manual incorrecta.

## Correcció sense duplicar propietats

- Afegida protecció independent a **cada consumidor opcional després del COMMIT**: UC-047 conserva un resultat `PENDING` amb `uuid_payment` original i `UC047_POSTCOMMIT_EXCEPTION_REQUIRES_REVIEW` si es produeix una excepció externa; UC-058 conserva `PENDING`, `notification_queued=false`, `smtp_attempted=false`, `retry_payment=false`, i `UC058_POSTCOMMIT_EXCEPTION_REQUIRES_REVIEW`.
- El flux continua cap a la resposta `ok=true / SIF_ATOMIC_FIRST_MANUAL_SETTLEMENT_COMMITTED`, mantenint `uuid_factura`, `uuid_payment`, `safe_to_repeat_settlement=false`, sense confirmar una projecció ni cap enviament absent.
- Si falla UC-047, UC-058 rep `noticeProjection=PENDING` i continua fallant tancat sense intentar encolar. Si falla UC-058 després que l'outbox pogués persistir, **no es fa cap altre enqueue automàtic**; s'ha d'inspeccionar la mateixa clau idempotent abans de qualsevol recuperació.
- El codi fiscal `ManualFirstFractionApprovedSettlement`, els repositoris de CHARGE/F1, el writer WEB, `recover-uc023-web-family.php` (#1218) i `SAVE_SEND` es mantenen intactes.

## Prova i classificació

`sif/tests/run-uc058-postcommit-exception-boundary-no-db.php` és un contracte **estàtic i no destructiu** del dispatcher: comprova l'ordre COMMIT→WEB→UC-047→UC-058, els `try/catch` diferenciats, els valors dels fallbacks i els invariants de no reenviar diners ni SMTP. Preparat i versionat, **NO EXECUTAT en PHP** per l'ajornament exprés [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). Les comprovacions de fragments de font no substitueixen tests d'excepcions PHP reals, MySQL, HTTP, SMTP, ni E2E.

**Estat:** implementació candidata, documentada, pendent proves/acceptació conjunta. No hi ha merge, deploy, FTP, DDL, flags, AEAT ni enviament.


## Resultat privat i recuperació distingible

El dispatcher comunica `web_summary_code` i `notification_code` només quan l'etapa ha retornat un dels **codis interns permesos**. Qualsevol altre valor és `null`. No exposa missatges d'excepció, SQL, referències bancàries, dades del destinatari ni contrasenyes SMTP. Aquests camps complementen `PENDING_OR_REVIEW`: permeten diferenciar un error inesperat de construcció del consumidor dels casos esperats que ja gestiona el servei. No constitueixen una autorització per reexecutar diners o correus. `SENT` d'outbox segueix indicant acceptació de transport, no lliurament final.

Els controls de whitelist estan preparats al contracte de regressió, **NO EXECUTAT en PHP** per #1239. La lectura estàtica no acredita una excepció real ni recuperació amb MySQL.
