# UC-107/23 · Error de lectura a la comprovació InnoDB de recuperació V2

**Data:** 17/10/2026. **Baseline:** `main@8b7efc6d33391703e711e8cefd4119d20bb31c16`. **Decisions vigents:** DEC-UC107-CONFIRMATION-V2-2026-10-16-02 i DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03 (portal només amb binding Moodle VERIFIED; Secretaria amb autorització pròpia). Cap decisió fiscal ni de negoci nova.

## Incidència de codi comprovada

La funció privada `web/inc/Uc107ConfirmationRecovery.php::assertInnoDb()` llegeix engines de `information_schema.TABLES` abans d'iniciar la transacció d'auditoria i de generar un nou V2. A `main` feia:

```php
while ($stmt->fetch()===true) $tables[(string)$name]=strtoupper((string)$engine);
```

El contracte `mysqli_stmt::fetch()` distingeix `null` (final normal de files) de `false` (error). Si apareix `false` **després d'haver llegit totes les files requerides**, el bucle anterior acabava sense identificar l'error i podia validar un preflight incert. No hi ha prova que aquest escenari hagi passat en dades reals; és un buit de *fail-closed* a la frontera WEB.

## Correcció executable

La lectura ara conserva el resultat terminal de `fetch()`, denega `false` o altres resultats no nuls, i refusa metadades `TABLE_NAME/ENGINE` que no siguin strings. En qualsevol error dispara el codi privat `UC107_RECOVERY_AUDIT_UNAVAILABLE` / 503; el `finally` tanca el statement. Tot això és **abans de `begin_transaction()`**, de l'auditoria o de retornar un bearer. Secretaria només necessita `inscripcions` i `uc107_confirmation_reissue_audit`; portal necessita addicionalment `uc106_campus_enrollment_binding`, sempre InnoDB.

No es modifiquen el lector de matrícula, token AEAD, claus, HMAC #1088, mutex de matrícula #1095, binding UC106, SQL DDL, la flag ni permisos.

| Fitxer | Baseline / procedència | Estat del lot |
| --- | --- | --- |
| `web/inc/Uc107ConfirmationRecovery.php` | `main` blob `67767c07973ffa975147d3d8e9e3711860616b46` | Guard executable adaptat; candidat blob `b8c109e52c3cbae7d40be456da94e757b2958f58` |
| `web/tests/uc107_recovery_engine_fetch_failclosed_offline_test.php` | Nou | Regressió PHP amb mysqli sintètic, diferenciant EOF `null` i error `false` |
| `.github/workflows/uc107-recovery-metadata-offline.yml` | Nou | Només PHP lint i la regressió aïllada, no FIN |
| Aquest dossier | Nou | Causes, SHA, contracte i límits |

## Comprovacions i evidència

**Execució local efectuada:** model focal PHP 8.4.24 `php -n`, amb el cos exacte del guard reproduït en un harness sintètic, **11/11 comprovacions PASS i lint PASS**: EOF normal de Secretaria/portal, error `false` després de 2/3 files, error intermedi, MyISAM, binding Moodle absent i independència de Secretaria. **El model local no és la suite nativa del fitxer de GitHub ni equival a prova funcional del PHP complet.**

**En aquesta PR queda preparada, sense execució confirmada:** `web/tests/uc107_recovery_engine_fetch_failclosed_offline_test.php`, amb fake `mysqli` derivat de la fixture preexistent, invocació reflexiva del mètode de producció i comprovació de no iniciar la transacció ni escriure auditories davant una lectura fallida. El workflow natiu es podrà executar quan GitHub Actions informi de passos reals; `failure` amb `steps=[]` no equival a test FAIL.

**NO EXECUTAT / AJORNAT per la responsable:** 17 proves UC107-FIN, MySQL 8 físic, collation/concurrència, navegador/HTTP/TLS/Moodle, SMTP, Redsys/AEAT, integració completa i deploy. Sense canvis a `original/`, `codi-drive/`, secrets, BD, flags, FTP ni serveis externs.

## Propietat i estat

Les PR #1055, #1054, #1056, #1080 i #1082 estan integrades al `main` revisat. **#1088** (HMAC) i **#1095** (mutex SQL exacte) segueixen pendents de fusió i cap fitxer d'aquest lot se solapa amb els seus canvis. REGAL/BESCANVIA #837 roman aparcada; UC006 de canvi de curs i UC116 conserven fronts propis. Aquest increment és implementació **en branca**, no GO operatiu d'UC107 fins a la validació final.
