# UC-011 — Validació privada del paquet de 293 rectificatives R i cinc dates

**Data de revisió:** 30/10/2026. **Font:** paquet privat de revisió d'exports congelats del **28/10/2026**. No és un tall LIVE de `sif_dev`, ni una remissió fiscal, ni una decisió sobre rectificatives. **Propietari:** PR #870. Estructura/DDL/ledger: #1410, sense canvis.

## 1. Auditoria efectiva dels bytes, no sols del resum

S'ha llegit en local el ZIP privat de revisió de la UC-011 (conservat fora de Git/DocumentRoot), sense descomprimir-lo al filesystem de l'aplicació ni publicar IDs, números de factura, noms o NIF. Hash del ZIP revisat: `22c40e1ed12ff8418677ab138343397d0f4dac8069fd9c0f4e77533ad90f1aa5`.

S'ha verificat la correspondència exacta entre l'índex JSON del paquet i el **SHA-256 real del CSV de R**: `51f1e4eff24cce9d10c19545df27722abbac5f96c080e52c501d543902538438`. Les dues empremtes que l'índex declara per als **dumps originals de GESTIO/SIF** són referències: **no s'han pogut revalidar contra els dumps origen** en aquesta execució.

### Recompte estructural revisat

| Tipus de revisió R | Files |
|---|---:|
| Original única candidata, encara pendent de prova fiscal | **275** |
| Diverses originals candidates, sense mode/motiu acreditat | **17** |
| Identitat d'emissor pendent | **1** |
| **Total** | **293** |

Les 17 R amb diverses candidates es distribueixen en **16 amb dues** i **1 amb tres**. Comptant totes les files hi ha **311 referències candidates d'original** (276×1, 16×2, 1×3). D'aquestes, **310 tenen UUID SIF amb sintaxi vàlida i 1 no en té**; aquesta última pertany a una R del grup **MULTIPLE_ORIGINAL_CANDIDATES**, no a la fila d'emissor desconegut. Aquest fet és una **incidència de referència tècnica**, no prova fiscal d'original o de relació.

**293/293** mantenen `import_authorized=FALSE`, i `mode` i `reason` buits. Les possibles originals són *candidats*, no vincles aprovats. No es dedueix cap rectificació A/D, substitució, diferències, import, devolució o cobrança.

El segon CSV conté **cinc discrepàncies de `DATA_PAGAMENT`**, totes amb l'acció `REVIEW_ONLY_NO_UPDATE`; el camp SIF de la mostra és `NULL` i una data d'origen és zero. Aquest informe no recomana UPDATE de factures fiscalment registrades, ni atribueix cap CHARGE o saldo.

## 2. Eina reproduïble, sense crear un segon classificador fiscal

Nova eina **només d'integritat de font**: `scripts/migration/verify_uc011_r_review_zip.py`. Consumeix un ZIP privat amb quatre membres estrictament identificats, reutilitza el `private_csv_source` existent del generador de revisió, limita les mides, rebutja arxius inesperats i capçaleres noves (p. ex. NIF), comprova estructura CSV, recompte, UUID, digest del CSV de R i tots els camps de no-autorització. No retorna cap ID o número visible en pantalla, ni escriu arxius, ni connecta a MySQL o AEAT.

L'eina **no assigna mode o motiu**, no crea relacions de rectificativa i no substitueix `HistoricalRectificationEvidence`, `HistoricalRectificationCandidateIndex`, els serveis d'importació o `MigrationRunner`. Un paquet malformat o que pretengui passar a `ready_for_import=true` és rebutjat. La presència d'originals candidates sense UUID només es conserva en estat de revisió, sense donar-hi cap valor fiscal positiu.

**Proves executades amb Python real i codi amb Git blob verificat:** **19/19 unit tests sintètics PASS** (files duplicades, import autoritzat, mode/motiu inventats, digest manipulat, original sense UUID amb revisió, capçalera amb NIF, ZIP amb fitxer desconegut, data modificable, etc.). Execució també sobre els bytes de l'arxiu privat real: informe agregat coherent amb els 293 R i cinc dates. El camí CLI complet amb guard privat importat no s'ha exercitat en el checkout complet en aquesta passada; la lògica pura sí.

[Registre JSON sanititzat, SHA i límits](../../05-proves-i-evidencies/UC-011/2026-10-30-paquet-privat-293-r-5-dates-audit-sanititzat.json). **No s'hi publica el ZIP ni els CSV privats.**

## 3. Què resta per resoldre

1. Revisió **individual** de les 293 R amb l'original material, emissor, motiu i modalitat fiscal; resoldre amb prova la R de referència SIF incompleta i la d'emissor pendent.
2. Verificar els cinc expedients de dates amb fonts autoritatives, sense UPDATE cec ni transformació de `DATA_PAGAMENT` en un cobrament.
3. Repetir conciliació contra snapshots actuals coherentment congelats i verificar documents originals per bytes SHA-256 en custòdia privada.
4. Integrar la classe `HistoricalInvoiceLegacyCoveragePreflight` més estricta de #870 amb el `MigrationRunner`/guard canònic de #1410 i fer MySQL8/E2E.

**ESTAT:** auditat offline/review-only i implementada validació de paquet. **NO-GO** importació fiscal, MySQL real, renumeració, CHARGE, rectificativa, DDL/ledger, custòdia original, AEAT, merge, FTP i desplegament. L'execució de 19 proves no supera aquests requisits.

## Enduriment addicional del mateix paquet (30/10)

S'han afegit comprovacions d'**unicitat d'UUID SIF i de numeració original dins de cada R**, a més de la unicitat dels IDs legacy candidates; el paquet congelat conté **0 duplicats** d'UUID o de numeració dins d'una mateixa R. La validació de data ja no es limita a una expressió regular: comprova un **dia calendàric real** amb Python, permetent placeholders legacy marcats explícitament com a indicadors i mai com a prova de pagament. Cap data del paquet actual no vulnera la comprovació.

Les quatre regressions sintètiques noves (dos duplicats de referència i dos dies inexistents) s'han executat amb la suite completa: **19/19 PASS, 0 FAIL**. Blobs exactes executats i versionats: validador `0ccfdfe7ab1dadd4a61634768eb07d899586a760`, test `c82961860e0ec6d971dc746ebcbe13c957930247`, SHA256 del log `40b1f1b09345c5f996ed360c12abafa592209214c2177bc07443d9e53263453d`. S'ha rellegit el ZIP privat amb el nou validador: 293 R, cinc dates i una referència original sense UUID continuen **review-only**.
