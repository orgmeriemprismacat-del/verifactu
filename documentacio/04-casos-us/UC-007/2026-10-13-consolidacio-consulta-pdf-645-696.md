# Consulta de factures, sessió i evidència PDF — 13/10/2026

## Abast i procedència

DEC-PR-HYGIENE-2026-10-12-01, per «continua unint prs». Unió de #645 (`b20934ea8c7383fbf99fda603e14356587f110ce`) i #696 (`f32445b29fe78e9ed00c9f27840f0f6dab68f647`) sobre main `d443e8268fcee23809d5bec4768761853d3e3474`.

La consulta UC007 ha de conservar la família fiscal i mostrar l'estat documental; les proves PDF contrasten la disponibilitat/custòdia que aquesta consulta exposa. Es reuneixen en una sola candidata de lectura i evidència documental, sense declarar-los validats junts en MySQL ni activar l'eina de crash.

11 paths de font: **set blobs exactes, un bootstrap cobert per main i tres reconciliats**. Diff candidat 14 paths, incloent [manifest](2026-10-13-consolidacio-consulta-pdf-645-696-manifest.json), dossier, log i runner pur nou. Els dos heads font són pares Git del commit; branches i tot el treball original es preserven.

## Reconciliació sobre main

- `InvoiceReadRepository`: trasllat de tres vies només de `findResolvedRelations`, `findRectifications` i el nou recorregut privat d'ancestres; A→R1→R2 i múltiples originals, evitant repeticions i cicles. **Tots els altres cossos de mètode actuals de main es conserven**, inclosos `latestPdfStatus()` i `findReconciliationPayments()`. Queda corregit el bloqueig documentat de la #645 que hauria eliminat aquests mètodes si s'hagués copiat el repositori vell.
- `InvoiceQueryServiceTest`: merge de tres vies, preservant proves actuals i les regressions de família de #645. Suite MySQL no executada.
- `intranet/inc/comprovarSessio.php`: blob EXACTE de main, en lloc de l'add/add antic de #645. Manté refresh de rols actuals/credencials i afegeix al comportament històric sessió estricta, límit de serialització/profunditat, CURRENT_TIMESTAMP, propietat mysqli num_rows i comparació exacta del contenidor de credencials incloent IV. El format legacy continua sense autenticar IV per si mateix; no s'aprova un nou format ni es declara seguretat productiva.
- Prova de sessió de #645: fake adaptat a la propietat mysqli num_rows; aplica el bootstrap real de main sobre dependències sintètiques. No afegeix wiring d'endpoint UC007, no connecta MySQL ni reutilitza sessions reals.
- Material #696: **quatre blobs preservats EXACTES**, incloses les dues guies, el test integrat i l'eina de crash fora de `sif/public/`. Només lint dels PHP; no es publica, invoca ni s'executa l'eina.

Les afirmacions datades dels documents font (bootstrap no utilitzat, entorns o absència de mètodes) són antecedents; aquesta nota descriu el contrast actual. No s'esborren les fotografies ni es converteixen els tests escrits en PASS d'entorn.

## Verificació local

PHP 8.3.6; [log](../../05-proves-i-evidencies/2026-10-13-consulta-pdf-645-696-pure.log).

| Prova | Resultat |
|---|---|
| Bootstrap real sobre fixtures de credencials/rols/dependències | 16 PASS |
| Repositori real amb PDO fixtures: ancestres, cicles, diverses originals, família, estat PDF i cobraments | 8 PASS |
| Total | **24 PASS / 0 FAIL** |

Lint de vuit PHP (incloent dependència Usuari de main), `bash -n` del runner i absència de marcadors de merge PASS. 18 blobs font/main/base i la dependència amb bytes Git exactes. Conservació dels altres mètodes de main contrastada per cossos complets, no únicament per nom.

Els casos PDO comproven el recorregut i el comportament del lector, no la sintaxi/col·lació/plans MySQL. Les proves de sessió executen el bootstrap sobre connexions simulades; no acrediten sessió de navegador, rols desplegats, cipher renovat o HMAC de l'API.

## Pendents conservats

#715 OPEN manté els deltes històrics de #219; no se'n declara absorció ni tancament d'UC007. FULL/MINIMAL, paginació/volum/OFFSET, arbre fiscal i consistència mentre s'emet una rectificativa, wiring de sessió/ACL/CSRF i HTTP/navegador/hosting pendents.

**La #696 continua BLOQUEJADA a nivell operatiu dins d'aquesta candidata.** Encara cal release/config/BD DEV completa; després TEST independent i `sif_test_pdf_crash` exclusiva, migrada i buida, token privat/permisos/custòdia i absència de workers/AEAT consumint aquella BD. No usar DEV, `sif_test` compartida, PRE/PROD ni emetre factures per forçar una evidència. No desplegar l'endpoint per aquesta unió. QR del PDF final i durabilitat del disc continuen gates separats; exit(92) no prova tall de corrent.

DOCUMENTAT/IMPLEMENTAT a candidata DRAFT. PROVAT: lectura/sessió local, no crash PDF. VERIFICAT: integritat i preservació de main. DESPLEGAT: no. No nova regla fiscal/funcional, DDL, flags, correus, pagaments, emissió fiscal, FTP o AEAT. Fonts es tanquen només després de verificar candidata i heads/branches, sense eliminar el bloqueig d'entorn ni donar GO.
