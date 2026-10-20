# UC-020a — 30 proves del preview real davant fallades MySQLi

**Data:** 20/10/2026. **Repo:** orgmeriemprismacat-del/verifactu. **Branca propietària:** #963 DRAFT. **`main` revisat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`.

## Fonts executades, hashes verificats amb Git

| Font | SHA Git exacte |
| --- | --- |
| Preview #963 abans de la correcció | `87b275d8bd42e6688e7eec95e569849e6d0b0927` |
| Preview corregit `web/ajax/calcularPreu.php` | `d88442c11863b0a3a3e71fe5afe00cee4677b065` |
| Runner `web/tests/uc020_preview_error_http_503_offline.php` | `c8fc17ff9a09b301b683f588cf13c29270772be4` |

**Execució local:** PHP 8.4.24, directori temporal amb còpia de l'endpoint complet i `include` sintètics. Cap connexió MySQL, SOAP, navegador, credencial, dada personal real ni xarxa. Els hashes dels dos previews (abans/després) i del runner s'han comparat amb `git hash-object`.

```sh
php -l web/ajax/calcularPreu.php
php -l web/tests/uc020_preview_error_http_503_offline.php
php web/tests/uc020_preview_error_http_503_offline.php
```

| Versió exacta del preview | PASS | FAIL | Exit |
| --- | ---: | ---: | ---: |
| #963 anterior, amb el runner ampliat | 8 | 22 | 1 |
| #963 corregit | **30** | **0** | 0 |

**Cobertura de 30 escenaris:** 8 d'historial AP/Jornada, Carnet Jove i dret real, més 22 fallades de preu base (10) o consulta de descomptes (12): `prepare=false` i excepció, `bind_param=false` i excepció, `execute=false` i excepció, `store_result=false` i excepció (descomptes), `bind_result=false` i excepció, `fetch=false` i excepció. Per a `fetch=false` de descomptes el fixture fixa `mysqli_stmt::errno=2014`; el consumidor ha de retornar HTTP 503, mai 200 amb tarifa ordinària. S'afirma exclusivament el resultat de l'endpoint PHP complet amb fixtures, no la resposta d'un servidor Apache/nginx ni el comportament de l'AJAX real.

**Seguretat i límits:** el missatge no exposa DNI, SQL o cadenes sintètiques `SECRET_SQL_`. El resultat `0|0|0|0` continua reservat a absència de descompte vàlid després d'una consulta correcta; no es torna davant errors SQL. La publicació a #963 no implica integració amb #1156/#1052 ni aprova cap dret documental 5–8. MySQL real, navegació, HMAC, SMTP, pagaments, SIF/PDF/QR/AEAT, CI amb passos i DEV/PRE/PROD **NO EXECUTAT**. No merge, migració, flags o desplegament.
