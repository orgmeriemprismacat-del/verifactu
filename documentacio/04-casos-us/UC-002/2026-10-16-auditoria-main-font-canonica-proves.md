# UC-002 — Auditoria nova de main i correcció de la font canònica de les proves

**Data:** 16/10/2026 · **UC:** 002 — cobrament d'una factura existent.  
**Tall immutable de lectura:** `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`.  
**Intervenció pròpia:** únicament `sif/tests/Unit/SifPaymentWorkspaceTest.php`, el nou runner no destructiu `sif/tests/run-uc002-canonical-workspace-offline.php` i aquest dossier.  
**Dictamen:** implementació global **PARCIAL / NO-GO**; cap cutover, merge, desplegament, FTP, migració, activació de flags, correu ni escriptura en dades d'entorn.

## Contracte i fonts revisades

S'han consultat `AGENTS.md` (blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`), el registre de decisions de main, el protocol DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01/03/05, el README principal i els de SIF i INTRANET, els dossiers 00–09 i els de reconciliació de l'11–13/10, les PR #657/#651/#626/#821 integrades, les fonts #215/#242/#543 retirades administrativament, la candidata **#903 oberta**, i les dependències #929/#911/#969/#946. Els issues #738/#751 continuen oberts. Una PR o un document en branca no és una font integrada a main. No s'aprova cap regla fiscal/comercial nova.

Regla vigent: la factura emesa conserva la identitat i l'import; el cobrament és un moviment SIF, no un `UPDATE factura`. Només cobraments confirmats incrementen saldo; referències externes estables i payload idempotent han de conservar un únic UUID_PAYMENT, amb import i atribució originals, o retornar conflicte. Un rebut superior al pendent no s'imputa silenciosament; devolucions, compensacions, reclamacions, TPV, fraccions i famílies fiscals especials són rutes dedicades. Les regles de descompte/fraccionament aprovades no autoritzen un repartiment aproximat ni la reemissió d'una factura prèvia. Excepcions fiscals: **PENDENT VALIDACIÓ FISCAL** quan correspongui.

## Recorregut contrastat sobre main (codi, no producció)

1. **Origen/consumidors.** `intranet/alumnes-pagaments.php` inicia amb **503 incondicional** abans de sessió, i `intranet/ajax/alumnes/efectuarPagament.php` també ho fa abans d'importar serveis o mutar. Les rutes canòniques de cerca `ajax/alumnes/buscarInfomacioPagament.php` i detall `mostrarModalInfoPag.php` no són al main llegit; existeixen només a #903, també bloquejades en 503. La presència de JS/CSS del workspace a main no el fa servible.
2. **Ruta preparada rere la barrera.** POST JSON, sessió i edició, comprovació de mateix origen i CSRF, actor/rol autenticat, consulta signada de factura SIF i vista de `SifPaymentWorkspace`, després decisió per import, família, operació i mètode. Aquest codi no ha estat exercitat per una petició real després del 503. A main, un 2xx ambigu i una relectura fallida poden donar una resposta de mutació enganyosa: #903 ja porta el correctiu de reconeixement `ok=true` + UUID i recuperació sense repetir el cobrament; **no duplicar aquí**.
3. **Registre SIF canònic.** `sif/public/api/payments/register.php` és una API POST signada i amb rol: exclou REFUND, TPV/REDSYS, compensació i CLAIM_PAYMENT; exigeix referència externa de MANUAL/TRANSFERENCIA. `PaymentActionGateway` agrupa crida a `PaymentService::registerPaymentInTransaction`, `payment_transaction`, `payment_allocation`, claims externs `payment_external_receipt_claim`, atribució a `enrollment_fund_movement` quan és validable, i `payment_action_event`. El gateway/serveis preserven els guards de saldo, rebuts mixtos i savepoints integrats a #657/#651. Cal verificar l'atomicitat global amb MySQL 8; la simple existència de les classes no la prova.
4. **Resultat/recuperació.** Repetir el mateix rebut amb una clau nova no ha de crear segon CHARGE; contradiccions de referència/import/assignació → conflicte i investigació. Un error de xarxa després de commit exigeix consultar l'UUID/referència abans de cap reintent. #903 implementa acusament estricte, relectura i projector WEB postcommit per lots, amb CLI privada de recuperació, però **encara no és main**. El projector no ha de convertir una fallada WEB en un nou cobrament; falten MySQL/concurrència i compatibilitat d'altres variants.
5. **Documents i notificacions.** Aquest recorregut registra pagament sobre factura ja emesa, no crea automàticament una factura/PDF/QR nou. L'outbox de notificació manual/modal està **pendent**: `CoursePaymentNotificationService` de main exigeix `DS_ORDER` i està sota la propietat de #969; inventar DS_ORDER Redsys o confondre el correu d'observacions amb un rebut seria incorrecte. #946 porta altres peces del resum/journal WEB en branca.
6. **Consumidor de consulta informació.** `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` encara té `guardarPagamentInfo('save'/'save-send')` i AJAX GET. `intranet/` no conté aquí el shell canònic complet d'aquest modal. Els dos endpoints `guardarDadesPagament_ConsultaInformacio.php` i `guardarEnviarDadesPagament_ConsultaInformacio.php` són **410 incondicionals** a main. No reactivar-los: el cutover del consumidor, la funció d'observacions i els enviaments requereixen reconciliació amb #738/#751 i #969.

