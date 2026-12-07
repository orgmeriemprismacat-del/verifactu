# INTRANET-DEV · conciliació CSS/JS i manifest V2 (NO-GO)

Aquest paquet prepara una comprovació **només de lectura** sobre els fitxers que realment són al servidor Comvive. No és un script de desplegament.

## Fitxers

- `intra_dev_asset_manifest_probe.php`: només PHP CLI 8.4, sense credencials, sense xarxa, sessió, SQL, escriptures, `opcache_invalidate()` ni repinat de manifest.
- `../tests/test_intra_dev_asset_manifest_probe.py`: sis proves locals amb carpetes i pins sintètics, sense connexió a Comvive.

## Com executar-lo en una tasca programada privada

Posar el PHP a `htdocs/scripts/intra_dev_asset_manifest_probe.php`, **mai** dins de `htdocs/public`. Si el sistema de tasques programades admet redirecció de sortida:

```sh
php /RUTA_REAL/htdocs/scripts/intra_dev_asset_manifest_probe.php --root=/RUTA_REAL/htdocs > /RUTA_REAL/htdocs/private/intra_dev_asset_probe_result.json
```

Substituir `/RUTA_REAL` pel camí real del lloc a Comvive. El directori privat de destinació ha d'existir i quedar fora del DocumentRoot, i només personal autoritzat n'ha de poder llegir la sortida.

El JSON informa de l'estat de **nou CSS/JS** i dels pins SHA-256 de `private/config/intra-dev-access.json` respecte a la llista de 48 fitxers que declara `app/IntranetDevAccess.php`. Les etiquetes `MATCH_ARCHIVED_VARIANT_1/2` només identifiquen coincidència amb còpies de Git històriques; **no** certifiquen que el codi sigui vigent o segur. `PRESENT_UNRECOGNIZED` exigeix revisar la procedència de la versió real. `MISSING_OR_UNSAFE` indica absència, manca de lectura o possible symlink. No mostra valors de contrasenyes, claus, contingut del manifest, hashes reals ni rutes absolutes.

Aquesta comprovació revisa el **conjunt de pins**; no certifica metadades de l'usuari d'accés, la validesa de la sessió, la paritat PHP-FPM/CLI, la configuració Apache o el resultat funcional en navegador. Sempre retorna `safe_to_deploy=false`, encara que el conjunt de fitxers sigui coherent.

## Estat actual de la PR #1548

- `public/css/alumnes-genera-factura-abans-pagar.css`, `table-responsive.css` i `alumnes-mostrar-alumne.css` s'han restaurat **sense alterar els bytes** des de blobs idèntics d'`original/intranet` i `codi-drive/intranet-actual`. Falta confrontar-los amb el hosting real.
- Queden pendents de validar al servidor sis JavaScript: `general.js`, `general_v5.js`, `alumnes-mostrar-alumne.js`, `alumnes-mostrar-alumne-economica-sif.js`, `alumnes-canvi-curs-sif.js`, `alumnes-mostrar-alumne-uc111.js`.
- No recuperar JavaScript històric a `public/` automàticament; els circuits econòmics, permisos i compatibilitat s'han de provar.
- No executar canvis sobre el manifest V2. No fer merge de la PR, activar flags ni desplegar fins a completar auditoria HTTP/Apache i sessió autenticada real.

Un cop executada la tasca privada, el JSON de sortida sense secrets es pot analitzar per decidir quins bytes es poden versionar i quines discrepàncies requereixen revisió.
