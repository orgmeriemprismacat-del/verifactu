# UC-128 · Paritat de longitud Unicode, camps fiscals i pagador PAY–SIF–PACK

**Tall:** 17/10/2026 · `main@e61fb18b00840cf59219fb6d20077e73304e186c` · PR propietàries [#945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945) (UC-128) i [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) (confirmador PACK).

> **ESTAT: IMPLEMENTAT EN BRANQUES PROPIETÀRIES, NO INTEGRAT A MAIN.** Aquest dossier **SUPERA PARCIALMENT** el [dossier 18](18-preservacio-oferta-usoc-i-sessio-fiscal-2026-10-17.md) només quant a la completitud dels guards Unicode i al recompte de proves preparades. Es mantenen totes les decisions i proves històriques amb els seus SHA, les proteccions UC-019 i els bloquejos de fiscalitat internacional/multireceptor. No fa merge, rebase, DDL, activacions ni desplegaments.

## Defecte reproduït i regla de codi aprovada implícitament pels límits vigents

PHP `strlen()` compta bytes, no caràcters UTF-8. Amb un sol caràcter `À` retorna 2 i permetia superar incorrectament un mínim de 2 caràcters de nom del pagador/receptor; amb 100 `À` retorna 200 i rebutjava una província correcta de 100 caràcters tot i el `maxlength=100` dels formularis i els camps XML. **És una reparació de la representació de longitud existent, no un nou requisit fiscal**. La prova reproduïda amb PHP 8.4.24 i amb `php -n`: `strlen(str_repeat('À', 100))=200`, `preg_match_all('/./us', str_repeat('À', 100))=100`.

Els validadors UC-128 PAY i SIF compten ara punts de codi Unicode via `preg_match_all('/./us', $value)`, sense requerir `mbstring`. Deneguen UTF-8 malformat, un sol caràcter quan el mínim és 2, i més de 100/150 caràcters segons camp. **No relaxen la validació del document ni els camps obligatoris segons país**, ni normalitzen el codi postal amb heurístiques.

A més, `/[^\\p{Z}\\p{C}]/u` només comprova que *existeixi algun* caràcter visible, i no rebutja una cadena visible que contingui caràcters de control Unicode de format incrustats, com U+200B o U+202E. La política UC-069 d'operador ja denega aquests caràcters amb `/\\p{Cf}/u`, i comprova representabilitat XML 1.0. #945 aplica ara aquesta mateixa barrera als camps fiscals confirmats i als noms de pagador; els confirmadors CURS/GRUP/REGAL i la política signada SIF refusaran un nom amb un marcador bidi o XML invàlid **abans de nonce/snapshot**. El confirmador PACK #1006, propietari diferent, conserva els guards equivalents.

## Fitxers i procedència

| Fitxer, front | Blob SHA després de corregir | Estat |
| --- | --- | --- |
| `web/inc/CourseBillingConfirmation.php` #945 | `4330b159b797d5292bc13639ae246141f173ee4d` | ADAPTAT, camps fiscals i pagador; conserva l'oferta comercial UC-019 de main |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` #945 | `e648ec6c54c94e5810fbf4bb643f94fb985dd0b9` | ADAPTAT, mateixa política abans de congelar intenció |
| `web/inc/GroupBillingConfirmation.php` #945 | `a8ef424a38312ad9b48ac748877d7d8146bfc898` | ADAPTAT, pagador GRUP, CSRF existent |
| `web/inc/GiftBillingConfirmation.php` #945 | `ad8ad82f03660a01cf124851e2009d7688defe6d` | ADAPTAT, pagador REGAL, CSRF existent |
| `web/inc/PackBillingConfirmation.php` #1006 | `8ca6cceadc070dc4cc89c7279384dc7f156769e1` | ADAPTAT **només a la PR propietària**; sessions per IDPAG i correcció CSRF ja implementades a #1006 |
| `web/tests/uc128_billing_minimum_test.php` #945 | `3f57a0f8b6a0119dc3ef0b6eba00f305c714f96a` | Regressions PAY preparades |
| `sif/tests/run-uc128-fiscal-address-pure.php` #945 | `9940ec1785f9e8c58e6182a11005c18dc3affa52` | Regressions SIF preparades |
| `sif/tests/run-uc128-delegated-fiscal-address-pure.php` #945 | `7363e23a1cb3b6b1ef4f5de82b1b50269800b6e1` | Regressions GRUP/PACK/REGAL SIF preparades |
| `web/tests/uc128_pay_session_smoke_no_db.php` #945 | `79f236b4b0c06b98eaf60947121bc7ac61fc1415` | UC-019/128, pagador i sessió de CURS |
| `web/tests/uc128_form_recovery_test.py` #945 | `99a7899fe68f565968a555a49283e119ba0eb4a0` | Quatre pàgines PAY amb DOBLES només de lectors/BD |
| `web/tests/uc014_group_billing_confirmation_test.php` #945 | `bb061c02e482f388d43fd3d2d04f499adc6770f1` | Inici de confirmació GRUP |
| `web/tests/uc017_gift_billing_confirmation_test.php` #945 | `01148900c9e45ffa2588fdecb5849307f8fe5099` | Inici de confirmació REGAL |
| `web/tests/uc015_pack_parallel_checkouts_test.php` #1006 | `6b0cdfdbd6ecc890e6c96c7e998c13bd9d6cdc7b` | Inici/confirmació PACK per IDPAG |

No s'ha editat `original/` ni `codi-drive/`. El document de comparació i classificació original→canònic continua a [UC128 dossier 09](09-reauditoria-presencia-unicode-i-fonts-2026-10-17.md). Les versions de main i de #945 diferents **no** signifiquen que el codi antic hagi de restaurar-se. El codi d'operador es manté a #944/#1067, no s'ha duplicat a #945.

## Recorregut, recuperació i límits

1. WEB prepara les dades acadèmiques i la prova comercial. PAY reconstrueix l'operació; CURS inclou l'acceptació independent d'UC-019 (REQUEST_ID, descompte denegat i NET total). La sessió fiscal queda lligada al mateix context/identitat.
2. En PAY, abans de donar CSRF/nonce, els pagadors de CURS/GRUP/REGAL/PACK han de tenir nom i document textuals, de longitud Unicode real i sense Cf o caràcters XML il·legals; no es deriva el receptor de l'alumne ni de la targeta. PACK pertany a #1006. El CSRF es comprova abans de classificar una dada fiscal com a error editable.
3. La pantalla de receptor fiscal valida text segons límit de caràcters, obligacions mínimes i país; província ES requerida; un error corregible amb sessió/CSRF vàlids dona 422 i conserva dades escapades, **sense nonce ni acceptació tàcita de preu**. CSRF/abast/tipus malformat es rebutja (409). El SIF rep el mateix receptor/pagador signat i el revalida abans de generar la intenció.
4. La confirmació congelada, `DS_ORDER`, `BILLING_*` de factura i PDF no són mutables; reintents diferents reclamen conciliació/revisió. Registres fiscals, QR, AEAT i SMTP continuen a altres serveis i no s'han executat en aquest lot.
5. **NO-GO multireceptor/internacional:** #856 encara només protegeix el preflight i no té productor de consentiment individual ni executor N F1 / 1 CHARGE. IDOtro continua OFF; la regla precisa CP no-ES, tipus 07, classificació i elegibilitat no és aprovada. La normalització geogràfica avançada està **AJORNADA EXPRESSAMENT**.

## Proves — separar resultats executats i preparats

**PASS EXECUTAT EN PHP 8.4.24 aïllat:** `php -l /tmp/uc128_char_length_isolated.php` + runner `20/20 PASS` en PHP normal i `php -n`; `php -l /tmp/uc128_payer_unicode_contract.php` + runner `10/10 PASS` també en els dos modes. Reprodueixen els límits, el bypass històric de `strlen()`, longitud accentuada, invisibles interns i XML invàlid. **Aquests són contractes PCRE aïllats, no les classes GitHub carregades**.

**PASS ESTÀTIC:** tots els blobs de les cinc classes i regressions GitHub rellegits, guard Unicode de nom de pagador alineat amb el propietari PACK, SIF amb les mateixes regles que PAY per al receptor i el pagador. No es dedueix que tot el circuit sigui testat pel fet que una classe existeixi.

| Runner exacte del HEAD | Comprovacions previstes | Resultat d'aquest nou tall |
| --- | ---: | --- |
| `php web/tests/uc128_billing_minimum_test.php` | 53 | **NO EXECUTAT** |
| `php sif/tests/run-uc128-fiscal-address-pure.php` | 62 | **NO EXECUTAT** |
| `php sif/tests/run-uc128-delegated-fiscal-address-pure.php` | 177 | **NO EXECUTAT** |
| `php web/tests/uc128_pay_session_smoke_no_db.php` | 36 | **NO EXECUTAT** |
| `python3 web/tests/uc128_form_recovery_test.py` | 275 | **NO EXECUTAT** |
| `php web/tests/uc014_group_billing_confirmation_test.php` | 18 | **NO EXECUTAT** |
| `php web/tests/uc017_gift_billing_confirmation_test.php` | anteriors + 7 | **NO EXECUTAT** |
| `php web/tests/uc015_pack_parallel_checkouts_test.php` (#1006) | 47 | **NO EXECUTAT** |

Els `239/239 PASS` dels runners purs anteriors corresponen a un **SHA anterior** i no demostren el resultat del nou HEAD. No es donen per executats ni tests d'Actions sense passos, ni MySQL/HTTP/HMAC/CSRF d'entorn, Redsys, AEAT, PDF/QR/XML, SMTP, PRE o PROD. [Evidència JSON dels guards i proves](../../05-proves-i-evidencies/UC-128/2026-10-17-paritat-unicode-caracters-pagador.json).

**Estat final d'aquest delta:** codi i regressions publicats als propietaris #945/#1006; funcionalitat mínima UC128 millorada, però encara **NO INTEGRADA A MAIN / NO-GO GLOBAL** fins conciliació de PR i dependències, proves exactes i decisions fiscals pendents. Cap merge, rebase, desplegament, FTP, DDL o flag.
