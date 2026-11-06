# C51: executar amb el selector PHP del panell, CLI i phpMyAdmin

Aquest complement s’afegeix al paquet complet C51 ja lliurat. No el substitueix ni conté els dumps. Manté el runtime immutable `1ab5b6493a00a7bcecf24f4ee03998f1e399c534`, les migracions del projecte, MigrationRunner, UC011 i els seus guards. No restaura els originals sobre DEV. No requereix SSH, ordres `.sh` manuals ni client `mysql` al hosting.

**Execució:** el panell inicia PHP CLI; aquest PHP inicia internament Bash i Python. Cal `/bin/bash` executable i Python >=3.11 al servidor. El diagnòstic aportat acredita PHP 8.4.27, proc_open i Python 3.11.2; encara no acredita Bash, connexions, permisos ni límits del panell. `00-inici.php` els comprova progressivament. PyMySQL 1.1.2 s’inclou amb la llicència; no cal `pip`. Les proves locals no són una execució al hosting.

## 1. Preparar els fitxers

1. Reconstrueix i extreu el paquet complet C51 ja lliurat, segons les seves instruccions de transport. No tornis a preparar els dumps ni importis els SQL originals a DEV.
2. Extreu aquest complement. Copia la carpeta `panell-c51` dins l’arrel del paquet complet, al costat de `runtime-c51.zip`, `SHA256SUMS.txt` i `originals`.
3. Puja el conjunt amb FileZilla en **mode binari** a una carpeta privada fora de tots els DocumentRoot. Exemples conceptuals: carpeta privada al costat de `htdocs`, mai dins `htdocs/public`, `public_html` o `httpdocs`. Els dumps, la configuració, els contextos i els logs contenen dades privades: carpetes 700 i fitxers 600, mateix usuari que executa el panell. No publiquis la carpeta per HTTP.
4. Copia `config-private.example.php` com a `config-private.php`. Conserva la sintaxi PHP. `material_root` ha d’assenyalar l’arrel absoluta del paquet complet. `private_directory_confirmed=true` només quan hagis comprovat la ubicació privada. Les credencials s’escriuen en aquest fitxer local del hosting; no les enviïs pel xat ni a GitHub.

## 2. Primer diagnòstic, sense escriure a BD

Selecciona **`00-inici.php`** al panell. Recupera amb FileZilla l’últim `resultats/RESULTAT-00-*.json`. No cal sortida en pantalla. Amb `allow_database_inspection=false` no obre connexions.

Configura els quatre comptes de DEV, els host/ports i els DSN. Forma del DSN: `mysql:host=HOST;port=3306;dbname=sif_dev;charset=utf8mb4`; per WEB, `dbname=web_dev`. `WEB_BRIDGE_READ_*` i `WEB_BRIDGE_WRITE_*` poden usar el mateix compte disponible; READ designa la funció del procés. El codi del diagnòstic limita les consultes a metadades en transaccions de lectura encara que el compte tingui més permisos.

Posa `allow_database_inspection=true` i torna a seleccionar `00-inici.php`. Revisa els quatre noms de BD, UUID i les tres rutes Python. Copia els UUID observats als quatre camps `*_SERVER_UUID` de la configuració. El diagnòstic no aplica SQL estructural ni dades. Si apareix NOT_QUALIFIED, cal resoldre la connexió o els permisos indicats; no és un PASS. Si falten els modes de sessió exigits, el preflight canònic s’aturarà abans d’aplicar.

## 3. Execució des del panell

Selecciona **`executa-seguent.php`**. Cada invocació executa una sola fase pendent. L’ordre està fixat a `steps.json`; no l’edites. El selector també serveix per a les pauses dels lots. Alternativament pots seleccionar directament `01-executa.php`, `02-executa.php`, etc., en l’ordre de la taula final. No cal passar arguments al panell.

Després de cada invocació, descarrega l’últim `resultats/RESULTAT-FASE-*.json`, `SORTIDA-FASE-*.log` i `ERRORS-FASE-*.log`. El JSON indica els noms exactes dels logs. Els plans i rebuts de les eines es desen a `material_root/work-panell-c51`. No els publiquis.

- `STEP_FINISHED`: aquesta fase ha acabat; revisa’n els plans/resultats i continua quan correspongui.
- `PAUSED_REPEAT_SAME_PHP`: lot pausat amb progrés enregistrat; selecciona de nou el mateix PHP o `executa-seguent.php`.
- `BLOCKED`, `STOPPED_REVIEW_REQUIRED` o `INCOMPLETE_REVIEW_REQUIRED`: atura’t i conserva els fitxers. No esborris `active-run.json`, contextos o journals ni tornis a aplicar a cegues. Una interrupció pot haver confirmat DDL o una importació; cal contrastar l’estat real amb l’eina canònica abans de reprendre.
- `STEP_PREVIOUSLY_RECORDED_NO_TARGET_RECHECK`: aquell pas ja constava acabat. No és una nova comprovació de la BD.
- `STEP_FINISHED_GLOBAL_REVIEW_REQUIRED`: s’han generat els postflights; cal revisar-los. No significa que totes les dades siguin correctes ni que es pugui activar el circuit fiscal.

