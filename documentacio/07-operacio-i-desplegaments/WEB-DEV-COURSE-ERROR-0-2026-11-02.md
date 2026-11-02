# WEB-DEV · «Error 0» en fitxes de curs — diagnòstic i compatibilitat PHP 8 (02/11/2026)

## Símptoma i límits de l'evidència

Després de corregir els incidents de log privat, packs relacionats i MySQL 1210
(PR #1462, #1464, #1465), la responsable observa «Error 0» en una fitxa de
curs a WEB-DEV. La URL exacta que ha fallat en aquest nou intent no ha estat
confirmada; les dues fitxes de control de l'incident són:

- `/cursos/acompanyar-infants-adolescents-perdues-dol`
- `/cursos/diversitat-linguistica-aula-adquisicio-catala-castella`

`web/public/ajax/mostrar_curs.php` capturava `Throwable` i cridava
`missatgeError($e->getCode())`. En PHP, `Error`, `TypeError` i moltes
excepcions no tenen un codi assignat, i per això mostrava `Error 0`. No
és un diagnòstic de MySQL i no prova una causa concreta.

No hi ha accés des del repositori al registre PHP ni a la BD del hosting.
No afirmar que l'error del servidor ha desaparegut fins a fer la prova HTTP.

## Primer control: fitxers físics (FTP)

Comprovar que les tres dependències noves de les PR precedents estan
físicament al lloc esperat, no només versionades al GitHub:

- `htdocs/app/inc/LegacyWebErrorLogger.php` (PR #1462)
- `htdocs/app/inc/PublicCourseRelatedPack.php` (PR #1464)
- `htdocs/app/inc/PublicCourseEditionLimit.php` (PR #1465)

Els `require_once` d'aquests fitxers fallen com a `Error` amb codi zero si
no s'han pujat. No crear aquestes classes dins de `htdocs/public/`.
`DocumentRoot = htdocs/public/` continua immutable.

L'inventari de staging `sif/config/pay-domain-deployment.json` inclou ara les
tres classes, i `web/tools/verify-web-dev-public-staging.cjs` les exigeix
explícitament. Aquest control protegeix els paquets futurs, però no acredita
que les còpies del servidor actual estiguin completes.

## Correcció en codi (només visualització i diagnòstics)

- `LegacyWebErrorLogger::recordThrowable()` conserva, en fitxer privat
  `htdocs/logsWeb/error-log-web.txt` quan es pugui escriure, la classe de
  l'excepció, codi, basename del fitxer, línia, SQLSTATE si escau i una
  descripció truncada. Si no es pot escriure, utilitza el log privat natiu
  de PHP/Apache. Mai ha de substituir l'excepció original.
- `public/ajax/mostrar_curs.php` registra en DEV amb la funció genèrica i
  mostra `WEB_COURSE_RUNTIME_ERROR` en comptes de l'ambigu `Error 0`.
  No publica els missatges SQL ni traces PHP a la pàgina.
- `Curs.php`, `Edicio.php`, `EdicioPack.php` i `Pack.php`: selectors de
  perfils, nivells o hores opcionals tenen comprovacions segures per PHP 8
  quan les col·leccions són nul·les (equivalent al comportament de
  `count(null)` en PHP 7).
- `Info.php`: inicialitza la llista temporal de docents, accepta absència
  de perfils de les edicions sense `TypeError` i converteix en codis de
  negoci existents (712) els nivells referenciats però inexistents.
  `Curs.php` distingeix nivells/temes inexistents (611/612) en lloc de
  produir un `ksort(null)`.

Això no inventa tutories, perfils ni edicions. Si falten relacions
obligatòries, els codis de negoci continuen vigents (p. ex. 708 per docent
no disponible); cal reconciliar `web_dev` amb `gestio` abans d'importar.

## Fitxers de la versió completa per pujar després del merge

Actualitzar sota `htdocs/` els següents fitxers de `web/` de la mateixa
revisió de `main`:

```text
app/Curs.php
app/Info.php
app/Edicio.php
app/EdicioPack.php
app/Pack.php
app/inc/LegacyWebErrorLogger.php
app/inc/PublicCourseRelatedPack.php
app/inc/PublicCourseEditionLimit.php
public/ajax/mostrar_curs.php
```

No publicar `tests/`, `database/`, `config/`, logs ni secrets. No activar
compres, Redsys o correus reals en aquesta validació.

## Consultes SQL només de lectura a `web_dev`

```sql
SELECT a.URL, a.ID AS ID_AMIGABLE, i.ID AS ID_INFO, i.CODI_CURS,
       i.ESTAT AS INFO_ESTAT,
       (SELECT COUNT(*) FROM curs AS c WHERE c.CURS=i.CODI_CURS) AS EDICIONS,
       (SELECT COUNT(*) FROM honoraris AS h
           WHERE h.CURS=i.CODI_CURS AND h.ESTAT=1 AND h.PERFIL='tutor'
       ) AS HONORARIS_TUTORS,
       (SELECT COUNT(*) FROM filtres AS f WHERE f.ID_INFO=i.ID) AS FILTRES
FROM amigable AS a
LEFT JOIN informacio AS i ON i.ID_AMIGABLE=a.ID
WHERE a.URL IN (
 '/cursos/acompanyar-infants-adolescents-perdues-dol',
 '/cursos/diversitat-linguistica-aula-adquisicio-catala-castella'
)
ORDER BY a.URL, i.ID;

SELECT a.URL, i.CODI_CURS, f.ID_NIVELL, f.ID_TEMA,
       f.ID_REL, f.ID_PACK_REL, f.DATAI, f.DATAF
FROM amigable AS a
JOIN informacio AS i ON i.ID_AMIGABLE=a.ID
LEFT JOIN filtres AS f ON f.ID_INFO=i.ID
WHERE a.URL IN (
 '/cursos/acompanyar-infants-adolescents-perdues-dol',
 '/cursos/diversitat-linguistica-aula-adquisicio-catala-castella'
)
ORDER BY a.URL, f.DATAI DESC;

SELECT TIPUS, VALOR, DATAI, DATAF
FROM params
WHERE TIPUS IN (
 'limit-editions', 'limit-editions-subv',
 'limit-filtre-info-packs', 'dies-inscriu-cursos'
)
ORDER BY TIPUS, DATAI DESC;
```

Aquestes consultes no modifiquen la BD. Si falta alguna taula, primer revisar
l'estat de la migració no fiscal; no donar una taula per existent sense prova.

## Com validar el proper error

1. Recarregar la fitxa en WEB-DEV. Si s'ha solucionat, comprovar també l'altra
   fitxa i un curs de control, amb capçalera/peu, edicions, docents i resum.
2. Si apareix `WEB_COURSE_RUNTIME_ERROR`, buscar a
   `htdocs/logsWeb/error-log-web.txt` la línia amb
   `WEB_COURSE_RENDER_FAILED`. Aquesta carpeta ha d'estar creada fora de
   `public/` i ser escrivible pel procés PHP, o bé cal consultar el log
   natiu PHP/Apache del hosting Comvive.
3. La línia privada ha de contenir `class=...`, `code=...`,
   `source=Fitxer.php:línia` i el fragment `message=...` (sense
   credencials). Aquest és el punt de diagnòstic, no el text públic.
4. Si és `TypeError`, reproduir-lo amb el mateix PHP i les dades de
   `web_dev`; si hi manquen registres, reconciliar-los amb la font
   `gestio`. No substituir dades sense confirmar-ne l'autoritat.
5. Verificar la funcionalitat de compra només en un circuit de proves
   separat i expressament autoritzat.

**Estat:** correccions PHP 8 i logging preparats en codi; HTTP, DB i FTP
pendents. No s'ha acreditat la causa exacta de l'Error 0 del hosting.
