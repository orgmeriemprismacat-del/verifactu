# Sincronització d'incidències SIF cap a notificacions INTRANET — DEV

Data: 2026-10-11. Estat: **IMPLEMENTACIÓ PREPARADA EN BRANCA, NO DESPLEGADA NI VERIFICADA END-TO-END**.

## 1. Per què cal l'API paginada

La crida preexistent \`list\` tenia \`LIMIT\` (8/20/50 segons origen), sense un cursor exhaustiu. Usar-la com a feed deixa incidències fora de la safata.

Nou \`action=sync_page\` a la mateixa API interna HMAC \`sif/public/api/incidents/manage.php\`:

Entrada (JSON signat):
\`\`\`json
{"action":"sync_page","after_id":0,"limit":50}
\`\`\`

Resposta:
\`\`\`json
{
  "ok":true,
  "source_environment":"development",
  "count":1,
  "has_more":false,
  "next_after_id":123,
  "incidents":[
    {
      "ID":123,
      "UUID_INCIDENT":"550e8400-e29b-41d4-a716-446655440000",
      "TIPUS_INCIDENCIA":"AEAT_REJECTION",
      "SEVERITY":"HIGH",
      "ESTAT":"OPEN",
      "CORRELATION_ID":"INC:550e8400-e29b-41d4-a716-446655440000",
      "CREATED_AT":"2026-10-11 07:00:00",
      "UPDATED_AT":"2026-10-11 07:01:00"
    }
  ]
}
\`\`\`

\`source_environment\` és el valor de configuració real (\`dev\`, \`development\`, etc.); el JSON anterior és un exemple sintètic.

L'API retorna exclusivament camps administratius necessaris. Mai \`DETAILS\`, NIF, UUID de factura, dades personals, \`IDEMPOTENCY_KEY\`, XML/QR ni evidència.

**Permisos:** exigeix un actor autentificat amb HMAC i rol permès per \`SIF_INCIDENT_READ_ROLES\` o \`SIF_INCIDENT_MANAGE_ROLES\`. No s'obre un GET públic, ni un endpoint de mutació fiscal.

## 2. Client i sincronitzador

- \`intranet/SifIncidentSyncRunner.php\`: consulta pàgines des de \`after_id=0\`; les processa de manera ordenada; consulta totes les pàgines; bloqueig MySQL \`GET_LOCK\` impedeix execucions paral·leles; exigeix \`source_environment\` esperat; aborta davant errors.
- \`intranet/SifIncidentNotificationBridge.php\`: valida els registres abans d'escriure; manté \`ID_EVENT_ORIGEN=UUID_INCIDENT\`, fila única per incident, estats actualitzats.
- \`intranet/NotificationAudienceResolver.php\`: receptors via \`intra_user_role\` + \`rols\` + \`usuaris\`; no interpreta el camp legacy \`usuaris.ROLS\` ni accepta usuaris provinents d'HTTP.
- \`intranet/NotificacionsService.php\`: idempotència, estat per usuari, transacció per notificació amb destinataris.
- \`intranet/cli/sync-sif-notificacions.php\`: entrypoint només PHP-CLI per l'entorn DEV; no s'executa des del navegador.

La lectura d'incidències **recomença sempre amb ID=0**: no és un cursor incremental de canvis. Així detecta canvis d'estat d'incidències antigues i evita omissions quan una incidència s'actualitza després de la primera importació. Pot tenir un cost O(total incidències) per cada execució; cal valorar un feed de canvis per volum gran abans de producció.

## 3. Configuració exigida (sense credencials al repositori)

L'execució CLI està **desactivada** fins que estiguin configurades totes les variables:

\`\`\`dotenv
INTRA_NOTIFICACIONS_SYNC_ENABLED=0
INTRA_NOTIFICACIONS_EXPECTED_DB=intra_dev
INTRA_NOTIFICACIONS_EXPECTED_SIF_ENV=development
INTRA_NOTIFICACIONS_ALLOWED_SIF_HOST=<host HTTPS intern configurat>
INTRA_NOTIFICACIONS_SIF_ROLS=<rols intranet normalitzats autoritzats>
SIF_INTERNAL_SYNC_ACTOR=<id tecnic autoritzat al SIF>
SIF_INTERNAL_SYNC_ROLES=<rols inclosos a SIF_INCIDENT_READ_ROLES>
SIF_INTERNAL_INCIDENTS_URL=https://<host intern>/api/incidents/manage.php
SIF_INTERNAL_INCIDENT_SIGNED_PATH=/api/incidents/manage.php
SIF_INTERNAL_API_KEY_ID=<id identificador>
SIF_INTERNAL_API_SECRET=<secret privat>
\`\`\`

**No utilitzar literalment els marcadors.** \`INTRA_NOTIFICACIONS_SIF_ROLS\` és una llista de noms \`rols.ROL\`, no \`usuaris.ID\` ni el valor serialitzat \`usuaris.ROLS\`. Cal comprovar que \`intra_user_role\` tingui assignacions actuals. Cap permís s'atorga automàticament. La UI té un flag independent \`INTRA_NOTIFICACIONS_ENABLED=0\`.

La comprovació \`SELECT DATABASE()\` de la intranet ha de retornar \`intra_dev\`; el SIF declara un entorn \`dev/development\`. El nom real de la BD SIF (\`sif_dev\`) no es comprova remotament només amb la declaració d'entorn: s'ha de verificar amb configuració i diagnòstics de desplegament.

### Per FTP, sense accés SSH

Pujar els fitxers PHP revisats al DEV no basta per executar-los periòdicament. El procés CLI requereix una tasca programada PHP al proveïdor o un mecanisme de job autoritzat. **No crear un endpoint web públic per simular un cron**, ni encendre el flag de sincronització sense les proves. Els secrets van al runtime protegit, mai a fitxers accessibles públicament.

## 4. Diagnòstics només lectura abans de la sincronització

1. Executar \`sif/database/diagnostics/2026_10_11_sif_dev_notification_sync_readonly.sql\` sobre \`sif_dev\`: mira incidències sense \`UUID_INCIDENT\` i estat de les columnes.
2. Executar \`intranet/database/diagnostics/2026_10_11_intra_dev_notification_audience_readonly.sql\` sobre \`intra_dev\`: comprova taules, rols disponibles i destinataris potencials.
3. Executar \`intranet/database/diagnostics/2026_10_11_intra_dev_notificacions_postflight_readonly.sql\` després de confirmar que les dues taules han estat instal·lades.
4. Provar SIF \`sync_page\` amb credencials **de prova**, controlant 401/403 per rols, pàgines sense dades, límit 100, idempotència i continuïtat del cursor.
5. Provar tot el flux en \`sif_dev\` + \`intra_dev\`: nou error → avís; reintent → mateixa fila; assignació rol → només usuaris autoritzats; resoldre SIF → estat canviat; reobrir SIF → nova notificació no llegida; error de xarxa → reintent sense pèrdua.

## 5. Bloquejos reals

- **Incidències legacy sense UUID**: \`UUID_INCIDENT\` era nullable a la migració original del SIF. El bridge rebutja aquests registres; cal una migració de normalització/auditoria a SIF abans de considerar exhaustiva la sincronització. Mai inventar UUID a la intranet.
- **\`UPDATED_AT\` amb precisió de segon**: la migració inicial del SIF té \`TIMESTAMP\`. Dos canvis de l'incident en el mateix segon poden fer que el projector rebutgi el segon estat. Cal decidir una revisió monotònica real (p.ex. número d'acció) o columna temporal amb microsegons abans de producció. No afirmar que això ja està resolt.
- **RBAC**: les taules normalitzades poden no estar poblades; per defecte no hi ha receptor ni enviament.
- **Dependència runtime**: l'executable CLI pressuposa que el desplegament legacy conté \`ConnexioIntranet.php\` i \`SifInternalIncidentClient.php\`, a més de les classes noves.
- **Errors WEB/INTRANET**: \`IntranetErrorNotificationProducer.php\` prepara esdeveniments amb codi/opac idempotent i text sense PII, però encara cal connectar els productors reals. No fer-ho des d'un \`GET\` públic sense protecció ni copiar excepcions senceres.
- **Entorns i tests**: no hi ha proves executades contra bases reals des d'aquesta sessió. Les proves de contracte estan al repositori; GitHub Actions no substitueix una prova FTP/MySQL autoritzada.

## 6. Estat de fusió

PR #594 (\`feat/intra-dev-notificacions-2026-10-11\` → \`main\`). Revisar i validar abans de fusionar; NO activar a producció automàticament.


## 7. Revocació de permisos a la safata

A més de l'assignació a \`notificacions_usuaris\`, l'endpoint \`intranet/ajax/notificacions.php\` consulta **cada vegada** els rols vigents de \`intra_user_role\` i \`rols\`. La funció \`NotificationAudienceResolver::allowedOriginsForUser\` calcula els orígens permesos per usuari amb aquestes variables:

\`\`\`dotenv
INTRA_NOTIFICACIONS_SIF_ROLS=<noms normalitzats de rols amb accés als avisos SIF>
INTRA_NOTIFICACIONS_WEB_ROLS=<noms normalitzats de rols amb accés als avisos WEB>
INTRA_NOTIFICACIONS_INTRANET_ROLS=<noms normalitzats de rols amb accés als avisos INTRANET>
\`\`\`

Una variable absent equival a **denegació d'aquell origen**; no a accés universal.

- GET: \`listForUser\` i \`unreadCountForUser\` filtren \`USUARI_ID\` **i** \`ORIGEN_SISTEMA\` segons els rols actuals.
- POST: \`markForUser\` només marca una fila si pertany a la persona autenticada **i** l'origen continua autoritzat. Revocar un rol no elimina les files històriques, però les fa invisibles i no modificables per l'usuari revocat.
- La consulta del panell fiscal, amb detalls sensibles, requereix **addicionalment** el permís SIF propi. La safata no concedeix mai autoritat fiscal.
- Si \`intra_user_role\` no s'ha poblat encara, ningú no podrà veure les notificacions. No interpretar \`usuaris.ROLS\` com a font suficient fins a una migració RBAC validada.

**Pendent provar en MySQL DEV** la revocació de rols durant una sessió oberta, les consultes a \`notificacions_usuaris\` i l'estat del comptador.


## 8. Sincronització manual per navegador en DEV (alternativa FTP)

S'ha preparat, sense activar-lo, \`intranet/ajax/syncSifNotificacions.php\`. Permet iniciar un full-scan des d'una **sessió administrativa autoritzada** quan no es disposa de CLI/SSH, però **no és un cron ni està llest per exposar-lo sense proves**.

Controls obligatoris:
- \`INTRA_NOTIFICACIONS_SYNC_WEB_ENABLED=0\` per defecte. L'activació és independent de \`INTRA_NOTIFICACIONS_SYNC_ENABLED\`; calen ambdós flags, més els prerequisits de SIF.
- Només POST, sessió d'intranet verificada, \`X-Requested-With: XMLHttpRequest\`, Same-Origin, \`X-CSRF-Token\` de la sessió de notificacions (obtingut prèviament de la consulta autenticada).
- \`INTRA_NOTIFICACIONS_SYNC_ROLS\` configurat explícitament amb rols que **poden iniciar la sincronització**. No confondre amb \`INTRA_NOTIFICACIONS_SIF_ROLS\`, que és el conjunt de destinataris dels avisos.
- Usuari iniciador identificat per la sessió al servidor, rol consultat novament a les taules normalitzades \`intra_user_role\` i \`rols\`.
- No accepta \`URL\`, \`after_id\`, destinataris ni rols del client; tots són paràmetres tancats a servidor; origen i BD obligatòriament DEV.
- El procés està limitat per \`GET_LOCK\`; un full-scan gran podria superar els timeouts d'HTTP i, en aquest cas, s'ha de fer amb CLI o un job administrat, no amb una petició pública.

Cal desplegar els fitxers staged a la mateixa intranet DEV que ja té \`ConnexioIntranet.php\` i \`SifInternalIncidentClient.php\`, preparar configuració/secrets segurs i executar proves PHP/MySQL i de permisos abans de posar cap flag a 1.

No s'ha afegit el botó a la pantalla general: no s'ha de donar accés de sincronització a tots els usuaris que puguin consultar avisos.
