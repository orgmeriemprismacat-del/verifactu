# WEB-DEV · UC020b matrícula documental — MySQL 1062 (17/11/2026)

## Evidència real

`POST https://web-dev.prisma.cat/ajax/enviarInscripcio.php` retorna 503 el 17/11/2026 a les 00:03:09 UTC, amb capçalera `X-Prisma-UC020B-Reference: 2792cd90ea6dabc0`. El log Apache a les 01:03:09 CET mostra `UC020B_PENDING_FAILURE ref=2792cd90ea6dabc0 stage=PENDING_WRITER http=503 causes=UC020B_PENDING_DATABASE_UNAVAILABLE>PDO_MYSQL_1062`.

**Únic fet provat:** MySQL 1062 és una violació de clau UNIQUE. El writer té dues escriptures PDO dins la transacció: `INSERT inscripcions` i `INSERT uc020b_pending_enrollment_request`. El log antic no identifica quina; NO declarar matrícula duplicada, IDPAG collisionat o rebut anterior sense SQL read-only.

## Proposta de diagnòstic segur

La classe `web/app/inc/UC020bPendingEnrollmentWriter.php` separa un 1062 confirmat per fase `ENROLLMENT` i `RECEIPT` i només mostra un enum de clau restringit en el log privat existent: `PRIMARY_ID`, `IDPAG`, `REQUEST_HASH`, `ACADEMIC_KEY`, `ID_INSC`, `OTHER_UNIQUE` o `UNKNOWN_KEY`. Un 1062 esdevé 409 `REVIEW_REQUIRED`, NO una matrícula acceptada; cap INSERT de compensació, nou IDPAG, HTTP alternatiu, salt d'ID o escriptura d'estat. Per defecte, altres SQL/PDO errors continuen 503. La resposta pública roman genèrica i transmet una referència opaca. El text `Duplicate entry` (pot incloure DNI/correu) no es registra.

**Límit:** aquesta millora diagnostica i classifica; no resol automàticament l'estat físic ni acredita què va passar al primer POST. Cal verificar la dada, l'índex real i l'estat de la matrícula/rebut abans de cap recuperació.

## SQL de només lectura — executar a web_dev amb phpMyAdmin

```sql
SELECT TABLE_NAME, INDEX_NAME,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ', ') AS COLUMNES
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = 'web_dev'
  AND TABLE_NAME IN ('inscripcions','uc020b_pending_enrollment_request')
  AND NON_UNIQUE = 0
GROUP BY TABLE_NAME, INDEX_NAME
ORDER BY TABLE_NAME, INDEX_NAME;

SELECT s.LAST_IDPAG,
       (SELECT MAX(IDPAG) FROM inscripcions) AS MAX_IDPAG_INSCRIPCIONS,
       (SELECT MAX(IDPAG) FROM respGrups) AS MAX_IDPAG_GRUPS
FROM idpag_sequence s WHERE s.ID=1;

SELECT r.ID_INSC, r.CREATED_AT, i.IDPAG, i.CURS, i.ANY, i.MES,
       i.FRACCIONAT, i.VALID_DESC, i.`INSC CURS`
FROM uc020b_pending_enrollment_request r
LEFT JOIN inscripcions i ON i.ID = r.ID_INSC
WHERE r.CREATED_AT >= '2026-11-16 22:00:00'
  AND r.CREATED_AT < '2026-11-17 02:00:00'
ORDER BY r.CREATED_AT DESC
LIMIT 30;
```

Si la clau és `uq_uc020b_pending_academic`, comprovar existència i coherència del rebut acadèmic amb la matrícula original; no suprimir la UNIQUE. Si és una clau `IDPAG`, inspeccionar l'allocator i coexistència de writers; no incrementar manualment el comptador. Si és `PRIMARY` de `inscripcions`, revisar l'auto-increment físic i el tipus de clau, sense executar `ALTER TABLE` sense revisió. Les consultes de l'exemple no inclouen DNI, correu ni justificants, però els IDs interns són dades de gestió.

## Tests i deploy

- Prova preparada a `web/tests/uc020b_pending_enrollment_writer_fakepdo.php`: inserts 1062 amb claus known/other, rebuig 409, rollback de les dues taules i manteniment del 503 per altres PDO; sense dades reals.
- **No executat en MySQL8/HTTP/hosting.** Si es fusiona a main, cal pujar els fitxers WEB per FTP. No canvia PAY/SIF, taules, secrets ni flags.
- Recuperació posterior: mantenir token original, comprovar rebut i estat. No crear un token nou, matrícula, IDPAG, paga/factura o enviar correus fins a resoldre la procedència.

## Guard addicional de lectura abans de reservar IDPAG

La consulta acadèmica original només busca `inscripcions` amb `INSC CURS IN ('0','1')`; si una fila històrica té un estat diferent, podria no trobar-la malgrat l'existència del rebut UC020b amb `ACADEMIC_KEY` UNIQUE. Abans de fer `reserveIdPag()`, el writer nou consulta també `uc020b_pending_enrollment_request WHERE ACADEMIC_KEY=? FOR UPDATE` sota el mateix mutex, i envia un 409 de revisió sense cap nova escriptura si ja hi ha un rebut. **És una barrera conservadora**; no certifica que aquesta fos la causa del 1062 físic de l'incident. El FakePDO inclou la regressió d'un rebut acadèmic existent amb matrícula antiga no identificada pel filtre ordinari.

## Revisió tècnica abans de la integració

- **17/17 comprovacions estàtiques PASS** de cablejat de les dues insercions, normalització de PDO 1062, el nou guard per `ACADEMIC_KEY`, rollback, manteniment de `PENDING_SIF`, resposta pública neutra, i assercions FakePDO preparades.
- **PHP CLI 8.4.24, prova aïllada del mètode classificador:** `php -l` PASS i **7/7 comportaments PASS** (PRIMARY, IDPAG, REQUEST_HASH, ACADEMIC_KEY, ID_INSC, OTHER_UNIQUE i error no-1062). No és un lint/executació completa del writer o de la suite FakePDO a GitHub.
- **Precisió sobre IDPAG:** si el 1062 és al primer INSERT, l'allocator independent pot haver reservat un IDPAG abans del rollback de negoci. Això pot deixar un salt legítim de numeració. La correcció no torna a reservar un ID addicional durant la gestió de l'error, però tampoc reutilitza el reservat.
- **No acredita la causa física:** el 1062 original pot ser un índex d'`inscripcions` o un dels tres del rebut; l'accés MySQL8 real, els logs postdesplegament i la conciliació continuen pendents.
