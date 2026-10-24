# UC-107 · Reauditoria i connexió dels writers ordinari i USOC

> **SUPERADA PARCIALMENT PER [08 · replay privat i escriptors compartits](08-replay-privat-i-escriptors-compartits-2026-10-16.md)** pel que fa al journal, recuperació, precheck, clients i aplicació als fronts propietaris. Històric preservat; no és estat de main.

> **SUPERADA PARCIALMENT PER [07](07-extensio-taller-i-dependencies-2026-10-16.md)**:
> la candidata #990 amplia el wiring a TALLER i conserva els valors originals
> en la consulta SQL. Els límits de recuperació, PACK i entorn continuen oberts.

**PARCIAL / NO-GO. Implementació candidata; no integrada ni desplegada.**
Tall nou de lectura: `main@b33d94f703ebfa86b2d2e3a61f114433cc859b9c`.
No s'ha assumit que els informes previs fossin una verificació del runtime.

## Fonts, decisions i branques

Llegits AGENTS.md, README arrel, documentacio/README.md, web/README.md,
registre-decisions.md, PROTOCOL-DECISIONS-2026-10-11.md, ENVIRONMENTS.md,
la decisió DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01, el dossier inicial,
la fitxa/UML històrics i el paquet de proves finals diferides.

La regla aprovada continua sent **DNI + CURS + ANY + MES amb INSC CURS 0/1**.
Una matrícula impagada també bloqueja l'alta repetida. No es deduplica per
correu, IDPAG o DS_ORDER. DEC-UC106 manté la matrícula sense caducitat
automàtica; UC-115 continua pausada. No hi ha cap decisió nova de negoci
o fiscalitat en aquest canvi.

Al tall, #900, #937, #938 i #933 ja consten integrades segons les consultes
de GitHub i els dossiers d'integració. En particular, el codi UC-107 és a main:

| Font de main | Git blob revisat |
| --- | --- |
| web/ajax/enviarInscripcio.php | 8a96f6801d6d110f7fa5eb6f85b8ab3627a69f02 |
| web/ajax/enviarInscripcioAfiliat.php | d4b508776dfbe16a10c4147c517e784ae3904f0d |
| web/ajax/inscripcioDuplicada.php | 725c964bdab3102179c8660df1e91916c9c32583 |
| web/inc/Uc107EnrollmentMutex.php | 0a13c092ab5836cfaddd0ce74ee8d8ec830b00bf |
| web/inc/Uc107MysqliEnrollmentMutexStore.php | c260a3b7acc7bc878400f6258bec2a031a833a0b |
| web/inc/Uc107DuplicateCandidateClassifier.php | e9dc34da68a8193abaefc25e22df689e59ec88fd |

Les mencions històriques «només en branca #937» queden **SUPERADES PER**
la integració documentada de #937 i aquesta relectura. La rectificació del
README, de la decisió i del registre ja té propietari: **#983**, head revisat
`ff615a679c861adfe6b31faed6fca614b32dede1`, encara oberta/draft.
No es crea una segona correcció dels seus tres documents.

La manca de wiring als dos writers descrita als dossiers 00–05 queda
**SUPERADA PARCIALMENT PER aquesta candidata**, només si s'integra aquest
codi; no es presenta com a resolta a main.

## Recorregut real i delta executable

1. `InscripcioCurs.php` i `mostrarInscripcions.min.js` fan la consulta orientativa
   `ajax/inscripcioDuplicada.php` i després un POST separat a
   `ajax/enviarInscripcio.php`. El precheck retorna buit/DUPLICATE i no exposa ID.
   Continua acceptant GET; el document declarat no autentica el titular.
2. El writer ordinari normalitza dades i consulta curs, edició, tarifes i
   elegibilitat al servidor. Es preserven els guards DEV, saldo i promocions.
3. **En aquesta candidata**, abans de `reserveIdPag()` i de qualsevol SMTP,
   `Uc107EnrollmentWriteScope::begin()` utilitza l'adaptador mysqli amb
   **la mateixa connexió WEB del writer**. Reutilitza normalize/lockName del
   mutex integrat: hash opac amb schema real, DNI/curs/any/mes; GET_LOCK,
   comprovació de propietat i lectura actual `FOR UPDATE` del predicat 0/1.
4. Una coincidència o lock no disponible interromp abans d'IDPAG/INSERT/correu.
   La resposta és un 409 genèric amb indicació de consultar secretaria; no
   revela identificadors ni retorna l'enllaç de pagament d'una altra matrícula.
5. Sense coincidència, el lock abasta la reserva IDPAG i els correus previs
   heretats. El writer ordinari ara inicia una transacció també sense promoció;
   si hi ha promoció, conserva claim + INSERT + snapshot en la mateixa transacció.
   Comprova propietat abans de l'INSERT i abans del COMMIT.
