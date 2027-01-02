# WEB PROD — desplegament de pàgines públiques i slider

Decisió [DEC-WEB-PUBLIC-PROD-2027-01-02-01](../../00-control/01-governanca/DEC-WEB-PUBLIC-PROD-2027-01-02-01.md). No executar migracions ni activar flags de pagament.

## Configuració

DocumentRoot Comvive: `/htdocs/public`. Mantenir PHP 8.2. A `htdocs/private/config/runtime-secrets.ini` confirmar `SIF_ENV=production`, `WEB_DB_NAME=web` (destí PROD decidit) i el conjunt WEB_DB_HOST/USER/PASSWORD/PORT propi de producció. No copiar l'INI DEV. No cal cap dels flags de preview per accedir a les pàgines públiques PROD. No canviar els flags de DEV/PRE.

Només l'enviament de Contacte, quan la responsable vulgui obrir-lo, requereix `WEB_CONTACT_FORM_ENABLED=1`. No exigeix SMTP global ni `WEB_DEV_SMTP_MODE`: PROD usa Mail.php i mb_send_mail del hosting. Confirmar transport abans de prova real, no repetir missatges. No cal activar-lo per llegir /contacte.

## FTP

Pujar els fitxers modificats de la release canònica, sense el prefix web/, i sempre a les seves carpetes físiques. Primer la política i shell, després la resta de PHP/JS.

- `web/app/inc/PublicReadOnlyRouteUri.php` → `htdocs/app/inc/PublicReadOnlyRouteUri.php`
- `web/app/inc/PublicPrismaShell.php` → `htdocs/app/inc/PublicPrismaShell.php`
- `web/app/inc/PublicAccreditationDetailPage.php` → `htdocs/app/inc/PublicAccreditationDetailPage.php`
- `web/app/inc/PublicAuthorDetailPage.php` → `htdocs/app/inc/PublicAuthorDetailPage.php`
- `web/app/inc/PublicCatalogReadOnlyPage.php` → `htdocs/app/inc/PublicCatalogReadOnlyPage.php`
- `web/app/inc/PublicContactPage.php` → `htdocs/app/inc/PublicContactPage.php`
- `web/app/inc/PublicContestsReadOnlyPage.php` → `htdocs/app/inc/PublicContestsReadOnlyPage.php`
- `web/app/inc/PublicDiscountInformationPage.php` → `htdocs/app/inc/PublicDiscountInformationPage.php`
- `web/app/inc/PublicGenericContentPage.php` → `htdocs/app/inc/PublicGenericContentPage.php`
- `web/app/inc/PublicJornadesReadOnlyPage.php` → `htdocs/app/inc/PublicJornadesReadOnlyPage.php`
- `web/app/inc/PublicMeetingsReadOnlyPage.php` → `htdocs/app/inc/PublicMeetingsReadOnlyPage.php`
- `web/app/inc/PublicPeopleListPage.php` → `htdocs/app/inc/PublicPeopleListPage.php`
- `web/app/inc/PublicProfilesReadOnlyPage.php` → `htdocs/app/inc/PublicProfilesReadOnlyPage.php`
- `web/app/inc/PublicSummerCatalogPage.php` → `htdocs/app/inc/PublicSummerCatalogPage.php`
- `web/app/inc/PublicTutorDetailPage.php` → `htdocs/app/inc/PublicTutorDetailPage.php`
- `web/app/inc/PublicWorkshopsListPage.php` → `htdocs/app/inc/PublicWorkshopsListPage.php`
- `web/app/inc/PublicTastetsReadOnlyPage.php` → `htdocs/app/inc/PublicTastetsReadOnlyPage.php`
- `web/app/inc/PublicContactSubmission.php` → `htdocs/app/inc/PublicContactSubmission.php`
- `web/app/inc/PublicPrismaSummary.php` → `htdocs/app/inc/PublicPrismaSummary.php`
- `web/public/ajax/mostrar_tastet.php` → `htdocs/public/ajax/mostrar_tastet.php`
- `web/public/js1619773569/prisma-resum.js` → `htdocs/public/js1619773569/prisma-resum.js`
- `web/app/inc/PublicProfilesOriginalLayout.php` → `htdocs/app/inc/PublicProfilesOriginalLayout.php`
- `web/app/inc/PublicTastetsOriginalLayout.php` → `htdocs/app/inc/PublicTastetsOriginalLayout.php`
- `web/public/index.php` → `htdocs/public/index.php`
- `web/public/pagina_cursos.php` → `htdocs/public/pagina_cursos.php`
- `web/public/pagina_curs.php` → `htdocs/public/pagina_curs.php`
- `web/public/pagina_packs.php` → `htdocs/public/pagina_packs.php`
- `web/public/pagina_pack.php` → `htdocs/public/pagina_pack.php`
- `web/app/Slideshow.php` → `htdocs/app/Slideshow.php`
- `web/public/ajax/mostrar_slideshow.php` → `htdocs/public/ajax/mostrar_slideshow.php`
- `web/public/pagina_taller.php` → `htdocs/public/pagina_taller.php`
- `web/public/js1619773569/cdd-tastet.js` → `htdocs/public/js1619773569/cdd-tastet.js`