El bloqueig local impedeix solapaments d’aquest adaptador; no atura els escriptors de l’aplicació. Atura els escriptors DEV pels mecanismes habituals abans d’autoritzar aplicacions. Les transaccions, els plans i la represa física continuen a càrrec de les eines del projecte. El registre d’invocacions de PHP no és el ledger de MigrationRunner.

## 4. Pauses de revisió i configuració

Per a 01–04B no cal accedir a BD: verificació del transport, eines, càpsula, 374 materials històrics i 33 documentals. 04C prepara perfils privats a partir dels comptes/UUID configurats; no es connecta. Per continuar amb 05, posa `allow_database_steps=true`.

**Després de 06:** revisa els plans WEB/INTRA/IDPAG/GESTIO. Amb els escriptors aturats, posa `allow_write_steps=true` i només les confirmacions acreditades a `YES`: `PRISMA_MIGRATION_DDL_APPROVED`, `PRISMA_MIGRATION_DBA_APPROVED` si el pla exigeix revisió DBA, `PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED`, `PRISMA_MIGRATION_ESTAT_WRITERS_QUIESCED`. Les eines les validen. Un esquema divergent requereix revisió; phpMyAdmin no ha de ser el mecanisme de descobrir un canvi parcial després d’un error.

**Després de 08–09:** descarrega i revisa `sif-dev-prefix90-review.json` i la proposta de permís. L’aprovació general dels cinc triggers i dos CHECK ja està registrada i no es torna a demanar. Escriu a `C51_STRUCTURE_REVIEW_APPROVAL_SHA256` el SHA de la revisió d’aquest destí que apareix al context/rebut privat i identifica `C51_OPERATOR`. 09A genera el permís específic i el passa al validador canònic abans d’escriure’l. No aprova objectes nous ni modifica el ledger.

**Abans de 12, 13A i 14A:** revisa els dry-runs anteriors. Marca `PRISMA_MIGRATION_DEV_APPROVED=YES` i `PRISMA_MIGRATION_REVIEWED_DATA_APPROVED=YES` per als canvis no fiscals aprovats. Per a 14A també `PRISMA_MIGRATION_ADMINISTRATIVE_INVOICE_COPY_APPROVED=YES` i `PRISMA_MIGRATION_FACTURES_WRITERS_QUIESCED=YES`. Les factures existents no se sobreescriuen.

**Abans de 17:** exporta `intra_dev` actual des de phpMyAdmin, estructura i dades, després de la còpia, i puja l’export privat. Configura `C51_INTRA_CURRENT_DUMP`. `00-inici.php` pot calcular-ne el SHA sense consultar BD: copia’l a `C51_INTRA_CURRENT_DUMP_SHA256`. 17–18 generen el preview i SQL ROLLBACK. Revisa’ls; per a 19–20 fixa `C51_INTRA_SQL_APPLY_APPROVED=YES`, amb escriptors INTRA aturats. 20 executa primer el SQL de prova amb ROLLBACK i després la variant COMMIT, amb els comptes configurats i sense client mysql. Abans de 20A, exporta de nou INTRA i configura `C51_INTRA_POST_DUMP` i el seu SHA; 20A compara els permisos coneguts i manté la quarantena.

**Abans de 25:** configura `C51_COEX65_EXPIRES_AT` amb una caducitat UTC futura suficient per importar i fer replay, format `YYYY-MM-DDTHH:MM:SSZ`. Revisa el pla de coexistència/hold abans de 26. És el permís històric finit de 65 casos; no amplia el comptador ni habilita emissió. 27 fa 374 imports i 374 replays pel CLI UC011; pot necessitar moltes invocacions curtes. Els permisos finits només es passen als 65 i als 8 casos previstos.

**Després de 30:** revisa els sis plans i preflights a `documentary-projection`. Copia el `REVIEW_PLANS_SHA256` del log a `C51_WEB_PLAN_APPROVAL_SHA256`. 30A invoca el worker documental canònic en lots; les tres banderes documentals s’habiliten només en aquest procés. No són una activació permanent del hosting.

**Abans de 32:** exporta les quatre BD de destí, estructura i dades, des de phpMyAdmin amb un tall coherent d’escriptors aturats. Desa-les privadament com `web_dev.sql`, `gestio_dev.sql`, `intra_dev.sql`, `sif_dev.sql` dins `C51_FINAL_EXPORT_DIR`. Configura `C51_INTRA_AS_OF` amb el tall en format `YYYY-MM-DD HH:MM:SS`. 31 verifica el material SIF per lectura; 32 genera el postflight de totes quatre a partir dels exports. Cal revisar els recomptes d’origen/destí/absents/divergents/orfes i exclusions. El REVIEW esperat del report genèric continua sent REVIEW real.

