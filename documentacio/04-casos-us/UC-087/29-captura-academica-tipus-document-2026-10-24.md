# UC-087/29 · Captura acadèmica del tipus documental i país emissor

**Data:** 24/10/2026. **Origen:** decisió explícita d'evitar qualsevol verificació física rutinària de documents per Secretaria. **Abast:** matrícula CURS/USOC/PACK i lectura de PAY/CURS. **Base revisada:** `main@175bb506144a2b13223f310a83e5a79e8eb4536f`. **Estat:** codi candidat en PR #1307, sense merge ni migració aplicada.

## Recorregut implementat en la branca

1. Formularis `web/InscripcioCurs.php`, `web/InscripcioCursAfiliat.php`, `web/InscripcioPack.php`: cinc opcions específiques, país emissor ISO de dues lletres, ES per DNI/NIE i editable en documents estrangers. Cap sol·licitud de fotografia ni autenticació física.
2. Els JS corresponents `mostrarInscripcions.min.js`, `mostrarInscripcionsAfiliats.min.js`, `mostrarInscripcioPack.min.js` preserven `dni` i envien `tipus_document` i `pais_emissor_document`; el token UC107 CURS/USOC els inclou en el fingerprint i el hash PACK els inclou expressament.
3. `web/inc/Uc087StudentDocument.php` valida tipologia, longitud, dígit de control DNI/NIE, país emissor i caràcters. Per passaports/altres comprova format **sense pretendre autenticar la persona**. Manté el país emissor separat del domicili i de les dades fiscals del receptor.
4. Els tres handlers fan la validació abans de reserva/INSERT i persisteixen tipus i país juntament amb `DNI` **dins la transacció d'inscripció**, no en una segona escriptura eventual. PACK revalida la identitat del mateix `requestId` amb el nou hash.
5. `web/pagina_confirmar_facturacio_automatic.php` consulta el tipus i el país de l'alumne dins de l'abast autoritzat i torna a validar-los quan són presents; per als històrics, ambdós NULL són admesos. La confirmació fiscal del receptor és independent i manté el nonce, lligams i bloqueig `IDOtro` vigents.
6. `web/inc/Uc107EnrollmentMutex.php` permet 30 caràcters de document com la columna prevista, sense canviar els límits de curs/mes ni collation ASCII. `web/tests/uc107_enrollment_mutex_offline_test.php` i `web/tests/uc087_student_document_no_db.php` inclouen noves negatives i positives, **encara no executades nativament**.

## DDL, compatibilitat i dependències

- `web/database/migrations/2026_10_24_uc087_student_document_type.sql`: ALTER de `inscripcions.DNI` a VARCHAR(30), dues columnes noves nullable i lectura postflight. **NO EXECUTAT** a cap entorn. Històrics no recodificats, índex `dni` conservat.
- **ORDRE OBLIGATORI:** còpia i inspecció esquema per entorn → migració WEB prèvia → comprovació de columnes → desplegament WEB/PAY del mateix entorn → validació de CURS/USOC/PACK/PAY amb DB, navegadors i les proves ajornades #1150. No confondre candidat amb funcionament a prod.
- **PENDENT FUNCIONAL:** `UC107` encara utilitza el número documental (sense tipus ni país) per deduplicar i bloquejar; dos documents coincidents de països diferents poden topar en la mateixa clau acadèmica. Aquest risc no queda resolt pel simple canvi de longitud ni per guardar dues columnes. Cal revisió coordinada amb l'owner UC-107 abans de GO global per documents transfronterers; no obrir un segon writer competidor.
- PACK i GRUP tenen altres lectures/confirmacions propietàries sota #1006/#856; les seves rutes de retorn/pagament no queden certificades per aquesta modificació de matrícula. TALLER/REGAL/TASTET són circuits diferenciats i no s'han declarat complets.
- Requisits de verificació de justificants de descompte o titulació s'apliquen només a les seves UC específiques. No hi ha control d'autenticitat general.
- La frontera fiscal SIF només admet `IDOtro` quan hi hagi autorització i gate explícit; no activar-lo per superar una prova acadèmica.

## Evidència i estat

