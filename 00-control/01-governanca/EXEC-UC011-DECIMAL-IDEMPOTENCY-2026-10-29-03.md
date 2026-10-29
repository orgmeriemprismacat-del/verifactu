# EXEC-UC011-DECIMAL-IDEMPOTENCY-2026-10-29-03 · Precision i reintents històrics

**Data:** 29/10/2026. **Origen:** instrucció expressa de la responsable: reproduir el defecte `10.001/10.004`, corregir la precisió admissible i la idempotència de l'importador **canònic** UC-011; revisar relacions, dates, claims, documents i moviment econòmic amb #1410.

**Estat de decisió:** ACORDADA la correcció de seguretat del contracte SQL existent. No s'aprova cap tipus fiscal nou, eliminació de dades, migració productiva, renovació de números ni canvi de factura emesa.

## Defecte material i causa

En `main` i PR #870 (baseline `a633bfda3a4a72c07ca5fdc5903e44e5cda3e738`), `HistoricalInvoicePayloadBuilder::assertNumeric` només comprovava `is_numeric()`; `toCents` arrodonia `round((float)$value * 100)`. `HistoricalInvoiceMigrationRepository::decimalValue` formatejava `number_format((float)$value,2)`. Amb capçalera 10.00 i línia 10.001 o 10.004: tots dos valors són acceptats com a 1.000 cèntims i ambdós hashes materials inclouen `10.00`. Això permet una falsa igualtat idempotent i pot persistir un valor fiscal diferent del d'entrada.

## Contracte decidit

- Les quantitats, unitats, imports i totals emmagatzemats en `factura` i `factura_linia` són `DECIMAL(12,2)`: **màxim 10 dígits enters i dos decimals**.
- Les taxes `IVA_PCT`, `DESC_PCT` i `RECARREC_EQUIVALENCIA_PCT` són `DECIMAL(5,2)`: **màxim 3 enters i dos decimals**.
- Comprovar representabilitat **abans** de comparar totals, calcular idempotència o accedir a BD. Rebutjar amb 422 qualsevol tercer decimal, exponent i desbordament; no arrodonir, truncar ni substituir silenciosament. Les formes vàlides 10, 10.0, 10.00 conserven la normalització canònica `10.00`, i per tant la identitat material preexistent.
- `HistoricalInvoiceDecimal` és un auxiliar pur del constructor i repositori existents; **no** és una nova facturadora. El repositori valida també abans de la primera consulta SQL.
- Històric SIF: claims per esquema i backfill **#1410 + MigrationRunner**; no duplicar DDL ni manipular ledger. E_FACT i abans de cobrament separats. R només amb prova d'original i mode. MATCH SOURCE_ID→UUID abans de número, àlies D mantenen evidència. `data_pagament` és documental i no equival a CHARGE. `MIGRACIO` no acredita moviment bancari i no es declara deute exigible.

## Alternatives rebutjades

1. Continuar amb `round()/number_format()` i afegir decimals extra només al hash: el valor guardat podria continuar diferent de l'entrada.
2. Augmentar la precisió SIF a DECIMAL(12,3) com a solució implícita: canvi d'esquema/fiscalitat fora del contracte aprovat i del propietari #1410.
3. Convertir automàticament 10.004 a 10.00 i reutilitzar la factura: viola materialitat i idempotència.

## Evidències, límits i traçabilitat

Fonts: `AGENTS.md`; protocol `DEC-GOV-2026-10-11-01`; esquema del ZIP SIF 28/10/2026; `main@bb95be488c51ab96be01252af434f083fad696b6`; #870 previ `a633bfda...`; #1410 `a32f4ade...`; incidències #561/#737.

Implementació en #870: `sif/src/Service/HistoricalInvoiceDecimal.php`, `HistoricalInvoicePayloadBuilder.php`, `HistoricalInvoiceMigrationRepository.php`, `sif/tests/run-uc011-decimal-idempotency-no-db.php`, proves d'integració `HistoricalInvoiceMigrationServiceTest.php` i regressions unitàries `HistoricalInvoicePayloadBuilderTest.php`. També s'ha ajustat `HistoricalInvoiceTargetReconciliationIndex::sif_only_rows` perquè sigui per origen/UUID.

Evidència local: reproducció del baseline sobre els mètodes llegits del codi (dues entrades, un mateix hash decimal); **43/43** comprovacions amb PHP 8.4.24 sobre el blob **idèntic Git SHA** de `HistoricalInvoiceDecimal.php`; lint de la mateixa classe PASS. Sense `mbstring` ni `pdo_mysql` al contenidor local: no s'ha executat aquí el `build()` complet ni la suite MySQL del servei. Aquestes proves estan versionades per executar a l'entorn de qualificació. No s'ha manipulat cap BD real, PDF, cua AEAT, cadena fiscal, flags ni desplegament.

**Estat:** acord tècnic documentat en branca candidata; PROVAT només auxiliar exacte local, integració MySQL encara pendent; **PENDENT VALIDACIÓ FISCAL MATERIAL** i aprovació operativa de la UC-011 global. Cap merge autoritzat.