6. `enviarInscripcioAfiliat.php`, consumit pel circuit d'inscripció USOC,
   conserva el transport GET heretat i la tarifa privada congelada:
   ENTITY_FINANCING, ENTITAT=USOC, import alumne i snapshot contractual.
   Adopta **el mateix lock acadèmic**, abans d'IDPAG, fins al COMMIT de
   matrícula + freeze. No es confon amb AFFILIATE_DISCOUNT del writer ordinari.
7. Després de COMMIT, `confirmPersisted()` exigeix ID positiu, propietat i
   schema intactes, i allibera el lock abans de reconèixer èxit. Un error
   d'unlock no es considera èxit. El token de resposta s'emet al final de
   l'endpoint; ja no es barreja un token inicial amb un error posterior.
8. En Throwable: rollback de transacció encara activa, intent d'unlock amb
   conservació de causa principal + causa d'unlock i tancament de connexió.
   Es registren classes i codis tècnics controlats, sense missatges SQL, DNI
   o tokens al client. Un resultat incert exigeix conciliació, no reintent cec.

**Correccions addicionals necessàries al recorregut:** els dos writers
invocaven `mysqli_stmt::num_rows()` com a mètode, tot i que la connexió
retorna mysqli_stmt natiu. Es canvien les lectures a la propietat `num_rows`.
La branca d'històric de curs tancava dos cops el darrer statement; ara cada
branca el tanca una vegada. S'afegeix no-store a les respostes dels writers.
Són defectes constatats estàticament, no fallades reproduïdes contra MySQL.

## Persistència, documents, notificacions i límits

- Persistència acadèmica: WEB.inscripcions; promoció i snapshot WEB quan
  pertoqui; USOC conserva UsocFinancingTariff::freeze dins del seu COMMIT.
- La reserva IDPAG és una operació durable separada: un error posterior pot
  consumir un número sense matrícula. No es recicla ni es converteix en plaça.
- El detector no emet F1, CHARGE, QR/PDF, registre AEAT o outbox fiscal.
  No modifica fact_rels ni intenta reparar factures/pagaments històrics.
- La continuació amb PAY/SIF i la seva idempotència per intenció/emissió/
  pagament és una frontera diferent. Un guard acadèmic no prova el settlement.
- Els correus i auxiliars postcommit continuen sent síncrons heretats.
  Aquest canvi **no aporta un journal/outbox durable de l'intent d'alta**:
  una fallada SMTP abans de persistir pot deixar un correu ja enviat i cap
  matrícula. Tampoc reenvia automàticament correus perduts després del COMMIT.
  Recuperació autenticada del resultat/URL i reconciliació durable segueixen pendents.
- El 409 no desencadena cap reintent automàtic al servidor. El JS principal
  tracta el transport fallit mitjançant errorFunction; falta una experiència
  de recuperació específica i autenticada. No s'ha modificat el JS compartit.
- Dos writers que adopten el lock s'exclouen entre si. PACK/GRUP, TALLER,
  BES CANVIA, altes d'INTRANET/importacions i canvis de curs **no queden
  protegits universalment** per haver connectat aquests dos endpoints.

## Comparació amb codi-drive i original

| Fitxer/família | Classificació | Contrast i acció |
| --- | --- | --- |
| inscripcioDuplicada.php | Ja consolidat i adaptat | Main elimina ID públic i valida/errors; no restaurar el precheck antic. Drive b023109f45ee7306273371e72f4312716e768fbd; original 1fc459fbbf84cafddfe81165a1bd26c3f5256dc2. |
| enviarInscripcio.php | Adaptat; wiring en candidata | Drive 8bbb14c764ca4e576ef5da61812e7a3775a5c970; original 2c730d9193ff36b698d341e329a8f77273e3f089. Es parteix de main; es preserven preus autoritatius, snapshots i guards nous. |
| enviarInscripcioAfiliat.php | Adaptat; wiring en candidata | Drive 73ea0d64f81a03718d6f49a9b5b7feeac8361fc4; original 8e01366e0273b30bb4fef06aa79023970711562a. Es preserva la tarifa privada integrada; no copiar la versió antiga. |
| Mutex, adaptador i classificador UC107 | Ja consolidats a main | Components nous; no hi ha una promoció legacy equivalent pendent. Es consumeixen sense alterar el seu run() ni el predicat SQL. |
| Uc107EnrollmentWriteScope.php | Adaptació nova del canal procedural | Cicle explícit begin/assert/confirm/release sobre el contracte de mutex existent. Sense destructor amb errors ocults ni substitució del servei fiscal. |
| JS principal i variants USOC | Consolidació parcial; permisos/recuperació pendents | Consumidors llegits a main. No substituïts per versions d'origen. Transport GET heretat i recuperació encara no resolts. |
| PACK/TALLER/BES CANVIA i intranet/importació | Pendent de determinar/adoptar per canal | Existència d'INSERT o transacció pròpia no acredita el mateix lock acadèmic. No es promouen en bloc. |
| Fitxa/UML històrics UC107 | Substituïts parcialment com a vista vigent | Es conserven; el predicat pendent antic està superat per DEC-UC107. No es promocionen com a certificat runtime. |

