# UC-111 #1109 — identitat DNI/NIE aprovada i ACK vinculat a l'intent

**Continuació posterior:** [imports congelats, factory implementada i límit
concret de la regla d'IVA encara no confirmada](2026-10-26-font-preu-congelada-i-factory.md).
Les mancances de codi de la font d'imports/factory descrites al tall següent són
històriques; no s'ha inventat ni aprovat una regla fiscal en resoldre-les.

Continuació expressa de 26/10/2026. Base del lot anterior
`3fb7af0919263d70f7b0b68c1ef2164237e00fcc`. Main consultat
`46da43261aa29de0360ac4d99bf7830c6a7c5e6a`: 40 commits posteriors al tall anterior.
Reconciliació **només dins de #1109**, merge commit
`0b9302ada75f14317ef3dc8ce6fb5b030d7a69ea`, sense conflictes ni modificació de main.
Els 49 paths anteriors de la PR es conserven sobre el main nou.

## Criteri d'identitat desbloquejat per la responsable

Resposta expressa: **«Sí, el DNI/NIE complet identifica la mateixa persona»**,
encara que correu o compte del campus siguin diferents.
[Decisió canònica en aquesta branca](../../../00-control/01-governanca/DEC-UC111-IDENTITAT-DOCUMENT-COMPLET-2026-10-26-01.md).

**SUPERADA PARCIALMENT** la conclusió anterior que calia un directori independent
per poder implementar la persona inicial. No es reobre la regla d'una sola
concessió per persona: s'ha concretat quina dada existent n'és la font.
La decisió és acordada i versionada a #1109; encara no s'ha fusionat a main.

`Uc111JasomEnrollmentPersonSource` implementa la part de persona que necessitarà
la factory. Fa un SELECT preparat sobre matrícula JASOM + `recent_titulat`
pendent + rebut UC107 CURS/COMMITTED, exigeix ID_INSC/IDPAG concordants,
InnoDB i una única fila. Rebutja font absent, duplicada, incompatible o corrupta,
amb error genèric 503 sense document/SQL al missatge.

La clau és la mateixa `legacy-dni-sha256` existent a
`CoursePaymentCommercialStager::participantPartyKey()`: majúscules, eliminació
de separadors, **document complet, totes les lletres i zeros inicials**.
No consulta USUARI, Moodle ID ni correu per construir-la. Un hash de procedència
lliga persona, matrícula, IDPAG i intent; no afirma autenticitat del document,
titularitat bancària ni identificació del destinatari fiscal. Es valida el
format DNI/NIE de persona, com al classificador SIF existent; no es converteix
un CIF/passaport/document ambigu a DNI per heurística.

El validador de context admet l'autoritat honesta
`PERSISTED_WEB_ENROLLMENT_DOCUMENT`, amb referència exacta a la matrícula i
namespace/hash de participant obligatori. Conserva el contracte de directori
per als proveïdors que el puguin acreditar, però no l'exigeix al nou origen aprovat.
La interfície del proveïdor documenta aquesta distinció.

**No s'ha fabricat el preu fiscal ni una factory funcional de mentida.** El
proveïdor complet continua necessitant el seu component de preu autoritzat;
la CLI segueix fallant abans de BD quan no hi ha totes les dependències.

## ACK amb compare-and-set sobre l'intent comprovat

Abans, l'UPDATE final vinculava clau idempotent, token i estat, però no el
`SOURCE_ID`/`SNAPSHOT_SHA256` comprovat a les relectures. Una alteració d'outbox
entre la relectura post-PAY i l'ACK podia confirmar un intent diferent.

Ara `acknowledge()` exigeix també l'IDPAG que havia comprovat el coordinador i
deriva l'empremta tècnica original. El CAS compara **els bytes exactes** de
SOURCE_ID i SNAPSHOT_SHA256 amb `CAST(... AS BINARY)`, a més de token/estat/tipus
d'esdeveniment i absència d'ACK. Cap ACK es confirma amb zero o múltiples files.
Si l'outbox ha canviat, queda review sense segon POST PAY.

La prova integrada també simula ACK confirmat amb resposta SQL perduda: la
disposició posterior no rebaixa un ACK ja confirmat a review i un segon dispatch
no pot reenviar PAY. No es diu que aquest CAS fixi totes les curses sobre dades
acadèmiques/autoritat remota: només tanca l'alteració final de l'intent d'outbox.

## Proves executades i procedència

Debian PHP **8.4.24**, contenidor amb `--network none`, fonts, runtime i checkout
#1018 només lectura. [Sortida real i manifest dels blobs](../../05-proves-i-evidencies/UC-111/2026-10-26-dni-nie-ack-offline.txt).

- **35 lints PASS** i **18 runners WEB PASS** (17 autònoms + composició).
- Nou proveïdor de persona: **65 PASS / 0 FAIL**, incloent paritat amb el mètode
  **real** de SIF via Reflection, normalització, mateixa persona entre matrícules,
  lletres/zeros preservats, SQL/receipt/IDPAG, duplicats i errors sense PII original.
- Coordinador/inspector/CAS integrats: **71 PASS**; disposició: **93 PASS** més
  132 comprovacions compartides d'outbox; coordinador aïllat **81 PASS**.
- Composició amb client HMAC real de #1018: **45 PASS**, incloent el nou origen
  DNI/NIE i rebuig de referència/clau incoherents abans de claim/PAY.
- Client #1018, bloc d'API i MySQL no es copien ni s'activen. Dependència revisada
  `81dfe148ca6dd8d9f1e0a207184c3ac1a47a1560`, client blob
  `db91b5a17196239670b53f40d73ed09f0285af14`. #1061 també s'ha reconsultat:
  llegeix titular d'una operació existent, no crea autoritat inicial de preu.

Cap MySQL real, DDL, migració, HTTP/TLS d'entorn, SMTP, Redsys o fiscalitat real.
Els resultats anteriors d'altres runners SIF es conserven com a fotografies
anteriors; no es reetiqueten com a execucions d'aquest lot.

## Bloqueig restant, en termes del circuit

La identitat ja té una font aprovada i implementada. Queda aportar al primer
staging el **preu contractual complet i tractament fiscal autoritzats** de JASOM,
amb referència persistent/revalidable vinculada a matrícula i IDPAG.
`A_PAGAR` acredita el net desat, no el brut/descompte/IVA o exempció amb la seva
procedència. Els snapshots UNIQUE/MEETING i resolvers AP/USOC no són una font
universal de JASOM. La confirmació de receptor fiscal al checkout és un altre
contracte i una altra fase; no s'ha de confondre amb el tractament fiscal del curs.

Cal completar aquesta font o adaptar conjuntament amb #1018 la separació entre
intenció acadèmica inicial i enriquiment fiscal posterior, respectant la decisió
novell prèvia al pagament. No cal decidir de nou el funcionament del saldo ni
demanar a la responsable noms de fitxers o credencials. No atribuir aquest pendent
a la manca d'un directori de persones, que ja no és requisit per a aquesta via.

**IMPLEMENTAT/PROVAT en branca:** persona i ACK/CAS. **PENDENT:** component de
preu/fase fiscal, factory completa, integració #1018 i qualificació MySQL/HTTP/E2E.
Sense merge a main, desplegament ni activació.
