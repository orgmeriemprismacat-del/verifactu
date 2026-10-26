# UC-016 · Precisió fiscal al staging comercial GRUP · 19/10/2026

> Lot executable de la PR propietària [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976); la #1099 ha de reusar **el mateix blob**, no una classe competidora. **DRAFT, NO-GO**, cap merge ni desplegament.

## Regla vigent

Segons DEC-SIF-2026-10-12 i DEC-INT-PACK-GRUP-2026-10-12-01, el preu, brut, descompte, net i la comparació de reús d'una operació comercial han de preservar la precisió d'entrada **en cèntims enters**, sense ocultar decimals de més o notació científica amb `number_format((float))`. No s'ha de recalcular el descompte comercial des del percentatge; el staging consumeix les línies/snapshots ja calculats.

La classe canònica `sif/src/Service/GroupInvoiceCommercialStager.php@e35702677880436af0f7cb648fc9c1f6c12be381` encara tenia `money()`, `positiveMoney()` i `moneyEquals()` basats en floats. La correcció propietària `@f8440706b6c3944415c03e5acde8f242fd9190d9` utilitza `DecimalAmount::cents()` i `DecimalAmount::format()`, només amb `string|int`: valors subcèntim, tipus no canònics, exponent i números massa llargs es rebutgen o no coincideixen, sense convertir-los en imports legalment equivalents per arrodoniment. Imports zero només vàlids quan la regla admet no-positius; `positiveMoney()` continua rebutjant zero.

## Fonts, dependències i recuperació

- Origen i destí: la mateixa classe canònica dins `sif/src/Service/`. `original/` i `codi-drive/` no es modifiquen ni en són dependències ocultes. `DecimalAmount.php` i `SifException.php` ja existeixen a main.
- Preserva `stageAndEnrich()`, `assertOperationMatches()`, `ensureResponsible()`, `ensureParticipantAndLine()`, els locks comercials, cobertura prèvia, `operation_line_invoice_link`, relacions i regles de receptor. No implementa facturació multireceptor ni toca el consumidor SMTP.
- En resposta a una entrada fiscal/comercial incoherent: denegar el staging (422 o REVIEW segons la frontera superior), sense CHARGE/factura addicional. Una entrada anòmala històrica exigeix conciliació explícita, no arrodoniment i reintent silenciós.

## Proves realment executades i pendents

- [Regressió PHP sense BD](../../../sif/tests/run-uc016-group-commercial-stager-money-no-db.php) — 37 casos versionats, amb mètodes privats reals via Reflection; pendent executar el runner exacte en un checkout complet.
- **PASS executat localment**: mètodes aïllats amb semàntica `DecimalAmount`, PHP 8.4.24 normal i `php -n`: **37/37** cada vegada; lint PASS. Aquesta execució no és la classe productiva completa.
- **NO EXECUTAT**: runner complet del repo, full PHP lint de tot SIF, transaccions MySQL 8, doble callback, Redsys, AEAT, PDF/QR, SMTP, DEV/TEST/PRE i builder `--require-complete`.
- [Evidència JSON](../../05-proves-i-evidencies/UC-016/2026-10-19-stager-exact-money-no-db.json), amb SHA de les fonts i separació entre comprovacions aïllades i proves d'entorn.

**Estat de la UC-016 global: PARCIAL / NO-GO.** La política de N factures legítimes, un CHARGE, ordenació d'inscripcions per ID i validació multireceptor no canvia amb aquest patch.

## Actualització: identificadors comercials literals i prova ampliada

El `GroupInvoiceCommercialStager::positiveInt()` també convertia identificadors a `int` després d'un `trim((string))`, sense comprovar que fossin la mateixa identitat. La correcció només accepta un enter PHP positiu o una representació ASCII decimal positiva sense zeros inicials, blancs ni overflow, i conserva intactes els valors d'ID ja legítims. Això protegeix `SOURCE_ID` d'inscripció, l'any i la materialització de cobertures abans d'un reús fiscal.

**SUPERADA PARCIALMENT** la xifra anterior de 37 casos: el runner versionat s'amplia amb 4 identificadors vàlids i 14 denegats, per un total de **55 casos previstos**. S'han executat **55/55 PASS** en una reproducció aïllada dels mètodes amb PHP 8.4.24 normal i `php -n`, lint PASS. Continua sense executar-se el runner complet contra la classe real del repositori ni MySQL/Redsys/E2E. Font final `@da5a30513d842d2350706a592f1bfaa8a815f63b`, runner final `@5aec75398748451d9f7679c44cbfa07d71697cfd`.
