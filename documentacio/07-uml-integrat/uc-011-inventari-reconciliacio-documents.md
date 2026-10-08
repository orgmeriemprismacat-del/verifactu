# UC-011 · Inventari, reconciliació i verificació documental

**Data:** 08/10/2026  
**Branca:** `audit/uc-011-close-gaps-2026-10-08`

## Objectiu

Comprovació **read-only** del lot històric que compara la font real `web.factures` amb les factures històriques del SIF i, quan existeix storage privat, verifica els bytes contra el SHA-256 registrat.

## Font llegada contrastada

El codi real de la intranet utilitza `id`, `factura_relacionada`, `any`, `ordre`, `num`, `data`, `data_pagament`, `generada`, `rao`, `cif`, adreça, conceptes, `import`, entitat, forma de pagament, curs, hores, observacions i `E_FACT`.

## Implementació

`HistoricalInvoiceInventoryService`:

1. llegeix `factures` sense escriure;
2. resol SIF per `HISTORIC_WEB_FACTURES + legacy_id`;
3. compara identitat (`NUM_VISIBLE`, sèrie, any, seqüència, data), receptor (NIF, nom/raó, adreça, CP i població), economia (total i data de pagament), govern (`HISTORICAL/NO_VERIFACTU`) i relacions (`factura_relacionada`, `E_FACT`, `EMESA_ABANS_COBRAMENT` i claim canònic del `legacy_id`);
4. classifica `NOT_IMPORTED`, `IMPORTED_MATCH`, `IMPORTED_MISMATCH`, `AMBIGUOUS_SIF_MATCH` o `INVALID_LEGACY_INVOICE`;
5. agrega per **any/sèrie**:
   - recompte;
   - primer/últim número;
   - import llegat total;
   - coincidències, omissions i incidències;
6. comprova `factura_documents`;
7. amb `SIF_DOCUMENT_ROOT`, reutilitza `PrivateDocumentStore::readVerified()`.

## Minimització de dades

L'informe no exposa el NIF/CIF en clar. Utilitza un fingerprint SHA-256 per identificar si els dos costats coincideixen o divergeixen.

Tampoc retorna el path físic del document: conserva `path_hash`, hash declarat, tipus, estat, mida i verificació.

## Script

`sif/scripts/inventory-historical-invoices.php`:

- només CLI;
- connexió SIF + `ConnectionFactory::makeLegacy()`;
- filtre opcional `--legacy-id=<id>`;
- read-only;
- no importa ni actualitza;
- `production_authorized=false`.

## Criteri de reconciliació

El servei separa ara tres nivells:

- `operationally_reconciled`: no hi ha omissions, ambigüitats ni divergències dels camps contrastables i els documents registrats no fallen verificació;
- `materially_reconciled`: totes les dimensions materials disposen d'evidència suficient i coincideixen;
- `fully_reconciled`: només és `true` quan els dos anteriors són `true`.

Per factura es publiquen dimensions:

- `identity`;
- `recipient`;
- `economic`;
- `relations`;
- `governance`;
- `documents`;
- `fiscal`;
- `source_material`.

La font `web.factures` **no exposa fiscalitat completa** (bases/IVA/règim/exempcions/recàrrecs) i conserva altres camps que no es poden reconciliar de forma determinista només amb la taula (`concepte1/2`, entitat, forma de pagament, curs, hores i observacions). Per això l'inventari no declara `fully_reconciled=true` només perquè coincideixen número/data/NIF/total.

Per tancar aquesta capa existeix `HistoricalInvoiceMaterialEvidenceVerifier`: una evidència privada i aprovada pot convertir `fiscal` i `source_material` a `MATCH` **només** si està vinculada al `legacy_id`, UUID, número, `legacy_material_hash`, `sif_material_hash` actual i al SHA-256 d'un PDF/XML original que `PrivateDocumentStore` acaba de verificar.

Els valors sensibles de receptor continuen sense aparèixer en clar: les divergències de nom, NIF i adreça es representen mitjançant fingerprints SHA-256.

Una factura sense metadata documental no es declara automàticament errònia operativament, però la dimensió documental queda `NOT_PROVABLE` i no acredita reconciliació material completa. Una evidència material antiga també s'invalida automàticament si canvien fiscalitat, línies o relacions perquè deixa de coincidir el `sif_material_hash`.

## Límit

Aquest bloc **verifica** bytes ja presents a storage privat. La incorporació física ja existeix mitjançant `HistoricalInvoiceDocumentCustodyService` i `custody-historical-invoice-document.php`; resta executar-la a `sif_pre` amb originals controlats, conservar-ne l'evidència i aprovar l'activació productiva.


## Evidència material

Vegeu [UC-011 · Evidència material i tancament de reconciliació](uc-011-evidencia-material-reconciliacio.md).
