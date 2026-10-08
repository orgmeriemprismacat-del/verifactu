# UC-019 / UC-001 · F-122 · cutover web USOC amb split autoritatiu — 2026-10-08

**Branca:** `fix/uc-019-usoc-web-cutover-2026-10-08`  
**Base funcional:** F-120 / PR #239

## 1. Problema

F-120 ja separa les dues obligacions fiscals USOC:

- `USOC_ALUMNE`;
- `USOC_ENTITAT`.

Però el checkout web de l'alumna encara no congelava abans de Redsys:

- l'import real que paga l'alumna;
- la diferència que assumirà l'entitat;
- el preu base;
- la identitat fiscal de l'alumna.

La pàgina USOC informativa no és el checkout. Un cop validat
`TIPUS_DESC=4 / VALID_DESC=1`, la inscripció entra pel checkout de curs
estàndard i, amb cutover actiu, per `course-intent.php`.

## 2. Decisió de disseny

No es crea un segon endpoint Redsys USOC.

`course-intent.php` continua sent la frontera HMAC del checkout de curs,
però `RedsysCoursePaymentIntentService` discrimina server-side:

- `TIPUS_DESC=1` -> Alumne PrisMa;
- `TIPUS_DESC=4` -> USOC;
- resta -> CURS normal.

Això evita que el navegador decideixi quin circuit fiscal executa.

## 3. Split econòmic autoritatiu

Nou `LegacyUsocPriceSnapshotResolver`.

A partir de `course.ID_PREU` consulta exclusivament servidor:

```text
preu.IMPORT                         -> preu base
descomptes.PREU WHERE TIPUS = 4    -> import alumna
base - alumna                       -> import entitat
```

Només accepta registres actius per data.

A més exigeix:

```text
inscripcions.A_PAGAR = preu USOC actiu
```

Si falta preu, hi ha més d'un registre actiu o els imports divergeixen,
el checkout falla tancat.

Exemple:

```text
base           = 100.00
alumna         =  75.00
entitat        =  25.00
```

El browser no pot aportar `base_amount`, `entity_amount`, billing ni
`uuid_operation`.

## 4. Creació de la intenció

Per una inscripció USOC validada:

1. es rebutja `VALID_DESC != 1`;
2. es rebutja fraccionament o pagament reprès;
3. es resol el split econòmic server-side;
4. es comprova que l'import demanat coincideix amb l'import alumna;
5. `LegacyUsocInvoicePayloadBuilder` construeix el payload fiscal alumna;
6. `UsocCommercialStager::stageStudent()` crea/reutilitza:
   - operació `USOC_ALUMNE`;
   - payer;
   - participant;
   - línia comercial;
7. es congela al snapshot:
   - `usoc.base_amount`;
   - `usoc.student_amount`;
   - `usoc.entity_amount`;
   - `operation.uuid`;
   - `operation.line_uuid`;
8. la intenció es crea com:
   - `SOURCE_TYPE=USOC_ALUMNE`;
   - `SOURCE_ID=<ID_INSCRIPCIO>`;
9. operació i intenció queden vinculades abans d'anar a Redsys.

## 5. Retry

Si la mateixa operació ja té una intenció PENDING:

- es reutilitza `UUID_INTENT`;
- es retorna el `DS_ORDER` canònic;
- es verifica:
  - IDPAG;
  - inscripció;
  - import;
  - terminal;
  - snapshot complet;
  - absència de callback;
  - estat PENDING;
  - no caducitat.

Callback existent, intent no PENDING o caducat -> 409 / reconciliació.

## 6. Identitat fiscal al checkout

La resposta USOC retorna `billing` derivat del payload server-side.

La superfície activa:

`codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php`

substitueix, quan aquest billing existeix:

- nom del titular;
- NIF;
- email;

abans de construir els paràmetres Redsys.

Per tant la identitat de la pota alumna no depèn del POST del navegador.

La còpia `web-actual` continua sent superfície legacy retirada amb 410 quan
el cutover de curs queda confirmat.

## 7. Callback i worker

No cal cap dispatcher nou.

La intenció `SOURCE_TYPE=USOC_ALUMNE` és processada per
`RedsysUsocInvoiceService`, ja registrat al
`RedsysCallbackDispatcher` del worker.

Aquest servei:

- exigeix `entity_amount` al snapshot;
- stageja/revalida F-120;
- emet la factura alumna;
- registra el cas de finançament;
- deixa la pota entitat pendent de billing explícit.

## 8. Gates

`preflight-redsys-usoc.php` exigeix ara:

- `redsys_payment_intent`;
- `redsys_callback_queue`;
- `UsocCommercialStager`;
- `LegacyUsocPriceSnapshotResolver`;
- `RedsysCoursePaymentIntentService`;
- `course-intent.php`;
- taules legacy:
  - `inscripcions`;
  - `curs`;
  - `preu`;
  - `descomptes`.

El `go-no-go-preproduction.php` inclou resolver, servei i endpoint dins
`redsys_usoc_circuit_present`.

## 9. Proves

- resolver 100/75 -> 25;
- divergència `A_PAGAR` -> 409;
- preu USOC absent o ambigu -> 409;
- checkout USOC validat crea:
  - intenció `USOC_ALUMNE`;
  - operació;
  - línia;
  - payer + participant;
- snapshot congela base/alumna/entitat;
- retry -> mateixa intenció i DS_ORDER;
- import de navegador divergent -> fail closed sense intenció/operació;
- `VALID_DESC=0` -> fail closed;
- pagament reprès -> fail closed;
- endpoint no accepta camps econòmics/fiscals USOC del client;
- checkout adopta billing server-side;
- worker conté el handler `RedsysUsocInvoiceService`;
- preflight/go-no-go exigeixen totes les dependències.

## 10. Estat

**CODI IMPLEMENTAT EN BRANCA / CI REAL PENDENT / E2E PREPRODUCCIÓ PENDENT.**

Amb F-120 + F-122, el pendent USOC deixa de ser staging/cutover de la pota
alumna i passa a ser exclusivament acceptació E2E, operació de la pota entitat
i conciliació del cicle complet.
