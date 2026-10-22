> **ACTUALITZACIÓ 18/10/2026:** [04 — Lector WEB versionat UC-047](04-resum-web-versionat-uc047-2026-10-18.md) **SUPERADA PER**, només per a la lectura d'estat vigent quan l'esquema UC-047 és complet, les afirmacions anteriors que encara s'han de jutjar les notes d'OBSERVACIONS com a estat actual. Preservem històric, proves i compatibilitat sense convertir el desenvolupament en GO d'entorn.

# UC-053 — Investigació i resolució d'items existents (16/10/2026)

**Implementació en branca, parcial. No integrada ni desplegada.** Continuació encarregada per Meriem: «continuem fins a accabar d'implementar el cas d'ús». Es materialitza el recorregut per item; no s'aprova una política nova de reparació fiscal ni s'autoritzen operacions d'entorn.

## Fonts fixades i responsabilitats

| Font | SHA revisat | Responsabilitat |
| --- | --- | --- |
| main | `ac7ca979e6e9019bf425f60054038c9f60a8b6d4` | Nucli, esquema setembre, balanç confirmat, decisions |
| #918 anterior / base de publicació | `cc978ddd4b160e174550ae29a6935f50f4d6ab03` / `f9e673df00c8a704079ff2bd5102675ba1a3878d` | Inspector UC-053; canvi concurrent de cobertura preservat abans de publicar aquesta continuació |
| #992 | `21735f894adb49a445c935ef04f169132a0feb99` | Captures/lots persistents UC-082, productora de UUID_ITEM |
| #946 | `84d82173272f09ab0ff763a6fbb9472f2e7e3592` | Resum postcommit, journal i recuperació UC-047 |
| #997 | `49e38d1521d84c2ed9323e99760f66605958e68d` | Recompte de lease perdut i acceptació de cobertura |
| #980 | `3a36a882a924dfd9f4b029fc54b73cb12f0305c0` | Tipus RECTIFICATIVA al diagnòstic CSV |

AGENTS.md, registre canònic i **DEC-GOV-2026-10-11-01** rellegits. Les decisions existents exigeixen SIF com a font fiscal/econòmica, correcció traçada, autorització, idempotència i relectura. La fitxa/UML històrics són disseny, no certificació de producció. Cap regla fiscal nova aprovada. Els SHA remots de #946/#992 són dependències, no contingut copiat o fusionat aquí.

S'han consultat els paths de **110 PR obertes**: només #918 porta l'inspector i la CLI offline que s'editen. Les classes noves no apareixen als altres fronts. `original/` i `codi-drive/` continuen intactes; la comparació i classificació d'orígens del dossier anterior es conserva. El lot no promociona UI legacy, secrets ni escriptures fiscals.

## Codi i recorregut

