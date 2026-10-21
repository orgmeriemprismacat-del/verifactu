# UC-112/66 · Preflight d'intencions no notificades a l'entrada directa CURS/USOC

**20/10/2026 · IMPLEMENTAT EN CANDIDATA [#1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181) · NO MERGED · NO-GO E2E.**

## Incidència que es podia reproduir en codi

`RedsysCoursePaymentIntentService::createForPayCheckout()` aplica un GET_LOCK de matrícula, consulta intents no notificats dels dos canals i reutilitza una única ordre concordant. En canvi, l'entrada pública `create()` crida `createUsingTrustedContext()` **sense aquest preflight exterior**. Tot i que la transacció interna agafa el bloqueig canònic `enrollment_payment_flow_lock` i revalida retirades bancàries, un nou event comercial (revalidació d'oferta, canvi de fracció/canal) podia no detectar una intenció CURS/USOC **encara no notificada i no retirada verificadament** d'una altra operació abans de crear una segona `DS_ORDER`.

**No s'han bloquejat globalment tots els `PENDING`:** un intent històric pot continuar etiquetat PENDING després d'una notificació bancària ja conciliada. Un bloqueig per estat sense distingir la notificació impediria les fraccions successives legítimes. Aquesta correcció manté el contracte canònic `findUnnotifiedBySource()` de la mateixa API PAY.

## Implementació funcional selectiva

Codi `sif/src/Service/RedsysCoursePaymentIntentService.php`:

- `main` revisat `2e896a69ed75921cf65d157b1264f8590341eec5`. Candidata inicial `e64c75152faf7b8e4dfb52ea881f28a7f6019368`, candidat actual del lot `5d2f12f01dd4c24c9d87e2f1de6ff47904861459`.
- Afegit `assertNoCompetingUnnotifiedCourseIntent(PDO, IDPAG, ID_INSC, SOURCE_TYPE, UUID_INTENT?)`: sota la transacció i el lock de matrícula ja existents, consulta **CURS i USOC_ALUMNE** amb `excludeVerifiedRetired=true` i `forUpdate=true` sobre el repositori canònic, sense consultar el navegador ni inventar un pagament.
- **Alta nova:** requereix zero intents no notificats i pendents de resoldre en qualsevol dels dos canals. **Reintent:** s'admet un únic `PENDING` del **mateix UUID, IDPAG, SOURCE_ID i SOURCE_TYPE**; ha de superar posteriorment el guard de custòdia bancària de les cinc fonts. Si hi ha un altre UUID, operació/canal, `REVIEW`, `CANCELLED` no retirat de forma verificada, múltiples pendents, taula absent/error SQL o manca de transacció: **conflicte/fail-closed**, no segona ordre.
- Inserit a la ruta CURS **després del staging i abans del reús o de la nova intenció**; a la ruta USOC **després de bloquejar l'operació i validar que no està pagada/facturada, abans d'un nou intent**. El caller ha de fer rollback de la transacció si falla. Els guards de retirada immutable per matrícula (dossier 65) es mantenen abans del staging.
- No es modifica `RedsysPaymentIntentRepository`, el circuit financer/fiscal, `VerifiedIntentRetirementService`, ni les fonts `original/` o `codi-drive/`. No s'afegeix cap taula, DDL, flag ni ruta al manifest PAY.

**Dependència que persisteix:** una notificació preexistent fa que l'ordre no aparegui a `findUnnotifiedBySource`. L'estat de cobrament/factura, la planificació de cobertura i els callbacks pendents s'han de validar amb SIF i el worker; aquesta nova barrera no certifica per si mateixa tot el settlement. No deduir pagament absent només d'una notificació.

## Proves disponibles executades i evidència

Regressions afegides al runner existent `sif/tests/run-uc112-specialized-bank-reuse-no-db.php@624e4cee103a031cedad350296124d2a611a8e8f`: els dos canals, alta sense històric, reús del mateix UUID, intenció diferent, titularitat/IDPAG, `REVIEW`, `CANCELLED`, dues intencions, error SQL, absència de transacció, i tres comprovacions de cablejat abans de `DS_ORDER`.

**Executat en aquest lot:**

| Tipus | Resultat | Límits |
| --- | --- | --- |
| PHP 8.4.24 — mètode PHP de producció exacte extret | **16 PASS / 0 FAIL**, lint PASS | Repositori/PDO de prova; fragment contrastat amb blob GitHub (1.774 caràcters, FNV-1a `83d8a3c4`), no el servei íntegre |
| Mutació local sense verificació d'UUID | **15 PASS / 1 FAIL esperat** | Demostra que el test detecta la segona ordre |
| Mutació local sense transacció | **14 PASS / 2 FAIL esperats** | Demostra que detecta lectura SQL fora de lock |
| Restauració del mètode exacte | **16 PASS / 0 FAIL** | Els mutants només existien a /tmp |
| Revisió estàtica d'ordre de guards i repositori | **8 PASS / 0 FAIL** | No és prova bancària ni MySQL |
| Gate pre-TPV existent, JS original executat en V8 amb blobs GitHub | **11 PASS / 0 GAP** | Lectura de fitxers simulada; no Node CLI |

[Evidència JSON amb procedència, fingerprints, casos i límits](../../05-proves-i-evidencies/UC-112/2026-10-20-direct-course-unnotified-reuse-gate.json).

**NO EXECUTAT:** runner original especialitzat complet del nou blob, suite pare de 37 processos en checkout íntegre, concurrència MySQL 8 real, Redsys/banc/HMAC, worker, pagaments/assignacions, factures/AEAT/PDF/QR/SMTP, paquet físic i DEV/PRE/PROD. Els PASS previs del dossier 65 corresponen als seus SHA; no s'han convertit retroactivament en PASS del nou codi.

## Relleu i criteri de tancament

La **PR #1181** és l'única candidata d'integració: compon #1096, el guard bancari especialitzat de #1098 i el codi selectiu de retirada de #976, sense copiar aquestes branques senceres. No fer merge sense autorització expressa. **SUPERADA PER aquest dossier** la suposició que l'entrada directa `create()` ja aplicava el mateix inventari d'intencions pendents que `createForPayCheckout()`. Continua vigent `DEC-UC112-RENEWAL-2026-10-16-01`: una ordre caducada només es pot retirar per no-cobrament final verificat al banc; el reintent no es basa en absència de callback ni KO del navegador. UC-106 preserva la matrícula i **UC-115 segueix PAUSADA**.

**IMPLEMENTAT EN BRANCA, PROVES LOCALS PARCIALS, NO INTEGRAT I NO DESPLEGAT. UC-112 NO-GO E2E.** Cap merge, migració, consulta bancària, activació de flags, FTP ni desplegament.
