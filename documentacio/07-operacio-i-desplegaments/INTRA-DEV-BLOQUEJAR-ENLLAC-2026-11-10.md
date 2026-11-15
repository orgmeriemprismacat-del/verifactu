# INTRA DEV · Anul·lar un enllaç de pagament (10/11/2026)

**Contracte de decisió:** [DEC-UC006-INTRA-REVOCACIO-MENU-ACL-2026-11-10-01](../../00-control/01-governanca/DEC-UC006-INTRA-REVOCACIO-MENU-ACL-2026-11-10-01.md).

## Canals i destí

- Només **INTRA DEV**: intranet-dev.prisma.cat amb DocumentRoot intranet/public i BD intra_dev.
- Només **SIF DEV**: pay-dev.prisma.cat amb DocumentRoot sif/public, SIF_ENV=development, BD sif_dev, WEB-DEV llegida per SIF via credencials limitades.
- URL de navegació després del desplegament: https://intranet-dev.prisma.cat/facturacio/gestio-pagaments/anullar-enllac-pagament/
- URL antiga de compatibilitat: https://intranet-dev.prisma.cat/facturacio-sif-bloquejar-enllac.php. Ambdues arriben al mateix gateway autenticat; **l'ACL canònica és la fila existent** `apartats.URL='/facturacio-sif-bloquejar-enllac.php'`.
- Menú: Facturació → Gestió de pagaments → Anul·lar enllaç de pagament.
- No exposar els fitxers sota app/ al DocumentRoot ni executar cap SQL a producció.

## Abans del desplegament (obligatori)

1. Comprovar per phpMyAdmin que intra_dev.apartats, intra_dev.rols, intra_dev.usuaris són InnoDB, que l'apartat Facturació és únic i que el rol SUPERADMIN és únic i pertany als usuaris autoritzats. Fer backup de les files d'apartats abans de la migració.
2. Executar el diagnòstic **SELECT-only** sif/database/diagnostics/2026_11_10_payment_link_revocation_preflight_readonly.sql amb phpMyAdmin a **sif_dev** i comprovar l'estructura i índex únic de payment_link_source_block i redsys_payment_intent_revocation, més la taula redsys_payment_intent. Si manquen, seguir els fitxers SIF originals:
   - sif/database/migrations/2026_10_12_000011_add_payment_link_source_block.sql
   - sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql.
   Cal completar aquestes migracions **abans de desplegar el guard del checkout**; la consulta d'un ledger absent falla tancada en DEV.
3. Comprovar que INTRA DEV obre la sessió amb comprovarSessio.php i que el runtime HMAC de SifInternalApiClient ja té la configuració INTRA-DEV → PAY-DEV. Comprovar també des de PAY-DEV que la connexió **SIF_LEGACY_INTRANET_DB_DSN/USER/PASSWORD** té només lectura a intra_dev.usuaris i intra_dev.apartats: SIF repetirà obligatòriament el control del rol. Si no hi ha connexió, la revocació falla tancada. No afegir SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES com a rol d'usuari ni activar SIF_PAYMENT_LINK_REVOCATION_ENABLED per autoritzar persones.
4. Desplegar **conjuntament** els fitxers PHP/JS/CSS modificats de la PR a INTRA DEV i el controlador/servei/guard SIF a PAY DEV, sense cap canvi a PRE/PROD. Fer còpia de seguretat de cada fitxer substituït; comprovar que el codi nou i la migració corresponen al mateix SHA.
5. Executar, amb permisos de phpMyAdmin sobre **intra_dev**, intranet/database/migrations/2026_11_10_000001_payment_link_admin_menu_acl_dev.sql. Exigir preflight_ok=1 i comprovar les tres files de Facturació, Gestió de pagaments i Anul·lar enllaç. La migració és DML-only i idempotent; no altera usuaris/rols ni restableix ACL modificades.
6. En «Developer → Gestionar accessos», verificar el permís de la nova ruta. Inicialment només SUPERADMIN. Si s'assigna Secretaria/Facturació, donar VISUALITZAR i EDITAR a la ruta i VISUALITZAR als dos pares; provar que retirar EDITAR impedeix el POST.

## Revisió de navegació després de 193 commits de main (12/11/2026)

