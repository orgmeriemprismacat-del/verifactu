# UC-001 · Revalidació exhaustiva contra `main` — 2026-10-07

**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Base de la branca:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**Branca de correcció:** `fix/uc-001-f112-single-fiscal-mapper-2026-10-07`  
**PR:** #207  
**Objectiu:** reconciliar UC-001 després de #178, #186 i #187 i tancar la incompatibilitat F-112 sense arrossegar els canvis amplis de #180.

## 1. Estat executiu

| Dimensió | Documentat | Implementat | Verificat | Pendent |
| --- | --- | --- | --- | --- |
| Emissió/reús transaccional | Sí | Sí | Sí històricament | Preproducció real |
| Idempotència payload complet | Sí | Sí | Sí | Coverage entre claus diferents |
| Numeració/cadena/registre/control/cua | Sí | Sí | Sí | Acceptació d'entorn |
| Payment inicial estable | Sí | Sí | Sí | Cap dins UC-001 |
| Operació comercial → factura | Sí | Sí quan hi ha `uuid_operation` | Sí | Universalitzar callers |
| Línia comercial → línia fiscal | Sí | Sí | Sí #178 | Universalitzar callers |
| Mapper fiscal central | Sí | Sí #186 | Sí al head de #186 | Integració final #207 |
| F-112 doble mapper | Sí | Corregit a #207 | **CI INCONCLUSIU: jobs fallen abans d'executar passos** | No fusionar fins tenir execució real |
| UI consulta factura | Sí | Sí | Inspecció de codi | Cutover/preprod |
| UML/classes/seqüències/activitats | Sí | — | Reconciliats 07/10 | Render/acceptació formal |
| Producció | Criteris definits | No acreditada | No | **NO-GO** |

## 2. Troballa F-112

Després de la integració de #186 i #187 coexistien dues capes de mapping AEAT:

1. `InvoiceService::issueInvoice()` executava `Service\AeatFiscalMapper::sealAndMap()`.
2. `InvoiceRepository::createInvoiceGraph()` executava el pipeline nou `FiscalSnapshotFactory -> Aeat\FiscalMapper -> RegistrationSnapshot`.

El pipeline central #186 prohibeix explícitament `aeat_fields`, `aeat_header` i `aeat` al payload comercial. El mapper intermedi, en canvi, podia afegir `aeat_fields/aeat_header` quan la identitat runtime era completa. En PREPRODUCTION/PRODUCTION això podia convertir-se en una incompatibilitat de runtime.

### Resolució a PR #207

`InvoiceService` deixa d'executar `Service\AeatFiscalMapper::sealAndMap()`.

El pipeline canònic passa a ser:

```text
InvoicePayloadValidator
    -> InvoiceService
    -> InvoiceRepository
    -> FiscalSnapshotFactory
    -> Aeat\FiscalMapper
    -> RegistrationSnapshot
    -> RecordFactory
    -> factura_registres / fiscal_queue
```

El caller no construeix cap arbre AEAT natiu.

## 3. Prova específica afegida

`IssueInvoiceTest::testQualifiedEnvironmentBuildsOfficialSnapshotServerSide`

Escenari:

- `SIF_ENV=preproduction`;
- NIF/nom emissor configurats;
- nom, ID, versió i instal·lació del SIF configurats;
- payload comercial sense `aeat_fields` ni `aeat_header`.

Verifica:

- emissió correcta;
- `RegistroAlta`;
- `ObligadoEmision.NIF` server-side;
- `SistemaInformatico.IdSistemaInformatico` server-side;
- `fiscal_snapshot` persistent;
- SHA-256 del snapshot;
- absència d'`aeat_fields` i `aeat_header` al payload fiscal persistent.

Aquesta prova és el gate mínim que faltava per demostrar que el pipeline central funciona també amb identitat completa d'un entorn qualificat.

## 4. Estat de F-109, F-110 i F-111

### F-109 — assembler fiscal transversal

**SUPERSEDIT / RESOLT AL CORE per #186.**

Existeixen:

- `sif/src/Aeat/FiscalSnapshotFactory.php`;
- `sif/src/Aeat/FiscalMapper.php`;
- `sif/src/Aeat/RegistrationSnapshot.php`.

