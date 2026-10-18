# UC-008 · Proves PHP natives del contracte d'evidències (18/10/2026)

**Abast:** execució local offline de regressions del validador UC-008 i comprovacions sintètiques del bridge. **No és una evidència PRE, no és E2E ni autoritza cap activació.**

## Referències exactes

- Branca candidata: `fix/uc008-evidence-contract-20261018`, PR #1159 (DRAFT, sense merge).
- Base original de PR: `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. Main reconsultat: `ad46034fa540eb50013149d2db46b833623e7eac`; 115 commits nous i zero solapaments dels onze paths de la PR segons compare.
- `sif/scripts/lib/Uc008EvidenceContract.php`: Git blob **`97cae32fa1b0733364ad5f56b23f4bc1b7ce71f2`**.
- `sif/tests/run-uc008-evidence-contract.php`: Git blob **`10ae3146a77d053096e111676408dd57ae7c78b3`**.
- `intranet/SifUc008BridgeEvidence.php`: Git blob **`2a0dae1512902b18265d5b710df5086351224d52`**.
- `intranet/scripts/uc008-bridge-preflight.php`: Git blob **`b6cef947c6c263dfe3b17f49668b790d0275fb52`**.

Aquests blobs s'han reconstruït en una còpia local separada per GitHub Contents i s'han comparat amb `git hash-object`, amb els quatre SHA idèntics als de la PR. No s'ha clonat o modificat el repositori original/codi-drive ni un hosting.

## Resultats reproduïbles executats

Entorn **PHP 8.4.24 CLI**, sense BD, xarxa, credencials, HMAC signat o dades reals.

| Comprovació | Resultat | Precisió |
| --- | --- | --- |
| `php -l` helper i runner PHP d'evidències | PASS / PASS | Blobs exactes de GitHub |
| `php sif/tests/run-uc008-evidence-contract.php` | **24 PASS, 0 FAIL, exit 0** | Runner complet de GitHub amb fixtures purament sintètiques |
| `php -l intranet/SifUc008BridgeEvidence.php` | PASS | Blob exacte |
| `php -l intranet/scripts/uc008-bridge-preflight.php` | PASS | Blob exacte |
| `SIF_ENV=production php intranet/scripts/uc008-bridge-preflight.php` | **exit 2**, `UC008_PRE_BRIDGE_ENVIRONMENT_BLOCKED` | Sense carregar clients, BD ni configuració; el CLI és exactament el de GitHub |
| Classe bridge, 20 casos de contracte sintètic en PHP | **20 PASS, 0 FAIL** | Helper canònic exacte amb factories i mini JS/PHP **locals simulats**; NO és el runner canònic de 23 casos ni els clients reals |

Les 24 regressions PHP inclouen els dos nous negatius d'una data impossible: el PHP anterior normalitzava `2026-10-18T11:58:60+02:00` amb un warning i podia acceptar-la com a recent. Ara `DateTimeImmutable::getLastErrors()` fa fallar tancat dates/hores normalitzades. El cas es va reproduir en el blob anterior i es va verificar corregit en el blob nou.

## NO EXECUTAT / límits

No s'ha executat el runner complet del bridge amb els constructors canònics SIF ni JS/PHP de la pàgina real, ni la suite PHP/MySQL general, concurrència, anti-replay d'actions amb DB, HTTP/HMAC/CSRF, navegador, sessió/ACL, menu real `intra_pre`, Redsys, SMTP, PDF, AEAT ni PRE E2E. Les verificacions ajornades expressament continuen ajornades. Aquestes proves són suficients només per a l'abast pur indicat i el bloqueig de producció del CLI.

**Dependències:** #864 gestiona JS del panell SIF, #920 lifecycle/AEAT, #1023 inventari del menú DEV i #819 projecte de notificacions; cap delta propietari duplicat. El productor de menú PRE i el lector restringit a `intra_pre` continuen pendents de decisió i integració. `original/` i `codi-drive/` no s'han modificat.

**Estat:** DOCUMENTAT i IMPLEMENTAT **en branca**, PROVAT parcialment en PHP natiu offline, VERIFICAT en entorn NO, DESPLEGAT NO, UC-008 OBERTA/NO-GO. Cap merge, FTP, DDL, migracions, flags ni desplegament.