`original/` i `codi-drive/` només s'han llegit; cap canvi en aquests arbres.

## Coordinació i dependències sense implementacions competidores

Diffs oberts revisats: #983, #967, #963, #957, #950, #969, #987,
#885, #874, #915 i #837. Cap d'aquests diffs modifica els dos writers
en aquest tall. No es torna a desenvolupar el claim/preu, el JS promocional,
el transport SMTP SIF, secretaria o el bescanvi aparcat.

| Front | Head revisat | Dependència concreta |
| --- | --- | --- |
| #983 | ff615a679c861adfe6b31faed6fca614b32dede1 | Propietària de rectificar README/decisió/registre; incorporar el vincle a aquest lot quan es reconciliï. |
| #967 | d5070ab738d94c7520d22360aa591204bd31fde7 | Propietària de CourseRegistrationPromotionGuard i del manifest pay-domain-deployment.json; preservar claim sota lock de promoció després del lock UC107. |
| #963 | ca179c0d8b96e835677a244196a9e8fadee17728 | Preu/fallback AP i JS principal; conservar les seves millores en la integració. |
| #957 | b9b1e4a2700423392d7fc581858e26282668e3f7 | Preview privat i JS principal; la titularitat del precheck UC107 i la recuperació no s'han de donar per cobertes pel preview promocional. |
| #987 | b37654e74e39c82241c2c7223191110744a70ab9 | Secretaria/SMTP USOC, independent del mutex d'alta. |
| #837 | 38702e7f6657b93ccf4a1f5ab1c8a218c9794f5f | REGAL aparcat; no s'activa ni s'altera el writer de bescanvi. |

**Bloqueig de paquet detectat i no duplicat:** al manifest de main falten
`inc/Uc107EnrollmentMutex.php`, `inc/Uc107MysqliEnrollmentMutexStore.php` i
`inc/Uc107EnrollmentWriteScope.php` a les llistes de fitxers WEB. Els nous
require_once dels writers necessiten tots tres. #967 ja modifica aquest
manifest: el propietari l'ha d'ampliar i comprovar el paquet generat. Aquí
no es publica una correcció competidora del manifest. No desplegar aquests
writers sols: faltaria la seva cadena de dependències. No és una necessitat
de copiar-los al DocumentRoot PAY; el writer d'alta continua a WEB.

## Verificació i treball final pendent

**PASS executat:** PHP CLI 8.3.6, `php -n -l` dels dos writers, el scope i
el nou test (4/4). És comprovació de sintaxi, no execució funcional.
**PASS estàtic:** lectura dels punts d'entrada, ordre lock→IDPAG→persistència,
cleanup sense retorn intermedi i revisió del delta sobre els blobs de main.
**FAIL estàtic al baseline:** num_rows() i doble clausura descrits abans;
corregits en candidata, sense atribuir un PASS runtime a la correcció.

**NO EXECUTAT expressament:** el nou `web/tests/uc107_writer_scope_offline_test.php`,
les regressions anteriors UC107, MySQL, concurrència, HTTP/navegador, SMTP,
Redsys, AEAT i E2E. Es respecta el
[paquet ajornat al final del desenvolupament](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md).
El test nou queda preparat per a FIN-01/02/08/09/16: intercalació sintètica
de dos escriptors, schema diferent, duplicat després de persistència,
pèrdua de lock, doble causa d'error, confirmació invàlida i ordre dels
callsites reals. No substitueix MySQL amb dues sessions.

Abans de les proves finals: revisar el schema i el default `INSC CURS=0`,
InnoDB, permisos GET_LOCK/IS_USED_LOCK/SELECT FOR UPDATE, connexió WEB
efectiva, collation/identitats ASCII admeses pel mutex integrat, possibles
triggers, l'ordre dels locks entre tots els escriptors i les dependències
del paquet. No s'ha llegit cap BD física ni aplicat migracions.

**Pendents de codi:** altres writers, recuperació autenticada i journal de
resultat incert/SMTP, privadesa de consulta, empaquetat coordinat i
reconciliació documental de #983. **Decisió de clau/estats:** ja acordada.
Les dades històriques duplicades exigeixen diagnòstic i expedient; no
fusionar ni eliminar inscripcions, factures o ingressos automàticament.

Cap merge, deploy, FTP, DDL, importació o flag. La UC no queda acabada.
