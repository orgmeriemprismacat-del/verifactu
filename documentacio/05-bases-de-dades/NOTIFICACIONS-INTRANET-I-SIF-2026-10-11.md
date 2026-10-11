# Model de notificacions INTRANET / SIF — 2026-10-11

**Estat:** DDL preparada en una branca; **NO executada** sobre `intra_dev`, sense writers ni interfície activats. No confondre esquema preparat amb funcionalitat desplegada.

## Decisió recuperada i omissió

El model de la intranet havia d'incorporar una taula nova **`notificacions`**. El fitxer `intranet/database/schema-next/intra_dev_greenfield_2026-10-10.sql` inclou 15 taules sense aquesta taula. `codis_errors_intranet` és un catàleg de codis, NO el registre d'avisacions per destinatari.

La migració `intranet/database/migrations/2026_10_11_000003_add_notificacions_and_recipients_dev.sql` afegeix **2 taules** a `intra_dev`, per tant 15+2=17 si la instal·lació parteix del greenfield actual. Aquesta migració és **additiva** i NO substitueix ni requereix tornar a importar el greenfield. No executar-la damunt una taula homònima amb dades sense migració de conciliació.

## Titularitat de la informació

| Origen | Font autoritativa | Què mostra la intranet |
|---|---|---|
| Intranet normal | Registre propi de notificacions + codi d'error catalogat | Safata d'avisos, lectura/descart/confirmació individual |
| Web / processos de gestió | Esdeveniments normalitzats via backend autoritzat | Avís contextual amb origen i correlació |
| SIF: AEAT, Redsys, PDF/QR, hashes, cua, conciliació, sincronització | `sif_dev.errors_verifactu` + `sif_incident_action` | Projecció mínima i enllaç segur a l'incident original |
| SIF: correus, missatges sortints | `notification_outbox` + `notification_delivery_attempt` | Estat operatiu, si cal; **no** són la safata d'avisos |

El panell propi del SIF continua com a gestor d'incidències, amb historial/assignacions/evidències i permisos. La intranet ordinària **no resol** ni edita `errors_verifactu` per un UPDATE a la seva projecció. L'accés des d'intranet a incidències SIF continua read-only fins a una acció expressa i autoritzada al SIF.

## Taules de la migració

- **`notificacions`**: UUID local, origen i ID d'esdeveniment, referència a incident SIF, categoria/codi/severitat, estat de l'origen per visualitzar, títol/missatge segur, recurs relacionat, URL controlada i correlació, timestamps i sincronització. `UNIQUE(ORIGEN_SISTEMA, ID_EVENT_ORIGEN)` bloqueja duplicats per reintents del mateix esdeveniment.
- **`notificacions_usuaris`**: destinataris autoritzats de la intranet, marques `VISTA_AT`, `LLEGIDA_AT`, `DESCARTADA_AT`, `CONFIRMADA_AT`. `PRIMARY KEY(NOTIFICACIO_ID, USUARI_ID)`; FKs locals a `notificacions` i `usuaris`. Confirmar la recepció **no** significa resoldre l'error ni fer una acció fiscal.

`UUID_INCIDENCIA_SIF` i `CORRELATION_ID` són **referències**, no claus foranes entre bases de dades ni hosts. No s'emmagatzema XML, dades bancàries, tokens, secrets, certificats, payloads fiscals ni adjunts sensibles a la safata d'avisos.

## Exemples d'esdeveniments a cobrir

1. Errors PHP/validació/operació de la intranet i errors coneguts del catàleg `codis_errors_intranet`.
2. Fallada en l'alta d'una inscripció o canvi de curs; duplicats i errors de sincronització WEB–INTRANET–SIF.
3. HTTP/AJAX fallit a web/packs (inclòs error 2620), quan el servidor el converteixi en esdeveniment fiable.
4. SIF `PENDING_RETRY`, `REVIEW_REQUIRED` o conciliació requerida; callbacks Redsys inconsistents, pagament cobrat sense factura o sense conciliació.
5. Retorn/error AEAT; problemes de registre, cadena/hash i emissió PDF/QR; fallada de workers.
6. Reobertura/resolució al panell SIF: actualitzar projecció i lectura sense crear un expedient fiscal nou.

## Flux d'integració per implementar (no actiu)

`SIF incident/event → API autenticada amb HMAC + entorn correcte → servei de projecció intranet → UPSERT idempotent per (ORIGEN_SISTEMA, ID_EVENT_ORIGEN) → distribució segons rols a notificacions_usuaris → campana/pantalla intranet`.

Per a errors originats a intranet, el mateix servei escriu localment després de validar categoria, severitat, text escapable i identificador únic. La lectura es limita per sessió/rol i `USUARI_ID`; els canvis de lectura es fan amb POST/CSRF; no permetre IDs aliens ni URLs arbitràries. Cap lectura o descart ha de canviar l'incident canònic del SIF. Posar TTL/retenció i accés limitat als logs.

