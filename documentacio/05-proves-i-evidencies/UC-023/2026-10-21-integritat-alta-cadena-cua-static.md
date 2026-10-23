# UC-023 — Verificació del graf fiscal precommit (21/10/2026)

**PR propietària:** #929, branca `audit/uc023-id-insc-exact-20261015`. **Punt de partida revisat:** `main@c9b69d6da6f746131402725da030fc81cc83a681` i el bootstrap `sif/database/bootstrap/sif_dev_full_2026-10-11.sql`. **No és una prova d'emissió de factura ni un test de MySQL**.

## Defecte i canvi de codi

La versió anterior de `ManualFirstFractionAtomicPostcondition` comprovava `factura_registres.ALTA` i el hash aparent, però NO verificava abans del commit que l'escriptor fiscal hagués inserit **totes** les peces immutables que produeix `InvoiceRepository::createInvoiceGraph`: `factura_registre_control`, `fiscal_chain_state` i `fiscal_queue`. Una F1 amb un ALTA aïllat i sense cadena/cua podria superar aquella comprovació malgrat no constituir un graf fiscal complet.

La postcondició de la branca #929 exigeix ara sota `SELECT ... FOR UPDATE`:

- **Control del registre:** una fila amb `FACTURA_REGISTRE_ID` exacte, `RECORD_ACTION=ALTA`, flags de correcció a zero, `GENERATOR_VERSION` explícit i `CORRELATION_ID` igual a la del fiscal writer, amb fallback al `IDEMPOTENCY_KEY` si la correlació és absent o buida. Exigeix coherència bàsica de `PREVIOUS_REGISTRE_ID` i `HASH_FACT_ANT` quan `FISCAL_ORDER` és posterior a 1.
- **Cadena fiscal:** el registre únic `fiscal_chain_state.ID=1` ha de conservar la mateixa posició i el hash de l'ALTA nou. La prova no suposa que l'usuari hagi enviat res a AEAT.
- **Cua AEAT:** una única fila `fiscal_queue` per UUID_FACTURA, clau `AEAT|<idempotency_key>`, `STATUS=PENDING`, zero intents i `PAYLOAD_JSON` equivalent al `factura_registres.PAYLOAD_JSON`.
- **Igualtat JSON estricta:** MySQL pot reordenar claus d'objecte, però no es tolera que canviï cap valor, tipus, ordre de llista ni forma objecte/llista. El comparador utilitza `json_decode` sense col·lapsar objectes en arrays, normalitza només l'ordre de les propietats d'objecte i compara de manera estricta. L'operació amb `==` que feia passar el número `2` com si fos la cadena `"2"` està **SUPERADA PER** aquesta correcció.

No s'ha alterat `InvoiceRepository`, `InvoiceService`, els fitxers de #903, #1083/#1067 ni les taules. La comprovació queda dins de la mateixa transacció del futur emissor canònic i ha de provocar rollback en qualsevol desajust.

## Evidències d'aquest tall

**PASS de revisió estàtica verificada via GitHub:** 4/4 taules i totes les columnes referenciades presents al bootstrap canònic; `InvoiceRepository` real conté els escriptors `insertFiscalRecordControl`, `updateChainState` i `insertFiscalQueue`, i la postcondició els corresponents lectors. Les proves versionades cobreixen absència/duplicat de cadascuna de les tres taules, corrupció de hash/ordre/flags/clau i JSON, correlació en blanc/explícita/incompatible i un ALTA sintètic amb `FISCAL_ORDER=2`.

**Prova PHP local independent del fragment de comparació JSON** (PHP CLI 8.4): **8 PASS / 0 FAIL**, amb comprovació `php -l`. Casos: canvi de l'ordre de claus en objectes anidats permès; números/cadenes, booleans/números, ordre de llistes, objecte amb claus numèriques versus llista, JSON mal format, escalar i null/cadena rebutjats. És una prova d'un **fragment reproduït fidelment**, NO l'execució del fitxer sencer recuperat de GitHub.

