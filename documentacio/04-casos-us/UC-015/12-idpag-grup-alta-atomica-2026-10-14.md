# UC-015 · GRUP: reserva IDPAG persistent i alta atòmica del responsable i participants

**Data:** 14/10/2026  
**Referència de decisió:** `DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01` (registre de decisions, acordada).  
**PR:** [#886](https://github.com/orgmeriemprismacat-del/verifactu/pull/886), en branca, **DRAFT / NO MERGE / NO DEPLOY**.  
**Tipus de treball:** correcció d'atomicitat del registre GRUP (no crea una decisió fiscal ni altera el pagament SIF).

## Comportament preparat al codi

`web/DescompteGrup.php::enviarDades` i `web/ConnexioBBDD_PreparedStatment.php`:

1. Rebutja peticions amb zero participants o sense tram de preu aplicable.
2. Comprova **abans de reservar IDPAG** que `respGrups`, `inscripcions` i `poblacions_validar` existeixin amb motor **InnoDB**. Amb MyISAM o taula absent falla explícitament: no és correcte afirmar que un `ROLLBACK` sigui efectiu.
3. Reserva el nou `IDPAG` sobre la taula WEB `idpag_sequence`, amb connexió separada, `GET_LOCK` breu i increment autocommit. La reserva no es reutilitza si després falla l'alta.
4. Conserva el **primer SMTP exclusivament intern** a PrisMa amb totes les dades i IDPAG per recuperació **abans de qualsevol INSERT** a les tres taules.
5. Després dels correus interns previs, inicia una transacció curta en la connexió de negoci: `INSERT respGrups`, després un `INSERT inscripcions` per participant, i les possibles `poblacions_validar`. Un error d'`execute` o una alta amb nombre de files afectades diferent d'1 provoca `ROLLBACK` i propaga el problema.
6. Només després del `COMMIT` es processen tasques auxiliars i els correus externs al responsable i alumnes. Les excepcions SMTP o auxiliars post-commit es registren amb el número IDPAG i el tipus d'excepció, sense dades personals, i no es transformen en un fals error d'alta que promogui reintents duplicats.

L'ordre del primer correu **no es modifica** en el sentit comercial pactat: és per a recuperació interna, mentre que els correus als alumnes es fan després del registre complet. Els correus interns addicionals també resten fora de la transacció.

## Acceptació i proves

- Contracte de fonts ampliat: `node web/tests/idpag_persistent_allocator_static_contract_test.cjs`.
- Contrast de **53 assercions** dels blocs del runner anteriors al control d'`intranet/Intranet.php`, executades sobre els blobs GitHub amb un entorn JS que emula lectura de fitxers i assertions. **No s'ha executat Node natiu en aquesta revisió** ni s'ha inspeccionat la intranet sencera amb el mateix procediment.
- Lint PHP dels fitxers de la branca, Node real, MySQL 8, SMTP simulat, Redsys i CI: **PENDENTS**.
- Casos necessaris de MySQL: dos GRUP simultanis amb IDPAG diferent; tres participants amb fallada induïda al segon (cap `respGrups` ni `inscripcions` persistent); fallada pre-INSERT SMTP (IDPAG consumit però cap alta); fallada post-COMMIT SMTP (altes intactes); tancament després del COMMIT i reintent.
- Verificar `SHOW TABLE STATUS` o `information_schema.TABLES` en la BD WEB **de cada entorn**. Si hi ha MyISAM, planificar una conversió revisada i coordinada; no executar `ALTER TABLE` en producció sense avaluar volum, bloquejos i finestres de manteniment.

## Límits pendents — no declarar P1 executable encara

- Encara cal idempotència d'entrada de formulari/recuperació després de caiguda **després del COMMIT però abans de retornar al navegador**; evitar un segon GRUP amb nou IDPAG per un mateix intent no queda provat per aquesta transacció.
- Encara no hi ha outbox durable demostrada per a les **notificacions d'alta** que fallin després del COMMIT. La recuperació es basa actualment en el correu intern pre-INSERT i l'operació administrativa.
- No confondre aquests correus d'alta amb el **rebut de pagament GRUP** i la seva outbox de la [PR #882](https://github.com/orgmeriemprismacat-del/verifactu/pull/882). No modificar aquests fluxos PAY/SIF des de #886.
- Reconciliar el codi real del hosting INTRANET abans de promoure `intranet/Intranet.php`, i fer cutover coordinat de WEB i INTRANET al comptador compartit.
- Les dades històriques del dump del 13/10 ja es consideren poblades; aquesta revisió tracta **noves inscripcions**, no l'històric fiscal.

**Estat:** IMPLEMENTAT EN BRANCA / PROVES ESTÀTIQUES PARCIALS / SENSE VALIDACIÓ D'ENTORN / NO DESPLEGAT.


## Ampliació 14/10/2026 — idempotència de l'intent i notificacions

### Journal transaccional de l'alta

- Migració preparada (**NO EXECUTADA**) a `web/database/migrations/2026_10_14_group_enrollment_idempotency.sql`: `group_enrollment_attempts` en InnoDB amb clau `REQUEST_KEY` de 128 bits, `PAYLOAD_SHA256`, `IDPAG` únic, `RETURN_TOKEN` i data de `COMMIT`. La fila es grava en la mateixa transacció que `respGrups` i els participants. Sense `COMMIT`, no queda una alta falsa al journal.
- `DescompteGrup` conserva una clau opaca a l'objecte i la renova quan comença una compra nova després d'una compra confirmada. El controlador/endpoint de formulari **encara s'ha d'auditar per comprovar que serialitza i recupera el mateix objecte/clau entre POST i reintents**, inclosos dos workers i pèrdua de resposta; sense això, no hi ha idempotència E2E demostrada.
- Abans de reservar un IDPAG es consulta la clau. Si existeix una alta confirmada amb el mateix SHA256 de les dades de curs, participants, pagador i opcions, es retorna el mateix token de pagament sense nous INSERT ni SMTP. Una clau amb dades diferents falla. Dos intents simultanis amb la mateixa clau es reconcilien amb `PRIMARY KEY (REQUEST_KEY)`, inserit dins la transacció: la segona petició que perd la cursa fa `ROLLBACK`, consulta el resultat confirmat i no duplica el grup. Pot haver-hi més d'un **correu intern pre-INSERT** en una cursa concurrent, però cap segon COMMIT amb la mateixa clau.
- No s'ha creat un `UNIQUE(IDPAG)` a `inscripcions`; els membres d'un GRUP legítim comparteixen número, mentre que el journal requereix un IDPAG per compra confirmada.

### Estat durable del correu d'alta — no confondre amb el rebut del cobrament

- La fila confirmada inclou `NOTIFICATION_STATUS`: `PENDING` inicial (crash/desconeixement), `SMTP_ACCEPTED` si **cadascun dels cinc `MailSMTPComvive::enviat()` post-COMMIT** retorna `true`, o `REVIEW_REQUIRED` si hi ha una fallada detectada. S'actualitza `NOTIFICATION_CHECKED_AT` amb el resultat del transport. `SMTP_ACCEPTED` **no significa entregat a la bústia**.
- Una excepció o `send()=false` post-COMMIT no desfà els alumnes ni genera una altra alta. Si falla també el registre de l'estat, `PENDING` continua sent evidència durable per revisar manualment. **No hi ha reintent SMTP automàtic ni garantia d'exactly-once email**: en una caiguda entre SMTP i actualització, la recepció és indeterminada. Cal conciliar abans de reenviar, per evitar duplicats.
- Els correus interns previs al COMMIT continuen sent la via de rescat funcional acordada; la seva acceptació real en SMTP i la política de fallada queden pendents de prova i validació. El flux PAY/SIF i la outbox del rebut GRUP #882 no s'han alterat.

### Consulta operativa (només lectura, a executar per l'operador quan hi hagi migració)

```sql
SELECT IDPAG, NOTIFICATION_STATUS, COMMITTED_AT, NOTIFICATION_CHECKED_AT
FROM group_enrollment_attempts
WHERE NOTIFICATION_STATUS IN ('PENDING', 'REVIEW_REQUIRED')
ORDER BY COMMITTED_AT ASC;
```

### Evidència i bloquejos que resten

- **80 assercions estàtiques conformes** executades sobre els blobs de GitHub en un entorn JS que emula `fs` i `assert`; només el tram del test anterior a la lectura completa de `intranet/Intranet.php`. No són una suite Node nativa ni validacions PHP sintàctiques, MySQL o SMTP reals.
- Pendents P1: controlador de sessió/serialització i cicle de vida de l'intent; `php -l` de la classe en el seu checkout PHP real; concurrència MySQL amb dues connexions, crash després de COMMIT, errors al segon participant, status PENDING/REVIEW_REQUIRED, revisió del motor real i dades. El tall SQL ha d'incloure el comptador `idpag_sequence` i `group_enrollment_attempts` junts, per cada BD WEB corresponent; mai fer-ho en PROD sense backup, verificació dels escriptors i autorització.
- Estat: **IMPLEMENTAT EN BRANCA / NO MERGE / NO DEPLOY**. No s'han enviat correus, cobraments ni migracions en aquest treball.
