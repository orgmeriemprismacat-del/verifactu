# UC-090 — Pont SIF, diners exactes i recuperació terminal (26/10/2026)

**PR #1295 · DRAFT / NO-GO.** Continua la implementació, però aquest tall no completa la UC090 ni activa cap efecte fiscal/econòmic. Decision aprovada: DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01; es conserva la factura immutable, el consentiment del pagador real i la separació entre correcció fiscal i moviment bancari.

## Codi implementat en aquesta continuació

### 1. Precisió de saldo canònic (dependència UC006)

- `sif/src/Service/CreditBalancePayloadBuilder.php`: deixa de convertir els imports a `float` i usa `DecimalAmount::cents/format`, sense arrodonir un import de més de dos decimals.
- `sif/src/Service/CreditBalanceService.php`: conversió de cèntims, format i import retornat després de replay amb parser decimal exacte, no `round((float))`.
- `sif/tests/Unit/LateDiscountExactCreditMoneyPureTest.php`: unitats i casos de rebuig en cèntims, replay i imports grans. És un canvi transversal d'UC006, pendent de regressions amb els altres clients abans del merge.

### 2. Cobertura real dels lots com a evidència de només lectura

- `LateDiscountPostpaymentCoverageJournal::inspectFrozenEvidenceForPreview()`: exposa internament la fotografia immutable després de revalidar sota locks que coincideix amb la cobertura SIF actual. Quan hi ha deriva, rebutja i exigeix revisió.
- `LateDiscountFrozenLotPreviewAdapter`: vincula quotes congelades a la línia fiscal, CHARGE confirmat, import de la fracció, procedència de pagador, moneda, atribució global i assignacions. No accepta floats, línies alienes ni atribució amb buits. Històrics de crèdit, retorn, proveniència consumida i rectificació mantenen revisió obligatòria; no genera dret econòmic.
- `LateDiscountUseCasePlanner::afterPaymentFromFrozenCoverage()` connecta el journal i l'adaptador a la previsualització N:M; manté els altres mètodes antics intactes.
- `LateDiscountFrozenLotPreviewAdapterPureTest.php`: runner versionat amb casos positius/negatius, encara no reexecutat en un checkout PHP en aquesta continuació.

### 3. Resultat canònic immutable i recuperació

- `LateDiscountCanonicalOutcomePolicy`: només admet com a resultat acreditat REFUND_EXIT amb devolució externa real confirmada, o CREDIT_CREATE ja registrat al titular legítim, després de comprovació fiscal, pagador/consentiment i lots. Calcula en cèntims, limita la suma a la tria, rebutja duplicats i reintents aliens. **No mou diners**.
- `LateDiscountCanonicalOutcomeJournal`: un ACK final amb certificat hash immutable; reintents equivalents es reutilitzen, divergències es rebutgen i `inspect()` recupera resultats anteriors sense una segona transacció bancària.
- `sif/database/migrations/2026_10_26_000092_uc090_canonical_outcome.sql`: quarta migració UC090 **preparada, NO aplicada**. FK a l'elecció, unicitats, estat final fix, imports positius i JSON auditable.
- `LateDiscountCanonicalOutcomePolicyPureTest.php` i `LateDiscountCanonicalOutcomeJournalFakePdoTest.php`: escenaris versionats de resultat, reintents, manipulació i manca de prova; execució nativa pendent d'aquest tall.

Aquest resultat és una **prova històrica d'efecte canònic**, no una autorització nova ni una afirmació que un saldo segueix disponible en el futur. Tots aquests helpers mantenen els efectes econòmics desactivats.

## Mancances reals per completar l'UC

| Bloc | Estat | Implementació encara necessària |
|---|---|---|
| P0-A · Concessió | PENDENT | Productor autenticat de Secretaria/gestió, aprovació comercial verificable amb elegibilitat, acumulació, retroactivitat i evidència privada; cap callback sintètic és una concessió. |
| P0-B · Prepagament | PARCIAL/COMPARTIT | CURS revalida la procedència UC116 abans de generar DS_ORDER; falta contrast de descompte comercial pendent/reconfirmació i recorreguts PACK/GRUP, incloent recuperacions. |
| P0-C · Superàvit liquidable | PARCIAL | Les noves lectures obtenen evidència, però el repartiment final per factura/pagador/lot i consums FIFO/retorns històrics no estan resolts. No afirmar `reconciliation_complete=true`. |
| P0-D · Fiscalitat | PENDENT | Handoff per factura al classificador UC074/#1296 i rectificació UC005/#880/#1322, amb criteri fiscal vigent; no inventar tipus R. |
| P0-E · Elecció/executor | PARCIAL | Els journals de tria i ACK existeixen; falten canal autenticat pagador/representant, prova privada, executor monetari propietari, auditoria, outbox i recuperació completa. |

## Evidència i governança

**Publicat en GitHub:** codi PHP, SQL preparat i runners. **NO EXECUTAT en aquest nou lot:** proves PHP sobre els nous blobs, regressions de crèdit, MySQL8, locks/concurrència reals, HTTP/HMAC/ACL/CSRF, Redsys, AEAT, banca i DEV/E2E. Els 711 PASS i les 34 proves locals anteriors són de baselines històriques i no es reatribueixen a aquests commits.

No s'ha fet cap merge a main, FTP, DDL, flag, correu ni moviment de diners. Main ha avançat i s'ha de reconciliar abans de qualsevol merge, especialment el registre compartit de decisions. El codi de les altres UC propietàries no s'ha copiat aquí.

**Estat final:** IMPLEMENTACIÓ PARCIAL EN PR / NO-GO operatiu. No es pot declarar acabada la UC090 sense P0-A..E, proves del codi nou i validació posterior a DEV.
