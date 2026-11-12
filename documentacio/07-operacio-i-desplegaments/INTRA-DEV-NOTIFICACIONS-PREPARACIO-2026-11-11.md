> **Continuació 12/11:** [hooks, consumidor i proves locals](INTRA-DEV-NOTIFICACIONS-COMPLECIO-2026-11-12.md). SUPERATS PARCIALMENT els pendents de codi i proves locals d’aquesta fotografia; hosting i activació continuen separats.

# INTRA-DEV · Integració de notificacions per rol — 11/11/2026

**Estat:** PR #1691 DRAFT. Codi candidat, sense merge, desplegament, execució SQL, emails ni activació. La intranet original no tenia safata de notificacions; la nova conserva el servei, l'API i el feed SIF ja preparats a main.

## Confirmacions de la BD, facilitades per la responsable (11/11/2026)

- `intra_dev` MySQL 8.0.40; sis taules presents i InnoDB: `apartats`, `rols`, `usuaris`, `intra_user_role`, `notificacions` i `notificacions_usuaris`.
- `notificacions.ORIGEN_UPDATED_AT` existeix (`datetime(6)`); índex `uq_intra_notif_origin_event` i índexs de destinataris/versions presents.
- `notificacions` i `notificacions_usuaris` tenen 0 files. No s'ha fet cap ingesta de notificacions.
- No hi ha fila d'apartat `/notificacions.php` (ruta anterior incorrecta).
- Comptadors normalitzats `intra_user_role`: «Meriem» 1, «Developer» 6, «SUPERADMIN» 0. **No s'han contrastat amb `usuaris.ROLS`**, que és el camp real usat pel menú de DEV: aquesta és la següent comprovació.

**NO tornar a executar migracions CREATE del 11/10 ni afegir la columna ORIGEN_UPDATED_AT: ja existeixen.**

## Correcció del circuit de la intranet

La responsable exigeix que el rol i la ruta siguin com a l'aplicació actual: `apartats.NOM='Notificacions'`, `apartats.URL='/notificacions/'`, `ROLS_VISUALITZAR` i `ROLS_EDITAR`. La ruta es resol amb el dispatcher (Apache `.htaccess` → `public/index.php` → `IntranetDevAccess` → `IntranetDevHome`). El fitxer `public/notificacions.php` és només un àlies de redirecció a la ruta neta. La vista privada és un fragment de la plantilla existent, no una segona pàgina/login.

La campana i la safata únicament es mostren als usuaris amb permís real a `apartats`. La sessió recarrega els rols de `usuaris.ROLS`, les APIs tornen a comprovar el rol i cadascun veu només els registres propis de `notificacions_usuaris`. La revocació del rol bloqueja la consulta. El projector SIF i el productor de noves notificacions utilitzen la mateixa audiència numeric-legacy; no necessiten que `intra_user_role` s'hagi migrat completament. Només la sincronització manual necessita a més `ROLS_EDITAR`; la signatura SIF HMAC segueix independent.

## Què cal fer per activar la pantalla

1. Executar **només lectura** `intranet/database/diagnostics/2026_11_11_intra_notifications_role_parity_readonly.sql` en `intra_dev`. Comparar el rol «Meriem» i els altres entre `usuaris.ROLS` i `intra_user_role`; comprovar ID i exclusions d'IDs històrics (10,11,12,72).
2. Després de verificar el rol triat, revisar la migració opcional `intranet/database/migrations/2026_11_11_000001_add_notifications_menu_dev.sql`. Per defecte proposa únicament el rol existent «Meriem» per a una prova restringida, sense endevinar-ne l'ID ni crear-lo. Si el preflight retorna 0, **aturar-se** i conciliar els rols, no forçar INSERT. La migració no reescriu una fila existent.
3. Desplegar els fitxers de la PR quan s'aprovin, verificar PHP 8.4, rewrite d'Apache, host/document root de DEV, login, expiració i navegació. Els components CSS i JS només es carreguen al portal amb flag d'activació.
4. Amb la ruta i els rols comprovats, habilitar `INTRA_NOTIFICACIONS_ENABLED=1` **només al runtime privat de DEV**, comprovar la campana (inicialment 0), la safata, els 401/403, lectura/descart amb CSRF i els efectes d'una revocació de rol.
5. Per portar errors SIF, fer proves específiques de `sync_page`, HMAC, UUID, dades minimitzades, MySQL, idempotència, versions i concurrència; només aleshores considerar `INTRA_NOTIFICACIONS_SYNC_ENABLED=1`. El trigger manual web roman desactivat per defecte i també exigeix `ROLS_EDITAR`. El SIF no es modifica en marcar llegit.
6. Els correus d'errors actuals es mantenen: el codi no toca SMTP ni la cua de correus. Els errors nous WEB i INTRANET han d'enviar-se a `IntranetErrorNotificationProducer::publishForNotificationSection` només des del backend després d'un registre amb ID estable. **Els hooks reals de logs/correus encara no estan connectats**, així que no es pot afirmar que tots els correus apareguin a la safata.
7. Proves offline versionades: `intranet/tests/test-intra-notifications-shell-static.php`. **No s'ha executat** amb PHP CLI en aquest treball ni tests HTTP/BDD/HMAC/FTP al servidor.

## Regla de seguretat i responsabilitats

- `apartats` controla qui veu/gestiona; `notificacions_usuaris` vincula l'alerta a cada usuari; `notificacions` és la projecció local.
- `sif_dev.errors_verifactu` i l'historial d'accions són la font dels incidents; `notification_outbox` i SMTP són canals diferents.
- Lectura/descart no equival a resolució. No s'exposen NIF, XML, claus, credencials, cossos dels correus ni detalls fiscals a les notificacions.
- Si es volen audiències diferents per error de facturació, acadèmic, tècnic o seguretat, decidir-ne permisos per categoria abans d'augmentar rols públics.

**Decisió canònica:** `00-control/01-governanca/DEC-INTRA-NOTIFICACIONS-ROL-RUTA-2026-11-11-01.md`.  
**Estats:** documentat i implementat en branca; proves al servidor pendents; no desplegat.
