# Primera càrrega de matrícules GESTIO → WEB PROD — 31/12/2026

Només `gestio.inscripcions` → `web.inscripcions`, lots de 500, 118.986 files al darrer informe (238 lots si la foto és vigent). No copiïs cap dada DEV ni executis un INSERT manual. Mantén el nou WEB/PAY fora de servei fins a conciliació i obertura autoritzada. La fase no genera factures, pagaments, notificacions, projeccions o nous camps fiscals. Els controls existents continuen obligatoris.

## 1. Tall i fitxers

- Atura realment els escriptors de GESTIO, WEB PROD i PAY/SIF PROD, inclosos crons, callbacks i altres portals que puguin alterar el tall; no canviar flags de negoci. Preveure el tractament dels callbacks pendents abans d'aturar-los, ni perdre notificacions ni reintentar pagaments a cegues. No aturis les tasques lectores de DEV si són independents. Completa les còpies de GESTIO, WEB, factures, fitxers i configuració i prova la restauració. Conservar retorn de la intranet antiga (si la base no és GESTIO, còpia addicional).
- A PAY PROD `pay.prisma.cat`, conserva `local.php`, runtime, secrets i estat. Des de la versió coordinada de main (carpeta `sif/`), puja `private/migration/` i `public/migracio.php` a les rutes equivalents `htdocs/` si encara no hi són; compara la regla local de `.htaccess`, sense sobreescriure altres rutes. Si ja hi ha el migrador actual, els canvis executables d'aquesta PR són `lots/model.php`, `lots/adapters.php`, `produccio/core.php`, `produccio/bulk.php`; la plantilla `lots/local.example.php` és només exemple. No publicar fitxers privats. `private/migration-data` i `state` 0700, secrets 0600.
- PAY DEV, FTP: `htdocs/private/migration-data/initial-source/inventari-20261230-01/web-bbcbcc6ca01387976b871a60cf33d98d41b1f528bb15c55a4c7d5debf1f6e530.json`. Si la font ha canviat, generar **una nova foto segellada** amb un run nou abans d'utilitzar-la. Transferir el manifest verificat en binari a PAY PROD `htdocs/private/migration-data/bbcbcc6ca01387976b871a60cf33d98d41b1f528bb15c55a4c7d5debf1f6e530` (sense prefix ni extensió; SHA-256 exacte dels bytes, verificar-lo localment). El manifest conté claus tècniques i empremtes, no és un permís ni un bolcat DEV i no s'ha de publicar.

## 2. Configuració privada operativa

A PAY PROD `htdocs/private/migration/lots/local.php`, partir de `local.example.php` si no existeix. Preservar usuari exclusiu i password_hash, rutes privades, credencials i configuració productiva. Seleccionar `$environment='production';`. Completar `$engine` amb els valors reals de `produccio/config.example.php`: `connections` gestio SELECT-only i web DML restringit, DSN utf8mb4; factures de la fàbrica PAY PROD; `pins` exactament roles gestio, web, factures amb server UUID i CURRENT_USER() del compte que realment usarà l'executor. Contrastar independentment els tres (la sessió lectora usada a PAY DEV no és acreditació del compte escriptor). SQL de lectura sota cadascun dels comptes: `SELECT DATABASE() AS db, @@server_uuid AS server_uuid, CURRENT_USER() AS account;`. Mai publicar claus o DSN. `release` SHA-1 de 40 hex de la versió coordinada desplegada; `snapshot` SHA-256 del tall verificat, no un valor inventat; `backup` SHA-256 dels bytes del rebut privat. Format de rebut i proves de retorn: produccio/README.md. Rebut al mateix directori privat, nom SHA exacte, 0600, amb environment production, phase OFFLINE_BEFORE_OPEN, pins/release/snapshot idèntics, restore_tested/frozen/writers_stopped reals, expires fix (≤24h), copies SHA-256 de gestio/web/factures/files/config i old_intranet (database gestio o separate amb legacy_intranet; files_and_config_included true). No declarar aquestes propietats si no s'han verificat. No reutilitzar secrets de DEV com escriptor PROD.

Als camps retornats del local.php, només:

```php
'environment' => 'production',
'run' => 'prod-inscripcions-20261231-01',
'scope' => 'INITIAL_WEB',
'tables' => ['inscripcions'],
'size' => 500,
'initial_manifest' => 'bbcbcc6ca01387976b871a60cf33d98d41b1f528bb15c55a4c7d5debf1f6e530',
'manifests' => [],
'document_plan' => null,
'interval' => 60,
'permit' => null,
```