### Comparació amb els dos orígens (sense restauracions)

| Peça | Font i classificació comprovada | Acció |
| --- | --- | --- |
| `intranet/SifPaymentWorkspace.php` | A main i `codi-drive/intranet-actual/SifPaymentWorkspace.php` **mateix blob `06d007416e9bbb8e924ebd4006e7bc3d97d63867`**; la versió #903 és una adaptació posterior amb integritat de lectura | Preservar main; integrar només via #903 després de reconciliació |
| `sif/tests/Unit/SifPaymentWorkspaceTest.php` | Main `7c2d108121ab26ea32a9e82f26a20143c839256f` encara feia `require_once` de `codi-drive`, tot i que la classe canònica existeix | **Adaptat en aquesta PR** per carregar `intranet/` i exigir la ruta via ReflectionClass; no s'afirma que el futur #903 passi els tests |
| `intranet/ajax/alumnes/efectuarPagament.php` | Main adaptació POST/CSRF, però **503**; codi-drive `c8494ae641e924352e5cb92b81bfd1278761c659` POST sense el mateix CSRF; original `ff46d67acc3e3a85ccca76b13b9add6f3d55deb3` GET amb escriptura legacy | Adaptació més nova a **#903**, pendent de promoció; no restaurar GET ni duplicar l'endpoint |
| Cerca/detall de pagament | Codi-drive té els antecedents; rutes canòniques encara absents a main, implementades i 503 a #903 | **Pendent de promoció** per PR propietària |
| Dues rutes de guardar/guardar-enviar consulta | Main: blob `2baa1dd17eef3a195bd03bd4cc4998771526647d`, HTTP 410; original feia mutació legacy | **Substituïdes** amb retirada segura; consumidor encara pendent |
| `PaymentService` / `PaymentRepository` | Main: `7688c46987764e4b2bb23aaf5e269755c61aa20e` / `4071b452edd61bfe9c9f59756daf01061ef8c104`; guards i savepoints nous | **Ja consolidats**; no substituir per snapshots #215/#543 |
| Repartiment multiinscripció i projector WEB | Desenvolupat a #903, no a main; especial UC-023 a #929 | **En branca / pendent de promoció**, sense segona implementació |
| SMTP/notificació manual, modal d'alumne i variants fiscals especials | Cobertura repartida entre altres fronts o sense contracte verificat de punta a punta | **Pendent de determinar/integrar** amb les dependències esmentades |

**Diferència de blob ≠ defecte.** Les barreres 503/410, els guards nous i els camins POST/HMAC són canvis deliberats. No s'han modificat ni `original/` ni `codi-drive/`. Els dossiers històrics continuen vigents com a fotografies de les seves dates, sense promoció automàtica.

## Correcció executada en aquesta branca i proves

La suite general `sif/tests/run-tests.php` executa `TestDatabase::fresh()`; **no s'ha invocat** ni s'ha alterat. El nou `sif/tests/run-uc002-canonical-workspace-offline.php` només requereix l'autoload i el test de classe canònica, valida `ReflectionClass::getFileName()` i invoca els mètodes unit `test*`. No obre BD, no envia HTTP/SMTP i no modifica `payment_transaction`. Quan manca `mbstring`, surt **2 (infraestructura no executable)** abans de declarar cap cas unitari superat; si la font és incorrecta, surt **1 FAIL**.

