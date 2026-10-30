# UC-011 — Conciliació integral dels dumps GESTIO/SIF del 28/10/2026

**Data d'auditoria:** 30/10/2026. **Branca responsable de l'importador i diagnòstics:** PR #870. **Estructura/claims/ledger:** PR #1410. **PR d'integració dels tres controls nous:** [#1432](https://github.com/orgmeriemprismacat-del/verifactu/pull/1432) (DRAFT, sense merge).

## Fonts materialment llegides

S'han materialitzat privadament els **bytes sencers** dels exports aportats al projecte:

- `sif_dev (5).zip`, amb SQL de phpMyAdmin de **28/10/2026 23:53:49**, MySQL declarat **8.0.40**. SHA-256 exacte del ZIP: `09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9`. L'SQL interior té aproximadament 1,24 GB sense comprimir.
- `gestio (2).sql`, phpMyAdmin de **28/10/2026 23:56:56**, MySQL declarat **8.0.40**. SHA-256: `291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f`. Mida del dump: aproximadament 169 MB.

**Limitació clau:** les dues exportacions estan separades tres minuts, **no són una transacció multi-BD atòmica**, i no proven l'estat vigent de cap servidor al 30/10. No s'han connectat bases de dades reals ni s'ha assumit que l'SQL del dump sigui SQL operatiu del servidor actual.

S'ha analitzat el contingut mitjançant un parser de les instruccions INSERT de phpMyAdmin, conservant **només columnes tècniques** en una base SQLite efímera privada: identificadors de factura/moviment, origen, estats fiscals, tipus, dates i imports necessaris. **No s'han exportat ni versionat** les files originals, noms, NIF, adreces, correus, números de factura o IDs de persones. La comparació emula SELECTs de MySQL sobre dades congelades; **no és una execució del MigrationRunner ni una validació PDO/MySQL8 real**.

## 1. Cobertura fiscal

| Control | Resultat |
| --- | ---: |
| `GESTIO.factures` | **64.472** |
| `SIF.factura` | **63.977** |
| GESTIO amb vincle exacte `fact_rels.SOURCE_ID` → UUID SIF | **63.977** |
| GESTIO sense vincle d'origen SIF | **495** |
| R GESTIO no vinculades | **293** |
| A GESTIO no vinculades — entitat SL | **121** |
| Altres A GESTIO no vinculades | **81** |
| Factures ja vinculades amb número visible diferent (àlies històrics) | **17** |
| Factures no vinculades que coincideixen **només pel número** | **1** |
| Diferències documentals `data_pagament` GESTIO vs SIF | **5** |

**Conclusió:** 495 no vol dir 495 factures a importar. Les **121 SL** continuen dins del circuit d'exclusió/revisió; les **81 A restants** necessiten classificació i proves materials; les **293 R** no tenen validació individual de mode/motiu fiscal. Les **17 àlies D/renumeracions d'arxiu** estan lligades a SIF per origen: **no tornar a importar-les**. El cas de numeració coincident però origen inexistent és **REVIEW_REQUIRED**, mai autorització per adjudicar-li el UUID existent.

**Tall de la darrera font importada (`id > 65011`) contrastat amb el dump:** de les 65 files noves respecte del tall, **64 són A no-SL i 1 és R**. Entre les 430 anteriors/equivalents al tall, hi ha 121 A-SL, **17 A no-SL** i 292 R. Així, les **81 A no-SL** pendents es descomponen en 64 recents i 17 antigues. Aquest tall és només una agrupació de revisió; **no aprova per ID ni data** cap emissió històrica.

De les cinc dates discrepants, **quatre** tenen una data històrica no nul·la davant de SIF `NULL` i **una** és el zero legacy davant `NULL`. Normalitzar el zero fa passar el recompte de diferències de cinc a quatre, però **no avala modificar cap factura ni inventar un pagament**.

## 2. Controls nous del preflight fiscal

| Grup de bloqueig executat sobre la projecció offline del dump | Valor |
| --- | ---: |
| `historical_line_source_mismatch_present` | **0** |
| `historical_r_without_lineage_present` | **0** |
| `historical_r_lineage_inconsistent_present` | **0** |
| Tokens d'origen històric no canònics en relacions/línies | **0 / 0** |
| Orígens duplicats, factures diana no històriques, orfes i claus ambigua detectats | **0** |

