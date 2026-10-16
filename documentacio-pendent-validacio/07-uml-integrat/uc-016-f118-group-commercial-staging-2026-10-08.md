# UC-016 / UC-001 · F-118 · staging comercial i cutover Redsys de GRUP — 2026-10-08

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-016.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-016/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-016/README.md).

GroupInvoiceCommercialStager prepara obligació, participants i receptor; el servei d'intenció conserva el snapshot de grup; el rebut confirmat es distribueix segons cobertura i fons; el suport a receptors plurals continua separat de monoreceptor.

**Frontera funcional:** Hi ha 4 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-016 classes · contrast parcial](../../documentacio/04-casos-us/UC-016/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-016/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-016/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-016 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-016/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-016/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-016/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-016 activitats · contrast parcial](../../documentacio/04-casos-us/UC-016/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-016/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-016/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

GroupInvoiceCommercialStager prepara obligació, participants i receptor; el servei d'intenció conserva el snapshot de grup; el rebut confirmat es distribueix segons cobertura i fons; el suport a receptors plurals continua separat de monoreceptor.

**Correspondència amb la fitxa:** `UC16-FLOW-001`, `UC16-COMP-001`, `UC16-FISC-001`, `UC16-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-016.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

**Branca:** `fix/uc-016-group-commercial-staging-2026-10-08`  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. Problema

GRUP tenia dues mancances diferents:

1. el payload fiscal arribava a `InvoiceService` sense una identitat
   `commercial_operation` autoritativa;
2. el checkout web continuava creant Redsys pel circuit legacy i enviava el
   callback a `realitzaPagamentGrupAutomatic.php`.

A més, el grup pot pagar-se en diverses fraccions. Aplicar el patró de CURS
“una operació per pagament” hauria estat incorrecte perquè
`LegacyGroupInvoicePayloadBuilder` factura **tota l'obligació del grup**.

## 2. Semàntica correcta

### Obligació fiscal

Una sola obligació/factura:

```text
GRUP_INVOICE + IDPAG
```

Exemple:

```text
SOURCE_TYPE = GRUP_INVOICE
SOURCE_ID   = IDPAG:950
IDEMPOTENCY = UC016|GROUP_INVOICE|IDPAG:950
```

La factura conté una línia per participant i el receptor és el responsable del
grup.

### Esdeveniments de cobrament

Cada estat pendent pot generar una intenció Redsys:

```text
GRUP + IDPAG + PAID_BEFORE
```

Exemple:

```text
SOURCE_TYPE = GRUP
SOURCE_ID   = IDPAG:950|PAID_BEFORE:8000
```

Conseqüències:

- **cutover inicial:** si `paid_before > 0` i la `commercial_operation` encara no té factura SIF, el checkout retorna 409 i exigeix reconciliació/migració dels cobraments previs;
- després de la primera factura SIF, `paid_before` ja prové de cobraments projectats des del SIF i sí que pot obrir noves fraccions;
- mateix estat + mateix import -> mateixa intenció;
- mateix estat + import diferent -> 409;
- callback validat però legacy encara no avançat -> 409;
- quan el legacy reflecteix el cobrament anterior, un nou `PAID_BEFORE`
  permet la següent fracció;
- totes les fraccions apunten a la mateixa factura.

## 3. Staging comercial de la factura

`GroupInvoiceCommercialStager`:

1. valida responsable, participants, imports i cardinalitat;
2. crea/reutilitza una `commercial_operation` per IDPAG;
3. crea el responsable com a `PAYER`;
4. crea cada alumne com a `PARTICIPANT`;
5. crea una `commercial_operation_line` per participant;
6. resol cada línia per `ID_INSCRIPCIO`, no per confiança cega en l'ordre
   d'entrada;
7. injecta:
   - `uuid_operation`;
   - `lines[n].uuid_operation_line`.

El legacy de GRUP guarda principalment el preu final `A_PAGAR`. Quan no
existeix un snapshot explícit de preu base/descompte, el SIF **no inventa**
un descompte separat: factura l'import autoritatiu disponible.

## 4. Checkout server-side

S'afegeix `RedsysGroupPaymentIntentService`.

El navegador només pot enviar:

- `IDPAG`;
- import que vol cobrar ara;
- terminal.

El SIF:

1. recarrega responsable, participants, cursos i imports des de la BD legacy;
2. construeix el payload complet de factura;
3. stageja operació/parties/línies;
4. calcula:
   - total de l'obligació;
   - `paid_before`;
   - pendent;
5. rebutja import > pendent o grup ja pagat;
6. rebutja un `paid_before > 0` preexistent si encara no hi ha factura SIF vinculada;
7. crea/reutilitza la intenció per `IDPAG + PAID_BEFORE`;
8. congela al snapshot:
   - `operation.uuid`;
   - `items[n].operation_line_uuid`;
   - total/paid/pending;
9. retorna també el responsable fiscal autoritatiu.

Per tant nom, NIF, email, total i estat pagat ja no depenen del POST del
browser quan el cutover GRUP és actiu.

## 5. Frontera HMAC

Nou endpoint:

`POST /api/redsys/group-intent.php`

Garanties:

- `InternalApiAuthenticator`;
- anti-replay via `internal_api_request`;
- rol `PAYMENT_CHANNEL`;
- connexió SIF + legacy al servidor;
- el caller **no pot aportar snapshot ni billing**.

Nou path de configuració:

`redsys_group_intent_signed_path`.

Clients HMAC:

- `pay-prisma-cat-canvis-verifactu/inc/SifRedsysGroupIntentClient.php`;
- `web-actual/inc/SifRedsysGroupIntentClient.php`.

## 6. Cutover web

Les dues superfícies
`pagina_efectuar_pagament_grup_automatic.php`:

- detecten `TIPUS_INSC=G`;
- amb `SIF_REDSYS_GROUP_CUTOVER_ENABLED=1` creen la intenció SIF;
- utilitzen:
  - DS_ORDER retornat pel SIF;
  - import retornat pel SIF;
  - responsable retornat pel SIF;
  - merchant code/terminal configurats;
  - `SIF_REDSYS_PAYMENT_URL`;
  - `SIF_REDSYS_CALLBACK_URL`;
- deixen d'enviar els **nous** cobraments GRUP a
  `realitzaPagamentGrupAutomatic.php`.

Amb el flag a 0 es conserva el circuit legacy per rollback operatiu.

## 7. Drain del callback antic

No és segur retirar el callback legacy en el mateix instant que s'activa el
nou checkout: poden existir ordres Redsys antics en vol.

Flags:

```text
SIF_REDSYS_GROUP_CUTOVER_ENABLED
SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED
```

Seqüència:

1. desplegar SIF + worker + endpoint;
2. activar `CUTOVER_ENABLED=1`: nous cobraments -> SIF;
3. mantenir `LEGACY_DRAIN_CONFIRMED=0`: callbacks antics encara poden acabar;
4. reconciliar/drenar ordres antigues;
5. activar `LEGACY_DRAIN_CONFIRMED=1`;
6. `realitzaPagamentGrupAutomatic.php` passa a respondre **410 Gone**.

El go/no-go només és verd quan cutover i drain estan confirmats.

## 8. Una factura, múltiples pagaments

`RedsysGroupInvoiceService` diferencia dos casos.

### Primer callback

Si `commercial_operation.UUID_FACTURA` és buit:

1. construeix payload fiscal;
2. `InvoiceService` emet la factura completa;
3. el cobrament del callback queda com a payment inicial;
4. si és inferior al total:
   - factura = ISSUED;
   - cobrament = PARTIAL.

### Callbacks posteriors

Si l'operació ja té factura:

- **no** torna a cridar `issueInvoice()`;
- crea/reutilitza un cobrament UC-002 amb:
  - K = `PAYMENT|REDSYS|ORDER:<DS_ORDER>`;
  - allocation a la factura existent;
- recalcula l'estat:
  - PARTIAL;
  - PAID;
  - o el que correspongui.

Resultat fiscal:

- 1 factura;
- 1 número;
- 1 registre fiscal;
- N payment transactions.

## 9. Projecció legacy idempotent

No se suma “l'últim pagament” al legacy.

Després de cada callback el SIF calcula el **total net acumulat** assignat a la
factura i envia:

`paid_total`.

`LegacySyncService::syncGroupPaymentProjection()`:

1. bloqueja cada inscripció;
2. distribueix el total acumulat en ordre estable d'ID;
3. actualitza només si el target és superior al `PAGAMENT` actual;
4. si el legacy està per davant del SIF -> 409/fail closed;
5. posa `DATA PAG` quan una inscripció queda totalment cobrada;
6. passa `INSC CURS=M -> 1` només quan tot el grup està completament pagat.

Un retry del worker amb el mateix `paid_total` no torna a sumar diners.

## 10. Gates

`preflight-redsys-group.php` exigeix:

- factura/línies/relacions/pagaments;
- `redsys_notifications`;
- `redsys_payment_intent`;
- `redsys_callback_queue`;
- taules comercials + links;
- `GroupInvoiceCommercialStager`;
- `RedsysGroupPaymentIntentService`;
- `group-intent.php`;
- BD legacy i `respGrups`;
- cutover actiu;
- drain confirmat;
- guard 410 del callback antic.

El go/no-go global exigeix el mateix circuit i els flags de cutover/drain.

## 11. Proves

### Comercial/fiscal

- una operació;
- responsable + participants;
- una línia comercial per participant;
- links `operation_line_invoice_link`;
- doble DS_ORDER no pot crear segona factura.

### Intents

- retry del mateix estat pendent -> mateixa intenció/DS_ORDER;
- import diferent sobre mateix estat -> 409;
- callback validat sense avanç legacy -> 409;
- snapshot guarda operació/línies;
- billing de resposta és server-side.

### Fraccionament

- pagament legacy anterior al primer SIF -> 409 + cap operació/intenció/factura persistent;
- després de la primera factura SIF, les fraccions següents es registren com a UC-002.

Escenari de referència:

1. grup total 200 €;
2. primer cobrament 80 €;
3. factura única -> PARTIAL;
4. legacy avança a 80 €;
5. segon intent 120 €;
6. segon callback -> **mateixa factura**;
7. 2 payment transactions;
8. factura -> PAID;
9. `fiscal_sequence.LAST_NUM = 1`.

### Legacy

- projecció 80 €;
- retry de projecció 80 € -> cap doble suma;
- projecció 200 € -> membres cobrats i morosos activats;
- legacy per davant del SIF -> rollback/fail closed.

### Worker asíncron

- primer cobrament parcial de 80 € processat per `RedsysCallbackWorker`;
- replay del mateix job després de reobrir-lo com a `RETRY`;
- continua havent-hi:
  - 1 factura;
  - 1 cobrament;
  - 1 registre fiscal;
  - 1 job AEAT;
  - 1 operació comercial;
  - 2 línies comercials;
  - 2 `operation_line_invoice_link`;
- `fiscal_sequence.LAST_NUM=1`;
- projecció legacy continua a 80 €, no 160 €.

### Web

- client HMAC;
- només IDPAG/import/terminal;
- ordre canònic SIF;
- callback SIF;
- responsable i totals server-side;
- retirement 410 controlat per drain.

## 12. Reutilització de factura UC-004 ja emesa

Abans de crear una factura nova, el staging consulta
`invoice_before_payment_coverage` per totes les inscripcions del grup.

### Coverage nul

Si cap participant està reclamat per UC-004, el flux GRUP continua normalment:
la primera confirmació Redsys emet la factura completa.

### Coverage complet i únic

Si **totes** les inscripcions estan reclamades per la mateixa factura
`EMESA_ABANS_COBRAMENT=1`, es reutilitza aquella factura i el primer Redsys
passa directament per UC-002.

La reutilització només és admissible si coincideixen exactament:

- conjunt d'`INSCRIPCIO/ORIGIN`;
- receptor fiscal;
- sèrie i tipus;
- total/base/descompte/IVA/exempció;
- una `factura_linia` única per participant;
- concepte i imports fiscals de cada línia.

El staging crea les línies comercials i materialitza
`operation_line_invoice_link` contra les línies de la factura existent, i
vincula `commercial_operation.UUID_FACTURA`.

### Coverage parcial, múltiple o divergent

Qualsevol d'aquests casos retorna **409** abans de crear la intenció:

- només alguns participants coberts;
- participants coberts per factures diferents;
- la factura UC-004 cobreix participants addicionals o diferents;
- imports/receptor/règim fiscal no coincideixen;
- una línia fiscal no es pot resoldre inequívocament.

### Saldo econòmic

Quan ja existeix `UUID_FACTURA`, el SIF compara el total cobrat net a
`payment_allocation` amb la projecció `PAGAMENT` legacy.

- iguals -> es pot crear el següent intent;
- diferents -> **409 / reconciliació**;
- el pendent es valida contra la factura SIF, no només contra el navegador.

Això evita tant la doble factura com el doble cobrament sobre una factura
abans de pagar.

## 12. Dependència amb UC-001

Amb F-114 (#225 / candidata #229):

```text
checkout GRUP
 -> commercial_operation GRUP_INVOICE
 -> intent GRUP per paid_before
 -> callback/worker
 -> primer pagament: InvoiceService + coverage lock
 -> següents: PaymentService sobre mateixa factura
```

Això tanca la doble factura i separa correctament **obligació fiscal** de
**cobrament fraccionat**.

## 13. Verificació CLI i preproducció

`process-redsys-group.php --sync-legacy` aplica la mateixa seqüència que el worker:

1. `syncAfterSifSuccess()` conserva la vinculació/resum de factura;
2. si `mode=GROUP_PAYMENT`, `syncGroupPaymentProjection()` projecta el
   `paid_total` acumulat.

Això evita que el test operatiu de preproducció tingui una semàntica diferent
del worker asíncron.

`verify-redsys-group-preproduction.php` verifica el model canònic:

- l'intent és `GRUP`;
- `SNAPSHOT_JSON.operation.uuid` identifica l'obligació;
- l'operació és `GRUP_INVOICE / IDPAG:<id>`;
- `NET_AMOUNT` de l'operació = total complet de l'obligació, no import de la
  fracció;
- existeix exactament 1 `PAYER` i un `PARTICIPANT` per línia/inscripció;
- cardinalitat snapshot = participants = línies comercials = línies fiscals;
- totes les línies comercials estan materialitzades a la factura;
- `paid_before + cobrament actual` coincideix amb el total net acumulat de
  `payment_allocation`;
- la factura queda `PARTIAL` o `PAID` segons aquest acumulat;
- només existeixen 1 registre fiscal d'alta i 1 entrada `fiscal_queue` per la
  factura, també amb múltiples cobraments;
- el `payment_transaction` del DS_ORDER actual coincideix només amb l'import
  de la fracció actual;
- si s'executa `--sync-legacy`, suma `PAGAMENT`, total del grup, marcadors
  SIF i estat de morositat han de coincidir amb la projecció econòmica;
- una factura creada per REDSYS és vàlida i una factura `INTRANET` només és
  vàlida en aquest flux si és `EMESA_ABANS_COBRAMENT=1` i ha estat reutilitzada
  legítimament des d'UC-004;
- tant el primer com els següents cobraments han de continuar apuntant a la
  mateixa factura.

## 13b. Auditoria de seguretat i desplegament (08/10/2026)

**Les GitHub Actions estan temporalment indisponibles:** per tant una `failure` del runner sense `steps` no es tracta com a fallada de codi. Aquesta revisió és **estàtica**; els nous tests són implementats però **encara no executats** en un entorn PHP/MySQL acreditat.

**Correccions aplicades a la branca:**

- Els dos fitxers d'exemple `preproduction.runtime-secrets.example.ini` i `production.runtime-secrets.example.ini` fixen per defecte **`SIF_REDSYS_GROUP_CUTOVER_ENABLED=0`** i **`SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED=0`**. No es permet que copiar un exemple habiliti el cutover ni retiri el callback antic abans de la reconciliació efectiva.
- `/api/redsys/group-intent.php` també exigeix `CUTOVER_ENABLED=1`, a més de HMAC i rol, abans de crear una intenció. El flag de la web **no és suficient** per autoritzar la creació al SIF.
- En ambdues còpies del checkout, el nom, DNI, import, producte i identificador s'escapen amb `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` abans d'imprimir-los a HTML/atributs.
- `RedsysGroupCheckoutBoundaryTest` incorpora assertions sobre escapament de sortida, exemples amb flags desactivats i gate del nou endpoint.
- El fet que un fitxer d'exemple inclogui el flag no certifica que els entorns **web/pay/SIF** comparteixin configuració efectiva, ni que les comandes antigues estiguin realment drenades.

**Gates que continuen oberts:** executat PHP lint i proves MySQL en entorn controlat; concurrència i reintents entre bases SIF/legacy; verificació bilateral dels flags en entorns desplegats; prova operativa real de callbacks antics pendents abans de canviar `LEGACY_DRAIN_CONFIRMED` a 1; E2E grup 80+120 → una factura, dos pagaments, projecció legacy consistent. Aquests punts no es poden declarar `PASS` només amb revisió de codi.

## 14. Estat

**CODI IMPLEMENTAT EN BRANCA / CUTOVER, GATES, REUTILITZACIÓ UC-004 I VERIFICADOR IMPLEMENTATS /
CI REAL PENDENT / E2E PREPRODUCCIÓ PENDENT.**


</details>
