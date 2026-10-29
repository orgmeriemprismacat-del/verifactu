# Integració executable PAY/WEB DEV + Redsys · 17/10/2026

## Actualització d'integració posterior (17/10/2026)

**Main verificat:** `1e115132ff089525ada1e4854a912c2b682ccd57`. Aquesta secció **SUPERa PARCIALMENT** els punts anteriors que descriuen #976/#902 com a dependències de paquet sense consolidació de GRUP/SMTP. El registre inferior preserva la seqüència històrica fins a `048400d0`.

| PR | Estat en aquest tall | Merge SHA | Abast |
|---|---|---|---|
| [#902](https://github.com/orgmeriemprismacat-del/verifactu/pull/902) | MERGED | `89859625f94629c56d83649cf7c62358a962f22d` | Consumer privat PACK/REGAL, enviament real OFF |
| [#1041](https://github.com/orgmeriemprismacat-del/verifactu/pull/1041) | MERGED | `62939a416fcce1029a1275879a18b01fcc55bc5b` | Imports exactes GRUP, classificació de pagador abans/després del banc, CLI errors, rebut privat GROUP_RECEIPT_CONFIRMED sense PDFs individuals |
| [#1002](https://github.com/orgmeriemprismacat-del/verifactu/pull/1002) | MERGED | `907d07c1ca3dad0d71f5679bde8fe27ccdd70424` | SOURCE_ID vinculat al paid-before i consulta signada d'estat PAY→SIF, retorn GRUP read-only |
| [#1045](https://github.com/orgmeriemprismacat-del/verifactu/pull/1045) | MERGED | `8ce3e93b8b6cca89db204e952d8ac9e22f120f49` | Paquet GRUP PAY-only, 3 fonts SIF, JS/queries privats, validador de dependències i CI sense DB |
| [#1032](https://github.com/orgmeriemprismacat-del/verifactu/pull/1032) | MERGED | `1e115132ff089525ada1e4854a912c2b682ccd57` | Oracle de checkout GRUP actualitzat a web/ i sif/ canònics |

**Manifest verificat sobre el codi de #1045:** `sifFiles=891`, `webFiles=124`, `webRuntimeFiles=646`, `pay-web-dependencies=72`, sense duplicats. Comprovacions de fonts/fitxers de #1041 **15/15 PASS estructurals**, de #1045 **15/15 PASS estructurals**; cap recompte és prova de PHP o Node.

**Actions:** els workflows de #1041 i #1045 retornaven `completed/failure` però els jobs inspeccionats exposaven `steps=[]`, és a dir, **no hi ha prova de cap pas PHP/Node executat** i cap justificació per declarar CI verd o regressió de codi. Els runners PHP/Node nous estan publicats però la suite del checkout, el build `--require-complete`, MySQL real, dues sessions, HTTP, Redsys sandbox, correu/AEAT, PDF/QR i Comvive **no s'han executat en aquest lot**.

**Dependències que romanen:** #976 continua oberta/draft per altres deltes UC112/USOC i reconciliació transversal, no s'ha fusionat sencera. La configuració real de PAY-DEV/WEB-DEV, permisos de BD, migracions observades, FTPS, workers/cron, certificats i comprovacions E2E continuen pendents de la fase d'entorn. **No s'han fet FTP, SQL, flag, enviament SMTP ni operacions Redsys/AEAT. NO-GO d'activació.**

## Abast i procedència

- Repositori: `orgmeriemprismacat-del/verifactu`.
- Base consultada abans de les fusions: `main@2343285d5ddff364d92677d90936f37cc5280475`.
- Instrucció expressa de la responsable: integrar codi per preparar PAY-DEV / WEB-DEV i els circuits Redsys; **no** desplegar ni activar entorns amb aquesta operació.
- Fonts consultades: `AGENTS.md`, registre i protocol de decisions, `sif/config/ENVIRONMENTS.md`, manifests, codi de worker/repositori/classificador, guies, PRs i tests associats.
- Cap canvi de política fiscal, negoci, DDL, secrets, dades, flags o `original/`/`codi-drive/`.

## Fusions executades sobre `main`

| PR | SHA de merge | Funció integrada |
| --- | --- | --- |
| [#860](https://github.com/orgmeriemprismacat-del/verifactu/pull/860) | `8de7182483d30fae0b4a469e4826575542841a6d` | Guia sense conflictes, validació prèvia i SHA del fitxer al paquet, inspectors fail-closed, regressions de builder |
| [#994](https://github.com/orgmeriemprismacat-del/verifactu/pull/994) | `523c45830939b9b4db3fdb9f6c5e81ef2516e317` | Normalització `status` fiscal a `fiscal_status` abans de `markProcessed`, recuperació i tests worker |
| [#1014](https://github.com/orgmeriemprismacat-del/verifactu/pull/1014) | `cfa05b726a119d985cf6b7427815b17a344c9f91` | Classificador de tipus estricte i guard de persistència terminal |
| [#919](https://github.com/orgmeriemprismacat-del/verifactu/pull/919) | `e0e3a7e4cd5ee5ccf226183185b65e52c8a7b5ef` | Diagnòstics de cua read-only, flags d'incidència i errors sanejats |

## Manifest i contractes de release

- Commit `9fde882ace43bdfbc7a83c77332dfce2547d7760`: afegits **només** els cinc paths existents a `main` que faltaven al `sif/config/pay-domain-deployment.json`:
  - `src/Service/RedsysWorkerResultClassifier.php`
  - `src/Service/WebInvoiceRelationOutbox.php`
  - `src/Service/WebInvoiceRelationWriter.php`
  - `scripts/verify-redsys-callback-queue-health.php`
  - `scripts/inspect-redsys-callback-queue.php`
- Manifest: 857 → **862** entrades a `sifFiles`, sense eliminacions ni duplicats; resta de camps intactes. Blob final `02210f2c193f8c5b01c25821233b65c373288302`.
- Commit `048400d00343d84ed8cf465c5a427ef3a13da67f`: `.github/workflows/pay-domain-tests.yml` incorpora els tests de contracte sense BD `php sif/tests/run-uc003-release-manifest-contract.php` i `php sif/tests/run-uc052-release-manifest-contract.php`, i nous triggers dels fitxers implicats.

## Validació executada

Lectura directa de fonts del `main@048400d00343d84ed8cf465c5a427ef3a13da67f`, sense accedir al hosting:

- **11/11 comprovacions estàtiques PASS**: absència de marcadors de conflicte a la guia; preservació del retorn de CURS del builder actual; validació de bytes/sha de guia; fallada segura dels inspectors; normalització del worker; classificador i cua estrictes; manifest sense duplicats; **25/25 referències** dels contractes UC-003 i **2/2 referències** UC-052 declarades; dos comandos invocats pel workflow.
- **No s'han executat els dos tests PHP reals en un checkout complet**, ni un `build-pay-dev-overlay.cjs --require-complete` efectiu; aquests passos continuen pendents de prova executable. Les comprovacions JS de lectura no substitueixen el test PHP ni la construcció del paquet.
- **No executat:** suites MySQL/HTTP, Redsys sandbox, AEAT, SMTP, PDF/QR, navegador, doble worker, servidor Comvive, FTPS o proves E2E. Cap GO operatiu es dedueix de les fusions.

## Dependències concurrents no arrossegades

- [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), UC-016/GRUP, continua OPEN/DRAFT. HEAD contrastat `01780883c8c0e41a968675edb4185d384d48416d`: manifest de branca declara els tres PHP però no els dos scripts de diagnòstic; cal reconciliar-lo amb `main` abans de fusionar. S'ha notificat al front per comentari.
- [#902](https://github.com/orgmeriemprismacat-del/verifactu/pull/902), notificacions PACK/REGAL, continua OPEN/DRAFT. HEAD contrastat `7bd5c3344b1dd2eb8cb10776cbb77b44ed3b34e1`: manifest de branca omet els cinc paths nous de main; s'ha notificat al front.
- Cap fusió general d'aquestes dues PR, perquè arrossegarien fronteres d'altres UC encara pendents de consolidació.

## Gates següents i decisió

1. Sobre un checkout net del mateix SHA de `main`, executar:
   `php sif/tests/run-uc003-release-manifest-contract.php`;
   `php sif/tests/run-uc052-release-manifest-contract.php`;
   `node web/tests/pay_domain_release_safety_test.cjs`.
2. Generar un paquet nou amb `node sif/scripts/build-pay-dev-overlay.cjs <sortida-aïllada> --require-complete`. Comprovar inspectors, omissions, SHA i tots els components requerits. No reutilitzar un paquet d'un commit anterior.
3. Revisar integració coordinada de #976/#902 i els seus services/manifest/CI abans d'intentar els circuits GRUP/PACK.
4. Només després, i amb intervenció operativa de la responsable, executar preflights de PAY-DEV i WEB-DEV, comprovar BD, certificat, secrets, workers, Redsys sandbox, documents i recuperació d'errors.

**Resultat:** integració de codi i contracte del paquet **avançada en `main`**. Lliurable «entorns preparats per executar els circuits» **PARCIAL / NO-GO** fins a paquet complet validat i evidència de hosting.
