# UC-069/26 — Revalidació de tancament de PR font i proves de #1125

**Tall:** 17/10/2026. **Branca:** `integration/uc069-unified-on-main-20261017`. **HEAD de codi i workflow validat:** `b19433d7122a5e20d27f43aacf724b1b554859ba`. **Revisió sense tancar PR ni fusionar cap branca.**

## 1. Comparació exacta amb PR font

Les llistes de fitxers de les PR i els arbres Git de cadascun dels seus HEAD s'han comparat amb el successor a nivell de blob SHA. Un blob diferent no és automàticament regressió: s'han contrastat els hunks importants.

| PR font | Exactes / total | Divergents | Omissions | Classificació de tancament administratiu |
| --- | ---: | ---: | ---: | --- |
| #944 | 75/98 | 19 | 4 | **TANCABLE SENSE MERGE**, substitut funcional segur en #1125; veure excepcions històriques |
| #1067 | 89/100 | 7 | 4 | **TANCABLE SENSE MERGE**, els quatre workflows especialitzats són substituïts pel workflow unificat amb runner `--quick` i `--all` |
| #1073 | 57/63 | 6 | 0 | **TANCABLE SENSE MERGE**, V1/V2 i perfil/consentiment de #1125 són més estrictes |
| #1083 | 19/20 | 1 | 0 | **TANCABLE SENSE MERGE**, la diferència és el runner recompost amb tests #1067 + #1083 |
| #1108 | 2/2 | 0 | 0 | **TANCABLE SENSE MERGE**: auditories i evidències byte-idèntiques |
| #1069 | 6/14 | 6 | 2 | **TANCABLE SENSE MERGE**: UI adaptada a hard-503 i workflow/prova de flag condicionat històrics, ara obsolets |
| #1070 | 5/6 | 0 | 1 | **TANCABLE SENSE MERGE**: guard central + tests/fixture exactes; workflow especialitzat substituït |
| #1072 | 5/9 | 3 | 1 | **TANCABLE SENSE MERGE**: validador SIF V2, HTTP hard-503 i unit tests més estrictes; workflow substituït |

**El tancament administratiu no és merge, ni eliminació de branques, ni aprovació de release.** No executar-lo fins que la responsable ho demani i reconsultar els HEAD si alguna PR rep nous commits.

**Excepcions de #944 que no cal incorporar al runtime successor:**
- `.github/workflows/uc069-confirmation-pure.yml`: substituït pel workflow unificat; el nou runner executa els tests útils del workflow anterior.
- `intranet/tests/test-uc069-http-release-gate-no-db.php`: pressuposa que el flag pot obrir l'entrada; **SUPERADA PER** hard-503 incondicional i prova `test-uc069-hard-503-release-boundary-no-db.php`.
- `intranet/tests/test-uc087-operator-document-old-client-gate.php`: accepta país explícit en V1; **SUPERADA PER** la denegació V1 de tots quatre camps UC087 i els tests `test-uc069-recipient-v1-gate.php` i `run-uc069-v1-v2-declarations-no-db.php`.
- `sif/tests/diagnostics/uc069-web-recipient-contract.php`: diagnòstic manual que exigeix dos fitxers de candidates WEB/PAY/UC087 com a arguments. No és un test de release autònom. Queda conservat a la branca històrica #944 i referenciat com a dependència del front propietari #945, **no** es dona per executat ni validat.

**Hunks rellevants confirmats:** #944 validava V1 només quan hi havia `billing_document`; #1125 prohibeix tots quatre camps fiscals V2 en V1. #944/#1069 tenien gate HTTP condicionat a flag; #1125 exigeix hard-503 **abans** d'autoload/sessió/BD. #1067 tenia protecció Unicode en actor/rol perduda en #1073; #1125 la recupera literalment al blob `fccfa294df1a73667da7873f5b6bebe1958afe4a` amb proves. `InvoiceService` central amb guard i E1 explícit es conserva de #1083.

## 2. Validació feta i separació de tècniques

**PHP 8.4.24 CLI — dues classes reals byte-exactes del successor en un entorn aïllat, amb dobles de les seves dependències:**

