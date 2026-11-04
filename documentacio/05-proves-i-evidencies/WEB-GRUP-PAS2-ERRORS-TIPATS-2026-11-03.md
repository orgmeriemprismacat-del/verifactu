# WEB-DEV · Error no classificat al pas 2 del descompte per grup

Data: 03/11/2026. Àmbit: WEB / UC-118. Seguiment de #1474 i #1480.

## Símptoma comunicat

A `/descompte-curs-grup/acompanyar-infants-adolescents-perdues-dol`,
el navegador mostra «No s’ha pogut carregar el formulari del grup.
Revisa la disponibilitat del curs i les tarifes a WEB-DEV».

Aquesta frase és el fallback del client, **no evidència** de falta de dades
de cursos o tarifes a `web_dev`. La resposta pot ser:
- HTTP 200 amb HTML sense el marcador `grup-participant-count`.
- HTTP 409/503 amb error desconegut `UC118_GROUP_PREVIEW_FAILED`.
- Una resposta no identificada pel frontend.
Encara no s'ha llegit la resposta HTTP real ni el registre privat del servidor.

## Defectes comprovats al codi

1. `DescompteGrup::mostraFormulariInscripcionsGrup` feia `Numero($preu)`
   sense exigir una fila de `preu` vigent; un `NULL` podia provocar
   l'excepció numèrica 1010 no classificada. Ara es retorna explícitament
   `UC118_GROUP_BASE_PRICE_NOT_AVAILABLE`, sense inventar tarifa.
2. Les classes de la previsualització eren incloses **fora** del bloc
   `try/catch`. Un error en una dependència podia escapar del diagnòstic.
   Ara les inclusions es controlen dins del mateix bloc, amb buffer de sortida
   que es neteja en èxit i en error. Això impedeix que text incidental d'un
   include es converteixi en fals HTML 200 o impedeixi enviar el 409/503.
3. Els errors DB/PHP desconeguts s'agrupaven sota un sol codi no informatiu.
   Ara hi ha categories tipades i una referència curta a un log privat, sense
   exposar SQL, valors, noms de BD, traces o dades personals al navegador.

## Codis de diagnòstic

| Codi HTTP / header `X-Prisma-Group-Error` | Interpretació |
| --- | --- |
| 409 / `UC118_GROUP_BASE_PRICE_NOT_AVAILABLE` | No hi ha preu base vigent llegible per a l'edició |
| 409 / `UC118_GROUP_COURSE_NOT_AVAILABLE` | No s'ha trobat edició de curs oberta amb els filtres vigents |
| 409 / `UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS` | Trams absents o solapats |
| 503 / `UC118_GROUP_WEB_DB_TABLE_MISSING` | Taula absent; detall només en DEV |
| 503 / `UC118_GROUP_WEB_DB_COLUMN_MISSING` | Columna absent; detall només en DEV |
| 503 / `UC118_GROUP_WEB_DB_QUERY_FAILED` | Altres errors de consulta MySQL |
| 503 / `UC118_GROUP_WEB_DB_CONFIG_INVALID` | Configuració WEB_DB invàlida |
| 503 / `UC118_GROUP_PHP_RUNTIME_FAILURE` | Error intern d'execució PHP |
| 503 / `UC118_GROUP_PREVIEW_FAILED` | Excepció no classificada: cercar referència en log |

Si el frontend identifica un **HTTP 200 sense marcador**, indica un retorn
incompatible: comprovar si els fitxers JS/PHP del hosting coincideixen amb
`main` i consultar la resposta i els logs. No s'elimina mai el guard del
marcador `initialized=0` i no s'avança amb preus no verificats.

El backend també inclou `X-Prisma-Group-Trace` (12 dígits hexadecimals).
El log usa `UC118_GROUP_STEP2_TRACE=<referència>`. El logger existent prova
de desar la traça a `htdocs/app/logsWeb/error-log-web.txt` quan la
carpeta privada és escrivible; si no, deriva a `error_log` de PHP.
**Mai** posar aquests diagnòstics en una URL pública ni copiar credencials.
No cal compartir missatges SQL complets: el codi i la referència de la
capçalera són suficients per identificar el punt de ruptura.

## Fitxers de runtime per FTP

- `web/app/DescompteGrup.php` → `htdocs/app/DescompteGrup.php`.
- `web/public/ajax/mostrar_formulari_inscripcions_grup.php` →
  `htdocs/public/ajax/mostrar_formulari_inscripcions_grup.php`.
- `web/public/js1619773569/mostrarDescompteGrup.min.js` →
  `htdocs/public/js1619773569/mostrarDescompteGrup.min.js`.
- `web/public/pagina_descompte_grup.php` →
  `htdocs/public/pagina_descompte_grup.php`.

No copiar la carpeta `web/` completa; no desplegar SQL de diagnòstic com
migració ni canviar l'entorn de pagaments. Es conserva `SIF_ENV=development`.

## Reproducció segura després de pujar els quatre fitxers

1. Obrir la URL del curs en finestra privada.
2. DevTools → Network → filtre `mostrar_formulari_inscripcions_grup.php`
   (és un **POST**, no executar-lo manualment repetidament si s'ha passat
   de la previsualització).
3. Llegir status HTTP i capçaleres `X-Prisma-Group-Error` i
   `X-Prisma-Group-Trace`. Verificar a Response que en HTTP 200 només
   es considera vàlid el marcador `initialized=0`.
4. Si falta tarifa base/edició, executar a `web_dev` el diagnòstic
   de només lectura
   `web/database/diagnostics/web_dev_group_course_step2_readonly_2026_11_03.sql`
   i contrastar `amigable`, `informacio`, `curs`, `preu`,
   `descomptes_grup` i `params`. Mai inventar imports per desbloquejar.
5. Si falta un fitxer PHP, revisar dependències i versió en `htdocs/app`.
6. Si hi ha error no classificat, cercar la referència del header al
   registre privat. Amb això es pot identificar la línia i decidir una
   correcció de codi o la migració de dades corresponent.

## Verificació / estats

- Contractes estàtics i simulacions V8 de categories frontend: comprovats
  durant la revisió, sense xarxa.
- Test de regressió versionat:
  `node web/tests/public_group_step2_typed_errors_no_db.cjs`.
- PHP lint complet, Node suite sobre checkout íntegre, MySQL WEB-DEV,
  petició HTTP real, navegació i FTP: **NO EXECUTATS/NO VERIFICATS**.
- Canvi de regles comercials/fiscals, pagaments, RedSys, SIF, SMTP i flags:
  **CAP**. No autoritza activar pagaments.