- Correcció de la PR #1690 conciliada sobre el `main` actual, sense revertir la integració de Validar descomptes ni les seves dependències d'UI.
- La navegació entra dins **Facturació → Gestió de pagaments → Anul·lar enllaç de pagament**, mantenint el mateix shell PrisMa, el mateix login, barra lateral i CSS. Es despleguen els pares en obrir la subpàgina i es marca `aria-current="page"`.
- No cal actualitzar `apartats.URL` ni concedir rols nous. Els permisos `ROLS_VISUALITZAR` i `ROLS_EDITAR` de la fila antiga són els únics que comproven INTRA i SIF. Si la migració de #1674 encara no s'ha executat, l'apartat no existirà al menú.
- Per FTP s'han de desplegar conjuntament `intranet/app/IntranetDevHome.php`, `intranet/app/IntranetDevAccess.php`, `intranet/app/IntranetPublicBoundary.php`, `intranet/public/.htaccess`, `intranet/public/css/intra-dev-access.css`, conservant també el gateway `intranet/public/facturacio-sif-bloquejar-enllac.php` i la pàgina privada `intranet/app/pages/facturacio-sif-bloquejar-enllac.php` de #1674.
- El **Not Found** del servidor no es pot donar per resolt només amb la integració a GitHub: cal verificar que el DocumentRoot del domini DEV sigui `intranet/public`, que `.htaccess` s'apliqui i que la versió PHP del gateway estigui al FTP. OPcache pot necessitar invalidació. Les proves HTTP autenticades i de base de dades continuen pendents.

## Diagnòstic del menú deshabilitat (captura DEV 10/11/2026)

Si **Gestió de pagaments** surt al menú però **Anul·lar enllaç de pagament** apareix en gris amb classe `pending-route`, la BD ja ha retornat el registre a la navegació. No és un problema de concedir més rols.

El renderer de `main` abans de la PR no tenia la ruta a `IntranetDevHome::link()` i retornava `null`, que `tree()` transforma en una entrada no navegable. El renderer corregit la reconeix, però segueix requerint que existeixi físicament `intranet/public/facturacio-sif-bloquejar-enllac.php` en el desplegament, sense symlinks.

Comprovació:
1. Consultar la fila a `intra_dev.apartats` amb URL exacta, nivell i parent. La seva presència no crea un fitxer PHP.
2. Verificar per FTP que el servidor té la **versió de la PR** del fitxer privat `intranet/app/IntranetDevHome.php`, a més de `intranet/public/facturacio-sif-bloquejar-enllac.php` i `intranet/app/pages/facturacio-sif-bloquejar-enllac.php`.
3. Desplegar totes les dependències de la PR abans de considerar la pantalla funcional. El nou gateway comprova sessió i rol; no suprimir aquests controls per fer clicable el menú.
4. Buidar memòria cau de PHP OPcache segons el hosting (si n'hi ha) i recarregar la pàgina. El codi desplegat pot continuar sent antic després de canviar només `apartats`.

El preflight SIF d'abans retornava tres taules PRESENT/InnoDB però zero files per a COLUMNS i STATISTICS. No concloure que les taules són buides o incorrectes: executar la versió actual de `sif/database/diagnostics/2026_11_10_payment_link_revocation_preflight_readonly.sql`, ara amb `TABLE_SCHEMA='sif_dev'` i `SHOW FULL COLUMNS / SHOW INDEX` directes. Si les consultes directes també són buides, revisar el compte i els privilegis de MySQL.

## Paritat visual amb la intranet PrisMa (13/11/2026)

- La integració de navegació de #1712 no completava la paritat visual: `#payment-link-admin` feia servir una targeta i controls CSS propis amb colors fixos, i el selector `.payment-link-card h2` no coincidia amb el mateix element arrel. Els formularis tampoc carregaven el CSS històric `forms.min.css`.
- Sense alterar cap operació, la vista s'adapta a `card card-blau`, `card-header`, `card-body`, `apartat`, `form-group`, `form-control`, `titol-apartat`, `label lightBlue` i `boto-blau`, com l'apartat `Developer → Gestionar accessos`. La pàgina reutilitza la mateixa barra lateral i capçalera de `IntranetDevHome`.
- El CSS nou és **exclusiu de** `#payment-link-admin`; `forms.min.css` es carrega només per la pantalla de pagaments i el gestor d'accessos. Manté els IDs i contractes de JS, selectors, tokens CSRF, estats `disabled`, `hidden` i controls de confirmació.
- Desplegament DEV de la paritat visual: `intranet/app/pages/facturacio-sif-bloquejar-enllac.php`, `intranet/public/css/sif-payment-link-admin.css`, `intranet/app/IntranetDevAccess.php` i les dependències preexistents de #1674/#1712. Cap SQL nou i cap canvi a SIF.
- Fer prova visual real en ordinador i mòbil, i comparar amb `Developer/gestionar-accessos` (capçalera blava, formularis i botons); comprovar les previsualitzacions, controls desactivats i els resultats AJAX sense executar bloquejos sobre enllaços reals. La revisió estàtica no acredita la vista al hosting.

## Diagnòstic del CSRF (15/11/2026 — codi integrat, NO desplegat)

- L'error exacte «CSRF de la intranet no vàlid» surt del POST `/ajax/facturacio/sifBloquejarEnllacPagament.php`, **abans** de `SifPaymentLinkAdminService`. La vista GET genera el token a la sessió; el JS original només l'enviava per `X-CSRF-Token`. No és prova que SIF, Redsys o el registre d'IDPAG hagin fallat.
- El codi integrat afegeix `csrf_token` al JSON del mateix POST i una comprovació dual sobre `IntranetPaymentLinkCsrf`: tots els tokens presents han de coincidir exactament amb el de sessió, i l'absència dels dos falla. Només després de la sessió autenticada, l'ACL d'apartats i l'origen es desxifra/valida aquest contracte. Cap secret a URL/logs.
- Si torna a fallar, consultar `INTRA_PAYMENT_LINK_CSRF_DENIED reason=...` al log de l'Apache/PHP de INTRA DEV: `TOKEN_NOT_DELIVERED`, `HEADER_MISMATCH`, `BODY_MISMATCH`, `SESSION_TOKEN_MISSING`, etc. `INTRA_PAYMENT_LINK_CSRF_BODY_ONLY` indica acceptació per JSON amb la capçalera absent. No registrar/capturar el token, la cookie, el DNI ni el contingut del POST.
- Proves no destructives: GET autenticat i POST de previsualització amb header+body, només header, només body; POST sense token, token alterat, token antic, dos tokens diferents i request sense sessió han de fallar sense efectes fiscals. Verificar amb pestanyes antigues i un login recent. Després d'un 403, el navegador exigeix recarregar i **no reintenta automàticament cap mutació**.
- Desplegar **conjuntament** a DEV la pàgina privada, `IntranetPaymentLinkCsrf.php`, el controlador AJAX privat i `public/js/sif-payment-link-admin.js` (amb cache bust del shell existent). Sense DDL, SIF o modificacions de permisos; PRE/PROD fora d'abast. [Decisió d'integració](../../00-control/01-governanca/DEC-UC006-INTRA-CSRF-TRANSPORT-2026-11-15-01.md).

