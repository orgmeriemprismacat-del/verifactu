# UC-117 — Previsualització de promocions personals amb ACUM=1 (17/10/2026)

**Estat:** implementat i provat localment **en branca independent basada en main**, no fusionat, no activat ni desplegat. Abast exclusiu: previsualització de `promocions` des del WEB existent. **No és una implementació d'acumulació al checkout** ni autoritza cap consum/factura.

## Procedència i criteri vigent

- Base Git revisada: `main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd`. `AGENTS.md` i registre de decisions consultats. La regla comercial expressament fixada per la responsable distingeix `promocions.ACUM=1` (aplicar sobre descomptes anteriors) de `ACUM=0` (base original).
- #1052 (`integration/uc020d-main-forwardport-20261017`) ja admet `ACUM=1` quan hi ha un **únic codi i cap descompte anterior** mitjançant `CourseRegistrationPromotionGuard::singleCodeAccumulation()`. L'acumulació real amb un descompte anterior continua sota #1052/#978 i requereix snapshot conjunt, lock i càlcul fiscal; aquesta branca **no la duplica**.
- `main:web/inc/PersonalPromotionPreview.php@4920c1e78f6022916cca0e6afdea6553ae3a1a31` descartava tot `ACUM=1`, causant incoherència de la previsualització respecte al guard single-code aprovat.

## Canvi funcional

`PersonalPromotionPreview::render()` valida el valor estricte de `ACUM` i permet només `0` o `1`. Manté les denegacions per `USED`, identitat del titular, curs/hores/edició, `VALID_NOW` calculat pel servidor SQL i import/mode no vàlids. El contracte de resposta del frontend continua tenint **exactament 11 camps**, amb DNI en blanc al camp 3, i el camp 10 retorna `ACUM` de la fila, no un zero fingit. No exposa identificadors, ni permet al navegador modificar el valor que decideix MySQL.

L'elegibilitat del preview **no significa** que es permeti acumular descomptes al checkout; #1052/#978 han de revalidar la fila i el preu sota lock, dins la transacció d'alta, amb el snapshot fiscal immutable. No es modifica `promocions.USED` ni `descomptes`, no s'envia cap correu i no s'emet cap factura.

## Codi i proves

| Ruta | Blob Git verificat | Estat |
| --- | --- | --- |
| `web/inc/PersonalPromotionPreview.php` | `9716be157fc9d48aef69172344ab796a247d53e0` | Modificat sobre main |
| `web/tests/uc117_personal_promotion_preview_test.php` | `7eabbb394fde1e8817e8b66ba6dc54e832bc1fb8` | Prova existent ampliada |

**Executat sobre els fitxers exactes**, PHP CLI 8.4.24 amb `php -n`: **31/31 PASS**, `php -n -l` **2/2 PASS**, `git hash-object` **2/2 idèntics** als blobs remots. Cobreix `ACUM=1` amb percentatge, descompte fix i preu final, `ACUM` corrupte/negatiu, privadesa de DNI, camps de sortida, curs/titular i validació de vigència de BD.

**No executat:** MySQL, HTTP real, navegador, API WEB completa, pagaments, SMTP, factura/PDF/QR/AEAT, migració i E2E. Aquest test no avalua acumulació real amb un primer descompte; aquest escenari continua **NO-GO** al front propietari fins a codi complet i proves.

**Estats separats:** preview single-code IMPLEMENTAT EN BRANCA / PROVAT OFFLINE / NO INTEGRAT / NO DESPLEGAT. La UC-117 global continua incompleta per la resta de polítiques i integracions. Sense merge, DDL, FTP, flags ni dades.

## Ampliació: endpoint PHP real amb connector sintètic

A més del helper, la suite `web/tests/uc117_personal_preview_endpoint_simulated_test.php` (blob `ad24971530b3597f5590254541741ab766567e13`) executa el **fitxer real** `web/ajax/obtenirDadesPromo.php` (blob main `38688a5f45cf5749a903896f2632a24bad4c7697`) en subprocessos PHP `-n` aïllats, amb la classe `ConnexioBBDDSTMT` substituïda per una implementació en memòria. Això verifica el contracte d'entrada POST, la vinculació SQL preparada, el `VALID_NOW` retornat per la consulta, i els valors i codis HTTP de la sortida; **no és una prova amb servidor HTTP o MySQL real**.

Execució efectiva PHP 8.4.24: **13/13 endpoint PASS**, `php -n -l` PASS, hash de test i endpoint copiats idèntics a GitHub. Escenaris inclouen `ACUM=1` per percentatge/import/preu final, ús ja consumit, ACUM invàlid, titular diferent, petició GET invàlida, camps absents, zero o dues files i decisió de vigència denegada. **Total increment: 31 proves pures + 13 endpoint = 44/44 PASS offline**, sense fets fiscals ni escriptures a BD. La CI versionada executa les dues suites i el control UTC quan hi hagi runner.

[Resultats i SHAs exactes](../../05-proves-i-evidencies/UC-117/2026-10-17-preview-personal-acum1-offline.json). La PR continua DRAFT; #1052/#978 continuen responsables de la combinació real i del snapshot immutable.