**Preparat / revisat estàticament:** les tres pantalles, els tres payloads JS i els tres INSERT amb els camps nous; coincidència entre el nombre de placeholders i les cadenes de tipus de `bind_param`; JS parsejable en V8, controls de seguretat existents preservats. La revisió prèvia sobre el tall de branca `f287852ace469a07211ca72732127c96a4767a01` va donar **36/36 comprovacions estàtiques PASS** abans de l'ajust posterior del mutex/maxlength; no s'han executat noves proves PHP/MySQL/HTTP i cal revalidar el SHA final.

**NO EXECUTAT / AJORNAT:** PHP CLI, Node CLI, SQL, navegador DEV, MySQL8, duplicats concurrents, facturació, Redsys, AEAT, PDF i desplegament. No hi ha GO funcional o fiscal. No s'ha fet FTP, importació de dades, DDL, merge ni canvi de flags.

**Decisió canònica:** [DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01](../../../00-control/01-governanca/DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01.md). **Índex:** [UC-087](README.md).
## Evidència estàtica addicional sobre SHA 24/10/2026

**31/31 controls PASS (V8 inspecció de fonts; no PHP, SQL ni HTTP).** Revisió transversal dels blobs exactes de GitHub a la branca `6f9c89052fdfe7c0a61617c6c8d468db610975df`, incloent sintaxi dels tres JS, paritat placeholders/bind de tres INSERT, identificació explícita, límits de matrícula/PAY i compatibilitat amb històrics. [Evidència versionada](../../05-proves-i-evidencies/UC-087/2026-10-24-student-document-enrollment-static.json). Aquest recompte substitueix com a tall més recent el **36/36 PASS** parcial documentat més amunt, que era d'un SHA anterior. Cap prova nativa s'ha reactivat.

**Bloquejos de release diferenciats:** (a) aplicar i validar migració WEB; (b) no declarar resoltes les col·lisions UC107 de mateix número/document amb tipus/país diferent; (c) validar amb proves natives/end-to-end; (d) no habilitar `IDOtro` sense política fiscal. No hi ha GO ni desplegament.

## Reconciliació de col·lisions UC-107 i preselecció fiscal (24/10/2026)

**Límit identificat i endurit a la mateixa PR #1307:** `UC107` encara utilitza la clau `DNI/CURS/ANY/MES` i el mateix `GET_LOCK` tant en writers nous com antics. **No hem canviat silenciosament aquest domini**, perquè `Uc107EnrollmentReceipt`, els journals i el criteri de duplicat antic han de continuar coherents. La nova `Uc107MysqliEnrollmentMutexStore` rep opcionalment el document acadèmic classificat a CURS/USOC/PACK; si és present, fa una lectura `FOR UPDATE` al mateix esquema/sessió sobre `TIPUS_DOCUMENT` i `PAIS_EMISSOR_DOCUMENT` sota el lock acadèmic i distingeix:

- **Mateix número, tipus i país:** continua essent duplicat UC107, llevat de replay comprovat per la capability original; no crea una matrícula o rebut nou.
- **Mateix número amb tipus/país diferents o incomplets:** **bloqueig explícit `UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION`**, mai un cobrament, baixa, reetiquetatge històric o verificació física per Secretaria.
- **Fila històrica amb els dos camps NULL:** preval el duplicat històric; no s'infereix el tipus/document a partir de `DNI`. No inventar una identitat internacional diferent.
- **Cap inscripció prèvia:** la inserció continua per les mateixes polítiques UC107 i els controls comercials vigents, sense un segon writer.

El guard CURS/USOC s'aplica després de verificar un eventual replay autoritzat i abans de preparar un nou IDPAG o INSERT; PACK passa el document classificat a l'`Uc107EnrollmentBatchScope` abans de crear rebuts del lot. **Això evita una confusió d'identitats, però no permet registrar simultàniament dues persones de tipus/país diferents amb el mateix número documental al mateix curs/edició.** Per habilitar aquest supòsit caldria una migració i un redisseny conjunt dels rebuts/locks d'UC107, no una excepció insegura en aquesta PR. No és cap tasca de revisió d'autenticitat.

