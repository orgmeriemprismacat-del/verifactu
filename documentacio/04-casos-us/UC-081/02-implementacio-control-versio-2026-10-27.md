# UC081 · Implementació del control de versió

Continuació expressa «implementa», dins d'EXEC-UC081-2026-10-27-01.
Base: correcció d'obertura `9d8af4e8a`. S'implementa el requisit existent
UC81-PRE-001 de versió d'objecte i UC81-PRE-002 de concurrència, sense
duplicar el servei UC008 ni introduir política fiscal, SLA o assignació automàtica.

## Comportament implementat

Una gestora consulta una incidència; una altra hi afegeix evidència o l'assigna.
La primera ja no pot resoldre-la, descartar-la o reassignar-la com si encara
veiés l'expedient anterior: rep 409, conserva les dades del formulari i ha
de recarregar. Només després inicia una ordre nova sobre la versió actual.

`view()` retorna un `version` opac, construït amb els camps de capçalera
mostrats a l'operador i l'ID màxim del journal append-only. Capçalera i journal
es llegeixen dins la mateixa transacció, amb lectura current i lock del mateix
expedient. No es crea una columna de versió o una migració addicional.

El panell envia `expected_version` amb ASSIGN, ADD_EVIDENCE, RESOLVE, DISMISS
i REOPEN; l'endpoint construeix el servei amb `requireVersion=true`.
Manca o format invàlid: 422. Permís insuficient: 403 abans de validar la versió.
Una consulta sense versió vàlida no habilita noves ordres des de JavaScript.
Les respostes de consultes antigues que arriben tard no substitueixen la
selecció actual del panell.

El servei bloqueja la capçalera, calcula la versió actual i comprova la versió
esperada abans de confirmar una nova acció. Una discrepància desfà l'append
provisional i no deixa ni canvi de capçalera ni acció nova al journal.
Dos processos amb la mateixa versió i ordres diferents produeixen exactament
un èxit i un 409, amb una única assignació persistent.

El replay d'una ordre ja registrada continua passant pels guards de hash i
cicle vigents; no es rebutja només perquè la seva pròpia execució ja hagi
fet avançar la versió. Una petició incerta conserva en memòria exactament
el seu cos, inclosa `expected_version`, correlació i clau.

El rebut atòmic UC008 també admet i vincula `expected_version` al fingerprint
de la reserva. Alterar-la entre preparar i executar retorna conflicte. Una
versió superada entre preparar i executar no es presenta com a èxit: la
mutació fa rollback i es conserva REVIEW_REQUIRED segons el protocol
conservador preexistent, sense reintent automàtic ni alliberament nou.
La flag continua OFF per defecte.

Els callers interns existents i l'API HMAC conserven compatibilitat quan
no aporten versió; si l'aporten es valida de la mateixa manera. Per tant,
la garantia obligatòria de versió correspon al panell oficial actualitzat,
no s'atribueix retrospectivament als clients legacy. PHP i JavaScript del
panell s'han de publicar com a mateixa revisió; un client antic rep 422
en intentar modificar sense versió.

## Fitxers, integració i prova de rebuig AEAT

Canvis de runtime: `IncidentLifecycleService`, `IncidentActionRepository`,
`IncidentCommandReceipt`, `sif/public/sif/incidencies/actions.php` i `app.js`.
Tots aquests paths ja consten al manifest PAY; no s'afegeixen dependències
operatives noves ni s'altera `original/` o `codi-drive/`.

La fallada preexistent de `FiscalLifecycleCoverageTest::testBatteryRejected`
queda resolta **en la prova**: UC077 ja conserva REJECTED fiscal i atura
la cua en DEAD_LETTER, segons `FiscalQueueRepository::complete` i el
[lliurament UC077 integrat](../UC-077/07-integracio-main-i-lliurament-2026-10-26.md).
L'assertion SENT era desfasada. Ara també s'exigeix la incidència
AEAT_REJECTED oberta amb un únic event OPEN. No es canvia el worker ni
s'inventa una acceptació AEAT.

## Estat del lliurament

Desenvolupament del lifecycle aprovat implementat i provat localment:
obertura, prioritat/assignació, evidències, tancament justificat, descart,
reobertura, permisos, idempotència, recuperació aprovada i concurrència
de la versió consultada. [Resultats i fonts exactes](../../05-proves-i-evidencies/UC-081/2026-10-27-completion/README.md).

Hosting, rols efectius, desplegament i activació continuen sense acreditar.
SLA, assignació automàtica, notificacions/retenció operatives o detectors
addicionals no tenen una regla nova aprovada en aquest encàrrec. No
s'implementa un retry general ni la reparació dels altres casos d'ús.
