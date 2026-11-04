# INTRANET / public — preparació del nou DocumentRoot (NO-GO DEV)
**Staging de fonts; NO desplegar aquesta carpeta com a reemplaçament de `htdocs/public`.**
L'export real del servidor és un `public/` parcial: classes PHP exposades, 46
recursos sota un manifest privat de SHA-256, i còpies datades. El repositori
tenia `intranet/css`, `intranet/js`, `intranet/ajax` i `intranet/templates`
però cap arbre públic canònic.

## Destinació final
- `public/assets/css/`: CSS general i variables (còpia revisable de `intranet/css`).
- `public/css/`, `public/js/`: recursos visibles pel navegador (blobs copiats de `main` en aquesta branca); versions originals temporalment conservades.
- `public/ajax/`: **només endpoints HTTP** després d'auditar require, autenticació, CSRF, POST i rutes. Encara NO s'hi han mogut.
- `intranet/templates/`: només plantilles PHP internes, fora del DocumentRoot.
- `intranet/app/`: classes PHP privades. NO moure-hi automàticament el runtime real del ZIP.
- `public/assets/img/`: només imatges públiques aprovades; fotos de perfil no s'importen del ZIP.
- Configuracions/SQL/proves i `private/config/intra-dev-access.json` MAI a `public` ni a Git.

## Estat del tall
Els 23 CSS i 62 JS nous provenen dels blobs exactes de `main` (85 recursos).
Això **no** reprodueix tot el contingut de `htdocs/public` del servidor:
els fitxers PHP de login/home, Bootstrap/fonts/imatges, CSS de login i els
endpoints AJAX encara necessiten reconciliació. Els originals continuen a
`intranet/css` i `intranet/js` durant la transició per no trencar referències.
No declarar aquesta còpia nova font única fins que es faci el cutover.

Els colors nous depenen de `data-home-topic`, calculat al servidor per
`ID_FUNCIO` i no per títol ni per identificadors inexistents.
`public/assets/css/home-topics.css` és una proposta d'estils que caldrà
carregar DESPRÉS de `inici.min.css` quan s'integri el bootstrap real.

## Gate obligatori abans de desplegar
1. Comparar exactament el ZIP d'INTRA-DEV i el repositori; determinar autoritat fitxer per fitxer.
2. Migrar PHP de classe fora de public i ajustar els `require_once` dels front controllers;
   adaptar el manifest privat per a rutes `public/` i `app/`.
3. Revisar dependències i migrar cada endpoint AJAX amb proves 401/403/CSRF/HTTP.
4. Comparar SHA-256 del paquet complet, sense desactivar la verificació ni repinar un
   manifest desconegut. La configuració `private/` queda fora de Git.
5. Verificar rutes/certs/cookies/DocRoot al hosting, i desplegar paquet atòmic
   amb rollback. Sense això: **NO-GO**.

Vegeu `documentacio/07-operacio-i-desplegaments/2026-11-04-intranet-public-zip-auditoria.md`.