**Comprovar també** que `web/public/.htaccess` és a `htdocs/public/.htaccess`, i que `web/public/ajax/mostrar_punts_forts.php` és a `htdocs/public/ajax/mostrar_punts_forts.php` (font de main sense avís de manteniment). La release no els modifica; si són antics, substituir per la versió canònica. Els assets i les dependències revisades de DEV s'han d'haver desplegat completament a PROD; no copiar secrets, dades, `original/`, `codi-drive/` ni `sif/`.

## Neteja de l'arrel física

Abans de tocar carpetes antigues, guardar una còpia i verificar que només serveix `htdocs/public`. Comparar inventari/fitxers i cron reals del hosting; no es pot acreditar per GitHub. Renombrar o arxivar **fora del DocumentRoot** la còpia antiga `htdocs/ajax` si la versió revisada de `htdocs/public/ajax` ja és completa i no hi ha arxius operatius/privats o crons que la necessitin. Mai eliminar certificats, resguards, logs, documents d'alumnes o dades d'usuari amb la carpeta; inventariar-los i conservar el seu emplaçament privat. Fer el mateix contrast per classes PHP/copied inc i assets d'arrel. No retirar `app/`, `public/`, `vendor/`, `private/`, ni carpetes de campus/intranet/logs/cron amb propietari independent. No desplegar el .htaccess històric d'arrel: el canònic és public/.htaccess. No introduir un alias/symlink des de public/ajax cap a l'antic directori.

## Verificació posterior

- GET/HEAD de /perfils-professionals, /tastets, /competencia-digital, /qui-som, /contacte; comprovar també els enllaços a docents, autors, fitxes, subvencionats, estiu, sortejos, trobades, jornades, tallers i descomptes. Una fallada de lectura real pot retornar UNAVAILABLE, no interpretar-la com a pàgina buida. `/app/reglets-cuisenaire` conserva bloqueig de dependència no revisada.
- Obrir `/ajax/mostrar_punts_forts.php?v=20270102` i `/ajax/mostrar_slideshow.php?v=20270102`: origen www, HTML sense avís ni stack trace. Forçar recàrrega i revisar Network/OPcache si encara retorna bytes antics.
- Verificar que els resums fan GET amb scope a `/ajax/mostrar_tastet.php` i que els errors/preview/no-follow conserven noindex; revisar canonical WWW als documents normals. No emetre cap factura ni fer proves de cobrament.
- Comprovar que una URL directa `/inc/...` o `/private/...` és denegada. La URL amigable /app/reglets-cuisenaire és l'excepció virtual de routing, no un directori públic.

Registre local: PHP 8.2 WASM i Node, sense connexió al hosting ni BD; resultats a la decisió. No s'acredita acceptació externa.
