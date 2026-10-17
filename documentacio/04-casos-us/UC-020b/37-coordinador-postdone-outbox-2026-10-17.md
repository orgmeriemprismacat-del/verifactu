# UC-020b — Coordinació de l'outbox neutre després de PRICE_PROJECTION/DONE (17/10/2026)

**Propietat:** PR #973, **DRAFT**, sense fusionar ni desplegar. Baseline inicial consultat: \`main@c0f89f37e07c8784fd18b080a992276b56eab98a\`. La norma de registre DEC-GOV-2026-10-11-01 i la prioritat AP acordada a DEC-UC020-FALLBACK-2026-10-16-01 es mantenen. Aquesta composició **no aprova plantilles**, no afegeix permisos, no aixeca la barrera de pagament de #996 i no envia SMTP.

## Defecte completat

Els serveis de la #973 ja incloïen:
- \`SensitiveDiscountProjectionCoordinator\`: prepare -> reconfirmació -> WEB CAS amb rebut -> SIF finalizer i reconcile sense repetir WEB.
- \`SensitiveDiscountNeutralNotificationOutboxService\`: només encola una notificació després de constatar REVIEW/DONE i PRICE_PROJECTION/DONE, versió/hash de prova i rebut WEB, amb permís de cas i plantilla aprovada.

Tanmateix, \`SensitiveDiscountProjectionCoordinator::fromServices()\` no podia injectar l'outbox, i \`complete()\`/\`reconcile()\` acabaven després del DONE sense registrar el pas neutre. L'existència de classes separades no era un consumidor funcional.

## Codi adaptat, garanties i procedència

- \`sif/src/Service/SensitiveDiscountProjectionCoordinator.php\` — abans blob \`a94600350905f66283a77ce3fbba2dff9bfb8a48\`, després blob **\`92a387a6cf50aeb352fc215b6ab0a069cb56ae1d\`**.
- Paràmetre **opcional** \`SensitiveDiscountNeutralNotificationOutboxService\` a \`fromServices\`, amb closure d'outbox explícita. Cap outbox per defecte: el DONE original conserva exactament els cinc camps i no produeix cap avís. Les instàncies ja existents no canvien de comportament.
- Quan un futur adaptador **autoritzat** injecti l'outbox, aquest s'executa **després** que \`SensitiveDiscountProjectionFinalizer\` hagi confirmat DONE i que WEB i SIF hagin alliberat les transaccions.
- Valida que la resposta sigui un registre d'outbox durador (UUIDv4, status tipificat i booleà de replay) i que **\`delivery_performed=false\` / \`payment_enabled=false\`**. Retorna només \`notification_recorded=true\` i \`notification_delivery_performed=false\`; no filtra destinatari, motiu, UUID de notificació, plantilla, token ni hash al consumidor.
- Si l'outbox falla **després del commit del preu**, l'excepció 409 obliga a executar **\`reconcile()\`**, que revalida DONE i repeteix només l'operació idempotent d'outbox. **Mai** una segona CAS WEB. Preserva l'error intern com a causa sense exposar-ne el text públicament. Un outbox falsament pagat, amb entrega SMTP o resposta invàlida també retorna conflicte.
- El servei \`SensitiveDiscountNeutralNotificationOutboxService\` i la seva validació per expedient, template policy i verificació del rebut WEB **no s'han duplicat ni modificat**. El col·lector persistent continua sent \`NotificationOutboxRepository\`.

**SUPERADA PARCIALMENT PER aquest dossier** la limitació dels dossiers 19/20: ja existia un productor d'outbox però no era injectable des del coordinador del UC-020b. Continua absent l'endpoint/adaptador operatiu autenticat de Secretaria amb reconfirmació real i les aprovacions comercials/fiscals necessàries per activar aquest camí.

## Proves executades exactament i límits

- **Unitat PHP 8.4.24 CLI amb la classe REAL de GitHub, no còpia reconstruïda:** \`php sif/tests/run-uc020b-postdone-notification-pure.php\` -> **47 PASS / 0 FAIL**.
- Blobs comprovats amb \`git hash-object\` sobre **els fitxers exactes executats**: servei \`92a387a6cf50aeb352fc215b6ab0a069cb56ae1d\`, runner nou **\`0472ca464e917863fd2b76893e82c5e3d5d0bf71\`**, \`SifException\` integrat a main **\`666b776e462322f5112b52908a178e9a026cc979\`**. \`php -l\` servei i test PASS.
- Proves negatives: pas DONE abans d'encolat, estat anterior al commit, reintent sense WEB, outbox incert/duplicat, resposta amb status/UUID/booleans malformats, intents de declarar pagament o enviament SMTP, privacitat de resposta, transacció aliena, identitat de petició invàlida, retorn DONE inconsistent i recuperació d'un primer encolat amb resultat incert.
- El runner s'ha incorporat com a **34è** a \`sif/tests/run-uc020b-offline-suite.php\`, mantenint els 33 anteriors. **La suite completa de 34 no s'ha executat**; els 47 PASS són exclusivament d'aquest runner.
- El runner original \`run-uc020b-projection-coordinator-pure.php\` també inclou tests opcionals del \`fromServices\`, **versionats però NO EXECUTATS** en aquest tall. No s'atribueix cap PASS d'aquests darrers sense evidència.

**NO EXECUTAT:** permisos/sessió HMAC reals, MySQL InnoDB/locks/comits de xarxa, connexió real UC116, SMTP/deliveries, Redsys, PDF, AEAT, DEV/PRE/PROD i E2E. El codi de prova no crea fitxers, no envia correus, no crea factures ni treballa sobre alumnes reals.

## Recuperació independent quan SIF ja és DONE i pot existir un pagament

**Limitació detectada:** després d'un SIF DONE i un timeout de l'outbox, un cobrament legítim posterior pot fer que el payment fence impedeixi repetir el finalitzador. Això no vol dir que el preu sigui incorrecte. **SUPERADA PARCIALMENT** la instrucció anterior de tornar sempre a executar reconcile() quan l'únic pendent és la notificació.

El nou mètode intern **SensitiveDiscountProjectionCoordinator::reconcileNotification(PDO sif, PDO web, actor, requestId)** invoca únicament el servei d'outbox explícit. Ni refà la CAS WEB ni passa pel finalitzador de preu. El mateix servei d'outbox continua acreditant REVIEW/DONE, PRICE_PROJECTION/DONE, rebut WEB, actor, permís per expedient i plantilla aprovats. Sense configuració retorna 503; sense resultats fiables retorna conflicte, mai pagament ni SMTP.

La resposta limitada és status=NOTIFICATION_RECORDED, notification_recorded=true, notification_delivery_performed=false, payment_enabled=false. Això acredita la persistència del registre, no la recepció del correu. El servei no exposa identificador de notificació, email, text de causa o token.

**Recuperacions diferenciades:** una CAS WEB o finalització SIF incerta segueix el recorregut reconcile() amb comprovació del rebut i payment fence. Un SIF DONE *ja acreditat* i exclusivament una resposta d'outbox incerta segueix **reconcileNotification()**, sense retornar al preu. El consumidor HTTP/autenticat d'aquest mètode continua pendent de les decisions i dependències de #972/#996.

**Proves afegides i executades:** 10 assercions addicionals sobre la classe real; **47/47 PASS** en PHP 8.4.24 amb hashes Git exactes del servei **92a387a6cf50aeb352fc215b6ab0a069cb56ae1d** i runner **0472ca464e917863fd2b76893e82c5e3d5d0bf71**. Dos lints PHP PASS. No s'ha executat BD/HTTP/SMTP real.

## Dependències i limitacions actives

- **#958/#972 (UC-116):** evidència privada, lectura, review, retenció i permisos per cas. Encara no integrades.
- **#996 (payment fence):** garantir el bloqueig en tots els canals fins a REVIEW/DONE, PRICE_PROJECTION/DONE i rebut WEB; no crear una segona barrera. Continua en branca.
- **#963 i #978/#1052:** fallback AP i promocions de preu, sense assumir compatibilitats no aprovades.
- **BD WEB:** preflight del dossier 34; el bootstrap històric documenta MyISAM i l'estat físic de \`web_dev\` encara no s'ha verificat.

**Estat UC-020b:** aquesta composició està **implementada i provada localment a la PR**, però el recorregut complet continua **PARCIAL / NO-GO** de merge, activació, migració, FTP, desplegament o proves d'entorn no autoritzades.
