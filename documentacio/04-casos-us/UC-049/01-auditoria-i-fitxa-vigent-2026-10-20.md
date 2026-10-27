> **ACTUALITZACIÓ DE PROVES:** els números PHP 64 / Node 17 de la continuació anterior **no són CI ni execució nativa verificada del runner sencer**. El runner s'ha reparat (classes `final`) i hi ha ara 41 comprovacions nadiues de nucli amb fonts exactes, 22 controls estructurals sobre GitHub, i zero passos a la CI. [Evidència corregida](04-correccio-runner-i-evidencies-2026-10-20.md). Aquesta addenda **SUPERA PARCIALMENT** les afirmacions anteriors sense reescriure l'històric.\n\n# UC-049 — Auditoria de codi, fitxa revalidada i recuperació (20/10/2026)

> **ADDENDA POSTAUDITORIA, MATEIX DIA — EN BRANCA #1188:** s'ha implementat ara [el preflight PHP executable amb comprovació del registre immutable ALTA i correu congelat i inspecció documental read-only](03-prevalidacio-documental-executable-2026-10-20.md). Els dos serveis nous + CLI són **nous en la branca, no a main**, i tornen `REVIEW_REQUIRED` / `send_allowed=false` sense escriure ni lliurar. 64 proves natives PHP i 17 estructurals Node executades en reconstrucció local exacta per als nous blobs i `PrivateDocumentStore`; cap MySQL/SMTP/entorn. Això **SUPERa PARCIALMENT** el punt G2 quant a preparació i verificació del document, però **no resol** el gateway, el dret fiscal del destinatari, el compositor d'una comunicació manual general, l'outbox ni el lliurament. Cap fitxer d'altres PR s'ha modificat.


> **Tall fixat:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Estat:** cobertura executable **PARCIAL i tipificada**, cap enviament general de factura/document/avís acreditat, **NO-GO** de tancament i d'activació. Aquest document constata font estàtica; no prova desplegament, permisos reals, migracions ni resultats de transport.

## 1. Abast, font de veritat i governança

UC-049 decideix **contingut, fet justificatiu, destinatari i document d'una comunicació concreta**. UC-058 és titular de **persistència, claim, intents, SMTP i conciliació**. La UC-055/078 és titular de PDF amb QR i custòdia; UC-080, de lectura autoritzada; UC-043, d'orquestració d'avisos; UC-079/123, dels canals/efectes fiscals o factura electrònica quan s'escaigui. S'ha contrastat `AGENTS.md`, `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, la decisió **ACORDADA** `DEC-UC078-FORMATS-2026-10-16-01`, el README SIF i les fitxes/UML històrics. El PDF amb QR integrat és el format del destinatari; l'XML fiscal és d'AEAT, **no** un adjunt de correu ordinari.

**La fitxa històrica** `documentacio-pendent-validacio/06-fitxes-funcionals/uc-049.md@7a5ecb06ab0c9143d5d642ad171ac8ba8dbf79ee` i l'**UML històric** `documentacio-pendent-validacio/07-uml-integrat/uc-049-enviar-factura-document-avis-correu.md@aef2d34e2e2012fbbb0d3688d6524a37d983f7d9` són fonts de requisits, no proves de codi. **SUPERADA PARCIALMENT** la seva fotografia «sense outbox/worker/custòdia»: els components que segueixen sí són al `main` citat. La part «triar lliurement una comunicació i enviar-la al destinatari autoritzat» continua **NO ACREDITADA**. No s'han reescrit les fonts històriques.

No hi ha acord documentat en aquesta revisió que autoritzi una API universal, un operador genèric d'enviament, un adjunt en lloc d'un enllaç segur per a totes les categories o la conversió automàtica de tots els correus antics. No inventar-los.

## 2. Recorregut real amb consumidors separats

### Entrada i producció (no equival a enviament)