- `sif/src/Service/InvoiceBeforePaymentFiscalConsentGate.php` SHA Git object `34931684362d06c39f271065af90eb626f49f66d`, verificat amb `git hash-object`, `php -l` PASS, **20/20 PASS**: no-writer en DEV/PRE/PROD, excepció sintètica TEST CLI, no HTTP, callback invocat un sol cop, verificació posterior simulada, error del callback i de l'auditoria no silenciat.
- `sif/src/Service/InvoiceBeforePaymentFiscalConfirmation.php` SHA `fccfa294df1a73667da7873f5b6bebe1958afe4a`, verificat, `php -l` PASS, **38/38 PASS**: actor/rol Unicode invisible i UTF-8 invàlid, dades mínimes fiscals ES/FR, província/procedència, validació XML, fingerprint i idempotència. Una primera asserció de test exigia rebutjar un salt de línia final, però el codi normalitza amb `trim()`; corregida la **prova** per usar un salt interior i 38/38 PASS, sense alterar el runtime.

**Límit dels 58 PASS:** executen els dos fitxers de producció exactes amb dobles de `SifException`, lector/mapejador fiscal, validador d'idempotència i repositori; **NO** són 58 assertions de la suite integrada ni validació SQL/AEAT/HTTP. Els harnesses locals no estan versionats al repositori, i aquests PASS no es poden fer passar per una CI verda.

**Revisió estàtica sobre GitHub del successor:** **26/26 PASS**, incloent 7 hard-503, contracte JSON V2, V1 anti-downgrade, consentiment literal i hash, actor Unicode, perfil/auditoria, E1 explícit, guard emissor i nou workflow. Runner unificat: **59 comprovacions**, amb **58/58 rutes de fitxer existents** i una comprovació intrínseca `php -r`, cap etiqueta duplicada.

**Correcció real publicada en #1125:** commit `b19433d7122a5e20d27f43aacf724b1b554859ba`; el workflow ja invoca `bash sif/scripts/run-uc069-offline.sh --quick` i `--all` sobre PHP 8.2/8.4, i cobreix tres regressions abans omitides (preparació/reacceptació, V1 amb província sola, navegador P06 i polling documental). **NO EXECUTADES** ni `--quick` ni `--all` sobre checkout complet de #1125 perquè no hi ha clon privat muntat i els jobs Actions coneguts mostren `steps=[]`, sense prova PHP real. No confondre això amb PASS CI ni amb FAIL de la funcionalitat.

## 3. Bloqueig real de paquet PAY, propietari #976

Comparació exacta de 20 PHP runtime SIF modificats per #1125 contra `sif/config/pay-domain-deployment.json:sifFiles`: **14 declarats / 6 absents**. Tant el manifest de #1125 (`63ceaac7b7af98a474d58a39c9fb898f425a3ed4`) com el de #976 HEAD `828ee0d9aa75c7b1e8f2277bdcc3bc63751a721a` (manifest `f0b8b476ca640453ebb51fa764f85fff8e6018dd`) ometen:
```text
src/Repository/InvoiceBeforePaymentFiscalConfirmationRepository.php
src/Service/InvoiceBeforePaymentEvidenceSchemaPreflight.php
src/Service/InvoiceBeforePaymentFiscalConfirmation.php
src/Service/InvoiceBeforePaymentFiscalConsentGate.php
src/Service/InvoiceBeforePaymentProvinceInput.php
src/Service/InvoiceBeforePaymentRecipientInput.php
```
Dependència publicada al [fil propietari #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6240358684); **NO** tocar el manifest des d'aquesta PR, ni donar el release PAY per complet. La mancança del manifest no fa desaparéixer el codi de #1125, però sí bloqueja un paquet desplegable complet.

## 4. Qualificació final

- **Tancament administratiu de les vuit PR originals:** factible **sense merge**, si es manté #1125 com a successor i la traça dels quatre fitxers intencionadament no promocionats de #944. **No executat**.
- **Codi candidat en #1125:** reconciliat, sense obertura d'HTTP; revisió estructural PASS i execució focal PHP amb dobles PASS.
- **Validació completa abans de donar GO de merge o release:** `bash sif/scripts/run-uc069-offline.sh --quick` + `--all` sobre el checkout del HEAD actual, proves MySQL 8 de dues sessions/locks/replay, HMAC/CSRF/sessió HTTP real, AEAT, PDF/QR, Redsys, SMTP i manifest del paquet. Pendents fiscalitat estrangera/IDOtro de #942/#945 i multireceptor de #856. La normalització postal avançada UC128 segueix **AJORNADA EXPRESSAMENT**.
- **Integració a main:** **NO EXECUTADA**. No s'ha fet DDL, FTP, activació de flag ni desplegament. Estat UC-069: **CANDIDATA CONSOLIDADA / VALIDACIÓ PARCIAL / NO-GO D'ACTIVACIÓ**.

