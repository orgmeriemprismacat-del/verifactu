# UC-107 · Reintent privat, journal durable i escriptors compartits

**IMPLEMENTACIÓ CANDIDATA / VALIDACIÓ FUNCIONAL FINAL AJORNADA / NO-GO.**
Continuació de l'encàrrec «continuem fins a acabar d'implementar el cas d'ús».
No autoritza merge, desplegament, FTP, execució de migracions o flags.

**SUPERADA PARCIALMENT PER aquest lot** la manca de recuperació, la consulta
pública i les dependències merament documentades dels dossiers 06/07.
Els nous deltes es publiquen als fronts existents; no són integració a main.
Main de revalidació: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
Es conserva el canvi UC106 del correu de professor novell integrat després
del baseline anterior: la sol·licitud no implica plaça reservada.

## Inventari de punts d'alta realment llegits

Inspecció de **319 PHP WEB** d'arrel, AJAX, inc i scripts, i **91 PHP INTRANET**
d'arrel i AJAX alumnes/facturació/sif, sense errors de lectura. És aquest abast
de fonts canòniques, no una certificació de portals, imports externs o codi
original. La coincidència a CourseRegistrationPriceGuard era un comentari.

| Writer WEB amb INSERT real | Estat del treball UC107 |
| --- | --- |
| ajax/enviarInscripcio.php | Mutex + journal + comprovant de reintent a #990 |
| ajax/enviarInscripcioAfiliat.php | Mateix contracte a #990, preservant ENTITY_FINANCING |
| ajax/enviarInscripcioTaller.php | Mateix contracte a #990, edició obtinguda al servidor |
| ajax/enviarInscripcioPack.php | Locks de components dins la PR propietària #954 |
| DescompteGrup.php | Locks de participants dins #954, preservant el journal/replay GRUP i gp2 |
| ajax/enviarInscripcioBescanvia.php | Dependència REGAL expressament aparcada, #837; sense implementar ni activar aquí |
| DescompteAmic.php | Dependència expressament aparcada, #948/#961; sense implementar ni activar aquí |

No hi ha INSERT INTO inscripcions als 91 PHP INTRANET inspeccionats. No s'ha
inventat un nou writer d'importació/secretaria per convertir un disseny futur
en funcionalitat declarada existent. Qualsevol alta futura ha d'adoptar la
mateixa frontera acadèmica abans d'IDPAG/SMTP, amb el seu propi contracte de replay.

## Reconciliació concurrent UC106, sense dos journals competidors

Abans de publicar s'ha detectat el commit concurrent
`e71f09b574ba5ba11803bb2d1c9baf7eed9e3707` a #990. **Es conserva íntegrament
Uc106EnrollmentAttemptJournal**, la seva migració
2026_10_16_course_enrollment_attempt_journal.sql, el CLI read-only, el test i
l'evidència històrica. Es preserven tots els requireMailConfirmed(), noteIdpag(),
la confirmació en connexió independent i la traça REVIEW_REQUIRED postcommit,
així com els dos textos sense promesa de plaça.

El nou Uc107EnrollmentReceipt no substitueix aquella traça: és el rebut privat
vinculat al nonce/payload que el journal UC106 no tenia. El journal UC106 desa
l'intent operatiu i errors, sense bearer; la taula de rebuts desa la prova
idempotent i el token retornable al seu posseïdor. Es correlacionen per clau
acadèmica i IDPAG, amb una sola matrícula. Un replay provat no crea una altra
traça STARTED ni torna a enviar SMTP. Els lots continuen usant el seu journal
preexistent, sense traces individuals incompletes per cada membre.

Cal preparar **les dues migracions**, sense executar-les aquí. El manifest
inclou també el helper Uc106 del front concurrent. Els 39 PASS anteriors
continuen sent històrics; no es presenten com execució sobre aquest nou scope.

## Contracte tècnic que aplica la decisió funcional aprovada

Es manté DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01: DNI/CURS/ANY/MES i INSC CURS
0/1; impagament no és baixa ni expiració. No es fusiona per correu, IDPAG o
DS_ORDER, ni es modifiquen factures, cobraments o AEAT.

Per als tres writers individuals, el navegador genera una **capacitat aleatòria
de 256 bits** i la conserva a sessionStorage per al payload exacte. Només guarda
el nonce i una clau SHA-256 salada, sense dades del formulari. El nonce viatja
en POST, mai en URL. No hi ha fallback a Math.random o a GET. Un navegador sense
WebCrypto/sessionStorage falla abans d'enviar l'alta.

