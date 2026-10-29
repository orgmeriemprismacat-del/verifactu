# UC-107/24 · No acceptar una clau mestra V2 formada només per blancs

**Data de revisió:** 17/10/2026 · **baseline:** `main@c0f89f37e07c8784fd18b080a992276b56eab98a`.
**Decisions preservades:** `DEC-UC107-CONFIRMATION-V2-2026-10-16-02` i `DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03`. No és un canvi del predicat de matrícula duplicada ni una decisió fiscal. No es modifica cap font de `original/` o `codi-drive/`.

## Defecte concret reproduït

`web/inc/Uc107ConfirmationTokenV2.php::deriveKey()` rebutjava una clau mestra buida i una massa llarga, però **acceptava** claus de 32 espais, tabuladors, retorns i fins i tot bytes NUL. Aquestes cadenes són predictibles i `hash_hkdf('sha256', ...)` sempre en deriva el mateix AES-256-GCM. Amb una clau de configuració així, un atacant podria calcular un `uc107v2.` amb un ID triat i un tag GCM vàlid, fent inútil l'autenticació criptogràfica d'aquell token.

El primer test natiu sobre el **blob original** `0d5a10e46a992c3f704a15b125be42806b70ce77` fallava com s'esperava amb `UC107_V2_MASTER_KEY_UNEXPECTED_ACCEPT` (PHP exit 255). Això **no acredita** que WEB/PAY reals hagin tingut mai una clau feble; és una protecció contra una configuració manifestament incorrecta.

## Correcció mínima, sense canviar tokens legítims

Ara la validació compartida `deriveKey()` afegeix `trim($masterKey) === ''` a les denegacions existents. L'emissor WEB i el lector PAY la criden amb la mateixa clau i per tant rebutgen les claus compostes només per blancs amb `UC107_CONFIRMATION_KEY_REQUIRED / 400`.

La correcció **no elimina espais d'una clau vàlida ni en modifica els bytes d'entrada HKDF**, cosa que invalidaria les confirmacions V2 històriques emeses amb una clau que tingui altres caràcters i algun espai. No s'imposa una nova longitud mínima arbitrària sobre `WEB.params.keyEncriptar`. La distinció COURSE/TALLER, IV aleatori, tag, AAD, serialització del fragment i denegació dels tokens V1 AES-CBC queden intactes. Tampoc no s'exporta cap clau mestra al portal.

## Fitxers, procedència i comprovacions

| Arxiu | SHA Git verificat / acció |
| --- | --- |
| `web/inc/Uc107ConfirmationTokenV2.php` | `0d5a10e46a992c3f704a15b125be42806b70ce77` de main, adaptat al blob `f9afc141ca21cc07753d1721a58da12675d132f3` |
| `web/tests/uc107_v2_master_key_blank_no_db_test.php` | Nou, blob `5f6503b22c4ab783f8d2b1377d408e850affd8f8` |
| `.github/workflows/uc107-v2-masterkey-offline.yml` | Workflow de PHP 8.4, lint + aquest únic test, sense BD ni altres UCs |
| Dossier `UC-107/24` i evidència JSON | Registre de RED/GREEN, SHAs i límits |

**Executat localment amb PHP 8.4.24 real i `php -n` sobre els dos blobs idèntics a GitHub:**
- **RED esperat:** servei de main antic + regressió nova: exit 255, accepta secret en blanc.
- **GREEN:** servei corregit + regressió nova: **29/29 assertions PASS**, exit 0.
- **3/3 lints PHP PASS**. A més, s'ha executat sobre el mateix blob nou de servei el test canònic existent `web/tests/uc107_confirmation_token_v2_no_db_test.php` (blob `d34f0891e703cad13a5823eccb5f7841d9df7777`), amb **32/32 PASS**. Total de comprovacions natives offline acreditades: **61/61 PASS**, sense dades reals.
- Casos: CURS/TALLER i ID màxim amb clau vàlida, clau tota espais/tabuladors/CRLF/NUL, generació d'un token falsificat amb un secret previsible, clau massa llarga/buida, conservació dels bytes d'una clau no buida amb espais, i rebuig de scope creuat.
- El resultat acredita només el PHP V2 d'aquestes entrades sintètiques; no és un test de MySQL, de xarxa o d'entorn.

## Coordinació i condicions de no activació

Les PR obertes `#1088` (HMAC de **broker** Moodle/Secretaria), `#1095` (mutex) i `#1100` (preflight InnoDB) tenen propietaris, fitxers i riscos diferents. Aquest canvi controla **la clau mestra AEAD V2 WEB/PAY**, sense duplicar la correcció HMAC, ni modificar escriptors, rebuts o recuperació. No s'han fet merges, SQL, FTP, flags, canvis a dades, secrets, comunicacions ni operacions econòmiques.

**UC-107 global: codi principal integrat, aquest enduriment EN BRANCA / NO-GO operatiu.** Es mantenen diferides per decisió expressa de la responsable les `UC107-FIN-01..17` i les proves MySQL/collation/concurrència, Moodle/HTTP/TLS, SMTP, Redsys/AEAT i E2E, que no s'han executat.