A SIF hi ha **143 R** ja importades i **145** vincles en `factura_rectificacio`: 141 R amb una original i **dues amb dues originals**. La comprovació preserva aquesta multiplicitat; no col·lapsa els vincles en una sola original.

El dump inclou **58 entrades** de `sif_schema_migration` i **no conté** la taula `historical_invoice_legacy_coverage` ni la seva migració al ledger. Els tres nous controls nets en aquest snapshot **no habiliten el backfill automàtic**: només el `MigrationRunner` de #1410, després de comprovació del seu contracte físic, lock, ordre, hash i postflight sobre el destí actual, pot autoritzar el pas estructural.

## 3. Cobertura econòmica interna

| Control | Resultat |
| --- | ---: |
| `payment_transaction` | **12.056** |
| `payment_allocation` | **12.056** |
| Moviments `CHARGE/CONFIRMED/MIGRACIO` | **12.056** |
| Diferències de suma exacta amb DECIMAL per UUID_PAYMENT | **0** |
| Pagaments/assignacions òrfens o moviments sense assignar | **0** |
| Assignacions de factura amb **una única** `INSCRIPCIO/ORIGIN` | **12.007** |
| Assignacions sense origen individual unívoc | **49** |

**La conciliació és interna al SIF, NO BANCÀRIA.** Les 49 assignacions no s'han repartit per IDPAG, grup, DNI o nombre d'alumnes; els camps legacy `PAGAMENT` i `DATA_PAG` no generen CHARGE ni deute autoritatiu.

## 4. Repetibilitat i fonts versionades

[Resultat JSON agregat amb SHA d'ambdós dumps](../../05-proves-i-evidencies/UC-011/2026-10-30-conciliacio-completa-dumps-28oct-readonly.json).

[Noves consultes MySQL exclusivament SELECT per a una comparació autoritzada posterior](../../../sif/database/diagnostics/2026_10_30_uc011_cross_db_identity_readonly.sql). Les consultes requereixen les dues bases accessibles amb permisos SELECT, sense especificar credencials ni fer DML. Els scripts locals d'anàlisi no es publiquen aquí juntament amb els dumps, i els SHA dels helpers efímers estan documentats a l'evidència. Per acreditar MySQL8 s'han de repetir les consultes en un **laboratori privat del mateix snapshot** o, posteriorment, sobre BD actuals amb autorizació i evidència signada.

## 5. Què impedeix tancar la migració REAL (NO-GO)

1. #1410 i #1432 són DRAFT: el conjunt estricte i el `MigrationRunner` de C22 **no s'han executat junts en MySQL8/hosting**. No utilitzar els PASS per separat de les dues PR com a certificat de la combinació.
2. L'importador #870 segueix DRAFT i difereix de `main` en fitxers compartits; cal integrar-lo selectivament i provar l'atomicitat, idempotència, rollback real i custòdia.
3. **293 R** exigeixen original i tipus, motiu, mode i emissor fiscal revisats individualment; **81 A no-SL** encara necessiten classificació, les **121 SL** preserven revisió/exclusió. La dada de revisió no és permís d'importació.
4. **49 atribucions** de cobrament no unívoques i origen bancari real sense comprovació externa; no crear assignacions inventades.
5. **Cinc dates** i documents PDF originals sense comprovació material; no UPDATE directe ni marcatge `ARCHIVED` per ruta/hash declarat.
6. Snapshot coherent i verificació del destí actual (schema, restriccions CHECK, permisos, DNS, PHP/FTP), còpia restaurable, resultats MySQL8 i aprovació expressa de cutover.

**DESENVOLUPAT/REVISAT OFFLINE:** sí, en els punts declarats. **IMPORTACIÓ FISCAL EXECUTADA / DESPLEGAMENT / GO PROD:** NO. Sense DDL, backfill, invoice writer, AEAT, emails, Redsys, TPV, SMTP, FTP, merge o mutació de les BD reals.
