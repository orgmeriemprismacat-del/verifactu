# Decisió fiscal — rectificatives, subsanacions, anul·lacions i recuperació AEAT

**Decisió:** DEC-AEAT-CORR-2026-10-04  
**Versió SIF afectada:** candidata 1.0.0  
**Estat:** ACORDADA — implementada al codi i coberta per proves automàtiques; pendent d'evidència real PRE/AEAT abans de producció.

## 1. Objectiu

Aquesta decisió separa quatre conceptes que no són intercanviables:

1. **factura rectificativa** (R1…R5): és una nova factura fiscal, amb numeració pròpia i referència a la factura rectificada;
2. **subsanació d'un registre de facturació**: corregeix les dades del registre AEAT mantenint la mateixa identitat de factura;
3. **anul·lació d'un registre**: genera RegistroAnulacion; no esborra ni reescriu l'alta original;
4. **recuperació/conciliació de transport**: resol un resultat AEAT incert sense reenviar cegament el mateix registre.

F3 no s'utilitza com a substitut de cap d'aquests mecanismes. La decisió específica és a [abast-tipus-factura-aeat.md](abast-tipus-factura-aeat.md).

## 2. Rectificatives R1…R5

La versió candidata admet R1, R2, R3, R4 i R5; totes utilitzen sèrie R.

Per a una rectificativa oficial:

- es conserva la identitat immutable de la factura original;
- FacturasRectificadas referencia la factura original;
- DIFERENCIES es representa com TipoRectificativa=I;
- SUBSTITUCIO es representa com TipoRectificativa=S;
- en substitució es conserva també ImporteRectificacion amb els imports originals rectificats;
- el Desglose de la rectificativa es genera a partir de dades fiscals explícites/immutables;
- si l'original té diversos desglossaments i no es pot inferir inequívocament el nou desglossament, el sistema falla tancat i exigeix el detall fiscal explícit;
- la factura original queda marcada com a rectificada, però no s'edita ni s'elimina.

Aquesta cobertura no converteix F3 en una rectificativa: F3 continua fora d'abast per a la 1.0.0.

## 3. Política de subsanació

RegistroAlta de subsanació sempre porta Subsanacion=S. El valor de RechazoPrevio depèn del fet real que s'està declarant:

| Cas | Subsanacion | RechazoPrevio | Precondició local |
| --- | --- | --- | --- |
| Subsanació d'un registre ja existent | S | N | Estat AEAT ACCEPTED o ACCEPTED_WITH_ERRORS. |
| Correcció després de rebuig AEAT | S | S | Estat AEAT anterior REJECTED. |
| Registre local que mai no s'ha intentat remetre | S | X | Estat AEAT PENDING, cua PENDING i ATTEMPTS=0. |
| Subsanació anterior rebutjada | S | S | Estat AEAT anterior REJECTED. |

Per tant:

- S significa **rebuig previ conegut**;
- X significa **registre que no existeix a AEAT**;
- un timeout, un PROCESSING recuperat o un element en REVIEW **no permeten** declarar X, perquè el sistema no pot provar que AEAT no hagi rebut el registre;
- una subsanació ordinària no es pot crear sobre un registre rebutjat: s'ha d'indicar el rebuig previ;
- una factura cancel·lada no accepta una nova subsanació.

Això corregeix la confusió anterior que assignava X també a RECHAZO_PREVIO.

## 4. Política d'anul·lació

| Cas | SinRegistroPrevio | RechazoPrevio |
| --- | --- | --- |
| Anul·lació normal | N | N |
| Anul·lació després de rebuig | N | S |
| Anul·lació d'un registre que no ha arribat a AEAT | S | N |

SIN_REGISTRO_PREVIO només és admissible automàticament quan la cua original continua PENDING amb ATTEMPTS=0. Si hi ha hagut qualsevol intent de transport sense resultat provat, cal conciliació abans de decidir el tractament fiscal.

## 5. Respostes AEAT i decisió de reintent

| Resultat | Estat de cua | Acció |
| --- | --- | --- |
| ACCEPTED | SENT | Terminal. Sense reintent. |
| ACCEPTED_WITH_ERRORS | SENT | Terminal; requereix revisió/correcció si escau. No es reenvia cegament. |
| REJECTED | SENT | Terminal; si es corregeix, es genera la subsanació adequada amb rebuig previ. |
| Timeout / lliurament incert | REVIEW | No reintentar automàticament; conciliar amb evidència remota. |
| Resposta duplicada | SENT | No reintentar; conservar el resultat i marcar revisió. |
| PROCESSING caducat | REVIEW | Recuperar el lock i conciliar abans de continuar. |
| Error local reintentable inequívoc | RETRY | Reintentar segons backoff, respectant l'ordre global. |
| Error esgotat | DEAD_LETTER | Bloqueja la cadena fins a resolució operativa. |

## 6. Invariant de cadena i recuperació

La cua AEAT és **globalment serial** respecte de l'ordre fiscal.

El worker només pot reclamar el primer element de cua que encara no sigui SENT. En conseqüència:

- un REVIEW no es pot saltar;
- un PROCESSING no es pot saltar;
- un RETRY encara no vençut no es pot saltar;
- un DEAD_LETTER no es pot saltar;
- una factura posterior no es remet fins que el registre anterior hagi estat conciliat o resolt.

Aquesta regla protegeix l'encadenament i evita que una recuperació de timeout provoqui enviaments fora d'ordre.

## 7. F3

Es manté la decisió DEC-AEAT-F3-2026-10-04:

- F3 existeix al catàleg AEAT;
- no és una factura rectificativa;
- PrisMa no ofereix en la 1.0.0 el flux de substitució/canje de factures simplificades ja emeses i declarades;
- el validador rebutja F3 de manera explícita;
- qualsevol activació futura exigeix model de referències a les factures simplificades substituïdes, mapper, proves XML/XSD, evidència AEAT i nova porta de release.

## 8. Bateria mínima obligatòria

La suite sif/tests/Integration/FiscalLifecycleCoverageTest.php cobreix com a bateria conjunta:

1. alta normal acceptada;
2. factura rectificativa;
3. anul·lació;
4. rebuig AEAT;
5. AceptadoConErrores;
6. timeout/lliurament incert;
7. resposta duplicada;
8. recuperació d'un PROCESSING caducat, bloqueig de cadena i continuació només després de conciliació.

La suite sif/tests/Unit/AeatCorrectionPolicyTest.php cobreix, a més:

- separació RechazoPrevio=S vs X;
- precondicions de les subsanacions;
- prohibició d'usar SIN_REGISTRO_PREVIO després d'un intent;
- exclusió funcional explícita de F3.

## 9. Criteri de tancament

**Tancat a nivell de disseny/codi/prova automatitzada** quan aquestes suites passen a MySQL sif_test*.

**Evidència actual:** el workflow `SIF PHP MySQL tests` executat sobre `main` al commit `d0318f79736700d5d2129129b2279a205683380a` (run `37221113786`) va completar la suite amb **1099 passed, 0 failed**, incloses les proves específiques de rectificativa oficial per diferències i substitució i la validació XML/XSD.

**No equival encara a validació de producció.** Abans d'habilitar enviament real han de conservar-se evidències de PRE/AEAT amb certificat i transport configurats, incloent com a mínim una alta, una rectificativa/subsanació aplicable, una anul·lació i la conciliació d'un cas de resposta no neta.
