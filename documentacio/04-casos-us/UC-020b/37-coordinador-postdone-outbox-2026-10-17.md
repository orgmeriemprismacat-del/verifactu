# UC-020b — Coordinació de l'outbox neutre després de PRICE_PROJECTION/DONE (17/10/2026)

**Propietat:** PR #973, **DRAFT**, sense fusionar ni desplegar. Baseline inicial consultat: \`main@c0f89f37e07c8784fd18b080a992276b56eab98a\`. La norma de registre DEC-GOV-2026-10-11-01 i la prioritat AP acordada a DEC-UC020-FALLBACK-2026-10-16-01 es mantenen. Aquesta composició **no aprova plantilles**, no afegeix permisos, no aixeca la barrera de pagament de #996 i no envia SMTP.

## Defecte completat

Els serveis de la #973 ja incloïen:
- \`SensitiveDiscountProjectionCoordinator\`: prepare -> reconfirmació -> WEB CAS amb rebut -> SIF finalizer i reconcile sense repetir WEB.
- \`SensitiveDiscountNeutralNotificationOutboxService\`: només encola una notificació després de constatar REVIEW/DONE i PRICE_PROJECTION/DONE, versió/hash de prova i rebut WEB, amb permís de cas i plantilla aprovada.

Tanmateix, \`SensitiveDiscountProjectionCoordinator::fromServices()\` no podia injectar l'outbox, i \`complete()\`/\`reconcile()\` acabaven després del DONE sense registrar el pas neutre. L'existència de classes separades no era un consumidor funcional.

## Codi adaptat, garanties i procedència

- \`sif/src/Service/SensitiveDiscountProjectionCoordinator.php\` — abans blob \`a94600350905f66283a77ce3fbba2dff9bfb8a48\`, després blob **\`fc20b0fe080477b289fa91fa9df6e3ce7a73292a\`**.
- Paràmetre **opcional** \`SensitiveDiscountNeutralNotificationOutboxService\` a \`fromServices\`, amb closure d'outbox explícita. Cap outbox per defecte: el DONE original conserva exactament els cinc camps i no produeix cap avís. Les instàncies ja existents no canvien de comportament.
- Quan un futur adaptador **autoritzat** injecti l'outbox, aquest s'executa **després** que \`SensitiveDiscountProjectionFinalizer\` hagi confirmat DONE i que WEB i SIF hagin alliberat les transaccions.
- Valida que la resposta sigui un registre d'outbox durador (UUIDv4, status tipificat i booleà de replay) i que **\`delivery_performed=false\` / \`payment_enabled=false\`**. Retorna només \`notification_recorded=true\` i \`notification_delivery_performed=false\`; no filtra destinatari, motiu, UUID de notificació, plantilla, token ni hash al consumidor.
- Si l'outbox falla **després del commit del preu**, l'excepció 409 obliga a executar **\`reconcile()\`**, que revalida DONE i repeteix només l'operació idempotent d'outbox. **Mai** una segona CAS WEB. Preserva l'error intern com a causa sense exposar-ne el text públicament. Un outbox falsament pagat, amb entrega SMTP o resposta invàlida també retorna conflicte.
- El servei \`SensitiveDiscountNeutralNotificationOutboxService\` i la seva validació per expedient, template policy i verificació del rebut WEB **no s'han duplicat ni modificat**. El col·lector persistent continua sent \`NotificationOutboxRepository\`.

**SUPERADA PARCIALMENT PER aquest dossier** la limitació dels dossiers 19/20: ja existia un productor d'outbox però no era injectable des del coordinador del UC-020b. Continua absent l'endpoint/adaptador operatiu autenticat de Secretaria amb reconfirmació real i les aprovacions comercials/fiscals necessàries per activar aquest camí.

## Proves executades exactament i límits

- **Unitat PHP 8.4.24 CLI amb la classe REAL de GitHub, no còpia reconstruïda:** \`php sif/tests/run-uc020b-postdone-notification-pure.php\` -> **37 PASS / 0 FAIL**.
- Blobs comprovats amb \`git hash-object\` sobre **els fitxers exactes executats**: servei \`fc20b0fe080477b289fa91fa9df6e3ce7a73292a\`, runner nou **\`3fe6381826f32303836f6d4643aaf988e8dc9293\`**, \`SifException\` integrat a main **\`666b776e462322f5112b52908a178e9a026cc979\`**. \`php -l\` servei i test PASS.
- Proves negatives: pas DONE abans d'encolat, estat anterior al commit, reintent sense WEB, outbox incert/duplicat, resposta amb status/UUID/booleans malformats, intents de declarar pagament o enviament SMTP, privacitat de resposta, transacció aliena, identitat de petició invàlida, retorn DONE inconsistent i recuperació d'un primer encolat amb resultat incert.
- El runner s'ha incorporat com a **34è** a \`sif/tests/run-uc020b-offline-suite.php\`, mantenint els 33 anteriors. **La suite completa de 34 no s'ha executat**; els 37 PASS són exclusivament d'aquest runner.
- El runner original \`run-uc020b-projection-coordinator-pure.php\` també inclou tests opcionals del \`fromServices\`, **versionats però NO EXECUTATS** en aquest tall. No s'atribueix cap PASS d'aquests darrers sense evidència.

**NO EXECUTAT:** permisos/sessió HMAC reals, MySQL InnoDB/locks/comits de xarxa, connexió real UC116, SMTP/deliveries, Redsys, PDF, AEAT, DEV/PRE/PROD i E2E. El codi de prova no crea fitxers, no envia correus, no crea factures ni treballa sobre alumnes reals.

## Dependències i limitacions actives

- **#958/#972 (UC-116):** evidència privada, lectura, review, retenció i permisos per cas. Encara no integrades.
- **#996 (payment fence):** garantir el bloqueig en tots els canals fins a REVIEW/DONE, PRICE_PROJECTION/DONE i rebut WEB; no crear una segona barrera. Continua en branca.
- **#963 i #978/#1052:** fallback AP i promocions de preu, sense assumir compatibilitats no aprovades.
- **BD WEB:** preflight del dossier 34; el bootstrap històric documenta MyISAM i l'estat físic de \`web_dev\` encara no s'ha verificat.

**Estat UC-020b:** aquesta composició està **implementada i provada localment a la PR**, però el recorregut complet continua **PARCIAL / NO-GO** de merge, activació, migració, FTP, desplegament o proves d'entorn no autoritzades.
