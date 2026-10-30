# UC-011 — Unicitat d'assignacions i procedència global dels lots econòmics

**Data:** 30/10/2026. **Propietari:** PR [#870](https://github.com/orgmeriemprismacat-del/verifactu/pull/870), branca `fix/uc011-audit-payload-boundaries-20261014`. **Dependència estructural:** PR [#1410](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410), no modificada. **Tipus:** enduriment tècnic de la reconstrucció econòmica *només lectura*, sense cap decisió fiscal nova ni importació a cap base de dades.

## 1. Duplicats globals d'assignació que es podien camuflar

El processador `sif/scripts/rebuild-uc011-student-economic-history.php` comprovava `payment_allocation.ID` abans de normalitzar-lo: en un CSV, els valors `1` i `0001` es convertien en dues claus de text distintes malgrat representar la mateixa clau primària numèrica. En un únic alumne, el reconstructor podia detectar duplicats; entre alumnes, el preflight global era l'única frontera fiable.

**Correcció implementada:** reutilitzar `HistoricalStudentHistorySourcePreflight::canonicalId()` per a cada `allocations.ID` abans de la comprovació d'unicitat, encara abans d'obrir el directori privat de sortida. Un ID únic amb zeros inicials és admissible i conserva l'atribució; dos IDs equivalents provoquen `DUPLICATE_SIF_ALLOCATION` i interrompen tot el procés. No s'intenta reconciliar-los automàticament, ni s'imputa un cobrament.

**Regressions afegides al runner integral:** `zero-prefix-single-sif-allocation-id-preserves-attribution` i `duplicate-sif-allocation-ids-with-zero-prefix-abort-globally`; el segon usa dos imports de 40,00 que sumen exactament els 80,00 del pagament, per provar que la conservació numèrica per si sola no és un detector de duplicats.

## 2. Frontera global de procedència per al directori de sortida

Abans d'aquest canvi, `HistoricalStudentPrivateBatchPairPublisher` protegeix un fitxer `batch-NNNNNN` individual amb `flock`, SHA i un intent immutable. Però dos processos amb lots **de número diferent** podien publicar al mateix directori dades provinents de snapshots diferents, sense que hi hagués col·lisió de nom.

**Correcció implementada:** cada directori privat queda lligat a un únic `source_fingerprint_sha256` per mitjà del fitxer immutable `.uc011-source-binding.json` amb permisos `0600`. La creació utilitza el publicador atòmic existent (`link` exclusiu): si dos primers escriptors competeixen, només coincideixen si publiquen el mateix hash; una procedència diferent causa `IMMUTABLE_BATCH_CONFLICT`.

El fingerprint del runner incorpora, en forma no reversible:

- els SHA-256 dels exports CSV i els dos SHA de snapshot GESTIO/SIF del manifest;
- el contracte `UC011-STUDENT-HISTORY-V1`;
- **la mida efectiva de lot** (`--batch-size`) per impedir barrejar distribucions d'alumnes diferents;
- un tag `HMAC-SHA256` derivat de `UC011_HISTORY_HMAC_KEY`, sense publicar-ne la clau.

Quan un directori antic encara no té binding, el publicador només pot adoptar-lo si els parells JSONL/manifest previs són **complets**, privats, estructuralment vàlids i tenen el mateix fingerprint. Un fitxer orfe d'un altre lot, un symlink, una font diferent o una lectura/enumeració fallida provoca un conflicte; cap lot antic no es reescriu. El procediment **no reassigna ni repara** estats econòmics.

## 3. Límit de compatibilitat i represa

**Atenció als lots generats abans d'aquest canvi:** el fingerprint antic no incorporava la mida de lot ni el tag HMAC. Per tant, encara que els CSV no hagin variat, un intent de represa en **el mateix directori anterior** pot acabar legítimament amb `IMMUTABLE_BATCH_CONFLICT`. Aquest bloqueig és deliberat; no s'ha d'editar cap manifest, JSONL, SHA ni binding per saltar-lo. Cal mantenir el directori antic intacte per a auditoria i utilitzar **un directori privat nou** per reconstruir tots els lots des del primer, amb fonts congelades i aprovades, després de les proves corresponents.

El binding acredita consistència tècnica dels inputs declarats per lots; **no acredita** que els CSV provinguin d'un snapshot transaccional simultani de les dues BD, la custòdia dels PDF originals, l'existència de diners al banc ni una autorització d'importació fiscal. El directori ha de romandre fora de Git, del DocumentRoot i d'accessos compartits.

## 4. Fitxers i proves

| Peça propietària | Canvi |
| --- | --- |
| `sif/scripts/rebuild-uc011-student-economic-history.php` | Normalització global ID d'assignació; fingerprint lligat a batch-size i clau HMAC |
| `sif/src/Service/HistoricalStudentPrivateBatchPairPublisher.php` | Binding global exclusiu del directori, verificació de lots antics i error segur |
| `sif/tests/run-uc011-student-economic-batch-no-db.php` | 5 escenaris nous: 2 IDs; HMAC alternatiu, batch-size alternatiu, manifest alternatiu en finestres disjuntes |
| `sif/tests/run-uc011-private-batch-pair-no-db.php` | 4 escenaris nous: continuació amb mateix fingerprint, rebuig de font diferent, adopció legacy coherent i rebuig de legacy divergent |

**Estat de prova d'aquest increment:** canvis publicats a GitHub, contrast estàtic dels fitxers i del nombre de casos. Els runners modificats tenen **34** i **37** casos definits respectivament, però **NO s'han executat sobre aquests nous blobs**, i el simple recompte de casos no és una evidència de PASS. Les proves 29/29 i 33/33 acreditades al [dossier 28](28-execucio-integral-reconstruccio-economica-2026-10-30.md) corresponen als SHA **anteriors** i no s'extrapolen als canvis actuals. `php -l` del nou HEAD, execució PHP dels dos runners i comprovació de concurrència al hosting també pendents.

**Propers controls, sense aplicar dades reals:** executar els dos runners exactes en un checkout coherent de #870, exigir 34/34 i 37/37, reproduir dos processos paral·lels sobre lots diferents i comprovar la represa amb un directori antic sintètic; registrar SHA dels fitxers executats. Després, proves MySQL8 en entorn descartable i conciliació material fiscal **separada**.

## 5. NO-GO d'importació, dades i desplegament

- #1410 conserva exclusivament el DDL, l'ordre de migració, els claims i el ledger; aquesta PR no els altera.
- Continuen pendents les 293 rectificatives R sense prova fiscal individual, 495 factures sense vincle SIF, 49 atribucions econòmiques no unívoques, cinc dates discrepants, custòdia de documents originals, integració selectiva amb main i E2E MySQL8.
- **DOCUMENTAT/IMPLEMENTAT EN BRANCA:** sí. **PROVAT EN EL NOU HEAD:** pendent. **VERIFICAT AL HOSTING / DESPLEGAT / FUSIONAT:** no. **GO per a migració fiscal real:** no.
- Cap `INSERT`, `UPDATE`, DDL, factura fiscal, `CHARGE`, `REFUND`, AEAT, FTP, producció, PRE/DEV o `merge` s'ha efectuat en aquest increment.
