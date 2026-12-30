# PrisMa · Migració incremental de gestio a DEV · v3

**Estat a 30/12/2026. Codi de preparació i aplicació, pendent de prova integrada amb el MySQL i el runtime PHP del hosting. Cap migració executada.** Aquesta entrega és independent del repositori desplegat. No instal·la res en obrir-la. La configuració de mostra no autoritza escriptures. La v3 substitueix els aplicadors anteriors.

## Què conté

- Un planificador Python 3.11+ sense dependències externes. Llegeix bolcats phpMyAdmin com a dades. No executa el SQL ni es connecta al servidor.
- Un aplicador PHP CLI privat per al panell de l'allotjament, sense arguments ni SSH. Usa PDO MySQL i el codi SIF instal·lat. Cada operació té un destí únic. Pot llegir els altres dos per comprovar les dependències.
- Un registre transaccional per base, controls de lectura, conciliació de rebuts, proves i exemples. No s'inclouen bolcats, UUID de producció, dades personals, secrets ni permisos.
- Tres SQL registre_*.sql amb DDL explícit que només s'instal·larien en una futura prova autoritzada. La resta de SQL del paquet són de consulta. No hi ha cap instrucció de càrrega automàtica.

## Abast i regles

El mapa de 81 taules assigna 63 rutes ordinàries a web_dev i 12 a gestio_dev. estat es dirigeix a gestio_dev. Es mantenen separats els pagaments de tutors de cobraments i els rebuts dels alumnes. No es mouen contrasenyes d'intranet ni paràmetres d'entorn. xerrades, model_calendaris i calendari_moduls es conserven al tall privat sense inventar un destí. facts_rels no es copia com a fact_rels. Una font amb columnes no reconegudes requereix adaptar el mapa abans de continuar.

El motor compara quatre valors per camp. Pren l'origen antic, el destí antic, l'origen actual i el destí actual. Aplica altes absents i proposa canvis quan els antics coincidien i DEV no ha canviat. Preserva les transformacions anteriors. Si l'origen ha eliminat la fila, el destí l'ha suprimida o hi ha conflicte, no s'esborra ni es restaura automàticament. Les files exclusives de DEV romanen intactes. L'import es compara en cèntims. Les columnes modernes del destí es preserven. No s'actualitzen factures existents. Les inscripcions i altes de factures requereixen evidència i les dades d'identitat protegides no es reescriuen.

Les propostes s'ordenen per mestres, catàleg, inscripcions, factures administratives, preus, històric SIF, ponts i fets econòmics. Una matrícula compartida s'agrupa per IDPAG amb les altres modificacions del lot. Es comproven edició, alumne, família, IDPAG i límit del comptador web. No s'afegeixen membres nous a una família preexistent amb identificador coincident sense conciliació. Els imports dels packs i grups es validen amb tots els membres. Els preus, promocions, descomptes i afiliació USOC només es materialitzen si existeix el desglossament acreditat. No es dedueix finançament d'entitat d'un codi de descompte.

UC-011 utilitza HistoricalInvoicePayloadBuilder, el preflight, repositoris i auditories del projecte. IncrementalHistoricalImport.php és una adaptació privada del servei per participar dins la transacció que també registra el rebut i els vincles de rectificació. La versió original s'acara per SHA-256 normalitzat. Els registres són HISTORICAL / NO_VERIFACTU / MIGRACIO, sense emissió nova. E_FACT i emesa_abans_cobrament són independents. El codi no altera numeradors ni assigna àlies automàticament. Les sèries A/F1 i R/R1–R5 amb prova són les suportades per aquesta entrada. Els àlies D existents es conserven. Els casos SL 2015, documents amb número irregular, altres sèries, cobertura discordant i noves excepcions fiscals es deixen per revisar. Un PDF o XML només es referencia quan el fitxer ja existeix a la custòdia privada i coincideix el hash. No es fabriquen documents. Els ponts nous queden PENDING.

Els events econòmics utilitzen els serveis de pagaments i els repositoris de fons SIF. Es verifica que una referència de rebut no estigui ocupada. Es permeten diverses factures amb un únic receptor i diferents matrícules. Els pagaments fraccionats s'apliquen per rebut independent sense ultrapassar el total. Diversos receptors, liquidacions sense justificació, coincidències amb operacions existents, les quatre divergències C51 i conflictes de titular exigeixen revisió. No es reprodueix automàticament el lot comptable antic de 1.991 rebuts. Les baixes es conserven com a dades i creen candidats locals, sense iniciar processos operatius, correus ni Moodle. Els canvis documentals no creen moviments. Reemborsaments i saldos requereixen rectificativa i procedència exacta. La v3 no concilia bancs ni ordena devolucions al TPV.