- **PASS — verificació estàtica:** la ruta canònica i codi-drive a main són exactament el mateix blob avui, la prova original referenciava codi-drive una vegada; #903 modifica la classe en branca i **no** aquest fitxer de test. S'ha corregit el `require_once` i afegit una asserció de procedència.
- **PASS — prova executada del runner en fixture sintètica local:** PHP 8.4.24, `php -l` del runner sense errors; origen canònic → gate de procedència PASS / sortida 2 per `mbstring` absent; origen deliberadament erroni → sortida 1 FAIL esperada. Només valida el mecanisme del runner, **no** els 13 mètodes unit del repositori.
- **NO EXECUTAT:** els 13 tests reals de `SifPaymentWorkspaceTest`, ja que aquí no hi ha un checkout íntegre ni extensió `mbstring`. Reexecutar després d'integrar #903 i adaptar les fixtures a la nova integritat de lectura sense relaxar les defenses. També no executats: MySQL 8/concurrència/savepoints reals, HTTP autenticat després dels 503, DOM/Chrome, SMTP/outbox, PDF/QR, Redsys, AEAT, CI del cap nou, DEV/PRE/PROD. Els **406 PHP + 11 JS + 30 HTTP** de #903 són evidència **de la seva branca**, no proves repetides en aquesta auditoria.
- **Cap FAIL funcional nou acreditat**; el defecte de procedència era reproduïble per inspecció de codi, però no equival a un cobrament perdut/duplicat en un servidor real.

## Dependències i estat de sortida

- **#903 DRAFT**: única candidata del canal propi, repartiment/replay, projector WEB i ACK recuperable. Reconciliar-la amb el nou main abans de plantejar integració, respectant el seu 503 actual i la dependència **#929 UC-023**.
- **#911 UC-024**: exactitud de cèntims per reclamacions, també mantenint 503; no absorbir els seus tres executables aquí.
- **#969 notificacions CURS/manual**, **#946 resum documental WEB**, **#738/#751** deltes històrics i modal GET, altres variants UC-006/016/025/105: coordinació per fitxer i contracte, no solapaments.
- **Configuració posterior:** pins WEB–INTRA–PAY del mateix entorn, HMAC, `SIF_PAYMENT_WRITE_ROLES`, sessió/CSRF, separació de comptes/connexions WEB/SIF, grants, esquemes i triggers, referències històriques, outbox i canals de recuperació; comprovar-ho sense activar flags ni escriure dades de negoci en aquesta PR.

**SUPERADA PER aquest increment — només la manca d'acoblament canònic del test.** No se superen les conclusions històriques de NO-GO, el cutover parcial, les proves pendents ni la feina de les PR propietàries. **DOCUMENTAT i IMPLEMENTAT EN BRANCA** per a aquesta correcció acotada; **PROVAT** únicament runner/fixture indicats; **NO VERIFICAT en entorn, NO DESPLEGAT**. UC-002 **no acabada**.

## CI del commit publicat (verificació posterior)

Al primer HEAD publicat de la PR, `c9663690f8ddfec8923979a118de724548ed71f7`, GitHub ha creat 10 check-runs amb `conclusion=failure` en aproximadament dos segons. S'han interrogat explícitament els jobs `isolated-php-checks`, `pure-contracts` i `sif-tests`: `steps=[]` al lector de passos; per al run `38914785394`, `logs_url=null` i `steps=null` al lector de jobs. El log del job no era recuperable. **CI NO ACREDITADA, cap test executat per GitHub Actions en aquests tres jobs.** És una fallada de provisionament/abans de passos en aquestes evidències, no un FAIL funcional reproduït del UC-002 ni un PASS que es pugui atribuir al canvi. Altres jobs figuren en vermell i requereixen diagnòstic separat abans de qualsevol GO; no s'han modificat workflows d'altres fronts.

## Continuació de compatibilitat UC-002 — 17/10/2026

Main reconsultat `8e66340da13426a296a35e1fc04d853c82222223`, #903 DRAFT a `80410e219b638dfe75564a1b0a8ba005638804d0`. El test canònic carregava ja `intranet/SifPaymentWorkspace.php` a #1016, però les fixtures continuaven descrivint el contracte antic: moviments sense `ESTAT` i contextos `decide` sense `read_integrity`, `lines`, relacions de factura ni fonts exactes del fraccionament.

**Correcció de codi del test:** les tres files cronològiques ara són `CONFIRMED`; la vista conté `lines`; el context estàtic inclou `read_integrity=true`, saldo total i pendent coherents, línia `INSCRIPCIO` amb identitat fiscal, `resolved_relations`/`relations`, `payments=[]` i `installment_enrollment_ids=[10]`. El cas amb dues matrícules amplia tant `enrollment_ids` com el conjunt autoritzat de fraccions. **No** s'ha modificat cap codi de producció ni l'acceptació fail-closed de la #903; els 13 mètodes del test continuen vigents i la nova prova de procedència manté la ruta canònica.

