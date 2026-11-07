# Diagnòstic IDPAG de lectura per a Comvive

Continuació del front de dades de #1605 després del verify satisfactori.
Reutilitza els planificadors canònics d'estructura singleton i highwater,
les tres fonts SQL pinades i els lectors de catàleg existents. La revisió 2
incorpora la correcció comuna dels planificadors per reconèixer el nom
equivalent de CHECK observat al hosting, amb el mateix contracte ID=1.
El nou adaptador no executa cap apply ni main dels migradors.

## Ús al hosting

1. Puja `comprova-idpag.php` a la carpeta privada `dades-dev`, al costat de
   `config-private.php`, `run.py` i `continua-dades.php`. Permisos 600.
2. Conserva la configuració existent; pot quedar en action=verify,
   allow_writes=false i factures_writers_quiesced=false. El diagnòstic
   força internament el mode de lectura i només transmet la ruta WEB.
3. Executa **comprova-idpag.php** una sola vegada des del selector PHP CLI
   de Comvive, amb el mateix PHP i la mateixa carpeta que el suplement.
4. Retorna **diagnosi-idpag.json** quan deixi de mostrar STARTED/RUNNING.
   Inclou l'estat, comptadors, plans i metadades necessaris; no cal un
   segon fitxer per al resultat ordinari. Conserva els logs privats.

No canvia el paquet congelat, els plans o els journals anteriors. El fitxer
és autosuficient: porta un ZIP intern de vuit fonts pinades sense dades,
que extreu temporalment fora del DocumentRoot i elimina en acabar.
Depèn del paquet dades-dev existent per a configuració, PyMySQL i integritat.

## Què comprova

- Connexió exclusiva a web_dev amb l'UUID esperat de config-private.php.
- Taula idpag_sequence, columnes, índex, CHECK singleton i triggers visibles.
- Comptador actual i màxim IDPAG d'inscripcions i respGrups.
- Errors de tipus, negatius i límit de capacitat dels identificadors.
- Repetició de la lectura dels plans dins la mateixa transacció.

La connexió és READ ONLY i els planificadors reben un adaptador que només
permet SELECT, sense múltiples sentències ni SELECT amb efectes explícits.
Comparteix el lock de fitxer del suplement i pren breument el lock canònic
de l'assignador IDPAG sense esperar. Allibera lock, transacció i connexió
també davant d'errors. No atura processos ni acredita quiescència dels
writers legacy; no activa assignadors ni reserva identificadors.

## Interpretació

DIAGNOSIS_COMPLETE indica que la lectura ha acabat, no que no hi hagi feina.
Cal revisar diagnosis_state i els plans:

| diagnosis_state | Significat |
| --- | --- |
| HIGHWATER_VERIFIED | El comptador compleix el contracte revisat i no queda per sota del màxim observat |
| HIGHWATER_RECONCILIATION_PENDING | Cal revisar el pla existent per elevar/inicialitzar el comptador, sense reservar cap ID |
| STRUCTURE_REVIEW_REQUIRED o REVIEW_REQUIRED | Falta estructura/check o hi ha altres diferències que s'han de revisar |
| status=BLOCKED | No s'ha pogut completar una lectura fiable; conservar el diagnòstic |

No valida encara les agrupacions funcionals dels IDPAG de PACK/GRUP ni la
migració global. Un resultat correcte no autoritza una aplicació futura:
la reconciliació utilitza el runner canònic i els seus controls.

## Coordinació i fonts

Aquest lliurament només tracta IDPAG WEB. No connecta a INTRA/GESTIO/SIF,
no modifica permisos, superadmin, credencials o menús del front
«Panell de permisos rugged», ni estructura del front
«Executar migracions database». La càrrega de dades anterior no es repeteix.

Decisions: EXEC-MIGRACIO-IDPAG-PREREQUISIT-DADES-2026-10-29-07,
EXEC-MIGRACIO-PLANS-ESTRUCTURALS-VINCULATS-SERVIDOR-2026-11-01-34 i
EXEC-MIGRACIO-COORDINACIO-C51-DADES-2026-11-06-03.
Fonts canòniques llegides de #1605 a
185cc9960b463ba25a3f02cd496289a3554c9276, també pinades individualment.
Els lectors additive_schema_runner i nonfiscal_batch_runner reutilitzen
les versions verificades del paquet original; el builder valida tots
vuit SHA abans de generar el PHP. No s'afirma integració a main.

## Proves i construcció

`python build.py ARREL_FONTS_REVISADES comprova-idpag.php`

`python -m unittest -v test_idpag_readonly`

15 proves sintètiques amb els planificadors canònics reals: comptador
correcte, endarrerit i buit; taula absent; CHECK absent; valors negatius;
servidor equivocat; canvi de pla; rollback/release davant d'error; bloqueig
d'escriptures; integritat del bundle. Passen localment. No són una prova
MySQL real ni una execució PHP local. La responsable ha validat la revisió 2
al hosting amb el rebut descrit al final. El wrapper deriva del diagnòstic
CLI ja utilitzat.

Regressions canòniques: 4 proves pures passen; 13 proves MySQL omeses per
absència del socket de laboratori. Prova addicional de l'adaptador complet
amb el paquet real pinat i BD sintètica: passa, només obre WEB encara que
la configuració indiqui apply-admin/allow_writes=true, i elimina les fonts
temporals en acabar. No s'ha obert cap connexió real des de l'executor.

## Revisió 2: nom equivalent del CHECK existent

El diagnòstic 1 del hosting (06/11/2026 21:06:01 Europe/Madrid) detecta
chk_idpag_seq_singleton, amb ENFORCED=YES i expressió (`ID` = 1).
El bloqueig prové del nom: el comprovador només admetia
chk_idpag_sequence_singleton. La correcció comuna reconeix aquests dos
noms exactes i exigeix una única restricció activa amb la mateixa expressió.
Refusa noms desconeguts, restriccions addicionals, desactivades o expressions
diferents. No canvia ni rebateja la taula, el CHECK o les fonts SQL.

Els row_count=0 i sequence_current=null del primer diagnòstic NO proven
que el comptador estigui buit: els planificadors no el llegien quan
rebutjaven l'estructura. La revisió 2 ha de llegir-lo de nou al destí.
El màxim observat era 184555 a inscripcions i 184553 a respGrups;
aquests valors són evidència de la primera lectura, no un valor fix per aplicar.

## Resultat real de la revisió 2

El rebut diagnosi-idpag(1).json, finalitzat el 06/11/2026 a les 21:21:02
Europe/Madrid, confirma HIGHWATER_VERIFIED, exit_code=0 i cap review_code.
Estructura ALREADY_PRESENT, action=NONE i una fila; highwater ALREADY_AHEAD.
Comptador actual i objectiu: 2000000. Màxim observat d'inscripcions: 184555;
de respGrups: 184553. No cal inicialitzar, elevar ni abaixar el comptador.
No hi ha escriptures ni reserves d'ID. La lectura nova supera la incertesa
sobre el comptador del diagnòstic 1 i acredita l'execució PHP al hosting.

SHA-256 del rebut: 7b46dcc4b1d49531c2944340eb3fadbe65e053008b72ee0d89387d7e6bc8104f.
La validació és de l'estat observat: no acredita agrupacions PACK/GRUP,
activació de l'assignador ni tancament global. Evidència i límits ampliats
al document de coordinació EXEC-MIGRACIO-COORDINACIO-C51-DADES-2026-11-06-03.
