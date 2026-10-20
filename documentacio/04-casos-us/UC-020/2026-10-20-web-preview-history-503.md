# UC-020a — HTTP 503 del preview si no es pot consultar Alumne PrisMa o Jornada

**Data:** 20/10/2026. **Main analitzat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **PR propietària:** [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963), branca `fix/uc020-ap-fallback-preview-20261016`, DRAFT i sense merge. **Canvi selectiu sense DDL, flags ni desplegament.**

## Defecte reproduït en PHP real

El preview `web/ajax/calcularPreu.php` ja implementa a `main` la seqüència Carnet Jove denegat → Alumne PrisMa → tarifa ordinària de #1013. Però, quan els lectors reals d'historial AP o Jornada de [#1156](https://github.com/orgmeriemprismacat-del/verifactu/pull/1156) retornen una indisponibilitat tècnica `COURSE_AP_HISTORY_QUERY_FAILED` o `COURSE_JORNADA_HISTORY_QUERY_FAILED` (excepció 503), el `catch(Exception)` actual envia `missatgeError(503)` **sense establir HTTP 503**. La resposta HTTP continuava en 200, una via ambigua per al JavaScript del preu i la reconfirmació comercial.

**Font exacta de `main`:** blob `52702a7beecc9ce38b3e78281520047e7d711304`. **Font #963 prèvia:** blob `8ea0cd55b2b3825ec86cc9bbd5566ceab89328f6`. Una comparació byte-a-byte ha confirmat que aquestes dues fonts només diferien en `$stmtDesc->num_rows()` antic a #963 vs la propietat correcta `$stmtDesc->num_rows` a `main`. La correcció aplica la base exacta de `main` i el canvi petit del contracte 503, **sense copiar el fitxer antic de la PR**.

## Implementació

**Nou blob `web/ajax/calcularPreu.php`:** `87b275d8bd42e6688e7eec95e569849e6d0b0927`.

Quan l'excepció conté exclusivament un dels dos codis tècnics coneguts de consulta, el preview respon amb **HTTP 503** i un missatge genèric de verificació del descompte, sense SQL ni identificador personal, i impedeix retornar un preu seleccionat. La fallada Carnet Jove continua amb la seva pròpia resposta 503; un alumne **realment inelegible** continua el fallback amb HTTP 200; els descomptes aprovats i l'import del preview no canvien. No es modifica l'API PAY, el POST canònic, el checkout ni la política AP V2.

**Dependències:** les dues consultes WEB `buscarAlumnePrisMa/buscarAlumneJornada` tenen l'enduriment a la PR propietària #1156, encara no a `main`. La peça #963 només garanteix que el preview no es mengi el seu error un cop integrades les fonts. El codi principal del fallback #1013 **ja és a `main`**; no es reobre ni s'importa sencer #963.

## Evidència de test executable

[Runner nou](../../../web/tests/uc020_preview_error_http_503_offline.php) blob `2581f25afd14d60676cdffd2c68c342a9f692beb`. PHP 8.4.24, sistema local, endpoint PHP **complet i byte-idèntic** a GitHub, test amb una còpia efímera del fitxer original a un directori amb `include` sintètics: cap mysqli, SOAP, servidor HTTP o dades personals reals. Simula excepcions dels adaptadors amb els dos codis de #1156, retorns elegibles/no elegibles i Carnet Jove deshabilitat.

| Versió executable | PASS | FAIL | Exit |
| --- | ---: | ---: | ---: |
| `main` byte-exacte `52702a7...` | 6 | 2 | 1 |
| correcció `87b275d...` | **8** | **0** | 0 |

`php -l` del preview i runner: **PASS**, hashes contrastats amb `git hash-object`. L'error local inicial d'un fixture que feia `echo` entre casos (capçaleres CLI ja enviades) es va corregir amb un buffer exterior; **els 8 PASS finals són sobre el PHP de producció, no una simulació del `catch`**. El test no prova un navegador AJAX real, la validació CSRF, la privacitat de `doc` al GET ni HTTP real; aquests gates segueixen PENDENTS.

**Estat:** patch **EN BRANCA PROPIETÀRIA** i provat offline; no integrat ni desplegat. L'UC-020b sensible encara no disposa de decisions suficients per habilitar tipus 5–8. No merge, DDL, FTP, flags, HMAC, Redsys o AEAT.


## Addenda 20/10/2026 — tarifa base i descomptes també fail-closed

**Revisió selectiva del mateix preview:** la versió que ja rescatava els errors d'historial (blob `87b275d8bd42e6688e7eec95e569849e6d0b0927`) encara executava `SELECT IMPORT FROM preu` i `SELECT TIPUS,... FROM descomptes` sense verificar els booleans de MySQLi. Amb driver no excepcional, un `prepare/execute/store_result/bind_result/fetch=false` podia mostrar un preu incorrecte amb **HTTP 200** o un error genèric igualment 200. Amb excepcions SQL, el `catch(Exception)` anterior no garantia 503.

**Nou codi executable** `web/ajax/calcularPreu.php` blob `d88442c11863b0a3a3e71fe5afe00cee4677b065`: valida les dues consultes i el resultat `mysqli_stmt::errno` després de llegir el resultat. Els dos errors `COURSE_PREVIEW_BASE_QUERY_FAILED` i `COURSE_PREVIEW_DISCOUNT_QUERY_FAILED`, o `mysqli_sql_exception`, donen **HTTP 503** amb text públic genèric sense SQL ni DNI. Les absències legítimes de descompte, Carnet Jove i AP/Jornada mantenen la semàntica de #1013. La font és el mateix preview ja adaptat a #963: **no** s'ha recuperat la versió històrica amb `num_rows()` ni duplicat els lectors propietaris de #1156.

**Regressió d'endpoint complet** `web/tests/uc020_preview_error_http_503_offline.php` blob `c8fc17ff9a09b301b683f588cf13c29270772be4`: s'ha executat el PHP complet des de les fonts amb el mateix SHA Git, amb fixtures de connexió, preus, carnet i historial. PHP CLI 8.4.24, **baseline 8 PASS / 22 FAIL, exit 1**, corregit **30 PASS / 0 FAIL, exit 0**; `php -l` del preview i test PASS. [Evidència detallada](../../05-proves-i-evidencies/UC-020/2026-10-20-preview-base-discount-30-pass.md). Els errors es proven amb PDO absent i MySQLi sintètic, sense connexió a servidor; les 30 comprovacions **no són HTTP amb navegador real** ni proves de base de dades.

**Estat:** nova funcionalitat de recuperació implementada **únicament en #963 DRAFT**. No s'ha revalidat la combinació física amb #1156/#1052/#973, ni s'ha fet merge, HMAC, SOAP, Redsys, DDL, SMTP, flags, FTP o deploy. El conjunt UC-020 encara és **PARCIAL / NO-GO**.
