# UC-008/081 · Identitat exacta de claus idempotents davant col·lacions SQL (19/10/2026)

**Estat:** correcció selectiva implementada **només** a la branca `integration/uc008-uc081-selective-20261018` / PR #1176, no integrada a main. No s'han canviat les PR propietàries #920/#864, el model fiscal, el journal històric o la BD. **NO-GO PRE/PROD.**

## Defecte i abast

A MySQL una columna VARCHAR amb col·lació insensible a majúscules/accents pot fer que `WHERE IDEMPOTENCY_KEY = ?` retorni una fila amb un valor emmagatzemat **no idèntic byte a byte** al sol·licitat. L'índex únic continua útil per trobar un candidat, però no prova que sigui la mateixa comanda. Això afecta tant la comprovació read-only de recuperació (`recover`) com els replays del journal i l'alta `OPEN` que recuperen una acció/incident existent.

**Invariant obligatori:** `RECORDED` i `reused=true` només amb clau guardada idèntica a la clau sol·licitada (`hash_equals`). Si la consulta retorna una clau diferent, cal fallar tancat: `REVIEW_REQUIRED` a la consulta read-only, **409 conflict** al camí de creació/replay. Una col·lisió per col·lació no autoritza un nou intent ni una duplicació fiscal.

## Codi promogut a la candidata, sense duplicar #920

| Ruta | Canvi | Blob Git |
| --- | --- | --- |
| `sif/src/Service/IncidentOperationRecovery.php` | Incloure la clau emmagatzemada a `SELECT` i comparar-la amb `hash_equals` abans de tornar `RECORDED` | `fdf6d52fd28617f0f111f24333b599469b7fa634` |
| `sif/src/Repository/IncidentActionRepository.php` | `findByIdempotencyKey` rebutja amb 409 una fila diferent, també quan fa `FOR UPDATE` després de duplicate-key | `4720399cbe9b8f4182999a4faf3644bb65bb64ac` |
| `sif/src/Repository/IncidentRepository.php` | Mateixa comprovació per a la recuperació de l'incident `OPEN` | `e05de3bc2c8f971ae92e489e4a9b8e40e706e1b9` |
| `sif/tests/run-uc008-server-recovery-no-db.php` | Model PDO insensible a case i regressió de clau no exacta, comprovació de la projecció SELECT | `e8e9ba2be31cc03ec28a5c004c1fac28a21ac667` |
| `sif/tests/run-uc008-action-key-exactness.php` | Tests offline de replays regulars i locking per al journal d'accions i `OPEN`, inclosa fila amb clau retornada absent | `f37a562e9fdb18b4d8f969b9c5f41409c88b8146` |
| `.github/workflows/uc008-integrated-offline.yml` | Afegit lint i runner PHP de col·lació al workflow combinat | En aquesta branca |

Els guards no canvien l'estructura SQL, els valors històrics, els hash de payload ni els criteris fiscals. El codi de #920 es modifica **només en aquesta composició**, no a la branca font; el propietari de #920 ha de conèixer i incorporar aquesta conciliació en el seu treball.

## Evidència real i delimitacions

- **PHP 8.4.24 CLI natiu**: es va reconstruir `IncidentOperationRecovery.php` a partir del contingut GitHub, es va verificar `git hash-object` igual al blob `fdf6d52f...` i `php -l` PASS.
- Es van executar **15 casos natius / 15 PASS / 0 FAIL** contra aquest helper exacte, amb `PDO` simulat que fa `strcasecmp` per imitar una col·lació SQL case-insensitive: confirmació exacta, no confirmació case-folded, fila absent, actor/tipus/correlació/UUID equivocats, prohibició de retry, absència de filtració de clau i els cinc tipus d'acció.
- **Control negatiu exacte**: l'antic helper reconstruït va coincidir amb el blob Git `93c6fba5bc91a3d6fa61708765fcf6c53663dd32`. El mateix test natiu contra l'antic helper va donar **14 PASS / 1 FAIL**, concretament confirmava falsament la clau case-folded. El corregit dona 15/15. No són tests de MySQL real.
- Els dos runners versionats del repositori s'han ampliat per cobrir el lookup i els repositoris, inclosos `FOR UPDATE`, claus absents i col·lisions; **la suite versionada completa sobre el HEAD integrat encara no s'ha executat nativament** per manca d'un checkout de la repo privada a l'executor disponible.
- **NO EXECUTAT:** aïllament REPEATABLE READ amb MySQL 8 i col·lació real del hosting, concurrència `INSERT` vs duplicate-key, rollback/savepoint i replay UC-081, navegador/session/CSRF, menú PRE, projector #819 o desplegament. Els resultats de GitHub Actions amb `steps=null` no acrediten PASS o regressió funcional.

## Límits i governança

No es canvia una decisió funcional/fiscal sense aprovació. La custòdia durable `pre-submit` entre pestanyes, sessions i dispositius continua **PENDENT DE DECISIÓ**. La correcció d'identitat exacta evita un tipus concret de falsa confirmació o reuse, però no resol totes les dependències d'UC-008. Revalidar els SHA de #920 i main abans de qualsevol promoció. **DOCUMENTAT i IMPLEMENTAT en branca; PROVAT PARCIALMENT; VERIFICAT EN ENTORN NO; DESPLEGAT NO.**
