# UC-069/24 · Paritat fiscal NIF/CIF en la candidata apilada #1083

**Tall:** 17/10/2026. **Candidata apilada:** [#1083](https://github.com/orgmeriemprismacat-del/verifactu/pull/1083), branca `integration/uc069-unify-central-guards-20261017`, base fixada a #1073 (`cc8606d2754e7f7327b98d3bfd38cdda26475ff5`). És una PR DRAFT de consolidació dels guards centrals de #1067 amb la cadena fiscal de #1073, **no una PR contra main**. Cap merge/DDL/FTP/flag/deploy autoritzat.

> **AMPLIA el dossier de la candidata [UC-069/23](23-consolidacio-guards-centrals-i-proves-2026-10-17.md)** únicament amb regressions reals del receptor fiscal i la traçabilitat del registre de decisions. No substitueix cap servei de producció del successor ni implica política fiscal nova.

## 1. Codi consolidat i orígens verificats

La integració de codi més avançada d'UC069 manté:
- **#1073:** client HMAC V2, receptor SIF, confirmació d'operador, auditoria transaccional i replay, UI INTRANET amb sis 503 incondicionals i una barrera SIF 503.
- **#1083:** sobre aquest nucli, els guards centrals de #1067, E1 explícit (mai inferit), `InvoiceService` directe fail-closed i preflight de l'esquema fiscal.
- **#944:** classe canònica `InvoiceBeforePaymentRecipientInput.php@e0b099062de927610ecf9712731f6d4d2661aa0c` (la mateixa versió que #1073/#1083), província, consentiment i procedència; cap substitució de codi d'altres propietaris.
- **#942/#1063 i #945:** nucli tècnic fiscal internacional pur ja a main via #1063, confirmadors PAY i mappers no integrats del tot; no substituir les decisions pendents per normalitzacions implícites.

**Defecte revalidat a la candidata alternativa #1067:** tenia el fallback antic del receptor `2bed651071642983cbf3b33d5d26fd29eb814a6e` sense guard de forma de NIF històric quan manca la dependència UC087. S'ha corregit a **#1067** recuperant byte a byte l'owner #944. En contrastar #1073/#1083, **el codi e0b ja hi era**. Per tant en aquesta PR #1083 **no s'ha duplicat cap PHP de producció**: només es promou la cobertura que faltava i es connecta al runner existent.

## 2. Proves incorporades al runner offline més recent

Fitxers reproduïts de l'owner #944 i ara versionats en #1083:
- `sif/tests/run-uc087-owner-fallback-no-db.php` blob `0ec09a4f1b759ceafd7c8e1273558f91a41db713`.
- `sif/tests/run-uc087-missing-legacy-cif-no-db.php` blob `bafc09e6bcdb976615ce1ca6b4e2f2ef00f1644c`.
- `intranet/tests/test-uc087-entity-cif-selector-static.php` blob `fa8b4c5f00043218eacd45b7a3cd0f2fd93f15bb`.

`sif/scripts/run-uc069-offline.sh` està ampliat additivament, sense retirar les proves V1/V2, HMAC, consentiment, Unicode, E1, preflight o replay. `--quick` inclou lint del receptor/repository i el contracte del selector; `--all` incorpora el runner NIF de **28 casos amb `php -n`** i el lector d'entitats de **8 casos amb `php`**, perquè les classes `PDO/PDOStatement` no estan disponibles al runtime sense extensions. Això és una correcció real del cablejat, no una habilitació de BD/entorn.

## 3. Evidència executada i controls negatius

S'han materialitzat en un arbre temporal aïllat les classes i els tests originals, s'ha verificat `git hash-object` dels sis fitxers rellevants i s'ha executat PHP 8.4.24:
- **28/28 PASS** amb `InvoiceBeforePaymentRecipientInput` i `SifException` reals. La classe UC087 opcional no es carrega deliberadament, per demostrar que el fallback ES/NIF rebutja forma invàlida, document nou, estranger sense classificador i procedència inconsistent.
- **8/8 PASS** amb `InvoiceBeforePaymentBillingPartyRepository` real, `autoload.php` real i dobles PDO. No s'ha obert cap connexió MySQL.
- **6/6 lint PHP PASS** dels dos runners, dues classes, autoload i excepció, byte-identificats amb Git.
- **Control negatiu:** la classe original de #1067 amb blob `2bed651...` dona `exit 255` al primer NIF històric curt; la nova classe e0b supera tota la suite.
- **6/6 comprovacions estructurals PASS** sobre el selector real #1083 (`1d84ea01d017b5a8e6dad45bf8e2bb67b3349f56`): denegació 503 anterior a BD, ACL, ID/nom de l'entitat, missatge de CIF pendent, absència d'escriptures a `entitats` i referència al NIF de la fila. **No** s'ha executat el runner PHP del selector sobre tota la pàgina local.
- Els runners nous estan a #1083; la **suite offline completa de #1083 no s'ha executat en un checkout**. La CI GitHub amb `steps=null` tampoc acredita PHP PASS/FAIL. Les 36 proves són només les dues suites exactes indicades i no equivalen a HTTP, XML, AEAT, factura ni cobrament E2E.

[**Evidència de fonts, proves i SHA**](../../05-proves-i-evidencies/UC-069/2026-10-17-stacked-fiscal-identity-36-pass.json).

## 4. Registre de decisions reconciliat i divergència de codi

DEC-UC069-CONFIRM i les decisions UC087/UC088 són a **main** per #1065. El nucli pur AEAT d'identificació és a **main** per #1063; la precisió monetària UC004 hi és per #871. A 17/10 main ha incorporat la nota de la UC112 #1077; el registre propietari de **#944** estava temporalment antiquat, sense cap línia exclusiva, i s'ha substituït només per la versió íntegra actual de main. **SHA main i #944: `3bec19bac4effc3b2b12569475ad79b7a05c624a`** en el tall verificat. Les candidates #1073/#1083 no modifiquen aquest registre ni creen acords fiscals nous.

El fet que #1083 sigui `mergeable` en un moment donat o que les rutes modificades de #1067 no solapin els commits nous de main **no acredita compatibilitat funcional global**. Aquestes integracions són drafts sobre bases fixes i exigeixen noves comparacions/selectives abans d'una fusió que només es farà amb autorització.

## 5. Pendent real per considerar completa UC-069

1. **Confirmadors WEB/PAY #945** i mappers/identificació AEAT #942: paritat de país/document fiscal, canvi de receptor/consentiment, règim tributari per al cas internacional i regles de CP no-ES. `IDOtro` continua **OFF**, tipus 07 i NIF censal sense resolució; la decisió postal avançada UC128 està ajornada.
2. **Multireceptor #856 (F-01):** els seus guards PACK/GRUP són reals però no hi ha contracte confirmat per inscripció emès per SIF, stager `BILLING_RECIPIENT`, executor atòmic de **N factures / 1 CHARGE**, rerelectura fiscal i cobertura completa de replay/refunds. No deduir receptors dels participants i no aprovar implícitament fiscalitat.
3. **Codi i entorn:** integrar selectivament els fronts quan s'autoritzi, preservar els set 503 fins al cutover i no inferir cobraments. Pendent comprovació de contracte HMAC/rol/nonce, sessió+CSRF, MySQL8/dues connexions/locks/replay, dades econòmiques, PDF/XML/XSD/AEAT, SMTP, PAY/WEB i DEV/PRE/PROD.

**Qualificació final d'aquest lot:** codi propi del fallback de #1067 **corregit**, regressions exactes **36 PASS** i traslladades a la candidata apilada #1083, registre de decisions #944 **reconciliat**, cap nova regla fiscal. **UC-069 global: IMPLEMENTACIÓ PARCIAL / NO-GO**, sense merge, FTP, DDL, activació o desplegament.


## Addenda del HEAD apilat i GitHub Actions

Revalidació de la candidata #1083 abans d'aquesta addenda: `917f27bf539614bb570cd08a27c26e3f837cfb50`, encara DRAFT i no fusionada. Els tests NIF/CIF, la classe propietària de fallback i el repository romanen literalment als blobs Git indicats a la secció anterior. Les comprovacions **estructurals addicionals 19/19 PASS** sobre vuit fonts completes del HEAD verifiquen el cablejat del runner, PDO només amb `php` a `--all`, llista inicial de barreres 503, E1 explícit i guard de l'emissor central. **Són assertions V8 de codi font**, no una execució dels 27+ tests del runner de release.

GitHub Actions: [run 39013841897](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39013841897) del workflow UC069 integrat, dos jobs PHP 8.2 i 8.4 en `completed/failure` amb `runner_id=null`, `steps=null`. **CI_BLOCKED/NO_EXECUTAT**; no és un FAIL de PHP i no desmenteix ni substitueix els **36/36 PASS executats localment** amb fonts exactes i PDO simulat. L'evidència estructurada de [proves i CI](../../05-proves-i-evidencies/UC-069/2026-10-17-stacked-fiscal-identity-36-pass.json) preserva els límits.

No s'ha fet merge, rebase, modificació d'un fitxer fiscal propietat de #942/#945/#856, DDL, activació, FTP ni desplegament. Continua **PENDENT VALIDACIÓ FISCAL** la classificació internacional i el circuit plural legítim de receptors.
