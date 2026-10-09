# UC-002 — Reconciliació amb el main actual (2026-10-05)

## 1. Objectiu

Revalidar **UC-002 — registrar un cobrament sobre una factura existent** després de l’evolució de `main`, evitant reintroduir el pont legacy que la PR #167 havia implementat abans del refactor global de `/alumnes/pagaments/`.

Base revisada: `main@fb658d88098693ab7bd99aa7f141686f0b7d8737`.

## 2. Decisió de reconciliació

La implementació original de la PR #167 ha quedat **superada funcionalment** pel refactor SIF integrat posteriorment a `main` (especialment el nou workspace de pagaments).

Per tant, **no s’han de mantenir dues vies de cobrament paral·leles**.

S’han descartat de la diferència final de la PR els artefactes antics específics del pont UC-002:

- `SifExistingInvoicePaymentAccess.php`;
- `Uc002LegacyInvoiceSelectorResolver.php`;
- `Uc002LegacyPaymentProjectionApplier.php`;
- `Uc002SifPaymentRenderer.php`;
- `ajax/alumnes/sifPagamentFactura.php`;
- `ajax/alumnes/sifPagamentFacturaToken.php`;
- serveis `ExistingInvoice*` creats per aquell pont;
- runner i proves que exigien explícitament aquella arquitectura;
- modificacions transversals a `TransactionRunner`, `PaymentService`, `ManualPaymentService` i `ManualPaymentPayloadBuilder` que ja no són necessàries per UC-002.

Aquesta decisió evita codi mort, dobles punts de mutació, contractes contradictoris i regressions sobre el refactor actual de pagaments.

## 3. Flux canònic actual

El flux UC-002 queda cobert pel runtime actual de `main`:

1. la intranet cerca la factura SIF des de `/alumnes/pagaments/`;
2. es carrega el detall econòmic de la factura;
3. `SifPaymentWorkspace` determina si el cobrament es pot executar o s’ha de derivar;
4. si és un cobrament admissible sobre una factura existent, la intranet construeix el payload SIF;
5. `SifInternalApiClient::registerPayment()` envia la mutació signada;
6. `/api/payments/register.php` autentica, comprova rols i crea el context d’auditoria;
7. `PaymentActionGateway` registra la traça de l’operació;
8. `PaymentService::registerPaymentInTransaction()` aplica idempotència, conciliació de referència externa i persistència;
9. `PaymentRepository` registra `payment_transaction`, `payment_allocation` i actualitza `ESTAT_COBRAMENT`;
10. la intranet rellegeix la factura i refresca el workspace.

## 4. Regles funcionals verificades al codi actual

El flux actual conserva les regles necessàries:

- **factura SIF existent** → `registerPayment()`, no emissió d’una factura nova;
- **factura emesa abans del cobrament** → el cobrament s’imputa a aquella mateixa factura;
- **TPV / Redsys** → requereix conciliació prèvia i no entra pel cobrament manual;
- **excés sobre el pendent** → es bloqueja i es deriva a **UC-104**;
- **reassignació o repartiment** → es deriva a **UC-105**;
- **factura rectificada / família fiscal** → es deriva a **UC-05**;
- **compensació amb saldo** → utilitza el flux específic de crèdit;
- **pagament parcial / fraccionat** → conserva la relació amb la inscripció corresponent;
- **referència externa** → es reutilitza/valida per evitar duplicats econòmics;
- **idempotència** → es valida abans de crear el moviment;
- **auditoria** → la mutació passa per `PaymentActionGateway`;
- **permisos** → la intranet exigeix sessió, mateix origen i permís d’edició; l’API interna torna a validar rols;
- **factures rectificatives** → no admeten un cobrament aïllat que ignori la família fiscal.

## 5. Problemes detectats durant la sincronització i resolts

La primera fusió mecànica de la PR amb el `main` modern va exposar problemes reals:

1. `PaymentService.php` havia quedat sintàcticament corrupte per solapament de dos refactors.
2. El pont antic cridava `registerExistingInvoicePayment()`, però el client reconciliat ja seguia el contracte general `registerPayment()`.
3. `/api/payments/register.php` i les proves de la PR descrivien arquitectures diferents.
4. Hi havia variables JS, endpoints i serveis afegits que ja no eren utilitzats pel workspace actual.
5. `.github/workflows/sif-tests.yml` contenia un bloc de lint UC-002 duplicat.
6. `sif/config/sif.php` havia quedat amb una clau `payment_signed_path` duplicada.

La resolució final és **no transportar aquests canvis runtime** sobre `main`: la PR queda reconciliada documentalment amb el flux canònic actual.

## 6. Verificació

### Verificat

- la branca incorpora el `main` actual;
- no queda cap divergència runtime específica d’UC-002 respecte de `main`;
- desapareixen els fitxers morts i els contractes duplicats de la versió anterior;
- la PR continua documentant la traçabilitat de la reconciliació.

### CI

Els GitHub Actions disparats durant la revisió han finalitzat com a `failure` **sense executar cap step**. Per tant, aquests resultats no constitueixen una fallada de test del codi i no permeten validar la suite des de GitHub Actions en aquesta execució.

### Pendent

- executar la suite normal quan l’entorn CI torni a executar jobs;
- E2E/preproducció amb una factura existent real;
- prova específica d’una factura `EMESA_ABANS_COBRAMENT`;
- prova de retry idempotent amb la mateixa referència/command;
- prova de bloqueig d’excés i derivació UC-104;
- conservar l’evidència de preproducció.

## 7. Estat final

**UC-002 queda reconciliat amb el main actual sense introduir una segona arquitectura de pagaments.**

La implementació autoritativa és la del workspace SIF de `/alumnes/pagaments/` ja present a `main`. Aquesta PR conserva la traçabilitat de l’auditoria i deixa pendents únicament les evidències d’execució/E2E que requereixen entorn.
