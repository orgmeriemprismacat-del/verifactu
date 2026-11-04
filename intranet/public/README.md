# INTRANET / public — frontera HTTP preparada (NO-GO, 04/11/2026)

**No publicar aquesta branca directament al servidor.** Els fitxers d'aquesta carpeta encara no són un desplegament certificat.

## Distribució
- `public/*.php`: 53 passarel·les de pàgina i el shell recuperat del servidor (`index.php`, `preparar-acces-dev.php`, `comprovar-entorn-dev.php`, `foto-perfil.php`).
- `public/ajax/**`: 83 passarel·les amb destins fixos a `intranet/ajax/**` privat, amb directori de treball compatible i sense dispatch dinàmic de rutes.
- `public/css`, `public/js`: localització canònica dels CSS/JS del navegador, inclòs el shell. S'han eliminat 23 CSS i 62 JS duplicats de `intranet/css/` i `intranet/js/` després de comparar-ne els SHA. Les URL HTTP continuen essent `/css/...` i `/js/...`; les comprovacions de fitxers han d'apuntar a `intranet/public/`.
- `public/assets`: recursos revisats del ZIP d'INTRANET-DEV, Bootstrap, fonts i llicències; les imatges de perfils són expressament excloses.
- `app/`: classes privades del shell i autorització; `app/inc/comprovarSessio.php` és el bootstrap canònic. Els 7 fitxers homònims de l'arrel són ponts `require_once`, i `inc/comprovarSessio.php` és un pont `require` repetible per compatibilitat d'altres UCs.

## Conciliació de recursos pendents
- Les còpies canòniques consolidades són idèntiques a les antigues, però el checkout Git encara no inclou tots els assets que referencien les pantalles llegades (p. ex., `alumnes-mostrar-alumne.php` demana `/js/general_v5.js`, `/js/alumnes-mostrar-alumne.js` i `/css/alumnes-mostrar-alumne.css`; `alumnes-genera-factura-abans-pagar.php` demana `/js/general.js`). La còpia de `codi-drive/intranet-actual/` és històrica: no es promociona ni es considera una versió vigent verificada.
- `/assets/css/general_v5.min.css` existeix al shell del ZIP, però no s'ha substituït `/css/general_v5.min.css` per aquest recurs perquè no s'ha acreditat que siguin equivalents. Verificar els recursos del servidor actual abans del desplegament.
- Els tests i els preflights que comprovaven el sistema de fitxers fan servir `public/` per als CSS/JS; les rutes dels controladors PHP es mantenen privades. Cal revisar els tests de navegador/HTTP i les URL que encara apunten a assets absents.

## Contractes i seguretat
- El shell privat recuperat es basa en l'export parcial `public.zip`, NO en una captura de l'entorn actual.
- El format `PRISMA_INTRA_DEV_ACCESS_V2` exigeix 48 hash pins de rutes relatives a `htdocs/`; falta **el manifest privat vigent** per validar i emetre el nou manifest. No s'ha eliminat ni relaxat el gate.
- Fotografies personals: només `private/media/assets/img/profiles/` al servidor, fora de Git i del DocumentRoot; `foto-perfil.php` comprova la sessió, usuari i pins abans de retornar una imatge.
- `htdocs/private/config` ha de romandre fora del repositori. No copiar les propostes de manifest com si fossin configuracions vàlides.
- Els endpoints antics no s'han reauditat individualment en aquesta PR. Provar autenticació, permisos, mètodes, CSRF i respostes abans d'activar el router.
- Reconciliació de les 7 classes i el bootstrap preparada al repositori; encara cal contrastar els fitxers reals del hosting, regenerar i aprovar manualment el manifest V2 afectat, i executar proves PHP 8.4 / Apache / HTTP abans de fusionar.
- No hi ha connexions MySQL ni desplegament real certificats per aquesta PR.

## Comprovacions offline
`php intranet/tests/test-public-gateway-boundary.php`

`python3 intranet/tools/dev-shell-migration/prepare_intranet_dev_shell.py public.zip intranet/tools/dev-shell-migration/staged`

`python3 intranet/tools/dev-shell-migration/test_intranet_dev_shell.py`

Aquests controls no demostren disponibilitat al servidor. Estat **NO-GO**.
