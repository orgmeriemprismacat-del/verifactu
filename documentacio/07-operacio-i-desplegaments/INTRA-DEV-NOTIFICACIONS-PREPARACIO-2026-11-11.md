# INTRA-DEV · Preparació del sistema de notificacions — 11/11/2026

**Estat:** candidat de codi a la branca `feat/intra-dev-notifications-shell-2026-11-11`. Cap merge a main, desplegament, SQL, HMAC, enviament, ni activació executats.

## Punt de partida

La intranet original no tenia notificacions. A la nova ja existien a main `NotificacionsService`, `NotificationAudienceResolver`, un feed d'incidències SIF, API i una pàgina HTML bàsica, sense integració al shell de DEV. Aquesta branca prepara la campana, el comptador i la safata dins del portal actual de PrisMa, sense crear un segon sistema ni modificar els circuits de correus i incidències fiscals.

## Implementació preparada

- La capçalera de `IntranetDevHome` incorpora una campana i el nombre de no llegides quan el flag és ON i la fila d'`apartats` de notificacions és visible per l'usuari.
- La ruta `/notificacions.php` utilitza `IntranetDevHome::render` i `IntranetDevAccess::renderNotificationsPortal`; hi ha CSS scoped, script amb `textContent`, consulta, actualització, «Marcar com a llegida» i «Descartar».
- La pàgina i l'API comproven sessió revalidada, host DEV i permisos actuals a `apartats.ROLS_VISUALITZAR`. L'API conserva també els filtres de destinatari i origen existents; el POST exigeix CSRF i mateix origen.
- S'han substituït els `unserialize` no restringits dels dos endpoints per `SifAuthenticatedActor::fromSerializedSession`, que només accepta les classes de sessió previstes.
- El carregador de configuració privada ara admet les variables de notificacions i els entrypoints les llegeixen abans de comprovar els flags. No hi ha cap secret ni valor d'activació al codi versionat.
- Migració opcional `intranet/database/migrations/2026_11_11_000001_add_notifications_menu_dev.sql`: afegeix una entrada principal a `apartats` només si les comprovacions prèvies passen, amb visibilitat inicial exclusiva de l'actual SUPERADMIN, no reescriu ACL existents.
- Diagnòstic `intranet/database/diagnostics/2026_11_11_intra_notifications_cutover_readonly.sql`: només lectura sobre estructura, rol, comptatges i versió d'origen.

## Abans d'activar a DEV

1. Verificar físicament a `intra_dev` les taules `notificacions`, `notificacions_usuaris`, `rols`, `usuaris`, `apartats` i `intra_user_role`. Les taules de notificacions es van declarar importades el 11/10, però no s'ha acreditat el postflight real.
2. No reexecutar les migracions CREATE del 11/10. El greenfield antic manca la columna `ORIGEN_UPDATED_AT` que requereix el servei; si falta, preparar un ALTER additiu després d'inspeccionar el DDL real i sense pèrdua de dades.
3. Verificar la política d'audiència: l'accés a la pantalla prové d'`apartats`; el filtre actual per origen depèn de `intra_user_role`, `rols` i `INTRA_NOTIFICACIONS_SIF_ROLS/WEB_ROLS/INTRANET_ROLS`. No assignar rols addicionals ni activar la safata fins a conciliar-ho amb els rols efectius.
4. Desplegar els fitxers aprovats només al host `intranet-dev.prisma.cat`; revisar PHP 8.4, DocumentRoot `public/`, CSP, CSS, login i compatibilitat amb altres pantalles. Si el preflight ho permet, aplicar després la migració opcional de menú manualment a `intra_dev` i comprovar les ACL.
5. Activar `INTRA_NOTIFICACIONS_ENABLED=1` exclusivament al runtime privat de DEV **només després** d'aquestes comprovacions. Provar un usuari autoritzat i un sense permís, revocació de rols, compte de no llegides, lectura i descart per destinatari, CSRF, expiració, errors 401/403 i mòbil.
6. Mantenir `INTRA_NOTIFICACIONS_SYNC_ENABLED=0` i `INTRA_NOTIFICACIONS_SYNC_WEB_ENABLED=0` fins a validar l'API signada `sync_page` amb `sif_dev`, HMAC, UUIDs, versions, paginació, concurrència, reintents i fonts. No connectar encara els productors d'errors reals de WEB/INTRA.
7. La safata no és un correu SMTP ni un gestor fiscal. Llegir/descartar no resol ni altera `errors_verifactu`. La font autoritativa del SIF i els seus treballadors d'outbox segueixen separats.

## Verificació i estat

La prova `intranet/tests/test-intra-notifications-shell-static.php` és un contracte offline de connexions, autorització, CSP, CSRF, entrades, JS i SQL. Cap test live MySQL/HTTP/HMAC/hosting ha estat executat en aquesta sessió. Les PR #594/#609/#817/#820 són antecedents; cap es reobre ni s'importa en bloc.

**IMPLEMENTAT EN BRANCA / VALIDACIÓ D'ENTORN PENDENT / NO DESPLEGAT.** El desenvolupament no equival a GO, a executar DDL, a activar workers ni a enviar avisos.
