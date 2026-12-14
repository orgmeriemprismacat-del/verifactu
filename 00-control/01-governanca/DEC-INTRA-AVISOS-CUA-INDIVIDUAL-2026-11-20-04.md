> **DESENVOLUPAMENT DE QA [DEC-INTRA-AVISOS-WORKER-QA-2026-11-20-05](DEC-INTRA-AVISOS-WORKER-QA-2026-11-20-05.md):** hi ha ara un worker CLI exclusiu per a SMTP dirigit a bústia QA DEV amb estats `QA_SENT` diferents de `SENT`. Encara **no** s'ha executat ni desplegat i no marca cap avís al WEB.

# DEC-INTRA-AVISOS-CUA-INDIVIDUAL-2026-11-20-04

**Data:** 20/11/2026.
**Estat:** PROPOSTA TÈCNICA IMPLEMENTADA A LA BRANCA DE LA PR #1957; **NO-GO** d'activació i desplegament.
**Origen funcional:** petició continuada de recuperar els avisos de la intranet mantenint la consulta ordinària `A_PAGAR/PAGAMENT` del WEB. Aquesta proposta tècnica no modifica les decisions funcionals `DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02` ni `DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03`.

## Problema

El mètode original `sendMsgAvisCursosPendents()` enviava un missatge a l'alumne i un resguard a Secretaria des de `GET` i actualitzava `correu_pendent_inici` al WEB. `MailSMTPComvive` inicia l'SMTP dins del seu constructor sense retorn de recepció verificable, recuperació d'una caiguda intermèdia ni idempotència de lliurament. Copiar el mètode antic pot duplicar missatges o marcar avisos no lliurats.

## Alternativa candidata

1. Preparar **una sola intenció durable** per matrícula + curs + edició + canal individual. La clau `SHA-256` és estable i té un índex `UNIQUE`, fins i tot sota peticions concurrents. No es grava ni el cos del correu, ni adreces en clar, ni enllaços, ni credencials.
2. Guardar aquesta cua d'avisos **acadèmics** a `intra_dev`, en una taula separada del `notification_outbox` fiscal del SIF. Cap escriptura a factures, cobraments, AEAT o camps econòmics del WEB.
3. Exigir, a més de sessió i READ de l'apartat, `apartats.ROLS_ENVIAR_MSG` verificat en el moment de preparar la intenció. Cap rol nou ni concessió automàtica.
4. Fer servir credencials d'outbox diferents dels lectors WEB i INTRANET, limitades a `SELECT/INSERT` sobre una sola taula. No donar `UPDATE/DELETE` al preparador.
5. Estat alumne: `QUEUED` només quan no cal annex econòmic; `HOLD_PAYMENT_LINK` si falta un enllaç UC-106 **vinculat al destinatari**; `HOLD_REVIEW` si el pagador o el saldo necessiten revisió. El control de domini per si sol no verifica un token.
6. Mantindre el resguard de Secretaria com a segon lliurament independent `WAIT_STUDENT`, preparable només després d'acceptació SMTP confirmada a l'alumne. Un intent `CLAIMED` o d'acceptació incerta passa a `REVIEW`, sense reintents automàtics ni segon enviament a l'alumne.
7. La futura projecció a `WEB.inscripcions.correu_pendent_inici=1` només es faria **després d'acceptació de l'alumne**, amb un escriptor WEB i una recuperació propis, separats del resguard. L'enviament general i els tutors usen un altre circuit i flag (`correu_pendent_inici_gen`).
8. La interfície és una **acció de preparar cua, no d'enviar**. Queda oculta i inacessible fins que `INTRA_PENDING_NOTICE_QUEUE_ENABLED=1` i el permís SEND estan actius. Aquest flag queda OFF.

## Elements implementats a la candidata

- Migració SQL candidata `intranet/database/migrations/2026_11_20_000001_pending_course_notice_outbox_dev.sql`, encara **NO EXECUTADA**.
- Classes privades `IntranetPendingNoticeOutboxPolicy`, `IntranetPendingNoticeOutboxConnection`, `IntranetPendingNoticeOutboxRepository`, `IntranetPendingNoticeDeliveryPolicy`.
- Endpoint privat/públic `/ajax/avisos-cursos-pendents-preparar.php`: només POST, CSRF, sessió, permís SEND, relectura WEB i idempotència, sense SMTP.
- Botó de preparació condicionat a SEND + flag, amb confirmació explícita de «sense enviar correus».
- Proves PHP **preparades**, sense execució MySQL/SMTP/HTTP acreditada, i runbook d'activació.

## Alternatives descartades

- Reutilitzar GET + constructor `MailSMTPComvive` com a sender i copiar el worker antic.
- Incloure el correu acadèmic a la cua fiscal del SIF sense contracte específic.
- Marcar WEB abans de confirmar l'acceptació de l'alumne, o repetir automàticament un intent incert.
- Fer un `INSERT/UPDATE` a `inscripcions` des de l'endpoint de preparació.

## Abast no inclòs i QA pendent

- **No hi ha SMTP, worker nou actiu, cron, emissió d'enllaços, marca WEB, ni resguard enviat.**
- Cal reconciliar `main`, revisar el DDL amb DBA, crear les credencials mínimes, executar proves de concurrència i recuperació, validar el token individual UC-106, els missatges/plantilles, i només després habilitar un worker QA **amb redirecció obligada a una bústia de proves a DEV**.
- Continuen fora d'aquest lot Passar pagaments, Factures, Consulta info i Canvi de curs.
- **DOCUMENTAT en PR #1957, NO INTEGRAT A MAIN, NO DESPLEGAT.**