1. Un **fet canònic persistit** justifica l'avís (p. ex. CHARGE confirmat, factura emesa i document real, reclamació registrada). **No** iniciar correu des d'un simple formulari ni des d'un callback sense reconciliar. Les rutes concretes depenen de cada UC productora.
2. **CURS:** `sif/src/Service/CoursePaymentNotificationService.php@945c7c8be60f951d1670d2df5d994d5e27c587fb` encola la plantilla `COURSE_PAYMENT_CONFIRMED` vinculada a `DS_ORDER`, identificadors, correlació i receptor. Consumidor **propi**: `sif/scripts/process-course-notification-outbox.php@191537d9479b36836d36429fbec5cd25cd6c3162`. No atribuir-li PDFs ni enviament manual.
3. **PACK:** `PackPaymentNotificationService@54d48c0d029279e9d244cdd4e16baa08c2abb0ad`; un rebut confirmat, no el saldament total. **GRUP:** `GroupPaymentNotificationService@56b71c993914d16af7b48ed0678032002477866c`; rebut a responsable, mai accés automàtic a factures individuals dels participants. **REGAL:** `GiftPaymentNotificationService@081002e4883f1e1be9c66d413757737388a542c6`; confirma compra, no bescanvi. El compositor privat tracta només les quatre plantilles explícites de PACK/GRUP/REGAL.
4. **RECLAMACIÓ UC-012:** `DebtClaimNotificationService@edc99440e4512b122be37498c5e639caa8d40c1f` encola `UC012_DEBT_CLAIM_*`; això **no** implica que el consumidor SMTP corresponent estigui complet ni activat. UC-111 (Secretaria) i UC-116 (justificants) tenen fronts propis encara en PR; no són el compositor de PACK/GRUP.
5. `NotificationOutboxRepository::enqueue()@40e45329e0ce462b345871d7519d4a52abc56282` exigeix clau idempotent, plantilla/versió, tipus i hash SHA-256 de receptor, payload i correlació; reintenta sense duplicar només quan la identitat/materialitat concorda; una clau contradictòria és error. Taula SIF `notification_outbox` amb enllaç opcional a `UUID_FACTURA/UUID_PAYMENT`.
6. L'enviament real no és una operació fiscal: **no** torna a `InvoiceService`, `PaymentService`, AEAT ni a les escriptures llegades. No s'ha verificat en entorn cap volum real d'outbox ni l'estat de migracions.

### Resolució, document i protecció

7. **CURS** rellegeix el destinatari abans de `claim`, exigeix el hash congelat, prepara plantilla + PHPMailer de PAY i només reclama i envia si `PENDING`; una consulta d'estat terminal surt abans de WEB/SMTP. L'outbox CURS no l'envia el worker PACK.
8. El **worker privat PACK/GRUP/REGAL** `PrivatePaymentNotificationWorker@a8010159691ac8535b056471772ad7f711c0dd4f` selecciona una allowlist de codis, prepara el missatge, revalida `payment_transaction` (`CHARGE`, `CONFIRMED`, `DS_ORDER`) i compara hash del receptor rellegit a WEB. `NotificationMailComposer@c8ad90a5baa7cc733ff46ea0107070e6fe56f980` limita adjunts PDF per factura a `factura_documents` `READY`, arrel privada, ruta normalitzada, bytes presents i hash SHA-256 correcte. `WAIT_DOCUMENT` **no** prova enviament ni inventa un PDF.
9. El canal de **descàrrega**, distint d'un adjunt SMTP, passa per `intranet/SifInternalDocumentClient.php@319f0d4235afb3638ecffacb35dd73e966627150` → `sif/public/api/documents/download.php@ac730efb4cac8f143ec8941ea09102f7fb6816a6` → `InvoiceDocumentAccessService@b9d7641ffa1d684f978fcf8c7671eff0b80acba7`, HMAC, relectura de factura/relacions, `canDownload`, `READY/ARCHIVED`, bytes verificats, auditoria d'accés. **Això no autoritza per herència adjuntar el mateix PDF a qualsevol correu.**
10. `NotificationPhpMailerTransport@85d7f8b3ae4a8b3bcd82d3f661ca4714958cff10` és SMTP **privat** amb PHPMailer de PAY; DEV obliga bústia QA explícita, sense fallback `mail()`; `Message-ID` estable és ajuda de conciliació, **no** idempotència garantida pel proveïdor. `run-payment-notifications.php@97380ad456a3082632f93f93e4121efb3f856c34` és CLI, `--dry-run` per defecte i enviament real protegit per flags; no canviar flags en aquest lot.

### Estat, errors i recuperació

11. `NotificationOutboxDeliveryService@635a8767f80a9d8749b7c7062c2bfe478f0f28ad` fa `claim` transaccional amb bloqueig i crea `notification_delivery_attempt`. `PENDING` vençut → `SENDING` → `SENT` quan el transport confirma l'acceptació. `SENT` **no** és prova de recepció o lectura.
12. `SENT` → no reenviar (`ALREADY_SENT`); `SENDING` / timeout o caiguda posterior a acceptació → **ambigüitat**, no retry automàtic; `FAILED` → revisió; `CANCELLED` → no enviar. `PENDING` no vençut conserva data futura. Un error **pre-SMTP** del worker privat és `FAILED_PRE_SEND` o requereix revisió sense correu.
13. `NotificationPreSendRetryService@7c232979dfbd88e6de302f04335f46a32dc8fee6` admet requeue **manual** només de fallada demostrada anterior a SMTP, després de revisar tots els intents. `NotificationManualAcceptanceReconciliationService` concilia una acceptació SMTP externa amb proves, `SENDING` prou antic i sense fer segon enviament. El resultat desconegut continua ambigu; no restaurar els constructors SMTP directes del llegat.
14. `cancelPending()` només cancel·la realment files `PENDING`, p. ex. avís obsolet. No altera pagament, document ni factura, i una cancel·lació de `SENDING` no simula la revocació d'un correu ja expedit.