`Uc107EnrollmentReceipt` guarda SHA-256 del nonce, hash del payload i canal,
clau acadèmica opaca, estat, IDPAG, ID_INSC i comprovant opac. No guarda DNI,
correu o payload complet. Són metadades vinculables protegides, no dades anònimes. El comprovant és sensible i requereix permisos i
backups de WEB privats; no s'exporta en diagnòstics públics.

1. Mateix mutex/connexió/schema WEB des d'abans de l'assignació IDPAG.
2. Inspecció d'un possible replay abans de tornar a validar tarifes actuals.
   El nonce **i** el payload/canal/clau han de coincidir. El DNI declarat no
   dóna accés a un comprovant. IDPAG amb zero o diverses files no es recupera.
3. Sense intent previ, els guards comercials es mantenen. Només quan passen,
   es comprova la matrícula activa i que no hi hagi un intent incert de la clau.
   Es persisteix STARTED en autocommit, abans d'assignar cap número.
4. L'IDPAG reservada es guarda com ID_RESERVED abans de qualsevol SMTP o BEGIN
   de negoci. Una fallada posterior no elimina aquest checkpoint.
5. Matrícula, snapshots i comprovant COMMITTED es guarden en **la mateixa
   transacció InnoDB**. La comprovació de propietat precedeix el COMMIT.
6. El replay d'un resultat confirmat retorna **el mateix token**, amb HMAC i ID
   comprovats, sense nou INSERT, IDPAG, SMTP o emissió fiscal. El token anterior
   no es reemplaça silenciosament per un de nou si no supera la integritat.
7. Un intent incert sense matrícula no es repeteix ni expira automàticament.
   Si la matrícula es va confirmar però es va perdre el rebut, el checkpoint
   permet reconciliar la fila exacta i guardar-ne el comprovant sota el lock.

La capacitat prova possessió de l'intent original; **no és verificació de la
identitat civil** del sol·licitant. Per a una alta antiga sense capacitat o
des d'un altre navegador, es manté el conflicte neutre i la via de secretaria.
Si l'edició TALLER ja no es pot resoldre al catàleg vigent, també falla tancat;
no es reconstrueix una edició diferent per fer funcionar el replay.

## Recuperació operativa d'un intent incert sense matrícula

Migració **preparada, NO executada**:
`web/database/migrations/2026_10_16_uc107_enrollment_receipt.sql`.
És additiva: crea el journal InnoDB, sense USE, importacions o alteració de
dades legacy/fiscals. Si la taula manca o les taules no són InnoDB, es refusa
l'alta abans d'IDPAG/SMTP. Cal comparar-la amb l'esquema físic i aplicar-la
només dins del procediment posterior autoritzat; IF NOT EXISTS no valida
una taula preexistent incompatible.

`web/scripts/reconcile-uc107-receipt.php` és CLI, sense ruta HTTP, i exigeix
WEB-DEV/web_dev o WEB-PRE/web_pre. Per defecte cal indicar explícitament
`--read-only --request-hash=...`. No retorna identitats ni tokens.

L'acció separada `--commit-abort --request-hash=... --actor=... --reason=...`
és per a una persona operadora que **ja ha comprovat la incidència i els correus**.
Pren el mateix lock acadèmic, exigeix que no hi hagi cap fila d'inscripció amb
l'IDPAG, que no sigui COMMITTED i que no tingui comprovant. Guarda actor/motiu
i RECONCILED_ABORTED, sense eliminar l'historial, reciclar IDPAG, retornar diners
o editar una matrícula. És una escriptura manual explícita, mai invocada
des del catch d'alta. **No s'ha executat cap de les dues modalitats.**

Després d'aquest tancament explícit, una capacitat nova pot iniciar una alta;
l'antiga queda retirada. Per iniciar-la cal una sessió de formulari nova
sense el token antic (p. ex. tancar la pestanya i obrir una sessió nova).
Producció no està autoritzada per aquest CLI candidat. No inferir que un
intent sense matrícula sigui també prova d'absència de correus o diners.

## Privadesa i consumidors

`ajax/inscripcioDuplicada.php` queda retirat amb **410**, resposta neutra,
no-store i sense consultar BD. Ja no és una consulta anònima de pertinença
d'un DNI. Els tres clients vigents no el criden; deduplicació i replay són
decisions del POST del writer. USOC/TALLER passen de GET a POST amb el guard
same-origin AJAX existent. El bundle principal s'edita **només a #957**;
els dos altres bundles i el mòdul comú, a #990. Es canvien les versions de
caché de les tres pàgines. No es restaura enviarInscripcio_prova_usoc.php.

