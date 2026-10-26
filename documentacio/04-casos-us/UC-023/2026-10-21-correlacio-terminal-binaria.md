# UC-023 — Un únic identificador de correlació terminal per rebut (21/10/2026)

**Propietat:** PR #1145, diagnòstic privat de lectura posterior a un CHARGE. **No** és emissió fiscal ni validació bancària. Aquest canvi no modifica #929, #903, #1022, les decisions de fraccionament, `original/` o `codi-drive/`.

## Defecte i traça executable

El CLI `sif/scripts/verify-manual-installment-evidence.php` seleccionava la correlació del **darrer** terminal `payment_action_event` del `UUID_PAYMENT` i comprovava els registres d'aquella correlació. Un altre terminal del mateix cobrament amb una `CORRELATION_ID` diferent podia quedar fora del diagnòstic i provocar un fals `CONSISTENT` sobre una història parcial. Amb `VARCHAR` sota una collation MySQL no binària, un `DISTINCT` textual tampoc no distingeix necessàriament referències `receipt-A` i `receipt-a`.

## Contracte aplicat

S'executa, sota la transacció existent `REPEATABLE READ, READ ONLY` i amb el `UUID_PAYMENT` parametritzat:

```sql
SELECT DISTINCT CAST(CORRELATION_ID AS BINARY) AS CORRELATION_ID
FROM payment_action_event
WHERE UUID_PAYMENT = ? AND IS_TERMINAL = 1
ORDER BY CORRELATION_ID
LIMIT 2
```

`Uc023TerminalCorrelationPolicy::one()` permet **exactament una** correlació terminal no buida, amb un màxim de 120 bytes, sense espais perifèrics ni caràcters de control. Absència, més d'una correlació, duplicat de resposta del lector, `NULL`, identitat no textual o malformada => `single_terminal_correlation=false`, `ok=false`, `REVIEW_REQUIRED` i **exit 1**. No s'escull arbitràriament l'última i no s'inventa una conciliació.

**Límit conscient:** una repetició legítima que generi una segona correlació distinta també necessita revisió especialitzada. Aquest CLI no reconcilia tots els esdeveniments de múltiples correlacions ni converteix el replay en error econòmic. La ruta dedicada i la seva política idempotent continuen sent propietat #929, mentre que #903 manté el consumidor i la projecció. En qualsevol cas **no s'ha de repetir el CHARGE** ni crear una factura.

## Implementació i procedència

- `sif/src/Service/Uc023TerminalCorrelationPolicy.php`, Git blob **`e206520f2fbb161bb00a64eac239c87a1b7faf45`**.
- `sif/tests/run-uc023-terminal-correlation-pure.php`, Git blob **`1f5a02fc975f6c69a096569300211e9b7eeb4f08`**.
- `sif/scripts/verify-manual-installment-evidence.php`, Git blob de l'increment **`3747714b7f47f59c35f614dea8ce0999c0b60daa`**.
- Test estructural `ManualInstallmentPaymentEvidenceScriptTest.php` ampliat, i workflow `confirmed-receipt-routing.yml` amb `php -l` i execució del nou runner.

## Proves executades i pendents

**PHP CLI 8.4.24 local:** `php -l` de la classe i runner **PASS**, `php sif/tests/run-uc023-terminal-correlation-pure.php` **24 PASS / 0 FAIL**, exit 0. Els dos fitxers PHP copiats selectivament coincideixen **byte a byte** amb els seus Git blobs verificats amb `git hash-object`. Els vint primers casos proven la política pura; els quatre finals comproven un *extracte representatiu* del contracte SQL/CLI, no el CLI complet del repositori.

**Mutació negativa executada:** en una còpia temporal del SQL s'ha retirat `CAST(... AS BINARY)`. El runner ha retornat **22 PASS / 2 FAIL, exit 1**, confirmant que no accepta el canvi silenciosament. El fitxer temporal s'ha restaurat; el repositori no conté la mutació.

**NO EXECUTAT:** execució del runner contra el **CLI sencer** i totes les dependències d'un checkout, MySQL 8 real/collation, PDO amb dades, dues sessions, HTTP/HMAC, proves de cobrament bancari, primera F1 manual, AEAT, SMTP, QR/PDF, PRE/PROD. Un workflow GitHub en estat `failure` i amb `steps=[]` no acredita un FAIL PHP concret. Cap prova d'entorn s'ha forçat.

**SUPERADA PARCIALMENT PER aquest increment:** la interpretació que la darrera correlació era suficient per acreditar tot l'històric d'un CHARGE. Sense merge, DDL, migracions, canvis de dades, credencials, flags, FTP o desplegament. El lot #1145 continua un diagnòstic postpagament; UC-023 global **PARCIAL / NO-GO** fins a integrar els propietaris fiscals i la font bancària real aprovada.