**Revisió estàtica PASS**: reproduït el defecte de les fixtures per lectura de `projectInvoiceView`, `decide`, `ordinaryEnrollmentAttribution` i `buildPaymentPayload` al blob #903 `3ca894c5645e7876fd3c5f884b0a8aeb7f6b141f`; el diff del fitxer de tests només canvia les fixtures i conserva tots els 13 mètodes. **Proves natives PHP dels mètodes NO EXECUTADES en aquesta continuació**: no hi ha checkout íntegre ni `mbstring` disponible al PHP d'aquest entorn de treball; runner no destructiu segueix preparat. La CI de Github continua sense passos acreditats. Les proves a executar sobre l'arbre final #903+PR #1016 són `php sif/tests/run-uc002-canonical-workspace-offline.php` i, després, el conjunt del canal; no interpretar fitxers en dues PR com a main integrat. No merge/DDL/deploy/SMTP.

**SUPERADA PER aquesta actualització:** la fixture antiga incompatible amb la lectura `CONFIRMED` i l'atribució explícita. **NO SUPERADA:** l'acceptació PHP real, la composició de PR, el modal legacy, el 503 i els bloquejos MySQL/SIF/WEB/SMTP/entorn. Estat del UC-002 global: **PARCIAL**.

## Continuació 18/10/2026 — regressió de famílies especials

`main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`; PR #903 revisada a `b66eebd96d68d58030058f2279cd726e4b49629d`. El front funcional #903 ja ha implementat el guard de fonts fiscals especials i el projector de famílies F1 associat a #929; les seves proves en branca no són integració main. Aquest lot de #1016 **només** amplia el test canònic existent, amb tres mètodes nous, sense tocar el codi de producció ni competir amb els 16 casos PHP/11 JS del front funcional.

- `testSpecialFiscalFamiliesNeverUseGenericPaymentWriter`: PACK/GRUP/REGAL/USOC/empresa responsable es deriven al seu circuit, `mutation_allowed=false`, i no permeten `buildPaymentPayload` genèric, fins i tot quan l'import supera el pendent.
- `testUnrecognizedFiscalFamilyRequiresReviewBeforeCharging`: origen desconegut passa a `REVIEW_FISCAL_SOURCE`, sense cobrament.
- `testClaimRoutePrecedesOrdinaryOverpaymentDecision`: una reclamació supera la regla ordinària d'excés i deriva a UC-024 sense mutació genèrica.

**16 mètodes de prova al fitxer** (13 anteriors, tres nous). SHA del fitxer publicat: `6c2c659149f1de0687ebdb5b59e37073b7e9610b`. **PASS revisió estàtica:** correspondència d'actions/rutes amb `SifPaymentWorkspace::decide` de #903; **NO EXECUTAT:** PHP complet dels 16 mètodes, MySQL, E2E, CI acreditada i hosting. El runner offline existent continua no destructiu i carrega `intranet/SifPaymentWorkspace.php`. Cap merge, DDL, flags o desplegament.

**SUPERADA PER** aquesta ampliació: la manca de regressió canònica de derivació de famílies especials dins la suite de #1016. No se superen els 503/410, les dependències de #929/#946/#976 ni les validacions d'entorn.


## Reconciliació controlada amb main — 20/10/2026

**SUPERADA PARCIALMENT la situació de divergència de la branca respecte del main del 16/10;** es conserva l'històric d'aquella auditoria i el seu SHA com a evidència, sense reinterpretar-la com a prova d'entorn. Revalidació feta amb **main@2e896a69ed75921cf65d157b1264f8590341eec5** i HEAD previ **6cb7e9f65124cdbda8b50a52d4306bc3c5117430**, arxivat a `archive/uc002-1016-before-main-reconciliation-20261020`. Els tres fitxers d'aquesta PR s'han comparat amb el merge-base: els dos fitxers nous continuen absents a main i el fitxer `sif/tests/Unit/SifPaymentWorkspaceTest.php` conserva el blob ancestral `7c2d108121ab26ea32a9e82f26a20143c839256f`; **cap canvi concurrent de main en aquests paths**. Es traslladen els dos blobs PHP desenvolupats, sense alterar-ne els bytes, sobre l'arbre main.

Aquesta reconciliació **només verifica ascendència i absència de conflictes de fitxer**, no prova compatibilitat amb el codi futur de #903. El runner preserva el comportament de fail per origen incorrecte i NO EXECUTAT per falta de `mbstring`. No s'han executat aquí les 13 proves funcionals ni la suite destructiva, MySQL, HTTP o PRE/PROD. #903/#929/#1167/#1130 continuen fronts separats; cap merge a main, desplegament, flag, migració ni escriptura fiscal.
