# INTRA DEV · Diagnosi de «Gestionar accessos» (15/11/2026)

**Àmbit:** exclusivament `https://intranet-dev.prisma.cat/developer/gestionar-accessos/`, no INTRA PRE/PROD.  
**Incidència comunicada:** «Accés no autoritzat o funcionalitat no disponible.» i impossibilitat de generar contrasenyes per a usuaris de DEV.  
**Decisions vigents:** `DEC-INTRA-ACCESS-MANAGER-2026-11-04-01` (rol SUPERADMIN restringit) i `DEC-INTRA-ERROR-PAGE-2026-11-15-01` (errors visualitzats al mateix login INTRA DEV).  
**Estat:** correcció de diagnosi en branca; ni SQL real, ni HTTP autenticat, ni FTP, ni escriptures verificades. **NO-GO per activar reset de contrasenyes o publicar PRE/PROD.**

## Diagnòstic diferencial (no confondre el missatge genèric)

El controlador `app/pages/gestionar-accessos.php` agrupa actualment els errors 401/403/503 amb un mateix text. La correcció conserva els codis i totes les ACL, però dibuixa el component `IntranetErrorPage` de la intranet: «Error 401» (sessió), «Error 403» (permís), «Error 503» (configuració o BD). No mostra als navegadors claus privades, noms SQL, classe d'error o compte consultat.

- **401:** no hi ha sessió `PRISMA_INTRA_DEV_SESSION` revalidada, o `dev_seen_at` supera 30 minuts. Sortir i entrar per `/` com a `meriem_developer` (usuari i contrasenya només al formulari HTTPS, mai en URLs o captures).
- **403:** no és un dels dos titulars previstos o no consta el rol numèric `SUPERADMIN` a `usuaris.ROLS` i a la fila d'`apartats`; també és possible que el menú no reconegui una fila protegida única.
- **503:** `SIF_ENV` no és `development`, no carrega el runtime privat, no es pot connectar a `intra_dev`, el seu `server_uuid` no coincideix amb `private/config/intra-dev-access.json`, l'apartat està duplicat/absent, falta el rol, o una altra dependència falla.

Els logs existents diferencien `INTRA_ACCESS_MANAGER_RUNTIME_FAILED`, `INTRA_ACCESS_MANAGER_ENV_NOT_DEV`, `INTRA_ACCESS_MANAGER_SESSION_NOT_VALID`, `INTRA_ACCESS_MANAGER_OWNER_DENIED` i `Intranet access manager authorization/role lookup failed`. Consultar el HTTP status de la pestanya Xarxa del navegador i el registre PHP del mateix minut, sense copiar dades sensibles.

Amb aquesta candidata desplegada, les noves traces `INTRA_ACCESS_MANAGER_DB_FAILED stage=...` i `INTRA_ACCESS_MANAGER_AUTH_FAILED stage=...` identifiquen la fase de fallada (connexió, scope privat, identitat de BD, ruta protegida, ACL, rol). Només s'hi registra la classe PHP, mai l'excepció completa ni les variables d'entorn.

## Evidència HTTP real aportada el 15/11

- `21:11:54–21:12:00` hora local: peticions GET a `/developer/gestionar-accessos/` responen `503`.
- `error_log` del PHP desplegat: `Intranet access manager authorization/role lookup failed: RuntimeException`.
- Això acredita que el controlador arriba al bloc `try` d'autorització després de superar el control inicial de sessió/titular. **No** acredita que les ACL siguin vàlides, que la fila de ruta sigui única ni que la connexió del writer funcioni.
- La resposta manté la capçalera CSP i el cos d'error de la versió antiga; el diagnòstic de la PR no està desplegat al moment del log.
- Un `RuntimeException` amb HTTP 503 pot correspondre a `PROTECTED_ROUTE_NOT_UNIQUE`, `DATABASE_IDENTITY_NOT_VERIFIED`, `WRITER_NOT_CONFIGURED`, `SUPERADMIN_MAPPING_NOT_UNIQUE` o `ROLE_CATALOG_EMPTY`, entre d'altres. La causa exacta **no es pot inferir només del nom de la classe**.
- Aquesta branca afegeix codis `reason` fixos als logs privats i un resum SQL inicial de només lectura per comparar aquests estats sense revelar secrets.

### Contrast SQL aportat el 16/11/2026

Consulta de `intra_dev` facilitada per l'operadora:

| BD | rols_superadmin | rutes_gestor | rutes_trobades | titular_amb_superadmin |
|---|---:|---:|---|---:|
| intra_dev | 1 | 1 | `125: /developer/gestionar-accessos/` | 1 |

Aquesta evidència descarta la manca o duplicació de la ruta canònica i del rol, i confirma que `meriem_developer` el té a **la instància consultada des de phpMyAdmin**. Queda per acreditar que `apartats.ROLS_VISUALITZAR` de la fila 125 inclou el rol, i sobretot que el PHP del hosting es connecta a aquest mateix servidor. A `main`, el gestor fa servir **el writer fins i tot per a GET** si `INTRANET_ACCESS_MANAGER_ENABLED=1` i `INTRANET_ACCESS_MANAGER_WRITE_ENABLED=1`, una causa probable del 503 quan la connexió d'escriptura està incompleta. La candidata canvia el GET a canal de lectura, sense desprotegir les mutacions POST.

