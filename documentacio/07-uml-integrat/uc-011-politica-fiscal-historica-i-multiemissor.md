# UC-011 · Política fiscal històrica i límit multiemissor

**Data de consolidació:** 08/10/2026  
**Estat:** política fiscal implementada; UC-011 opera en mode single-issuer explícit i fail-closed; suport multiemissor transversal no implementat

## 1. Evidència del llegat

El codi real de la intranet utilitza la taula `factures` amb els camps `TIPUS`, `ANY`, `ORDRE`, `NUM` i `DATA`.

La numeració ordinària es construeix amb sèrie `A` i els fluxos d'anul·lació/devolució utilitzen sèrie `R`. El llegat no conserva de manera fiable un subtipus fiscal VERI*FACTU `R1…R5`; per tant UC-011 no l'ha d'inferir.

## 2. Política FINAL implementada

`HistoricalInvoicePayloadBuilder` aplica aquestes regles abans de persistir:

1. només sèries històriques `A` i `R`;
2. `NUM_VISIBLE` ha de concordar amb sèrie, any i seqüència;
3. seqüència i any han de ser enters positius;
4. l'any de `DATA_EMISSIO` ha de coincidir amb l'any incorporat al número;
5. sèrie `A` només admet `F1` o `F2`;
6. sèrie `R` exigeix explícitament `R1`, `R2`, `R3`, `R4` o `R5`;
7. mai s'inventa un subtipus rectificatiu;
8. capçalera i suma de línies han de quadrar a cèntims per `IMPORT_BASE`, descompte, base imposable, IVA, recàrrec d'equivalència i total;
9. l'estat de cobrament ha de pertànyer al vocabulari SIF admès;
10. les identitats i claus es validen contra els límits de persistència abans de l'INSERT.

`HistoricalInvoiceInventoryService` llegeix també `factures.TIPUS`. Si el valor existent és diferent del prefix de `NUM`, el registre queda `INVALID_LEGACY_INVOICE` i bloqueja el tancament de la reconciliació.

## 3. Multiemissor: limitació estructural actual

La taula `factura` conserva actualment:

- `UNIQUE(NUM_VISIBLE)`;
- `UNIQUE(TIPUS_SERIE, ANY_FACT, NUM_SEQ)`.

Aquestes claus no inclouen `EMISSOR_NIF`.

A més, `fiscal_sequence` està indexada per sèrie/any i tampoc incorpora emissor.

Per tant, el model actual **no pot declarar suport multiemissor complet** quan dos emissors poden compartir la mateixa numeració.

El preflight UC-011 detecta una col·lisió de número amb `EMISSOR_NIF` diferent i retorna 409 amb diagnòstic específic. Això evita una importació ambigua, però no converteix el model en multiemissor.

## 4. Decisió aplicada a UC-011

### Mode adoptat · single issuer

UC-011 queda governat explícitament per:

- `SIF_HISTORICAL_ISSUER_MODE=single`;
- `SIF_HISTORICAL_ISSUER_NIF=<NIF emissor autoritzat>`.

`HistoricalInvoicePayloadBuilderFactory` construeix el builder en mode estricte. Cada payload ha d'incloure emissor explícit i el NIF ha de coincidir amb el configurat. Si manca emissor → 422. Si és diferent → 409 abans de persistir.

Preview, preflight i processament utilitzen la mateixa factory, de manera que el canal operatiu no pot saltar aquesta política.

Això **tanca la decisió de model per UC-011** sense afirmar suport multiemissor global.

### Evolució futura · multiemissor real

Requereix, com a mínim:

- completar/backfillejar l'emissor de totes les factures;
- definir un `issuer_scope` no ambigu;
- substituir les claus globals per unicitat `emissor + sèrie + any + seqüència`;
- revisar `NUM_VISIBLE` i les cerques que avui l'assumeixen global;
- fer `fiscal_sequence` específica per emissor;
- revisar l'abast de `fiscal_chain_state`, numeració, QR, documents i enviament AEAT per emissor/instal·lació;
- migració de dades i proves de regressió de tots els UC que emeten o consulten factures.

Aquesta opció **no s'implementa dins l'auditoria UC-011** perquè canvia el nucli fiscal transversal.

## 5. Criteri de tancament

La política fiscal històrica deixa de ser pendent: està implementada i té proves específiques.

Continuen com a bloquejos externs a la importació unitària:

- configurar i acreditar a cada entorn el NIF single-issuer correcte;
- qualsevol lot d'un altre emissor queda fora d'UC-011 fins que existeixi model multiemissor transversal;
- executar inventari/custòdia/cut-over sobre dades controlades a `sif_pre`;
- habilitar un canal productiu autenticat i autoritzat;
- conservar evidències de les proves i de la reconciliació del lot.
