# Integració executable PAY/WEB DEV + Redsys · 17/10/2026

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
