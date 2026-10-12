# UC-014 — verificació E2E del checkout PAY després de #684

**Data:** 2026-10-12 · **Estat:** PENDENT D'EXECUCIÓ / NO-GO d'activació, independentment de l'estat de merge.  
**Base:** PR #684 integrada a `main`. Aquesta fitxa diferencia proves de codi, MySQL i Redsys sandbox; **no afirma que cap pagament real s'hagi provat**.

## Precondicions

- Fer-ho exclusivament a PAY-DEV o PAY-PRE amb Redsys **sandbox**, comerç i terminal de proves, secrets privats per entorn, i còpies netes/consistents de `sif_dev` + la BD web/legacy corresponent. No usar producció ni informació personal real.
- Confirmar `SIF_ENV`, `REDSYS_GATEWAY_URL`, `REDSYS_TERMINAL`, `REDSYS_MERCHANT_CODE`, claus de signatura, `SIF_INTERNAL_API_BASE_URL`, autenticació HMAC, `SIF_REDSYS_CALLBACK_URL`, hosts esperats, PHP `pdo_mysql` i els workers de Redsys/SIF.
- Capturar `git rev-parse HEAD`, host i hora UTC, només referències de test i hashes; no desar PAN, claus, signatures, DNI, correus ni MerchantParameters en evidències.
- Les flags `0/0`, `1/0`, `0/1`, `1/1` s'han de comprovar en entorns aïllats sense ordres pendents que puguin anar a producció.

## Suites reproduïbles abans de la passarel·la

```bash
php sif/tests/run-uc014-tests.php
php sif/tests/run-pay-domain-tests.php
node web/tests/pay_domain_release_test.cjs
```

Anotar PASS/FAIL i sortida completa depurada de secrets. GitHub Actions sense jobs/steps reals **no equival a PASS**. Repetir la prova de concurrència amb **dues connexions MySQL 8 independents**; tests seqüencials de reintent no la substitueixen.

## Matriu sandbox obligatòria

| ID | Cas / estímul | Evidència i condició de PASS |
| --- | --- | --- |
| E2E-01 | Formulari canònic, token HMAC vàlid, pagament complet | POST PAY → una intenció i `DS_ORDER` SIF; Redsys sandbox rep import/terminal exactes, `MerchantURL=/api/redsys/callback.php` del mateix host; callback signat → una notificació validada → un job → un `UUID_PAYMENT`, factura fiscal i assignacions quadrades |
| E2E-02 | Doble clic real + dos POST simultanis de la mateixa inscripció | Una única intenció pendent, `DS_ORDER` i import idèntics, sense doble càrrec o doble factura; exercir dues connexions MySQL |
| E2E-03 | Reintent de pàgina abans d'arribar el callback | Mateix `UUID_INTENT` i `DS_ORDER` mentre import, IDPAG, terminal i snapshot no canvien |
| E2E-04 | Import/fracció o terminal alterats entre POST | Rebuig controlat sense cap ordre addicional; cap factura ni CHARGE nou |
| E2E-05 | Token HTML caducat, intent SIF caducat, callback signat tardà | Formulari invàlid rebutjat; intent no reactivat; autorització tardana `REVIEW`, incident traçat i **zero job fiscal automàtic** |
| E2E-06 | Intent existent amb `STATUS=REVIEW` abans del primer callback (regressió) | Callback autoritzat i replay queden a `REVIEW`, una notificació, un incident, **zero job, zero factura, zero cobrament**. Cal la correcció posterior a #684 |
| E2E-07 | Callback duplicat, canvi de signatura, import inesperat, resposta KO | Duplicat idempotent; dades divergents rebutjades; KO no genera factura; worker replay sense nous assentaments |
| E2E-08 | Primera fracció, següents fraccions i cobrament sobre factura prèvia | Factura només pel descobert segons #655; un CHARGE per cobrament, assignació per factura/línia/inscripció; `UUID_PAYMENT` i fons quadrats |
| E2E-09 | Alumne PrisMa validat, USOC afiliació i finançament propi | Diferenciar pagadors i cobertura, cap factura USOC falsa; dades del navegador no autoritzen import ni fiscalitat |
| E2E-10 | Ordre legacy encara en drenatge: flags `1/0` | Checkout nou retorna 503 **abans d'intent**; callback de l'ordre legacy anterior continua per la seva ruta antiga verificada, sense reenviar-la al SIF |
| E2E-11 | Flags `0/1` i `1/1` | `0/1`: 503 per inconsistència. `1/1`: només ordres noves SIF; activar-ho **després** de certificar que no resten callbacks legacy en vol |
| E2E-12 | Fallada del worker a mig procés, reexecució i rollback | Cap factura/cobrament/fons duplicats; incidència i cua coherents; migració/sincronització legacy acreditada; no marcar `PROCESSED` sense UUID d'operacions |

## Evidència mínima per ordre (sense PII)

- Valor de `DS_ORDER` de prova (o hash), `UUID_INTENT`, import decimal i terminal; fila `redsys_payment_intent`: `STATUS`, `EXPIRES_AT`.
- Fila `redsys_notifications`: `STATUS`, `RESPONSE_CODE`, resultat de signatura. Fila `redsys_callback_queue`: `STATUS`, `UUID_FACTURA`, `UUID_PAYMENT`; traça del worker.
- Comptatge de `factura`, `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `notification_outbox`, `errors_verifactu`; quadratura decimal exacta i nombres esperats abans/després del replay.
- Per una ordre legacy en drenatge: data d'origen, flag i callback **legacy** utilitzat; no barrejar-la amb l'esquema SIF nou.
- Per al PDF/QR i enviament AEAT, registrar la seva pròpia verificació fiscal, separada de l'èxit de Redsys.

**Criteri GO:** totes les proves aplicables amb evidència, sense errors oberts bloquejants, concurrència real de MySQL, sandbox verificat i preflight de desplegament PAY-DEV/PAY-PRE. Fins aleshores: **NO-GO**.
