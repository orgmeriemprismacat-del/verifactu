# UC-128 · Revalidació després de la promoció del límit AEAT a main (20/10/2026)

> **TALL VIGENT AL MOMENT DE LA REVISIÓ:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, anterior `2e896a69ed75921cf65d157b1264f8590341eec5`; font propietària #945 HEAD `b015068327b19a1a1f7dab1ed946dbbddf67fcfc`, encara **OPEN/DRAFT**. **SUPERADA PARCIALMENT** la fotografia de #945 «correcció 120 només en branca» del dossier [05](05-reconciliacio-owner-945-main-2026-10-20.md): cinc PHP són ara exactament a main. No s'esborra la procedència de #945 ni s'atribueixen proves al merge/commit.

## Canvi extern verificat per GitHub

Entre `2e896a69` i `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`: **7 commits**, incloent documentació UC116 i el commit final [`0e2d556e`](https://github.com/orgmeriemprismacat-del/verifactu/commit/0e2d556e8c12c67d9f3e128f37069dbf1ea2de54) (`fix(UC-087): fiscal recipient AEAT/PDF parity and 120-char national PAY confirmation`).

| Contracte/fitxer | Blob a main nou | Coincidència amb #945 | Estat |
| --- | --- | --- | --- |
| `web/inc/CourseBillingConfirmation.php` | `b36e5a8e67f991aa7dec92895748f9e53cb7ce21` | **Exacta** | JA CONSOLIDAT |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | `31f6d2ce7978003b9a6e4850e804476eb39d844d` | **Exacta** | JA CONSOLIDAT |
| `web/pagina_confirmar_facturacio_automatic.php` | `bca17f93bb419ea92252dc09b9c80bbd35c57860` | **Exacta** | JA CONSOLIDAT |
| `web/pagina_confirmar_facturacio_grup.php` | `e585d47a71389c8eef70e2b154aff588b71dff57` | **Exacta** | JA CONSOLIDAT |
| `web/pagina_confirmar_facturacio_regal.php` | `f67143a4bc48f2f36da92d9681c939aaf65e107e` | **Exacta** | JA CONSOLIDAT |
| `web/tests/uc087_checkout_identity_test.php` | `5115172d9625477fa25cf7fcca61a51e6dbd799d` | Diferent: #945 `b3aca31fc0c04899176370f4a348a24e21145e9f` | Test de #945 encara no promogut literalment; contrastar noves proves alternatives |
| `web/tests/uc087_aeat_name_120_three_checkouts_static.cjs` | `25af6200e38d58bee56084268946d45734d2e207` | Nova prova a main | PRESENT, NO EXECUTADA en aquest lot |
| `web/tests/uc087_aeat_name_120_web_sif_no_db.php` | `0dcf6101e80998383c436ac4ee9c8c5073c063ca` | Nova prova a main | PRESENT, NO EXECUTADA en aquest lot |

A més, el commit `0e2d556e` modifica selectivament `sif/src/Aeat/FiscalSnapshotFactory.php`, `sif/src/Service/InvoicePayloadValidator.php`, el runner SIF `run-uc087-issuance-boundaries-no-db.php` i el workflow WEB/PAY. **Això NO equival a promocionar tota la #1179**; comparar els seus deltes abans de cap afirmació de completitud.

**Regla tècnica present a main:** `billing.name` per a receptor fiscal es limita a **120 punts de codi Unicode** a WEB i a la revalidació signada SIF. El pagador declarat conserva fins a **150**. Aquesta comprovació és sintàctica/contractual; no valida la identitat AEAT o l'existència de la direcció. IDOtro continua OFF; país ES inicial modificable, província ES no buida i geonormalització postal avançada AJORNADA segons DEC-UC128-MINIM.

## Impacte directe a les PR i al registre documental

- **#945**: cinc PHP de 120 Unicode **ja no són deltes funcionals pendents** contra aquest main; la seva condició DRAFT i els seus fitxers històrics/tests addicionals romanen separats. No copiar aquests PHP una segona vegada en #1182.
- **#1006 / #1099**: confirmació PACK, sessions per IDPAG, 409/422, retorn i manifest conserven propietari propi; no són integrats per l'entrada del 120. La #1006 ja té el seu guard de 120 només en branca si no ha estat promocionat explícitament.
- **#856**: multireceptor i N factures/1 CHARGE sense executor/validació fiscal confirmats. No obrir ni activar aquesta via per analogia.
- **#1182**: scripts de governança i documentació del UC128 són addicions independents; `main` ha avançat **7 commits després de la base inicial**. Els canvis de main nous són en rutes diferents dels fitxers de #1182 al contrast Git inicial. Es requereix reconciliar la base de la PR abans d'integrar-la, sense fer merge a main automàticament.

## Proves i límits

| Categoria | Resultat atribuïble a aquesta represa |
| --- | --- |
| SHA/paritat Git entre main i #945 | **PASS estàtic** dels cinc PHP, amb nou main fixat |
| Python de governança #1182 | **20/20 PASS**, executat localment amb blobs Git exactes + `py_compile` PASS, només decisions |
| PHP/Node UC087/UC128 nou HEAD de main | **NO EXECUTAT**, expressament ajornat |
| Host, MySQL8, sessió/CSP navegador, Redsys, AEAT/XSD, PDF/QR, SMTP, DEV/PRE/PROD | **NO EXECUTAT / AJORNAT** |
| GitHub Actions sense passos | **NO EXECUTAT** per a tests, no inferir PASS ni FAIL funcional |

**Estat del UC128:** desenvolupament del tram mínim CURS/GRUP/REGAL consolidat a main, sense certificar entorn. PACK, multireceptor, decisió fiscal internacional i verificacions segueixen pendents. No s'ha executat **cap merge, FTP, deploy, DDL, migració o activació de flags** en aquesta auditoria.
