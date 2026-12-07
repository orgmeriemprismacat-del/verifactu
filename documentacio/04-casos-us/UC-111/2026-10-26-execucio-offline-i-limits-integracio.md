# UC-111 #1109 — execució PHP i límit d'integració (26/10/2026)

**SUPERADA PARCIALMENT la necessitat d'un directori independent per persona:**
la responsable aprova DNI/NIE complet com a identificador entre matrícules.
[Decisió aplicada, proveïdor i proves posteriors](2026-10-26-identitat-dni-nie-i-ack-cas.md).
El pendent de preu/fiscalitat continua; els resultats de sota pertanyen al tall
anterior i es conserven com a evidència històrica.

Branca propietària `fix/uc111-jasom-enrollment-atomicity-20261017`, HEAD inicial
`d2f1dd8ba6d75a6961255e080894b5c864805c7a`, sobre
`main@cf062bcf0260d551f0c0f2d6dfd4471adfbc718c` (0 commits darrere).
Dependència #1018 contrastada a `81dfe148ca6dd8d9f1e0a207184c3ac1a47a1560`,
OPEN/DRAFT, no integrada. No es modifiquen `original/` ni `codi-drive/`.

## Correcció del runner i del testimoni acadèmic

Execució inicial real amb PHP 8.4.27 CLI, imatge local `verifactu-php:8.4`
(`8edcd39082e7`), `--network none`, checkout muntat només lectura:
31 `php -n -l` correctes; 15/16 runners WEB UC111 acaben amb codi 0.
`uc111_jasom_enrollment_facts_fake_mysqli.php` surt amb codi 2 i «Requires php -n».
No era un PASS: PHP registra la classe fictícia `mysqli` incondicional abans
del `class_exists()` inicial. Es declara condicionalment, com als altres runners.

El testimoni v2 inclou també `inscripcions.INSC CURS`. L'inspector admet els
estats acadèmics 0 i 1, però un canvi entre aquests dos valors durant PAY ha de
canviar el testimoni. Es normalitza int/string i es rebutgen altres estats.
El digest només es compara dins d'un dispatch; no es desa ni es transmet a PAY,
de manera que el canvi de versió no altera snapshots persistits. Continua sense
acreditar identitat personal ni preu fiscal. La prova cobreix lectura SQL real
amb doble mysqli, canvi d'estat, paritat numèrica i estats corruptes.

Reexecució del lot: els dos lints modificats PASS; runner de fets acadèmics
**84 PASS / 0 FAIL**, coordinador integrat **57 PASS / 0 FAIL** i coordinador
aïllat **79 PASS / 0 FAIL**, tots amb `php -n`. El coordinador d'aquesta prova
encara era el del HEAD inicial; la reexecució final cobrirà també els guards nous.

Regles comercials intactes: `DEC-USOC-JASOM-SALDOS-2026-10-15-01` i DN-111-DEC-01…19.
Cap concessió, cap verificació manual nova de Secretaria. #1173 és una dependència
de procedència tècnica, no una petició d'aprovació comercial.

La matriu de proves final i les fonts/contractes absents es completen en aquest
mateix dossier amb els resultats executats. No confondre els dobles amb MySQL,
HTTP/TLS, hosting o E2E. No merge, desplegament, DDL/migracions, activació de
flags d'entorn, SMTP, Redsys o operacions fiscals reals.

## Sessions MySQL, claim i recuperació