1. **Creació de lots/items:** la fa UC-082 (#992), no aquest servei. Els items consumits han de ser `LEGACY_IDENTITY`, d'un run `SIF_LEGACY_IDENTITY / SIF_WEB / COMPLETED` del mateix entorn. UC-053 no insereix ni una fila a `reconciliation_run` o `reconciliation_item`.
2. **Consulta:** `PdoLegacyDivergenceStore::item()` comprova l'evidència congelada i calcula una versió. Conserva `DIFFERENCE_JSON`, `DIFFERENCE_CODE` i `SOURCE_REFERENCE` de UC-082. El marcador agregat ECONOMIC_SCOPE_NOT_VERIFIED no té identitat suficient i no es pot tancar com si fos un item individual.
3. **Lectura:** `PdoLegacyDivergenceSource` rellegeix SIF i WEB en sessions diferents, amb transaccions **READ ONLY / REPEATABLE READ** i taules InnoDB. Parteix d'identitats explícites i tanca l'abast pels enllaços inscripció/factura/grup WEB; limita iteracions, objectes i files. Un tall truncat o que no convergeix bloqueja l'operació.
4. **Comparació:** l'inspector canònic, amb `detail_version=1` i inventari FULL, examina identitats, inventaris sense pont, grup, IDPAG, marcador, enllaç WEB i imports exactes del cas simple. Reutilitza PaymentStatusCalculator per contrastar estat i balanç; pagaments confirmats sense assignació a la factura, devolucions o sobrepagaments demanen revisió. No divideix un cobrament de grup entre persones. Rectificatives, diverses factures, finançament compartit o moviments de cicle de vida produeixen revisió econòmica.
5. **Autorització:** `SifLegacyReconciliationService` exigeix rols explícits de lectura/resolució, actor, REQUEST_ID i CORRELATION_ID. Un lock per UUID_ITEM i la versió esperada exclouen decisions concurrents o obsoletes.
6. **Intent durable:** abans de qualsevol recuperació WEB es confirma un event `REQUESTED` a `sif_audit_event`. Si falla el commit de l'intent, no es crida el reparador.
7. **Accions:** `RECHECK` només torna a comparar. `RECOVER_SUMMARY` només pot delegar a #946 quan l'únic desacord és `SUMMARY_MARKER_MISSING`; no sobreescriu grup, estat vell, imports o dades fiscals. Si el resum ja concorda, no es repeteix la mutació. Sense #946 integrada i el seu esquema qualificat, queda PENDING.
8. **Verificació:** dues lectures noves han de tenir el mateix hash d'estat i totes les dimensions suportades han de concordar. Evidència desapareguda, lectures diferents, saldo discrepant o recuperació no confirmada → PENDING. `RESOLVED` és observacional respecte de les dimensions i instants enregistrats, no una garantia de futur ni una transacció distribuïda.
9. **Persistència terminal:** actualització dels camps de resolució de l'item i event terminal immutable a la mateixa transacció SIF. Es comproven les postcondicions de l'UPDATE. L'event conté la nova versió, els resultats de lectura i el resultat de l'acció; el següent inspect reconstrueix l'estat a partir de l'auditoria.
10. **Reintent:** la mateixa petició retorna el rebut anterior, marcat `idempotency_reused`; és evidència històrica, no una nova lectura. Si es perd la resposta després del commit WEB, la mateixa petició rellegeix abans de reparar. Una petició nova RECHECK pot tornar a PENDING si hi ha un desacord nou; l'històric anterior es conserva.

### Documents, notificacions i altres efectes

No s'emeten factures, pagaments, PDF/XML, correus ni registres AEAT. No es reobre el job Redsys ni es tanca automàticament la incidència global UC-082. #992 ja crea una incidència amb journal per run; les fases acadèmiques, drets de descàrrega, liquidació bancària, custòdia documental i transport AEAT queden explícitament fora de les dimensions verificades per aquest resolutor. Les operacions econòmiques/fiscals necessàries s'han d'executar pel seu domini; no s'implementa un UPDATE alternatiu per fer concordar pantalles.

## Compatibilitat amb UC-082 i versions del detector

**Es preserva íntegrament el comportament d'identitat concurrent f9e673df:** FULL per defecte, RELATIONS_ONLY explícit i inspector_version UC053-IDENTITY-V2. El lector live afegeix `detail_version=1` per obtenir les comprovacions detallades; UC-082 no rep camps nous als seus items d'identitat si no demana aquest contracte. Cinc fixtures coincideixen byte a byte amb FULL de f9e673df i cinc més conserven la forma antiga dels items/summary en mode RELATIONS_ONLY (10 PASS).

**Dependent UC082-V2-01:** al SHA #992 revisat, el pla encara usa UC082-IDENTITY-V1 sense selecció del mode històric. El commit concurrent f9e673df ja anuncia l'adaptació versionada a UC-082, però abans de consumir-la cal comprovar el commit publicat del seu front. No interpretar aquella nota com a integració. Aquesta continuació conserva la cobertura aportada i no edita plans ni crea lots competidors.

**Dependent UC082-JSON-ORDER-01, reproduït:** `LegacyReconciliationRunRepository::validateItem()` de #992 recalcula el hash amb l'ordre de claus rebut de `json_decode()`. Reordenar les claus d'un JSON semànticament equivalent produeix `UC082_ITEM_EVIDENCE_CORRUPTED`. La prova sobre el validador real dona **2 PASS / 1 FAIL**. El resolutor UC-053 reconstrueix l'ordre del contracte v1 abans de verificar-ne el hash, sense reescriure JSON; la correcció del replay UC-082 correspon a #992. No s'ha executat MySQL per certificar la representació retornada pel servidor.

## Consumidor privat i configuració posterior

`sif/scripts/reconcile-legacy-divergences.php` és una CLI d'operació privada: HTTP i PROD no estan habilitats. Només admet DEV `sif_dev/web_dev` i PRE `sif_pre/web_pre`; les connexions físiques s'han de verificar. L'actor/rols provenen de configuració de servidor, no del JSON de la petició. La frontera d'identitat és el compte d'operació i els permisos del fitxer de configuració; no és una API HTTP ni substitueix HMAC d'altres canals.

La configuració existent hauria de subministrar, quan s'autoritzi l'entorn, una secció `uc053` amb `actor_id`, `actor_roles`, `read_roles` i `resolve_roles`. **Valors absents o llistes de rols buides bloquegen l'accés.** No s'ha modificat la configuració activa, ni triat actors reals, ni activat flags.

Ordres d'exemple, amb IDs ficticis i amb dependències/configuració encara pendents:

```sh
php sif/scripts/reconcile-legacy-divergences.php < preview.json
php sif/scripts/reconcile-legacy-divergences.php < inspect.json
php sif/scripts/reconcile-legacy-divergences.php --apply < recheck.json
```

```json
{"action":"preview","scope":{"enrollment_ids":[5]},"request_id":"req-preview-1","correlation_id":"case-5"}
```

```json
{"action":"inspect","uuid_item":"00000000-0000-4000-8000-000000000001","request_id":"req-inspect-1","correlation_id":"case-5"}
```

Per `resolve`, cal `uuid_item`, `expected_version` retornada per inspect, `decision` (`RECHECK` o `RECOVER_SUMMARY`), `reason` estructurat, `request_id` i `correlation_id`. `--apply` és obligatori; les CLI de preview/inspect no escriuen estat. Inspect no necessita connexió WEB, per poder consultar evidència durant una caiguda d'aquell host. Exit 2 indica error genèric sense exposar DSN, SQL ni text sensible de la petició. El resultat JSON pot indicar PENDING: exit 0 no significa UC acabada.

Permisos posteriors mínims: SELECT sobre fonts, SELECT al ledger/auditoria, INSERT a `sif_audit_event` i UPDATE **només de camps de resolució** a `reconciliation_item`. La recuperació de resum requereix els permisos i esquema propis de #946; no s'executen aquí GRANT, DDL, backfill ni canvis de dades.

## Inventari del lot

| Fitxers | Classificació |
| --- | --- |
| `LegacyDivergenceSnapshotInspector.php` | ADAPTAT a la seva PR propietària; modes FULL/RELATIONS_ONLY concurrents preservats i detall live explícit |
| `diagnose-uc053-offline.php` | ADAPTAT: lectura stdin limitada abans de validar la mida |
| `LegacyDivergenceContract`, `LegacyDivergenceSource`, `PdoLegacyDivergenceSource` | NOUS: contracte i lectura detallada per item |
| `LegacyDivergenceStore`, `PdoLegacyDivergenceStore` | NOUS: adaptador per als items existents UC-082; sense creador de runs/items |
| `SifLegacyReconciliationService`, `LegacyDivergenceSummaryRecovery` | NOUS: coordinació, intents/resultats i delegació a #946 |
| `reconcile-legacy-divergences.php` | NOU: consumidor privat, configuració denegada per defecte |
| Runners workflow/PDO/compatibilitat, fixtures i contracte CLI | NOUS, només sintètics i acotats |
| DecimalAmount, PaymentStatusCalculator, ConfirmedInvoicePaymentBalanceReader, autoload i SifException | DEPENDÈNCIES JA EXISTENTS a #918/main; no copiades com a canvis |
| #992, #946, #997, #980, TPV i fonts legacy | PENDENTS DE PROMOCIÓ / altres fronts; sense canvis en aquest lot |

## Proves i estat

PHP 8.3.6, Python 3.12.14, fonts dirigides amb hash; [sortides i blobs](../../05-proves-i-evidencies/UC-053/2026-10-16-items-no-db.json).

| Prova | Resultat |
| --- | --- |
| Runner #918 concurrent preservat | 19 PASS |
| Compatibilitat FULL/històrica | 10 PASS |
| Cobertura v2 amb acceptació de #997 | 11 PASS |
| Workflow per item, store en memòria | 43 PASS |
| Lector/repositori reals amb doubles PDO | 34 PASS |
| Frontera CLI abans de configuració | 8 tests Python PASS |
| Validador real #992 | 2 PASS / **1 FAIL conegut: ordre JSON** |
| Compatibilitat #992 sense dependència local | NO EXECUTAT, exit 77 |

Els tests PDO no són MySQL: comproven SQL emesa, transaccions, denegacions, privacitat, estat, preservació de JSON congelat i auditoria amb doubles. La prova de #992 executa només el seu validador d'item, no el lot complet. Els tests CLI només acrediten rebuig abans de carregar configuració/connexions.

**NO EXECUTAT:** MySQL, dues connexions/processos reals, aïllament/locks/deadlocks, execució nominal de la CLI amb configuració, integració completa #992→#918→#946, HTTP/intranet, dades reals, notificacions, Redsys/banc, SMTP, AEAT, PDF, suite global/CI, DEV/PRE/PROD i hosting. Cap verificació expressament ajornada represa.

**Encara bloqueja la UC completa:** promoció coordinada de les dependències, regla v2 de lots al seu front, replay JSON de #992, comparació/atribució econòmica de famílies compartides o transformades, política de canvis legítims d'estat del resum (#946), derivació/tancament supervisat de casos sense identitat i proves d'entorn. Aquests casos queden PENDING i no es simula una resolució fiscal.

DOCUMENTAT/IMPLEMENTAT EN BRANCA/PROVAT LOCALMENT: sí, en l'abast descrit. INTEGRAT A MAIN/VERIFICAT A ENTORN/DESPLEGAT: no. Sense merge, desplegament, FTP, migració ni flag. **UC-053 global continua parcial.**

## Addenda 18/10/2026 — UC053-DETAIL-COUNT-01 corregit al front propietari

La revisió independent va detectar que `LegacyDivergenceSnapshotInspector::inspect()`, només amb `detail_version=1`, comptava dues vegades alguns ítems afegits per `requested_scope` sense font i per `web_relations` sense factura: increment al moment de crear l'ítem i segon increment al recompte final. **SUPERADA PER la correcció del 18/10/2026** l'afirmació que aquest defecte continua sense codi corrector; la detecció anterior i els resultats de proves originals es preserven.

- Commit propietari **`68add59d199ac25a1f13921d97935956b1c48e29`**, fitxer `sif/src/Service/LegacyDivergenceSnapshotInspector.php`: retira exactament tres increments anticipats i manté una sola passada final del `summary`, sense alterar `inspectIdentity()`, la forma dels ítems, el mode `FULL` ni `RELATIONS_ONLY`. Blob anterior `f9200dd3b362d171d632bfbe63a19298e44653a0`; nou `be3768e775e0eb461dcfe8c74917f281c844be47`.
- La **#1021**, apilada sobre la #918, conté la regressió `sif/tests/Contract/uc053_detail_summary_contract.php`: cinc fixtures de comptadors amb i sense enllaços, absències de scope i relació WEB sense SIF. El contracte exigeix `summary` igual al recompte real de codis dels `items`, entrada immutable i `uc053_complete=false`. No s'ha creat un segon inspector ni cap via fiscal antiga.
- **Verificació feta en aquesta addenda:** revisió estàtica del blob publicat i comparació de les tres instruccions retirades, PASS. Les execucions de PHP de la prova de #1021 i els runners complets sobre el nou commit encara són **NO EXECUTADES**; no confondre un `php -l` d'un altre entorn o les execucions antigues de #918 amb una revalidació d'aquest commit.
- **Dependència no resolta:** la #946 introdueix un resum WEB versionat `sif_legacy_summary_state` i conserva `OBSERVACIONS` com a historial. L'inspector actual encara verifica `summary_markers` textuals i pot interpretar PENDING→PARTIAL→PAID legítim com a conflicte. Corregir-ho dins el front propietari, amb contracte de pertinença, revisió i reintent, sense executar un writer alternatiu.
- **Nova cobertura econòmica en aquesta mateixa PR:** `LegacySharedEnrollmentEconomicVerifier` i `PdoLegacySharedEnrollmentEconomicSource` permeten previsualització PACK/GRUP ID ASC sobre lectures SIF/WEB; no acrediten el tancament de tot UC-082. La #1027 té el gate pur de cobertura i manté `proof_source_authenticated=false` fins a enllaç verificable entre proves, cursors i run #992; no duplicar-lo aquí.

**Estat:** correcció de recomptes IMPLEMENTADA EN BRANCA, però NO INTEGRADA A MAIN, NO REVALIDADA AMB LES PROVES COMPLETES, NO VERIFICADA A ENTORN i NO DESPLEGADA. UC-053 global continua PARCIAL / NO-GO. Sense merge, desplegament, FTP, migració o flags.

## Addenda 20/10/2026 — UC053-IDENTITY-DRIFT-01: identificació congelada en relectura

**Codi corregit a #918, no integrat a main.** La primera versió de `SifLegacyReconciliationService::matching()` feia correspondre ítems principalment amb `UUID_FACTURA`/`source_id` i ignorava `source_type` i `relation_type`. `consistent()` acceptava una col·lecció no buida d'ítems complets, sense exigir unicitat. Això podia acreditar erròniament `RESOLVED` després d'un canvi de tipus de relació, o en presència de dues relacions diferents sobre el mateix parell factura/inscripció. També exposava `RECOVER_SUMMARY` a delegar una reparació sota una identitat derivada diferent de la congelada.

**Regla tècnica:** identificar candidats per `source_type`, `UUID_FACTURA` i `source_id` congelats; conservar **tots** els tipus de relació trobats per al mateix parell, i exigir **exactament un** candidat amb `relation_type`, `line_id` i `factura_relacionada` coincidents quan consten a l'item original. La mateixa verificació ha de passar abans de delegar un resum a #946 i després de les dues lectures. Cap canvi legítim de tipus de relació no s'accepta implícitament com a resolució; es manté `PENDING` fins a classificació supervisada. No s'obre cap via d'escriptura fiscal.

**Fitxers:** `sif/src/Service/SifLegacyReconciliationService.php`, `sif/src/Repository/PdoLegacyDivergenceStore.php`, `sif/tests/run-uc053-workflow-no-db.php`. S'afegeix `relation_type` al target del frozen item v1 (sense modificar `DIFFERENCE_JSON`), i tres regressions: drift, dues relacions per parell i bloqueig del callback UC-047. Aquesta ampliació forma part de la candidata, no és una revisió retroactiva de dades ja desplegades.

**SUPERADA PER aquesta correcció** només la suposició anterior que dues lectures estables i tots els `checks_complete=true` eren suficients sense acreditar la identitat de relació i la unicitat del candidat. Els resultats de PASS anteriors no inclouen aquests tres casos; **regressions no executades en el moment de publicar aquest canvi**. Sense MySQL/CI/entorn/merge, cap certificació global.

## Addenda 20/10/2026 — UC053-CLI-APPLY-01: només resolució accepta --apply

S'ha restringit la CLI privada perquè `--apply` es rebutgi per totes les accions de només lectura: `preview`, `inspect` i `preview_shared_economic`. Abans es rebutjava el flag amb la previsualització econòmica, però les altres dues lectures l'acceptaven silenciosament. És una precisió de contracte/operació; no habilita cap escriptura nova ni canvia la política d'autorització de `resolve`.

**Proves noves:** `sif/tests/Contract/uc053_cli_contract_test.py` rebutja `preview --apply` i `inspect --apply` abans d'accedir a configuració; `sif/tests/run-uc053-pdo-boundaries-no-db.php` exigeix que el target de l'item UC-082 conservi `relation_type` de l'evidència congelada. **NO EXECUTADES encara en aquest increment**. **SUPERADA PER** aquest control únicament la permissivitat antiga de `--apply` en lectures; no la resta del contracte CLI. Sense desplegament ni activació.

## Addenda 20/10/2026 — UC053-AUDIT-ANCHOR-01: replay ancorat a l'item UC-082

Un event terminal amb `item_state.version` internament vàlida podia contenir un `scope` o `target` substituït respecte del congelat a `reconciliation_item.DIFFERENCE_JSON`; el lector antic només contrastava `base_evidence_hash`, `resolution_status` i la versió autoconsistent. També faltava contrastar `event.after_hash` amb la versió terminal.

**Correcció al front propietari #918:** `PdoLegacyDivergenceStore::item()` ancora `UUID_ITEM`, `UUID_RUN`, `scope`, `target` i `diagnostic` a les dades reconstruïdes d'UC-082 i valida el hash terminal. Es comparen hashes de JSON canònic per tolerar l'ordre de claus que MySQL pugui retornar; no es reescriuen bytes d'UC-082 ni s'autoritza cap operació WEB/fiscal. **SUPERADA PER** aquesta validació la suficiència del hash autoconsistent sense ancoratge a les identitats originals.

Tres regressions de PDO dobles afegides a `sif/tests/run-uc053-pdo-boundaries-no-db.php`: canvi de `relation_type` amb versió recalculada, `scope` amb matrícula diferent i `after_hash` contradictori. Execució PHP/MySQL/CI d'aquests casos **PENDENT**; l'estat global continua parcial i sense deploy.

### Execució focalitzada d'identitat congelada · 20/10/2026

Comprovació local amb PHP 8.4.24 sobre **el fitxer de servei real i exacte**, verificat amb blob Git `00487b5714c7bbd791715fb6aef29b07acfc3c37`: **7 PASS / 0 FAIL**, `php -l` PASS. El harness temporal fa servir dobles mínims per al lector/inspector i executa per reflexió només `matching()` i `consistent()`: una identitat coherent, tipus de relació canviat, dos tipus pel mateix parell, origen aliè, línia de factura canviada, `checks_complete=false` i item desaparegut. [Evidència versionada](../../05-proves-i-evidencies/UC-053/2026-10-20-frozen-identity-isolated-php.txt).

**No equival al runner `run-uc053-workflow-no-db.php` ni al `resolve()` complet**; aquests i els tests PDO/CLI continuen NO EXECUTATS en aquest increment. La prova confirma el comportament dels dos mètodes del codi publicat, no el GO global.


## Addenda 21/10/2026 — UC053-FROZEN-COLUMNS-01: coherència del registre UC-082

El productor #992 desa per separat `reconciliation_item.SOURCE_REFERENCE`, `DIFFERENCE_CODE` i `DIFFERENCE_JSON`. El resolutor fins ara només comprovava el hash de `DIFFERENCE_JSON`. La correcció, incorporada a la mateixa PR propietària #918, incorpora les dues columnes al SELECT de l'item i obliga a contrastar-les, exactament, amb `reference` i `code` del JSON, així com amb `evidence.diagnostic_code`. La referència exigeix forma hexadecimal SHA-256 de 64 caràcters. La diferència o corrupció bloqueja `inspect` i `resolve`; no s'accepta cap escriptura alternativa.

**SUPERADA PER aquesta comprovació** la premissa que un hash JSON autoconsistent, sense contrast amb les columnes persistides per UC-082, n'acredita tota la procedència. Les dades congelades continuen immutables: no es modifiquen `DIFFERENCE_JSON`, `SOURCE_REFERENCE`, `DIFFERENCE_CODE`, ni les migracions. Codi a `sif/src/Repository/PdoLegacyDivergenceStore.php`; regressions a `sif/tests/run-uc053-pdo-boundaries-no-db.php`: divergència de referència, de codi físic i de codi intern resegellat amb hash correcte però `diagnostic_code` antic. Prova PHP del nou HEAD pendent, no es declara PASS sense execució. No merge, MySQL/DDL, flags, FTP ni desplegament.


## Addenda 21/10/2026 — UC053-CORRELATION-REPLAY-01: reintent vinculat a la correlació

**Defecte de branca corregit a #918:** la petició de resolució es protegeix amb un `UUID_EVENT` derivat del `REQUEST_ID` i un `fingerprint` del comandament. L'empremta anterior incorporava item, versió, acció, motiu i actor, però no `CORRELATION_ID`. Una petició reusada amb el mateix REQUEST_ID i diferent correlació podia reutilitzar un rebut històric de l'expedient equivocat.

Ara el fingerprint també inclou `actor.correlation_id`. El mateix REQUEST_ID amb correlació diferent provoca conflicte, sense nova lectura WEB ni segona reparació. Es conserva la idempotència per a la petició idèntica. Prova negativa nova al runner `sif/tests/run-uc053-workflow-no-db.php`. **SUPERADA PER aquesta correcció** l'afirmació implícita que REQUEST_ID per si sol ja preservava la correlació. El canvi és de branca i no constitueix una migració de rebuts de dades desplegades; **proves del nou HEAD no executades** (aïllament, MySQL i E2E pendents).


## Addenda 21/10/2026 — UC053-RECEIPT-ENVELOPE-01: comprovant terminal idempotent verificat

El retorn idempotent recuperava l'event per UUID_EVENT i comprovava la coincidència del fingerprint, però confiava en els camps restants del rebut sense tornar-ne a comprovar l'estructura. Una resposta desplaçada, corrompuda o amb after_hash incompatible podia ser retornada com a terminal.

**Correcció publicada a la PR #918:** abans de retornar un rebut, el servei exigeix identitat de l'event, UUID_ITEM, versió, acció, motiu, actor_id, REQUEST_ID, CORRELATION_ID, estat terminal RESOLVED/PENDING, response.uuid_item, response.resolution_status i coincidència de response.version amb after_hash. Qualsevol contradicció falla amb conflicte, sense cap lectura ni reparació WEB nova. Es manté la semàntica del rebut històric encara que l'item hagi estat revalidat posteriorment.

**Regressions noves:** sif/tests/run-uc053-workflow-no-db.php comprova hash manipulat, UUID d'item aliè, resultat terminal divergent i correlació aliena, i cap lectura addicional en la denegació. **SUPERADA PER aquesta correcció** només la confiança implícita en l'envolupant d'un rebut coherent pel fingerprint però incomplet en altres camps. El runner PHP complet encara NO EXECUTAT al HEAD actual; sense MySQL/CI/merge/desplegament.


### Reforç del rebut terminal — item_state autoconsistent (21/10/2026)

El mateix control UC053-RECEIPT-ENVELOPE-01 s'amplia per no acceptar una versió de resposta i after_hash alterades conjuntament. El servei comprova que l'item_state immutable existeix, que la seva version coincideix amb el hash canònic de tot l'item_state (excloent el camp version), que UUID_ITEM i RESOLUTION_STATUS són els del comandament i que response.version i after_hash són la mateixa versió. S'afegeixen dues regressions de manipulació: versió de l'estat substituïda per un hash fictici repetit a la resposta i absència total d'item_state. El reintent continua sense tornar a executar reparacions WEB.

Els tests nous encara han de passar el runner PHP complet; aquest document no converteix cap CI fallida o no executada en PASS. No s'afirma signatura criptogràfica externa del journal, que continua sota integritat i permisos de la BD SIF.


## Addenda 21/10/2026 — UC053-REPLAY-IMMUTABLE-ANCHOR-02

**Correcció a la PR propietària #918, no integrada:** el guard del rebut terminal comprova també els camps **immutables d'origen** amb l'item vigent del ledger SIF, mitjançant `LegacyDivergenceStore::item()` sota el lock per item. Abans, un rebut internament resegellat amb `item_state.version`, `response.version` i `after_hash` compatibles, però amb `scope` o `uuid_run` alterats, superava la comprovació d'envolupant sense confrontar-se amb el frozen item d'UC-082. Ara exigeix `contract`, `uuid_run`, `base_evidence_hash`, `scope`, `target` i `diagnostic` idèntics als de l'item immutable; no compara `resolution_status` actual, per preservar rebuts històrics legítims després de revalidacions posteriors. **No rellegeix WEB ni executa cap recuperació** durant el replay.

Regressions afegides al runner de workflow existent: rebut amb `scope.enrollment_ids` resegellat i rebut amb `uuid_run` aliè també resegellat. Tots dos han de donar conflicte sense incrementar el comptador de lectures del lector de dues fonts. **SUPERADA PER** aquesta validació l'afirmació que el hash autoconsistent de l'event ja n'assegurava per si sol l'ancoratge a UC-082. **NO EXECUTAT al HEAD d'aquest increment:** PHP complet, MySQL, E2E i integració #992; són regressions versionades, no PASS.


### Regressió UC053-HISTORIC-RECEIPT-REPLAY-03 (21/10/2026)

Afegit al runner existent `sif/tests/run-uc053-workflow-no-db.php`: després d'un `RECHECK` que deixa `RESOLVED`, una petició posterior diferent detecta un desacord i deixa l'item en `PENDING`. El replay de la **petició original**, amb la seva identitat, hash i correlació, ha de retornar el rebut històric `RESOLVED` amb `idempotency_reused=true`, però sense efectuar lectures WEB noves ni presentar-lo com a estat vigent. Això comprova la compatibilitat funcional del nou ancoratge immutable amb la revalidació posterior. El test queda documentat i **encara NO EXECUTAT** al HEAD actual; sense declarar GO.


## UC053-REPLAY-LOCAL-2026-10-21 — proves PHP reals del codi candidat (sense MySQL)

La continuació de la branca propietària #918 incorpora i **ha executat** tres runners nous amb PHP 8.4.24 sobre bytes de codi PHP exactament coincidents amb els blobs publicats a GitHub (`git hash-object`). No s'han executat migracions ni accés de xarxa d'aplicació:

| Runner a `sif/tests/` | Resultat | Frontera |
| --- | --- | --- |
| `run-uc053-replay-frozen-isolated-no-db.php` | **16 PASS / 0 FAIL** | Servei real; inspector i repositori/lector en memòria; empremtes i reintents |
| `run-uc053-frozen-ledger-isolated-no-db.php` | **13 PASS / 0 FAIL** | Repositori real; PDO/PDOStatement dobles; integritat UC-082 i audit terminal |
| `run-uc053-operational-flow-isolated-no-db.php` | **20 PASS / 0 FAIL** | Servei i repositori reals; PDO i inspector dobles; intent, terminal, RECHECK, RECOVER_SUMMARY i fallada post-WEB |

**Total de les tres suites actuals: 49 PASS / 0 FAIL**, sense barrejar-hi les 22 proves del classificador pur i les 7 comprovacions d'identitat històriques d'un altre tall. `php -l` dels fitxers de servei, repositori i runners exactes: PASS.

Els 8 casos addicionals de la darrera suite inclouen una recuperació de resum delegada una sola vegada, dues relectures noves, reintent idempotent sense segona projecció i **fallada terminal SIF simulada després de la mutació externa WEB**, amb rollback de l'intent terminal, conservació de `REQUESTED`, item `PENDING` i posterior `RESOLVED` després de reconsultar. Això **NO** demostra que un servidor MySQL real garanteixi els mateixos bloquejos o transaccions distribuïdes.

Evidències exactes: [replay 16](../../05-proves-i-evidencies/UC-053/2026-10-21-replay-exact-service-php84.json), [ledger 13](../../05-proves-i-evidencies/UC-053/2026-10-21-frozen-ledger-pdo-php84.json), [operació i recuperació 20](../../05-proves-i-evidencies/UC-053/2026-10-21-operational-flow-isolated-php84.json). L'evidència del runner anterior de 12 PASS queda **SUPERADA PER** la nova execució 20 PASS només pel que fa a la cobertura ampliada; no es reescriu l'històric.

**Encara NO EXECUTAT:** runners originals complets de la PR #918; test apilat de #1021; MySQL/InnoDB, grants, dues connexions reals, bloquejos i crashes reals; dependències compostes #992/#946/#1027; PRE/PROD, HTTP, notificacions i E2E. **DESENVOLUPAMENT DEL SUBRECORREGUT PER ITEM A #918:** funcionalment codificat, amb prova local focalitzada; **UC-053 global PARCIAL / NO-GO**. La política de reconciliació fiscal/econòmica complexa continua pendent i no s'autoritza cap merge, SQL/DDL, flags, FTP o desplegament.


## Addenda 22/10/2026 — UC053-TERMINAL-PHYSICAL-01 i UC053-JOURNAL-RETRY-01

**Dues correccions implementades en la mateixa PR #918, sense fusió.** El lector `PdoLegacyDivergenceStore::item()` denega `RESOLUTION_STATUS=RESOLVED` sense event terminal immutable UC-053. Quan existeix l'event, en verifica el `result`, `uuid_item` i la resposta JSON, i compara `UUID_EVENT`, `RESOURCE_ID`, `RESULT` i `AFTER_HASH` amb les columnes físiques llegides de `sif_audit_event`. Això no converteix el JSON en una signatura criptogràfica independent ni altera `DIFFERENCE_JSON` o cap registre fiscal. Commits `d2bf9f76` i `00140275`; els dobles PDO dels tres runners corresponents s'han actualitzat als camps físics, amb nous casos negatius, en `5268ac08`, `5a1d478d` i `84e841a1`. **Execució PHP del nou repositori/runner PDO pendent**.

La classificació `LegacyVersionedSummaryEvidence` anterior considerava `SUMMARY_VERSIONED_MISSING` una projecció sense estat WEB encara que ja existís a SIF un journal `PENDING`, `RETRY` o `REVIEW_REQUIRED` d'aquella factura. **SUPERADA PER** `104a6863`: qualsevol journal existent que no sigui `VERIFIED/SUPERSEDED` es classifica `SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED`; UC-053 no delega cegament una segona projecció `RECOVER_SUMMARY`. L'estat verificat que ha perdut WEB continua `SUMMARY_VERSIONED_STATE_LOST` i no es reescriu. Els tres runners de regressió estan a `d70ff1c1` i el **classificador pur real** (blobs Git verificats `dec47c5c` + `e30ed169`) ha executat **25 PASS / 0 FAIL**, PHP 8.4.24 i lint PASS. [Evidència exacta](../../05-proves-i-evidencies/UC-053/2026-10-22-versioned-journal-pending-php84.json).

**Limitació i titularitat:** la gestió de journal `RETRY/REVIEW_REQUIRED`, reobertura supervisada i migracions són propietat d'UC-047 #946, sense cap reparador competidor aquí; #992 continua propietària dels lots. Els tests complets de PDO/lector, locks MySQL, entorns i integració #992→#918→#946 segueixen **NO EXECUTATS** al nou SHA. Sense merge, rebase, DDL, FTP, flags ni desplegament.


### UC053-TERMINAL-PHYSICAL-01 · PROVA EXECUTADA el 22/10/2026

Els guards afegits al repositori `PdoLegacyDivergenceStore::item()` són comprovats amb **PHP 8.4.24 real** i PDO/PDOStatement dobles. Les fonts executades coincideixen exactament amb els blobs Git `0ea05b8de8b87949a3aa168d2b9307f8cb2e1d67` (repositori) i `cb886ac549ba8972dcd5e025d7c9a0200069cd72` (runner `run-uc053-frozen-ledger-isolated-no-db.php`), verificats amb `git hash-object`; `php -l` dels dos: PASS. Resultat del runner: **23 PASS / 0 FAIL**, exit 0. [Evidència reproduïble](../../05-proves-i-evidencies/UC-053/2026-10-22-terminal-physical-pdo-php84.json).

La prova inclou item marcat RESOLVED sense terminal, event amb resultat/UUID/response contradictoris i discrepàncies de les columnes físiques `UUID_EVENT`, `RESOURCE_ID`, `RESULT` i `AFTER_HASH`, amb recuperació correcta de l'event vàlid. **SUPERADA PER aquesta nova execució** la dada de 13 PASS del runner focal anterior, exclusivament per aquest mateix runner. El classificador pur de resum UC-047/053 també s'ha reexecutat en el nou SHA amb **25 PASS / 0 FAIL**, independentment. Les regressions restants dels runners grans (lector PDO complet, `run-uc053-workflow-no-db.php`) no han estat executades al HEAD actual; no es reetiqueten.

**NO EXECUTAT:** MySQL/InnoDB/locks reals, permisos i dades reals, transacció distribuïda, integració de les branques #992/#946/#1027, CI completa i PRE/PROD. El resultat és de **codi propi focalment provat en branca**, no acredita GO de la UC global ni autoritza merge/desplegament.


### Reexecució conjunt servei + PDO real amb dobles — 22/10/2026

L'actualització UC053-TERMINAL-PHYSICAL-01 ha fet necessari tornar a executar el subrecorregut `resolve()` sobre el nou `PdoLegacyDivergenceStore`, perquè els 20 PASS anteriors es basaven en un blob de repositori antic. He verificat de nou amb `git hash-object` els blobs `399b74bfe35fcd1be18b055e193f4e21d00b706d` (servei real), `0ea05b8de8b87949a3aa168d2b9307f8cb2e1d67` (repositori real) i `3ed15eb9669244d82cfcf274d6e123d9d359ae58` (runner propietari `run-uc053-operational-flow-isolated-no-db.php`). Amb PHP 8.4.24, lint PASS i **20 PASS / 0 FAIL**, inclòs RECOVER_SUMMARY i crash terminal simulat després de WEB, amb reintent sense duplicar projecció. [Evidència de l'execució exacta actual](../../05-proves-i-evidencies/UC-053/2026-10-22-operational-flow-current-pdo-php84.json).

Aquests resultats s'afegeixen a les dues proves **reexecutades en el nou codi** d'aquest 22/10: classificador versionat **25 PASS / 0 FAIL** i repositori frozen/terminal PDO **23 PASS / 0 FAIL**. No es reetiqueten com a executats al nou HEAD els altres contractes previs ni els tests d'entorn. Aquestes tres suites sumen **68 assertions PASS** però són acotades a codi i dobles; no confondre'n la suma amb acceptació de tota l'UC.

**PENDENT:** lector `PdoLegacyDivergenceSource` amb MySQL, inspector real en integració, lock/commit físic, connexions WEB-SIF, execució completa de #1021 i composició amb les PR #992/#946/#1027. El desenvolupament subrecorregut per item de #918 queda reforçat, però la UC global continua PARCIAL/NO-GO.
