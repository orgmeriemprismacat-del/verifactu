# UC-008 · Comprovació d'acció incerta implementada i provada en local

**Abast aprovat:** després de l'explicació de «Resoldre» amb connexió tallada,
la responsable respon «si m'agrada aquesta comprovacio», 26/10/2026.
[DEC-UC008-RECOVERY-BINDING-2026-10-26](../../../00-control/01-governanca/DEC-UC008-RECOVERY-BINDING-PROPOSADA-2026-10-26.md)
queda ACORDADA per a desenvolupament/proves locals, sense activació operativa.

## Comportament implementat

El panell prepara l'acció al servidor abans d'enviar-la. El servidor conserva
identificadors, versió, digest i timestamps, sense duplicar el text de la nota
ni les evidències. Una marca persistent d'intent evita considerar una acció
com «mai enviada» després de la caiguda d'un procés; no és un rebut d'execució.

La reclamació real de l'ordre, el canvi de capçalera, l'append al journal,
el binding immutable de contingut i la finalització de reserva es confirmen
amb el mateix PDO i la mateixa transacció InnoDB. Si falla el binding o el
commit, no es retorna èxit. El journal fiscal/AEAT i els seus hashes antics
no es reescriuen.

El rebut associa `UC008_REQUEST_V1` al contingut original validat, actor,
acció, incidència/clau/correlació i acció immutable. Aquest digest no s'equipara
al PAYLOAD_HASH derivat de lifecycle. El lector comprova també la integritat
del contingut del journal (inclosa l'evidència de tancament v2). Per preservar
la representació dels números, les noves evidències JSON retenen la fracció
zero; cap dada històrica es transforma.

Quan es perd la resposta, el navegador només consulta el resultat. Si el servidor
acredita el contingut exacte i l'acció, mostra que consta registrada i rellegeix
l'estat actual. No envia una segona mutació. Una sessió nova del mateix actor
pot fer la mateixa consulta. Una acció històrica registrada no afirma que la
incidència continuï resolta avui, ni desbloqueja una altra reserva activa.

Sense prova, hi ha revisió obligatòria i bloqueig de noves mutacions. Una reserva
pròpia que encara no s'ha intentat pot cancel·lar-se amb acció explícita i codi
auditat. Una reserva intentada o de resultat no acreditat no es cancel·la a la
força i no genera una clau nova. Els errors funcionals després de començar
poden deixar revisió obligatòria: aquest prototip prioritza no repetir una acció
sobre un alliberament automàtic, i no implementa revisió operativa forçada.

## Seqüència executada

```mermaid
sequenceDiagram
    participant U as Gestor
    participant P as Panell SIF
    participant D as MySQL InnoDB
    U->>P: Preparar acció
    P->>D: Reserva mínima (commit)
    U->>P: Enviar acció
    P->>D: Marca d'intent (commit, sense acreditar execució)
    P->>D: BEGIN + claim
    P->>D: Capçalera + journal + binding + reserva completada
    P->>D: COMMIT conjunt
    P--xU: Resposta perduda
    U->>P: Comprovar ordre original
    P->>D: SELECT de prova i contingut
    D-->>P: Rebut verificat
    P-->>U: Acció registrada; consultar estat actual
```

## Fitxers i compatibilitat

- `IncidentCommandReceipt`: reserva mínima, mutex per actor, marca d'intent,
  claim/binding/finalització, consulta i cancel·lació acotada.
- `IncidentLifecycleService`: coordinació opcional de les sis accions, inclòs
  OPEN sense ID previ. Sense receipt conserva TransactionRunner anterior.
  No s'ha modificat el TransactionRunner compartit per altres serveis.
- `IncidentActionRepository`: verificació de contingut guardat, sense UPDATE/DELETE
  al codi productiu del journal. Serialització nova de floats sense perdre tipus.
- `actions.php`, `index.php`, `app.js`: rutes de preparació/consulta/cancel·lació,
  bloqueig de formularis i comprovació d'error de transport. La consulta inclou
  l'ordre original quan el navegador encara la té; no confon una altra acció
  amb la mateixa correlació. Respostes obsoletes es descarten per número de consulta.
- Migració **nova** `2026_10_26_000001_add_atomic_incident_commands.sql`: actor
  mutex, reserva i binding. Cap SQL històric modificat. Aplicada només a fixtures.
- Manifest PAY: dues entrades noves exactes (classe i migració), sense reformatejar
  la llista compartida ni declarar-ne un release global.

El mode nou usa `SIF_UC008_ATOMIC_RECOVERY_ENABLED`, absent/OFF per defecte,
només TEST/sif_test* i DEV/sif_dev. Es rebutja si també s'activa el prototip
antic `SIF_UC008_DURABLE_PREPARE_ENABLED`. No s'ha importat el seu schema/claim
separat ni s'ha modificat la branca #1176. Aquesta implementació supera el
bloqueig tècnic de binding/transacció en l'abast local aprovat; retenció,
cutover de clients, permisos i activació operatius continuen separats.

No és una operació suportada desactivar el mode per saltar-se reserves actives.
La política de cutover/desactivació s'ha de validar abans d'activar al hosting.
El camí OFF manté les funcions prèvies per compatibilitat, no acredita aquesta
protecció nova en clients o canals que no passin pel panell configurat.

## Evidències locals

| Prova | Resultat | Abast |
| --- | --- | --- |
| `php sif/tests/run-uc008-atomic-command.php` | **22 PASS / 0 FAIL** | MySQL 8.4.13 real: sis accions, contingut divergent, receipt històric, corrupció de journal/binding, legacy, cancel·lació, permisos, flags/esquema, tipus i evidència numèrica |
| Processos d'aquella suite | Incloses a les 22 | Dos dispatchs simultanis, dues preparacions, cancel·lació contra dispatch i `exit(7)` amb claim obert; SQL/connexions independents |
| `incident-command-recovery-http.cjs` | **10 PASS / 0 FAIL** | PHP/sessió/HMAC/CSRF/Chromium/MySQL reals; pèrdua deliberada de resposta després del COMMIT, un únic RESOLVE, nova sessió, bloqueig i cancel·lació |
| Runner lifecycle anterior | **124 PASS / 0 FAIL** | Callers AEAT/Redsys/documents, concurrència, rols i journal sense mode nou |
| HTTP anterior | **17 PASS / 0 FAIL** | Mode OFF amb sessió i servidor reals |
| Mutacions Node | **57 PASS / 0 FAIL** | DOM/HTTP simulats del camí anterior |
| Navegador sintètic anterior | 4 escenaris agrupats PASS | Plantilla/JS reals, API/sessió simulades; fixture ara declara OFF explícitament |
| No-DB | 20 + 11 + 36 PASS | Atomicitat estàtica, claus exactes i PDO model de recuperació |

Lint PHP/Node, YAML/shell del workflow i entrades de manifest validades. El
workflow HTTP executa primer les 22 proves natives i després els dos circuits
HTTP (OFF i ON) amb tres servidors locals i sessions temporals. El test ON
perd deliberadament transport amb Playwright, però no substitueix PHP ni BD.

[Evidència agregada i SHA-256](../../05-proves-i-evidencies/UC-008/2026-10-26-atomic-recovery-local.json).

## Límits de lliurament

IMPLEMENTAT/PROVAT localment el comportament aprovat. Les denegacions de rol es
proven sobre el context autoritzat del servidor; no acrediten la propagació de
revocacions del login real d'Intranet. TLS/cookies del hosting, permisos de les
taules, retenció/revisió productives, menú/RBAC Intranet i PRE E2E no s'han
validat. La CI remota dels commits anteriors fallava sense passos; consultar
el SHA publicat nou abans d'atribuir-li resultat. Sense merge, flags del hosting,
DDL operativa, SMTP/AEAT o desplegament.

## Reconciliació amb main posterior i verificació ampliada

Incorporat `main@33f16191f1d8006c94a742e011ddd04162a02a90` a aquesta
branca (merge local `c4da8cb8e`), preservant també la decisió UC054 del registre
i les noves fonts AEAT del manifest. Això no és una fusió de #1336 a main.

La repetició de cancel·lació contra dispatch va reproduir un deadlock natiu
SQLSTATE 40001/1213: després de quatre rondes correctes, la cinquena fallava.
SHOW ENGINE INNODB STATUS confirmava dues conversions de lock S a X al mutex
d'actor per INSERT IGNORE + FOR UPDATE. Corregit amb upsert de valor immutable
que adquireix X directament, i ordre actor → comanda també dins la transacció
de claim. No s'ha afegit un reintent automàtic. Vuit rondes independents PASS
i suite de **22/22 PASS**, amb les vuit rondes incorporades al test versionat.

Els callers nous van exposar una representació PDO `.000000` en expressions
MySQL de resolució de segons. Es valida i normalitza només aquesta precisió
redundant al contracte DATETIME(0); qualsevol fracció no nul·la es rebutja,
sense descartar-la silenciosament. Es mantenen les consultes MySQL, l'instant
absolut, el llindar mínim i els pressupostos de retry de main. Probes UC077
inclouen acceptació de zeros i rebuig de precisió no nul·la.

El fixture de la bateria de rectificació ara accepta primer l'original i passa
pel preview/confirm auditat d'UC005 abans d'enviar la rectificativa. Conserva
les assertions de dues factures SENT i la barrera de font acceptada; no s'ha
relaxat cap guard productiu ni creat evidència fiscal operativa.

Després d'aquestes adaptacions, suite ampliada amb FiscalQueueProcessorTest i
FiscalLifecycleCoverageTest: **152 PASS / 0 FAIL** sobre el main reconciliat.
És una verificació nova, que supera el tall de 124 anterior; no una atribució
d'aquells resultats a codi posterior. Contractes no-DB, rellotge/retry/lectura
tècnica UC054/077 també PASS. HTTP ON/OFF després de la reconciliació: 10/10
i 17/17 PASS amb dades sintètiques.
