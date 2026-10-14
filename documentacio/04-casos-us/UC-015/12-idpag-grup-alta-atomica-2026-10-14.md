# UC-015 · GRUP: reserva IDPAG persistent i alta atòmica del responsable i participants

**Data:** 14/10/2026  
**Referència de decisió:** `DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01` (registre de decisions, acordada).  
**PR:** [#886](https://github.com/orgmeriemprismacat-del/verifactu/pull/886), en branca, **DRAFT / NO MERGE / NO DEPLOY**.  
**Tipus de treball:** correcció d'atomicitat del registre GRUP (no crea una decisió fiscal ni altera el pagament SIF).

## Comportament preparat al codi

`web/DescompteGrup.php::enviarDades` i `web/ConnexioBBDD_PreparedStatment.php`:

1. Rebutja peticions amb zero participants o sense tram de preu aplicable.
2. Comprova **abans de reservar IDPAG** que `respGrups`, `inscripcions` i `poblacions_validar` existeixin amb motor **InnoDB**. Amb MyISAM o taula absent falla explícitament: no és correcte afirmar que un `ROLLBACK` sigui efectiu.
3. Reserva el nou `IDPAG` sobre la taula WEB `idpag_sequence`, amb connexió separada, `GET_LOCK` breu i increment autocommit. La reserva no es reutilitza si després falla l'alta.
4. Conserva el **primer SMTP exclusivament intern** a PrisMa amb totes les dades i IDPAG per recuperació **abans de qualsevol INSERT** a les tres taules.
5. Després dels correus interns previs, inicia una transacció curta en la connexió de negoci: `INSERT respGrups`, després un `INSERT inscripcions` per participant, i les possibles `poblacions_validar`. Un error d'`execute` o una alta amb nombre de files afectades diferent d'1 provoca `ROLLBACK` i propaga el problema.
6. Només després del `COMMIT` es processen tasques auxiliars i els correus externs al responsable i alumnes. Les excepcions SMTP o auxiliars post-commit es registren amb el número IDPAG i el tipus d'excepció, sense dades personals, i no es transformen en un fals error d'alta que promogui reintents duplicats.

L'ordre del primer correu **no es modifica** en el sentit comercial pactat: és per a recuperació interna, mentre que els correus als alumnes es fan després del registre complet. Els correus interns addicionals també resten fora de la transacció.

## Acceptació i proves

- Contracte de fonts ampliat: `node web/tests/idpag_persistent_allocator_static_contract_test.cjs`.
- Contrast de **53 assercions** dels blocs del runner anteriors al control d'`intranet/Intranet.php`, executades sobre els blobs GitHub amb un entorn JS que emula lectura de fitxers i assertions. **No s'ha executat Node natiu en aquesta revisió** ni s'ha inspeccionat la intranet sencera amb el mateix procediment.
- Lint PHP dels fitxers de la branca, Node real, MySQL 8, SMTP simulat, Redsys i CI: **PENDENTS**.
- Casos necessaris de MySQL: dos GRUP simultanis amb IDPAG diferent; tres participants amb fallada induïda al segon (cap `respGrups` ni `inscripcions` persistent); fallada pre-INSERT SMTP (IDPAG consumit però cap alta); fallada post-COMMIT SMTP (altes intactes); tancament després del COMMIT i reintent.
- Verificar `SHOW TABLE STATUS` o `information_schema.TABLES` en la BD WEB **de cada entorn**. Si hi ha MyISAM, planificar una conversió revisada i coordinada; no executar `ALTER TABLE` en producció sense avaluar volum, bloquejos i finestres de manteniment.

## Límits pendents — no declarar P1 executable encara

- Encara cal idempotència d'entrada de formulari/recuperació després de caiguda **després del COMMIT però abans de retornar al navegador**; evitar un segon GRUP amb nou IDPAG per un mateix intent no queda provat per aquesta transacció.
- Encara no hi ha outbox durable demostrada per a les **notificacions d'alta** que fallin després del COMMIT. La recuperació es basa actualment en el correu intern pre-INSERT i l'operació administrativa.
- No confondre aquests correus d'alta amb el **rebut de pagament GRUP** i la seva outbox de la [PR #882](https://github.com/orgmeriemprismacat-del/verifactu/pull/882). No modificar aquests fluxos PAY/SIF des de #886.
- Reconciliar el codi real del hosting INTRANET abans de promoure `intranet/Intranet.php`, i fer cutover coordinat de WEB i INTRANET al comptador compartit.
- Les dades històriques del dump del 13/10 ja es consideren poblades; aquesta revisió tracta **noves inscripcions**, no l'històric fiscal.

**Estat:** IMPLEMENTAT EN BRANCA / PROVES ESTÀTIQUES PARCIALS / SENSE VALIDACIÓ D'ENTORN / NO DESPLEGAT.


## Ampliació 14/10/2026 — idempotència de l'intent i notificacions

### Journal transaccional de l'alta

- Migració preparada (**NO EXECUTADA**) a `web/database/migrations/2026_10_14_group_enrollment_idempotency.sql`: `group_enrollment_attempts` en InnoDB amb clau `REQUEST_KEY` de 128 bits, `PAYLOAD_SHA256`, `IDPAG` únic, `RETURN_TOKEN` i data de `COMMIT`. La fila es grava en la mateixa transacció que `respGrups` i els participants. Sense `COMMIT`, no queda una alta falsa al journal.
- `DescompteGrup` conserva una clau opaca a l'objecte i la renova quan comença una compra nova després d'una compra confirmada. El controlador/endpoint de formulari **encara s'ha d'auditar per comprovar que serialitza i recupera el mateix objecte/clau entre POST i reintents**, inclosos dos workers i pèrdua de resposta; sense això, no hi ha idempotència E2E demostrada.
- Abans de reservar un IDPAG es consulta la clau. Si existeix una alta confirmada amb el mateix SHA256 de les dades de curs, participants, pagador i opcions, es retorna el mateix token de pagament sense nous INSERT ni SMTP. Una clau amb dades diferents falla. Dos intents simultanis amb la mateixa clau es reconcilien amb `PRIMARY KEY (REQUEST_KEY)`, inserit dins la transacció: la segona petició que perd la cursa fa `ROLLBACK`, consulta el resultat confirmat i no duplica el grup. Pot haver-hi més d'un **correu intern pre-INSERT** en una cursa concurrent, però cap segon COMMIT amb la mateixa clau.
- No s'ha creat un `UNIQUE(IDPAG)` a `inscripcions`; els membres d'un GRUP legítim comparteixen número, mentre que el journal requereix un IDPAG per compra confirmada.

### Estat durable del correu d'alta — no confondre amb el rebut del cobrament

- La fila confirmada inclou `NOTIFICATION_STATUS`: `PENDING` inicial (crash/desconeixement), `SMTP_ACCEPTED` si **cadascun dels cinc `MailSMTPComvive::enviat()` post-COMMIT** retorna `true`, o `REVIEW_REQUIRED` si hi ha una fallada detectada. S'actualitza `NOTIFICATION_CHECKED_AT` amb el resultat del transport. `SMTP_ACCEPTED` **no significa entregat a la bústia**.
- Una excepció o `send()=false` post-COMMIT no desfà els alumnes ni genera una altra alta. Si falla també el registre de l'estat, `PENDING` continua sent evidència durable per revisar manualment. **No hi ha reintent SMTP automàtic ni garantia d'exactly-once email**: en una caiguda entre SMTP i actualització, la recepció és indeterminada. Cal conciliar abans de reenviar, per evitar duplicats.
- Els correus interns previs al COMMIT continuen sent la via de rescat funcional acordada; la seva acceptació real en SMTP i la política de fallada queden pendents de prova i validació. El flux PAY/SIF i la outbox del rebut GRUP #882 no s'han alterat.

### Consulta operativa (només lectura, a executar per l'operador quan hi hagi migració)

```sql
SELECT IDPAG, NOTIFICATION_STATUS, COMMITTED_AT, NOTIFICATION_CHECKED_AT
FROM group_enrollment_attempts
WHERE NOTIFICATION_STATUS IN ('PENDING', 'REVIEW_REQUIRED')
ORDER BY COMMITTED_AT ASC;
```

### Evidència i bloquejos que resten

- **80 assercions estàtiques conformes** executades sobre els blobs de GitHub en un entorn JS que emula `fs` i `assert`; només el tram del test anterior a la lectura completa de `intranet/Intranet.php`. No són una suite Node nativa ni validacions PHP sintàctiques, MySQL o SMTP reals.
- Pendents P1: controlador de sessió/serialització i cicle de vida de l'intent; `php -l` de la classe en el seu checkout PHP real; concurrència MySQL amb dues connexions, crash després de COMMIT, errors al segon participant, status PENDING/REVIEW_REQUIRED, revisió del motor real i dades. El tall SQL ha d'incloure el comptador `idpag_sequence` i `group_enrollment_attempts` junts, per cada BD WEB corresponent; mai fer-ho en PROD sense backup, verificació dels escriptors i autorització.
- Estat: **IMPLEMENTAT EN BRANCA / NO MERGE / NO DEPLOY**. No s'han enviat correus, cobraments ni migracions en aquest treball.


## Connexió del controlador GRUP recuperat i frontera HTTP (14/10/2026)

**Font real recuperada:** `codi-drive/web-actual/ajax/enviaDades_DescompteGrup.php` (blob `039101aacd103184f7315348f6f5bed4b1b5b32d`). La ruta històrica feia `session_start(); unserialize($_SESSION['descompteGrup']); ->enviarDades(...); $_SESSION['descompteGrup'] = serialize($descompteGrup)`, cosa que **confirma com es conserva l'objecte i la seva clau d'intent dins la mateixa sessió**. La crida original i el JS `mostrarDescompteGrup.min.js` són mutadors HTTP **GET**; no són acceptables com a contracte nou d'alta segura. La còpia històrica i `original/` no s'han modificat.

**Nou controlador staging** `web/ajax/enviaDades_DescompteGrup.php`: POST obligatori amb `405` en GET, sessió obligatòria, CSRF random de 256 bits vinculat al resum del formulari, validació dels inputs, deserialització i validació de `DescompteGrup`, execució de `enviarDades`, guardat de l'objecte actualitzat a sessió i retorn del token d'intent. Una fallada informa d'error HTTP sense difondre SQL, SMTP ni dades personals. El resum emet el hidden `#grup-inscripcio-csrf` per a la crida POST.

**Client executable corregit DIRECTAMENT** `web/js1619773569/mostrarDescompteGrup.min.js`: fitxer WEB versionat a partir del blob JS històric `cedfc5935f18d261baa04a50ee250df5bd845671` (commit `7f022eb`). Aplica POST+CSRF al formulari, el retorn al mateix origen i transforma totes les 27 referències restants a `https://www.prisma.cat/` en rutes relatives WEB del mateix entorn. Ja no és un patch per aplicar manualment. `original/` i `codi-drive/` continuen intactes. La pàgina pública legacy `pagina_descompte_grup.php` i diversos AJAX/assets encara no han estat promocionats ni provats: **la presència del JS i controlador no autoritza desplegament de la WEB parcial**.

L'existència del controlador confirma el patró de serialització de la sessió en el codi **històric**, però **encara no acredita la integració del nou JS i l'endpoint al servidor** ni el tractament després de caducar la sessió. Els reintents amb sessió perduda retornen error (no es recupera per DNI, email ni últim IDPAG). El journal està vinculat a la clau de la sessió, i no es poden deduir intents aliens.

**Comprovació estàtica local del codi GitHub:** 91 assercions conformes sobre 14 blobs, utilitzant un entorn JavaScript que emula el `fs` i `assert` del runner i s'atura abans del fitxer `intranet/Intranet.php` d'1,5MB. No s'ha executat `php -l` real del paquet complet ni validació de dependències al hosting, ni tests MySQL/SMTP, ni navegador E2E.

### Criteris de prova específics per a la frontera GET → POST

- `GET /ajax/enviaDades_DescompteGrup.php` → 405 i cap mutació.
- POST sense sessió, sense CSRF, CSRF erroni o caducat → 403/409 i cap reserva ni correu.
- POST vàlid amb objecte de sessió → IDPAG reservat, primer SMTP intern, transacció GRUP, journal confirmat, correus després del COMMIT; retorn original.
- POST repetit amb la mateixa sessió i dades → mateixa resposta, cap segona alta. POST amb igual clau però dades canviades → error, sense reutilització indeguda.
- Caiguda entre COMMIT i guardar `$_SESSION` → la clau ja era a la sessió del pas anterior i el journal pot resoldre el reintent. Provar-ho en dos processos PHP i dues connexions MySQL.
- Confirmació/retorn només al WEB del mateix entorn; evitar ruta hardcoded de producció en DEV/PRE.

**Gate:** DRAFT / NO MERGE / NO DEPLOY fins a integrar el client POST, passar lint, proves de sessió, MySQL, SMTP simulat i compatibilitat de dependències WEB.

**Comprovació addicional del JS històric:** reconstruït el delta selectiu en memòria sobre el blob `cedfc5935f18d261baa04a50ee250df5bd845671` i analitzat el JavaScript complet amb el parser JS (equivalent a `new Function` sense executar-lo): **sintaxi PASS**. No és un `git apply --check` ni una prova de navegador.


### Aplicació directa del JS (14/10/2026)

S'ha abandonat el fitxer `.patch` provisional perquè l'única transformació necessària ja està incorporada al fitxer real de `web/js1619773569/mostrarDescompteGrup.min.js`, sense modificar els originals ni `codi-drive/`. Els tests de contracte comproven ara **aquest fitxer executable**, no un diferencial textual. El directori `web/` encara no conté la pàgina completa ni els endpoints històrics requerits per tot el GRUP; no confondre aplicació directa del JS amb E2E acabat.


## Aplicació efectiva de les dependències WEB i INTRANET (14/10/2026)

La petició de la responsable és **aplicar els canvis al codi**, no lliurar patches per aplicar. En aquesta continuació s'han incorporat directament a la PR #886:

- `web/pagina_descompte_grup.php` i `web/css1619773569/descompte-grup.min.css`, derivats selectivament del WEB històric. La pàgina referencia el JS de la branca amb versió `idpag886-1` i rutes pròpies de l'entorn, no un CSS ni JS de producció.
- `web/ajax/mostrar_pagina_descompte_grup.php`, `mostrar_formulari_inscripcions_grup.php`, `mostrar_formulari_dades_contacte.php`, `mostra_dades_curs_i_grup.php`, `afegirAlumne_desompteGrup.php`, `mostrar_resum_dades_descompte_grup.php` i `mosrar_cursos_descompte_grup.php`: fitxers PHP reals, amb conservació de l'objecte de sessió. Els endpoints de lectura mantenen GET; la mutació d'afegir participant usa **POST + CSRF** emès a la pàgina del grup, igual que la confirmació final. Les còpies `original/` i `codi-drive/` no s'han modificat.
- `web/js1619773569/mostrarDescompteGrup.min.js`: mutació d'afegir participant convertida de GET a POST+CSRF directament (`d0bdf35`), sumada a l'enviament final POST+CSRF ja aplicat. Les URLs de WEB són relatives al host actual.
- `web/.htaccess`: el bloqueig de `pagina_descompte_grup.php` es limita ara a peticions **directes** comprovades amb `THE_REQUEST`. El rewrite intern de `/descompte-curs-grup` a la pàgina ja no és bloquejat per la regla anterior, mentre que la ruta física pública continua protegida (`a50adcf`).
- `intranet/IntranetProva.php` s'ha promocionat amb el seu únic càlcul de nou IDPAG corregit i les seves dependències internes de connexió d'escriptura diferenciades, sense tocar l'original. `intranet/Intranet.php` i `IntranetProva.php` creen ara `LegacyConnexioWeb` (264 i 260 instanciacions, respectivament). `intranet/LegacyConnexioWeb.php` és el connector d'escriptura; `intranet/ConnexioWeb.php` de lectura UC-001 queda íntegre. **No reemplaçar ni barrejar els connectors**. Els tres patches històrics a `intranet/legacy-idpag/` són només evidència d'alternatives, no pendents d'aplicació.

### Comprovacions executades de contingut GitHub

- `web/tests/group_enrollment_channel_contract_test.cjs`: **44 assercions PASS** sobre 13 fitxers reals, emulant la lectura `fs` i `assert` de Node. Inclou presència dels 8 endpoints GRUP, POST+CSRF de participants/final, fitxer de pàgina/CSS i `.htaccess`.
- `intranet/tests/idpag_writer_boundary_static_contract_test.cjs`: **25 assercions PASS** sobre 5 fitxers, inclosos els dos blocs PHP de 1,49 i 1,46 MB recuperats pel seu SHA de GitHub. Comprova que no subsisteixin constructors de la classe de lectura en els dos fitxers legacy i que ambdós reservin IDPAG amb el connector d'escriptura.
- `web/tests/idpag_persistent_allocator_static_contract_test.cjs`: **107 assercions PASS** de l'arbre de la PR amb el `intranet/Intranet.php` gran incorporat al contracte emulat.
- No s'ha executat una suite Node CLI nativa, `php -l`, SQL/MySQL 8, SMTP o navegador. Els PASS anteriors són d'inspecció estructural del codi que ja és a GitHub; no s'han fet passar com a E2E.

### Gating no resolt amb aquesta aplicació directa

1. Validar que el hosting té les dependències i la configuració externa real d'INTRANET (`parametres-connexio-web.php`), i contrastar les seves versions amb els blobs revisats. La carpeta INTRANET continua parcial i conté adaptadors UC-001 no desplegables en bloc.
2. Aplicar les migracions WEB **només quan el tall d'escriptors estigui autoritzat**, després de verificar màxims IDPAG de totes les fonts i els motors InnoDB, amb còpia de seguretat.
3. Executar PHP lint, tests Node natius, prova de dues connexions MySQL, rollback en alta GRUP, SMTP simulat i recorregut HTTP navegador incloent caducitat i repetits. No atribuir aquests resultats als workflows GitHub Actions actualment sense registres recuperables.
4. Coordinar amb els fronts de PAY/SIF abans d'activar el pagament. La #886 no substitueix el callback, la liquidació ni l'outbox de rebut GRUP de la #882.

**Estat:** codificació de les dependències indicades incorporada en branca; **NO MERGE / NO DEPLOY** fins a les comprovacions d'entorn, i no declarar el circuit executable en producció per l'existència dels fitxers.


## Verificació prèvia a la fusió de #886 (14/10/2026)

Tall de comparació previ: `main=e909d4bb83afbd8ec5c21041008a4fcda135cbb0`, branca de la #886 amb `behind=0`, `ahead=84`, `mergeable=true` al tall consultat; la SHA del head pot canviar amb aquest commit documental.

Proves avaluades sobre blobs GitHub de la branca (mòduls Node `fs`/`assert` emulats en JavaScript, NO un procés Node CLI natiu sobre checkout):
- `web/tests/idpag_persistent_allocator_static_contract_test.cjs`: **107/107 PASS**.
- `web/tests/group_enrollment_channel_contract_test.cjs`: **44/44 PASS**.
- `intranet/tests/idpag_writer_boundary_static_contract_test.cjs`: **25/25 PASS** (inclosos els dos blobs PHP grans).
- Parser JavaScript de `web/js1619773569/mostrarDescompteGrup.min.js`: sintaxi PASS; sense navegador.

**Proves i configuracions diferides:** [issue #887](https://github.com/orgmeriemprismacat-del/verifactu/issues/887). Inclou PHP lint, Node CLI natiu, MySQL 8 amb 2 workers, rollback, SMTP simulat, HTTP/replay, hosting INTRANET, migracions WEB per entorn, CI i release WEB–PAY–SIF. Cap migració, correu real, pagament, flag o deploy executat.

**Autorització funcional de la responsable (14/10/2026):** fusionar el codi de la branca a `main`, mantenint les proves que requereixen entorn com a tasques obertes. No autoritza activació o desplegament a producció.