No tornar a crear rols ni executar les migracions 000003/000006 com a primer pas; l'estat de la taula compleix la seva finalitat.

## Preflight amb phpMyAdmin (només lectura)

**Antecedent verificat 07/11/2026:** phpMyAdmin ja mostrava `SUPERADMIN` ID 78, `meriem_developer` i `77922662` amb rol 78, 110/110 apartats amb visualització per 78, i `access_manager_audit` creada. Per tant, **no repetir les migracions del rol ni recrear la taula d'auditoria**; les consultes següents només permeten comprovar si el servidor actual ha canviat de dades o de ruta després del desplegament. La migració de reubicació sota Developer queda per verificar contra la BD actual.


1. Seleccionar **intra_dev**. Executar `intranet/database/diagnostics/2026_11_15_access_manager_readonly_dev.sql`. No executar cap migració d'alta, `UPDATE`, ni canviar contrasenyes per diagnosticar-ho.
2. L'històric de la instància espera un sol rol `SUPERADMIN` (ID 78 documentat) i comptes `meriem_developer` (ID 17) i `77922662` (ID 1), cadascun amb **exactament una** pertinença a aquest rol, sense canviar altres rols.
3. Ha d'existir **exactament una** fila d'`apartats` entre les tres URL compatibles; l'estat final esperat és `ID=125`, `URL=/developer/gestionar-accessos/`, `NOM=Gestionar accessos`, fill de l'únic apartat Developer existent, amb les tres ACL reservades a `78`. Si falta la migració `2026_11_07_000006_access_manager_under_developer_dev.sql`, revisar el seu preflight abans de considerar-la; no executar-la a cegues.
4. La taula `access_manager_audit` ha d'existir per a POST i contenir `before_value` i `after_value` (comprovar esquema abans d'activar la mutació). El script SQL de diagnosi només comprova l'existència de la taula.
5. Comprovar que s'han publicat `public/.htaccess`, `public/gestionar-accessos.php`, `app/pages/gestionar-accessos.php`, `app/IntranetAccessManagerRoute.php`, `app/IntranetErrorPage.php`, el CSS d'errors, i el shell. Un merge de GitHub no implica un desplegament FTP.

## Desbloquejar l'escriptura és un pas separat

Per **consultar** el panell, el codi actual no exigeix `INTRANET_ACCESS_MANAGER_ENABLED=1`, tot i que algunes guies antigues indicaven el contrari. **Correcció de robustesa en aquesta PR:** un `GET` autoritzat sempre es connecta amb el lector configurat i posa la sessió SQL en mode només lectura, encara que els flags d'escriptura estiguin a `1`; només una sol·licitud `POST` autoritzada pot demanar la connexió del writer. Això evita que un writer pendent impedeixi obrir el panell, però no activa ni simula les escriptures. Les operacions POST exigeixen simultàniament:

```ini
INTRANET_ACCESS_MANAGER_ENABLED=1
INTRANET_ACCESS_MANAGER_WRITE_ENABLED=1
INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=1
```

Per a les escriptures també cal un **writer SQL amb privilegis mínims**, amb les variables privades `INTRANET_ACCESS_MANAGER_DB_DSN` (dbname=intra_dev), `INTRANET_ACCESS_MANAGER_DB_USER`, `INTRANET_ACCESS_MANAGER_DB_PASSWORD`, i la identitat de servidor verificada en manifest. No habilitar els tres flags a cegues: abans validar POST, CSRF, auditoria, rollback, codificació de credencial compatible amb el login i cap accés a PROD. No copiar secrets, contingut de PASSWORD ni claus al xat ni a Git.

**Límit funcional important:** el login de DEV només accepta `meriem_developer` (ID 17) i, si s'autoritza al manifest privat, `77922662` (ID 1), segons `IntranetDevAllowedAccount::expectedId()`. Restablir la contrasenya d'un altre compte no l'autoritza a iniciar sessió! Per permetre a nous usuaris entrar-hi, cal un mecanisme DEV d'alta/autorització explícit, amb rol i revocació, independent del restabliment de la credencial. **PENDENT DE DECISIÓ i d'implementació.** No eliminar la allowlist ni donar `SUPERADMIN` a altres comptes per resoldre aquesta incidència.

## Criteris de validació

- Usuari tècnic autoritzat: GET 200 i mateix shell quan la BD/ACL és correcta; 401 per sessió caducada, 403 sense propietari/rol/ACL, 503 amb dependències absents, sense revelar informació interna.
- Usuaris sense `SUPERADMIN`: sempre denegats encara que coneguin l'enllaç.
- Consulta: els tres formularis visibles, però els botons de mutació deshabilitats fins a autorització i preflight complet.
- Reset: només després de validar un canvi d'una persona de prova no protegida, un únic audit `PASSWORD_RESET`, no es registra cap secret i el login real accepta la contrasenya generada **quan el compte estigui autoritzat per al login DEV**.
- Proves locals estàtiques **no substitueixen** MySQL8/HTTP, revisió de permisos ni desplegament.

