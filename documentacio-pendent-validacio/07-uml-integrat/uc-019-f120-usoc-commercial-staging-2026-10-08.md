# UC-019a/019b / UC-001 · F-120 · coverage comercial de doble facturació USOC — 2026-10-08

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-019.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-019/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-019/README.md).

UsocValidationDecisionService separa begin i complete de decisió; l'expedient financer conserva les obligacions alumne/entitat; la validació externa d'afiliació i la projecció WEB necessiten el seu contracte i no es dedueixen de la factura.

**Frontera funcional:** Hi ha 3 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-019 classes · contrast parcial](../../documentacio/04-casos-us/UC-019/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-019/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-019/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-019 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-019/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-019/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-019/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-019 activitats · contrast parcial](../../documentacio/04-casos-us/UC-019/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-019/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-019/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Contracte de fragment amb mètode/línia citats, no call graph exhaustiu. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

UsocValidationDecisionService separa begin i complete de decisió; l'expedient financer conserva les obligacions alumne/entitat; la validació externa d'afiliació i la projecció WEB necessiten el seu contracte i no es dedueixen de la factura.

**Correspondència amb la fitxa:** `UC19-FLOW-001`, `UC19-COMP-001`, `UC19-FISC-001`, `UC19-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-019.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

**Branca:** `fix/uc-019-usoc-commercial-staging-2026-10-08`  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. Problema

USOC és deliberadament diferent dels canals CURS/PACK/GRUP/REGAL:

- una mateixa inscripció genera una factura de la **part alumne**;
- la mateixa inscripció pot generar després una factura diferent de la
  **part entitat USOC**;
- el cobrament Redsys inicial només correspon a la part alumne;
- la factura entitat neix sense cobrament i es cobra posteriorment.

Per tant, usar simplement `INSCRIPCIO:<id>` com una única identitat comercial
faria col·lisionar dues obligacions fiscals legítimes.

## 2. Identitats comercials

### UC-019a · part alumne

```text
OPERATION_TYPE = USOC_STUDENT_INVOICE
SOURCE_TYPE    = USOC_ALUMNE
SOURCE_ID      = ID_INSC:<id>|IDPAG:<id>
IDEMPOTENCY    = UC019A|USOC_STUDENT|ID_INSC:<id>|IDPAG:<id>
```

### UC-019b · part entitat

```text
OPERATION_TYPE = USOC_ENTITY_INVOICE
SOURCE_TYPE    = USOC_ENTITAT
SOURCE_ID      = ID_INSC:<id>|IDPAG:<id>|FACT_ALUMNE:<uuid>
IDEMPOTENCY    = UC019B|USOC_ENTITY|ID_INSC:<id>|IDPAG:<id>|FACT_ALUMNE:<uuid>
```

Les dues potes comparteixen inscripció i expedient, però **no comparteixen
SOURCE_TYPE/SOURCE_ID**. Això és compatible amb F-114: una pota no bloqueja
l'altra, però una segona operació facturada de la mateixa pota sí que queda
bloquejada abans de numerar.

## 3. `UsocCommercialStager`

S'afegeix un únic servei amb dues entrades explícites:

- `stageStudent()`;
- `stageEntity()`.

Per cada pota:

1. exigeix `TIPUS_DESC=4` i `VALID_DESC=1`;
2. valida `ID_INSC`, `IDPAG`, curs i edició;
3. reconcilia base - descompte = net;
4. crea/reutilitza la `commercial_operation`;
5. crea PAYER i PARTICIPANT;
6. crea una única `commercial_operation_line`;
7. injecta al payload fiscal:
   - `uuid_operation`;
   - `lines[0].uuid_operation_line`.

### Rols

**Part alumne**
- PAYER: alumne;
- PARTICIPANT: alumne.

**Part entitat**
- PAYER: receptor fiscal USOC explícit;
- PARTICIPANT: alumne/inscripció que rep la formació.

Això evita confondre creditor/pagador amb beneficiari de la prestació.

## 4. Integració UC-019a

`RedsysUsocInvoiceService` stageja la part alumne abans de cridar
`InvoiceService`.

Si existeix un `redsys_payment_intent` per `DS_ORDER`:

- ha de ser `SOURCE_TYPE=USOC_ALUMNE`;
- el seu `IDPAG` ha de coincidir amb el snapshot;
- l'operació s'hi vincula de manera fail-closed.

La ruta CLI/legacy que només té una notificació validada continua funcionant
encara que l'intent històric no existeixi.

## 5. Integració UC-019b

`UsocEntityInvoiceService` manté les precondicions existents:

1. `usoc_financing_case` obligatori;
2. mateixa factura alumne;
3. mateix `ID_INSC/IDPAG`;
4. imports congelats;
5. billing entitat explícit.

Només després construeix el payload i stageja `USOC_ENTITY_INVOICE`.
La factura entitat continua naixent **sense payment**.

## 6. Relació amb F-114

Amb F-114 integrat a UC-001:

```text
USOC_ALUMNE op
 -> InvoiceService
 -> lock SOURCE_TYPE+SOURCE_ID
 -> sequence
 -> factura alumne
 -> operation_line_invoice_link
```

i separadament:

```text
USOC_ENTITAT op
 -> InvoiceService
 -> lock SOURCE_TYPE+SOURCE_ID
 -> sequence
 -> factura entitat
 -> operation_line_invoice_link
```

Conseqüències:

- un nou `DS_ORDER` no pot crear una segona factura alumne de la mateixa
  obligació;
- una segona entrada de factura entitat no pot crear una segona obligació
  coberta;
- la factura entitat legítima no queda bloquejada per haver facturat abans
  l'alumne.

## 7. Proves

S'han reforçat:

- `RedsysUsocInvoiceServiceTest`:
  - 1 operació alumne;
  - 1 línia comercial;
  - PAYER + PARTICIPANT;
  - `operation_line_invoice_link`;
  - operació vinculada a factura alumne.

- `UsocEntityInvoiceServiceTest`:
  - 1 operació entitat;
  - 1 línia comercial;
  - PAYER entitat + PARTICIPANT alumne;
  - link comercial-fiscal;
  - source ID inclou la factura alumne.

- `UsocEndToEndFlowTest`:
  - exactament 2 factures;
  - exactament 2 operacions comercials;
  - exactament 2 línies comercials;
  - exactament 2 links comercials-fiscals;
  - 4 parties/rol;
  - UUID de cada operació apunta a la seva factura correcta;
  - cobrament entitat posterior continua separat.

## 8. Gates

`preflight-redsys-usoc.php` i `preflight-usoc-entity.php` exigeixen:

- `commercial_operation`;
- `commercial_operation_party`;
- `commercial_operation_line`;
- `operation_line_invoice_link`;
- `UsocCommercialStager.php`.

El `go-no-go-preproduction.php` exigeix el stager tant per
`redsys_usoc_circuit_present` com per `usoc_entity_circuit_present`.

## 9. Fora d'abast d'aquest tall

### Cutover web USOC

El web actual encara no congela de manera autoritativa `entity_amount` dins
una intenció específica USOC abans de Redsys. Els scripts SIF actuals reben
aquest import explícitament.

Aquest F-120 **tanca el coverage del core SIF abans de numerar**, però no
declara acabat el cutover WEB/ECOMMERCE d'UC-019.

### Variant alumne = 0 €

La variant històrica «curs gratuït USOC» continua fora d'abast perquè el
contracte actual exigeix `student_amount > 0` i `entity_amount > 0`.
No es crea cap CHARGE de 0 € ni cap factura artificial per forçar el model.

## 9b. Auditoria incremental del 08/10/2026 (sense GitHub Actions)

- La part alumne i la part entitat mantenen **identitats comercials independents**, cosa que permet dues factures legítimes del mateix expedient i bloqueja duplicacions dins de cada pota quan s'integri F-114.
- **Correcció del binding d'intents de l'alumne:** quan existeix un `redsys_payment_intent`, `RedsysUsocInvoiceService::stageStudentPayload()` comprova ara, a més de `SOURCE_TYPE=USOC_ALUMNE` i `IDPAG`, que `EXPECTED_AMOUNT` coincideixi amb el total fiscal de l'alumne i que la moneda sigui `EUR`. Una intenció d'import o moneda diferent queda rebutjada amb **409** i es desfà el staging sense reservar numeració.
- Prova afegida: `RedsysUsocInvoiceServiceTest::testStudentInvoiceRejectsUnrelatedRedsysIntentAmountOrCurrency` per comprovar el 409 i el rollback comercial, sense crear factura.
- **Pendent de completar el contracte de vinculació:** fixar i provar semànticament `redsys_payment_intent.SOURCE_ID` per USOC (ID_INSCRIPCIO o IDPAG segons el caller real) abans del cutover del web. No s'ha imposat un format especulatiu que pugui trencar clients existents.
- **Actions no funciona:** revisió estàtica confirmada, però els tests afegits no consten executats. Cal `php -l`, MySQL 8 aïllat, E2E USOC alumne → entitat → conciliació, amb factures separades i cap duplicat.
- Continuen pendents F-114 (#225) i el cutover web USOC per poder declarar aquesta funcionalitat apta per a producció.

## 10. Estat

**CORE SIF IMPLEMENTAT EN BRANCA / DEPÈN DE F-114 PER AL BLOQUEIG CROSS-KEY /
CI REAL PENDENT / CUTOVER WEB USOC PENDENT / E2E PREPRODUCCIÓ PENDENT.**


</details>
