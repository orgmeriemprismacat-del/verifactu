# Diagnòstic d'accés de Gestió de devolucions (FAC-044)

Després de publicar els fitxers revisats sota htdocs/app (no a public), recarregar `/facturacio/gestio-devolucions/` amb una sessió DEV vigent. Les dues URLs existents continuen admeses. Si la pantalla no obre, copiar el codi i la referència, o consultar Network → resposta → `X-Prisma-FAC044-Diagnostic`. Buscar la referència al log PHP privat d'INTRANET-DEV.

| Codi | Comprovació |
|---|---|
| FAC044_SESSION_REVALIDATION | Sessió/identitat no acreditada; el log distingeix principal, coincidència i integritat de credencial, fila d'usuari o actor. Tornar a iniciar sessió; no substituir claus. |
| FAC044_SESSION_TIMESTAMP / SESSION_EXPIRED / SESSION_INACTIVE | Marca de sessió absent/invàlida, 30 min caducats o sessió no activa. |
| FAC044_SESSION_START / SESSION_DEPENDENCIES | Arrencada de sessió o dependència privada; verificar release i cookie. |
| FAC044_SESSION_WEB_CONNECTION / SESSION_INTRA_CONNECTION | Lectors d'identitat: comprovar els grups **SIF_LEGACY_DB_DSN/USER/PASSWORD** (web_dev) i **SIF_LEGACY_INTRANET_DB_DSN/USER/PASSWORD** (intra_dev). No barrejar amb les connexions legacy dedicades. |
| FAC044_SESSION_WEB_KEY_QUERY / SESSION_WEB_KEY_CARDINALITY / SESSION_WEB_KEY_VALUE | Consulta de web_dev.params, única clau keyEncriptar vigent i valor usable. No mostrar ni modificar el valor en el diagnòstic. |
| FAC044_SESSION_INTRA_USER_QUERY / SESSION_ROLES_REFRESH | Lectura d'identitat/rols actuals. |
| FAC044_ACL_ROUTE_MISSING_OR_AMBIGUOUS / ACL_ROUTE_LOOKUP | Cal exactament una fila d'apartats entre els dos alias; verificar destinació, permisos SELECT, errors MySQL. |
| FAC044_ACL_DENIED / ACL | Permís READ denegat o error de lectura ACL. |
| FAC044_SIF_ENDPOINT_CONFIG / SIF_HMAC_CONFIG / SIF_TRANSPORT | Configuració URL PAY, identitat HMAC o transport. |
| FAC044_SIF_HTTP_404_INVALID_RESPONSE / SIF_HTTP_403 / altres | Status PAY preservat, també si no hi ha JSON. Verificar ruta PAY, gate existent, HMAC, journaling i logs PAY. No inferir una operació fiscal. |
| FAC044_QUEUE_PAYLOAD / QUEUE | Cua no vàlida o fallada de resposta; no mostrar imports inventats. |

**Només si ja hi havia pins d'identitat/UC001 aprovats:** el desplegament del bootstrap modificat requereix revisar i reaprovar el hash de `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB` (i el digest de fonts PRE/PROD `SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256`). Els guards de pins romanen intactes: no és una activació ni una autorització de release. No tocar flags o migracions per aquesta correcció.

Proves locals PHP WASM 8.5.13: lint nou i modificat 9/9, diagnòstic 16 comprovacions, sessió bootstrap 19/19, ruta ACL i intake privat PASS. Sense MySQL ni HTTP del hosting verificats. Vegeu [decisió](../../00-control/01-governanca/DEC-INTRA-FAC044-ACCESS-DIAGNOSTIC-2026-12-25-01.md).
