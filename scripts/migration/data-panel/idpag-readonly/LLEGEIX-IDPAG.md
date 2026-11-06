# Diagnòstic IDPAG de lectura per a Comvive

Continuació del front de dades de #1605 després del verify satisfactori.
Reutilitza sense canvis els planificadors canònics d'estructura singleton
i highwater, les tres fonts SQL pinades i els lectors de catàleg existents.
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
01ee377afb9ffc4450ac7f66779cd9d9eca1c186, també pinades individualment.
Els lectors additive_schema_runner i nonfiscal_batch_runner reutilitzen
les versions verificades del paquet original; el builder valida tots
vuit SHA abans de generar el PHP. No s'afirma integració a main.

## Proves i construcció

`python build.py ARREL_FONTS_REVISADES comprova-idpag.php`

`python -m unittest -v test_idpag_readonly`

11 proves sintètiques amb els planificadors canònics reals: comptador
correcte, endarrerit i buit; taula absent; CHECK absent; valors negatius;
servidor equivocat; canvi de pla; rollback/release davant d'error; bloqueig
d'escriptures; integritat del bundle. Passen localment. No són una prova
MySQL real ni una execució PHP del nou fitxer: aquesta validació resta
pendent del hosting. El wrapper deriva del diagnòstic CLI ja utilitzat.

Regressions canòniques: 4 proves pures passen; 13 proves MySQL omeses per
absència del socket de laboratori. Prova addicional de l'adaptador complet
amb el paquet real pinat i BD sintètica: passa, només obre WEB encara que
la configuració indiqui apply-admin/allow_writes=true, i elimina les fonts
temporals en acabar. No s'ha obert cap connexió real des de l'executor.
