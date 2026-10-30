# UC-011 — Simulació d'identitats 63.977 i paquet privat de resolucions

**Data:** 30/10/2026. **Fonts:** dumps de phpMyAdmin del 28/10/2026, revisats per SHA-256. **Owner read-model i auditoria:** PR #870; **esquema, DDL, claims, ledger i MigrationRunner:** PR #1410; **composició del preflight:** PR #1432. Cap merge o base de dades real modificada.

## 1. Simulació tècnica efectiva de la migració de claims

S'han comprovat els SHA complets dels dos dumps reals i els camps tècnics extrets privadament (els originals no s'adjunten a GitHub). El model de destí és **SQLite íntegrament en memòria**, amb les tres claus úniques i el CHECK canònic del claim; no és MySQL8 ni el MigrationRunner, i no valida els permisos o les transicions DDL del hosting.

S'ha fet una inserció real en aquesta memòria utilitzant la projecció canònica `INSERT INTO historical_invoice_legacy_coverage ... SELECT 'HISTORIC_WEB_FACTURES', fr.SOURCE_ID, fr.UUID_FACTURA, f.IDEMPOTENCY_KEY FROM fact_rels fr LEFT JOIN factura f ...`, amb la font derivada adjunta en mode només lectura.

| Resultat del laboratori de dades | Valor |
|---|---:|
| Relacions històriques vàlides al SIF origen | **63.977** |
| Claims creats **només en RAM** | **63.977** |
| Orígens sense claim després del simulacre | **0** |
| Claims divergents del UUID, clau idempotent o origen | **0** |
| Inserció repetida de totes les files | **Rebutjada per UNIQUE** |
| Claims després del replay rebutjat | **63.977** |
| Canvis de dades reals, ledger, AEAT o pagaments | **0** |

Els 13 controls d'origen relatius a IDs, tokens, relacions, col·lisions, línies, R i classificacions consultats sobre la còpia tècnica han retornat zero anomalies. Els dos controls de claims només són zero **després del backfill fictici en RAM**. Per tant **no equivalen** a un `readyForControlledImport=true` del SIF real, que encara no té la taula `historical_invoice_legacy_coverage` al dump. Tampoc acrediten un snapshot coherent entre GESTIO i SIF, fets a uns tres minuts de distància.

[Evidència sense dades personals, SHA i límits](../../05-proves-i-evidencies/UC-011/2026-10-30-simulacio-claims-identitat-sif-63977.json).

## 2. Paquet PRIVAT de revisió de pendents

S'ha construït una eina de treball local amb els identificadors tècnics i els camps estrictament necessaris, **sense noms, NIF, correus o adreces**, i un ZIP d'unes 25 KB. **Aquest ZIP NO és al repositori**, ha de romandre fora de DocumentRoot. SHA-256 de la versió classificada: `276371a6628308a5de6e53cba4256aa46a2990dec04e95bca1559c3fabde5fef`.

El contingut privat separa:
- **293 R** pendents de modalitat, motiu, original i document original; la fila amb una referència SIF absent continua pendent, mai assignació inventada.
- **121 A de tipus SL**: `A_SL_EXCLUDE_FROM_AUTOMATIC_IMPORT`; no confondre-les amb les candidates a importació.
- **81 A no-SL**, totes `A_NON_SL_MANUAL_FISCAL_REVIEW` (64 per sobre del tall històric 65011 i 17 anteriors); el tall no demostra importabilitat.
- **49 CHARGE CONFIRMED** ja presents al SIF però sense relació `INSCRIPCIO/ORIGIN`: no crear nous cobraments ni atribuir-los a persones per import o número.
- **17 àlies de numeració** ja vinculats per SOURCE_ID a SIF: no duplicar factura o reclamar nova identitat pel número visible divergent.
- **1 numeració coincident** sense enllaç d'origen: mai enllaçar únicament perquè el número és igual.
- **5 dates històriques** amb `REVIEW_ONLY_NO_UPDATE`: no inventar `DATA_PAGAMENT` ni alterar una factura existent.

El ZIP inclou CSV independents i resums amb SHA per poder marcar casos resolts amb proves materials. Tots els registres continuen marcats de revisió, **cap `import_authorized=true`**.

## 3. Què està impedit i què no s'ha de fer

**No executar encara** el SQL de #1410 sobre l'entorn real: es necessita la seva qualificació fresca C22 amb el preflight complet de #1432 i MySQL8 de destinació, comprovació de l'actualitat del dump i de l'estat de l'únic ledger. No fer SQL autònoms fora de `MigrationRunner`, ni inventar entries de `sif_schema_migration`. No fusionar #870 en bloc a `main` perquè conté fitxers divergents d'altres UCs.

**No importar cap de les 495 factures pendents sense resolució individual**: les 121 SL estan excloses, les 293 R exigeixen prova fiscal i les 81 A no-SL requereixen la seva pròpia classificació i custòdia de l'original. No construir pagaments a partir de `GESTIO.PAGAMENT`, ni marcar balances autoritaris des de l'històric.

### Acceptació pendent

1. Consolidar el preflight owner #870 al runner #1410 via candidata #1432, amb execució dels 21/23 tests actuals i laboratori **MySQL8** de la combinació.
2. Recalcular hashes i snapshots reals el dia d'aplicar la migració; comprovar diferències de fons/claims/dates i el destí.
3. Validar factures i R una a una amb evidències originals i custòdia SHA privada, i les 49 assignacions amb prova de cobrament i beneficiari.
4. Només després, operador autoritzat executa la migració canònica i postflights, amb registre de resultats i autorització fiscal.

**Estat:** simulació reproduïble de dades històriques = **PASS amb restriccions**; integració nova #1432 = **DRAFT**; MySQL8 real/hosting = **NO EXECUTAT**; fiscal = **NO-GO**.

### Precisió sobre els 49 CHARGE: factura cobrada ≠ inscripció identificada

S'ha reconsultat **individualment el grup complet de 49** al snapshot SIF/GESTIO, sense noms/NIF. **49/49 són `CHARGE CONFIRMED`, una assignació cadascun, `payment_transaction.IMPORT = payment_allocation.IMPORT_ASSIGNAT`**, associats a una factura històrica de **sèrie A, tipus F1**, amb relació de procedència `HISTORIC_WEB_FACTURES/HISTORIC_LINK` i factura GESTIO **no-SL**. Es distribueixen per any de factura històrica: **2022=11, 2023=12, 2024=15, 2025=11**. No tenen relació unívoca `INSCRIPCIO/ORIGIN`.

**Conseqüència:** el cobrament ja està correctament vinculat tècnicament a la **factura**; la incidència és de **projecció per alumne** i manca encara la validació bancària externa, no una ordre de generar 49 CHARGE nous. Cap compensació, saldo pendent ni beneficiari es pot deduir de l'absència d'INSCRIPCIO. El **ZIP privat FINAL_CLASSIFIED_V3** incorpora quatre indicadors de revisió en les 49 files: conservació de l'import a factura, origen històric de factura, absència d'origen d'alumne i manca de prova bancària. SHA-256 de l'últim ZIP: `276371a6628308a5de6e53cba4256aa46a2990dec04e95bca1559c3fabde5fef`. Les versions privades anteriors són antecedents i no les recomanades per repartir revisions.
