# UC-016 / UC-001 · F-118 · staging comercial fiscal de GRUP — 2026-10-08

**Branca:** `fix/uc-016-group-commercial-staging-2026-10-08`  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. Problema

El circuit Redsys de GRUP podia arribar a `InvoiceService` amb una nova
`idempotency_key` per cada `DS_ORDER`, però sense `uuid_operation`.

Això permetia que dos ordres Redsys diferents sobre el mateix `IDPAG`
intentessin emetre dues factures fiscals del mateix grup.

## 2. Semàntica fiscal

El builder actual de GRUP emet la **factura completa de l'obligació del grup**:

- una línia per participant/inscripció;
- total = suma de totes les línies;
- receptor = responsable del grup.

Per tant, la identitat fiscal no és cada cobrament/fracció, sinó:

```text
GRUP_INVOICE + IDPAG
```

Exemple:

```text
SOURCE_TYPE = GRUP_INVOICE
SOURCE_ID   = IDPAG:950
IDEMPOTENCY = UC016|GROUP_INVOICE|IDPAG:950
```

Si hi ha cobraments posteriors/fraccionats, han d'anar contra la factura
existent mitjançant el circuit de cobrament (UC-002), no crear una factura nova.

## 3. `GroupInvoiceCommercialStager`

Després de reconstruir el snapshot legacy i abans de `InvoiceService`:

1. valida responsable, items i cardinalitat de línies;
2. crea/reutilitza una `commercial_operation` única per IDPAG;
3. crea/revalida el responsable com a `PAYER`;
4. crea/revalida cada participant com a `PARTICIPANT`;
5. crea una línia comercial per línia fiscal;
6. comprova base, descompte i net;
7. retorna el payload enriquit amb:
   - `uuid_operation`;
   - `lines[n].uuid_operation_line`.

No es fa matching per posició d'entrada: cada línia fiscal es resol per
`source_id = ID_INSCRIPCIO` i exigeix una coincidència única al snapshot.

## 4. Transaccionalitat

El staging comercial s'executa en una transacció pròpia abans de l'emissió.

Si el staging falla, no queda graph comercial parcial.

Si l'emissió fiscal falla després, l'operació queda preparada i pot ser
reutilitzada en un retry.

Això és intencionat: la identitat comercial existeix abans de reservar número
fiscal.

## 5. Reintents i doble ordre

### Mateix DS_ORDER

El mateix payload fiscal conserva la mateixa K Redsys i reutilitza la factura.

L'operació comercial ja vinculada a la mateixa factura no impedeix el retry.

### DS_ORDER diferent, mateix IDPAG

La K fiscal canvia, però `uuid_operation` continua sent la mateixa.

- amb F-114 integrat: 409 **abans de numerar**;
- sense F-114, `linkInvoice()` detecta el conflicte dins la transacció fiscal
  i el segon graph fa rollback.

En tots dos casos no queda una segona factura.

## 6. Línies i participants

Per cada participant:

- party key: `legacy-inscription:<ID>`;
- producte: CURS;
- edició: `ANY/MES`;
- import net = total de línia fiscal;
- `commercial_operation_line` materialitzada explícitament a
  `factura_linia`.

El responsable del grup es conserva com a payer independent dels participants.

## 7. Proves

S'ha ampliat `RedsysGroupInvoiceServiceTest` per demostrar:

- 1 operació comercial;
- 1 responsable + 2 participants;
- 2 línies comercials;
- 2 `operation_line_invoice_link`;
- replay del mateix ordre idempotent;
- segon DS_ORDER sobre el mateix IDPAG -> 409;
- després del conflicte:
  - 1 factura;
  - 1 registre fiscal;
  - 1 job fiscal;
  - `LAST_NUM=1`.

També s'ha creat `RedsysGroupPreflightScriptTest`.

## 8. Gates

`preflight-redsys-group.php` exigeix:

- `commercial_operation`;
- `commercial_operation_party`;
- `commercial_operation_line`;
- `operation_line_invoice_link`;
- `GroupInvoiceCommercialStager.php`.

El go/no-go global inclou el stager dins `redsys_group_circuit_present`.

## 9. Límit important: checkout GRUP

Aquest tall **no afirma que el checkout web de GRUP ja estigui migrat al SIF**.

Les superfícies legacy encara utilitzen el callback Redsys antic i no creen
una intenció SIF autoritativa abans de sortir cap a Redsys.

Per tant:

- **risc fiscal de doble factura:** cobert pel staging + F-114;
- **risc de doble cobrament/cutover del checkout GRUP:** pendent del UC del canal.

Aquesta distinció s'ha de mantenir a la documentació i al go/no-go.

## 10. Estat

**CODI IMPLEMENTAT EN BRANCA / CI REAL PENDENT / CUTOVER WEB GRUP PENDENT.**
