# UC-001 · Acceptació de preproducció i evidències — 2026-10-08

Aquest document és el gate operatiu que falta després de la candidata integrada.

**No conté secrets ni autoritza producció.**

## 1. Preconditions

Abans de provar emissió:

- candidata UC-001 desplegada en preproducció;
- migracions aplicades i inspeccionades;
- `SIF_ENV=preproduction`;
- emissor real de preproducció configurat, sense placeholder;
- identitat `SistemaInformatico` completa;
- HMAC intern configurat;
- rols d'escriptura configurats;
- BD SIF i BD llegat accessibles;
- `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1`;
- `SIF_UC007_QUERY_ENABLED=1`;
- cua/worker AEAT en mode de proves;
- directori privat d'evidències disponible.

## 2. Gates no mutatius previs

Conservar stdout, exit code, data/hora i commit desplegat.

### P-01 · preflight d'emissió

```bash
php sif/scripts/preflight-invoice-issue.php
```

Esperat:

- exit 0;
- `ok=true`;
- HMAC/path/rol/emissor/SIF = true;
- totes les taules UC-001 = true;
- `fiscal_chain_state_seeded=true`;
- `legacy_invoice_mutation_guard_enabled=true`;
- `legacy_invoice_query_protection_enabled=true`;
- `legacy_invoice_cutover_consistent=true`.

### P-02 · go/no-go global

```bash
php sif/scripts/go-no-go-preproduction.php
```

Si el resultat global continua `NO-GO` per un altre UC, conservar la llista de checks fallits i **no atribuir-los a UC-001** sense evidència.

## 3. Evidència mínima per cada cas

Per cada prova guardar:

1. identificador/correlation id;
2. request sanititzat sense secrets;
3. HTTP status/resposta;
4. `UUID_FACTURA` i `NUM_VISIBLE` quan existeixin;
5. files rellevants de `factura`;
6. `factura_linia`;
7. `factura_registres` + `HASH_FACT/HASH_FACT_ANT`;
8. `factura_registre_control`;
9. `fiscal_sequence`;
10. `fiscal_chain_state`;
11. `fiscal_queue`;
12. `fact_rels`;
13. `commercial_operation` i `operation_line_invoice_link` quan apliqui;
14. `payment_transaction/payment_allocation` quan apliqui;
15. `operational_event`;
16. `sif_audit_event`;
17. estat dels documents/AEAT posteriors, sense confondre'ls amb el commit d'emissió.

## 4. Matriu E2E UC-001

### E2E-001 · emissió nominal

Entrada autoritativa F1 exempta amb dades completes.

Esperat:

- 200/OK;
- un únic `UUID_FACTURA`;
- número de l'any d'expedició real;
- `factura`, línies, registre, control i cua creats;
- snapshot fiscal central persistent;
- cap `aeat_fields/aeat_header` aportat pel caller;
- events d'auditoria presents.

### E2E-002 · reintent exacte

Repetir exactament K + payload.

Esperat:

- mateix UUID i número;
- `idempotency_reused=true`;
- cap increment de `fiscal_sequence`;
- cap segon registre fiscal;
- audit event de REUSED.

### E2E-003 · mateixa K, payload diferent

Canviar receptor, total o línia mantenint K.

Esperat:

- 409;
- factura original immutable;
- cap seqüència consumida.

### E2E-004 · any fiscal manipulat

Enviar `year` diferent de l'any actual Europe/Madrid.

Esperat:

- 422 abans de numerar;
- cap factura/registre;
- seqüència intacta.

### E2E-005 · edició acadèmica antiga

Facturar una matrícula d'edició d'un any anterior.

Esperat:

- `ANY_FACT` = any d'expedició;
- text/detall conserva any acadèmic;
- número visible usa l'any fiscal actual.

### E2E-006 · operació comercial ja coberta, nova K

Amb `uuid_operation` ja vinculada a F1, enviar nova K.

Esperat:

- 409 abans de numerar;
- F1 continua única;
- seqüència intacta.

### E2E-007 · dues operacions, mateix origen comercial

A i B comparteixen `SOURCE_TYPE/SOURCE_ID`; A ja està facturada.

