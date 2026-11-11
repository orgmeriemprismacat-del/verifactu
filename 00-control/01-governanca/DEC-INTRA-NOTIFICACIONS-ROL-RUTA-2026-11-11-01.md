# DEC-INTRA-NOTIFICACIONS-ROL-RUTA-2026-11-11-01

**Data:** 2026-11-11  
**Estat:** ACORDADA en els requisits de rols i ruta neta.  
**Origen:** «les notificacions haurien de dependre d'un rol» i «els apartats no tenen .php. Son apartats amb noms que després des de Intranet.php es recondueix a la programacio».  
**Lliurament:** PR #1691 DRAFT, sense merge, desplegament, SQL o flags.

## Regla aprovada

1. L'accés a notificacions depèn dels rols de la intranet: `apartats.ROLS_VISUALITZAR` i `ROLS_EDITAR` i els rols vigents de `usuaris.ROLS`/`rols`. No hi ha autorització addicional per rols d'origen configurats al runtime de DEV.
2. L'entrada «Notificacions» és un apartat amb nom i URL neta `/notificacions/`, **sense .php**. El despatxador existent resol la vista privada. A l'INTRA DEV actual: `public/.htaccess` → `index.php` → `IntranetDevHome`, sense nou login.
3. Campana visible només si el rol permet veure l'apartat. Les APIs revaliden permisos a cada petició i filtren per `notificacions_usuaris.USUARI_ID`. Una revocació del rol bloqueja l'accés, encara que hi quedin assignacions històriques.
4. La selecció de destinataris del projector SIF i el productor intern d'errors utilitzen els mateixos rols de `apartats`. La sincronització manual exigeix, a més, `ROLS_EDITAR`. HMAC i autorització fiscal del SIF continuen sent controls independents.
5. Els correus d'errors actuals continuen funcionant, sense alteracions del seu transport o plantilles. La campana i la safata són complementàries. Llegir o descartar no resol cap incident fiscal ni impedeix un correu.
6. No es toca `original/`, PRE o PROD. Cap alta de rol nou, cap recreació de taules i cap escriptura SQL sense preflight.

## Pendent de decisió/validació

- **Audiència inicial:** la migració és una proposta acotada amb rol existent «Meriem», observat amb 1 usuari a `intra_user_role`. **No equival a confirmació de `usuaris.ROLS`.** El preflight exigeix un usuari legacy amb el rol i un ID de rol vàlid; si no, no insereix res. L'audiència final pot editar-se des de «Gestionar accessos».
- **Quins errors es publiquen:** SIF té feed `sync_page` signat, però els correus WEB/INTRANET i altres logs encara no estan connectats a escriptors de notificacions. No s'importen bústies ni s'envien duplicats.
- **Classificació per tipus d'error:** cal validar l'abast de cada rol abans d'assignar errors tècnics, fiscals o acadèmics a grups més amplis.
- **GO DEV:** comprovació real de `intra_dev`, PHP 8.4, sessió, rutes, permisos, HMAC, concurrència i proves HTTP/browser, abans de flags o desplegament.

**Traçabilitat:** PR #1691; `intranet/database/diagnostics/2026_11_11_intra_notifications_role_parity_readonly.sql`; `intranet/database/migrations/2026_11_11_000001_add_notifications_menu_dev.sql`; `intranet/tests/test-intra-notifications-shell-static.php`.

**Estats:** DOCUMENTAT i IMPLEMENTAT EN BRANCA; PROVAT/VERIFICAT al servidor PENDENT; DESPLEGAT NO.
