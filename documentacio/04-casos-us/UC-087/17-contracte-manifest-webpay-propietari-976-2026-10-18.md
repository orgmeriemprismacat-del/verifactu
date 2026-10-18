# UC-087 / UC-128 · Dependències WEB/PAY al manifest propietari #976 (18/10/2026)

> **ESTAT: DECLARACIONS DEL MANIFEST RESOLTES EN BRANCA #976; PAQUET ENCARA NO-GO.** Els fitxers executables WEB són a la candidata [#1160](https://github.com/orgmeriemprismacat-del/verifactu/pull/1160), **no a main ni a #976** en el tall verificat. La integració del codi i les proves d'entorn són estats diferents. No executar el generador de release sobre aquesta branca com si tingués la font WEB completa.

## Baselines, propietat i procedència

- **Main consultat:** `2d5d100555bb26e1e9e84a96ce5d5136bb31c919`.
- **Manifest propietari:** #976, `integration/uc016-grup-unificat-20261016`; manifest anterior `2baaa37e0c4ff285035df63fb8f01d74091ce966`, adaptat `cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7`.
- **Codi nou:** #1160 HEAD `13257ad78c199a03a7992125ccbf316bf0f29a2a`; manté les còpies WEB exactes del contracte SIF UC-087 #1063 i les confirmacions #945. No es promociona de nou aquí, per evitar una implementació competidora.
- **Decisió vigent:** [DEC-UC087-DADES-FACTURACIO-2026-10-16-01](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md), país de domicili ES per defecte, document classificat independent. **IDOtro OFF**, tipus 07/NIF censal/CP no-ES i elegibilitat internacional pendents de validació fiscal.

## Què s'ha corregit

El helper `web/inc/FiscalRecipientIdentification.php` de #1160 importa tres classes privades amb rutes relatives sota `web/inc/uc087/`. El manifest antic no els incloïa:

```text
inc/FiscalRecipientIdentification.php
inc/uc087/AeatRecipientCountryCatalog.php
inc/uc087/FiscalRecipientIdentificationBoundary.php
inc/uc087/SifException.php
```

Les quatre entrades s'han afegit **només a `webRuntimeFiles`** (de 673 a 676 després de retirar una redundància històrica), i a `sif/config/pay-web-dependencies.json` (72 → 76). **No** s'han afegit a `webFiles`: `sif/scripts/build-pay-dev-overlay.cjs` copia `webRuntimeFiles` tant a `pay-dev/htdocs/private/checkout-release/` com a `web-dev/htdocs/`. Declarar-les dues vegades faria que `copy()` rebutgés la destinació duplicada. **SUPERADA PER AQUESTA INSPECCIÓ** qualsevol proposta prèvia d'incorporar els mateixos paths a les dues llistes.

A més, el manifest principal tenia **ja en origen** `inc/PrismaPayUrls.php` a totes dues llistes. Se n'ha retirat únicament la còpia redundant de `webRuntimeFiles`; `webFiles` continua copiant exactament aquell fitxer a ambdós destins. No s'ha perdut cap font ni una destinació existent. L'inventari resultant conserva **963 SIF, 124 WEB i 676 WEB-runtime**, amb **800 fonts WEB úniques** i **zero col·lisions** entre les dues llistes.

## Seguretat i comprovacions

- `sif/tests/run-pay-main-manifest-parity-no-db.cjs` conserva la paritat estricta: només accepta retirar una declaració de `webRuntimeFiles` si el **mateix path** ja estava en `webFiles` tant a main com a la candidata i continua produint el destí. Qualsevol omissió de SIF o de WEB real continua sent error. El candidat rebutja noves entrades duplicades. Regressions sintètiques addicionals versionades.
- `sif/tests/run-uc087-webpay-manifest-contract-no-db.cjs`: **8/8 PASS sintètics executats** amb Node v22.16.0 sobre el fitxer amb Git blob `eb8590352ca7224da880b01dbbb84968880a758a` i `node --check` PASS. Comprova dependències absents, col·lisions, duplicitats, fonts fictícies i el gate estricte. No executa l'aplicació ni prova un servidor.
- **17/17 comprovacions estàtiques GitHub PASS** dels manifests, inventaris i cablejat CI. [Evidència datada](../../05-proves-i-evidencies/UC-087/2026-10-18-pay-manifest-976.json).
- Workflow propietari `.github/workflows/uc112-pay-main-release-parity.yml` ampliat per vigilar les declaracions i executar els tests purs. No s'atribueix cap PASS de GitHub Actions al HEAD nou; els workflows amb `steps=[]` tampoc no acrediten execució PHP.

## Condició de publicació i seqüència

**Fins que #1160 no s'integri, les quatre fonts declarades no existeixen a la branca #976 i el seu gate de fonts ha de fallar tancat.** No s'ha copiat codi WEB a aquesta branca per fer passar el manifest artificialment. Després de l'arribada real del codi de #1160, reconciliar #976 amb main i verificar:

```sh
node sif/tests/run-uc087-webpay-manifest-contract-no-db.cjs --self-test
node sif/tests/run-uc087-webpay-manifest-contract-no-db.cjs
node sif/tests/run-uc087-webpay-manifest-contract-no-db.cjs --require-sources
node sif/tests/run-pay-main-manifest-parity-no-db.cjs --self-test
node sif/tests/run-pay-main-manifest-parity-no-db.cjs
```

Les dues ordres `--require-sources` i la paritat real de checkout són **NO EXECUTADES** en aquest lot. El constructor complet de paquet també és **NO EXECUTAT**. Qualsevol build futur amb `--require-complete` necessita validació independent del paquet, PHP, rutes, secrets d'entorn, HTTP/TLS, MySQL, Redsys, PDF/QR, AEAT i SMTP. No s'ha fet merge, FTP, desplegament, DDL, dades reals ni activació de flags.

**Resultat:** defecte declaratiu d'UC-087/128 al manifest **corregit en PR #976**, sense generar un segon frontend i sense presentar un paquet incomplet com a publicable. Les dependències #1160 (WEB/PAY), #1006 (PACK) i les verificacions postpujada [#1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150) continuen diferenciades.
