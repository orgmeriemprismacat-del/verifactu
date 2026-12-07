# UC-077 — continuació: MySQL, concurrència i alertes del panell

26/10/2026. Encàrrec de continuació: «continua». Mateix perímetre local de [DEC-UC077-WORKER-2026-10-26-01](../../../00-control/01-governanca/DEC-UC077-WORKER-2026-10-26-01.md), sense autorització operativa nova.

## Comportament connectat

```mermaid
sequenceDiagram
    participant Worker as Worker AEAT
    participant DB as SIF MySQL
    participant Publisher as CLI privat d'alertes
    participant Panel as Feed privat del panell
    Worker->>DB: transacció cua + incidència + OPEN + event PENDING
    DB-->>Worker: COMMIT
    Publisher->>DB: events sense rebut EVENT_KEY
    Publisher->>DB: comprovar hash, incidència i identitat de cua
    Publisher->>DB: transacció notificació + targets per rol + auditoria SYSTEM
    DB-->>Publisher: COMMIT / rollback recuperable
    Panel->>DB: feed autoritzat per actor i rol
    DB-->>Panel: només notificacions adreçades al rol
```

`AeatOperationalAlertPublisher` consumeix exclusivament els events `AEAT_OPERATIONAL_ALERT` del worker. Reutilitza `DashboardNotificationService`: no crea un segon motor de notificacions. `EVENT_KEY` és únic i funciona com a rebut persistent; després d'un crash/reinici no es publica una segona notificació. Si fallen el target o l'auditoria, rollback de tota la publicació; l'event torna a ser elegible, sense cursor avançat ni modificació de la traça d'origen. Una incidència/event inconsistent bloqueja el lot i retorna un codi tipificat sense detalls SQL ni dades del receptor.

La verificació d'`AFTER_HASH` reconstrueix la serialització original de quatre camps produïda per `FiscalQueueIncidentRepository`. MySQL normalitza espais i ordre de claus del tipus JSON: no es recalcula una nova “veritat” des de la representació textual normalitzada ni es modifica el hash original. La prova del camí nominal ho valida amb JSON MySQL real.

La notificació només conté identificador de cua, tipus d'incidència i correlació. Cap nom/NIF, XML, certificat o payload fiscal al feed. Els rols destinataris han d'estar explícitament configurats i ser lectors autoritzats del dashboard; el rol publicador es comprova separadament. No existeix un target ALL ni una llista inferida de correus.

La reconciliació d'un REJECTED amb resposta ancorada manté DEAD_LETTER i la nova incidència AEAT_REJECTED oberta; només resol les incidències antigues d'incertesa. La prova MySQL comprova que continuen existint una sola factura, un registre i un intent.

## CLI i configuració preparats

`php sif/scripts/publish-aeat-alerts.php` i `--dry-run` són només previsualització. `--publish` requereix `SIF_AEAT_PANEL_ALERTS_ENABLED=1`, configuració de rol publicador i rols destinataris. Límit 1..100 mitjançant `--limit=N`. No instal·lar un cron ni activar el flag per la simple presència del codi.

| Variable | Contracte |
| --- | --- |
| `SIF_AEAT_PANEL_ALERTS_ENABLED` | OFF per defecte; sense activació en aquest treball |
| `SIF_AEAT_ALERT_PUBLISH_ROLE` | Un rol explícit autoritzat per `SIF_DASHBOARD_PUBLISH_ROLES` |
| `SIF_AEAT_ALERT_TARGET_ROLES` | Rols explícits, separats per comes, presents a `SIF_DASHBOARD_READ_ROLES` |

La plantilla `runtime-secrets.example.ini` conserva flag 0 i rols buits. El manifest PAY inclou servei i CLI. No hi ha canvi DDL perquè es reutilitzen les taules existents de panell/auditoria. La publicació de panell no és lliurament SMTP, acceptació AEAT ni confirmació de lectura humana.

## Validació executada

- MySQL Community **8.4.13**, imatge `mysql:8.4` amb digest registrat, servidor temporal en loopback i BD sintètica `sif_test_uc077`; **109 migracions aplicades** des de zero.
- `php sif/tests/run-uc077-mysql.php`: **59 PASS, 0 FAIL**. El runner exigeix SIF_ENV=test, DSN mysql local amb nom sif_test*, i lock compartit amb la suite general. Reinicialitza exclusivament aquestes fixtures; no executar contra dades a conservar.
- Dos processos PHP independents: primer transport en curs, segon WORKER_BUSY; una sola reclamació, un sol intent i cap registre duplicat.
- Terminació forçada SIGKILL amb transport sintètic iniciat i resposta encara no persistida: PROCESSING/STARTED i HOLD persistent; recuperació a REVIEW/UNCERTAIN, sense retransmissió ni alteració del payload. Això prova la desaparició real d'un procés, **no una crida SOAP real**.
- Publicador real amb visibilitat per rol, dry-run per defecte, flag OFF, denegació d'actor, integritat de l'event, identitat d'incidència/cua, autoria SYSTEM, rollback d'auditoria i reexecució sense duplicats. El CLI privat també s'ha executat contra les fixtures.
- SQLite UC-077 **15/15**; frontera fiscal pura **31/31** després de completar la fixture; dashboard pur **9/9**; lint **24 PHP**; paritat manifest PAY i `git diff --check` PASS.

[Evidència amb hashes de fonts i migracions](../../05-proves-i-evidencies/UC-077/2026-10-26-mysql-alerts.json) · [Log dels 59 casos](../../05-proves-i-evidencies/UC-077/2026-10-26-mysql-tests.log). El workflow UC-077 inclou jobs SQLite i MySQL; la seva execució GitHub Actions encara no s'ha verificat.

## Estat

Codi preparat i provat localment en aquest perímetre, encara sense integrar a main ni desplegar. **SUPERADA PARCIALMENT** la nota inicial que deixava MySQL, dos workers i el consumidor d'alertes íntegrament pendents. Continuen separats: AEAT SOAP/certificat real, hosting/HTTP/HMAC/ACL/navegador, PRE/PROD, hash propi versionat de cua i decisions fiscals de correcció. No es modifica la confirmació UC-069, els gates 503 ni els rebuts monetaris UC-058. Servidor temporal aturat en acabar les proves; sense flag operatiu activat, correus reals, DDL al hosting, FTP o deploy.
