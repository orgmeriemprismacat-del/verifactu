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
