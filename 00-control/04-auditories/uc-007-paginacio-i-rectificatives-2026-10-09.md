# UC-007 — Lot 2: consulta autoritzada i família rectificativa (09/10/2026)

**Naturalesa:** port selectiu de la PR [#219](https://github.com/orgmeriemprismacat-del/verifactu/pull/219) sobre un `main` fresc. No activa feature flags, no promou adaptadors de `codi-drive/` a `intranet/`, no modifica `original/`, i no desplega res.

**Branca:** `audit/uc-007-paginacio-policy-2026-10-09`. **Base de creació:** `main@d0bb549aa1d7229ffcc230beca2d1e1fbc651431`. Actualitzar la base de comparació abans del merge.

## 1. Per què aquests canvis i no tota la #219

- `InvoiceQueryService::search()` de main (`d4275f67e4d03b31905cde4b75ce813cd57cfca7`) consultava un màxim de `limit+1` **abans** de filtrar factures sense visibilitat, de manera que podia ometre resultats autoritzats i indicar incorrectament `has_more`.
- `InvoiceReadRepository::findResolvedRelations()` de main (`6bb35e036580bcb797e70d0fcdc5ae40e98cb180`) només heretava relacions del pare rectificat immediat, sense resoldre A → R1 → R2.
- El canvi es limita a **tres fitxers de codi**: `sif/src/Service/InvoiceQueryService.php`, `sif/src/Repository/InvoiceReadRepository.php` i `sif/tests/Integration/InvoiceQueryServiceTest.php`. `SIF/` continua al seu lloc; no es modifiquen funcions de UC-005 sobre la preparació de decisions fiscals.
- **PR paral·lela #218, UC-005:** modifica aquests dos mateixos fitxers. En especial `InvoiceQueryService::correctionDecisionProjection()` i `InvoiceReadRepository::latestFiscalCorrectionDecision()`. Les versions aportades aquí retenen els mètodes **de main**, no els de #218. No fer merge a cegues si entra #218; rebase i recomposició específica de funcions.

## 2. Modificacions concretes al codi

| Acció | Ruta i funció | Diferència respecte main | SHA/blobs |
|---|---|---|---|
| Cerca post-policy | `sif/src/Service/InvoiceQueryService.php::search` | Recorre per lots de 25–101, filtra per `canView/project`, calcula `has_more` després de trobar `limit+1` resultats autoritzats | main `d4275f67`, canvi `8a6e4e18` |
| Offset intern | `sif/src/Repository/InvoiceReadRepository.php::search` | Quart paràmetre opcional `$offset = 0`; ordre existent i SQL amb `LIMIT ... OFFSET ...` enter normalitzat | `b2a6c422` |
| Origen de R2 | `InvoiceReadRepository::findResolvedRelations` i `rectifiedAncestorUuids` | Recupera totes les relacions d'ancestres no `RECTIFIES`, preserva la marca `RESOLVED_FOR_UUID` i evita repetir ancestres per cicles | `b2a6c422` |
| Família de rectificacions | `InvoiceReadRepository::findRectifications` | Recupera vincles de la família fiscal transitiva, no solament les arestes directes | `b2a6c422` |

**Observació de seguretat:** `VISIBLE_ALUMNE` es preserva com a dada de relació. La política de visibilitat segueix sent l'única responsable d'autoritzar cada factura/projecció; no es pot inferir accés a tota una família per haver accedit a una factura. Cal provar explícitament perfils intern FULL, intern MINIMAL i receptor escopat.

## 3. Cobertura afegida, no equivalent a tests executats

`sif/tests/Integration/InvoiceQueryServiceTest.php`:
- `testSearchAppliesLimitAfterAuthorizationFiltering`: candidat #219, dos resultats visibles separats per no visibles; `has_more=true` amb `limit=1`.
- `testSearchContinuesIntoNextBatchWhenFirstBatchIsNotVisible`: prova nova de 26 factures (només la més antiga autoritzada) per exercir `offset` després del primer lot de 25; espera `has_more=false`.
- `testNestedRectificationResolvesRootOriginRelations`: candidat #219; A → R1 → R2 hereta `SOURCE_TYPE=INSCRIPCIO` de l'arrel i mostra dues arestes fiscals.

**Estat rigorós:** tests escrits al codi de la branca, **NO EXECUTATS** en MySQL 8; **NO HI HA PASS** de la CI d'aquest head. Aquest entorn local només disposa de PHP CLI sense `pdo_mysql` ni servidor `mysql`: no pot executar `sif/tests/run-tests.php`. Un `git diff` o l'existència de les proves no prova la correcció.

## 4. Evidència CI del repositori

- `UC-007 invoice query checks` **run 37804928215** (#219): `conclusion=failure`, job `uc007` sense cap pas (`steps=[]`). No és fallada d'assertions UC-007 ni PASS.
- `Developed channels checks` **run 37877774609** (#308): `conclusion=failure`, job `isolated-php-checks` sense cap pas. La descripció del PR #308 registra un bloqueig de billing/límit de despesa del compte; això encara requereix confirmació/reparació del propietari. No modificar billing ni inventar logs.

## 5. Riscos i gates de merge (NO-GO fins acreditació)

1. **Consulta costosa:** si hi ha molts candidats no autoritzats, el bucle de cerca pot inspeccionar-ne molts i fer consultes addicionals per factura. Abans d'exposar una cerca ampla en producció, avaluar pressupost de consultes i/o filtratge SQL autoritzat; no retornar `has_more=false` si s'interromp sense haver completat l'escaneig.
2. **Concurrència:** `LIMIT/OFFSET` amb consultes repetides i insercions simultànies pot alterar el conjunt entre lots. Avaluar snapshot de lectura, keyset/cursor o tractament explícit; provar amb inserts concurrents.
3. **Autorització d'arestes:** `findRectifications` ara pot consultar tota la família, incloses branques laterals. Validar que la projecció FULL/MINIMAL no revela dades fiscals/documentals d'un membre no autoritzat.
4. **Regressió UC-005:** revisar `#218` i qualsevol merge posterior sobre `InvoiceQueryService`/`InvoiceReadRepository` abans de promocionar-los.
5. **Entorn:** lint real del HEAD, suite MySQL i proves del cas R2, consulta amb >25 candidats ocults, factura històrica i familia amb cicle, HMAC/API, preproducció i E2E AL-16–18.
6. **Altres PR:** el lot 1 UC-007 segueix en [#301](https://github.com/orgmeriemprismacat-del/verifactu/pull/301) i no es duplica aquí.
7. **Rutes:** `documentacio-pendent-validacio/` històrica intacta; el dossier canònic `documentacio/04-casos-us/UC-007/` encara viu a #301, no traspassar-la duplicada.

**Conclusió:** implementat en branca i revisat estàticament per mètodes/SHAs; **execució i verificació runtime pendents. DRAFT / NO MERGE / NO DEPLOY**.
