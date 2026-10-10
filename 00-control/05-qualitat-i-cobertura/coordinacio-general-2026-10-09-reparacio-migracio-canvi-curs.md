# Reparació transversal de l'ordre de migracions de canvi de curs

**Propietari del lot:** Codex GENERAL. **Branca:** `codex/course-change-migration-repair-2026-10-09`. **Base de les proves:** `3696eefb3125925bfd9a6a84b0674a0ae34e1595`. **Base incorporada abans de publicar:** `36d26dcdb73bcf325120bfd16884cb4f02a84349`; cap diferència a migracions, motor, bootstrap ni suport de tests entre aquests dos talls.

## Problema i límit del canvi

La [PR #308](https://github.com/orgmeriemprismacat-del/verifactu/pull/308) ha reproduït G-GENERAL-SCHEMA-01 en una BD MySQL nova: error 3734 abans dels tests. La migració de setembre crea `course_change_event.UUID_CHANGE`; l'orquestració posterior espera `UUID_EVENT`. `CREATE TABLE IF NOT EXISTS` no transforma la taula antiga i la primera FK econòmica falla.

Aquest lot extreu **només** [2026_10_04_000034_prepare_course_change_event_legacy.sql](../../sif/database/migrations/2026_10_04_000034_prepare_course_change_event_legacy.sql) de la [PR #217](https://github.com/orgmeriemprismacat-del/verifactu/pull/217), HEAD `92c232a06dbc3f8ca504b4afbc281e79dd043251`. Blob idèntic: `9c914b416c622ffd8bb2f4df125030ca21e931d6`. No es canvia SQL aplicat anteriorment, cap servei funcional, cap endpoint, `original/` ni `codi-drive/`.

Si la taula té `UUID_CHANGE`, no té `UUID_EVENT` i el nom d'arxiu encara no existeix, la preparació la renombra a `course_change_event_legacy_20260915`. La migració d'orquestració existent pot crear la taula nova. Les files històriques queden preservades a l'arxiu; **no** es converteixen ni es fan visibles automàticament a la nova API.

## Propietat i compatibilitat

Consultades les 59 PR obertes i els diffs de fitxers d'UC-006/010/005 rellevants. La preparació pertany a UC-006 (#217); se'n manté el nom i el hash perquè la integració futura no creï un segon contracte de migració. UC-010 treballa `MigrationRunner`, `TestDatabase` i el ledger a [#320](https://github.com/orgmeriemprismacat-del/verifactu/pull/320), HEAD examinat `583fc89bcee924c77484ed6c482a410f3f34ac64`; aquests fitxers no es modifiquen en aquest lot. Les migracions i serveis econòmics/fiscals de #217/#312 continuen separats.

Fitxers propis: preparació existent, [runner de regressions](../../sif/tests/run-course-change-migration-tests.php), [workflow específic](../../.github/workflows/course-change-migration-checks.yml) i aquest registre. Les PR #308/#330 es conserven independents i no es reescriuen.

## Proves reproduïbles

El runner necessita `SIF_ENV=test`, DSN MySQL local admès per `TestDatabase` i una **BD dedicada completament buida**. Refusa una BD amb taules abans de fer cap neteja. Manté el mateix lock `sif_tests:<database>` que la suite global; només elimina les taules creades dins de la BD que ha comprovat buida al començament. No s'ha d'apuntar a una BD amb dades a conservar.

```text
php -l sif/tests/run-course-change-migration-tests.php
php sif/tests/run-course-change-migration-tests.php
php sif/tests/run-tests.php
```

Les dues darreres ordres requereixen entorn de proves; la global també exigeix les connexions legacy sintètiques descrites a `sif/tests/README.md`. El runner de migracions buida els seus objectes al final perquè la global pugui crear l'esquema des de zero.

| Escenari | Què s'ha de demostrar |
|---|---|
| BD buida | Totes les migracions i la inspecció de l'esquema arriben al final |
| Reexecució | Mateixos hashes al ledger i dada sentinella conservada |
| Upgrade amb històric | Files idèntiques a l'arxiu, FK entrant redirigida i encara exigida |
| DDL parcial original | Error 3734 reproduït sense la preparació; després recuperació completa |
| Rename sense ledger | Reintent després del commit del rename conserva les files i completa l'orquestració |
| Esquema ja canònic | No es renombra la taula moderna encara que falti l'entrada de preparació |
| Nom d'arxiu ocupat | Cap taula sobreescrita; esquema continua bloquejat i requereix reconciliació |
| Hash històric alterat | Rebuig abans de renombrar cap taula |

El workflow usa PHP 8.4 i un servei MySQL 8.4 descartable; s'activa en canvis d'esquema, motor, proteccions de test o runner. Permisos de lectura, timeout de 15 minuts i checkout sense credencials persistides. L'execució local usa PHP 8.4.22 i MySQL 8.0.40; no s'equipara a una execució Linux/MySQL 8.4.

### Resultat observat

**8 escenaris PASS, 0 FAIL**, amb MySQL real a `127.0.0.1:13319`, compte limitat a bases de prova i fonts Git exactes. Les vuit files de la taula anterior han passat. La migració coincideix amb el blob d'UC-006, sense canviar cap byte. PHP lint del runner, `actionlint 1.7.12` (sense ShellCheck/pyflakes) i `git diff --check`: correctes.

La suite global posterior supera ara la preparació de l'esquema, però acaba amb **exit 255 en carregar els tests**, abans d'executar-los: error de sintaxi a `sif/tests/Integration/BankReceiptPaymentContractTest.php:27`, on s'interpola incorrectament un fragment literal amb `$payload`/`$actor`. **No és una suite global verda.** La correcció d'aquest bloqueig independent s'ha de validar en un lot separat, respectant #229 (UC-001). El lint preliminar també detecta `sif/src/Service/CreditBalancePayloadBuilder.php:73`, que conté `\n` literals dins d'una crida; dependències de #166/#147. Cap d'aquests dos fitxers es modifica en aquesta reparació d'esquema.

Evidència local ignorada: `sif/var/qa-course-change-20261009/`. `migration-tests.log` SHA-256 `402d4224b751ae9b23da51cde3687a3404631b1d4bef0f3a2d3bf8a43d9ba521`; `sif-suite.stderr.log` SHA-256 `c201d5300823ef07b9d8343013aabb26dd3c424271ec1e1c868ea6083af1c314`. Preparació, proves i aturada: 285 s. Shutdown complet del servidor verificat al log; cap procés MySQL propi restant. No es publiquen dades, credencials ni logs runtime complets.

| Estat | Aquest lot |
|---|---|
| DOCUMENTAT | Font UC-006, compatibilitat, casos i resultats |
| IMPLEMENTAT | Preparació additiva existent, runner i workflow específic |
| PROVAT | 8/8 regressions MySQL locals |
| VERIFICAT | Reparació de l'esquema i conservació de dades només als escenaris sintètics descrits |
| DESPLEGAT | No; sense merge automàtic ni operació en entorns reals |
| PENDENT | Suite global, CI Linux/MySQL 8.4 i revisió d'upgrade amb UC-006/010 |

La CI remota té el bloqueig de compte prèviament acreditat a #308 (jobs sense passos; Billing & plans). El lot queda per revisió i no acredita cutover de cap UC.

## Gates d'operació

MySQL fa commit implícit en DDL: aquesta preparació no és un rollback transaccional. La prova de reintent cobreix la interrupció entre rename i ledger; no substitueix una còpia recuperable ni l'aturada coordinada dels writers. Vegeu [commits implícits](https://dev.mysql.com/doc/refman/8.0/en/implicit-commit.html).

Els privilegis concedits específicament sobre una taula no migren automàticament amb el nom. El compte operatiu, grants, views, triggers, lectors antics i restauració s'han de revisar abans d'un upgrade real. Font: [MySQL RENAME TABLE](https://dev.mysql.com/doc/refman/8.0/en/rename-table.html). Aquest lot no autoritza desplegament ni resol la conversió funcional de dades històriques.
