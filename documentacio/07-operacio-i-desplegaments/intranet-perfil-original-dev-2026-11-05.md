# INTRANET-DEV · recuperació del perfil original (05/11/2026)

## Objectiu i arrel correcta

Referència visual: segona captura aportada per la responsable. Recuperar capçalera DADES DEL PERFIL, foto rodona gran, botó de canvi de contrasenya desactivat, dades NOM/COGNOMS/DEPARTAMENT en files i etiquetes de rols de colors.

El path públic de navegació és /perfil/mostra-perfil/, reescrit al controlador autenticat actual index.php?vista=perfil. Amb el DocumentRoot apuntant a htdocs/public NO s'han de desplegar els endpoints antics o els controladors paral·lels de la primera proposta de PR #1543.

**Conciliació 07/11/2026:** PR #1543 ja integrada en main al commit `b9854425560f65dff7f58099f892fbd15a457e6c`. La nova compatibilitat additiva GET `/?vista=perfil` → HTTP 302 `/perfil/mostra-perfil/` es prepara en una PR separada. Es distingeix la URL real sol·licitada al navegador (`REQUEST_URI='/?vista=perfil'`) de la rewrite d'Apache (`REQUEST_URI='/perfil/mostra-perfil/'`). La ruta canònica NO pot entrar en bucle ni saltar a producció. No altera el login, les sessions, els rols, l'avatar ni el flux fiscal.

## FTP selectiu després d'integració al main

| Fitxer del repositori | Destí al Comvive |
| --- | --- |
| intranet/app/IntranetDevHome.php | htdocs/app/IntranetDevHome.php |
| intranet/app/IntranetDevAccess.php | htdocs/app/IntranetDevAccess.php |
| intranet/app/IntranetProfileImages.php | htdocs/app/IntranetProfileImages.php |
| intranet/public/css/perfil-info.css | htdocs/public/css/perfil-info.css |
| intranet/private/media/assets/img/profiles/ | htdocs/private/media/assets/img/profiles/ |

Respectar l'estructura privada sota htdocs/; no posar les fotografies a public/img. El .htaccess actual ja permet el path amb una reescriptura explícita. No substituir el .htaccess del servidor si no s'han conciliat abans els canvis locals. No copiar arxius de original/, tests, documents, secrets o manifests a public/.

## Proves

1. Fer php -l dels PHP modificats i executar php intranet/tests/test-intra-dev-profile-restoration.php, php intranet/tests/test-intra-dev-home-visual-contract.php i php intranet/tests/test-dev-login-hash-audit-advisory.php des d'un checkout complet.
2. Després d'iniciar sessió a https://intranet-dev.prisma.cat/, clicar la fotografia, el nom lateral i el nom superior; comprovar que l'URL és https://intranet-dev.prisma.cat/perfil/mostra-perfil/.
3. Comprovar el menú lateral existent i la targeta restaurada: capçalera blava, foto circular, taula visual de dades, rols en etiquetes sense vinyetes, botó de canvi de contrasenya inactiu.
4. A Network, si IMG_PERFIL és una de les URL històriques revisades i existeix el fitxer privat: GET /foto-perfil.php?file=FITXER autoritzat ha de respondre 200 amb image/jpeg o image/png. En cas de veure la inicial, contrastar IMG_PERFIL amb el nom del fitxer privat abans de tocar controls de seguretat. Peticions d'altres fitxers, encara que siguin del catàleg, han de tornar 404.
5. Verificar logout POST/CSRF, sessió caducada, disseny mòbil i que l'accés directe a /private/ torna 404.

**Sense validació HTTP autenticada al Comvive en aquesta PR.** No equiparar comprovacions estàtiques amb proves E2E.