Enllaços: [decisió SUPERADMIN](../../00-control/01-governanca/DEC-INTRA-ACCESS-MANAGER-2026-11-04-01.md), [shell compartit](INTRA-DEV-GESTIONAR-ACCESSOS-SHELL-2026-11-07.md), [migració de menú](../../intranet/database/migrations/2026_11_07_000006_access_manager_under_developer_dev.sql).


## Actualització del 16/11/2026 · Escriptura necessària, separada del GET

La responsable ha confirmat que el gestor **ha de poder desar** rols i permisos. El codi de la PR #1806 es trasllada selectivament sobre el main actual i s'hi afegeix la verificació de configuració privada d'escriptura. La consulta GET usa sempre el lector de `intra_dev`; les operacions POST requereixen el writer dedicat, els dos flags, sessió, SUPERADMIN, ACL, CSRF i auditoria dins la mateixa transacció. Quan no hi ha writer configurat, el GET obre però els botons no queden activats.

El desplegament de DEV requereix **privilegis SQL mínims reals** i secrets en el fitxer privat `intranet/private/config/runtime-secrets.ini`, sense copiar-los a Git. Concedir SELECT sobre `usuaris`, `rols` i `apartats`; UPDATE de `usuaris.ROLS` i de les tres ACL de `apartats`; i INSERT en `access_manager_audit`. No activar l'UPDATE de `usuaris.PASSWORD` fins a validar el login amb credencials generades. El writer ha de veure `DATABASE()=intra_dev` i el mateix `@@server_uuid` del manifest privat V2.

```ini
SIF_ENV=development
INTRANET_ACCESS_MANAGER_ENABLED=1
INTRANET_ACCESS_MANAGER_WRITE_ENABLED=1
INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=0
INTRANET_ACCESS_MANAGER_DB_DSN="mysql:host=HOST_PRIVAT;port=3306;dbname=intra_dev;charset=utf8mb4"
INTRANET_ACCESS_MANAGER_DB_USER="USUARI_SQL_MINIM"
INTRANET_ACCESS_MANAGER_DB_PASSWORD="CONTRASENYA_PRIVADA"
```

Verificar a Comvive: 200 del GET amb dos flags activats; POST vàlid d'edició d'un rol/apartat de prova; abans/després a la BD; EXACTAMENT una fila d'auditoria; POST sense CSRF 403; flag OFF 403; writer sense permisos 503 i rollback; cap escriptura amb GET. La selecció d'usuaris ja no té un `LIMIT 200`: el llistat es construeix de `usuaris`. La pantalla de contrasenyes resta separada pel seu tercer flag i el login DEV continua subjecte a la seva allowlist, que no es modifica.

**Estats:** DOCUMENTAT i IMPLEMENTAT en codi candidat; comprovacions estàtiques possibles. PHP natiu/MySQL/HTTP/FTP, credencials reals, grants i desplegament DEV no verificats aquí. PRE/PROD no modificats. No considerar GO de reset ni publicar secrets.


## 17/11/2026 · Nou 403 en «Gestionar accessos»

El text de la nova pantalla 403 no és prova suficient que falti el rol. La denegació pot provenir del titular, la pertinença a SUPERADMIN, el `apartats.ROLS_VISUALITZAR` de la fila protegida o el guard del shell compartit. La correcció sobre `main` unifica la comparació dels IDs del rol al menú i a la pàgina (string/int), i elimina la segona connexió de lectura de l'ACL: el controlador comprova la ruta i l'ACL amb la mateixa connexió `intra_dev` que ja ha validat `DATABASE()` i `@@server_uuid`. Exigeix igualment SUPERADMIN en sessió i en l'ACL protegida; no altera cap grant SQL ni permet altres usuaris.

**Diagnòstic efectiu a Comvive, només lectura:** executar `intranet/database/diagnostics/2026_11_15_access_manager_readonly_dev.sql` amb `intra_dev` seleccionada. Revisar especialment `ROL_TOTAL=1`, `RUTES_TOTAL=1`, `TITULAR_AMB_ROL=1` i `RUTA_AMB_ACL_SUPERADMIN=1`; si és fals, cal reparar les dades concretes amb aprovació, no donar permisos automàticament. Buscar al log PHP `INTRA_ACCESS_MANAGER_OWNER_DENIED`, `INTRA_ACCESS_MANAGER_SUPERADMIN_ROLE_DENIED`, `INTRA_ACCESS_MANAGER_PROTECTED_ACL_DENIED`, `INTRA_ACCESS_MANAGER_AUTH_FAILED` o `INTRA_ACCESS_MANAGER_SHELL_FAILED`. Cap d'aquests codis no revela identitat, contrasenya o SQL intern.

**Validació:** regressió nova de l'ID 78 com string i int, casos de denegació i source contract de la ruta; tests estructurals revisats. **No és prova d'HTTP real o de l'estat de `intra_dev` a Comvive**, i encara cal verificar l'accés real de la sessió afectada. Aquesta correcció no toca les operacions POST, writer, CSRF, audit, reset de contrasenyes ni PRE/PROD.
