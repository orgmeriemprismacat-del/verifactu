# UC-028 — Desenvolupament del recorregut complet de registre

**VIGÈNCIA — SUPERADA PER [dossier 07](07-tancament-desenvolupament-2026-10-28.md):** la proposta del repositori compartit ja s'ha publicat a #903 i el mateix hunk exacte és al commit de preparació de #1390. Els estats històrics de bloqueig d'aquest dossier corresponen al tall anterior.

**Traçabilitat:** `EXEC-UC028-DESENVOLUPAMENT-2026-10-28-02`.  
**Candidata:** [PR #1390](https://github.com/orgmeriemprismacat-del/verifactu/pull/1390).  
**Baseline canònica:** `ebc252d5fbe687741405b14262c1feddb821b272`.  
**Main reconsultat en la continuació:** `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`.
Es conserva la [primera comparació](../../05-proves-i-evidencies/UC-028/2026-10-28-development/main-refresh.json)
fins a `673c94ab332e6495ce823fa0c101b76b0896b46b` (6 commits / 28 fitxers UC128).
El [refresc posterior](../../05-proves-i-evidencies/UC-028/2026-10-28-development/main-refresh-producer-bindings.json)
afegeix 17 commits / 299 fitxers, principalment UC007/031/053. Les dependències
runtime concretes d'UC028 es conserven; l'allowlist PAY compartida passa de
1.291 a 1.294 entrades. El registre de decisions final es preserva íntegrament
amb l'entrada UC028. Aquell increment es va publicar sense rebase ni promoció del codi dels altres fronts.
**Darrer tall abans de publicar:** `d459ac45a1407994ea21a64aa3b97f054659518d`.
Els 4 commits / 26 fitxers posteriors són només documentació; cap runtime,
prova funcional ni manifest compartit canvia. El registre nou també es preserva.
[Comparació final](../../05-proves-i-evidencies/UC-028/2026-10-28-development/main-last-documentation-refresh.json).

**Estat històric SUPERAT PER dossier 07:** encara no qualificable com a DESENVOLUPAMENT COMPLET: queda una dependència de codi compartit reproduïda a main i al cap de #903. La candidata completa les peces pròpies i impedeix confirmar una sortida que després no puguin interpretar els altres consumidors. El README i l'evidència fixen el tall publicat.

## 1. Què es completa

L'auditoria inicial havia trobat un writer econòmic i consumidors especialitzats,
però no un recorregut general complet que acredités la sortida externa, vinculés
els diners al titular, mostrés una proposta, requerís confirmació, recuperés
un error i comuniqués el resultat. L'encàrrec posterior demana completar aquest
codi. El lot inicial de transacció i veto de Redsys manual es conserva; aquest
increment afegeix les peces operatives que faltaven.

El cas d'ús registra **un retorn extern ja executat**, amb 1–50 trams i N
factures/inscripcions. No executa un nou retorn bancari. Els imports i el
beneficiari procedeixen de prova signada independent; el servidor comprova
també els cobraments i la procedència monetària real que consta al SIF.
No converteix una compensació, un bo promocional, el nom d'un alumne o el
receptor fiscal en prova de caixa o de titularitat.

Les sortides després de traspàs o aplicació de saldo formen part del recorregut:
el [dossier 06](06-procedencia-monetaria-2026-10-28.md) descriu el seguiment fins
al cobrament arrel, els scopes de factura i els límits de dades històriques.
El lector específic pot acreditar-ne la cadena, però la confirmació d'un nou
REFUND_EXIT indirecte es rebutja atòmicament mentre el repositori compartit de
#903 no pugui reconèixer aquesta prova. Un crèdit monetari existent amb backing
indirecte pot consumir-se sense crear aquest REFUND_EXIT incompatible.

## 2. Codi integrat, candidata i altres fronts

| Estat | Peces |
| --- | --- |
| Integrat a main revisat | PaymentService/PaymentRepository, transaccions, claims, fons/procedència, saldo, HMAC, auditoria, outbox, transport i recuperació; consumidors de baixa/canvi/USOC. |
| Candidata #1390, lot inicial publicat | ManualRefundService i ManualRefundActionService corregits, prova transaccional i dossier d'auditoria. Commits `60fd0dfb0327c9bd87f3de52ece41fc8272b9556` i `bcdc79863596a875c174b8b6693b80ff78656a78`. |
| Candidata #1390, compleció | Font/custòdia/productor independent, workflow i journal, lector de procedència i sortides específiques, consum monetari de crèdit, API, Intranet, notificació/worker, manifests i proves. SHA final a l'evidència de publicació. |
| Altres branques, sense donar-les per integrades | #905 guard Redsys en baixa, #1295 liquidació UC-090 i auditoria pendent, #1338 ampliacions de tests, #903 repositori/serveis compartits. |
| Fora del contracte de registre | Ordre bancària automàtica, generació d'una factura nova, decisió fiscal i rectificativa, finalització acadèmica d'altres UC. No s'afegeixen per deducció. |

La nova ruta general no necessita fusionar #905 o #1295: no invoca
els seus executors ni proclama acabades aquelles UC. Els defectes concrets i
les proves requerides d'aquells consumidors continuen al dossier 01 i a les
seves dependències, sense implementació competidora en aquesta PR.
En canvi, la interoperabilitat de fons indirectes de #903 sí impedeix el
tancament global. És codi pendent, no una prova d'entorn ajornada.

## 3. Matriu de requisits i peces executables

| Requisit del recorregut | Implementació i comprovació |
| --- | --- |
| Font real independent, origen i destinatari vinculats | Productor offline `tools/uc028/`, EvidenceVerifier i EvidenceSource. Signatura de domini UC028, política per entorn/mètode/font, justificant amb hash; no secret de signatura a PAY. |
| Preparació privada i recuperable de l'evidència | CLI `import-refund-evidence.php`, write-once i identificador per contingut; check sense BD i intake auditat. |
| Operador i permisos | RefundRegistrationAccess, client HMAC, API; sessió/ACL, origen/CSRF, rols configurats, actor reconstruït al servidor. |
| Proposta completa i confirmació | RefundRegistrationRequest/Workflow/Journal; hash del pla i fonts, caducitat, actor/entorn, revisió explícita de la UI. |
| Una sortida amb N repartiments | Un PaymentService registerPaymentInTransaction; assignacions agregades per factura i trams individuals per fons/saldo; imports exactes. |
| Titular i consentiment | Atestació per origen i beneficiari; compareix amb el titular del crèdit quan participa. No dedueix propietari de factura/alumne. |
| Procedència directa o indirecta | Lector i writer específics UC028; cobraments CHARGE, scopes, transferències, compensació monetària i consum històric. La confirmació de REFUND_EXIT indirecte té dependència de compatibilitat #903; vegeu dossier 06. |
| Retorn d'un saldo monetari | CreditConsumer bloqueja i consumeix el saldo dins el commit; no duplica la sortida ja registrada en crear el crèdit. |
| Productors CourseChange/Cancellation ordinaris | Dos lectors de només lectura reconcilien cas/decisió/event/efectes/fiscalitat; scopes virtuals sustentats per fonts reals i dret signat sobre la UUID de crèdit. No canvien els productors ni converteixen el receptor fiscal en titular. |
| Estabilitat de fonts després del commit | `source_binding_hashes` fixa cada binding consumit al cas COMPLETED; replay/status/queue i compositor comparen de nou la mateixa font. Alteració implica conflicte, sense repetir efectes ni perdre el UUID durable. |
| Idempotència i referències externes | Identitat de cas estable; claims canòniques; comparació estricta de moviment, data, import, banc, referència, destinatari i pla. |
| Atomicitat i errors | Gateway/TransactionRunner + callback afterPersist, verificació de lectures/escriptures i rollback si manca qualsevol tram, procedència, journal o terminal. |
| ACK perdut i consulta | refund_status, comprovació del resultat persistent i UI que conserva case_id; cap clau econòmica nova ni repetició automàtica. |
| Comunicació recuperable | Queue postcommit, contacte verificat, outbox estable, comprovació completa de resultat abans/després del claim, transport fora de la transacció i recuperació exclusiva del missatge. Vegeu dossier 04. |
| Rutes i dependències empaquetables | Overlay additiu PAY/Intranet; fitxers públics/privats distingits, dependències canòniques amb blobs i eina independent exclosa. |
| Documentació i històric | Dossiers 03–06, registre d'execució, README vigent i referències SUPERADA PER acotades; 01/02 es conserven. |

La [matriu detallada de consolidació](02-matriu-consolidacio-2026-10-28.md)
conserva la comparació original/codi-drive. El manifest de desenvolupament
enumera individualment cada fitxer nou/adaptat, dependència, procedència i
hash. «Nou canònic» significa adaptació del contracte revalidat, no còpia del
writer fiscal antic ni desenvolupament ocult en codi-drive.

## 4. Recorregut transaccional i persistència

```mermaid
flowchart TD
    A["Font independent i justificant"] --> B["Custòdia verificada"]
    B --> C["Operador: proposta i confirmació"]
    C --> D["Rellegir prova i procedència"]
    D --> E{"Coherent i disponible?"}
    E -->|No| F["Rebuig auditat; nova revisió"]
    E -->|Sí| G["Commit únic: REFUND, trams, cas i terminal"]
    G --> H["Resultat financer COMPLETED"]
    H --> I["Transacció posterior: outbox"]
    I --> J{"Contacte i transport"}
    J -->|Pendents| K["Recuperar només comunicació"]
    J -->|Acceptat| L["Notificació registrada"]
    H --> M["Consulta del mateix cas després d'ACK perdut"]
```

El cas és un journal append-only a `sif_audit_event`, amb resource
`REFUND_REGISTRATION_CASE`, schema, hash i snapshot. No es crea un ledger
financer paral·lel ni una migració per al cas. `GET_LOCK` serialitza el cas;
les files de factures, pagaments, fons i crèdit s'inspeccionen amb locks dins
la transacció. Prepare/execute/SQLSTATE, ACK de commit i alliberament de lock
no confirmats no es converteixen en èxit econòmic inventat.

El gateway persisteix REQUESTED abans de permisos/validació de l'ordre
autenticada. La confirmació comparteix transacció amb:

- `payment_transaction`: un REFUND CONFIRMED.
- `payment_allocation`: una assignació INVOICE_REFUND agregada per factura.
- `payment_external_receipt_claim`: identitats externes verificades.
- `enrollment_fund_movement` i `enrollment_fund_movement_provenance`: sortides
  dels trams que encara són fons atribuïts, amb procedència monetària exacta.
- `credit_balance`: només consum del dret monetari existent quan correspon,
  amb event immutable `REFUND_CREDIT_CONSUMPTION`.
- `sif_audit_event`, `operational_event` i el terminal de `payment_action_event`.

Una fallada del segon tram desfà també el primer i el REFUND; una fallada de
comunicació després del commit conserva l'economia i permet reprendre la fase
pendent. La projecció `factura.ESTAT_COBRAMENT` és econòmica; no s'alteren
número, línies fiscals, hash o registre AEAT.

## 5. Recuperació, privacitat i límits de confiança

La mateixa identitat externa no pot originar un segon pagament perquè canviï
la petició HTTP, l'actor, la clau manual o el botó que s'ha premut. Una nova
petició de transport té REQUEST_ID propi però conserva case_id i el retorn.
Una prova alterada, un pla parcial, una altra destinació o un altre consentiment
no es tracten com un replay equivalent.

La resposta pública té una allowlist de camps. No retorna el document
signat, la clau de referència bancària manual històrica ni el changeset intern
de l'auditoria. Mostra referències i titular emmascarats on correspon; els
missatges de correu no inclouen factures, identitats o dades d'altres participants.
Els justificants no són accessibles per URL.

`refund_status` conserva el resultat financer verificat quan el fitxer extern
actual falta o una clau s'ha revocat. Marca explícitament UNAVAILABLE/REVIEW;
no afirma que la destinació s'hagi revalidat. La UI conserva UUID/cas i impedeix
confirmar o notificar fins que s'hagi resolt la causa.

La prova externa acredita el que declara la font autoritzada. La veracitat
del document bancari i la seva verificació operativa no poden certificar-se
amb fixtures o una signatura generada pel mateix test. Les proves locals
comproven que el codi imposa aquesta frontera i rebutja contradiccions.

## 6. Proves i correccions reproduïdes

[Evidència executable, recompte final, logs i manifest](../../05-proves-i-evidencies/UC-028/2026-10-28-development/README.md).
Es diferencien quatre nivells: revisió estàtica i esquema, PHP productiu amb
PDO/transport simulats, navegador/HTTP loopback amb sessió/SIF sintètics i
proves d'entorn encara no executades.

Defectes de composició detectats i corregits durant el desenvolupament:

- El format minúscul de l'ambient signat i el format majúscul d'auditoria
  impedien el wiring real. La prova font/verificador/workflow usa tots tres
  components reals i conserva intacte el document signat.
- Una signatura correcta podia declarar `verified_at` anterior a `settled_at`;
  ara es rebutja i es conserva una regressió negativa signada.
- Un replay manual històric podia exposar la referència bancària a través de
  la seva clau. L'output públic es limita a la identitat opaca del registre.
- La UI confonia un èxit financer amb evidència actual no disponible amb una
  resposta malformada. Ara manté l'èxit i representa l'estat de revisió.
- Una font de procedència amb ID igual o posterior al consumidor no és origen
  vàlid. La verificació de cronologia i les regressions cobreixen aquest cas.
- Les referències de contacte signades amb Unicode eren acceptades per la
  font però rebutjades pel consumidor. Ara tots dos apliquen el mateix text
  opac, amb límits i controls.
- La primera versió del compositor amb comprovació de procedència encara
  permetia el transport si es canviaven metadades del rebut, assignacions o
  claims. Quatre regressions ho van reproduir; el compositor ara reutilitza
  `Workflow::verifyCompletedResult` dins una transacció de lectura confirmada.
  L'evidència conserva l'intent intermedi 36 PASS / 4 FAIL i el candidat
  corregit 40 PASS / 0 FAIL; no atribueix aquest baseline al commit inicial.

La revisió també va identificar els orígens indirectes i el productor absent
com a **feina de codi**, no com a simples proves d'entorn ajornades. El productor
i el lector monetari s'han implementat. La nova sortida indirecta segueix
bloquejada per la dependència compartida comprovada; no es dona per resolta
perquè el lector o la prova aïllada siguin correctes.

## 7. Dependències i passos posteriors

L'entorn està pendent a [#1396](https://github.com/orgmeriemprismacat-del/verifactu/issues/1396):
versions/schema/permisos efectius, dues connexions, locks i deadlocks,
font/identitats/consentiments reals, HTTP entre hosts, QA SMTP i errors de xarxa.
No s'han executat migracions, activat flags, mogut diners, enviat correus reals,
fet FTP, desplegat ni fusionat.

Els fronts aliens continuen identificats amb el seu SHA. #905 ha de resoldre
el guard del seu executor de baixa; #1295 ha de resoldre el gateway de la seva
liquidació tardana; la retirada acadèmica/comunicació USOC és del seu procés.
La qualificació de desenvolupament d'UC-028 no tanca aquells casos d'ús ni
converteix el seu codi de branca en implementació integrada.

La CI remota es descriu pel resultat i els passos efectivament executats.
El patró històric de jobs amb `steps=[]` no és un PASS ni es resol amb
reexecucions repetides sense runner. La publicació final fixa el SHA sobre el
qual s'han de reprendre les verificacions quan s'autoritzi l'entorn.

## 8. Bloqueig de codi reproduït i frontera de propietat

Fitxer: `sif/src/Repository/EnrollmentFundMovementRepository.php`. Main té blob
`2f11eb5ad5c4a9cbc4e9aa67749afb0614e7a3d5`; #903, head
`34b1f6907ce37698620e2a2b7a8b9590fe3537fe`, té blob
`dba44f416f728ae7948878738a4a38b66056f0d8`. Tots dos recorren els consumidors
anteriors de la inscripció i rebutgen una aresta REFUND_EXIT que consumeixi
INTERNAL_TRANSFER o COMPENSATION_ALLOCATION, encara que UC028 hagi comprovat
el seu origen monetari i titular.

Reproducció concreta: traspàs de 100, retorn acreditat de 10 i creació posterior
de saldo pels 90 restants. El writer compartit rebutja el retorn anterior amb
409. El control equivalent amb font EXTERNAL_ALLOCATION passa. La prova usa
la classe real i PDO simulat; no certifica MySQL. La transacció del consumidor
es desfà i no deixa crèdit parcial.

Per evitar crear dades incompatibles, UC028 invoca el replay real del
repositori compartit abans del commit, amb els mateixos IDs i imports. Si
falla, es desfan REFUND, trams, journal i terminal d'èxit. No hi ha flag que
converteixi aquest guard en una compatibilitat fictícia.

La instrucció de la responsable de no crear una implementació competidora
en fitxers d'una altra PR impedeix alterar aquest repositori dins de #1390.
La dependència es conserva a [#739](https://github.com/orgmeriemprismacat-del/verifactu/issues/739)
i al dossier 06, amb prova delegable i proposta acotada per al seu owner.
No s'ha substituït el repositori per una còpia, modificat el tipus del moviment
per esquivar el guard ni creat un saldo intermedi fictici.

La proposta revisada `tools/uc028/owner-handoff-903-main.patch` aplica el mateix
hunk mínim a la versió actual de main, preservant-ne el filtre per factura.
L'adjunt anterior contra el head owner queda com a històric: copiar sencer el
fitxer més antic de #903 perdria millores de main. Ambdues són propostes en
còpies temporals, no canvis aplicats al repositori compartit.

Existeix una limitació diferent: `CREDIT_CREATE` amb scope no reconeix el
traspàs ordinari sense `DESTINATION_UUID_FACTURA`, fins i tot sense cap REFUND
anterior. El lector nou resol aquest vincle per UC028; el hunk de REFUND no
modifica aquella política d'altres consumidors. La prova separada, el fitxer
i la dependència es conserven al dossier 06. Tampoc s'anul·len els guards
fiscals de Cancellation ni es dedueix un destí que sigui absent o ambigu.


## 9. Reconciliació posterior de la branca amb main

El commit `6b3e204efff66a243cc79dfe8822a1bb3de6e5a1` va publicar els lectors,
verificació completa, proves i dossiers: 69/69 blobs nous rellegits de GitHub.
Després, GitHub va marcar la PR com a no fusionable davant els avenços de main.
S'ha preparat la branca sobre `main@d459ac45a1407994ea21a64aa3b97f054659518d`,
amb **un sol pare i els mateixos blobs de codi provats**. Es conserven tots els
fitxers aliens de main; només s'hi sobreposen els paths UC028 ja publicats i
els documents de la reconciliació. No és una fusió a main ni aplica el hunk de #903.

Els cinc commits anteriors continuen accessibles a
`archive/uc028-pre-main-20261028-6b3e204`. [Inventari i límit de la reconciliació](../../05-proves-i-evidencies/UC-028/2026-10-28-development/branch-main-reconciliation.json).
El SHA nou, preservació dels blobs i resultat de CI es fixen a la PR. No es
repeteixen proves funcionals sobre codi idèntic; la comparació de dependències
forma part de la revisió. No hi ha desplegament, DDL ni activació.
