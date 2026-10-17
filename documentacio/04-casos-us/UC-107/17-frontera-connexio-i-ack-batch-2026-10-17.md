# UC-107 · Aïllament de la connexió de lot i confirmació persistent no buida

**Data del tall:** 17/10/2026. **Font:** `main@8f3fcab39b89dcd67d9331b82b5fee90eb886b8e`.
**Decisions preservades:** `DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01` (DNI+CURS+ANY+MES i estats 0/1, incloent impagats), `DEC-UC107-CONFIRMATION-V2-2026-10-16-02` i `DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03`.

Aquest increment és **una correcció tècnica** del contracte ja aprovat, no una nova decisió funcional, fiscal o d'activació. No canvia l'IDPAG compartida legítima dels membres PACK/GRUP, el journal de producte, l'auditoria V2, les dades acadèmiques ni els imports.

## Incidències reproduïbles estructuralment a main

### DB seleccionada igual no prova que la sessió de MySQL sigui la mateixa

`Uc107EnrollmentBatchScope::begin()` manté locks acadèmics amb `Uc107EnrollmentMutexStore`. `startReceipts(mysqli $db)` acceptava independentment qualsevol `mysqli`: `databaseScope()` confirmava l'schema del store, però no que `$db` fos el **mateix objecte mysqli** que posseïa `GET_LOCK`. Un connector nou apuntant al mateix schema podria confirmar claims mentre els locks protegien una altra sessió física.

**Correcció:** `Uc107EnrollmentConnectionBoundStore` amplia el contracte del mutex per a escriptors de batch i exigeix `assertSameConnection(mysqli $db)`. El store de producció `Uc107MysqliEnrollmentMutexStore` el valida per **identitat estricta d'objecte**; `startReceipts()` rebutja stores sense aquesta prova i connexions diferents **abans** de `begin()` dels rebuts, reserva d'IDPAG, SMTP o mutació acadèmica. El guard de `databaseScope()` que ja existia continua intacte, igual que el control dels locks individuals.

### No es pot reconèixer un batch que no ha començat

`Uc107EnrollmentBatchScope::confirmPersisted($lastId)` comprovava anteriorment `count($completed) === count($receipts)`, condició certa quan tots dos arrays eren buits. Un ús erroni de l'adaptador podia alliberar locks presentant un `lastId` positiu sense cap claim o IDPAG. Ara també exigeix **receipts no buits** i **IDPAG > 0**; un resultat incomplet retorna `UC107_BATCH_RECEIPT_INCOMPLETE` i obliga el caller a fer `release()`/reconciliació segons el recorregut vigent.

## Canvis i procedència exacta

| Fitxer | Blob de main d'entrada | Tractament |
| --- | --- | --- |
| `web/inc/Uc107EnrollmentMutex.php` | `0a13c092ab5836cfaddd0ce74ee8d8ec830b00bf` | **Adaptat**: interfície additiva per a l'escriptor de lot |
| `web/inc/Uc107MysqliEnrollmentMutexStore.php` | `c260a3b7acc7bc878400f6258bec2a031a833a0b` | **Adaptat**: prova d'objecte mysqli físic |
| `web/inc/Uc107EnrollmentBatchScope.php` | `b33704a36f15b7d62c2d8ff1e5b3b87a46712fa2` | **Adaptat**: fail-closed del session match i de l'ack buit |
| `web/tests/uc107_batch_receipt_offline_test.php` | `a3ac58ace08d969688bef40188feb599f8583611` | **Adaptat**: store sintètic implementa prova física i rebutja connexió alternativa/ack buit |
| `web/tests/uc107_writer_scope_offline_test.php` | `1aa9a1b338809cbadd2be4c77505dabe6e1eefa8` | **Adaptat**: model de scopes sense rebuts no pot afirmar COMMITTED |

**No tocats:** escriptors `web/ajax/enviarInscripcio*.php`, `web/DescompteGrup.php`, `web/ajax/enviarInscripcioPack.php`, `original/`, `codi-drive/`, `sif/`, SQL fiscal, `web/database/migrations/` i manifest de release. Els helpers UC107 són de codi nou canònic, sense homòleg llegat que calgui recuperar.

## Recorregut, errors i recuperació

Per a PACK/GRUP, continuen l'ordre: journal original del producte → locks acadèmics globals i ordenats → comprovació de matrícula activa i intents incerts → STARTED **atòmic** en una única instrucció InnoDB → reserva durable IDPAG compartida → checkpoints del rebut → SMTP segons el producte → INSERT matrícula i rebut per component en una mateixa transacció → COMMIT → confirmació sota lock → alliberament dels locks. La connexió que reclama els rebuts ha de coincidir exactament amb la connexió dels locks.

Si s'intenta un altre handle `mysqli`, el resultat és `UC107_WRITE_CONNECTION_CHANGED`, sense escriure rebuts ni reservar IDPAG. Si no existeix una prova de connexió, `UC107_WRITE_CONNECTION_PROOF_REQUIRED`. Una confirmació abans de rebre tots els components retorna `UC107_BATCH_RECEIPT_INCOMPLETE` i **no és un resultat positiu**. Errors després de reservar IDPAG, executar SMTP o iniciar COMMIT continuen susceptibles de resultat incert i revisió manual; mai reenviament ni una segona alta cega.

## Proves preparades, deliberadament no executades

S'han afegit a les regressions sintètiques existents: connexió diferent amb mateix schema rebutjada abans de cap STARTED, cap escriptura a cap dels dos handles, alliberament dels locks, negativa a reconèixer un lot buit, i preservació dels casos positius de dues matrícules amb una sola IDPAG. El model de scope que no té rebuts passa a comprovar la **denegació esperada** i no un èxit fictici.

**NO EXECUTAT per indicació de la responsable fins al final del desenvolupament:** runners PHP, lint natiu, MySQL 8/concurrència, SMTP, Redsys, HTTP, navegador, migracions, `UC107-FIN-01..17` i E2E. Revisió estàtica del SHA/diff no s'ha d'etiquetar com a prova funcional PASS.

**Separació d'estats:** codi candidat en branca fins a fusió verificada; cap FTP, desplegament, DDL, dades reals ni flags habilitats. Les vies REGAL/AMICS continuen aparcades per decisions específiques (UC-017/018 i UC-088) i no són una autorització per copiar-les dins UC107.