## 3. Defectes, propietat i prova exigible (no crear fronts competidors)

| ID | Defecte o límit verificat | Fitxer/propietari | Prova/criteri per resoldre |
| --- | --- | --- | --- |
| **UC049-G1 · P0 de privacitat** | El camí `GROUP_RECEIPT_CONFIRMED` deixa `invoiceIds` buit, però la cua comuna incorpora un `UUID_FACTURA` no nul a la llista d'adjunts. **No s'ha acreditat exposició efectiva**, sí una ruta permissiva d'adjunt. | `sif/src/Service/NotificationMailComposer.php` i `GroupReceiptMailPolicy.php`, **PR #1017 OPEN/DRAFT**, head `3ae9ff4e3689fe8f97bdbf068f701740d552077b`. `#976` també té compositor/worker en candidata. | Exigir `UUID_FACTURA` nul per GRUP abans de llegir PDFs i verificar `payment_allocation` autoritativa; regressió GRUP amb camp maliciós i destinatari responsable **no fiscal**: cap SMTP ni bytes. Nou `uc049-mail-boundary-no-db.cjs --strict` marca el guard com a pendent a main. |
| **UC049-G2** | Cap acció/servici manual genèric que validi rol, contacte fiscal, plantilla, vista prèvia, consentiments i selecció de document abans d'encolar. | **SENSE PROPIETARI DE RUNTIME ESPECÍFIC UC-049** al tall. Els productors UC-012/002/004/etc. mantenen responsabilitat pròpia. | Decidir variants i permisos amb facturació; proves servidor `403/422/409`, idempotència, estat de factura i accés de destinatari; mai reutilitzar GRUP o REGAL com a endpoint universal. |
| **UC049-G3** | L'outbox d'avisos UC-012 existeix, però aquest fet no acredita l'últim consumidor ni l'enviament SMTP real. | `DebtClaimNotificationService.php` / UC-012, motor UC-058. | Traça d'un `UC012_DEBT_CLAIM_*` fins a `notification_delivery_attempt`, SMTP QA, obsolescència i reclamació ja cobrada. |
| **UC049-G4** | Inspector privat d'estats i contractes ampliats de CURS encara no atribuïbles a main. | **#1020 OPEN/DRAFT** head `5be80ee8473df103b2a25dc8d319cac59b41d781`; **#969 OPEN/DRAFT** head `d6385a83177d46b896c9d760694f4fc457e2783a`. | Integració selectiva pel seu propietari, manifest PAY, reproducció de terminal `SENT/SENDING` i PRE sense SMTP; després revalidar SHA de main. |
| **UC049-G5** | Secretaria UC-111 segueix tallada abans del cutover de correu; la nota manual `save/send` UC-002 no és un writer d'outbox general. | **#915 OPEN/DRAFT** head `30e63c2c7c484eef03dc43aaafb76cd472494bcb`; **#1167 OPEN/DRAFT** head `704bfbcb956ccf44667ba3f348bfd5550ef62326`. | Flux POST sessió/ACL/CSRF → commit/projector → outbox → SMTP, cap correu si projecció falla; cap escriptura fiscal repetida. |
| **UC049-G6** | Recepció real, tancament de tokens, política d'adjunt vs link segur i prova de permisos d'entorn no acreditades. | Decisions pendents + UC-055/078/080/123; codi documental parcial **integrat per #1170/#1177** i altres candidatures sense merge. | MySQL + roles, PDFs reals i hash, HMAC/TTL, SMTP QA, timeout/conciliació i audit d'accés, sense pujar ni exposar bytes abans de `READY`. |

**No s'han duplicat** `NotificationMailComposer`, `PrivatePaymentNotificationWorker`, inspector UC-058, `NotificationOutboxRepository`, `NotificationOutboxDeliveryService`, manifest PAY, correus UC-111/116 o pantalles UC-002. Cap afirmació que una branca està integrada per tenir el mateix nom de classe.

## 4. Matriu de procedència exacta (Git blobs, no SHAs de fitxer canviats)