## Preparació posterior, només quan es vulgui generar un pla

1. Obtenir talls coherents i protegits. gestio històrica inclou MyISAM. Cal un tall estable del proveïdor o una finestra sense escriptures. No barrejar bolcats d'origen nous amb destins antics dins del mateix tall. Executar 00_estructura.sql individualment a cada base quan pertoqui i comparar claus, motors, triggers, columnes, valors per defecte i comptes exactes amb cada exportació. El lector comprova les taules i els camps de les files, però no pot saber si un bolcat vàlid omet registres del servidor.
2. En un PC privat crear dues carpetes, anterior i actual, amb gestio.sql, gestio_dev.sql, web_dev.sql i cobertura.csv a cadascuna. Els SQL han de ser exports phpMyAdmin UTF-8 d'estructura i dades, amb noms de columna, una tupla per línia, sense rutines ni capçaleres modificades. Els CSV es generen amb 03_SIF_cobertura.sql, separador coma, capçalera i cometes dobles. També s'admet com a primer argument la base actual.db d'una preparació prèvia amb l'origen i els dos destins corresponents al tall anterior. No usar la base anterior.db de la v2, que no incloïa l'origen. Verificar que la base de referència sigui un tall ja conciliat.
3. Dins la carpeta del paquet, amb Python 3.11 o més recent, la instrucció local és la següent.

        python preparar.py anterior actual decisions.json treball

4. La carpeta treball ha de ser nova. actual.db i anterior.db contenen dades sensibles. revisio.db conté mat, responsables, grups, families, documents, ponts, conciliacio, candidats_c51, baixes i negatius. Són relacions de treball i no acrediten un fet econòmic. Una família pot tenir diverses matrícules i factures. No sumar directament les files de candidats_c51.
5. Revisar proposta/revisar.jsonl, index.csv i resum.json. Un resum amb incidències no equival a tancament. Completar les decisions verificades segons DECISIONS.md. Es pot regenerar la proposta sense rellegir els SQL, sempre en un directori nou i amb el mateix tall.

        python motor/pla.py treball/actual.db treball/anterior.db decisions.json proposta2

6. No pujar les SQLite al hosting. Custodiar plan.jsonl i justificants com a informació privada. Mai dins del webroot, GitHub ni un directori compartit públic. Les dades reals no es pseudonimitzen. La carpeta de proves només conté dades inventades.

## Futur assaig en clon aïllat de DEV

El primer assaig requereix còpies restaurables, finestres d'escriptura exclusives, sortida de xarxa cap a serveis externs bloquejada i processos de correu, crons i workers en repòs. GET_LOCK només coordina migradors. No hi ha transacció distribuïda. El procés no modifica flags. Si el runtime no és development, AEAT o QR estan habilitats, la versió SIF no coincideix o la identitat de servidor és diferent, el panell s'atura. No corregir un bloqueig activant un flag, saltant triggers ni canviant el registre de migracions de SIF.