## Error 503 i alertes vermelles — diagnòstic 15/11/2026

La intranet abans convertia qualsevol `Throwable` inesperada en 503 amb el text «El servei SIF no està disponible», i el navegador substituïa **qualsevol** error 5xx pel mateix text. Això **no acredita que PAY/SIF no funcioni**: pot fallar el runtime INTRA, l'autenticació HMAC, la configuració del client HTTP, la xarxa, el JSON, o la resposta/verificació de SIF. Sense la traça real no es pot concloure una causa exacta.

- El nou controlador candidat genera una referència aleatòria per error i registra al `error_log` privat de l'host INTRA DEV: `INTRA_PAYMENT_LINK_ACTION_FAILURE ref=... stage=... reason=... http=... class=... code=...`. Les etapes `INTRA_AUTHORIZATION`, `INTRA_CSRF`, `INTRA_VALIDATION`, `SIF_PREVIEW`, `SIF_BLOCK` i altres són literals de codi; `SIF_CLIENT_CONFIG`, `SIF_TRANSPORT`, `SIF_RESPONSE_INVALID`, `SIF_ACTION_UNAVAILABLE` i `INTRANET_RUNTIME_UNAVAILABLE` són classificacions segures, no diagnostics remots certificats.
- L'adaptador SIF registra `INTRA_PAYMENT_LINK_SIF_PREVIEW_REJECTED http=...` o `INTRA_PAYMENT_LINK_SIF_BLOCK_REJECTED http=...` quan rep JSON amb resposta no conforme, sense incloure el cos, els IDs o la signatura. Un 5xx real de SIF es manté com a 503; els errors de contracte poden ser 409.
- La UI **només** mostra missatges 5xx proveïts pel nostre controlador quan inclouen `reference` hexadecimal de 16 caràcters. Qualsevol resposta no JSON, HTML de proxy o 503 sense referència rep un avís neutre. Si no podem confirmar el resultat d'una mutació, no s'ha de repetir sense consultar l'estat.
- Els errors de tots els camps/accions es mostren com a alertes vermelles `role=alert`, segons el vermell històric d'Intranet (`#fff0ee` i `#942f27`). Les confirmacions són verdes i la previsualització informativa és blava. No es canvien els `id` del DOM ni les crides de negoci.

