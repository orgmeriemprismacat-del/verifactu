# UC-002 — La cerca WEB falla tancada si `bind_param` o `bind_result` falla

**Data:** 20/10/2026. **Propietari:** PR #903, sense PR competidora.
**Tall d'auditoria:** `main@829ac867d93b27bafeba83ed4f626545774589dc`; `#903@50f6e577ec1d824e5e1d463026dc1eeae641e2ba` abans del canvi. `AGENTS.md`, registre, protocol i DEC-FRAC consultats. La decisió UC-088 de receptor fiscal únic per pagament ja apareix a aquest `main`; no és modificada per aquest lot.

## Defecte reproduït

`intranet/Uc002PaymentWebLookup.php::enrollments()` i `::gift()` comprovaven `execute()` i `store_result()`, però ignoraven el valor booleà de `bind_param()` i `bind_result()`. Amb un `mysqli_stmt` que torna `false` i la resta del doble continua, podia sortir una cerca aparentment vàlida, sense haver vinculat correctament l'entrada o el resultat. Això no certifica que hi hagi una fallada concreta al MySQL de l'entorn; és un defecte del contracte d'errors del codi preparat.

**Abans del canvi**, la regressió sintètica tenia **4 PASS / 4 FAIL esperats**. Les quatre fallades eren les dues operacions de cerca × els dos bindings amb resultat `false`.

## Correcció executable a la mateixa branca propietària

- `bind_param('s', ... ) !== true` → excepció `RuntimeException` 502 **abans d'executar** la consulta, per DNI/NIF i regal.
- `bind_result(...) !== true` → excepció 502 **abans del primer `fetch`**, en els dos SELECT.
- Es conserva `finally` amb `desconectarBD()`, les comprovacions de `execute/store_result`, els límits i les consultes SELECT preparades.
- `intranet/tests/uc002-web-binding-guard-test.php`: vuit casos independents sense SQL: èxits, buits legítims i retorn `false` de cada vinculació per a DNI i regal. El runner `intranet/tests/run-uc002-tombstones.sh` els inclou, sense eliminar proves existents.

**Procedència:** adaptació de `#903:intranet/Uc002PaymentWebLookup.php@2b6ab594ef5526020c8e4c317e208468433899a5`, no restauració de `original/` ni de `codi-drive/`. Nou blob de codi `3bb930fa4e9ffeeb9ff0a166c1ee3096c5bf65be`; blob del test `b6119a4baafa4c6a8b490e2d41fe5e2741bd9379`. Canvis de codi/test/runner limitats a #903.

## Evidència i límits

**PASS local:** PHP CLI 8.4.24; dos `php -l` correctes; **8 PASS / 0 FAIL** al mateix codi/test (SHA Git idèntics als publicats). La prova ha carregat `Uc002PaymentWebLookup.php` exacte amb dobles aïllats de `ConnexioWeb` i `Uc002PaymentSearch::positiveId`; no és l'aplicació completa ni `mysqli` real.

**NO EXECUTAT:** runner complet del checkout després del commit, MySQL8 real, compatibilitat mysqli, HTTP/HMAC/CSRF/sessió/rols, navegació, concurrència, SMTP/AEAT i PRE/PROD. Els resultats previs de #903 no s'atribueixen a aquest HEAD.

```bash
php -l intranet/Uc002PaymentWebLookup.php
php -l intranet/tests/uc002-web-binding-guard-test.php
php intranet/tests/uc002-web-binding-guard-test.php
bash intranet/tests/run-uc002-tombstones.sh
```

## Integració i bloquejos no superats

Les entrades preparades continuen **503 incondicional** i els dos GET mutadors antics, **410**. #929 conserva l'emissor MANUAL F1 i la prova bancària pendent, #1167/#1130 el modal/notes, #969 notificacions CURS, #946 el journal, #1016/#1180/#1185 proves/inspectors independents. Aquest canvi **no acredita** factura, CHARGE, conciliació entre PR, ni entorn. DEC-FRAC vigent i el criteri UC-088 no s'alteren. La UC global es manté **PARCIAL / NO-GO**.

**SUPERADA PARCIALMENT** la fotografia de la cerca WEB anterior exclusivament quant als retorns `false` de binding. Es manté intacte l'històric i el NO-GO de les altres branques.

Cap merge, migració, DDL, FTP, SMTP, flags, dades reals ni desplegament.


## Revalidació de la ruta canònica del test — 20/10/2026

**SUPERADA PARCIALMENT** l'afirmació inicial de 8 PASS: aquells 8 casos s'havien executat amb el test situat a la mateixa carpeta que el servei. Quan s'ha situat el fitxer a la seva ruta real `intranet/tests/`, ha fallat amb error fatal perquè el `require_once __DIR__` apuntava a `intranet/tests/Uc002PaymentWebLookup.php` (no existent). **Correcció publicada:** `require_once dirname(__DIR__) . '/Uc002PaymentWebLookup.php';` en el test, bloc SHA `9d8c938cec111385b03939b62f4122ef9b8b5704`.

Nova execució PHP CLI 8.4.24 des de l'estructura real del test amb dobles de dependències, **2 lints PASS + 8/8 PASS**, font `Uc002PaymentWebLookup.php@3bb930fa4e9ffeeb9ff0a166c1ee3096c5bf65be`. [Evidència versionada](../../05-proves-i-evidencies/UC-002/2026-10-20-web-binding-native-realpath.log). No s'ha executat tot el checkout ni cap SQL real.

El fake preexistent `intranet/tests/uc002-search-and-channel-test.php` retornava `void` a `bind_param` i `bind_result`, ara retorna `bool true` com el contracte real de mysqli; blob actual `90d4c79ab4606375327a8d73c3b5b2079a4d961f`. Això és una correcció de fixture, **no** una afirmació que la suite preexistent hagi passat al HEAD. Encara NO EXECUTAT el runner complet del checkout, MySQL8, PHP amb extensió mysqli real o E2E. No es toquen ni se superen 503/410 o dependències externes.
