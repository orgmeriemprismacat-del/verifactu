# UC-002 — WEB SELECT: no confondre error del buffer SQL amb cerca buida (20/10/2026)

**Abast i SHA:** correcció exclusiva a la branca propietària [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903), a partir de `55429f5c87db2120de6c05e77598f7a9f2230a91`; `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` consultat. `AGENTS.md`, registre, protocol i decisions de fraccionament vigents. No introdueix cap regla fiscal nova.

## Error real reproduït

`intranet/Uc002PaymentWebLookup.php::enrollments()` i `::gift()` executaven `store_result()` sense comprovar-ne el retorn booleà. Amb un buffer fallit i `num_rows=0`, podien retornar `[]` o `['id'=>null,'factura_relacionada'=>null]` encara que la consulta SQL no s'hagués completat. Aquesta absència aparent no demostra que no hi hagi matrícules, regals o factures històriques. **La cerca mai és autoritat per emetre factura**, i el 503 de la ruta roman intacte, però la lectura ha de fallar de forma explícita.

## Implementació

- Les dues consultes preparades comproven `$stmt->store_result() !== true` i llancen `RuntimeException(..., 502)` abans de mirar `num_rows`.
- Es mantenen consultes SELECT parametrizades, límits 201/2, comprovació d'ID exacte i `finally` amb tancament de la connexió també en error.
- Les fixtures canòniques de `uc002-search-and-channel-test.php` implementen ara el retorn booleà real de `mysqli_stmt::store_result()` i inclouen el cas 502 en cadascuna de les dues operacions.
- S'afegeix una bateria CLI de 10 casos amb dobles de PDO/mysqli de només lectura: èxit, absent legítim, `store_result=false`, `execute=false`, regal duplicat i llistat massa gran. Cap SQL real ni mutació.

**Procedència:** s'adapta el fitxer executable de #903, no es copia de `codi-drive/` ni `original/`. Les rutes 503/410, el nucli PAY, la PR #929 de fraccions, #1167 del modal, #1130 dels assets, #969 de notificacions i #946 de journal continuen fora d'aquest lot. **SUPERADA PARCIALMENT** només la interpretació d'un error de buffer com absència; totes les validacions d'entorn i NO-GO continuen pendents.

## Evidència

La font inicial de `Uc002PaymentWebLookup.php` s'ha materialitzat byte-idèntica al Git blob `f59795526a013d409ac0e12d57ab0a050ae74b9c`. Reproducció anterior: 8 PASS, **2 FAIL esperats**, precisament `store_result=false` en matrícules i regal. Després del canvi: **10 PASS / 0 FAIL**, dos `php -l` PASS, PHP 8.4.24, sense secrets ni xarxa. La prova és sobre còpia aïllada idèntica en el codi subjecte a canvi; els tests de checkout complet i MySQL real romanen **NO EXECUTATS**.

```bash
php -l intranet/Uc002PaymentWebLookup.php
php intranet/tests/uc002-web-buffer-guard-test.php
php intranet/tests/uc002-search-and-channel-test.php
bash intranet/tests/run-uc002-tombstones.sh
```

No es fa merge, DDL/migració, FTP, flags, canvis de dades, SMTP, CHARGE, factura ni desplegament. La UC global continua parcial fins al contracte fiscal del primer rebut manual i la integració segura amb els altres fronts.
