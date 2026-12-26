# UC071 — conciliació de permisos i abasts fiscals (2026-12-26)

Base de conciliació de main: `1abab1d30354a15fd3d05a93690ff264aa0d4bc3`.
Candidata anterior: `36a45c60ef444071ad0e7ae082cde20d0465eaef` (PR #2221).
Decisió: DEC-SIF-ESCRIPTORS-DEDICATS-2026-12-25-01.

## Canvis

- Dos perfils WEB exclusius DEV: COURSE_CHANGE_INTRA (sol·licitud, alta acadèmica, journal i avisos) i COURSE_CHANGE_SIF (checkpoints, tancament acadèmic i avisos). Cap UPDATE de pagament, import contractual, factura o IDPAG. L'assignador IDPAG i el propietari de projecció de diners continuen independents.
- Els punts d'entrada d'execució i invitació SIF comproven el compte UC071, el DSN, el perfil de grants i la connexió no persistent en autocommit. Els permisos són exemples comentats, no executats; no es relaxen les barreres DEV.
- Lector de preparació i connexió d'avisos verificats; secrets de comunicació/PEM i port MySQL compatibles amb la configuració privada prevista. No s'inclouen secrets.
- Conciliació dels canvis de main: l'abast canònic de diverses factures ja emeses (`invoice_scope`) no se substitueix ni es converteix en la proposta fiscal separada (`invoice_scope_proposal`). Cada via manté la seva prova, ancoratge i replay. Es preserven les noves regles de cobrament/afiliació de main.
- Ni saldo disponible ni moneder, ni modificacions internes al motor comú de diners o devolucions V5.

## Proves locals

- Node: 579 comprovacions de càlcul/particions V9 (85 + 108 + 7 + 3 + 91 + 21 + 264).
- Node: 24 comprovacions de revisió, referència de correlació i diagnòstic de confirmació.
- Node: suites estàtiques CUR010/fence, wiring de factura UC071 i perfils DEV/grants/abasts fiscals.
- Sintaxi JS: alumnes-canvi-curs.js i alumnes-mostrar-alumne.js.
- No s'ha executat PHP CLI ni cap consulta real a la base de dades; aquestes proves no acrediten la disponibilitat de credencials, leases, integracions externes o execució DEV.

## Barrera de publicació operativa

Pendent proveir i verificar els propietaris de runtime privats, permisos DB reals (sense aplicar-los des de la PR) i la prova de bloqueig dels canals. La via de múltiples factures existents no acredita per si sola l'emissió i rectificació simultània de múltiples documents amb noves despeses. Aquest supòsit s'ha de mantenir tancat fins a disposar del contracte fiscal i les proves d'execució corresponents. No s'ha habilitat cap flag, enviat correu real, desplegat, ni aplicat migracions ni grants. No s'ha signat cap evidència fictícia.

## Conciliació addicional #2387

Main `814d37eff73342f535a2064cec5ef1d061cfed88` incorpora l'enllaç fiscal natiu FAC044: rectificativa i F1 de reemplaçament ja emeses per propietaris autoritzats, amb verificació/registre de l'efecte. Es conserva el handoff natiu exclusivament amb abast canònic de factures, separat de la proposta manual UC071 amb les seves evidències i despeses. També es conserva la projecció de retorn de família PACK/GRUP tal com l'ha integrada main. No s'infereix l'emissió automàtica ni es suplanta el productor d'aprovació.

## Diagnòstic de confirmació

La pantalla V9 diferencia l'entorn no admès, la confirmació deshabilitada, el diari/compte autoritzat no verificable i l'estat de sol·licitud no verificable. Si es pot registrar la intenció però falta el proveïdor d'execució privat, ho indica abans de confirmar, sense afirmar que el canvi s'hagi fet. No exposa dades de configuració o errors interns. El botó només s'habilita amb la mateixa autorització de servidor anterior.
