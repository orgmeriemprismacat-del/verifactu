# UC-013 — continuació de regressions i preflight canònic

Continuació local autoritzada amb «continua», sobre el lot de
[desbloqueig i execució backend](2026-10-26-desbloqueig-execucio.md).
S'apliquen les decisions vigents de precisió, separació fiscal/econòmica i
finançament de conveni; no hi ha cap decisió nova de negoci ni fiscal.

## Correcció real de compatibilitat MySQL

`UsocValidationSerializationSchemaInspector` rebutjava la columna generada
correcta a MySQL 8.4: `information_schema.COLUMNS.GENERATION_EXPRESSION` retorna
les cometes del literal REQUESTED escapades. Ara normalitza aquesta representació
abans de comparar **tota** l'expressió amb el contracte exacte. Es mantenen les
exigències de columna STORED, unicitat exclusivament per ACTIVE_ID_INSC i estat
REQUESTED. No s'altera DDL, migracions històriques ni proteccions de serialització.

Prova pura ampliada: 15 casos PASS, incloent la representació MySQL 8.4 i les
negatives de columna, índex, estat i actor. Prova real: les 14 proves de
`UsocValidationDecisionServiceTest` passen amb MySQL 8.4, SIF i WEB sintètics
separats a localhost. La fixture WEB d'aquest test usa expressament
`sif_test_legacy_regressions`, compatible amb el guard destructiu existent;
no s'ha afeblit `TestDatabase` per acceptar bases arbitràries.

## Preflight operatiu actualitzat

- `sif/scripts/preflight-usoc-course-change.php` comprova els serveis fiscals
  centrals actuals, els fitxers canònics, quotes congelades/revocacions, columnes
  de procedència de traspassos, gates/rols independents UC-013 i UC-005,
  intersecció de rols executable i versió de política UC-074. Ja no depèn d'una
  classe inexistent ni de fitxers operatius dins `codi-drive/`.
- El destinatari de l'entitat continua explícit per operació i es valida abans
  d'emetre; s'elimina l'exigència fictícia d'un destinatari global de configuració.
- `intranet/preflight-sif-usoc-runtime.php` és una inspecció CLI de configuració
  i fitxers, sense sessions, connexions HTTP/BD o mutacions. Comprova HTTPS,
  host esperat, path signat exacte, absència de credencials/query/fragment,
  configuració HMAC i UI. Només publica presència del secret, mai el secret o
  l'URL completa. Els rols de menú declarats no acrediten permisos d'una sessió.
- Errors de connexió del preflight SIF redactats per no exportar missatges PDO
  potencialment sensibles. Sortida no zero quan falta configuració o gates.
- 5 proves del preflight PASS: execució real en subprocessos, URL negatives,
  flags OFF i verificació que no apareixen les credencials sintètiques.
  No s'ha executat ni validat el preflight al hosting real.

## Regressions recuperades

30 proves de baixa PASS: les fixtures UC-074 usen request IDs admesos i les
línies apunten a la matrícula sintètica correcta. La prova de documents compta
els 6 jobs PDF, sense confondre'ls amb els jobs QR/XML afegits pel canal fiscal
central. Es preserven execució per pagador, replay, rebuig abans d'efectes,
validació d'aprovacions, inspecció de recuperació i procedència dels fons.

11 proves del constructor de factures PASS: adreces sintètiques completes
amb província i missatge vigent de qualificació fiscal. No es relaxa la
validació postal ni s'inventa una columna de província a la BD WEB real.
Els imports històrics 75/25 d'aquestes fixtures no defineixen la tarifa actual.

S'han incorporat aquests checks al workflow UC-013; l'execució de GitHub Actions
no s'ha produït en aquesta sessió. Evidència local amb resultats i hashes:
[resultats-regressions-preflight.json](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-regressions-preflight.json).
Les fotografies anteriors i el diagnòstic global es conserven sense substituir.

## Recorregut de serveis amb quota aprovada

`UsocEndToEndFlowTest` substitueix el PDO simulat seqüencial obsolet per una WEB
sintètica MySQL amb matrícula ENTITY_FINANCING i quota aprovada congelada.
Preu base 120, descompte real 20, contracte 100, alumne 10 i entitat 90 EUR:
imports sintètics de prova, no aprovació d'un conveni real. Es persisteix un intent
amb snapshot i destinatari postal confirmat; una notificació de banc marcada
VALIDATED sintèticament inicia el servei d'emissió. Reintent alumne i entitat
sense duplicar, vincle d'intent a operació comercial, dos pagaments d'entitat
30 + 60 EUR i conciliació final. Es conserven les assercions de dues factures,
dues operacions i tres pagaments/assignacions.

3 proves PASS: el recorregut anterior i dues negatives de quota revocada i
classificació AFFILIATE_DISCOUNT. La fixture destructiva exigeix SIF_ENV=test,
localhost, nom explícit sif_test* i base WEB diferent de SIF. No es modifica la
validació de producció. No és una prova del formulari WEB, de la signatura del
callback bancari ni d'una connexió Redsys real.

## Estat i límits

IMPLEMENTAT i PROVAT LOCALMENT el lot anterior i aquestes correccions.
S'han tornat a verificar l'execució de canvi de curs, la recuperació de migracions
i les fronteres de precisió/permisos del lot. La suite global no s'ha tornat a
executar i no s'acredita verda. Subsisteixen proves antigues i fluxos de canals
pendents de reconciliar, inclòs l'E2E acadèmic/Moodle i del checkout/callback bancari complet.

UC-013 continua oberta: no confondre el backend fiscal provat amb l'orquestració
acadèmica completa o una validació fiscal de casos reals. Flags OFF per defecte,
sense bases reals, aprovacions fiscals reals, càrrecs/devolucions bancàries,
SMTP, AEAT, commit, push, merge o desplegament.