| Ruta | main | codi-drive / original | Classificació i decisió |
| --- | --- | --- | --- |
| `sif/src/Repository/NotificationOutboxRepository.php` | `40e45329e0ce462b345871d7519d4a52abc56282` | No existeix equivalent de nucli SIF a còpia drive | **JA CONSOLIDAT**; preservar. |
| `sif/src/Service/NotificationOutboxDeliveryService.php` | `635a8767f80a9d8749b7c7062c2bfe478f0f28ad` | No equivalent | **JA CONSOLIDAT**; preservar transaccions/recovery UC-058/111. |
| `sif/src/Service/NotificationMailComposer.php` | `c8ad90a5baa7cc733ff46ea0107070e6fe56f980` | No equivalent | **JA CONSOLIDAT PARCIAL**; millora de GRUP **PENDENT PROMOCIÓ** pel front #1017, cap fork. |
| `sif/src/Service/NotificationPhpMailerTransport.php` | `85d7f8b3ae4a8b3bcd82d3f661ca4714958cff10` | No equivalent; constructors directes antics no s'adapten amb copiar/enganxar | **JA CONSOLIDAT**, amb ús limitat a plantilles aprovades. |
| `sif/scripts/run-payment-notifications.php` | `97380ad456a3082632f93f93e4121efb3f856c34` | No equivalent | **JA CONSOLIDAT**; altre front #976 el toca; no modificar. |
| `sif/src/Service/PrivatePaymentNotificationWorker.php` | `a8010159691ac8535b056471772ad7f711c0dd4f` | No equivalent | **JA CONSOLIDAT**; #1017/#976 són propietaris dels deltes. |
| `intranet/Intranet.php` | `0d6b91ef0951d6eb0a6877965343b5a526ac960f` | drive `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`; original `80ad7ade3df319607e3ce2bcf5a12d9326b4db13` | **DIFERENT · PENDENT DE DETERMINAR** per mètodes: fitxer massiu no accessible en text via el connector; mai substituir main només pel hash. |
| `intranet/MailSMTPComvive.php` | absent | drive `d21b85ae7b96a945ef534573ba8cf1b87ebf1c76`; original `7caeb11c24e32fa79492c9e124318de4d8f3ead0` | **SUBSTITUÏT COM A PATRÓ SIF**; constructor pot enviar directament i no té outbox. No promocionar. No prova que tots els seus consumidors estiguin migrats. |
| `intranet/Template.php` | absent | drive `381fbd3dbe87a3c1e7d4668691b756b53abb24d5`; original `d808303992d2ce84977463ed4575b82623406f88` | **PENDENT DETERMINAR PER CONSUMIDOR**; és plantilla llegat, no autorització de correu fiscal; no importar indiscriminadament. |
| `intranet/ajax/alumnes/sifDocument.php` | `d25ced18f9fc9e6973d2e0d614b222e5c0608f52` | drive `a3983004bf86e00b4f7014cd743f31e18dd56568`; original absent | **ADAPTAT** com a client documental; diferència de SHA no demostra regressió. |
| `web/MailSMTP.php` | `6ba846e6877db35217f6bce24e7f1175c7c25d93` | drive **idèntic**; original `4bcc7fed3ea3afea9d86ca51ff81dd565bcd6edb` | **JA CONSOLIDAT** per WEB, **no** és SMTP del SIF. |
| `web/Template.php` | `0ee8d5c0e2ddc28db5bfd8166bb3622d5d44d864` | drive i original **idèntics** | **JA CONSOLIDAT** com a llegat WEB; no certifica plantilles UC-049. |
| `web/MailSMTPComvive.php` | `a94b99f3219e5c91923721722d3acc64a2125c33` | drive `8fd9d1f625a2045cdd628df88b906d6d7f6894df`; original `012059c0c2a08b19b1662c77a4097c76810ae7cd` | **ADAPTAT per WEB**: el canònic incorpora desviació DEV, però continua SMTP constructor antic; **NO** promocionar una versió menys protegida. |
| `web/Mail.php` | `4bf262cd1371fc4f7c5c58208038566f759d4c06` | drive `ffb50cc264b400e8453690a607def8a58c40689d`; original `d8a62f35edf6c135ab2685d896064dc8a60480f0` | **ADAPTAT** per URLs PAY; no confondre missatges WEB amb fiscal SMTP autoritzat. |
| `web/ajax/mailingNou.php` | `4e9785b84c5ed53bc836217605aeada2132bf671` | drive `0be2076a4a73afe255d062af7f371725f1d02362`; original `d2561fbe85b7452595f4573d2a9a0d642bdf694a` | **PENDENT DETERMINAR** per propietat i ús: màrqueting diferenciat de factures; fora de l'acció fiscal UC-049. |
| `sif/tests/Contract/uc049-mail-boundary-no-db.cjs` | **ABSENT** al main fixat | sense origen drive | **NOU EN AQUESTA BRANCA**, no runtime ni activació. |

