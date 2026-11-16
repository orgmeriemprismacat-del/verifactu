# PAY-DEV / UC-088: PACK cobrat, F1 emesa i worker en RETRY per MySQL 1525 (DATETIME buit)

**Data del diagnòstic:** 2026-11-16. **Estat:** correcció de codi integrada a `main` mitjançant [PR #1863](https://github.com/orgmeriemprismacat-del/verifactu/pull/1863), merge `79ef67fc96190b65cdd81b4f72642f9abf6eb11d`; **PROVES MYSQL8 i DESPLEGAMENT PAY-DEV PENDENTS**. **Cap DDL, UPDATE d'entorn real, reemissió o desplegament efectuats.**

## Evidència aportada per la responsable

- `SOURCE_TYPE=PACK`, `DS_ORDER=982986993600`, `IDPAG=2000066` i cobrament de **135,00 EUR**.
- Redsys: notificació `VALIDATED`, signatura vàlida, resposta `0000`.
- SIF: `UUID_PAYMENT=d8fe8b8d-eb2a-4bf5-9585-4596857e2ee8`, `DATA_MOVIMENT=2026-11-16 16:04:00`, 1 assignació a factura **A2026/2941**.
- Factura: `CREATED_BY=redsys-recipient-scoped`, `DATA_EMISSIO=2026-11-16 16:05:01`, `DATA_PAGAMENT=2026-11-16 16:04:00`, `ESTAT_COBRAMENT=PAID`.
- `DATA_OPERACIO=NULL`, `fiscal_snapshot.invoice.operation_date=null`, `aeat.record.FechaOperacion=NULL`; és una qüestió fiscal **independent** i l'absència no prova per si sola una data obligatòria diferent (emissió i cobrament el mateix dia).
- `shared_recipient_payment_request.STATUS=SETTLED`. El worker és `RETRY`, 4 intents, pròxim intent registrat a les 17:26:01, error complet `SQLSTATE[HY000]: General error: 1525 Incorrect DATETIME value: ''`.

**Confirmacions posteriors:** s'ha recuperat el text complet de `redsys_callback_queue.LAST_ERROR`, que confirma l'intent de convertir `''` en `DATETIME`. La responsable ha confirmat que la columna física WEB `inscripcions`.`DATA PAG` és de tipus `DATETIME`. **Pendent:** verificar-ne la nul·labilitat real al servidor i vincular la consulta SQL específica que ha fallat al job; la concordança amb l'UPDATE de `SharedReceiptLegacyProjectionService` és molt alta, però encara no és una traça d'SQL del hosting.

## Diagnòstic de codi (main)

El worker crea/recupera la F1 i el CHARGE al SIF de manera atòmica. `RecipientScopedReceiptWorkerBridge` afegeix `shared_receipt_sync`; després del commit `RedsysLegacySyncingProcessor` crida `SharedReceiptLegacyProjectionService::sync()`, que actualitza les matrícules de WEB. Una excepció aquí deixa la cua en RETRY sense revertir la factura o el cobrament ja guardats.

Les dues plantilles SQL de `web/database/schema-next/web_dev_greenfield_2026-10-10.sql` i `web/database/schema-candidates/web_pre_separated_candidate_2026-10-11.sql` defineixen la columna `DATA PAG` d'`inscripcions` com a `DATETIME DEFAULT NULL`. Tanmateix, l'UPDATE compartit comparava el DATETIME amb una cadena buida:

```sql
`DATA PAG` = CASE WHEN ? >= A_PAGAR
    THEN COALESCE(NULLIF(`DATA PAG`, ''), ?)
    ELSE `DATA PAG` END
```

En MySQL estricte, aquesta comparació pot provocar **1525 Incorrect DATETIME value**. Dos escriptors llegat `LegacySyncRepository` també comparaven `DATA PAG` amb `''`.

## Correcció candidata

- `sif/src/Service/SharedReceiptLegacyProjectionService.php`: només la funció `COALESCE` sobre la columna `DATA PAG` quan l'objectiu de pagament és complet. Manté la primera data existent, no marca fraccions parcials amb data íntegra, preserva el repartiment i el commit WEB.
- `sif/src/Repository/LegacySyncRepository.php`: els escriptors PACK/GRUP fan servir `IS NULL`, no una comparació amb `''`, per a la mateixa columna `DATETIME`.
- `sif/tests/run-uc088-web-datetime-1525-no-db.php`: nou gate estàtic per als esquemes, les tres consultes i el replay de `SETTLED`.
- Sense modificar `payment_transaction`, `payment_allocation`, `factura`, `factura_registres`, fiscal_queue, dates del registre ALTA, AEAT, HASH, PDF ni el worker de Redsys.

**No és una nova decisió fiscal:** s'apliquen `DEC-SIF-DATA-OPERACIO-2026-11-13-01` i `DEC-FRAC-2026-10-11-01`, sense deduir `DATA_OPERACIO` de `DATA_MOVIMENT`.

## Validació requerida

1. **Tipus DATETIME confirmat per la responsable en WEB-DEV.** Verificar abans de desplegar que accepta `NULL`, el mode SQL estricte i les diferències respecte a WEB-PRE: `SHOW COLUMNS FROM web_dev.inscripcions LIKE 'DATA PAG';`. No interpretar un esquema candidat com a prova de nul·labilitat física.
2. **`LAST_ERROR` complet verificat:** `SQLSTATE[HY000]: General error: 1525 Incorrect DATETIME value: ''`. Resta correlacionar el punt exacte de SQL que ha fallat i repetir la comprovació després del desplegament, sense exposar secrets.
3. Validar sintaxi i regressió sense BD al checkout candidat:
   ```sh
   php -l sif/src/Service/SharedReceiptLegacyProjectionService.php
   php -l sif/src/Repository/LegacySyncRepository.php
   php -l sif/tests/run-uc088-web-datetime-1525-no-db.php
   php sif/tests/run-uc088-web-datetime-1525-no-db.php
   ```
4. Executar **en MySQL8 descartable** l'UPDATE amb `DATETIME NULL`, mode SQL estricte, per als casos: NULL + saldo complet (guarda data), data prèvia + saldo complet (preserva data), NULL + fracció parcial (conserva NULL), replay (ni data nova ni cobrament nou). Proves de reversió/concurrència WEB/SIF, sense cap callback real.
5. Amb codi validat i publicat selectivament a PAY-DEV i el worker Comvive corresponent, conciliar **abans** de qualsevol recuperació: la sol·licitud és `SETTLED`, hi ha **un** CHARGE, assignacions originals i factura A2026/2941. Si el job continua `RETRY`, deixar que el worker autoritzat el recuperi per replay. Si passa a `INCIDENT`, fer servir el flux operatiu autoritzat de recuperació; **mai** actualitzar manualment `STATUS`, `LAST_ERROR`, import, dates fiscals, comptadors ni tornar a llançar el càrrec bancari.
6. Comprovació postreplay: `redsys_callback_queue.STATUS=PROCESSED`, import/suma de `payment_allocation` inalterats, 1 CHARGE, 1 F1 original, `shared_recipient_payment_request.STATUS=SETTLED` intacte, `web_dev.inscripcions.PAGAMENT` i `DATA PAG` per inscripcions seleccionades coherents amb el saldo SIF, sense canviar el camp fiscal `DATA_OPERACIO`.

### Consultes de només lectura

```sql
SELECT ID, IDPAG, TIPUS_INSC, A_PAGAR, PAGAMENT, `DATA PAG`, `INSC CURS`
FROM web_dev.inscripcions
WHERE IDPAG=2000066 AND TIPUS_INSC='P'
ORDER BY ID;

SELECT q.STATUS, q.ATTEMPTS, q.AVAILABLE_AT, q.LAST_ERROR,
       r.STATUS AS SETTLEMENT_STATUS, r.UUID_PAYMENT
FROM sif_dev.redsys_callback_queue q
JOIN sif_dev.redsys_notifications n ON n.ID=q.NOTIFICATION_ID
JOIN sif_dev.redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT
LEFT JOIN sif_dev.shared_recipient_payment_request r
       ON r.DS_ORDER=i.DS_ORDER AND r.UUID_INTENT=i.UUID_INTENT
WHERE i.DS_ORDER='982986993600';
```

**NO-GO:** sense MySQL8, reconsulta del problema original, FTP/Comvive i revisió final, no afirmar que el RETRY ja s'haja resolt ni marcar la factura com a reemesa.