Correcció del guard: `@@autocommit=1` i els comptadors d'instrumentació actuals
no acrediten l'absència d'una transacció iniciada quan la instrumentació estava
desactivada. Ara s'observen fil/event, es fa `SELECT 1 FROM
web_sif_integration_outbox LIMIT 1` i es torna a observar Performance Schema.
Cal el mateix `THREAD_ID`, `EVENT_ID` nou, `STATE=COMMITTED`, `AUTOCOMMIT=YES` i
instrument/consumidors actius a les dues observacions. Un event antic o absent,
`ACTIVE`, permisos insuficients, taula absent o canvi de fil fallen tancats.
No s'executa COMMIT, ROLLBACK, SET, DDL o canvi d'instrumentació.
L'outbox existent ha de ser InnoDB, condició comprovada també per l'inspector
d'origen abans de claim/PAY; no es crea ni modifica esquema.

El coordinador comprova la sessió també després del primer `resolve()` i abans
del claim: el proveïdor no pot deixar un claim no confirmat que torni a PENDING
en tancar-se la connexió. La disposició a REVIEW_REQUIRED exigeix sessió neta;
si no es pot acreditar, queda el claim PROCESSING ja confirmat i no reintentable.
No es confirma una escriptura de review pendent dins d'una transacció aliena.
La consulta de recuperació exigeix sessió neta abans del primer SELECT i després
de PAY, evitant dues lectures iguals d'una instantània antiga de REPEATABLE READ.
Continua retornant només classificació, sense ACK ni reenviament.

**Executat després d'aquests canvis:** 31 lints PASS i 16/16 runners WEB amb codi
0. Resultats de les suites afectades: guard **113**, coordinador integrat **63**,
coordinador aïllat **81**, recovery origin **73**, recovery preview **64**
comprovacions PASS / 0 FAIL. Dobles de mysqli/transport; **MySQL real no executat**.
El comportament d'`EVENT_ID`/transacció de lectura i permisos de Performance Schema
ha de qualificar-se al MySQL 8 del hosting abans d'activar. Un resultat offline
no acredita aquesta compatibilitat. No s'ha iniciat MySQL ni executat DDL local.

## Composició executable amb #1018, sense duplicar el client

Els dobles existents del runner integrat s'han extret a
`web/tests/support/Uc111JasomDispatchFixtures.php`, compartit amb el nou runner
`uc111_jasom_stage_hmac_composition_offline.php`. Aquest carrega el client de la
**branca separada** #1018, exigeix el blob Git
`db91b5a17196239670b53f40d73ed09f0285af14` abans d'incloure'l i executa el
coordinador, inspector, CAS i HMAC reals. Només mysqli, continuïtat/sessió,
autoritat i cURL són simulats; no hi ha cap proveïdor productiu de persona/preu
implícit en les fixtures. El client no s'afegeix a `web/inc/` de #1109.

Resultat executat: **38 PASS / 0 FAIL**. Comprova el payload exacte validat,
HMAC sobre el body final, actor/rol, origen DEV, TLS i no redirects; timeout,
503, JSON/UUID/reused invàlids, deriva d'autoritat/testimoni post-PAY i ACK
fallit deixen review sense un segon POST. El lookup real de recuperació
continua sent una classificació manual, no ACK/reenvia.

La CI específica cobreix ara tots els runners WEB i els dos gates SIF purs,
amb checkout separat i només lectura del client #1018 fixat al SHA anterior.
El workflow és preparat; el seu estat a GitHub s'ha de consultar separadament.
No es declara CI PASS per l'execució local.

## #1173: fonts existents i contracte exactament absent

Les regles comercials ja estan aprovades. No cal un nou acord sobre unicitat,
moment de concessió, consum parcial o venciment. S'han contrastat aquests serveis
i registres a main, a més del dossier de fonts anterior:

| Font existent | Què permet reutilitzar | Per què no completa la factory actual |
| --- | --- | --- |
| `inscripcions`, `recent_titulat`, rebut UC107; originals `2c730d9193ff36b698d341e329a8f77273e3f089` i `codi-drive` `8bbb14c764ca4e576ef5da61812e7a3775a5c970` | Origen acadèmic, opció novell, net/IDPAG i continuïtat | Ni autenticitat de document ni persona única global ni classificació fiscal congelada |
| `DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02` | Moodle.username → USUARI, automàtic, sense tràmit de Secretaria | USUARI prové dels dígits del document: no és un identificador fiscal ni separa totes les col·lisions |
| `external_identity_link` / `identity_conflict_case`, migració `2026_09_16_000006_add_cross_system_control_tables.sql`, blob `59ed46f7ea4a015acc21e6e077a47096afb9c9f3` | Esquema preexistent amb SUBJECT_KEY, STATUS, VERIFIED_AT/BY, vigència i SNAPSHOT_HASH | Cerca al codi executable: cap productor/lector d'aquests vincles; només prova de definició SQL. No hi ha contracte JASOM per SYSTEM_CODE/EXTERNAL_ID/IDENTITY_TYPE ni càlcul/verificació del hash i resolució de conflictes. La presència o contingut real al hosting NO s'ha consultat |
| `StudentProfileReadRepository` i `web.personal` | Perfil per matrícula i personal intern respectivament | No són el registre global de titulars JASOM |
| `CoursePaymentCommercialStager::participantPartyKey()`, blob `199970d1217543f5f30ff684262428f27803157c` | Participant comercial existent amb `legacy-dni-sha256` | El servei calcula el hash del DNI declarat; no acredita subjecte verificat ni equivalència de documents/persona entre matrícules. El snapshot ordinari és per cobrament/fracció, no tot el contracte JASOM |
| `commercial_operation_party`, `discount_validation` | Participants i decisions vinculats a operació | El primer staging és qui els crea: no poden justificar circularment la seva pròpia autoritat inicial |
| `course_enrollment_pricing_snapshot` + `LegacyCourseSnapshotRepository`, blob lector `8a6d9a5284e6e793e1cd31f94cbfd6e380dd3da3` | Base/descompte/net de promocions UNIQUE/MEETING | No cobreix tot JASOM, ni conté confirmació/classificació fiscal completa |
| `LegacyPrismaStudentPriceSnapshotResolver`, blob `3c2cd55b51ec10d9c0f28a24c8900071e4d6b561` | Contrasta tarifa històrica AP i oferta de denegació UC019 | No és preu genèric JASOM: consultes de tarifes/AP i tractament EXEMPT del seu circuit no autoritzen fabricar un snapshot JASOM immutable |
| `LegacyUsocPriceSnapshotResolver`, blob `5306b4d56fa372f0eba49f08fb8bb9098099238a` | Imports de conveni USOC amb termes autoritzats | Exigeix ENTITY_FINANCING/TIPUS_DESC=4; no traslladar un conveni a JASOM genèric |
| `CourseBillingConfirmation`, blob `b36e5a8e67f991aa7dec92895748f9e53cb7ce21` i `RedsysCoursePaymentIntentService`, blob `8868c79343555f97232e7d550dd13c547676c132` | Consentiment fiscal PAY i persistència posterior a `redsys_payment_intent.SNAPSHOT_JSON` | La sessió/nonce només existeix al checkout posterior; el receptor/pagador pot ser diferent del participant i la fracció no és el contracte total. Un worker mysqli WEB no té un contracte de lectura autoritzat de l'evidència SIF |

Per tant, no es pot retornar honestament el contracte actual de
`Uc111JasomApprovedSourceFactory::create($webDb)` només connectant aquests serveis.
**No s'ha creat una factory fictícia ni un nou directori.** Falten exactament:

1. Un contracte verificable que relacioni la matrícula concreta amb un
   `SUBJECT_KEY` estable de persona, el namespace de les referències externes,
   l'origen i significat del `SNAPSHOT_HASH`, vigència/revocació i conflictes.
   L'esquema `external_identity_link` és candidat existent; no cal inventar-lo,
   però tampoc atribuir-li files acreditades o un productor que no està implementat.
2. La referència persistent del **contracte complet JASOM** (brut/descompte/net,
   regla versionada, tractament fiscal autoritzat i prova d'origen), vinculada a
   ID_INSC/IDPAG, immutable o revalidable pel worker abans/durant/després de PAY.
   Falta especialment aquesta evidència en el moment del primer staging.
3. Si s'utilitza la confirmació fiscal existent, el contracte de fase i lectura
   WEB→PAY que en permeti l'enriquiment posterior. No es pot exigir consentiment
   de checkout abans de permetre la decisió novell que precedeix el pagament
   (DN-111-DEC-03/04/07). L'adaptació mínima candidata és mantenir l'intent
   acadèmic i la decisió abans de pagar, i enriquir fiscalment al checkout
   confirmat; cal harmonitzar el contracte receptor #1018, no inferir una factura
   o traslladar l'aprovació de Secretaria al checkout. És proposta tècnica pendent,
   no una nova regla comercial ni una implementació activada.

## Límit funcional i dependències

La CLI continua fallant abans de MySQL mentre manquen factory/client en les
rutes canòniques; les proves negatives de la CLI ho executen realment.
#1018 continua separat/DRAFT. #915 (decisió/journal de Secretaria), #965/#1044
(custòdia) i #1046 (grant) segueixen fora d'aquest canvi: no es dupliquen.
No hi ha grant pel simple ACK i cap timeout autoritza un nou POST.

Per tancar funcionalment resten l'acreditació/integració anterior, compatibilitat
MySQL 8/Performance Schema i permisos, dues sessions reals/CAS/ACK interromput,
HTTP/TLS/HMAC d'entorn i E2E amb Secretaria, cobrament íntegre conciliat i grant.
Les relectures offline detecten deriva en els punts comprovats; no certifiquen
absència de qualsevol cursa entre l'última lectura i el CAS sense qualificació
real del model de mutació/immutabilitat. No hi ha cap operació fiscal executada.

**DOCUMENTAT:** sí. **IMPLEMENTAT:** correccions i composició de proves a #1109.
**PROVAT:** només els runners explicitats i lints. **VERIFICAT HOSTING/E2E:** no.
**DESPLEGAT:** no. UC-111 continua parcial pel límit de contracte identificat.

## Evidència final reproduïble i commits

[Sortida de proves i manifest dels 33 blobs PHP](../../05-proves-i-evidencies/UC-111/2026-10-26-php-offline.txt).
Reexecució completa final amb Debian PHP **8.4.24**, dins de contenidor sense
xarxa i amb fonts només lectura: **33 lints i 17 runners WEB PASS**, incloent
els processos fills de la CLI. SIF pur executat amb PHP **8.4.27** del contenidor.

| Runner WEB (`web/tests/`) | Comprovacions PASS, 0 FAIL |
| --- | ---: |
| `uc111_jasom_atomic_link_fake_mysqli_offline.php` | 71 |
| `uc111_jasom_atomic_link_offline.php` | 46 |
| `uc111_jasom_dispatch_integrated_fake_mysqli.php` | 63 |
| `uc111_jasom_enrollment_facts_fake_mysqli.php` | 84 |
| `uc111_jasom_recovery_origin_fake_mysqli.php` | 73 |
| `uc111_jasom_recovery_preview_fake_mysqli.php` | 64 |
| `uc111_jasom_stage_batch_fake_mysqli.php` | 62 |
| `uc111_jasom_stage_cli_offline.php` | 20 |
| `uc111_jasom_stage_dispatcher_offline.php` | 81 |
| `uc111_jasom_stage_hmac_composition_offline.php` | 38 |
| `uc111_jasom_stage_outbox_delivery_fake_mysqli.php` | 132 compartides + 91 pròpies |
| `uc111_jasom_stage_outbox_fake_mysqli.php` | 132 |
| `uc111_jasom_stage_outbox_wiring.php` | 22 (contracte estàtic) |
| `uc111_jasom_stage_recovery_assessment_offline.php` | 36 |
| `uc111_jasom_stage_session_guard_fake_mysqli.php` | 113 |
| `uc111_jasom_stage_source_fake_mysqli.php` | 76 |
| `uc111_jasom_stage_web_db_boundary_offline.php` | 41 |

No sumar les comprovacions compartides com si fossin cobertura independent.
Addicionalment executats: main `run-uc111-pure-tests.php` **10/10** i
`run-uc111-smtp-recipient-pure.php` **13/13**, sense correus.
Sobre el checkout separat #1018: stage recovery PDO **65**, input **40**,
legacy status **7**, client HMAC/cURL **43** i client URL/flags **13** PASS.
Cap prova de #1018 s'ha declarat integrada a main.

**No executats:** `sif/tests/run-uc111-tests.php` invoca
`TestDatabase::fresh()` i `sif/scripts/test-uc111-local.sh` crea BD: entrarien
en el DDL prohibit per l'encàrrec. Tampoc s'ha consultat cap BD real ni executat
el diagnòstic de col·lisions, API remota o flux fiscal.

Traça de canvis: `446b5c8d7` corregeix runner/testimoni acadèmic;
`8adadcd4b` corregeix evidència de sessió, claim/review i recovery;
`6be38fa48` incorpora composició HMAC, workflow, fonts i evidències al mateix
front #1109. El manifest fixa
els bytes efectivament provats, independentment dels commits documentals posteriors.
