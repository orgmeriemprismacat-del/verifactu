# DEC-INTRA-PUBLIC-2026-11-04-01 — Reconciliació ZIP i separació public/app

**Aprovació:** l'usuària demana començar per crear `intranet/public` i revisar
ZIP de servidor vs repositori. **Estat:** decisió d'arquitectura; staging de
fonts, NO desplegat.

## Evidència revisada
ZIP `public.zip` aportat el 04/11/2026: 85 entrades (76 fitxers), 46 fitxers
llistats al pin de `IntranetDevAccess::scope()`, 27 còpies datades i
3 fitxers diagnòstics addicionals. No conté l'APP complet, AJAX o templates.
Classes PHP, controls de seguretat i fotos de perfils estan sota el seu public,
i el fitxer privat `private/config/intra-dev-access.json` no acompanya el ZIP.

El verificador `comprovar-paquet-dev-20261104.php` porta un mapa antic de 46
SHA-256; l'export n'ha canviat 25 respecte d'aquest mapa, inclòs CSS.
**No** implica que siguin 25 discrepàncies amb el manifest PRIVAT actual.
Ni l'inventari de hashes ni el ZIP donen accés al servidor real.

El renderer `IntranetDevHome.php` emet `data-function-id` com l'ID de fila,
sense `id`; CSS anterior esperava `id^="calendar_"` i
`.card-blau[id]`, per tant no coincidien. Les categories han de provenir de
`funcionalitats.ID_FUNCIO`; el mapa provisional està a
`intranet/app/IntranetHomeTopic.php`. No instal·lar-lo sense adaptar renderer.

## Decisió d'arbre
`intranet/public` és l'únic DocumentRoot final. CSS/JS estàtics hi van dins.
`ajax` conté només front controllers; serveis, sessions i polítiques privats
van a `intranet/app`. `intranet/templates` queda PRIVAT perquè són PHP.
`config`, `database`, `tests`, certificats i secrets NO són web.

## Decisió de migració sense trencar el login
La PR estableix la carpeta `public` amb CSS/JS clonats de Git per SHA exacte;
manté els originals mentre es migren els consumidors i proves. No importa el
runtime login real ni imatges personals del ZIP, no copia AJAX a cegues i no
modifica el manifest privat. Cal planificar el paquet `public + app + private
manifest`, revisar PHP8.4/Apache/mod_rewrite/CSRF/sessions i fer release atòmic.
Sense aquests passos, el nou `public` és **NO-GO**.
