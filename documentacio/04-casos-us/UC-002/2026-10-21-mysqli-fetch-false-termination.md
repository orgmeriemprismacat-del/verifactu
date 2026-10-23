# UC-002 — `mysqli_stmt::fetch()` no pot convertir un error en final de resultats

**Data:** 21/10/2026. **Propietari:** PR #903 (mateixa branca; no duplicar el front). **Baselines:** main@`0b8688a0d2676ec9e7c5da1d824bb23f574ffb1d`, #903@`a46410d963bc99b67f38b857b05ac6b4a3ffaa57` abans de corregir. AGENTS.md i decisions canòniques UC-002/DEC-FRAC/UC-088 respectades; cap decisió comercial/fiscal nova.

## Defecte reproduït

A `intranet/Uc002PaymentWebLookup.php::enrollments()`, el bucle `while ($stmt->fetch())` tractava tant `false` (error de recuperació mysqli) com `null` (final legítim de files) com si la consulta s'hagués acabat. La posterior comprovació `count($ids) === num_rows` només detectava errors abans d'acabar el nombre declarat de files; si `fetch()` fallava després d'haver retornat totes les files, o en una consulta de zero files, el controlador retornava una absència/lectura aparentment reeixida.

**Abans:** 6 PASS / 2 FAIL amb stmt sintètic; els dos FAIL són justament `false` després d'haver llegit totes les files i `false` immediatament sobre un buffer buit. Això és reproducció de contracte, no una afirmació que el MySQL real del hosting hagi produït aquest error.

## Correcció a #903

El bucle de lectura diferencia explícitament:
- `true`: afegeix una fila amb ID positiu.
- `null`: final legítim del resultat.
- `false` o qualsevol altre valor: error 502, sense autoritzar una cerca completa ni una emissió derivada.

Es preserven la comprovació de `num_rows`, els límits 201/200, el `bind_param`, `store_result`, `bind_result`, l'ús exclusiu de SELECT i la desconnexió dins `finally`. `gift()` ja rebutjava `fetch() === false` i es manté com a control negatiu. No se substitueix `ConnexioWeb` ni es modifica el lector d'UC-001.

## Codi, proves i procedència

- **Adaptat:** `intranet/Uc002PaymentWebLookup.php` — blob `3935f18cb6e5977ce5f8f03782b4a3a36c7c9e79`.
- **Afegit:** `intranet/tests/uc002-web-fetch-termination-test.php` — blob `2bfa66b928c63c1b6edff141c657f9adc15bd050`, 8 casos CLI: lectura vàlida, resultat buit vàlid, error pre/post files, error amb buffer buit i 2 controls de regal.
- **Runner:** `intranet/tests/run-uc002-tombstones.sh` incorpora el test amb `php -l` sense suprimir altres proves; blob `7b3716721f67f0b8942687ca880fe2874ef0865c`.
- **Fonts antigues:** `original/` i `codi-drive/` romanen immutables. S'adapta el fitxer canònic de la branca, no es restaura cap GET ni mecanisme fiscal legacy.

## Proves realment executades

PHP 8.4.24 CLI, classe **byte-idèntica** al Git blob verificat amb `git hash-object`; layout relatiu `intranet/tests/` i dobles de `ConnexioWeb` i `Uc002PaymentSearch::positiveId`. No hi ha una connexió mysqli real en aquesta prova.

| Fase | Resultat |
| --- | --- |
| RED amb blob anterior `3bb930fa4e9ffeeb9ff0a166c1ee3096c5bf65be` | **6 PASS, 2 FAIL**, exit 1 |
| GREEN amb blob nou `3935f18c...` | **8 PASS, 0 FAIL**, exit 0 |
| Lints PHP de classe i test | **2 PASS** |

[Evidència completa RED/GREEN](../../05-proves-i-evidencies/UC-002/2026-10-21-mysqli-fetch-termination-redgreen.log).

**NO EXECUTAT:** runner UC-002 complet contra checkout íntegre; MySQL8/mysqli real, HTTP/HMAC/CSRF/rols, DOM, concurrència, SMTP, AEAT, proves DEV/PRE/PROD. Els 8 PASS no són una certificació d'acceptació operativa. La suite de regressió WEB prèvia queda pendent de reexecució conjunta al nou HEAD.

## Límit i dependències

**SUPERADA PARCIALMENT:** lectura WEB que confonia `false` amb final de dades; no se superen els 503 de la cerca/registre preparats ni els 410 dels mutadors GET antics. #929 continua propietària de F1 manual i prova bancària, #1167/#1130 del modal/notes, #969 de notificacions CURS i #946 del journal. DEC-UC088 de main exigeix un receptor fiscal per CHARGE i és un criteri d'integració, no objecte d'aquest canvi.

**#903: OPEN/DRAFT, UC-002 PARCIAL/NO-GO**. Cap merge, migració/DDL, canvi de flags, FTP, dada real, cobrament, SMTP ni desplegament.
