# PAY-DEV · 409 a confirmarFacturacioPack / UC-088 (16/11/2026)

## Evidència comunicada

- POST a `/confirmarFacturacioPack/` per `IDPAG=2000066`, total que mostra WEB: 135,00 €, pagat segons formulari: 0,00 €.
- PAY: `Recipient checkout denied: RuntimeException`; SIF: `RECIPIENT_CHECKOUT_API_FAIL action=scope http=409`.
- No consta cap intent Redsys creat per aquesta petició. No inferir la inexistència d'altres intents a SIF ni que el saldo WEB sigui el saldo fiscal.
- El branch UC-088 usa `pagina_confirmar_facturacio_receptor.php` i el POST autenticat `/api/redsys/recipient-scope.php`. La petició d'scope només envia `source_type=PACK` i `idpag`; no hi intervé el nom, NIF o import del navegador.
- El codi original convertia qualsevol `SifException::conflict` del scope en `CHECKOUT_REVIEW_REQUIRED` i ometia el motiu del log: `action=scope http=409` no identifica quina invariant ha fallat.

## Reparació estrictament diagnòstica

El logger privat de `RecipientScopedCheckoutEndpoint` afegeix un codi controlat `reason`, `source` i `idpag` al mateix error; manté **la resposta HTTP 409, el JSON públic genèric, el bloqueig d'operació, el SIF, l'AEAT i Redsys inalterats**. No escriu els missatges originals, NIF, titular, cookie, token, snapshot o SQL; causes noves desconegudes reben `OTHER_<sha256 truncat>`.

Amb el codi publicat a PAY-DEV, reproduir **només la confirmació del formulari**, sense forçar un nou pagament, i llegir el log privat:
```text
RECIPIENT_CHECKOUT_API_FAIL action=scope http=409 reason=<CODI> source=PACK idpag=2000066
```

Exemples de classificació:
- `PACK_SNAPSHOT_INCOMPLETE` / `PACK_SNAPSHOT_AMOUNTS`: manca un marcador acceptat o no quadren preu, descompte i total en les inscripcions WEB.
- `COMMERCIAL_OPERATION_CHANGED` / `COMMERCIAL_LINE_CHANGED`: operació o línies SIF congelades diferents de la font WEB actual.
- `BANK_INTENT_UNRESOLVED` / `BANK_EVIDENCE_ORPHAN`: evidència bancària no tancada o desconnectada; exigeix conciliació, no reset.
- `UC130_OWNS_ENROLLMENT`: la matrícula té un propietari comercial UC-130 que no pot cobrar-se amb el circuit legacy.
- `FEATURE_DISABLED`: el flag UC-088 no concorda amb el circuit PAY.
- `OTHER_...`: causa no classificada; investigar sota reserva sense habilitar bypass.

## Consultes de només lectura

Executar en les BDs DEV autoritzades. No enganxar les columnes personals ni snapshots íntegres en un issue o un xat.

```sql
-- WEB-DEV: comprovar la família acadèmica i els marcadors acceptats.
SELECT ID, TIPUS_INSC, `INSC CURS`, A_PAGAR, PAGAMENT,
       OBSERVACIONS LIKE '%PACK|%' AS pack_id_present,
       OBSERVACIONS LIKE '%PACK_ORDINAL|%' AS pack_ordinal_present,
       OBSERVACIONS LIKE '%PACK_BASE|%' AS pack_base_present,
       OBSERVACIONS LIKE '%PACK_DISCOUNT|%' AS pack_discount_present,
       OBSERVACIONS LIKE '%PACK_DISCOUNT_PCT|%' AS pack_discount_pct_present,
       OBSERVACIONS LIKE '%PACK_TOTAL|%' AS pack_total_present
FROM web_dev.inscripcions
WHERE IDPAG = 2000066
ORDER BY ID;

-- SIF-DEV: operació i estat comercial immutable.
SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, STATUS, CLASSIFICATION,
       NET_AMOUNT
FROM sif_dev.commercial_operation
WHERE SOURCE_TYPE = 'PACK_PAYMENT'
  AND SOURCE_ID LIKE 'IDPAG:2000066|PACK:%';

-- SIF-DEV: historial bancari del mateix IDPAG (no equival a pagat).
SELECT i.DS_ORDER, i.SOURCE_TYPE, i.STATUS AS intent_status,
       i.EXPECTED_AMOUNT, n.STATUS AS notification_status,
       n.RESPONSE_CODE, n.SIGNATURE_VALID,
       q.STATUS AS queue_status
FROM sif_dev.redsys_payment_intent i
LEFT JOIN sif_dev.redsys_notifications n
  ON BINARY n.DS_ORDER = BINARY i.DS_ORDER
LEFT JOIN sif_dev.redsys_callback_queue q
  ON q.UUID_INTENT = i.UUID_INTENT
WHERE i.IDPAG = 2000066
ORDER BY i.DS_ORDER;
```

Comprovar `commercial_operation_line` i `payment_transaction` només si el codi del log ho exigeix. En cas de `BANK_INTENT_UNRESOLVED`, validar idempotència, callback signat, cua i `payment_allocation` abans de decidir cap reintent. No eliminar ni modificar `redsys_payment_intent`, notificacions, `payment_transaction`, factures, fons, moviments o cues, i no crear un segon `DS_ORDER` a partir de `importPagat=0`.

## Estats i dependències

**DOCUMENTAT / CODI EN BRANCA.** Prova pura `sif/tests/run-uc088-recipient-scope-diagnostics-no-db.php` preparada; PHP natiu, MySQL 8, HTTP PAY-DEV, OTP, Redsys, worker i FTP encara no verificats en aquesta incidència. No consta correcció funcional de l'operació ni desplegament. La reparació final dependrà del `reason` real.

Decisions vigents: `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01` i `DEC-PAY-SUPORT-I-CONTINUITAT-2026-11-15-01`. No és una decisió nova ni substitueix la custòdia de `DEC-FRAC`.
