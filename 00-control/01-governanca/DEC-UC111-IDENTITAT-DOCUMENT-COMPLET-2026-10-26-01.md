# DEC-UC111-IDENTITAT-DOCUMENT-COMPLET-2026-10-26-01

**Data:** 26/10/2026. **Estat:** ACORDADA expressament per la responsable.
**Origen:** en aquesta continuació de #1109, a la pregunta «si algú es matricula
dues vegades amb el mateix DNI/NIE complet però amb correus o comptes del campus
diferents, l'hem de considerar la mateixa persona per impedir una segona
concessió del saldo JASOM?», la responsable respon: **«Sí, el DNI/NIE complet
identifica la mateixa persona»**.

## Regla i implementació de dades

- El document complet **persistit a `inscripcions.DNI`** identifica el titular
  JASOM entre matrícules. Correu, compte Moodle i `inscripcions.USUARI` no alteren
  aquesta identitat ni permeten crear una segona concessió.
- Es reutilitza la normalització existent de
  `CoursePaymentCommercialStager::participantPartyKey()`: majúscules i eliminació
  de separadors d'espai, punt i guió; es conserva **tota** la informació del DNI/NIE,
  incloses lletres i zeros inicials. La clau opaca existent és
  `legacy-dni-sha256:<SHA256 del document complet normalitzat>`.
- No es reconstrueix el document des dels dígits d'USUARI. Dos documents amb els
  mateixos dígits i lletres diferents no s'uneixen.
- El proveïdor llegeix matrícula, petició novell i rebut UC107 COMMITTED, amb
  ID_INSC/IDPAG concordants i procedència vinculada a l'intent. No retorna el
  document ni exigeix cap directori nou o vinculació manual de Secretaria.
- El format de persona DNI/NIE es valida; no s'afirma autenticitat documental,
  titularitat bancària, identificació del receptor fiscal ni revisió humana.
  Documents no suportats, dades ambigües o una correcció de document requereixen
  tractament de la incidència d'origen; no es fusionen identitats per heurística.

**Alternatives descartades:** identitat per correu, USUARI/Moodle ID, clau nova
per matrícula, un nou directori VERIFIED o una nova feina rutinària de Secretaria.

## Abast i límits

Precisió del criteri de dades de DN-111-DEC-19 i
DEC-USOC-JASOM-SALDOS-2026-10-15-01; no canvia moment de concessió, import, ús
parcial o caducitat. **SUPERADA PARCIALMENT** la interpretació de #1173/#1109 que
feia imprescindible acreditar un directori independent de persones per al
titular inicial: el document complet existent és la font aprovada per aquest cas.
No modifica el contracte automàtic Moodle→USUARI de DEC-UC106-IDENTITAT-AUTOMATICA.

La font de preu/fiscalitat i el seu moment de confirmació continuen independents.
Aquesta decisió no acredita un snapshot fiscal, pagament, factura o concessió.
No autoritza executar DDL, migracions, flags, correus, Redsys, desplegament ni
merge a main. #1018/#915/#1046 continuen sent dependències separades.

Traça: PR #1109; `Uc111JasomEnrollmentPersonSource`, validador de context i
proves offline. Estat: DOCUMENTAT en branca; IMPLEMENTACIÓ/PROVES segons
evidència del commit; HOSTING/E2E/DESPLEGAMENT no acreditats.

## Adaptació tècnica a UC087 incorporada a main (26/10/2026)

`main@9755203d5` incorpora tipus/país persistits i el validador acadèmic UC087.
La font UC111 ara els llegeix de la mateixa fila: només `DNI`/`NIE`, emissor
`ES`, amb la comprovació automàtica de sintaxi/lletra de control ja existent.
Un passaport que sembli un DNI no es reclassifica; files històriques sense
tipus/país fallen com a font indisponible. Cap backfill ni revisió d'autenticitat
manual. No s'aprova una identitat per a altres documents ni una clau composta.

La clau de participant completa existent es manté; el testimoni de procedència
v2 lliga també tipus i país. Aplicació conjunta d'aquesta decisió i de
DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01, sense regla nova del saldo.
[Reconciliació i proves del tall final](../../documentacio/04-casos-us/UC-111/2026-10-26-uc087-i-tall-final.md).
