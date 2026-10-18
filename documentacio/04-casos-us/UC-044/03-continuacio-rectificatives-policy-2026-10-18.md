# UC-044 · Continuació d'implementació: origen de rectificatives i comprovació PHP — 18/10/2026

> **VISTA VIGENT D'AQUESTA CONTINUACIÓ.** Amplia [l'auditoria anterior](02-reauditoria-main-d86dbe-2026-10-16.md) i el [contracte de manteniment WEB](01-manteniment-mapping-web-2026-10-16.md). **SUPERADA PER AQUESTA ADDENDA:** la fotografia de `main@d86dbe48` i la xifra de 29 tests de manteniment dels documents anteriors. Es conserven com a històric vàlid del seu SHA. La política i la PR no han estat integrades a main.

## 1. Tall, governança i dependències revalidats

- Repositori: `orgmeriemprismacat-del/verifactu`.
- `main` de referència en començar: **`569ab4a566a066a446ffef265636c451f74da4ee`** (merge #1125 UC-069, 17/10, 22:47 UTC); `AGENTS.md` blob `8ece6077a291e927a528219a3fc70a4564fadaef`; registre de decisions blob `d25d5f23ddf7d0b45e194f7cf3a40db47230ea67`; DEC-GOV-2026-10-11-01 es materialitza al protocol `PROTOCOL-DECISIONS-2026-10-11.md`, blob `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`.
- PR propietària **[#930](https://github.com/orgmeriemprismacat-del/verifactu/pull/930)** oberta en DRAFT; head rebut inicialment `e5895f132e8def4bc16ff7935cb46c0c58569732`. `main` havia avançat **943 commits** que aquesta branca no incorporava; merge base `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. És divergència de branques, **no prova d'un conflicte concret** i no autoritza merge.
- El repositori main encara no conté els serveis específics `FactRelationMaintenanceService/Policy/Store` ni la ruta `/api/fact-relations/manage.php`. Es conserva la propietat del lot a #930, sense reimplementació paral·lela.
- #838 (writer/outbox WEB–SIF) **integrada a main**. `WebSifInvoiceBridgePlanner` manté el blob `f2fbf7f8abc49144b42f2d922f33ee16c8b11666`; `WebInvoiceRelationWriter` `a4ab7ac4f00ad2caf1fa4a15f59306298d207fbf` i `InvoiceReadRepository` `f6760847ad4fbcb918afe56bae35c1cf2f7c91e1`, sense canvis entre la base de #930 i main del tall.
- `InvoiceRepository` ara és blob `00638065ba0d4d29d428172a344ccf1dbe3d0232`; rellegit `insertRelations()`, preserva la vinculació de línia només quan és unívoca. `InternalApiAuthenticator` ara és blob `23b43d847d8781e746d6571bc7c6f7dc31424ada` (fallback validat sense mbstring). Són dependències **canviades a main per altres fronts**, no promocionades ni sobrescrites per #930.
- #946 (resum UC-047), #997 (comptabilització del worker), #918 i #992 (conciliació) i #876 (lectura específica UC-007) encara estan obertes; no assimilar la seva implementació ni ampliar les rutes que els pertanyen.

## 2. Defecte concret corregit

**Abans, en #930:** `FactRelationMaintenancePolicy::plan()` verificava un document amb `TIPUS_FACTURA=R1/R3/R4` a partir dels orígens INSCRIPCIO *resolts de la factura original*. No comprovava que la rectificativa tingués ella mateixa el vincle explícit `SIF.fact_rels.SOURCE_TYPE='RECTIFICATIVA'`. El writer canònic `WebInvoiceRelationWriter::readOrigins()` ja en feia aquesta comprovació; per tant, #930 podia donar `VERIFIED` on el writer rebutjaria la projecció.

**Després:** per a `VERIFY_LINK` i `REPAIR_GROUP` de documents R, s'exigeix una relació explícita de la **mateixa UUID** amb `SOURCE_TYPE='RECTIFICATIVA'`; si falta retorna `UC044_RECTIFICATION_SOURCE_LINK_MISSING` (409) sense modificar WEB. `MARK_REVIEW` manté el camí de quarantena sense validar el document, fins i tot si el vincle fiscal és absent. No crea relacions ni toca registres fiscals, imports, AEAT, PDF, fons o drets d'alumne.

**Implementació:** commit [`c288096ee73f178654eb135623e8067923e9e0c7`](https://github.com/orgmeriemprismacat-del/verifactu/commit/c288096ee73f178654eb135623e8067923e9e0c7) a `sif/src/Service/FactRelationMaintenancePolicy.php`, blob final `e45c5fd5a0ffb0588bef78563a434d885f94d75f`; tests de simulació en `sif/tests/run-uc044-maintenance-no-db.php` (ara 34 casos) amb rectificativa directa, absència i quarantena. **No s'afirma que els 34 tests s'hagin executat**.

## 3. Recorregut controlat i casos alternatius

`intranet/facturacio-relacions.php` (sessió/rols actualitzats) → JS i proxy Same Origin + CSRF → `SifInternalIncidentClient` HMAC i API PAY `/api/fact-relations/manage.php` → `FactRelationMaintenanceService` → policy (ara amb guard R explícit) → `PdoFactRelationMaintenanceStore`. `view/preview/history` són consulta; `confirm` requereix booleà estricte, motiu i fingerprint + clau idempotent. SIF registra `PREPARED` + auditories; WEB bloqueja el mapping, revalida el snapshot SIF/WEB, només canvia grup/estat de `WEB.fact_rels`, i escriu el rebut immutable en el mateix commit. SIF finalitza després. Una caiguda entre commits es recupera amb el mateix UUID_ITEM/idempotency key **consultant primer el rebut WEB**; no es promet atomicitat distribuïda.

**Casos límit:** font fiscal absent o línia aliena → 409; grup reutilitzat entre ANY/ENTITAT → 409; rectificativa sense vincle directe → 409 per verificar/reparar però quarantena possible; resposta/commit ambigu → reintent idèntic, sense segona escriptura; error fiscal/econòmic real → altres UC propietàries; absència de pont WEB → writer/outbox #838, no emissió ni alta inventada en UC-044. Cap notificació SMTP es genera en aquest manteniment.

## 4. Classificació de promoció i procedència

| Peça | Estat |
|---|---|
| `FactRelationMaintenancePolicy.php` | **ADAPTAT EN BRANCA #930**, guard R explícit; pendent promoció a main |
| `sif/tests/run-uc044-maintenance-no-db.php` | **ADAPTAT EN BRANCA**, 34 tests; no suite PHP completa executada en aquesta continuació |
| `sif/tests/run-uc044-policy-smoke-no-db.php` | **NOU EN BRANCA**, prova executable real de política amb 8 escenaris |
| `.github/workflows/uc044-maintenance-checks.yml` | **ADAPTAT EN BRANCA**, inclou el runner smoke abans del PDO simulat |
| API, servei, adapter PDO, migracions WEB/SIF, intranet/JS i diagnòstic de #930 | **EN BRANCA**, sense fusió, desplegament ni DDL aplicat |
| `WebInvoiceRelationWriter`, `WebSifInvoiceBridgePlanner`, `InvoiceReadRepository` | **JA CONSOLIDATS A MAIN**, sense modificacions |
| `InvoiceRepository`, `InternalApiAuthenticator` | **MAIN MÉS RECENT**, mantenir les millores dels altres fronts en una integració autoritzada posterior |
| `codi-drive/` i `original/` | **INTOCATS**; originals no restaurats |
| Fitxa/UML `documentacio-pendent-validacio` | **HISTÒRIC PENDENT DE REVALIDACIÓ**, no es promociona automàticament |

## 5. Evidència i limitacions

Evidència versionada: [PHP 8.4.24, 8 PASS/0 FAIL, SHA reals](../../05-proves-i-evidencies/UC-044/2026-10-18-policy-smoke-php84.log).

- **PASS EXECUTAT:** 8 proves reals de `FactRelationMaintenancePolicy` + `WebSifInvoiceBridgePlanner` + `SifException` en arbre local aïllat, amb *totes tres classes i runner* contrastats amb SHA Git del repositori; PHP lint dels fitxers provats. No substitueix PDO/DB.
- **NO EXECUTAT ARA:** runner complet de manteniment (34 casos), API/HTTP, recuperació entre dos commits MySQL, autorització de navegador/sessió, migracions i proves reals, PRE/PROD, FTP, flags, AEAT/SMTP, end-to-end.
- **CI FAIL NO CONCLOENT:** en `#930@046f892fbc0e4083775a047b055bbff1c60fd5f9`, workflow 39077521650, job 117527654015 amb `failure`, **0 steps**, runner buit. No és un FAIL PHP reproduït ni prova d'execució de cap suite.

## 6. Pendents abans d'integració, activació o tancament

1. Acreditar suite PHP, lint i JS del **head definitiu** i resoldre el CI sense passos (infraestructura/runner encara indeterminada).
2. Reconciliar la branca (molt desactualitzada respecte a main) amb els fitxers de dependències realment actuals, sense perdre la correcció `InternalApiAuthenticator` ni `InvoiceRepository`. Cap merge executat ni autoritzat en aquest lot.
3. Coordinar els punts semàntics amb #946/#997 i UC-011/053/074 quan hi hagi regles aprovades; cap escriptor competidor.
4. Validació d'entorn després d'autorització: DDL dels **dos històrics UC-044 nous** i privilegis per columna, triggers d'immutabilitat, InnoDB/índexs, origen ANY/ENTITAT, dades WEB històriques; concurrència actor-actor i amb #838; caigudes/reintents en cada commit; HTTPS/HMAC/CSRF i rols.
5. Revisar `EXPLAIN` sobre `LOWER(SIF_UUID_FACTURA)` a dades representatives; no afirmar un problema de rendiment ni canviar el writer #838 sense evidència.
6. No confondre amb el bootstrap inicial de `WEB.fact_rels`: la migració inicial es va comunicar com a efectuada el 13/10, però les migracions d'historial de #930 encara no tenen execució autoritzada/acreditada.

**RESULTAT:** IMPLEMENTAT EN BRANCA (mapping WEB i nou guard fiscal de lectura), PROVAT PARCIAL (8 PASS PHP aïllats), NO INTEGRAT / NO VERIFICAT END-TO-END / NO DESPLEGAT. **UC-044 global NO ACABADA / NO-GO.**

## 7. Revalidació de concurrència de main al tancament d'aquesta continuació

`main` ha avançat a `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`, **2 commits més** que el tall inicial `569ab4a5`. La comparació directa identifica **una sola ruta modificada**: `documentacio/04-casos-us/UC-069/README.md`; no afecta fitxers, regles ni dependències executables UC-044. Aquest nou SHA es fixa per a la següent revisió; no s'ha fet cap rebase/merge en aquesta continuació. La decisió de mantenir #930 DRAFT i NO-GO es conserva.

## 8. Continuació de recuperació: rebut WEB lligat al command exacte

Revisió de `PdoFactRelationMaintenanceStore::execute()`: en el camí de recuperació després de commit WEB ambigu, abans es comparava només `INPUT_HASH` del rebut persistent. Ara també es comprova que el rebut pertany **al mateix `UUID_ITEM`, `UUID_RUN` i `UUID_FACTURA`** de la comanda SIF. Un rebut aliè o inconsistent retorna `UC044_RECEIPT_CONFLICT` i no finalitza la comanda com a aplicada ni fa un segon UPDATE del mapping. És enduriment de la invariància documental; no afecta diners ni registres fiscals.

- Codi: commit `83efcb68751738759d11feb9bc8420f97b0cc5f7`, `sif/src/Repository/PdoFactRelationMaintenanceStore.php`.
- Fixture transaccional: commit `e758948fe849376e7dc982537624e26566af1eda`, rebut amb hash correcte però `UUID_FACTURA` aliena.
- Prova afegida: commit `2dbfc87202d46e4f9646a5511ccb22e37881e138`, `foreign_web_receipt_does_not_finalize_command`. El runner de manteniment incorpora **35 casos**.
- **Estat:** verificació estàtica feta; suite PHP completa i nova regressió **NO EXECUTADES** en aquesta continuació fins a disposar d'execució real acreditada. Els 8 PASS de smoke anteriors no cobreixen aquest adapter.

**SUPERADA PER aquesta addenda:** la frase antiga «recuperar un rebut només perquè coincideix el hash» com a criteri suficient; la recuperació exigeix ara totes les identitats de comanda indicades. #930 continua DRAFT, sense merge, DDL ni activació.

## 9. Quarantena de mapping amb evidència SIF/WEB incompleta (18/10/2026)

**Tall contrastat:** `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`, `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, registre canònic `d410ade945ff17e9104e49f3a726efee37c55298`, protocol `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da` i contracte grup↔document `70acd2c83f01c71502e7bf79c6e4b9082e73fef8`. `#838` continua merged; `#946/#997/#918/#992/#876` segueixen obertes. El codi de recuperació del mateix store es manté en #930, no en un front competidor.

**Defecte de codi de #930:** el mètode `PdoFactRelationMaintenanceStore::readSnapshot()` executava `Policy::id()` sobre `SIF.fact_rels.SOURCE_ID` i `ID_FACTURA_LINIA` i sobre `WEB.inscripcions.FACTURA_RELACIONADA` mentre preparava **qualsevol** consulta de snapshot. Un valor NULL/malformat d'origen podia bloquejar fins i tot `view` i `MARK_REVIEW`. Això impedia a l'operador posar en quarantena un mapping precisament quan les fonts eren inconsistents.

**Correcció:** en les lectures, `lookupId()` aplica el mateix validador positiu però tracta identificadors incerts com a **no aptes per a l'expansió de consultes SQL** (sense inventar-los); el snapshot conserva els registres d'origen i les files WEB originals, inclosos els valors defectuosos. Així es pot consultar i marcar **només** `WEB.fact_rels.SYNC_STATE=REVIEW_REQUIRED` d'un vincle existent amb identificador WEB i UUID document vàlids. La política `FactRelationMaintenancePolicy::plan()` segueix fent la validació estricta de tots els orígens i línies per a `VERIFY_LINK` i `REPAIR_GROUP`; no hi ha cap autorització fiscal, econòmica o de PDF nova.

**No és una recuperació indiscriminada:** si no existeix el vincle WEB, falla la connexió o la BD, no hi ha permís, falta l'auditoria o l'estat del vincle és invàlid, el circuit continua fallant tancat. Les dades SIF o les matrícules WEB defectuoses **no s'editen** en aquesta UC; qualsevol reparació d'origen real queda als fronts propietaris.

- **Codi publicat:** commit `54fa30c0d7e3df2e504dbd633a7c97fcdf16958c`, `sif/src/Repository/PdoFactRelationMaintenanceStore.php`, blob `7b218fff528b7f42b179d7236a28f7a63871237f`.
- **Proves afegides:** commit `4ff4a85169d9f91fbb0998f3762a2d39a31787c8`, `sif/tests/run-uc044-maintenance-no-db.php`, blob `9025c9d5b0a35931c57377bd46c3d36d34190d95`. 4 casos nous: font SIF NULL visible i quarantena; font NULL rebutjada per verify/repair; línia fiscal malformada quarantinable però no verificable; grup WEB invàlid visible i quarantinable, sense alterar la matrícula.
- **Total actual del runner: 39 casos versionats**, dels quals els 4 nous encara **NO EXECUTATS amb PHP** en aquesta auditoria. Els 8 PASS del smoke pur del 18/10 no cobreixen aquesta correcció. No extrapolar el log històric de 35 casos.
- **CI del head de proves `4ff4a851`:** workflow UC-044 `39085230092`, job `117550252950`, `failure` amb 0 steps i cap runner; el backend de logs no ha retornat contingut. És un FAIL d'infraestructura/evidència sense una fallada PHP reproduïda. **NO-GO** per declarar la regressió superada.
- **SUPERADA PER aquesta addenda:** la qualificació anterior segons la qual el lector de snapshot sempre ha de rebutjar un ID SIF/WEB invàlid fins i tot quan l'operació desitjada és posar un vincle existent en revisió. No se substitueix la regla estricta d'autoritzar verificacions o reparacions.

**Pendent següent:** executar realment els 39 casos del store i el lint sobre exactament aquest head, reconciliar la branca molt endarrerida amb main només amb autorització d'integració, i validar MySQL/HTTP, locks, permisos, triggers, recuperació i DEV/PRE amb l'autorització d'entorn corresponent. Cap merge, DDL, FTP, flag ni desplegament efectuat.

## 9. Revalidació de la recuperació amb RESULT_JSON immutable (18/10)

**Nova revisió sobre `main@de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b` i #930 anterior `d3d5fe478acc788491cd41ad0de302b29d3e3dfe`.** El control previ exigia coincidència de l'embolcall del rebut (`UUID_ITEM`, `UUID_RUN`, `UUID_FACTURA`, `INPUT_HASH`), però no revalidava la identitat de comanda *dins de* `RESULT_JSON`. Això permetia tractar com a èxit un rebut documental internament contradictori en la recuperació posterior a commit WEB; no s'ha demostrat manipulació ni afectació de dades reals.

- `PdoFactRelationMaintenanceStore::execute` ara només recupera un `RESULT_JSON` objecte amb `ok===true`, `status=APPLIED|NO_CHANGE`, i `uuid_run`, `uuid_item`, `operation` exactament iguals a la comanda immutable. En contradicció: `UC044_RECEIPT_CONFLICT`, sense inventar un èxit ni segon UPDATE.
- Codi commit `d9dc0dd0f84c4fb222fc2594464fbb67e7307008`; fixture `3d57134e62f02734b3c3676e7dc810256cb8c32c`; regressió `3614933be7e6f2e64a3c3bf99c8f536f4f4bad74`, `corrupt_web_receipt_result_never_finalizes_sif`.
- **SUPERADA PER aquesta addenda** l'assumpció que validar només l'embolcall del rebut era suficient per acceptar qualsevol payload de resultat. El runner inclou **40 casos** al tall de publicació (recompte verificat del fitxer); la regressió PHP nova **NO EXECUTADA** en aquesta revisió. Les proves d'entorn, dades i concurrència reals continuen diferides.
- No s'han tocat escriptors d'altres UC, `original/`, `codi-drive/`, secrets, SQL aplicat, flags ni desplegament. #930 continua en DRAFT i **NO-GO**.
