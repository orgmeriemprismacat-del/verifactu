# UC-107 — Tercer tall: validació del precheck i BES CANVIA (16/10/2026)

> **RECTIFICACIÓ FUNCIONAL 16/10 — SUPERADA PER** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md): el criteri de duplicat **ja existia al codi original** i és **DNI + CURS + ANY + MES amb `INSC CURS` 0/1** (pagament pendent inclòs). Les mencions antigues «decisió de clau/estats pendent» descriuen un tall obsolet, **no** la situació funcional vigent. Queden pendents el control transaccional dins dels escriptors, la recuperació i la privacitat. **Proves d'entorn, concurrència i E2E: [PENDENTS AL FINAL DE TOT EL DESENVOLUPAMENT](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md), sense executar ara**. Els PASS locals citats són històrics i NO acrediten el nou HEAD.


> **ACTUALITZACIÓ · SUPERAT PARCIALMENT PER [04](04-error-doble-mutex-2026-10-16.md):** l'evidència més recent és **95/95 PASS** PHP en lloc de 84/84; la nova excepció conserva simultàniament error principal i error d'unlock. Les 65 proves V8 del BES CANVIA continuen com a evidència del seu blob inalterat. UC-107 continua sense control transaccional integrat als writers.

**ESTAT: PARCIAL · NO-GO.** Aquest tall **SUPERA PARCIALMENT** el dossier [02](02-precheck-web-privadesa-2026-10-16.md) i conserva els antecedents 00/01. Cap merge, desplegament, FTP, DDL, activació de flags ni migració.

## SHA i governança

- Base original de #937: `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`; darrer `main` revisat: `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. Cap modificació a `main` dels fitxers UC-107.
- Llegits: `AGENTS.md`, protocol/registre de decisions, READMEs i fitxa/UML històrics UC-107. No hi ha política de reingrés aprovada per aquest canvi.
- Front #900: propietari d'`enviarInscripcio.php` i `enviarInscripcioAfiliat.php`, **NO fusionat**. Front #933: guard d'IDPAG ambigu a PAY/SIF, **NO fusionat**. Front #957: propietari vigent de `mostrarInscripcions.min.js`; #956 ha retirat la modificació competidora. #950 també afecta aquest JS. Comentari de dependència publicat a #957.
- No s'han modificat fitxers compartits amb #900/#933/#950/#957.

## Comparació amb fonts històriques

| Fitxer | Original | Codi-drive | Main (inici de PR) | Branca #937 |
|---|---|---|---|---|
| `web/ajax/inscripcioDuplicada.php` | `1fc459f` GET / ID / num_rows() | `b023109` | `b023109` | **adaptat** `ca16842`: num_rows propietat, no ID, validació |
| `web/js1619773569/mostrarBescanvia.min.js` | `f5a9e62` GET + DNI a URL | `a67f8fb` POST | `f689917` POST i URL per entorn | **adaptat** `dd3df07`: valors explícits, errors fail-closed |

**No s'ha copiat cap fitxer antic**. La diferència de hash no implica error; s'han preservat POST, rutes WEB/PAY per entorn i la lògica actual de bescanvi.

## Correccions runtime publicades

**Precheck PHP** (`web/ajax/inscripcioDuplicada.php`, blob `ca168422637e419caafaaf9938fc88a5e4163b1c`):
- SQL preparat `SELECT 1 ... LIMIT 1`, resposta buida o `DUPLICATE` sense ID_INSC.
- Repara l'error de tractar `mysqli_stmt::num_rows` com a mètode.
- Validació abans d'obrir la BD: camps escalars no buits, any amb quatre dígits, longitud de DNI 10, edició 2 i curs 10 (màxims WEB), caràcters de control. GET/POST preservats per compatibilitat, errors genèrics 400/405/503, headers no-store/text/plain/nosniff.
- **Límit:** continua existint un oracle binari d'existència de matrícula. GET amb DNI als altres consumidors i l'autorització de titularitat queden a coordinar amb #957.

**BES CANVIA JS** (`web/js1619773569/mostrarBescanvia.min.js`, blob `dd3df07bccbdb3b3597f803c82738dd9345c9095`):
- La consulta al precheck ja és **POST**, heretada de codi-drive i preservada a main.
- Només `msgInscDupl === ''` permet enviar el POST d'alta; només `'DUPLICATE'` es classifica com a coincidència. Les respostes inesperades (també `[]`, `0`, HTML d'error o IDs històrics) bloquegen l'alta amb error genèric.
- El callback de fallada de transport amaga els modals i **no repeteix el POST**. No s'han canviat cobraments, codi del regal ni confirmació.

