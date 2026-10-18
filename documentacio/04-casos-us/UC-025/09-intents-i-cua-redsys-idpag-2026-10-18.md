# UC-025a — Intents Redsys i cua de callback per IDPAG (18/10/2026)

**Estat:** Codi i proves de desenvolupament en #916, encara DRAFT / NO-GO. No merge, FTP, migració, flag, execució de workers ni dades reals.

## Buit detectat C-025A-INFLIGHT-01

L'inspector antic de #916 llegia les inscripcions WEB, `payment_transaction`, `redsys_notifications`, signed evidence, `fact_rels`, assignacions i tipus de rebut. Si l'operador investigava un IDPAG amb un intent Redsys PENDING o amb un job en cua **abans d'existir el cobrament SIF**, no veia l'intent ni el job. Això impedia entendre la recuperació, encara que la consulta marqués genèricament `NO_CONFIRMED_SIF_CHARGE_IN_SCOPE`.

## Consolidació selectiva

- `sif/src/Repository/IdpagInspectionRepository.php`: incorpora **dues consultes SELECT** per `redsys_payment_intent` i `redsys_callback_queue`, escopades a l'IDPAG pel JOIN amb intent. Només retorna UUID, DS_ORDER, tipus d'origen, import previst, moneda, estats, comptador d'intents i referències de resultat; **no** retorna `SNAPSHOT_JSON`, `LAST_ERROR`, `RESULT_JSON`, signatures, titulars ni dades personals. Cada font segueix `LIMIT 201`, retall a 200 i `INCOMPLETE_SCOPE`.
- Els callbacks signats també es poden vincular a DS_ORDER d'un intent, encara que la notificació o el cobrament no existeixin, amb un quart subselect indexable. Cap `JOIN` entre WEB i SIF; totes les consultes d'intent/job/evidència són de la mateixa connexió SIF.
- `IdpagInspectionService::findings`: `REDSYS_INTENT_WITHOUT_CONFIRMED_CHARGE` és únicament una pista factual de revisió, **no** prova de cobrament duplicat, liquidació ni ordre per executar el worker.
- `intranet/js/payment-reconciliation.js`: mostra intent/job i estat només a l'operador autoritzat; `textContent` i escapament inherent del DOM. Els valors absents no destrueixen la pantalla. No canvia pagaments ni factures.
- Test PHP de workflow amb dades sintètiques, fixture SQL ampliada (PDO SQLite, pendent d'execució íntegra). **10/10 PASS / 0 FAIL executats** amb `python sif/tests/uc025-idpag-intents-sqlite-test.py` (Python 3.13.5 i SQLite de memòria): s'extreuen literalment les tres consultes del blob PHP **`056c16a3c76bcd1177ec1867d1b3d83581cd383c`**, idèntic al fitxer local segons `git hash-object`; el runner publicat és el blob **`3e03f6487b36d6c6bdf2028cb50a8b5999eefa82`**, igual al runner executat. Lint `php -l` del repositori PHP PASS (PHP 8.4.24). Casos: IDPAG 15 separat de 16 i de 999, intents, jobs i signed evidence per ordre d'intent i no exposició de camps de payload o error lliure. **No són proves PDO/MySQL, ni d'HTTP, ACL o sessions**; el test PHP de workflow i la fixture browser ampliada encara no estan executats íntegrament.

## Dades, decisions i entorn

Es reutilitza l'esquema SIF ja versionat `2026_06_19_000002_create_redsys_payment_intent.sql` i `2026_06_19_000003_create_redsys_callback_queue.sql`; **cap DDL nou**. Els estats de jobs són merament observats, no s'infereix que un callback hagi liquidat el pagament. Revalidar en MySQL real l'existència dels índexs, els grants SELECT, l'escopament de l'IDPAG i la consistència de referències.

Dependències: #927 propietària de `RedsysCallbackWorker`, auditoria transaccional i `reconcile.php`; #976 propietària del paquet de release; #887 valida la reserva física d'IDPAG. Cap fitxer d'aquests fronts s'ha modificat.

## Classificació PHP executada sense BD

El runner `sif/tests/run-uc025a-findings-no-db.php` (blob `d4979e270e59d7ec23656f9890a3b92b05497667`) executa per Reflection el mètode privat `findings()` de **la classe de producció completa**, `IdpagInspectionService.php` (blob `ebc60106e5d9af9b3686e7fbf0e7d86eb5261fbb`), després de comprovar literalment els blobs amb `git hash-object`. **10 PASS / 0 FAIL**, lint de servei i runner PASS, PHP 8.4.24. Casos de grup compartit, intent pendent sense càrrec, dues comandes diferents, mateixa comanda confirmada, matrícula WEB absent i pagament encara PENDING.

És una prova **pura i aïllada** del classificador: no executa el repositori PDO, els 201 registres/truncament, MySQL, HMAC o navegació. El runner PHP de workflow complet continua **NO EXECUTAT**.

**SUPERADA PARCIALMENT:** l'afirmació del dossier 03 que l'inspector ja cobria tot el journal operatiu de Redsys per IDPAG. Ara cobreix intents i jobs SIF visibles, però un origen sense IDPAG o una notificació no vinculada continua fora de l'abast i requereix diagnòstic causal separat. No declarar la UC acabada amb aquesta ampliació.
