# UC-001 · F-114 · Coverage comercial abans de numerar — 2026-10-08

**Branca:** `fix/uc-001-commercial-coverage-2026-10-08`  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. Problema

La idempotència fiscal protegeix una mateixa `idempotency_key`, però no prova per si sola que dues claus diferents no representin la mateixa obligació comercial.

Abans d'aquest canvi:

1. K1 podia emetre una factura per `uuid_operation=A`;
2. K2 podia intentar una nova factura;
3. si K2 reutilitzava la mateixa operació A, `CommercialOperationRepository::linkInvoice()` acabava detectant el conflicte, però només **després** d'haver construït el graph fiscal dins la transacció;
4. si K2 apuntava a una operació B diferent amb el mateix `SOURCE_TYPE/SOURCE_ID`, no existia cap guard de cobertura abans de numerar.

El rollback protegia la persistència en alguns casos, però no era el punt correcte per decidir cobertura comercial.

## 2. Regla implementada

Quan el payload aporta `uuid_operation`, abans de reservar número fiscal:

1. es resol l'operació;
2. s'obté el seu `SOURCE_TYPE/SOURCE_ID`;
3. es bloquegen amb `FOR UPDATE` totes les `commercial_operation` del mateix origen;
4. si l'operació actual ja té `UUID_FACTURA`, es retorna `409 CONFLICT`;
5. si una altra operació del mateix origen ja té `UUID_FACTURA`, es retorna `409 CONFLICT`;
6. només si l'origen no està cobert es continua amb `fiscal_sequence`, cadena i graph fiscal.

Això separa:

- **idempotència de petició:** mateixa K → mateix resultat;
- **coverage comercial:** una obligació/origen comercial no pot crear una segona factura mitjançant una K o operació diferent.

## 3. Concurrència

La consulta de cobertura bloqueja el conjunt d'operacions ja materialitzades per `(SOURCE_TYPE,SOURCE_ID)`, utilitzant l'índex existent.

No s'afegeix una restricció `UNIQUE(SOURCE_TYPE,SOURCE_ID)`, perquè el model pot necessitar diverses operacions de lifecycle per un mateix origen.

La garantia pressuposa el patró actual: la `commercial_operation` s'ha creat abans que comenci l'emissió fiscal. Si en el futur es permet crear una nova operació del mateix origen concurrentment amb l'emissió sota un nivell d'aïllament que no conservi el range/gap lock, caldrà introduir una clau/taula de coverage explícita.

## 4. Proves

### Mateixa operació, nova clau fiscal

- primera emissió: OK;
- segon intent amb K diferent i la mateixa `uuid_operation`: 409;
- `factura` continua a 1;
- `factura_registres` continua a 1;
- `fiscal_sequence.LAST_NUM` continua a 1.

### Dues operacions diferents, mateix origen

Es creen A i B amb el mateix `SOURCE_TYPE/SOURCE_ID`.

- A s'emet i queda vinculada a F1;
- B intenta emetre amb una altra K;
- resultat: 409 **abans de reservar número**;
- cap segona factura, registre o job fiscal;
- B continua sense `UUID_FACTURA`;
- la seqüència continua en 1.

## 5. Abast que tanca

**IMPLEMENTAT per fluxos que aporten `uuid_operation`.**

En particular, reforça el patró ja executable d'Alumne PrisMa i qualsevol caller futur que materialitzi una operació comercial autoritativa abans d'emetre.

## 6. Abast que NO tanca

No és segur deduir una unicitat fiscal universal només de `fact_rels`, perquè un mateix origen acadèmic pot participar en circuits diferents (p. ex. components USOC, rectificatives o altres relacions amb semàntica específica).

Per tant continua pendent:

- crear/propagar `commercial_operation` i línies comercials a pack, grup, regal, USOC, manual i resta de fluxos;
- definir la clau de coverage adequada per cada família quan un mateix `SOURCE_ID` pugui tenir més d'una obligació legítima;
- acceptació de concurrència/preproducció.

## 7. Estat

**CODI IMPLEMENTAT / CI PENDENT D'EXECUCIÓ REAL.**

No marcar com a verificat fins tenir una suite PHP/MySQL executada realment.

**Criteri:** cap número fiscal s'ha de reservar fins que la cobertura comercial autoritativa hagi estat bloquejada i validada.
