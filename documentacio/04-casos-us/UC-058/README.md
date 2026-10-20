# UC-058 — Gestionar l'outbox de notificacions

> **ENDURIMENT DE DESENVOLUPAMENT · 20/10/2026 · candidata #969 (ENCARA NO MAIN):** corregida la frontera posterior a SMTP: tant una excepció com `PHPMailer::send() === false` deixen l'intent `SENDING` ambigu sota revisió humana, **sense `complete(FAILED)` ni reintent**. L'enviament del worker CURS exigeix ara explícitament `SIF_NOTIFICATION_SMTP_ENABLED=1`, i a PRE/PROD també `SIF_NOTIFICATION_ALLOW_PRODUCTION=1`, reaprofitant els gates que ja aplica `run-payment-notifications.php`. Cap flag s'ha activat. UUID CLI amb estructura canònica estricta; consultes terminals i `--dry-run` no requereixen aquests flags i no fan SMTP. Contracte i runner sintètic ampliats, **no executats**; no s'ha enviat cap correu. [Dossier de defectes, contracte i evidència](2026-10-20-guard-smtp-false-optin.md). Les notes inferiors sobre SMTP després de `claim` són antecedents **SUPERATS PER** aquest enduriment pel que fa al retorn `false`. No merge, DDL, FTP ni deploy.

> **RECONCILIACIÓ SELECTIVA 18/10/2026 · #969 sobre `main@4373d23079c819a4cda4d4c48468ed105eaf46a3`:** aquest candidat conserva els 6 fitxers PHP propis i les decisions aprovades del CURS; el registre `00-control/01-governanca/registre-decisions.md` es reconstrueix **sobre el main nou**, afegint-hi només les dues DEC-UC058 i preservant totes les decisions concurrents (incloses UC-078 i UC-128). Els SHAs/comparacions de les notes anteriors són antecedents **SUPERATS PER** aquest tall. La inspecció privada és propietat de #1020; les dues rutes del manifest PAY continuen sota issue #1165/front compartit. Cap merge, DDL, FTP, flags ni SMTP. **PHP, MySQL, SMTP i E2E NO EXECUTATS** per ajornament vigent. [Dossier de reconciliació](2026-10-18-reconciliacio-main-4373d230.md).

> **18/10/2026 · Rebase selectiva de #969 sobre `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`:** es preserven els PHP CURS i decisions pròpies, sense duplicar cap worker ni restaurar versions antigues del registre. **MOLT IMPORTANT:** el `sif/scripts/README.md` actual de main inclou la cobertura UC-052 que no figurava a la branca vella; s'hi ha afegit només el text UC-058, sense perdre UC-052. Còpia exacta de l'HEAD anterior a `archive/uc058-course-pre-rebase-20261018-8c31615d` @ `8c31615dffafefd457e3b95fd57df3bf474b8509`. Aquest tall **SUPERA** les dades SHA/estat antigues de sota sense esborrar-les. [Reauditoria del nou main i criteris de consolidació](2026-10-18-reauditoria-main-2d5d1005.md). Proves PHP/MySQL/SMTP encara ajornades. Cap merge, DDL, FTP, flag ni deploy.


> **18/10/2026 · Protecció postclaim CURS en candidata #969:** abans d'entrar a SMTP, després del claim positiu, el worker rellegeix `notification_outbox` i la matrícula WEB, i compara la fotografia immutable, el correu i el nom. Una deriva inequívoca genera `FAILED/PRE_SEND_CONFLICT` i revisió manual **sense cap SMTP**; una fallada en persistir l'error conserva `SENDING` conservador. Les tres regressions de PDO/SMTP ficticis i el contracte estàtic estan escrits; **execució PHP ajornada**. [Dossier i límit d'atomicitat WEB–SIF–SMTP](2026-10-18-rebase-selectiva-main-6d7e5b.md), [30 comprovacions estructurals PASS](../../05-proves-i-evidencies/UC-058/2026-10-18-course-postclaim-structural-v8.json). **Implementat només a la PR, no integrat ni desplegat.**

> **18/10/2026 · REBASE SELECTIVA D'UC-058 CURS SOBRE `main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`:** aquesta candidata #969 preserva els canvis i les dues decisions aprovades del worker CURS, sense promocionar manuals ni copiar `original/` / `codi-drive/`. Les dades/decisions compartides es rebasegen per **addició sobre el registre canònic actual**, mai restaurant la còpia vella. Font íntegra anterior: `archive/uc058-course-pre-rebase-20261018-fcdc879f` @ `fcdc879fcf33d2548b53a648577750b0c07a04a5`. **SUPERADES PER aquesta revalidació** les notes de sota que situen #902 encara en PR; [#902](https://github.com/orgmeriemprismacat-del/verifactu/pull/902) ja està fusionada i el worker suplementari també cobreix l'avís de rebut GRUP, sense certificar el cutover de #976. Rebut manual UC-002 [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) utilitza plantilla `MANUAL_COURSE_RECEIPT` sense `DS_ORDER` i roman en branca: no barrejar-lo amb `COURSE_PAYMENT_CONFIRMED`. La inspecció genèrica és propietat separada de [#1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020), sense doble consumidor. [Dossier de reconstrucció i límits](2026-10-18-rebase-selectiva-main-6d7e5b.md). **Codi CURS en branca, proves PHP ajornades, sense merge ni desplegament.**

