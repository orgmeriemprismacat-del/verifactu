# UC-090 — Acta d'integració main verificada, 28/10/2026

## Resultat canònic

- **PR:** [#1295](https://github.com/orgmeriemprismacat-del/verifactu/pull/1295), **merged=true** retornat per GitHub després de passar de DRAFT a READY.
- **Commit merge:** `114f744b19020754465f27495a38a13b940c0ad1`.
- **Parent 1:** `ab65afea8a6fbf55f2415f5cb43deccd30980f7a` (main anterior).
- **Parent 2:** `544ac314d3beb69a3205c792d737745afefb4d53` (candidat complet PR1295).
- **Arbre Git:** `dec93fd4b7575a0063a8ab2a7b1690253712807e`.
- **Postmerge:** lectura de `main` retorna el mateix commit `114f744...`, comparació `main` vs commit idèntica (`ahead=0, behind=0`).
- **Estat de codi:** **DESENVOLUPAMENT COMPLET A MAIN de la UC090 documentada**. Cap deploy, flag, DDL, corrent econòmic, correu o AEAT.

## Arxius clau preservats a main

| Font | Blob SHA verificat |
|---|---|
| `sif/src/Service/LateDiscountFamilyExactFundExitWriter.php` | `b2cf43603172a2d6905bef78cf3becfee0eed1cb` |
| `sif/tests/Unit/LateDiscountFamilyExactFundExitWriterFakePdoTest.php` | `1cbe178d1acba33c09991dd8aed8705521f874bc` |
| `sif/src/Service/LateDiscountFamilyPayerCapturedReplay.php` | `257c011c2232c6ac786874d90813e562a777a0bc` |
| `sif/tests/Unit/LateDiscountFamilyPayerCapturedReplayPureTest.php` | `0b7d50a1d2f508d9334dbefa36ee625f04b37f6c` |
| `documentacio/04-casos-us/UC-090/41-tancament-codi-uc090-2026-10-28.md` | `2183f32caf393248d91eb90ef2b3e36ab47a82dd` |

La verificació de GitHub després del merge ha rellegit aquests recursos **al SHA real de main**. El protocol de decisions i AGENTS obliga a separar IMPLEMENTAT, PROVAT, VERIFICAT i DESPLEGAT: aquesta acta prova la integració exacta dels blobs, no que s'hagin exercit fluxos reals.

## Codi desenvolupat i comprovat

[Descripció del recorregut i 168 PASS/0 FAIL](41-tancament-codi-uc090-2026-10-28.md) · [evidència amb SHA i ordres](../../05-proves-i-evidencies/UC-090/2026-10-28-tancament-codi-natiu.md).

Dos defectes econòmics i de recuperació corregits: captura de família ja liquidada sense tornar a calcular l'import disponible, i exclusivitat bidireccional de consum per `UUID_MOVEMENT` original (un únic `CONSUMES` amb consumer/ordre/import exactes). La prova monetària amb FakePDO comprova saldo/refund per dues F1 i rebutja duplicació de fons. El merge conté el codi original de main i els guards UC028/029 sense substituir-los amb FIFO UC090.

## QA posterior i límits

**#1403 conserva** la validació de migracions a `sif_dev`, MySQL8, concurrència real, Web → Redsys → callback → SIF, HMAC interhost, custòdia prova bancària Ed25519 amb font real, SMTP redirigit DEV, PDF/QR/AEAT i altres verificacions d'entorn. La CI remota no té PASS acreditat: els 53 checks del commit candidat constaven `failure` i dos jobs representatius van retornar `steps=[]` i 404 `BlobNotFound` en intentar llegir logs.

Els SQL són **preparats**, no executats; els flags DEV continuen OFF. Cap autorització d'utilitzar credencials de producció, tocar dades, emetre o moure diners, fer envíos ni desplegar. **PENDENT VALIDACIÓ FISCAL** dels casos que la requereixin.