**PAY/CURS:** quan la matrícula declara passaport o document estranger, la proposta inicial editable de factura ara conserva el tipus AEAT coherent `03`/`04`/`06` i el país emissor, en lloc de suggerir implícitament `NIF` per domicili `ES`. DNI i NIE proposen `NIF`. La proposta **no és confirmació fiscal**: el comprador pot indicar un altre receptor, cal CSRF/nonce i revalidació SIF; amb `IDOtro` OFF no s'emet la factura automàtica d'un receptor estranger no habilitat.

**Evidència focalitzada:** test estàtic `web/tests/uc087_student_collision_contract_static.cjs` executat en V8 aïllat amb fonts exactes GitHub: **23/23 PASS** (contractes textuals/ordre de guards i preselecció fiscal), incloent no-duplicació de lògica de bloqueig; `web/tests/uc087_student_collision_no_db.php` preparat amb positius i negatius però **NO EXECUTAT nativament**. [Evidència 24/10](../../05-proves-i-evidencies/UC-087/2026-10-24-student-document-collision-static.json). La revisió de matrícula anterior 31/31 també era estàtica sobre un SHA anterior i es conserva com a fotografia històrica.

**Pendents de GO:** validació PHP/MySQL amb locks i replay reals, consulta de l'esquema WEB d'aquest entorn, concurrència CURS/USOC/PACK, comprovació del paquet PAY-DEV i eventual decisió de suport a idèntic número acadèmic per a dues identitats de tipus/país diferents. No activar IDOtro ni desplegar codi sense migració prèvia i autorització.


## Preflight de migració i resposta de col·lisió (24/10/2026)

**Correcció publicada en aquesta branca, posterior al tall de 23/23:** el missatge de col·lisió acadèmica `UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION` ja és específic en els tres productors CURS, USOC i PACK (HTTP 409, sense exposar el número ni exigir còpia documental). Una coincidència de tipus/país incorrectes demana revisar les dades; Secretaria només pot tractar una incidència administrativa excepcional, no verificar rutinàriament autenticitat física.

**Bloqueig de desplegament parcial:** `web/inc/Uc087EnrollmentSchemaGuard.php` consulta **només lectura** `information_schema.COLUMNS` amb `TABLE_SCHEMA=DATABASE()` sobre el mateix `mysqli` que utilitzarà el writer. Exigeix `inscripcions.DNI VARCHAR(30)` (o més), `TIPUS_DOCUMENT VARCHAR(24)` (o més) nullable, `PAIS_EMISSOR_DOCUMENT CHAR(2)` o `VARCHAR(2)` (o més) nullable. **Els tres productors invoquen el guard immediatament després d'obrir la BD, abans de les operacions UC-107, els locks, qualsevol reserva `IDPAG`, SMTP o `INSERT`.** Si la migració encara no existeix, la matrícula falla amb `UC087_WEB_SCHEMA_MIGRATION_REQUIRED` i no pot continuar cap alta parcial. El helper no executa DDL i les noves columnes continuen necessitant aplicació manual prèvia autoritzada.

**Cobertura:** [nou test estátic](../../web/tests/uc087_student_collision_contract_static.cjs) executat amb V8 aïllat i còpies textuals exactes de GitHub: **34/34 PASS** (col·lisió, error al comprador, PAY, esquema i ordre de guard en tres canals). El runner PHP `web/tests/uc087_student_schema_guard_no_db.php` conté el contracte de metadades correcte i negatius de columna absent/truncada, però continua **NO EXECUTAT** nativament. És una comprovació dels guardes i de l'ordre del codi, **no un test MySQL ni una garantia de desplegament**. [Evidència del tall](../../documentacio/05-proves-i-evidencies/UC-087/2026-10-24-student-document-schema-preflight-static.json).