Substitueix el run i el manifest si s'ha fet una foto nova; no canviar la versió mentre el run sigui actiu. No s'ha d'alterar `authorization` de l'engine (nul·la). El selector privat fa que no es recopiïn ni adoptin la resta de taules.

## 3. Primer lot real i continuació

1. Accedir a https://pay.prisma.cat/migracio.php amb l'operador privat. «Calcula el volum sense migrar». Si la foto original és vigent ha de mostrar 118.986 i 238 lots, exclusivament INITIAL_WEB.inscripcions. Si el manifest, estructura, pin o propietat no coincideixen, aturar (cap nou pla a cegues).
2. «Comprova el lot sense aplicar». Confirmar vista prèvia sense error. Apuntar SHA del pla de 64 hex que mostra la pantalla; no confondre amb SHA manifest. No es fan INSERT fins al següent pas. Un error de curs/business/epoch s'ha de solucionar, no saltar.
3. Després de corroborar còpies/tall i la previsualització, editar per FTP **només** permit de local.php: `['environment'=>'production','plan'=>'<SHA COMPLET DEL PLA>','expires'=><UNIX FIX ABANS DE CADUCAR EL REBUT>]`. Renovar preview si té més de 30 minuts. Recarregar pàgina, introduir exactament `APLICAR production <12 PRIMERS CARÀCTERS DEL PLA>`; escollir «Autoritza només el navegador». Clicar **una vegada** «Executa un pas autoritzat». La confirmació abasta els lots pendents; no programar el cron ni prémer la continuació automàtica fins a contrastar el primer.
4. A WEB PROD, SQL **només lectura**: `SELECT COUNT(*) AS inscripcions FROM inscripcions;` i `SELECT COUNT(*) AS traçades FROM prisma_web_origin WHERE table_name='inscripcions';` i `SELECT ID,LAST_IDPAG FROM idpag_sequence;`. A partir de destí inicial buit, les dues primeres han de ser 500; seqüència singleton ID=1 al màxim original o superior, no només màxim del primer lot. El panell ha de mostrar 500 confirmades / 1 lot. Si hi ha error o resultat incert, no repeteixis ni esborris l'estat (concilia al panell).
5. Si tot és conforme, es pot continuar al navegador o aturar el navegador des del panell, previsualitzar el següent lot, reautoritzar **cron** amb el mateix pla/permís vàlid i programar `htdocs/private/migration/lots/cron.php` com PHP CLI privat sense arguments cada minut. Cap altre aplicador simultani. Els passos automàtics alternen comprovació i commit, s'aturen davant discrepància i caducitat, fins a 32 passos amb pressupost flexible de 12 s. No usar cap cron DEV per aplicar a PROD. En acabar retirar el permís, aturar cron i fer conciliació; la càrrega de matrícules no autoritza l'obertura ni cap SIF. Els camps nous de WEB, les projeccions i el SIF es resolen posteriorment.

**LIMITS:** no s'ha executat el hosting ni s'ha verificat el rebut de còpies/restauració ni el temps d'escriptura. No assegurar finalització a una hora concreta, no donar cap GO global. El motor queda inactiu si manca configuració/permís.

## 31/12/2026 · Justificant de còpies opcional per a aquesta càrrega inicial

[DEC-MIG-PROD-COPIA-OPCIONAL-2026-12-31-01](../../../../00-control/01-governanca/DEC-MIG-PROD-COPIA-OPCIONAL-2026-12-31-01.md) supera només l'obligació de còpia/restauració de les instruccions anteriors per a INITIAL_WEB focalitzat i INITIAL_DOCUMENTS coordinat. GESTIO de només lectura; PROD escrit només per l'executor canònic. Amb còpia, conservar backup i rebut anterior. Sense justificant, pujar únicament `htdocs/private/migration/produccio/engine.php` des de la versió coordinada actual; a `produccio/config.php` privat posar `'backup'=>'', 'cutover'=>['backup_waived'=>true,'frozen'=>true,'writers_stopped'=>true,'expires'=><Unix fix vigent i fins a 24h>]`, release real del desplegament i mateix snapshot verificat. No declarar frozen o writers_stopped si no són veritat. No crear un hash de còpia fictici. L'operació registra BACKUP_WAIVED, no una còpia o restauració provada; sense còpia, un error posterior al COMMIT no té restauració global garantida. No activar cap flag. Si el run anterior té zero aplicades, no està armat, no està en escriptura i està aturat, iniciar run nou després de canviar config/codi; preservar estat i manifests. Càlcul de volum, preview, permís i confirmació, primer lot real, conciliació, només després automatització. SIF posterior a conciliació WEB. Altres modes i totes les proves originals, pins, journal i fiscalitat continuen obligatoris.
