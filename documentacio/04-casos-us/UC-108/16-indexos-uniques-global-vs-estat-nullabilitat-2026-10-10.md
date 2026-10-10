# UC-108 — Auditoria d'índexs: unicitat global, estats i valors NULL

**Data:** 10/10/2026 · **Branca:** `fix/uc-108-schema-unique-status-nullable-2026-10-10`  
**Àmbit:** consulta de metadades de l'esquema legacy, sense dades d'alumnes ni SQL mutador. **NO-GO**.

## 1. Troballa contrastada al codi

A `web/Uc108LegacySchemaReadiness.php` el criteri anterior acceptava com a índex únic candidat tant `UNIQUE(CURS,DNI)` com `UNIQUE(CURS,DNI,INSC_CURS)`. L'últim és només **únic per estat**: una mateixa persona es pot trobar una vegada amb `INSC_CURS=0` i una altra amb `INSC_CURS=1` per al mateix curs. El read model de la UC-108 considera aquesta situació amb dues files com a `REVIEW_MULTIPLE_REGISTRATIONS`, no una alta nova.

A més, a MySQL un índex `UNIQUE` permet múltiples valors `NULL` a les columnes indexades. Si `CURS` o `DNI` admeten NULL, ni tan sols `UNIQUE(CURS,DNI)` és garantia global d'unicitat d'identitat. Les metadades d'`INFORMATION_SCHEMA.COLUMNS` ja ofereixen `IS_NULLABLE`, però l'avaluador original no el comprova.

## 2. Correcció de l'inventari

El resultat conserva `status=NO_GO` per construcció. Ara diferencia:

| Metadada real | Tractament corregit |
|---|---|
| `UNIQUE(CURS,DNI)` complet, sense índex prefixat i columnes `NOT NULL` | `hasRawUniqueIndexCandidate=true`; només és unicitat **crua** |
| `UNIQUE(CURS,DNI,INSC_CURS)` sense índex global | `hasStateScopedUniqueIndex=true`; errors `STATE_SCOPED_UNIQUENESS_ONLY` i `NO_SUPPORTED_UNIQUE_COURSE_DOCUMENT_INDEX` |
| `CURS` o `DNI` amb `IS_NULLABLE=YES` | `NULLABLE_IDENTITY_COLUMN:inscripcions_reptes.<camp>`; impedeix superar checks estructurals |
| Metadades de `IS_NULLABLE` inexistents/desconegudes | `UNKNOWN_IDENTITY_NULLABILITY:inscripcions_reptes.<camp>`; resultat fail-closed |
| Índex prefixat, fila d'índex incompleta, `SEQ_IN_INDEX` no contigu o duplicat | No es considera índex global complet |
| Índex cru global i índex limitat per estat simultanis | Distingeix tots dos fets; no atribueix unicitat normalitzada |

Nous camps dins de `facts`: `hasStateScopedUniqueIndex`, `rawCourseDocumentUniqueIndexPresent`, `identityColumnsNullable` i `identityColumnsNullabilityUnknown`. `hasRawUniqueIndexCandidate` queda reservat per a l'índex global cru complet amb nul·labilitat coneguda i negativa. El test d'esquema existent s'actualitza per no usar el fals positiu com a exemple d'estructura completa.

**Cap índex cru és garantia de normalització**. Documents `12345678Z`, `12.345.678-Z` i altres formes poden ser diferents per a un índex únic sobre `DNI`, tot i que el read model els normalitzi en la consulta. També resten sense verificar collations, truncament, altres writers i semàntica de baixa.

## 3. Evidències locals i límits

- `web/Uc108LegacySchemaReadiness.php` actualitzat: lògicament aïllat, sense dependències de MySQL ni efectes.
- `web/tests/uc108_schema_readiness_test.php` actualitzat amb **26 comprovacions** sobre metadades artificials: `UNIQUE(CURS,DNI)`, `UNIQUE(CURS,DNI,INSC_CURS)`, camps NULL, metadades desconegudes, índexs parcials/malformats, motor MyISAM, tipus inesperats, taules i camps absents i informes sempre `NO_GO`.
- Prova local PHP 8.4: **26/26 PASS** amb una reconstrucció funcional del canvi. Les versions publicades a la branca s'han de verificar de nou en CI; no consta execució MySQL real.
- El runner backend UC-108 ja invoca la suite de schema; no cal crear un workflow duplicat ni alterar el CLI `web/tools/uc108_schema_inventory.php`.
- El CLI d'inventari consulta únicament `INFORMATION_SCHEMA.TABLES`, `COLUMNS` (inclòs `IS_NULLABLE`) i `STATISTICS` (inclòs `SEQ_IN_INDEX`/`SUB_PART`) sense SELECT sobre dades personals. Només funciona amb `UC108_SCHEMA_ACK=READ_ONLY` i un usuari controlat.

## 4. Diagrama de decisió

```mermaid
flowchart TD
    A[INFORMATION_SCHEMA sobre MySQL controlat] --> B{CURS i DNI presents i NOT NULL?}
    B -->|No o desconegut| C[Issue nullable/unknown i NO-GO]
    B -->|Sí| D{UNIQUE global exacta CURS + DNI?}
    D -->|Sí| E[Unicitat crua candidata; NO-GO encara]
    D -->|No| F{Hi ha UNIQUE CURS + DNI + INSC_CURS?}
    F -->|Sí| G[Unicitat limitada per estat; issue i NO-GO]
    F -->|No| H[Sense índex suportat; issue i NO-GO]
    E --> I[Validar normalització, writers, dades i concurrència real]
```

## 5. Pendents per decidir DDL / INSERT

Cal obtenir la sortida real de `web/tools/uc108_schema_inventory.php` en desenvolupament/test/preproducció, associada al nom de la BD i data però sense credencials. A partir d'aquesta evidència, decidir per separat: unicitat normalitzada, compatibilitat amb baixes `INSC_CURS=0`, índex canònic i migracions reversibles, integració amb altres writers, outbox durable i proves de concurrència amb dues sessions reals. **No aplicar un `ALTER TABLE` directament a partir d'aquesta auditoria.** Les eines i documents no activen el handler ni cap alta.
