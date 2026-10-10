# Nova BD WEB productiva `web` — decisió i ordre segur de transició

**Data:** 10/10/2026. **Estat:** planificat, sense crear ni modificar BDs al hosting. Aquesta fitxa actualitza el nom provisional `gestio_next`: **la futura BD productiva WEB es dirà `web`**.

## 1. Matriu de BDs i autoritat

| Base | Estat/propietat | Destí de les dades |
| --- | --- | --- |
| `gestio` | WEB **PROD actual**; legacy | Manté les dades reals fins a cutover autoritzat; després conservar històric i reconciliar |
| `web_dev` | WEB DEV; comunicada buida, SQL greenfield preparat | Fixtures sintètics i proves de programació |
| `web_pre` | WEB PRE; comunicada buida, SQL greenfield preparat | Candidat d'esquema/codi validat; no s'hi pressuposen dades reals |
| **`web`** | **WEB PROD futura**; encara **no creada** | Rebrà el model validat i només les dades de negoci de `gestio` necessàries per al funcionament |
| `factures` | PAY/SIF PROD actual | Única autoritat fiscal / cobraments; mai copiar-la a WEB |
| `intranet_prisma` | INTRANET PROD actual | Sense canvis; futura evolució separada |

No confondre **BD `web`** amb l'aplicació web ni amb **taula `gestio.factures`**. La configuració productiva de PAY/SIF **no** canvia: `factures`.

## 2. Decisió comunicada

La responsable crearà **més endavant** la BD de producció `web` i hi traspassarà **les dades necessàries per a la nova connexió de Web**. Posteriorment preveu **una còpia de preproducció**. **No s'ha concretat si aquesta còpia serà PRE → una altra BD o PROD → PRE**, ni si serà només esquema, configuració o dades. No decidir el sentit de la còpia ni executar-la sense confirmació.

## 3. Ordre de treball segur

1. **DEV:** crear `web_dev` a partir del [greenfield](../../web/database/schema-next/web_dev_greenfield_2026-10-10.sql) amb preflight BD buida, validar import MySQL 8, codi PHP/JS, índexs, charset, diners decimals i integració PAY-DEV.
2. **PRE:** validar `web_pre` amb el [greenfield](../../web/database/schema-next/web_pre_greenfield_2026-10-10.sql) i fixtures; comprovar incidències de dades/relacions i proves de recuperació.
3. **PROD futura:** quan la responsable creï `web`, construir-la amb una **versió immòbil i validada** de l'esquema de PRE; no aplicar el fitxer destinat a `web_pre` tal qual perquè porta `USE web_pre`. Preparar script específic per `web` i validar DSN, permisos i col·lacions.
4. **Traspàs de dades:** identificar taula a taula de `gestio` quins registres continuen vigents. Importar amb ETL idempotent, convertir `latin1` a `utf8mb4`, convertir `FLOAT` a `DECIMAL` amb evidència, conservar mapes d'IDs i relacions. No importar credencials ni secrets a entorns de prova.
5. **Conciliació:** comparar claus primàries, comptatges i sumes rellevants, inscripcions/packs, cobraments legacy, factures i relacions històriques contra PAY/SIF; verificar per cada pagament la traçabilitat monetària sense inventar equivalències d'IDPAG o ID de factura.
6. **Cutover:** aprovar GO/NO-GO amb backup/restauració provats, aturar/controlar escriptures a `gestio`, capturar deltes, canviar l'única connexió WEB PROD a `web` de manera controlada i vigilar els callbacks i reintents. No fer escriptures simultànies descoordinades a les dues BDs.
7. **Còpia de PRE anunciada per a després:** abans d'executar-la, documentar explícitament **origen, destí, dades incloses, anonimització, credencials, sincronització i reversibilitat**. No restaurar íntegrament PRE damunt de `web` carregada amb dades reals. Si es vol una rèplica PROD → PRE, només amb dades anonimitzades i integracions de prova.

## 4. Contracte de promoció PRE → PROD

Es promou a producció **l'esquema versionat i el codi validat**, no necessàriament la totalitat de dades de PRE. Per promocionar l'estructura, cal versionar un fitxer propi amb `USE `web`;` i fer controls de checksum/DDL; no fer `sed` manual no auditat al phpMyAdmin. Els secrets, usuaris MySQL, dominis, SMTP, passarel·la i mode AEAT són **propis de cada entorn**.

Una còpia física de PRE a PROD només és acceptable abans de carregar dades productives i després de revisar què conté. Un restore posterior esborraria o reescriuria les dades reals i els identificadors; per tant, és **NO-GO** sense una migració de dades de preservació explícita.

## 5. Lliurables pendents i proves

- El nom de la BD `web` és una **decisió de disseny**, no una BD creada o accessible.
- Import MySQL real de `web_dev` i `web_pre` i prova dels nous `CHECK`/FK.
- Auditoria de totes les consultes i escriptures del codi PHP/JS abans de modificar les connexions productives.
- Inventari de **quines dades** són necessàries; els exports del 10/10/2026 són **només estructura**, de manera que encara no es pot elaborar un ETL fiable per files.
- Escriptura de migracions i scripts executables específics de `web` quan s'hagi estabilitzat la versió de PRE; no executar-los abans.
- Precisar la direcció i el contingut de la còpia de PRE anunciada.
- Proves de seguretat, restauració, reconcil·lació monetària, retencions i permisos.

**Norma:** cap canvi sobre `gestio` o `factures`, cap BD `web` creada automàticament, i cap migració o còpia de dades reals sense pas explícit i evidència d'execució.
