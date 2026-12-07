# WEB-DEV · errors 1212 i 2624 en dues fitxes de curs (02/11/2026)

## Incidència

- `/cursos/acompanyar-infants-adolescents-perdues-dol`: el navegador mostra **Error 1212**.
- `/cursos/diversitat-linguistica-aula-adquisicio-catala-castella`: mostra **Error 2624**.

El codi `1212` no apareix com a excepció de negoci en `Info.php`, `Curs.php`, `Pack.php` ni `InfoPack.php`. No pressuposem el seu origen: pot venir d'una dependència, d'un error MySQL (amb el mateix número) o d'una versió de servidor divergent. Necessitem classe, arxiu, línia i, si escau, SQLSTATE.

`2624` es llença a `Pack.php` (i `InfoPack.php`) quan una edició de pack no té la inscripció oberta. La fitxa de curs crea packs opcionals a `Info.php` a partir de `filtres.ID_REL` i `filtres.ID_PACK_REL`, i fins ara propagava aquella excepció.

## Correcció proposada (només vista de curs)

- `app/inc/PublicCourseRelatedPack.php` recull únicament `Exception` amb codi exacte `2624` i omet el pack opcional no disponible. Conserva la resta d'excepcions, inclòs `1212`.
- `app/Info.php` aplica aquesta política només als dos llistats de relacionats, amb arrays inicialitzats a buit. No altera els criteris d'obertura, els packs directes, els imports, les inscripcions ni PAY/SIF.
- `public/ajax/mostrar_curs.php` amplia el diagnòstic privat exclusiu de DEV amb `source=Fitxer.php:línia` i `sqlstate=` per a excepcions MySQL. Continua retornant el codi original al navegador.
- `tests/public_course_related_pack_no_db_test.php` comprova que `2624` s'omet, que `1212` i altres errors es propaguen, i que els dos llistats estan connectats a la política.

Aquest canvi no implica que totes les referències migrades siguin correctes. Les dades de `params`, `filtres`, `info_pack`, `packs`, `curs`, `aula`, `rel_cuho` i `honoraris` segueixen sent fonts a verificar.

## Diagnòstic de dades: SQL estrictament de lectura a `web_dev`

```sql
SELECT a.URL, a.ID AS ID_AMIGABLE, i.ID AS ID_INFO, i.CODI_CURS,
       i.ESTAT AS INFO_ESTAT,
       (SELECT COUNT(*) FROM curs c WHERE c.CURS = i.CODI_CURS) AS EDICIONS,
       (SELECT COUNT(*) FROM filtres f WHERE f.ID_INFO = i.ID) AS FILTRES
FROM amigable AS a
LEFT JOIN informacio AS i ON i.ID_AMIGABLE = a.ID
WHERE a.URL IN (
  '/cursos/acompanyar-infants-adolescents-perdues-dol',
  '/cursos/diversitat-linguistica-aula-adquisicio-catala-castella'
)
ORDER BY a.URL, i.ID;

SELECT a.URL, i.ID AS ID_INFO, i.CODI_CURS,
       f.ID_NIVELL, f.ID_REL, f.ID_PACK_REL, f.DATAI, f.DATAF
FROM amigable AS a
JOIN informacio AS i ON i.ID_AMIGABLE = a.ID
LEFT JOIN filtres AS f ON f.ID_INFO = i.ID
WHERE a.URL IN (
  '/cursos/acompanyar-infants-adolescents-perdues-dol',
  '/cursos/diversitat-linguistica-aula-adquisicio-catala-castella'
)
ORDER BY a.URL, f.DATAI DESC;

SELECT TIPUS, VALOR, DATAI, DATAF
FROM params
WHERE TIPUS IN (
  'dies-inscriu-cursos','limit-filtre-info-packs',
  'limit-editions','limit-editions-subv'
)
ORDER BY TIPUS, DATAI DESC;

SELECT a.URL AS CURS_URL, ip.ID_PACK, ip.ESTAT AS PACK_ESTAT,
       ip.TITOL AS PACK_TITOL, p.ID_CURS, p.PUBLIC AS PACK_PUBLIC,
       c.CURS, c.HORES, c.DATAI, c.ESTAT AS EDICIO_ESTAT,
       c.PUBLIC AS EDICIO_PUBLIC
FROM amigable AS a
JOIN informacio AS i ON i.ID_AMIGABLE = a.ID
JOIN filtres AS f ON f.ID_INFO = i.ID
JOIN info_pack AS ip
  ON FIND_IN_SET(CAST(ip.ID_PACK AS CHAR),
       REPLACE(COALESCE(f.ID_PACK_REL, ''), '|', ',')) > 0
JOIN packs AS p ON p.ID_PACK = ip.ID_PACK
JOIN curs AS c ON c.ID_CURS = p.ID_CURS
WHERE a.URL IN (
  '/cursos/acompanyar-infants-adolescents-perdues-dol',
  '/cursos/diversitat-linguistica-aula-adquisicio-catala-castella'
)
ORDER BY a.URL, ip.ID_PACK, c.DATAI;

SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'amigable', 'informacio', 'curs', 'filtres', 'info_pack',
    'packs', 'params', 'aula', 'rel_cuho', 'honoraris',
    'preu', 'imatges', 'personal'
  )
ORDER BY TABLE_NAME;
```

Les consultes anteriors són de diagnòstic i no comporten correccions de dades. No tocar dates ni marcar inscripcions obertes per eludir el codi `2624`.

## Validació i FTP WEB-DEV

1. Confirmar que PHP usa `SIF_ENV=development` i `WEB_DB_NAME=web_dev`; els secrets no van a Git.
2. Pujar sota `htdocs/`: `app/inc/PublicCourseRelatedPack.php`, `app/Info.php`, `public/ajax/mostrar_curs.php`. `DocumentRoot` continua sent `htdocs/public/`.
3. Provar les dues URL i un curs de control. No provar compres ni activar passarel·les per aquesta incidència.
4. Si `1212` persisteix, buscar `WEB_COURSE_RENDER_FAILED` als logs privats de PHP/Apache. Amb `source=...`, `code=1212` i `sqlstate` es podrà distingir el productor real.
5. Revisar els resultats SQL i comprovar que els packs amb edicions tancades no es mostren com disponibles.

**Estat:** codi de correcció de la vista preparat; diagnòstic del 1212, validació HTTP/BD/FTP i acceptació funcional pendents.