Per als casos de fallada de transport SIF→intranet, la projecció ha de tenir reconciliació (cursor/última sincronització), reintents i detecció de desfasaments, i impedir la barreja de `sif_dev` amb `intra_pre`/producció. Els correus de notificació, si se'n decideixen, tindran una outbox/delivery pròpia del servei remitent; no deduir enviament d'un registre en la safata d'avisos.

## Instal·lació per phpMyAdmin (només DEV)

1. Assegurar que `SELECT DATABASE()` és `intra_dev`, que `usuaris` és InnoDB i que no existeixen `notificacions` ni `notificacions_usuaris`. Preflight:
   ```sql
   SELECT DATABASE();
   SELECT TABLE_NAME, ENGINE
   FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = 'intra_dev'
     AND TABLE_NAME IN ('usuaris', 'notificacions', 'notificacions_usuaris');
   ```
2. Importar **una vegada** la migració additiva; no reimportar `intra_dev_greenfield_2026-10-10.sql`.
3. Postflight:
   ```sql
   SHOW CREATE TABLE intra_dev.notificacions;
   SHOW CREATE TABLE intra_dev.notificacions_usuaris;
   SELECT COUNT(*) AS total FROM intra_dev.notificacions;
   SELECT COUNT(*) AS total FROM intra_dev.notificacions_usuaris;
   ```
4. Esperat després del DDL: dues taules buides, amb FK, UNIQUE i índexs presents. Les notificacions no apareixeran al menú fins que el backend/UI escrigui i llegeixi aquestes taules.

## Validacions encara pendents

- Prova real MySQL 8 sobre còpia DEV, FKs i idempotència (`duplicate same event` / `different event`).
- Prova rols: un usuari no veu notificacions d'un altre; lectura/descart per usuari independents; protecció XSS, CSRF i URLs.
- Prova de projecció, revisió/reobertura, retries i recuperació de caiguda SIF/INTRANET; mai enviar canvis fiscals a SIF en marcar com a llegit.
- Planificació de migracions homòlogues a `intra_pre` i `intranet_prisma` **després** de la validació DEV, sense executar cap DDL en producció.


## Implementació preparada a la PR #594 (pendent de validació)

- \`intranet/NotificacionsService.php\`: normalització amb origen/categoria/severitat, \`upsert\` MySQLi sota transacció i clau idempotent, protecció de regressions per \`ORIGEN_UPDATED_AT\`, marca com a llegit/descart per usuari i llistat limitat al destinatari autenticat.
- \`intranet/ajax/notificacions.php\`: consulta GET i mutacions POST amb sessió real, usuari resolt a \`usuaris.ID\`, CSRF, mateix origen i comprovació \`USUARI_ID\`; **bloqueig per defecte** amb \`INTRA_NOTIFICACIONS_ENABLED=0\`.
- \`intranet/notificacions.php\` i \`intranet/js/notificacions.js\`: pàgina administrativa mínima, no integrada al menú; DOM generat amb \`textContent\` per evitar injecció HTML.
- \`intranet/tests/test-notificacions-service.php\`: contractes purs de l'esdeveniment; no necessiten BD per executar-se. Cal executar-los en una màquina amb PHP i provar el DDL i el servei MySQLi en \`intra_dev\`.

**Requisit d'origen SIF:** l'API autoritzada ha de retornar \`UUID_INCIDENT\`, \`TIPUS_INCIDENCIA\`, \`SEVERITY\`, \`ESTAT\`, \`CREATED_AT\` i \`UPDATED_AT\`. \`ORIGEN_UPDATED_AT\` conserva la versió de l'origen per rebutjar projeccions endarrerides. Si dos canvis de SIF tenen el mateix \`UPDATED_AT\` i estats incompatibles, el servei rebutja l'actualització fins a reconciliar-la. El codi no copia \`DETAILS\`, identificadors fiscals ni evidències de l'incident.

**NO ACTIVAT:** encara no hi ha worker ni ingesta externa automàtica d'incidències, ni assignació de destinataris per RBAC, ni integració del menú a la intranet real. El nou endpoint està apagat perquè només mostrarà elements quan un servei autoritzat cridi \`upsert\` i \`assignRecipient\`. El SIF es manté com a única font d'estat/accions. No activar el flag ni fer cutover sense proves MySQL/HTTP/session/rol/CSRF/col·lisions i una política de rols.

**Requisits per a la integració FTP DEV:** conservar la capa de sessió existent (\`inc/comprovarSessio.php\`, \`ConnexioIntranet.php\`), assegurar que l'overlay \`intranet/\` apunta a \`intra_dev\`, no a \`intranet_prisma\`, i configurar \`INTRANET_ALLOWED_ORIGINS\` per l'host DEV real. No traspassar credencials al repositori.