No canviïs `material_root`, la carpeta de treball ni els materials a mig procés. No executis dues còpies del paquet sobre els mateixos destins.

## 5. CLI, PHP i phpMyAdmin

Amb una CLI disponible: `php 00-inici.php`, `php executa-cli.php` per executar la fase pendent, o `php executa-cli.php 05` per una fase concreta que respecti la seqüència. El PHP ha de disposar dels mòduls comprovats; Windows només amb Python no executa aquests PHP. La via del panell evita instal·lar PHP/MySQL al Windows.

phpMyAdmin serveix per als exports i els diagnòstics SELECT-only de `diagnostics/`. També pot executar, en lloc del pas 20 PHP, el parell de SQL privat revisat de permisos INTRA: primer ROLLBACK i després COMMIT, amb escriptors aturats i verificació posterior. Si uses aquesta alternativa, no manipulis el registre d’invocacions per saltar passos; mantén el pas 20 canònic idempotent i 20A verifica l’estat resultant.

La migració completa de dades amb divisions WEB/GESTIO/SIF no es converteix en un SQL genèric per enganxar a phpMyAdmin. La via reproduïble executa els scripts existents, que controlen transformacions, conflictes i fiscalitat. No s’ofereix un segon conjunt de DDL autònoms que descoordini MigrationRunner. No executis els SQL `REVIEW_ONLY` com si fossin scripts aprovats.

## 6. Límits que es conserven

121 factures SL només a GESTIO; sis vincles WEB individuals diferits; rols 10/11/12/72 en quarantena; 17 àlies D i 14 divergències fiscals protegides; duplicats documentats sense doble còmput. Les noves dades posteriors al tall necessiten un delta nou i revisat. La migració no fa reemissions, cobraments, devolucions, registres AEAT ni hashes fiscals nous. Els hashes de fitxers aquí només controlen integritat del paquet.

El complement no aplica el suplement independent del gestor d’accessos INTRA ni certifica tots els canvis posteriors de main. Consulta el seu procediment de propietari separat al paquet complet.

## Seqüència exacta

| Fase | Funció | Accés a BD | Escriu a BD |
|---|---|---|---|
| 01 | Descàrrega, eines i espai privat | No | No |
| 02 | Descàrrega, eines i espai privat | No | No |
| 03 | Configuració de connexions sense secrets al paquet | No | No |
| 04 | Recuperar i verificar el paquet de dades inicial ja preparat | No | No |
| 04A | Validar totes les fonts sense connexió a BD | No | No |
| 04B | Vincular entrades privades | No | No |
| 04C | Preparar perfils de destí | No | No |
| 05 | Diagnòstic inicial a phpMyAdmin | Sí | No |
| 06 | Estructura dels canals WEB/INTRA/GESTIO | Sí | No |
| 07 | Estructura dels canals WEB/INTRA/GESTIO | Sí | Sí |
| 08 | Estructura SIF: revisió i aplicació C51 | Sí | No |
| 09 | Estructura SIF: revisió i aplicació C51 | No | No |
| 09A | Aprovar pla concret de substitucions | No | No |
| 10 | Estructura SIF: revisió i aplicació C51 | Sí | Sí |
| 11 | Dades no fiscals, divisions i factures administratives | Sí | No |
| 12 | Dades no fiscals, divisions i factures administratives | Sí | Sí |
| 13 | Dades no fiscals, divisions i factures administratives | Sí | No |
| 13A | Aplicar còpia no fiscal revisada | Sí | Sí |
| 14 | Dades no fiscals, divisions i factures administratives | Sí | No |
| 14A | Aplicació i verificació de la còpia literal GESTIO | Sí | Sí |
| 15 | Dades no fiscals, divisions i factures administratives | Sí | No |
| 16 | Dades no fiscals, divisions i factures administratives | Sí | Sí |
| 17 | INTRA i permisos | No | No |
| 18 | INTRA i permisos | No | No |
| 19 | INTRA i permisos | No | No |
| 20 | INTRA i permisos | Sí | Sí |
| 20A | Reconciliar permisos després de l’aplicació | No | No |
| 21 | UC011, coexistència i anotacions | Sí | No |
| 22 | UC011, coexistència i anotacions | Sí | Sí |
| 25 | UC011, coexistència i anotacions | Sí | No |
| 26 | UC011, coexistència i anotacions | Sí | Sí |
| 27 | UC011, coexistència i anotacions | Sí | Sí |
| 28 | UC011, coexistència i anotacions | Sí | No |
| 29 | UC011, coexistència i anotacions | Sí | Sí |
| 30 | UC011, coexistència i anotacions | Sí | No |
| 30A | Projectar plans documentals revisats | Sí | Sí |
| 31 | Verificació final i criteri d’acceptació | Sí | No |
| 32 | Verificació final i criteri d’acceptació | No | No |