> **Decisions aprovades i implementades · 16/10/2026 · #969:** Meriem ha triat informar i continuar davant errors preclaim, i conservar la fotografia del cobrament. El worker processa un lot màxim de 20 sense UUID explícit, deixa PENDING intacte si falla abans de claim i atura el lot si falla des del claim; el text HTML/pla identifica el saldo històric. [Regles, alternatives i proves](2026-10-16-decisions-lot-rebut-historic.md). **SUPERADES PER aquestes decisions** les notes anteriors de backlog/fotografia pendents. Codi en branca; PHP/MySQL/SMTP encara NO EXECUTATS. No merge ni desplegament.

> **Candidata reconstruïda sobre main · 16/10/2026:** els onze paths UC-058 de la font `248895e77643de61d282d446dc4101891851ed95` s’han reconciliat selectivament sobre `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, preservant la font en una branca d’arxiu i els sis PHP exactes. **SUPERADES PER aquesta reconstrucció** les referències anteriors a «247 behind» per a aquest tall. [Manifest de procedència i comprovacions](2026-10-16-reconstruccio-sobre-main.md). No equival a integració a main, execució PHP ni desplegament.

> **Continuació d’implementació · 16/10/2026 · candidata #969:** guard estricte `TEMPLATE_VERSION=v1` abans de WEB/SMTP/claim i nova inspecció CLI explícita `--dry-run`, sense PHPMailer, intents ni enviament. Regressions del worker amb PDO/configuració sintètics escrites, **NO EXECUTADES** per ajornament. **SUPERADA PER aquesta nota** la manca de correcció candidata d’UC058-VERSION; no la manca d’integració o validació. [Implementació, recorregut i pendents](2026-10-16-implementacio-versio-dry-run.md). Sense merge ni desplegament; UC global PARCIAL.

> **Reauditoria independent · 16/10/2026:** main revisat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; #909/#951 integrades, #969 encara candidata. Comparació amb #969 `bfcd02a8ac7f6899e2cb66c337d5c6361f45c504`: **17 ahead / 247 behind**; l'antic «0 behind» queda **SUPERAT PER aquest tall**. [Recorregut, matriu, SHA, nova troballa de versió de plantilla i proves](2026-10-16-reauditoria-main-ac7ca979.md). La matriu històrica inferior que presenta el worker i el contracte com a nous només en branca queda **SUPERADA PER aquesta nota** pel que fa a #909/#951; només les adaptacions de #969 continuen en branca. No s'ha modificat runtime competidor ni executat les proves PHP/MySQL/SMTP ajornades. **UC PARCIAL; no merge ni desplegament.**

> **Consolidació selectiva de desenvolupament · 16/10/2026 · candidata encara en branca:** el worker CURS a `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` no prohibeix explícitament SMTP per a `local`/`test`/entorns desconeguts i pot ometre la bústia QA si `SIF_ENV` usa majúscules. Aquesta branca proposa un guard *fail-closed* només per a enviaments `PENDING`, després de la consulta terminal de només lectura i abans de WEB/SMTP/`claim`, normalitza el mode DEV i alinea `NEXT_ATTEMPT_AT` amb el rellotge `Europe/Madrid` del claim. També congela el payload acumulatiu original del rebut CURS en un replay posterior a un altre pagament, mantenint estricta la idempotència del repositori i sense tocar el processador compartit de #946. Executor pur afegit: `sif/tests/run-uc058-replay-pure.php` (no executat). **No és integrat a `main`; no hi ha proves executades, merge ni desplegament.** [Dossier de defecte i correcció](2026-10-16-guard-entorn-worker-curs.md). Les afirmacions històriques de més avall continuen conservades amb les actualitzacions posteriors explícites.


> **Actualització d'integració · 16/10/2026 · `main@7953aaea0cf8ab52aa799a7030ce5b412f9967b9`:** #909 i #951 estan **fusionades**. El consumidor CURS ja prepara SMTP abans de `claim(PENDING)` i retorna els estats terminals sense necessitar configuració SMTP ni WEB. No es reclamen ni es reenvien automàticament notificacions `SENT`, `SENDING`, `FAILED` o `CANCELLED`. Les frases més avall que deien «correcció en branca, no a main» són antecedents **SUPERATS PER aquesta nota**. Proves i lliurament SMTP reals continuen ajornats; això no tanca globalment UC-058, que cobreix més tipus de notificació.



> **ESTAT ACTUAL REVALIDAT · 16/10/2026 · `main@ec5b776ce2a7c9146a2577744c2adc0c705aa092`:** [#909](https://github.com/orgmeriemprismacat-del/verifactu/pull/909) és **FUSIONADA**; el consumidor CLI de CURS i la regressió de preflight ja són a `main`. El límit de consulta d'un missatge `SENT` sense SMTP continua al codi integrat. La [correcció de consulta terminal](2026-10-16-consulta-terminal-curs-sense-smtp.md) és un canvi posterior **en branca, no integrat**. L'afirmació inferior «adaptat en branca» de #909 queda **SUPERADA PER aquest estat**; es conserva com a antecedent. No hi ha evidència de lliurament SMTP real ni d'E2E.

**Data:** 15/10/2026. **Main revisat:** d2ce24affc851bea13b449323e6aaa77aab842ba (tree 617343fe7f43ab89467941340d197a924d02fd7b).
**Estat:** implementació parcial a main, una correcció en aquesta branca i altres transports en PR; **no verificat ni desplegat**. Aquesta fitxa no autoritza merge, enviament ni cutover.

## Fonts, governança i antecedents

Consultats AGENTS.md, el registre de decisions i el protocol DEC-GOV-2026-10-11-01, el README general i el de SIF, ENVIRONMENTS.md, els serveis de main, i les PR #841, #902, #882 i #817. La fitxa històrica documentacio-pendent-validacio/06-fitxes-funcionals/uc-058.md (blob fd190dfb5fb0fef7edbb65b70a729db25792e5fb) es conserva. El diagnòstic històric «[DISSENY] / NOT_COMPLETE» **queda SUPERAT PER aquesta revalidació només pel que fa a les peces acreditades a main**: no equival a tancament global. Cap política funcional o fiscal nova ha estat aprovada en aquest lot.

La UC governa notificacions persistents i intents SMTP, sense executar noves factures, pagaments ni canvis a AEAT. Un missatge pendent no demostra cobrament confirmat ni lliurament efectiu. El productor s'ha de sincronitzar amb el resultat real de l'operació que notifica, preferiblement dins la mateixa transacció SIF quan és possible.

## Recorregut real a main (estàtic)

1. **Entrades / productors:** CoursePaymentNotificationService, PackPaymentNotificationService, GiftPaymentNotificationService, GiftReservationNotificationService i GiftRedemptionNotificationBundleService produeixen missatges tipificats. La classe sola no acredita la connexió de totes les rutes comercials ni el lliurament.
2. **Persistència:** NotificationOutboxRepository::enqueue exigeix clau idempotent, codi i versió de plantilla, hash de destinatari, payload JSON i correlació; només reutilitza una clau quan el contingut concorda. Taules notification_outbox i notification_delivery_attempt, dins la BD SIF.
3. **Claim i recuperació:** NotificationOutboxDeliveryService::claim utilitza transacció, bloqueig de fila, intent i estat SENDING; consulta el journal UC-111 quan és aplicable. SENT, SENDING ambigu, FAILED, CANCELLED i PENDING no vençut no es tornen a enviar. complete confirma SENT després d'acceptació acreditada; FAILED no admet retry automàtic.
4. **Consumpció CURS:** sif/scripts/process-course-notification-outbox.php és CLI privat. Selecciona exclusivament COURSE_PAYMENT_CONFIRMED, rellegeix ID/IDPAG a inscripcions, verifica SHA-256 del correu contra RECIPIENT_HASH, usa PHPMailer privat de sif/vendor/phpmailer/src i configuració SIF_SMTP_*. En development exigeix SIF_DEV_SMTP_TEST_RECIPIENT, i envia a la bústia de prova. No equival a evidència de correu real o PDF annex.
5. **Errors:** validació o configuració fallida abans de claim ha de preservar PENDING. Timeout o excepció després d'iniciar SMTP, o caiguda posterior a acceptació, són SENDING amb resultat ambigu i requereixen conciliació humana amb evidència externa; no reenviar automàticament.
6. **Altres canals:** #902 prepara només PACK i compra REGAL. La reserva i el bescanvi REGAL mantenen responsabilitat WEB/API signada fins a cutover específic; no activar consumidors duplicats. GRUP (#882), USOC, TALLER, UC-111 i la safata de notificacions INTRANET no queden certificats aquí.

## Defecte i correcció selectiva (aquesta branca)

En el main revisat, el worker CURS reclamava PENDING → SENDING abans de buildMailer i del renderitzat HTML/text. Credencials SMTP absents o plantilla invàlida deixaven SENDING tot i que no s'havia cridat PHPMailer::send. **Correcció:** preparar el transport i el missatge complet abans de claim; el send real es manté després del claim. No s'ha modificat cap servei fiscal, callback, import, schema, flag ni lliurament WEB.

**Límit conscient:** una consulta de missatge ja SENT amb configuració SMTP incompleta pot fallar en el preflight abans de consultar claim. La BD preserva idempotència, però abans de donar el cas per complet cal provar si convé una ruta d'estat de només lectura que no exigeixi SMTP. No ocultar aquesta diferència.

Test nou de contracte estàtic sense BD ni xarxa: sif/tests/Contract/uc058-course-preclaim-pure.php. Comprova l'ordre guard DEV → preparació SMTP → HTML/text → claim → send i un sol send. Comanda prevista: php sif/tests/Contract/uc058-course-preclaim-pure.php. No substitueix proves de concurrència, de PHPMailer ni d'excepcions en execució.

## Matriu de fitxers i procedència

| Fitxer o família | Estat |
|---|---|
| sif/src/Repository/NotificationOutboxRepository.php (blob 40e45329...) | **JA CONSOLIDAT** a main; no duplicar la persistència |
| sif/src/Service/NotificationOutboxDeliveryService.php (blob 635a8767...) | **JA CONSOLIDAT** a main; preservar lock, UC-111 i SENDING ambigu |
| sif/tests/Integration/NotificationOutboxDeliveryServiceTest.php (blob 6111a563...) | **JA CONSOLIDAT**; prova definida per at-most-once, SENT idempotent, FAILED i CANCELLED; no reexecutada en MySQL |
| sif/scripts/process-course-notification-outbox.php (main blob f34edf04...) | **ADAPTAT EN BRANCA**; no a main |
| sif/tests/Contract/uc058-course-preclaim-pure.php | **NOU EN BRANCA** |
| sif/scripts/run-payment-notifications.php, NotificationMailComposer.php, NotificationPhpMailerTransport.php, NotificationPreSendRetryService.php, NotificationManualAcceptanceReconciliationService.php, tests i manifest | **PENDENT PROMOCIÓ / PROPIETAT #902**, no copiar en aquest lot |
| GiftReservationNotificationService.php i GiftRedemptionNotificationBundleService.php | **PRODUCTORS CONSOLIDATS**; transport WEB no acreditat per l'existència de l'outbox |
| codi-drive/web-actual/MailSMTPComvive.php (8fd9d1f6...), codi-drive/intranet-actual/MailSMTPComvive.php (d21b85ae...) | **SUBSTITUÏTS COM A PATRÓ SIF**; send() dins constructor, no promocionar |
| original/web/MailSMTPComvive.php (012059c0...), original/intranet/MailSMTPComvive.php (7caeb11c...) | **HISTÒRIC** amb send() al constructor: immutable |
| web/MailSMTPComvive.php (a94b99f3...) | **CANAL WEB**, conserva send() al constructor: fora del lot, no retirar abans d'auditar consumidors |

## Dependències que no es dupliquen

- PR #841: **tancada sense merge**, font de consumidor SMTP. Contraposició 15/10: duplicaria CURS, divergència de configuració SMTP, sink DEV i manifest FTP.
- PR #902: **oberta / draft**, consumidor suplementari PACK i compra REGAL, reconciliacions, tests i manifest; cap dels seus paths s'edita en aquesta branca.
- PR #882: **oberta / draft**, productor GRUP en un altre front; no és un consumidor SMTP verificat.
- PR #817: font històrica tancada sense merge; journal/guards UC-111, no demostració d'enviament.
- Issue #793: CI amb jobs steps=[] equival a **NO EXECUTAT**, no a PASS ni a regressió per asserció.

## Proves i acceptació pendent

**Revisió estàtica:** rutes i codi de main, fitxa històrica, comparativa original/codi-drive i solapaments #902; inspecció del nou ordre.
**Prova local de sintaxi:** el nou PHP de contracte ha superat php -l en una còpia de treball.
**NO EXECUTAT contra checkout complet:** test de contracte en el repositori complet, php -l del worker remot, proves MySQL amb pdo_mysql, concurrència, captura SMTP, E2E Redsys→outbox→document→correu, paritat REGAL, HOSTING/FTP i prova efectiva de configuració. No s'ha enviat cap missatge real.

**Gates futurs:** test de fallada preclaim conservant PENDING; dos workers simultanis sense doble enviament; timeout i crash post-acceptació sense retry; SENT ja persistent amb credencial absent; hash i destinatari/sink DEV; proves de PDF READY/SHA i de paritat per template; confirmar propietat única del transport, dades SIF/WEB TEST aïllades i autorització expressa per qualsevol cutover. Separar codi integrat, test executat, evidència de preproducció i desplegament.