Els fitxers legacy `intranet/Mail.php` i `intranet/MailSMTP.php` estan absents a main, són presents a les còpies drive/original; **SUBSTITUÏTS COM A VIA D'ENVIAMENT FISCAL**, però cal revisar per consumidor abans de suprimir o portar-los com a dependència d'una pantalla no fiscal. Les comparacions de `Intranet.php` són d'arbres/blobs; no es declara inspecció semàntica exhaustiva de tots els seus mètodes.

## 5. Proves, acceptació i límits

### EXECUTAT en aquest lot — revisió estàtica reproduïble sobre blobs de main

- S'ha llegit el codi canònic de les 9 fonts de correu del runner i contrastat 13 grups de marcadors + **2 comprovacions d'ordre** amb JavaScript en la sessió d'auditoria: **15 PASS / 0 FAIL** al `main` fixat; no són proves PHP/Node executades en un checkout complet ni equivalen a comportament amb dades.
- **G1: DEFECTE OBSERVAT A MAIN**, ruta compartida d'adjunts per GRUP; `--strict` ha de fallar fins que la correcció propietària #1017 s'integri. No reportar el resultat normal com un PASS global d'UC-049.
- Evidència a `documentacio/05-proves-i-evidencies/UC-049/2026-10-20-main-static.json`.

### NO EXECUTAT / EXPRESSAMENT AJORNAT

El runner Node versionat **encara no s'ha executat en un checkout complet**; tampoc PHP/MySQL 8, SMTP QA, HTTP/HMAC, doble worker, comprovació de correu rebut, PDF/QR final, permisos, documents reals, tests de crash, manifest/hosting o dades de PRE/PROD. Respectar els ajornaments expressos previs d'aquestes proves d'entorn. **Mai executar runners amb `TestDatabase::fresh()` sobre `sif_dev/sif_test/sif_pre/factures` sense DB descartable i autorització.**

### Matriu de casos posteriors

| Prova | Resultat esperat |
| --- | --- |
| MC-49-01 | Factura emesa abans de cobrar → avís «pendent», mai «pagat» per error. |
| MC-49-02 | Responsable d'empresa no receptor fiscal → exigir autorització explícita i dret a PDF; un `CORREU` només no autoritza. |
| MC-49-03 | GRUP de diversos alumnes, `UUID_FACTURA` no nul en outbox de rebut → no adjuntar document de tercers; exigir guard #1017. |
| MC-49-04 | Factura pagada i recordatori encara PENDING → cancel·lar obsolet, no reclamar deute antic. |
| MC-49-05 | Document `CREATED` o amb hash invàlid → no enviar PDF/URL fingit; deixar pendent o error pre-SMTP. |
| MC-49-06 | SMTP accepta i falla l'ACK BD → `SENDING`, conciliació manual, cap doble correu. |
| MC-49-07 | Duplicat mateix `IDEMPOTENCY_KEY` + payload materialment diferent → CONFLICT, no substituir destinatari. |
| MC-49-08 | Canvi de correu llegat després d'encolar → hash no coincideix, no enviar. |
| MC-49-09 | Enviament de reclamació després de confirmar CHARGE → revalidar estat, cancel·lació/NO_SEND segons política acordada. |
| MC-49-10 | Accés al document d'una factura d'empresa des d'un alumne relacionat → ACL de descàrrega no autoritza adjunts massius. |

**Condicions de tancament:** aprovar variants i destinatari/rol, definir adjunt/enllaç/TTL, implementar consumidor/gateway estrictament d'aquest cas sense duplicar altres fronts, resoldre G1 a #1017, proves automatitzades de la ruta real, preproducció amb evidència i acord separat de desplegament. `main` del 20/10 **NO** supera aquests criteris.

## 6. Publicació i fora d'abast

Aquest lot **no edita** `original/`, `codi-drive/`, fitxers de composició SMTP/worker compartits, migracions, configuracions sensibles ni flags. No es restauren `mail()`, `MailSMTPComvive` com a camí SIF, ni es reenvien factures/pagaments. Només s'afegeix **regressió estructural** i **documentació revalidada** a una branca pròpia; sense merge ni canvi operatiu. L'estat de cada PR o test és una fotografia datada, no una integració anticipada.