El deute ja no és “crear un assembler”, sinó validar-ne l'execució E2E amb configuració real de preproducció.

### F-110 — `aeat_fields => null`

**VERIFICAT històricament a #178 i supersedit pel contracte #186.**

El contracte actual és més fort: qualsevol estructura AEAT nativa aportada pel caller és invàlida.

### F-111 — coherència operació/línia/import

**IMPLEMENTAT I VERIFICAT a #178.**

`InvoiceRepository` bloqueja `commercial_operation_line`, comprova `UUID_OPERATION` i `NET_AMOUNT`, i desfà la transacció davant divergència.

## 5. PHP/JS real per superfície

### 5.1. `/api/factures/issue.php`

Frontera interna servidor-servidor. POST signat, autenticació/anti-replay, scope i policy. No hi ha JS públic que hagi de construir un payload fiscal natiu.

### 5.2. `alumnes-factura.php`

A 07/10 carrega només:

`/js/alumnes-factura.js?ver=1.5`

La consulta SIF read-only, documents, relacions i fallback llegat estan consolidats al mateix JS. `alumnes-factura-sif.js` ja no es carrega.

Les mutacions llegades continuen passant per:

- sessió;
- rol;
- same-origin/AJAX;
- `SifLegacyInvoiceMutationGuard`.

El bloqueig efectiu depèn de `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1` i `SIF_UC007_QUERY_ENABLED=1`, que s'han d'acreditar a preproducció.

### 5.3. UC-004, Redsys i manual

Tots convergeixen a `InvoiceService`, però UC-004 i Redsys mantenen fronteres específiques. La centralització AEAT no autoritza a saltar-se els seus contracts de negoci.

## 6. Documentació reconciliada a PR #207

Actualitzats:

- `documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md`;
- `uc-001-emetre-o-reutilitzar-factura.md`;
- `uc-001-classes-actual-final.md`;
- `uc-001-sequencies-actual-final.md`;
- `uc-001-activitats-superficies-actual-final.md`;
- `uc-001-inventari-codi-php-js-actual-final-2026-10-02.md`;
- README/matriu de traçabilitat associats.

Els documents del 02–04/10 es mantenen com a historial, però aquesta revalidació és la fotografia canònica més recent.

## 7. Pendent real després de F-112

1. Restablir/obtenir una execució CI real del head final de #207. Els runs del 07/10 fallen en 3–5 segons, els jobs no exposen cap pas executat i els logs no estan disponibles; el mateix patró apareix simultàniament en una branca UC-016 no relacionada. Es classifica com a **CI_BLOCKED / NO TEST EXECUTION EVIDENCE**, no com a regressió funcional demostrada.
2. Acceptació E2E de PREPRODUCTION amb configuració runtime real.
3. Regla d'any fiscal separada de l'any acadèmic per tots els builders/callers.
4. Coverage comercial global entre claus idempotents diferents per una mateixa obligació.
5. Operació i línies comercials autoritatives per pack, grup, regal, USOC, manual i altres variants.
6. Activar/provar el cutover de mutacions llegades.
7. Tancar els deutes Redsys adjacents al seu UC, especialment fencing fort.
8. Evidència externa AEAT/documental abans de producció.

## 8. Criteri de tancament

### Auditoria/documentació

**RECONCILIADA 07/10**, condicionada només a actualitzar el resultat final del CI #207 quan acabi.

### Implementació core

**IMPLEMENTADA**, amb F-112 corregit a la branca #207.

### Verificació

**CI_BLOCKED / INCONCLUSIU.** Els workflows del head final #207 acaben en `failure`, però els jobs no mostren cap step i els logs retornen 404; una branca UC-016 no relacionada presenta el mateix patró al mateix moment. Per tant, no hi ha evidència que la suite PHP/MySQL hagi arribat a executar-se. No convertir aquesta línia a PASS ni a FAIL funcional fins disposar d'una execució real.

### Preproducció/producció

**NO-GO** fins a tenir evidència E2E de l'entorn i tancar els deutes transversals enumerats a §7.

**Regla de lectura:** documentat ≠ implementat; implementat ≠ verificat; CI verd ≠ acceptació de preproducció; preproducció ≠ autorització de producció.