**Mutex / adapter PHP**: preparats a la mateixa PR, sense caller connectat, sense prova MySQL. No es pot declarar una única alta transaccional per la mera existència d'una classe.

## Proves i evidència reproduïble

| Exercici | Resultat | Límit |
|---|---|---|
| PHP 8.4.24: 9 lints | **PASS 9/9** | Sense MySQL real |
| Classificador | **PASS 9** | Offline |
| Endpoint real amb BD simulada | **PASS 16** | Sis casos 400 abans de BD; sense Apache |
| Mutex | **PASS 26** | Fake store |
| Intercalació Fibers | **PASS 11** | Simulació, no dues connexions MySQL |
| mysqli adapter | **PASS 10** | Adapter simulat |
| **PHP total** | **72/72 PASS** | SHA dels fitxers iguals als blobs GitHub |
| V8: test versionat del BES CANVIA real, emulació de mòduls Node | **65/65 PASS** | No Node CLI/browser real |

Blobs PHP revalidats byte a byte: endpoint `ca168422637e419caafaaf9938fc88a5e4163b1c` i test `8b850cad8e23fa43e587cac0a786ddd4a515ac9f`. Blobs JS/test: `dd3df07bccbdb3b3597f803c82738dd9345c9095` i `dfb3952c2886e5d0267bd53ac4376d7a6d18a846`.

GitHub Actions del head anterior: workflows en **FAIL**, jobs amb `steps=[]`; **no acreditar execució de CI** ni atribuir fallades al codi d'UC-107.

**NO EXECUTAT:** MySQL 8 amb dues connexions, HTTP/Apache, sessions/autenticació, enviament SMTP, Redsys, AEAT, execució E2E WEB-PAY-SIF, PRE/DEV, migracions i proves d'entorn expressament ajornades.

## Bloquejos reals i continuació

1. **Decisió funcional pendent:** identitat verificada, document/correu, estats 0/1/D/M, baixa, reingrés, nova edició, canvi de curs, importacions. No imposar UNIQUE(IDPAG) ni UNIQUE(DNI,CURS,ANY,MES) sense validar excepcions.
2. **#900**: integrar el mateix mutex amb tots els writers rellevants abans d'IDPAG i SMTP, mantenir-lo fins al COMMIT de matrícula i provar concurrència. Sense patch competidor a #937.
3. **#957**: autorització de consulta prèvia, privacitat GET i coherència amb la UI principal. El POST per si sol no demostra titularitat.
4. **BES CANVIA i altres canals**: el JS està fail-closed, però l'alta server-side continua sense la garantia universal d'unicitat. Cal integrar la política i provar el recorregut complet.
5. **Entorn**: verificar esquema/índexs/collations reals, IDPAG i recuperació després d'SMTP/INSERT incert, conciliació del pagament i factura sense duplicació.

**VEREDICTE: PARCIAL / NO-GO.** No confondre proves offline satisfactòries amb una UC acabada o desplegada.


## Revalidació posterior — font del writer BES CANVIA, UC-018 aparcada

- `web/ajax/enviarInscripcioBescanvia.php` a main blob `cc2ea689b5f5636de5f56ab2b70e291e27fc7307`: l'escriptor **ja** obre transacció i fa `SELECT FACT_REL, USAT FROM regal WHERE CODI=? FOR UPDATE`. Si USAT assenyala matrícula, valida sota lock la mateixa alta; si no, busca candidats per `pag_observacions` abans de reservar IDPAG i inserir.
- **Defecte de codi observat estàticament:** al camí `USAT=0`, després de `store_result()`, es crida `$stmt->num_rows()` (aprox. línia 525). El statement retornat per `ConnexioBBDDSTMT::prepare` és un `mysqli_stmt` natiu, que exposa `num_rows` com a **propietat**. La crida de mètode pot generar `Error` i interrompre la primera alta; `catch(Throwable)` provoca rollback. **REVISIÓ ESTÀTICA: FAIL del contracte API**, no és prova MySQL/PHP executada del writer.
- **Conservació:** el lock del regal cobreix el mateix `CODI`, però **no** la clau persona+curs+edició quan entren dos codis diferents. No confondre idempotència per regal amb unicitat UC-107.
- **PR propietària:** #837 de UC-017/018 està explícitament **APARCADA / NO-GO**. S'hi ha publicat el defecte i la prova necessària (USAT=0, 0/1/2 candidats, replay, concurrència i SIF/SMTP). No s'ha modificat el writer ni reactivat UC-018.
- **NO EXECUTAT:** comprovació PHP amb mysqli real, MySQL transaccional i E2E de regal; respectar l'ajornament explícit de #837. Tampoc no s'ha inferit que l'escriptor de regal estigui complet perquè conté un `FOR UPDATE`.

