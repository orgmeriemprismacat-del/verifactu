# DEC-UC008-2026-10-21-PREPSUBMIT — Custòdia durable d'ordres del panell

**ESTAT: PENDENT DE DECISIÓ. NO APROVADA. NO ACTIVAR.**  
Data de proposta: 21/10/2026. Autoritat: responsable del projecte.  
Abast: UC-008, UC-081, PAY/SIF. Font de codi: PR #1176 OPEN/DRAFT, no main.  
Governança: DEC-GOV-2026-10-11-01, AGENTS.md i registre-decisions.md.

## Defecte

Si un POST de mutació té un resultat de transport incert, el COMMIT pot ser real. La identificació pre-POST en sessionStorage desapareix en altres pestanyes o dispositius. Una lectura absent del journal no autoritza a generar una clau nova ni a reintentar.

## Proposta funcional OFF/DEV a validar

1. El gestor autenticat i amb CSRF vàlid envia una preparació durable abans de la mutació. Només guarda actor, incident, tipus d'acció, correlació, clau d'idempotència i hash SHA-256 del JSON. **No persisteix notes, evidències ni credencials**.
2. Una UNIQUE de BD impediria dues preparacions actives del mateix actor. Una mateixa clau i payload exacte es pot tornar a consultar; qualsevol col·lisió d'identitat, actor o hash retorna 409, independentment de la col·lació SQL.
3. En mode activat l'endpoint mutador exigeix la preparació corresponent; els mètodes de lifecycle i journal són els de UC-081, sense nous escriptors fiscals.
4. **Proposta futura NO APROVADA; SUPERADA COM A DESCRIPCIÓ DEL CODI ACTUAL:** un altre dispositiu consulta prepared_status. Fins disposar de prova atòmica del mateix payload pre-submit al journal, fins i tot una fila amb identitat exacta retorna REVIEW_REQUIRED i no escriu COMPLETED_AT. Només un contracte nou, aprovat i verificat, podria autoritzar reconciliació i READY. Ni clau exposada ni retry nou.
5. La via només s'habilitaria amb SIF_UC008_DURABLE_PREPARE_ENABLED igual a 1 i SIF_ENV dev/development. Absència de flag, esquema o entorn correcte és una barrera, no un bypass. **PRE/PROD resten no habilitables** en el prototip.

## DDL de revisió (TEXT PROPOSAT; PROHIBIT EXECUTAR)