**Limitació funcional clarament oberta:** el suport simultani de dos alumnes amb el mateix text de número, però tipus o països emissors diferents, continua **NO IMPLEMENTAT** en la identitat UC-107. És una decisió de producte i evolució de claus/rebuts, no un defecte que calgui corregir canviant un `WHERE` aïlladament. [Issue #1314](https://github.com/orgmeriemprismacat-del/verifactu/issues/1314) centralitza la decisió i la traçabilitat, sense crear un nou writer duplicat.

### Ordre de publicació quan s'autoritzi

1. Contrastar esquema `web_dev`/`web_pre` i històrics amb `information_schema`, còpia de seguretat i DDL compatible; revisar dependències externes per `DNI VARCHAR(30)`.
2. Aplicar la migració WEB concreta (no al SIF), per entorn, **abans** del nou backend i paquets de front-end. No etiquetar aquest pas com a fet fins a verificar columnes i migració aplicada.
3. Desplegar en conjunt les tres pantalles+JS, els tres handlers, les dues classes de validació/guards UC087, UC107 store/mutex i la lectura PAY/CURS. Evitar combinacions PHP nou/esquema vell o scripts JS vells/backend nou.
4. Executar les suites PHP natives de `Uc087StudentDocument`, col·lisió i metadades, les d'UC107, llistat de navegadors i comprovacions de duplicats/replay en la mateixa connexió/lock; no iniciar cobrament bancari real.
5. Contrastar CURS, USOC i PACK amb el SIF/checkout i els casos de receptor diferent, a DEV/PRE amb flags fiscals de producció OFF. El `IDOtro` del receptor fiscal roman bloquejat fins a aprovació explícita.
6. Només després, avaluar disponibilitat operativa segons les proves i les UCs pròpies de PACK/GRUP. Cap pas de publicació/deploy no ha estat executat en aquesta auditoria.

**Estat:** implementació **EN BRANCA**, preflight i proves de fonts **revisats estàticament**, verificació PHP/MySQL/navegador/hosting **PENDENT**, migració **NO EXECUTADA**, `main` **INALTERAT** per aquesta PR.



## Validació del navegador diferenciada DNI/NIE i paritat de normalització (24–25/10/2026)

**Defecte del JS llegat identificat i corregit en aquesta PR:** els tres scripts de matrícula continuaven utilitzant `validarNif()` amb un control mixt que no distingia el tipus escollit i podia rebutjar NIE `Z` correctes. Les tres pantalles ja ofereixen DNI/NIF, NIE, passaport, document estranger i altre acreditatiu. Per coherència, `validarNifNieAlumne(numero, tipus)` té branques separades per DNI (vuit xifres i lletra) i NIE (prefix X/Y/Z, set xifres i lletra), amb normalització prèvia d'espais, punts i guions; el browser rebutja valors creuats amb el tipus incorrecte. `validarPass()` també requereix format ASCII 3–30 i codi emissor de dues lletres al navegador, sense pretendre autenticar el document.

**Alineament del document estranger**: `web/inc/Uc087StudentDocument.php` retorna el número ASCII en majúscules, com fa `web/Text.php::arreglarParaulaBD('text_maj')` abans de persistir l'identificador i crear els locks UC107. És normalització de valor, no certificació d'identitat. Afegit cas positiu explícit `ab-1234 → AB-1234` al test PHP preparat.

**Evidència focalitzada nova:** `web/tests/uc087_student_document_browser_pure.cjs` conté 12 casos DNI/NIE i 8 casos passaport per cadascun dels tres scripts. **60/60 PASS en V8 aïllat** executant les funcions JS extretes dels tres blobs exactes de GitHub, sense navegador real ni PHP/MySQL. [Evidència JSON](../../05-proves-i-evidencies/UC-087/2026-10-25-student-document-browser-validation-v8.json). Els 34/34 anteriors del contracte transversal romanen vigents com a inspeccions de fonts, no com a proves natives.

**Estat sense canvis:** encara no s'han executat `php -l`, runners PHP natius, proves HTTP, MySQL, migracions, DEV/PRE o Redsys (ajornades expressament). Les decisions de #1314 sobre col·lisions acadèmiques de documents de mateix número però tipus o país diferent continuen pendents; el comportament segur és fallar tancat sense verificació física. `IDOtro` fiscal roman OFF i no s'ha fet merge ni desplegament.


## Continuació 25/10/2026 · estat posterior de #1307

Les fotografies anteriors de captura limitada a CURS/USOC/PACK i els pendents d’implementació de TALLER/GRUP queden **SUPERADES PER** [UC087/30](30-continuacio-captura-i-contractes-2026-10-25.md) quant al codi de la branca. El dossier vigent fixa els vuit commits de codi, els fitxers/blobs, les evidències i els límits: USUARI/UC106, decisió #1314 i fronts fiscals propietaris. No hi ha noves decisions d’identitat ni autenticitat física. Migració/flags/main/hosting sense modificar; proves natives i d’entorn continuen ajornades.