Els clients antics/aparcats que encara cridin el precheck reben 410 i no poden
utilitzar-lo com autorització d'alta. Això no connecta ni certifica el writer
directe de BES CANVIA aparcat; #837 ha d'adoptar la frontera quan es reprengui.

## Lots PACK/GRUP i propietat dels canvis

`Uc107EnrollmentBatchScope` calcula els mateixos locks dels writers simples,
els ordena, rebutja components/persones repetides i desfà totes les reserves
si falla una adquisició o una consulta. Els errors d'unlock no oculten la
causa principal. No hi ha un lock diferent per producte que permeti col·lisions
entre compra individual, PACK i GRUP d'una mateixa matrícula.

**#954** conserva la seva propietat d'enviarInscripcioPack.php i DescompteGrup.php:
els locks s'apliquen abans d'IDPAG/SMTP i fins al COMMIT. Es preserven REQUEST_ID,
fingerprints, el journal GRUP existent, replay i IDPAG compartida legítima.
No s'ha publicat una versió competidora d'aquests fitxers a #990. Els lots creen també rebuts durables per component/participant abans
 d'IDPAG/SMTP, amb checkpoints de la IDPAG compartida i confirmació dins de
 la mateixa transacció de lot. No generen handoffs alternatius per component:
 el replay conserva el token i el journal originals de PACK/GRUP. Un error
 pre-INSERT queda bloquejat fins a reconciliació explícita; una nova clau de
 petició no evita el pendent acadèmic.

**#967** és el front on s'amplia el manifest amb els helpers/mòduls UC107 i el journal UC106,
preservant també els preview helpers afegits concurrentment. #976 manté el seu
delta GRUP: la reconciliació final ha de conservar la unió de les llistes.
Ni el SQL preparat ni el CLI operador s'afegeixen al paquet públic de runtime.
**#983** conserva README, decisió i registre; s'hi enllaça aquesta candidata.
No hi ha cap merge de PR ni activació implícita per haver actualitzat un front.

## Proves, límits i criteri de tancament

Executades només comprovacions de sintaxi PHP/JS, parseig JSON i invariants
estàtiques d'ordre journal/IDPAG/COMMIT/ack i POST. Els recomptes finals i SHA
publicats consten a la PR. Es preparen regressions del journal (nonce/payload,
replay exacte, IDPAG ambigu, intent incert i tancament explícit), del batch
(ordre, persones diferents i duplicats) i del precheck retirat.

**NO EXECUTAT, FINAL DEL DESENVOLUPAMENT:** aquests runners, MySQL/DDL real,
dues sessions, navegador, SMTP, Redsys, AEAT i E2E. S'amplien FIN-01/03/08/09/
12/14/16/17; no es substitueix l'ajornament acordat per un PASS inventat.

Persistència acadèmica i journal individual: codi candidat. Recuperació:
capacitat original o intervenció operadora explícita; cap fusió automàtica
d'expedients històrics. Configuració/schema/host/cache dependents i permisos:
pendents de validació física. TALLER conserva un deute separat de tarifa
autoritativa; el preu declarat no queda certificat per la deduplicació.

**Tancament global UC107 encara NO acreditat:** falten integrar coordinadament
els fronts, validar els escriptors aparcats si tornen a l'abast, i fer el paquet
de proves finals. El codi de deduplicació no acredita factura, cobrament,
notificació única o desplegament de tot el recorregut.


### Increment final dels rebuts de lot

PACK/GRUP creen un rebut per clau acadèmica després de comprovar totes les
claus i abans d'IDPAG/SMTP. La reserva compartida queda anotada a tots els
rebuts; cada ID_INSC es confirma en la transacció de lot. Si falta un rebut,
no s'acknowledge el lot. No s'emeten handoffs alternatius per component.
La recuperació confirmada utilitza el REQUEST_ID/hash o la sessió/journal
originals del producte; un intent sense matrícula però amb efectes incerts
no es repeteix canviant la clau. L'eina privada de reconciliació només pot
retirar rebuts pendents després de comprovar absència d'inscripcions de tota
la IDPAG. El test de model de lot queda preparat, NO EXECUTAT.

Les dependències de renderització de formularis/edicions també es revisen
pel contracte mysqli: InscripcioCurs, InscripcioCursAfiliat, InscripcioTaller,
InscripcioPack i les classes d'edició afectades. Només s'adapta num_rows()
a la propietat nativa, sense canviar criteris acadèmics ni copiar origen.
