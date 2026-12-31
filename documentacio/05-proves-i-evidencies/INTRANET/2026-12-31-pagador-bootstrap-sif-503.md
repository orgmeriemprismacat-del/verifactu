# AL-021 / UC-1764 — correcció d'arrencada SIF (31/12/2026)

**Base** `328162403a3aa78ddaabc3c179c172f73240903c` (fitxers del pagador i loader verificats idèntics a la base auditada #3021). **Estat:** defecte de codi reproduït i corregit localment. Publicació i validació operativa DEV pendents; no GO.

## Causa de codi acreditada

En els dos endpoints específics del gestor, `sif/public/api/payment-access/contact.php` i `current-invitation.php`, el `require` de `src/autoload.php` només registra l'autoload de classes. Abans de requerir `config/sif.php` (que carrega `config/load-runtime-secrets.php`), els endpoints executaven `PaymentAccessOtpService::assertEnabled()`. Això exigeix el flag OTP, entorn i els dos secrets **ja carregats**. En una petició PHP nova amb aquests valors presents només a l'INI privat admès, la ruta retornava 503 abans de carregar l'INI, llegir WEB o autenticar la petició. No es pot resoldre activant gates o canviant credencials.

**Reproducció real local:** exactes endpoints, autoload, loader, classe OTP i resposta HTTP de main, fitxer INI temporal de test, procés PHP CLI 8.5.14 WASM aïllat, sense DB ni xarxa; petició POST de cos buit. Abans de corregir: en ambdues rutes HTTP 503 en lloc de 422 (validació de l'entrada). Després: ambdues arriben a la validació i retornen 422, cap accés a PDO. No representa una petició autoritzada de negoci ni acreditació de la causa exacta de DEV.

## Canvis acotats

- Carregar **el loader canònic existent** abans d'avaluar el gate, dins del try, després de rebutjar mètodes no POST. Exigir `PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED`: no acceptar inicialització incompleta anterior. `config/sif.php` continua utilitzant require_once i els controls DB existents. No importar cap valor nou, no canviar cap fitxer de configuració, ni funcionalitat/flag/capacitat.
- Logs privats `SIF_PAYER_CONTACT_FAIL` / `SIF_PAYER_INVITATION_FAIL` amb etapa fixa i estat HTTP en cas d'indisponibilitat (RUNTIME, OTP_GATE, CONFIG, SIF_DB, AUTH, WEB_DB, etc.). No registrar text d'excepció, SQL, credencials, tokens, cos de la petició ni dades personals; resposta pública original intacta.
- Cap modificació al checkout PAY, classes compartides de diners, transport compartit, Consulta alumne general, flags, ACL/HMAC, credencials, titularitat, deute, factures o mandats. Només les dues entrades de l'API SIF del pagador. Ambdues rutes i el loader ja figuren al manifest canònic `sif/config/pay-domain-deployment.json`, sense canvi de manifest necessari.

Aplica el criteri de càrrega canònica abans dels gates de DEC-INTRA-GATEWAY-RUNTIME-LOAD-2026-12-25-01 a aquestes entrades específiques, preservant DEC-INTRA-2179-DEUTE-SIMPLE-20261218 i els acords AL-021 27/12 i 28/12. No és una nova decisió funcional, fiscal ni un permís de compte compartit.

## Proves

Nova prova `sif/tests/course-payer-runtime-bootstrap.php` (CLI, un procés aïllat per cas, secrets/valors ficticis únicament al fitxer temporal privat, sense trucades DB):

~~~sh
for endpoint in contact current-invitation; do
  for case in ini disabled ini-disabled missing-secret env-only missing-file pre production get; do
    php sif/tests/course-payer-runtime-bootstrap.php "$endpoint" "$case" || exit 1
  done
done
~~~

**18/18 PASS** PHP 8.5.14 WASM CLI. INI-only/env-only: 422 com correspon al cos buit; flag OFF fins i tot si l'entorn de procés de test diu ON però l'INI el desactiva, secret absent, fitxer absent sense entorn i PROD: 503; PRE contact 422 i invitació 403 (contracte DEV-only); GET 405 sense carregar runtime. Els logs de gate es produeixen sense material sensible. Les dues proves INI-only donaven RED abans de corregir. Proves de compatibilitat: 18 blocs `payer-v2-corrective.test.cjs`, `payer-contact-history.test.cjs`, 11 comprovacions `payer-v2-entry-scope-sqlite.py`, PHP `course-payer-invitation.php`: PASS. Cap GitHub Actions, SQL, OTP, pagament o correu real.

## DEV real i desplegament pendent

Recarregada la pantalla OTP amb sessió vàlida: encara referencia `/js/uc1764-payer-contact.js` sense la versió de #3016, diu «Retornar a l'alumne» i Consultar historial torna a mostrar «La gestió del pagador no està disponible». No s'ha fet cap canvi real. [Auditoria prèvia V2/OTP](2026-12-31-pagador-auditoria-funcional-qa.md): referència V2 c2e73fe57dbcd21b. No existeix evidència de publicació de #3016; aquesta nova correcció resol el defecte reproduït, no acredita que el servidor falli exclusivament per aquest defecte.

Quan es disposi de l'accés autoritzat a Comvive DEV, verificar les versions publicades i els logs PHP de l'INTRA/PAY-SIF. Publicar només els dos endpoints SIF específics amb el loader canònic existent i la versió coherent del circuit #2975/#3016 (vegeu [llista prèvia de fitxers OTP](2026-12-31-pagador-otp-historial-503.md)); no tocar valors de flags ni secrets. Backups i verificació de versions per FTPS, si escau, per l'operador autoritzat. Repetir les dues lectures autenticades abans de provar canvis; si hi ha 503, els logs SIF ara separen la fase de runtime/gate, config, BD, autenticació i lectura. Si no hi ha cap log de SIF, revisar el transport INTRA. Si el log indica una manca de configuració, esquema o permís, contrastar-ho físicament, no desactivar la tanca ni aplicar migracions cegues. Cap activació, publicació o migració executada en aquesta sessió. MySQL8 real, E2E i acceptació visual DEV pendents.
