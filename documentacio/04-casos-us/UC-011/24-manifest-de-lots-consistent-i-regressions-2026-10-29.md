# UC-011 — Validació del manifest de lots abans de publicar dades

**Data:** 29/10/2026. **Propietari:** PR #870. **Migracions estructurals, claims i ledger:** PR #1410, sense modificar. Codi de partida: `main@bb95be488c51ab96be01252af434f083fad696b6`, `#870@5003ba2714f2a6d72274e7b8caca01f157b2b833`.

## Problema corregit

El `HistoricalStudentPrivateBatchPairPublisher::publishOrReuse()` comprovava la coincidència entre els fitxers existents i els bytes d'entrada, però acceptava un manifest JSON opac. Era possible publicar `batch-000027.jsonl` amb un manifest que afirmés `batch=28`, un altre SHA-256 de contingut, un recompte incorrecte o `ledger_written=true`. El mecanisme d'intenció fixava les dues entrades, però no en comprovava la coherència semàntica. Aquests casos han de fallar **abans de crear un .lock o publicar un sol byte**.

## Implementació (mateixa classe propietària)

`HistoricalStudentPrivateBatchPairPublisher` valida a l'entrada:

- JSON de manifest objecte, contracte `UC011-STUDENT-BATCH-V1`, número positiu que coincideix amb el nom `batch-NNNNNN`.
- `count` enter entre 1 i 1.000, coherent amb el nombre de línies JSONL delimitades per `\n` i terminació en salt de línia.
- `jsonl_sha256` exactament igual al SHA-256 dels bytes de JSONL que es volen publicar.
- `source_fingerprint_sha256` com a cadena hexadecimal minúscula de 64 caràcters. És un identificador d'evidència de snapshot, **no una signatura que acrediti la procedència per si sola**.
- `read_only=true`, `ledger_written=false` i `fully_reconciled=false`, sense convertir cap projecció en cobrament, factura ni registre fiscal.

Un manifest incorrecte retorna `INVALID_PRIVATE_BATCH_MANIFEST` **abans d'obrir el bloqueig**. Aquest codi, i els de directori/bloqueig privats, es permeten a la llista de codis de sortida sanitària del CLI sense mostrar rutes, continguts o dades de clients.

L'ajust manté l'API i el nom de la classe; no crea un segon importador ni canvia el format real de `finishBatch()`, que ja construeix tots els camps necessaris. Els parells antics complets que segueixen el contracte continuen reutilitzables.

## Execució i regressions

Els fitxers de producció i test **exactes a GitHub** s'han executat localment, PHP CLI 8.4.24:

| Verificació | Resultat |
|---|---|
| `php -l` classe i runner | PASS |
| Runner del publicador de parelles (23 casos distintius) | **23 PASS / 0 FAIL** |
| Repeticions completes del runner | **3** |
| Total d'execucions de casos (amb repeticions) | **69 PASS / 0 FAIL** |
| Runner preexistent de publicació individual | **8/8 PASS** |
| Regressions del CLI integral de reconstrucció | **NO EXECUTADES** |
| MySQL8 / dades fiscals reals / hosting | **NO EXECUTATS** |

S'han ampliat 14 casos existents fins a 23. Entre els nous: hash discrepant sense crear lock, lot diferent, recompte fals, origen absent, flag econòmic il·lícit, JSON invàlid, JSONL sense salt final, `batch-000000` i manifest de dos registres amb la mateixa forma exacta que `finishBatch()`. Les proves anteriors de concurrència (8 workers iguals/diferents) i de represa continuen passant.

SHA de blobs verificats amb `git hash-object` dels fitxers executats: classe `61a6ee46a666c93ba776a83aa63d99d8df60265d`, runner `5b75c7f80602cb117f48ca68873fc80ce5f166b3`; autoloader preexistent `90a706911186688d3f4e81cdcd3ef137dddadbd8`.

[Evidència JSON](../../05-proves-i-evidencies/UC-011/2026-10-29-batch-manifest-consistency-69-php-checks.json).

## Límits i estat

Aquesta prova verifica integritat d'**estructura, imports de comptatge i bytes** del manifest de lots, no la semàntica de cada registre JSONL ni cap acreditació bancària o fiscal. Tampoc valida la consistència dels dumps durant la lectura ni substitueix la conciliació material pendent (rectificatives, orígens, dates, atribucions econòmiques i originals). La PR #1410 conserva les seves migracions i pins vigents. **NO-GO** per a importació real, DDL, AEAT, desplegament o fusió automàtica.
