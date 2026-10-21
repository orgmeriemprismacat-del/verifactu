# UC-002 — ACL actual: vinculació i lectura SQL completes o fallada tancada

**Data:** 20/10/2026. **Propietària:** PR #903, sense duplicar fronts. **Main revisat:** `829ac867d93b27bafeba83ed4f626545774589dc`. `AGENTS.md`, protocol, registre i DEC-FRAC vigents consultats. Cap decisió comercial/fiscal nova.

## Defecte

A `intranet/Uc002PaymentAccess.php::open()`, la lectura de `apartats(URL='/alumnes/pagaments/')` comprovava `execute()` i `num_rows=1`, però ometia validar el resultat de `mysqli_stmt::bind_param()`, `store_result()` i `bind_result()`. Una fallada del buffer podia aparèixer com un error de política absent (403), i altres fallades de vinculació no es distingien abans de continuar el flux d'autorització. No es disposa d'evidència d'explotació a MySQL; és un defecte de control de contracte de lectura.

## Codi implementat

- `readRoutePolicy(object $db)`, mètode privat invocat des de `open()`, conserva **la consulta SELECT i la ruta fixa**. Exigeix `bind_param`, `execute`, `store_result`, `bind_result` i `fetch` iguals a `true`. Un error de driver retorna 503 abans de concedir permisos.
- La consulta amb 0 o 2 files continua en 403 (absent o ambigua); només 1 fila llegida completament es passa a `assertPermissions()`, que segueix comprovant rols actuals de lectura i edició. La connexió continua tancant-se a `finally`.
- Nou test `intranet/tests/uc002-access-query-fail-closed-test.php` amb ReflectionMethod sobre el mètode **real** i stmt/connexió sintètics; no executa `open()` ni una sessió real. Nou cas al runner global, sense retirar cap altra prova.
- El fake històric de `uc002-access-runtime-test.php` ara imita el contracte bool de `mysqli_stmt` a `bind_param/store_result/bind_result`. Cal reexecutar el test complet de sessió i origen al checkout íntegre: aquesta actualització no és una prova PASS seva.

**Blobs versionats:** `Uc002PaymentAccess.php@50bce05104333edaa67269ccf66c5832f59d9def`, `uc002-access-query-fail-closed-test.php@3df5b1bcb122803e595126b5cb32a8546158e0b9`, fake anterior actualitzat `uc002-access-runtime-test.php@f5dc30131b11d29cb55b44e8395a265da48c179a`, runner `run-uc002-tombstones.sh@80345fea67a8f576795b8fb1a8a40d25dfa175f7`.

## Proves realment executades

`php -l` de les dues fonts PHP: **2 PASS**. Executat `php intranet/tests/uc002-access-query-fail-closed-test.php` amb PHP CLI 8.4.24 i fitxers idèntics als blobs remots: **9 PASS / 0 FAIL**. Casos: una política completa, política 0/2 files, `bind_param=false` sense execute, `execute=false` sense store, `store_result=false` → 503, `bind_result=false` sense fetch, `fetch=false` → 503 i rol lector sense permís d'editar. [Evidència](../../05-proves-i-evidencies/UC-002/2026-10-20-acl-sql-read-offline.log).

**No executat:** test de sessió complet amb `comprovarSessio.php` i `SifAuthenticatedActor`, runner compartit complet, mysqli/MySQL8 real, ACL de BD física, HMAC/CSRF HTTP, navegador, concurrència, notificacions, AEAT i PRE/PROD. Sense cap sessió/dades/rol productiu.

## Integració i SUPERADA PER

**SUPERADA PARCIALMENT** només la lectura de les tres respostes `mysqli_stmt` que no es comprovaven a l'ACL UC-002. No es reescriu la ruta ni s'afegeixen permisos. `main` encara no té el workspace de #903; els endpoints HTTP 503 i 410 romanen, i la compatibilitat amb #929 (F1 manual), #1167/#1130 (modal), #969/#946 (notificacions/projecció) i la decisió UC-088 de receptor únic per pagament s'han d'acreditar en integració, no aquí.

```bash
php -l intranet/Uc002PaymentAccess.php
php -l intranet/tests/uc002-access-query-fail-closed-test.php
php intranet/tests/uc002-access-query-fail-closed-test.php
php intranet/tests/uc002-access-runtime-test.php
bash intranet/tests/run-uc002-tombstones.sh
```

Cap merge, DDL/migració, flags, FTP, SMTP, CHARGE, dada real ni desplegament. **UC-002 global: DRAFT / PARCIAL / NO-GO.**
