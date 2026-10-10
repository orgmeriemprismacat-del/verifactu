# UC-108 · Inventari executable read-only de l'esquema MySQL legacy

Data: 09/10/2026. Branca: `audit/uc-108-legacy-schema-readiness-2026-10-09`.
**Estat: candidat provat en local amb metadades simulades; cap lectura real de BD executada. NO-GO d'alta HTTP/DB.**

## 1. Motivació i procedència

Les PR #291/#310/#319/#336 i #355 ja han separat validació, frontend, parser, lock i transacció, i corregit el contracte real de ruta `/tastets/{slug}`. **No** existeix en el repositori un DDL verificat de `inscripcions_reptes`, `reptes`, `amigable`, `mailing` i `params` amb els índexs efectius, la semàntica d'INSC_CURS i el tipus de DATA_INSC.

No és segur escriure SQL mutador ni assumir unicitat amb només `GET_LOCK`: els altres writers originals potser no cooperen i la normalització de NIF/NIE difereix de les files històriques. El handler desenvolupat a `codi-drive/web-actual/ajax/enviarInscripcioTastet.php` continua NO-GO per B01/B03/B04/B05.

## 2. Implementació aïllada

- `web/Uc108LegacySchemaReadiness.php`: analitza tres conjunts de metadades (TABLES, COLUMNS, STATISTICS) i retorna un informe estructurat. Sense SQL ni efectes. Detecta taules i columnes absents, engine no InnoDB de `inscripcions_reptes`, possibles tipus inadequats de `DATA_INSC` i `USUARI_MDL`, i manca d'índex únic cru candidat `(CURS,DNI)` o `(CURS,DNI,INSC_CURS)`.
- `web/tools/uc108_schema_inventory.php`: **només CLI**, exigeix `UC108_SCHEMA_ACK=READ_ONLY` i credencials per variables d'entorn. Fa **exclusivament tres SELECT de metadades INFORMATION_SCHEMA**. No consulta files d'alumnes, no retorna DNI ni correus, no fa UPDATE/INSERT/DDL, i no imprimeix errors de PDO que exposin detalls de connexió.
- El resultat inclou sempre `status: NO_GO`; `schemaChecksPassed: true` vol dir exclusivament que les comprovacions estructurals estan superades, mai que el flux d'alta sigui apte per a producció.
- Cap configuració de connexió s'ha afegit al repositori. No es fan canvis a `original/`, `codi-drive/` ni `sif/`.

## 3. Proves executades localment (PHP 8.4.24)

| Fitxer | SHA Git blob idèntic al publicat | Prova |
|---|---|---|
| `web/Uc108LegacySchemaReadiness.php` | `b93f51a416f1f1831a58aa8de291ef18d4ca7260` | `php -l` OK |
| `web/tools/uc108_schema_inventory.php` | `bb4e8bf6db219ef27c31ccbfeae196cdf59ce193` | `php -l` OK; sense ACK exit 2; sense configuració exit 2 |
| `web/tests/uc108_schema_readiness_test.php` | `166fc86fd3246a80d6aeab1a381b744fc1ba09f1` | `php -l` OK i **13/13 PASS** |

Casos provats: schema complet sintètic sense autoritzar cutover, altres writers pendents, identitat personal fora de la sortida, taula/camp absents, motor MyISAM, DATA_INSC de tipus TIME, USUARI_MDL numèric, manca d'índex únic, metadades d'índex incompletes i índex prefixat. Aquests són tests de metadades simulades, no proves sobre cap BD real.

## 4. Com obtenir evidència en un MySQL CONTROLAT (no producció)

Executar des d'un checkout privat segur amb **usuari MySQL de només lectura** i variables d'entorn injectades fora de la shell history. No enganxar les credencials a GitHub, Trello, xats o logs.

```bash
export UC108_SCHEMA_ACK=READ_ONLY
# Definir fora del repositori i amb el gestor de secrets:
# UC108_SCHEMA_DSN=mysql:host=HOST;dbname=DB;port=3306;charset=utf8mb4
# UC108_SCHEMA_USER=USUARI_NOMES_LECTURA
# UC108_SCHEMA_PASS=(secret)
php web/tools/uc108_schema_inventory.php > uc108_schema_evidence.json
php web/tests/uc108_schema_readiness_test.php
```

Després d'obtenir l'informe, **anotar només les metadades estructurals, els tipus i els noms d'índex** i etiquetar la seva procedència, DB i moment de consulta. No copiar credencials ni dades d'alumnes. La lectura de dades i les proves de duplicats requeriran un procediment separat sobre dades sintètiques/controlades.

## 5. UML i gate final (encara pendent)

```mermaid
sequenceDiagram
  participant CLI as Inventari CLI
  participant MY as MySQL controlat
  participant A as Uc108LegacySchemaReadiness
  CLI->>MY: SELECT INFORMATION_SCHEMA.TABLES
  CLI->>MY: SELECT INFORMATION_SCHEMA.COLUMNS
  CLI->>MY: SELECT INFORMATION_SCHEMA.STATISTICS
  MY-->>CLI: Engine, tipus, índexs (sense files personals)
  CLI->>A: evaluate(metadata)
  A-->>CLI: NO_GO + issues + pendingExternal
  Note over CLI,A: Mai activa endpoints ni fa INSERT
```

**Propera passa real després de l'informe:** validar esquemes i valors d'INSC_CURS, verificar writers legacy, decidir restricció normalitzada, implementar SQL adapter dins de `Uc108AtomicEnrollment`, provar simultaneïtat MySQL i outbox; després confirmació v2 i UC-125. Cap gate documental o unitari substitueix proves d'integració.


## Addenda 10/10/2026 — interpretació d'índex UNIQUE i nullabilitat

La regla anterior d'acceptar `UNIQUE(CURS,DNI,INSC_CURS)` com a índex cru candidat era massa permissiva: aquesta combinació admet una fila amb `INSC_CURS=0` i una altra amb `INSC_CURS=1`. L'avaluador corregit només considera candidat un índex global cru `UNIQUE(CURS,DNI)` complet, i marca explícitament els índexs limitats per estat. També exigeix `IS_NULLABLE=NO` a `CURS` i `DNI` (MySQL UNIQUE permet múltiples NULL). L'eina CLI continua sent read-only i el seu output sempre `NO_GO`. Regles, proves i decisions: fitxa 16. **No interpretar cap `schemaChecksPassed=true` com a garantia d'unicitat normalitzada ni cutover.**