**Per comprovar-ho a DEV:** desplegar conjuntament `intranet/app/IntranetPaymentLinkFailure.php`, `intranet/app/ajax/facturacio/sifBloquejarEnllacPagament.php`, `intranet/app/SifPaymentLinkAdminService.php`, `intranet/public/js/sif-payment-link-admin.js` i `intranet/public/css/sif-payment-link-admin.css`, més les dependències CSRF encara no fusionades de la mateixa PR candidata. Es recomana purgar OPcache i recarregar completament el navegador. Executar `node intranet/tests/test-payment-link-alerts.cjs`, `php intranet/tests/test-payment-link-feedback.php` i `php intranet/tests/test-payment-link-menu-integration.php`. Validar HTTP/visual real i les denegacions abans d'anul·lar cap enllaç de prova. Mai compartir ni guardar el token, la cookie de sessió o les URLs de pagament amb bearer.

### Triage de la referència
Quan es mostri una referència, cercar **només aquell `ref`** al log `INTRA_PAYMENT_LINK_ACTION_FAILURE`. `stage=INTRA_...` indica un problema anterior a SIF; `reason=SIF_CLIENT_CONFIG` apunta a configuració URL/key/secret del client; `SIF_TRANSPORT` a comunicació HTTP; `SIF_RESPONSE_INVALID` a resposta no JSON; `SIF_ACTION_UNAVAILABLE` exigeix revisar el log SIF del mateix instant. La classificació no demostra per si sola una caiguda externa.

## Proves HTTP i MySQL que faltaran

- Com a usuari amb permís: la pàgina s'obre amb el mateix menú lateral, header i CSS de la intranet; el preflight per un ID_INSC + IDPAG de prova retorna identitat coincident i no modifica res.
- Com a usuari amb només permís de consulta, sense permís o sense sessió: GET i POST 403/401; fer també POST sense CSRF i amb origen incorrecte.
- Anul·lació de curs de prova amb intent PENDING sense notificació: block_original_course_link retorna blocked=true; la taula payment_link_source_block conté SOURCE_TYPE/SOURCE_ID/IDPAG/motiu/actor i els intents PENDING tenen registre de revocació.
- Repetició idempotent per mateix actor/motiu: idempotency_reused=true. Intent d'anul·lació concurrent per actor/motiu diferent: 409, sense cap duplicació.
- Obrir de nou la URL antiga i intentar generar DS_ORDER: el checkout DEV ha de rebutjar-la. Un enllaç legítim reautoritzat amb identificador **nou** no ha de quedar blocat per la revocació de l'identificador antic.
- Intent amb notificació Redsys signada / CHARGE confirmat / callback tardà: cap anul·lació de diners, cap segona factura/càrrec i transició a conciliació/REVIEW quan pertoqui.
- Enllaç de deute de baixa ja publicat, amb la funció de publicació posteriorment desactivada: un operador amb ACL vigent ha de poder cancel·lar-lo si no hi ha resultat bancari ni estat no revocable. Publicar un altre enllaç segueix desactivat.
- Contrastar abans/després en sif_dev: factura, factura_linia, payment_transaction i payment_allocation sense modificacions a causa del bloqueig.
- Test PHP (amb checkout complet): php intranet/tests/run-payment-link-admin-pure.php i php sif/tests/run-payment-link-revocation-pure.php (inclou proves del control independent d'ACL SIF i preflight IDPAG); executar també php -l als PHP canviats. Executar proves de dues sessions MySQL8 si hi ha concurrència.

**Evidència en aquesta PR:** només codi i proves escrites; no s'han executat aquestes proves d'entorn. No marcar DESPLEGAT ni GO PRE/PROD sense resultats.

## Abast negatiu i retorn segur

- L'operació principal anul·la l'enllaç original i no emet cobraments. Els controls històrics de deute de baixa **es conserven** a la pàgina, però la seva preparació/publicació continua sotmesa a gates operatius independents i no queda activada automàticament pel nou menú. Els traspassos a escola continuen en altres fluxos i amb les seves polítiques de risc.
- Si la migració falla o els serveis no concorden, no forçar un bypass ni relaxar el guard: restaurar la versió de PHP anterior, reexaminar l'estat dels registres de bloqueig i evitar activar un checkout que ignori revocacions ja persistides.
- No esborrar registres de payment_link_source_block o redsys_payment_intent_revocation com a mètode de rollback.
