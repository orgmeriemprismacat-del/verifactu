# UC-016 — Identitat literal de GRUP al callback i staging fiscal (19/10/2026)

**Repositori:** `orgmeriemprismacat-del/verifactu`. **Origen canònic revisat:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Candidat propietari:** [PR #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), seguida de promoció selectiva a [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099). Mai s'ha autoritzat el merge, l'activació de flags o cap canvi de BD.

## Defecte i regla

La classe `RedsysGroupInvoiceService` ja havia passat a cèntims exactes al callback, però encara convertia directament amb `(int)` l'`IDPAG` de `redsys_notifications` i l'`IDPAG` del snapshot congelat en el `stageCommercialPayload()`. Valors com `07`, `7.0`, `7e0`, booleans o números superiors a `PHP_INT_MAX` podien convertir-se a la identitat d'un altre grup. **No hi ha evidència que cap dada productiva hagi estat afectada.**

**Correcció en el mateix servei propietari:** `sif/src/Service/RedsysGroupInvoiceService.php@576eb6c23750bc32e7447b2508fe264aa2f7b84e`. S'admet un enter PHP positiu o una cadena decimal ASCII canònica que torna exactament al mateix enter, tant al callback com al snapshot fiscal. Un `IDPAG` malformat rebutja abans de preparar les relacions, el cobrament o una nova factura. La còpia candidata inclou **el guard d'assumpció escolar de main**, absent al blob històric inicial de #976, i conserva el valor `IMPORT` en DECIMAL canònic i `DecimalAmount`. No crea una segona màquina de settlement ni recupera el callback V1.

## Proves, límits i dependències

- `sif/tests/run-uc016-group-callback-exact-money-no-db.php@2c83e2c05c33157450c99be0c1b0902650f9bfb3` amplia el runner existent fins a **51 comprovacions previstes**: 12 monetàries, 8 d'identitat vàlida, 30 d'IDPAG invàlid i 1 comprovació estàtica del consumidor del snapshot. El test invoca els mètodes privats reals de la classe amb Reflection, sense BD/HTTP.
- **Executat localment amb PHP 8.4.24 i `php -n`: 38/38 PASS** de `positiveGroupIdpag()` i `idpag()` en reproducció aïllada, lint PASS. No és el runner de la classe real dins del checkout ni una prova de `stageCommercialPayload()` transaccional.
- Proves pendents: `php sif/tests/run-uc016-group-callback-exact-money-no-db.php` des d'un checkout complet; test del consumidor real MySQL 8 amb dues connexions; callback HMAC/Redsys, worker, duplicats, notificació, projecció WEB, PDF/QR, AEAT i DEV/TEST/PRE.
- Dependències no resoltes: fiscalitat multireceptor F-01, procedència històrica de brut/descompte i fraccionament comercial GRUP; en els casos no suportats es manté REVIEW/fail-closed.

**Regles vigents:** precisió DEC-SIF-2026-10-12 i cobertura DEC-INT-PACK-GRUP-2026-10-12-01; la regla de factura única obligatòria per `IDPAG` queda **SUPERADA PER** la de cobertura. **Estat del UC-016: PARCIAL / NO-GO.**