**SUPERADA PARCIALMENT** qualsevol lectura anterior de BES CANVIA com a sense protecció transaccional: hi ha control per codi de regal, encara que manté el defecte API i no és la protecció global d'UC-107.

## Quarta revisió del mutex — reentrada i pèrdua de sessió (16/10/2026)

**Aquest apartat SUPERA PARCIALMENT el recompte anterior de 72 assercions, però no canvia el NO-GO.** `main` revalidat: `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. La PR #937 continua aïllada, sense modificar cap escriptor compartit.

### Defecte i correcció en branca

La documentació oficial de MySQL 8 [GET_LOCK / IS_USED_LOCK](https://dev.mysql.com/doc/refman/8.0/en/locking-functions.html) confirma que la **mateixa sessió pot adquirir repetidament el mateix nom de lock**, i ha de fer tantes alliberacions com adquisicions. El mutex anterior considerava qualsevol `GET_LOCK()=1` suficient i no verificava el propietari en sortir del callback. Això podia permetre reentrada amb una connexió reutilitzada, o un resultat d'èxit quan la connexió es perdia durant l'operació.

S'ha adaptat, **només en #937**:

- `web/inc/Uc107MysqliEnrollmentMutexStore.php`: abans de `GET_LOCK()` consulta `SELECT COALESCE(IS_USED_LOCK(?), 0) = CONNECTION_ID()` i **rebutja la reentrada pròpia** amb `UC107_REENTRANT_LOCK_FORBIDDEN`, sense incrementar el comptador. El nou `assertOwned()` comprova que el lock pertany a **aquesta** connexió, no només a un altre usuari del mateix servidor. Error/no propietat: bloqueig conservador.
- `web/inc/Uc107EnrollmentMutex.php`: afegeix `assertOwned` obligatori al contracte de l'adaptador i comprova la propietat immediatament després d'adquirir, després de llegir els candidats i **després que el callback torni**, abans de reconèixer `WRITE_ACKNOWLEDGED`. `finally` manté la crida a `RELEASE_LOCK()` i la comprovació d'error. **Una pèrdua després de COMMIT és resultat incert, mai èxit acreditat**: cal reconciliar abans de reintentar.
- Els mocks de proves s'han actualitzat al nou contracte; s'han afegit casos de connexió perduda abans de consulta, entre consulta i escriptura, i després que el callback retornés `persisted=true`; i de doble adquisició del mateix lock per la sessió MySQL simulada.

Aquests guards no acrediten autorització acadèmica, transacció confirmada ni deduplicació contra escriptors aliens que no utilitzin el mateix nom/servidor. El callback continua essent responsable de confirmar l'escriptura abans de `persisted=true`. L'ús de locks nominats requereix revisar topologia de servidores MySQL, `IS_USED_LOCK` disponible, permisos i esquemes DEV/PRE reals abans d'integrar-lo.

### Evidència del nou HEAD

- **PASS PHP CLI 8.4.24**: `php -l` en 9 fitxers; cinc runners: **9 + 16 + 32 + 11 + 16 = 84 assercions PASS**, sense MySQL real ni efectes externs. Els **nou blobs PHP exactes** coincideixen amb `git hash-object` local i GitHub de la branca.
- **JS**: es conserva el PASS V8 anterior de **65 assercions** sobre BES CANVIA, sense canvi del JS en aquest increment; no és navegador real.
- SHA exactes dels cinc fitxers PHP modificats: mutex `de896cb644e470687475fa0e5684c037d44e2177`; adapter mysqli `41ab73dd16655f5fbef72853b9abc98ea2e4aa78`; test mutex `a9404f272e34284672106a456ed411fe26320762`; test intercalació `dff2b97d7a887919e49345c73c708cd1d6599107`; test adapter `e5404fe72dcec3a4a82eee2421ab734eef32e818`.
- **NO EXECUTAT**: dues connexions MySQL 8 reals, locks de sessió reentrants efectius, fallada de xarxa enmig d'un COMMIT, HTTP/Apache, SMTP, Redsys i E2E DEV/PRE. No es fa cap operació de dades. Els FAIL de GitHub Actions sense passos acreditats continuen sense permetre afirmar CI PASS o FAIL de codi.

**Dependència per al front #900**: en integrar el mutex cal implementar el nou `assertOwned`, garantir que l'adaptador utilitza la mateixa connexió WEB que persisteix la matrícula, i no tornar a obrir una connexió silenciosament dins del callback. La consulta pot implicar latència; els timeouts i el resultat econòmic incert s'han de provar. **Cap canvi de #900, #933, #957 ni #837 en aquest increment.** UC-115 continua pausada i la política de reingrés no s'ha inventat.
