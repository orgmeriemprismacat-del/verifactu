# Public HTTP gateways · contracte transitori (04/11/2026)

Aquest arbre **NO és desplegable** en substitució de `htdocs/public` mentre no s'hagin migrat i verificat el login, l'entorn i el manifest privat del paquet real d'INTRANET-DEV.

## Què s'ha preparat

- `public/ajax/**` conté els **punts d'entrada HTTP** equivalents a les rutes AJAX del repositori. Cada fitxer és un adaptador estàtic a una ubicació privada fixa (`../../ajax/**`), sense paràmetres de ruta controlats per l'usuari.
- `public/*.php` publica les pàgines/vistes existents destinades al navegador, excloent expressament els diagnòstics `preflight-*`. El codi de negoci continua fora de `public/` i conserva el context de directori de treball anterior.
- `public/css`, `public/js`, `public/assets/css` i `public/img` apleguen els recursos navegables. Durant aquesta primera compatibilitat, els originals del codi històric es mantenen per no trencar suites, imports i fragments independents.
- `inc/` és **codi PHP privat**, mai ha d'anar a `public/inc`: una etapa posterior podrà reordenar-lo sota `app/inc` quan es reconciliï el bootstrap de sessió i els pins de seguretat del DEV.
- `templates/` conté fragments HTML/plantilles privades, fora del DocumentRoot.

## Requisits de desplegament

1. Reconciliar el `public.zip` real amb el repositori (el ZIP no inclou tot AJAX/JS ni el manifest de hash).
2. Portar les classes d'accés privades a `app/`, migrar el bootstrap `index.php` i adaptar el hash de fitxers a `public/` i `app/`; no relaxar el control de SHA.
3. Revisar un per un els endpoints (sessions, rols, mètode i CSRF) i provar-los al servidor PHP 8.4. Els adaptadors només conserven la semàntica d'inclusió, NO constitueixen una auditoria de seguretat.
4. Fer l'inventari del paquet complet (fonts, fonts tipogràfiques, Bootstrap, imatges aprovades) i completar la cadena PHP/HTML real de navegació abans de retirar les rutes històriques del repo.
5. Verificar PHP CLI / Apache / fitxers servits / rol d'administració / formularis i preparar rollback.

Comprovació estàtica independent: `php intranet/tests/test-public-gateway-boundary.php`.