```sql
CREATE TABLE sif_incident_command_prepare (
  ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ACTOR_ID VARBINARY(120) NOT NULL,
  INCIDENT_ID BIGINT UNSIGNED NOT NULL,
  ACTION_TYPE VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CORRELATION_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  IDEMPOTENCY_KEY VARBINARY(140) NOT NULL,
  PAYLOAD_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PREPARED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  DISPATCH_CLAIMED_AT DATETIME(6) NULL,
  COMPLETED_AT DATETIME(6) NULL,
  ACTIVE_ACTOR_HASH BINARY(32) GENERATED ALWAYS AS (
    CASE WHEN COMPLETED_AT IS NULL
      THEN UNHEX(SHA2(ACTOR_ID, 256)) ELSE NULL END
  ) STORED,
  PRIMARY KEY (ID),
  UNIQUE KEY uq_uc008_prepare_key (IDEMPOTENCY_KEY),
  UNIQUE KEY uq_uc008_active_actor (ACTIVE_ACTOR_HASH),
  KEY ix_uc008_prepare_actor_time (ACTOR_ID, PREPARED_AT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Aquesta proposta física NO s'ha executat, no és una migració aprovada i no certifica les taules reals. Cal revisar a MySQL 8 la generació/indexació, concurrència real, transaccions, consistència de journal, col·lacions i permisos.

## Alternatives i pendents d'aprovació

- Recuperació només administrativa sense ledger: menys complexa, no prova completitud si la identitat s'ha perdut.
- Custodiar payload xifrat per fer replay: requereix un contracte de protecció de dades i recuperació que no s'ha aprovat.
- Custodiar només identitat i hash: fail-closed, però una preparació sense POST queda bloquejada fins a un **procediment manual de revisió encara no definit**.

Cal decidir aquest procediment, política de retenció/purga i dades personals, model físic, tall de clients antics, rols, proves d'entorn, esquema INTRA/avisos #819 i autorització d'activació. Cap caducitat automàtica, backfill o retry amb clau nova. No inventar aprovació funcional, fiscal, de desplegament ni de DDL.

**Traçabilitat:** PR #1176, IncidentCommandPreparation.php, actions.php, index.php, app.js i runners offline de UC-008. DOCUMENTAT=proposta; IMPLEMENTAT=candidat en branca; PROVAT=simulació i controls parcials; MySQL/HTTP/E2E=NO EXECUTAT; DESPLEGAT=NO. UC-008 no està acabada operativament. Històric anterior SUPERAT PARCIALMENT només en els punts explícits, sense retirar-lo.


## Especificació provisional de seguretat additiva (21/10)

**No és una aprovació de la DEC ni del DDL.** Una correcció de codi a la mateixa candidata ha separat el bloqueig de recuperació del servidor (durableServerBlocked) dels marcadors temporals del navegador. Una ordre local confirmada al journal no pot alliberar una altra reserva de l'actor que segueix REVIEW_REQUIRED; un error posterior de consulta també restaura el bloqueig després d'un READY previ. No s'afegeix cap via de retry, cancel·lació o compensació sense aprovació expressa.

El preflight read-only sif/database/diagnostics/2026_10_21_uc008_durable_prepare_schema_readonly.sql només consulta metadades de information_schema de les taules involucrades, sense cap DDL/DML ni lectura de registres. Nou dossier d'evidència dirigit: documentacio/04-casos-us/UC-008/23-bloqueig-servidor-i-preflight-esquema-2026-10-21.md. Les verificacions V8 i PHP offline no es traslladen a una autorització d'entorn.


## Condició de seguretat d'entorn preparada (21/10)

A més de la flag DEV-only, les tres entrades del servei de preparació durable verifiquen el nom real de l'esquema de la connexió PDO amb SELECT DATABASE(). Només la coincidència exacta amb sif_dev permet l'operació; un error de lectura, una BD no seleccionada o una connexió accidental a factures/sif_pre produeix 503 i cap preparació/reconciliació. Aquest punt és un *control de seguretat del prototip*, no una autorització de DDL ni una aprovació del seu disseny funcional.

La prova FakePDO publicada cobreix cinc casos negatius nous (total 19/19 en PHP 8.4.24); no hi ha encara connexió real comprovada a MySQL 8, ni creació de la taula, ni activació. El model i els procediments de revisió continuen PENDENTS DE DECISIÓ.


## 21/10 — Bloqueig P1 addicional: equivalència del payload preparat versus journal

La inspecció dels blobs canònics revela una limitació de la prova intersessió: IncidentCommandPreparation guarda PAYLOAD_SHA256 del JSON HTTP d'entrada; IncidentActionRepository calcula PAYLOAD_HASH de la projecció de l'acció amb camps de lifecycle (estat, severitat, actor, evidència i, per tancaments, versió/criteri). **Aquests dos SHA-256 no són comparables directament**. La funció actual journalMatches valida exactament ACTOR_ID, ACTION_TYPE, CORRELATION_ID i IDEMPOTENCY_KEY i exigeix UUID_ACTION, però NO compara el contingut preparat amb el contingut executat.

**Conseqüència:** la presència d'una acció amb la mateixa identitat de journal demostra un registre amb aquella identitat, però encara no acredita per si sola que tot el payload JSON preparat fos executat exactament com s'esperava. El mode durable continua OFF i no s'autoritza l'acceptació d'aquesta recuperació per a una release.

**Decisió tècnica pendent de validar conjuntament amb el front #920 (no implementació competidora):** definir un hash o token de procedència compartit entre ordre pre-POST i fila immutable journal, amb binding del payload exacte, actor, correlació i idempotència, i persistir-lo *atòmicament* amb la mutació original. Cal precisar la compatibilitat de hashes antics i la recuperació del pre-submit sense resultat. No s'ha creat cap columna/migració i no s'ha modificat IncidentActionRepository ni IncidentLifecycleService. El criteri de GO exigeix proves que una acció amb **identitat igual però contingut diferent** NO pot fer passar la preparació a READY.

Aquest punt s'afegeix als bloquejos ja existents del model físic i procediment manual d'alliberament, MySQL/HTTP/PRE, rols i notificacions #819. La proposta de DEC continua NO APROVADA.


## Addenda de seguretat — implementació fail-closed (21/10/2026)

La proposta de reconciliar automàticament amb només la identitat del journal és **SUPERADA COM A CRITERI SEGUR**: el servei candidat retorna REVIEW_REQUIRED quan hi ha una reserva activa fins i tot si l'actor, l'acció, la clau, la correlació i el UUID_ACTION coincideixen. No actualitza COMPLETED_AT ni afirma que l'ordre original s'ha executat. L'equivalència de PAYLOAD_SHA256 del pre-submit i PAYLOAD_HASH del journal és **PENDENT DE DISSENY I APROVACIÓ** amb #920. El model proposat no ha estat migrat ni activat.


## Reserva existent no és autorització de segon dispatch (21/10)

**Regla de seguretat del prototip fail-closed, no aprovació d'activació:** el servidor pot identificar una reserva immutable duplicada per actor, clau i contingut, però aquesta resposta de lectura/reutilització no demostra si ja s'ha fet, s'està fent o encara no s'ha fet el POST mutador. El navegador actual només pot enviar la mutació després d'una preparació inequívocament nova amb prepared=true, reused=false i retry_authorized=false, tots booleans literals; qualsevol resposta dubtosa conserva el bloqueig. S'ha reproduït un error de la UI anterior que enviava el POST fins i tot amb reused=true. No reintentar automàticament, no alliberar la reserva.

**PENDENT DE DECISIÓ (no dissenyar per omissió):** la garantia server-side d'un únic dispatch per preparació requeriria un estat/claim atòmic compartit amb el cicle real, el journal i les sessions, acompanyat de proves de dues connexions MySQL i recuperació amb missatge HTTP perdut. El ledger actual únicament conserva reserva i hash HTTP; no demostra que un client maliciós no pugui reenviar directament el POST d'una reserva activa. El tractament de preparacions perdudes i la compatibilitat amb #920 segueixen sense acord. Aquesta addenda no aprova nous camps, escriptures ni migracions.

Proves del defecte JS: candidata actual 17/17 PASS, codi anterior 15 PASS / 2 FAIL amb els mateixos tests (tots en V8 simulat). Documentació: dossier UC-008/23. No GO, no flags, no DDL ni desplegament.


## 21/10 — Proposta provisional de claim d'un sol dispatch (NO APROVADA)

La lectura simple d'una reserva preparada no impedia que un client enviés repetidament la mateixa mutació. El control de la UI continua exigint un rebut nou (reused=false), però no és una garantia davant un client directe o dues peticions concurrents. **La mateixa #1176 incorpora, només en el prototip OFF/DEV, un claimDispatch que substitueix assertPrepared al controlador de les cinc mutacions.** Aquest mètode valida actor, rols, esquema efectiu sif_dev i identitat+hash original, després fa una sola UPDATE condicional que canvia DISPATCH_CLAIMED_AT de NULL a CURRENT_TIMESTAMP(6), sempre amb COMPLETED_AT IS NULL; si no s'actualitza exactament una fila, rebutja amb 409. L'UPDATE és un CAS proposat per a InnoDB però encara NO PROVAT sobre MySQL real.

**No confondre aquesta reserva amb una transacció conjunta del lifecycle:** l'UPDATE està pensat per confirmar-se abans de la transacció existent del journal/UC-081; si aquesta última falla o si es perd la resposta, el claim persisteix i l'ordre no es torna a emetre. Això preserva la garantia conservadora de no repetir un intent, però exigeix una recuperació/procediment manual aprovat per a ordres reclamades sense acció. El claim no escriu al journal, no esborra dades, no genera cap retry i no resol la manca de vincle criptogràfic compartit del payload.

**Model físic proposat, sense autorització ni execució:** s'ha afegit DISPATCH_CLAIMED_AT DATETIME(6) NULL al SQL orientatiu d'aquest document. No s'ha creat ni aplicat cap migració. Una taula antiga sense la columna falla tancada; no hi ha fallback d'esquema. La prova read-only d'information_schema inspecciona la columna sense fer DML. El requisit de release continua incloent validació real MySQL 8 amb dues connexions, unicitat d'actor, col·lacions, locks, rollback i interleaving de dos POST.

**Evidència disponible:** els tres blobs de servei/controlador/test nous s'han publicat byte-idèntics a la còpia local; PHP CLI 8.4.24, 3 lints PASS i el runner FakePDO amb **30/30 PASS**. No és una prova de MySQL, cap decisió aprovada ni autorització d'activació. L'arquitectura, la retenció i el tractament de reserves ja reclamades continuen PENDENTS DE DECISIÓ.

## Condició additiva de connexió abans del claim — 21/10

El prototip afegeix un guard al claim per confirmar l'autocommit *efectiu de la sessió MySQL*, no només el DSN o les opcions PDO. SELECT @@SESSION.autocommit ha de retornar 1 abans del CAS; 0, dades no reconegudes o consulta fallida bloquegen la mutació amb 503 i no consumeixen la reserva. La comprovació segueix el guard de transacció oberta i precedeix l'UPDATE. Hi ha tres proves noves amb FakePDO i una barrera estructural executable. **Això és codi provisional OFF/DEV, no una decisió aprovada ni una prova real d'InnoDB.** No s'ha modificat ni aplicat cap DDL. Es mantenen PENDENTS els requisits de retenció, manual review, atomicitat/payload #920, MySQL8 i PRE.

## 22/10 — Condició de seguretat sobre confirmacions PDO silencioses

El codi candidat de #1176 rebutja els mètodes PDO que tornen false en lloc de llançar una excepció. No es pot reconèixer una reserva com a PREPARED sense un INSERT acreditat amb exactament una fila; tampoc considerar READY una consulta d'estat que no s'ha executat correctament. Els errors de lectura de journal o clau d'idempotència són indisponibilitat, no pas absència de dades. Aquesta és una condició conservadora de seguretat del prototip, **no una aprovació de la DEC ni de les noves estructures SQL**. Hi ha vuit regressions FakePDO versionades pendents d'execució nativa en checkout integral; el codi roman OFF/DEV i NO-GO.
