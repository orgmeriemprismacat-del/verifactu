# UC-090 — Continuació implementació: conciliació i elecció durable (24/10/2026)

**PR:** #1295, DRAFT. **Tall de base de branca:** main `62755589d449ea8ba2ce49a43f37bf2987e4bd74`; nova consulta `main@0393b9b277791c08b3c16e25749151492b6e775a`, amb 13 commits per davant i sense rebase o merge en aquesta sessió. **Decisió expressa:** DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.

## Canvi executat en codi font, sense solapar els owners

1. `LateDiscountSettlementPreview`: calcula reducció, deute encara pendent i possible superàvit segons dades comercials congelades i cobraments **assignats per línia**. Exigeix identificador únic, ID_INSC, pagador, imports decimals exactes; resta reemborsaments/saldos **ja aplicats**; rebutja excessos no reconciliables, valors negatius, quanties contradictòries i qualsevol retorn implícit. Manté pagadors separats en PACK/GRUP. Resultat sempre `REVIEW_REQUIRED` i `financial_effect_authorized=false`.
2. `LateDiscountChoiceJournal`: prepara un journal SQL de dos estats (`AWAITING_CHOICE` i `CHOICE_RECORDED_PENDING_SETTLEMENT`) amb clau d'origen i pagador, fingerprint de la instantània, import verificat, requestId, actor, modalitat, fingerprint de la resposta, data i protecció de replay contradictori. **Només funciona sota transacció propietat del caller**; reconsulta el cas, exigeix font reconciliada i exigeix un callback d'autorització del pagador. Reintents equivalents reutilitzen el resultat; diferents opcions/imports/actor/referència fallen tancat. Cap callback real WEB/SIF ni controlador HTTP connectat encara.
3. Fitxer `sif/database/migrations/2026_10_24_000090_uc090_late_discount_customer_choice.sql`: **DDL preparat com a codi font, no executat** en cap BD, sense permisos ni flags activats. Conté `UNIQUE(SOURCE_REF,PAYER_PARTY_KEY)`, requestId únic i checks de coherència d'estat. No traslladar a PROD sense revisió de la numeració migratòria, comprovació dels esquemes reals i autorització.
4. Els nous serveis SIF no criden les rutes de UC-074, UC-028/029/105, ni els escriptors WEB/Intranet, ni `payment_action_event`. No hi ha `REFUND`, saldo, factura, DS_ORDER o correu creat per aquests canvis.

## Contracte del proveïdor encara absent

El callback de confiança `readLockedReconciledCase(PDO,caseId,sourceRef,payerKey)` **no** és una variable del navegador: l'ha d'implementar un servei nou o el front propietari que rellegeixi factura original/rectificatives, línies, cobertura fiscal, `payment_transaction`, `payment_allocation`, moviments per inscripció, sortides bancàries confirmades, crèdits previs i pagador real. Ha de prendre els locks compatibles amb el writer de cobrament i calcular el fingerprint de l'**estat econòmic vigent**. La conciliació purament aritmètica no autoritza cap dret per si sola. Si BD WEB i BD SIF no comparteixen transacció, cal contracte verificable de versions, journal d'etapes i reconciliació; no afirmar atomicitat inter-BD.

El callback `authorizePayer(PDO,caseId,actorId,payerKey)` ha de resoldre autenticació efectiva, rol, abast i poder de representació, inclosa una empresa pagadora d'un GRUP. Mai acceptar un booleà `consent=true` procedent del POST com a prova. Cal persistir evidència d'elecció i avís al client amb outbox postcommit, sense bytes de justificants.

**Governança:** aquesta PR no altera #1296 (UC-074 classificador i política fiscal), #1292 (UC-020), #1098 (UC-116), ni #1290/#1099 (GRUP), ni els punts WEB/UC-014/UC-112 d'accés al pagament. Els owners han de validar i integrar els canvis en rutes compartides. La norma prepagament no queda implementada només perquè aquesta classe existeixi.

## Proves executades en aquesta sessió

| Prova | Evidència | Resultat |
| --- | --- | --- |
| `LateDiscountSettlementPreviewPureTest.php` | PHP 8.4.24, sense DB; 26 casos: fraccions, pagament complet, saldo ja aplicat, pagador empresa, PACK/GRUP, inputs malformats | **26 PASS / 0 FAIL** |
| `LateDiscountChoiceJournalFakePdoTest.php` | PHP 8.4.24, PDO simulat; 25 casos: tx obligatòria, replay, autorització del pagador, canvi de snapshot, concurrència simulada i no-effect | **25 PASS / 0 FAIL** |
| `php -l` dels quatre PHP nous | CLI local, blobs exactes a GitHub | **4 PASS** |
| Comprovació de blobs Git | Local `git hash-object` = GitHub per als cinc fitxers nous | **5/5 PASS** |
| Integració MySQL 8 / locks / migra DDL | No executada; no hi ha PDO_MYSQL al contenidor de prova | **NO EXECUTAT** |
| E2E WEB / SIF / Intranet / Redsys / AEAT / correus | No executat; fora del lot i sense host verificat | **NO EXECUTAT** |

**Limitació de fake-PDO:** reprodueix el contracte de consultes i estats, però **no** demostra transaccions/locks/contraints ni integritat SQL reals. La prova no certifica idempotència concurrent física.

## Pendents per acabar el desenvolupament UC-090

- Productor d'un expedient tardà amb vincle a UC-116/019/020 i normes de retroactivitat confirmades; preservar l'aprovació comercial sense concedir dret a importar valors arbitràriament.
- Lector econòmic autoritatiu amb locks SIF/WEB, snapshot de pagador i assignacions de múltiples pagaments/factures, proves reals MySQL.
- Classificació fiscal UC-074 amb decisió aprovable/recuperable i rectificativa si correspon, sota validació fiscal; **#1296 és propietària del classificador**.
- Frontera Intranet/portal per **preguntar al pagador** i rebre la resposta amb token, titularitat/representació i CSRF/HMAC, modalitat sense default i audit log + outbox postcommit. No enviar cap comunicació sense autorització.
- Executor final que **després** de la classificació i de l'elecció cridi les UC-028/029/105 amb idempotència i prova de sortida bancària o crèdit, gestionant checkpoints d'error; no utilitzar `LateDiscountChoiceJournal` com a substitut del `payment_action_event`.
- Revalidació contra HEAD de main actual i PRs simultànies, SQL migratòria numerada, CI/proves MySQL/HTTP/E2E, permís explícit d'aplicar DDL, cutover i desplegament.

**Estat:** codi de càlcul i journal implementat en branca, amb proves locals acotades; **desenvolupament UC-090 global INCOMPLET**. No s'ha fet cap merge, FTP, migració física, configuració, cobrament, devolució, saldo ni SMTP.

**Revalidació posterior del mateix lot (fail-closed):** davant PDO `prepare/execute` que retorna `false`, el servei ara falla explícitament en comptes de continuar. Test fake-PDO ampliat a **25 PASS / 0 FAIL**; tant el codi com la prova tenen nous SHA documentats a l'evidència. `main@175bb506144a2b13223f310a83e5a79e8eb4536f` contrastat posteriorment: els paths avançats des del baseline no se solapen amb els 17 paths UC-090, però la branca encara no s'ha rebasat ni fusionat.