Esperat en B:

- 409;
- cap nova factura;
- `UUID_FACTURA` de B continua NULL;
- seqüència intacta.

### E2E-008 · línia comercial d'una altra operació

`uuid_operation=A`, `uuid_operation_line` de B.

Esperat:

- 409 + rollback;
- cap factura/registre/link.

### E2E-009 · import comercial divergent

`commercial_operation_line.NET_AMOUNT` diferent del total fiscal de la línia.

Esperat:

- 409 + rollback complet.

### E2E-010 · payment inicial correcte

Factura amb payment inicial real i `movement_date` estable.

Esperat:

- una factura;
- un payment;
- una allocation exacta;
- retry exacte recupera els mateixos UUID;
- estat cobrament coherent.

### E2E-011 · payment sense movement_date

Esperat:

- 422;
- cap factura, payment, registre ni seqüència consumida.

### E2E-012 · factura emesa sense payment + cobrament posterior

No reenviar `issueInvoice(K)` afegint payment.

Esperat:

- canvi de payload sota K -> 409;
- el cobrament real posterior s'ha de registrar per UC-002.

### E2E-013 · identitat AEAT server-side

Preproducció amb identitat AEAT completa.

Esperat:

- `FiscalSnapshotFactory` congela identitat runtime;
- `Aeat\\FiscalMapper` genera registre oficial;
- NIF emissor i `SistemaInformatico` coincideixen amb configuració servidor;
- caller no pot injectar-los.

### E2E-014 · caller intenta injectar AEAT natiu

Enviar `aeat_fields`, `aeat_header` o `aeat`.

Esperat:

- 422 abans de numerar.

### E2E-015 · cadena fiscal

Emetre F1 i F2 consecutives.

Esperat:

- `FISCAL_ORDER` correlatiu;
- F2 enllaça hash/control anterior;
- no hi ha salts causats per intents rebutjats.

### E2E-016 · edició llegada d'una factura SIF

Des de `alumnes-factura.php`, intentar editar una factura coberta pel SIF.

Esperat:

- endpoint llegat retorna 409;
- cap mutació llegada;
- la consulta UC-007 estava disponible.

### E2E-017 · anul·lació llegada d'una factura SIF

Esperat:

- 409;
- cap “anul·lació” directa llegada;
- la correcció fiscal ha d'anar pel circuit UC-005/74/75/76 corresponent.

### E2E-018 · SIF no consultable durant mutació llegada

Simular indisponibilitat del servei intern mentre el guard està actiu.

Esperat:

- 503/fail-closed;
- **mai** continuar la mutació llegada.

### E2E-019 · rectificativa d'any posterior

Factura original d'any N; rectificativa emesa a N+1.

Esperat:

- original manté número/any;
- rectificativa usa sèrie R de N+1;
- relació fiscal apunta correctament a l'original.

### E2E-020 · històric

Importar una factura històrica pel servei de migració, no per `InvoiceService`.

Esperat:

- conserva número/any/data originals;
- estat HISTORICAL / NO_VERIFACTU;
- no consumeix seqüència d'emissió nova.

## 5. Criteris de PASS UC-001

UC-001 pot passar de `CORE_IMPLEMENTED` a `VERIFIED_PREPRODUCTION` només quan:

- P-01 és verd;
- els E2E aplicables 001–020 tenen evidència conservada;
- cap cas rebutjat consumeix seqüència/cadena;
- cap mutació llegada pot modificar factura SIF;
- no hi ha regressió atribuïble a UC-001 a la suite PHP/MySQL;
- les divergències d'altres UC estan identificades separadament.

## 6. Criteris que continuen fora de l'aprovació UC-001

Aprovar UC-001 **no** acredita automàticament:

- staging comercial universal de pack/grup/regal/USOC/manual;
- worker Redsys i fencing;
- acceptació AEAT externa completa;
- PDF/QR/XML de tots els casos;
- producció.

## 7. Resultat actual

**CANDIDATA PREPARADA. EVIDÈNCIA DE PREPRODUCCIÓ NO EXECUTADA EN AQUESTA AUDITORIA. PRODUCTION NO-GO.**
