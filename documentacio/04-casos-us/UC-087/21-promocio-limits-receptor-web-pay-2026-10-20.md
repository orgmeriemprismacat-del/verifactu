# UC-087/21 — Promoció selectiva del límit AEAT de receptor als tres checkouts (20/10/2026)

> **ADDENDA POSTERIOR / SUPERADA PARCIALMENT LA FOTOGRAFIA DE BRANCA:** #1179 s'ha fusionat a `main` el 20/10/2026, merge `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Tot el text següent descriu el moment **anterior al merge** i es preserva per procedència, no és estat actual de deploy/proves. Veure [UC-087/22](22-reconciliacio-main-post1179-2026-10-20.md): PACK #1006 i multireceptor #856 encara no integrats; tests de PHP/Node/entorn ajornats.

**Codi implementat només a PR #1179. No és una nova decisió fiscal, ni prova d'entorn, ni activació.**

## Procedència i base

- Repositori: orgmeriemprismacat-del/verifactu; main verificat 2e896a69ed75921cf65d157b1264f8590341eec5.
- Procedència dels cinc deltes d'una sola línia: PR propietària #945, HEAD b015068327b19a1a1f7dab1ed946dbbddf67fcfc. No s'ha promocionat la resta de la PR, que conté altres UC i estat DRAFT.
- DEC-UC087-DADES-FACTURACIO-2026-10-16-01 (ACORDADA PARCIALMENT), DEC-UC128-MINIM i DEC-PAY-BILLING-CONFIRM. El NIF espanyol i el domicili estranger es conserven independents; IDOtro continua OFF.
- El mapper AEAT integrat a main, sif/src/Aeat/FiscalMapper.php@bbed967d1d79c8f3505d347ff76003a1c5c2c558, limita NombreRazon fiscal a 120 caràcters Unicode també a F2. No aplicar aquest límit al pagador declarat (150, camp separat).

## Deltes exactes promocionats des de #945 cap a #1179

| Path | Modificació | Blob a #1179, idèntic a #945 |
| --- | --- | --- |
| web/inc/CourseBillingConfirmation.php | Regla name [2,150] → [2,120] | b36e5a8e67f991aa7dec92895748f9e53cb7ce21 |
| sif/src/Service/CourseBillingConfirmationPolicy.php | Regla signada name [2,150] → [2,120] | 31f6d2ce7978003b9a6e4850e804476eb39d844d |
| web/pagina_confirmar_facturacio_automatic.php | Input billing_name maxlength 150 → 120 | bca17f93bb419ea92252dc09b9c80bbd35c57860 |
| web/pagina_confirmar_facturacio_grup.php | Input billing_name 120; payer_name 150 intacte | e585d47a71389c8eef70e2b154aff588b71dff57 |
| web/pagina_confirmar_facturacio_regal.php | Input billing_name 120; altres límits intactes | f67143a4bc48f2f36da92d9681c939aaf65e107e |

Les cinc versions resultants són byte-idèntiques a les de #945, no reconstruccions noves. El validador WEB i la política SIF compten caràcters Unicode; el maxlength HTML és preventiu, i les comprovacions servidor continuen sent autoritatives.

## Coordinació de PACK

La #1006 (branca propietària, DRAFT) també ha estat alineada amb les dues classes de confirmació a 120, amb els mateixos blobs que #1179 i #945. PACK segueix tenint el seu confirmador de sessió/nonce per IDPAG, la pantalla tipada i el guard signat SIF propi; no s'ha copiat ni duplicat la lògica fiscal central de #1179. La futura integració ha de preservar el marge entre receptor fiscal i pagador declarat.

## Comprovació i estat NO-GO

- **Verificat només per inspecció de blobs i condicions de font:** 10/10 PASS de la promoció de 120. Runner de contracte estàtic preparat: web/tests/uc087_aeat_name_120_three_checkouts_static.cjs@25af6200e38d58bee56084268946d45734d2e207 (6 casos), **NO EXECUTAT**.
- **Regressió PHP pura nova, sense BD:** web/tests/uc087_aeat_name_120_web_sif_no_db.php: 8 comprovacions per WEB/SIF reals en ASCII/Unicode, amb 120 acceptat, 121 rebutjat, error WEB editable i pagador de 150 independent. **NO EXECUTAT**.
- **Workflow existent ampliat:** .github/workflows/uc087-uc128-webpay-capture-no-db.yml@fe7259bfe6ed23b293d4e00761372ebef5476749 inclou lint del nou test PHP i execució de les dues regressions, tan bon punt els runners GitHub Actions tornin a executar passos.
- Les 77 assercions noves de sif/tests/run-uc087-issuance-boundaries-no-db.php continuen sense execució PHP acreditada.
- GitHub Actions als HEAD anteriors mostra múltiples workflows amb conclusion=failure però jobs amb steps=[]; els logs no són accessibles. No es pot classificar com a PASS ni afirmar causa d'infraestructura confirmada. Cal revisar l'execució real dels runners abans de declarar-los provats.
- #1179 i #1006 no eren fusionades al moment de preparar aquest dossier; les decisions fiscals per IDOtro, tipus 07 i multireceptor continuen pendents. Ni DDL, ni FTP, ni Redsys/AEAT real, ni flags ni desplegament en aquest tall.

**Separar IMPLEMENTAT EN BRANCA de PROVAT, VERIFICAT i DESPLEGAT.**