- Instal·lar en aquell clon cadascun dels tres DDL per separat, amb el compte d'administració corresponent. No hi ha DROP. Els registres guarden el rebut dins de la mateixa transacció que les dades. Les consultes prèvies de metadades necessiten visibilitat dels triggers. No hi ha cap grant al paquet.
- Col·locar panell fora de public a PAY. Requereix el PHP CLI del projecte, PDO MySQL, mbstring i accés als tres esquemes DEV, encara que siguin servidors diferents. Fer una còpia privada de local.example.php com a local.php. Definir els dos DSN privats amb TLS verificat si són remots, rutes absolutes, UUID dels servidors, SHA-256 del fitxer plan.jsonl indicat al camp sha256 de resum.json, carpeta de proves documentals i biblioteca SIF real. PAY usa ConnectionFactory::make. El compte WEB i el de GESTIÓ només necessiten els permisos de dades de les seves respectives rutes. Limitar els permisos també a la base fiscal.
- El panell selecciona PHP sense arguments. comprova.php comprova el rang start, limit, amb inici en 1 i fins a 500 línies. El mode de comprovació no invoca escriptors ni executa cap DML de negoci. Necessita les taules del registre ja creades. La comprovació valida prerequisits, no simula els efectes d'altres files. Per tant, començar amb una línia i no barrejar operacions dependents dins un rang de comprovació. Les factures, els ponts i els pagaments s'han de validar després de confirmar els seus predecessors.
- Una aplicació posterior requereix el rebut check correcte per al mateix pla, servidors i rang, de menys d'una hora, i la confirmació privada apply_digest amb el format SHA256_DEL_PLA:INICI:LIMIT. És una autorització de lot, no és un flag del SIF. El valor lliurat és null. Únicament aplica.php pot confirmar dades. No programar-lo com a cron. La primera incidència atura el rang. Els informes queden al directori privat del panell.
- Cada línia és una unitat atòmica a una base. Les anteriors poden haver quedat confirmades. Davant un tall comprovar el registre i tornar a comprovar el mateix rang abans de reprendre. Una operació confirmada es rellegeix i es rebutja una divergència. Una correcció posterior requereix un pla nou. Cap eliminació massiva per recuperar. Si cal, restaurar una còpia conjunta coherent de les tres bases i els rebuts.
- Verificar 01_WEB, 02_GESTIO_DEV, 04_SIF_postflight, 05_control_sif i 06_control_web abans i després. 02 i 04 inclouen les tres excepcions d'ID ja identificades. Comparar també els informes de cadena fiscal, seqüències, cues i notificacions. El control automàtic contrasta les files de cadena i seqüència i els recomptes de registres i cues. Exportar el segon SELECT de 07_justificants.sql a cada base, amb capçaleres CSV.

        python motor/post.py proposta2/plan.jsonl gestio.csv web.csv sif.csv resultat.csv

El registre acredita el commit del lot, no substitueix el contrast amb els documents i els controls materials. Repetir l'inventari amb un tall fresc per veure què queda pendent.

## Límits de verificació

Proves locals amb dades sintètiques i PHP 8.3 WebAssembly. S'han verificat la lectura, la planificació reproduïble, casos de conflicte, imports, els validadors PHP indicats i controls de previsualització amb un doble PDO. No s'ha executat l'aplicador, ni tan sols contra DEV. No hi ha prova d'integració MySQL 8, permisos o compatibilitat de tots els serveis de la instal·lació actual. La comprovació de SHA del servei UC-011 exigeix revisar l'adaptació si canvia main. El codi no implementa cap conversió especulativa per a taules sense propietari, fets econòmics sense prova ni circuits especialitzats que rebutgin els serveis del projecte.

## Revisió del 30/12 · Aïllament i durada

[Pla de continuïtat i capacitat](../../../../documentacio/07-operacio-i-desplegaments/MIGRACIO-INCREMENTAL-2026-12-31.md). Les dades de proves es mantenen exclusivament a DEV. El migrador no aplica a producció. El resultat de l'assaig tampoc autoritza un canvi productiu.

preparar.py afegeix periode/resum.csv, claus.jsonl, estructura.csv i cobertura.csv. L'informe dona les altes, modificacions per camp i baixes per PK de les 75 rutes ordinàries i inventaria la resta. Detecta també les PK coincidents noves. Una fila exclusiva de DEV no és necessàriament una prova. Una pèrdua o canvi d'UUID d'una cobertura preexistent atura el pla. Els membres econòmics han de coincidir amb l'origen verificat. Els intents WEB, rebuts TPV i titularitats especials existents aturen l'operació afectada.

El panell valida el hash en una sola lectura per rang, conserva en memòria les línies seleccionades i inclou elapsed_ms al rebut i el temps en mil·lisegons de cada operació. Per pressupostar un escenari local, usar python motor/temps.py proposta/index.csv mesures.json. El JSON requereix backup, exports, preparacio, validacio, canvi i retorn en minuts, marge_pct i mostres. Les claus de mostres són ROWS/nom_taula o el tipus de l'índex, com ara CHARGE. Cada mostra conté lot (nombre d'operacions homogènies), comprova_s, aplica_s i espera_s en segons per lot. Usar mesures completes del clon amb les pauses reals. L'eina arrodoneix el darrer lot a l'alça, rebutja mostres absents i indica els minuts lliures sobre 1.439. No pressuposta les incidències sense resoldre. Incloure-les en la preparació. No extrapolar un índex DEV a PROD.

Proves complementàries amb python tests/seguretat.py. El test de pipeline comprova també el contrast de període i la pèrdua de cobertura. Els directoris de feina i justificants s'han de crear fora del repositori.

## Lots per FTP

El [panell privat de lots](../lots/README.md) pot executar i mesurar el pla verificat des del navegador o cron sense arguments. Es mantenen les entrades CLI i la preparació local del pla.