**Proves PHP de la branca:** `sif/tests/run-uc023-first-manual-atomic-postcondition-no-db.php` declara ara **100 casos preparats**, i `sif/tests/run-uc023-first-manual-atomic-offline.sh` espera **100 + 16 + 31 + 30 + 15 = 192 casos**. **NO EXECUTATS en conjunt sobre el HEAD nou** per aquesta continuació. No es poden reutilitzar els 133 PASS històrics del HEAD antic com a 169 PASS nous.

**NO EXECUTAT:** MySQL 8/InnoDB, concurrència, reconstrucció real de hash/AEAT, CI amb passos visibles, emissor fiscal in-transaction i atestació bancària independent. Cap DDL, migració, dades reals, flag, merge, FTP o desplegament.

## Dependència funcional sense resoldre

La font independent de cobrament i el mètode especialitzat de l'emissor fiscal MANUAL dins del mateix PDO són propietat de decisions/fronts diferents i no estan disponibles a `main`. La nova postcondició augmenta la seguretat quan s'implementin, però **no els substitueix**. UC-023 global continua PARCIAL/NO-GO.

## Comprovació del hash canònic de l'ALTA (increment de la mateixa branca)

S'ha afegit `ManualFirstFractionFiscalRecordIntegrity`, un lector sense DML que **recalcula** `HASH_FACT` sobre `factura_registres.PAYLOAD_JSON` i `HASH_FACT_ANT` amb `Prisma\\Sif\\Domain\\HashCalculator` de **main**, sense reimplementar-ne la canonització ni el writer. A més, compara els camps interns del payload `uuid_factura`, `num_visible`, `fiscal_order`, `type=F1`, `billing.nif` i `totals.total` amb la factura real. El servei de postcondició crida aquesta política abans de validar control/cadena/cua.

**PASS PHP real local (PHP 8.4.24):** 16/16 casos de `run-uc023-fiscal-record-hash-no-db.php` (3 positius i 13 negatius), amb `php -l` i comparació `git hash-object` exacta:

| Font executable | Git blob SHA |
| --- | --- |
| `sif/src/Service/ManualFirstFractionFiscalRecordIntegrity.php` | `9f4fc2499a3fe1b7fededa3517147feaf1d3c9c0` |
| `sif/tests/run-uc023-fiscal-record-hash-no-db.php` | `d7523bba08593b65f1d9a5ea94532c43a33565c6` |
| `sif/src/Domain/HashCalculator.php` (main, intacte) | `da961c77daca03a625e0cc70aa05241b5685df08` |
| `sif/src/Exception/SifException.php` (main, intacte) | `666b776e462322f5112b52908a178e9a026cc979` |

L'única substitució al checkout local selectiu fou l'autoloader que resol aquests mateixos fitxers; **el codi de la política i les seves dependències són byte-idèntics a GitHub**. Es rebutgen canvis del hash encara que també s'alteri el tail de la cadena, JSON manipulat, UUID/número visible/receptor/total/tipus fiscal discrepants, ordre erroni i hash anterior mal format. Un ordre de propietats JSON diferent conserva el mateix hash canònic.

La postcondició integrada ara té **100 escenaris preparats** que fan servir fixtures de hash real i introdueixen desviacions amb recomputació. **Aquest conjunt integrat de 100, igual que el runner global de 192 esperats, NO s'ha executat sobre el nou HEAD**. No comptar 192 PASS. Els 16 PASS acrediten només la política de hash aïllada, els 8 PASS del comparador JSON acrediten només aquell fragment, i la comprovació estàtica del bootstrap no és una execució MySQL.

**Bloqueig operatiu no superat:** emissor MANUAL canònic in-transaction, font real d'acreditació bancària aprovada, validesa fiscal i E2E MySQL 8. Cap merge, migració, flag, FTP o desplegament.
