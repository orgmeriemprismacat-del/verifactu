-- UC-014 / PAY-DEV · 15/11/2026 · NOMÉS LECTURA · sif_dev
-- Revisar la matrícula 125339 / IDPAG 2000045 sense tocar intents, factures o conciliació.
-- Els registres de redsys_payment_intent.STATUS=PENDING poden ser normals després de
-- VALIDATED: l'estat bancari final s'obté de notificació + worker + cobrament.
-- No executar a una altra BD sense seleccionar explícitament l'entorn correcte.

-- A) Comprovar si CREATED_AT (DEFAULT CURRENT_TIMESTAMP, hora SQL de la sessió)
--    i EXPIRES_AT (UTC explícit al servei PHP) es presenten amb rellotges diferents.
SELECT @@session.time_zone AS SESSION_TZ,
       @@global.time_zone AS GLOBAL_TZ,
       NOW() AS MYSQL_NOW,
       UTC_TIMESTAMP() AS UTC_NOW,
       TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), NOW()) AS OFFSET_MYSQL_UTC_MIN;

-- B) Evidència per intent: una notificació 0000 VALIDATED o un payment_transaction
--    existent NO equivalen, per si sols, a worker PROCESSED ni a pagament CONFIRMED.
SELECT i.IDPAG, i.SOURCE_ID, i.DS_ORDER, i.EXPECTED_AMOUNT,
       i.STATUS AS INTENT_STATUS, i.CREATED_AT, i.EXPIRES_AT,
       n.STATUS AS NOTIFICATION_STATUS, n.RESPONSE_CODE, n.SIGNATURE_VALID,
       q.STATUS AS WORKER_STATUS, q.UUID_FACTURA, q.UUID_PAYMENT,
       p.ESTAT AS PAYMENT_STATE, p.TIPUS_MOVIMENT AS PAYMENT_TYPE,
       p.IMPORT AS PAYMENT_AMOUNT,
       (SELECT COALESCE(SUM(m.IMPORT), 0)
          FROM enrollment_fund_movement m
         WHERE m.UUID_PAYMENT = p.UUID_PAYMENT
           AND m.ID_INSC_DESTI = 125339
           AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION')
       ) AS AMOUNT_ATTRIBUTED_TO_ENROLLMENT
FROM redsys_payment_intent i
LEFT JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
LEFT JOIN redsys_callback_queue q
  ON q.NOTIFICATION_ID = n.ID AND q.UUID_INTENT = i.UUID_INTENT
LEFT JOIN payment_transaction p ON p.DS_ORDER = i.DS_ORDER
WHERE i.IDPAG = 2000045 AND i.SOURCE_TYPE = 'CURS' AND i.SOURCE_ID = '125339'
ORDER BY i.CREATED_AT, i.DS_ORDER;

-- C) Operació comercial congelada per fracció. Un EVENT_ALREADY_SETTLED o
--    FROZEN_STATE_MISMATCH bloqueja justificadament un segon cobrament.
SELECT UUID_OPERATION, SOURCE_ID, STATUS, NET_AMOUNT,
       UUID_INTENT, UUID_PAYMENT, UUID_FACTURA,
       CREATED_AT, UPDATED_AT
FROM commercial_operation
WHERE SOURCE_TYPE = 'CURS_PAYMENT'
  AND SOURCE_ID LIKE 'ID_INSC:125339|IDPAG:2000045|PAID_BEFORE:%'
ORDER BY CREATED_AT, SOURCE_ID;

-- D) Lock de saldo; no és una instrucció per modificar-lo.
SELECT ID_INSC, IDPAG, CONTRACT_TOTAL, CREATED_AT
FROM redsys_course_balance_lock
WHERE ID_INSC = 125339 AND IDPAG = 2000045;

-- E) Control transversal per veure altres intents amb cobrament i callback
--    però sense job processat. Revisar l'entorn i timestamps abans de concloure.
SELECT i.IDPAG, i.SOURCE_ID, i.DS_ORDER,
       i.STATUS AS INTENT_STATUS,
       n.STATUS AS NOTIFICATION_STATUS,
       q.STATUS AS WORKER_STATUS,
       p.ESTAT AS PAYMENT_STATE,
       p.IMPORT AS PAYMENT_AMOUNT
FROM redsys_payment_intent i
LEFT JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
LEFT JOIN redsys_callback_queue q
  ON q.NOTIFICATION_ID = n.ID AND q.UUID_INTENT = i.UUID_INTENT
LEFT JOIN payment_transaction p ON p.DS_ORDER = i.DS_ORDER
WHERE i.SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE')
ORDER BY i.CREATED_AT DESC LIMIT 40;
