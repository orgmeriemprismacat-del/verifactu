# WEB-DEV · Modal d'error en inicialitzar el grup (03/11/2026)

## Evidència i límits
Captura comunicada: un cop aplicat el bootstrap de la PR #1474, a
`/descompte-curs-grup/acompanyar-infants-adolescents-perdues-dol` el navegador
mostra «No s’ha pogut iniciar el formulari del grup. Conserva aquesta pestanya…».

**Causa del modal comprovada en codi:** el JS exigeix el marcador d'autoritat
`<input type='hidden' id='grup-participant-count' data-state='initialized' value='0'>`.
El renderer `DescompteGrup::mostraFormulariInscripcionsGrup` sí l'emet si acaba.
En canvi, `public/ajax/mostrar_formulari_inscripcions_grup.php` capturava
**qualsevol** excepció i retornava `missatgeError` amb HTTP 200, sense el
marcador. El JS perdia el tipus/codi real de l'error. Això és reproduïble
estàticament, però **no identifica** l'excepció concreta ocorreguda en hosting.

**Altres defectes deterministes:** el llistat grup/selector i la cerca d'edició
combinaven `DATE_ADD(DATAI, INTERVAL ? DAY)` amb `DATAI+8`,
`DATAI+?` i `DATEDIFF(DATAI + ?,CURRENT_DATE)`. Aritmètica numèrica
sobre un camp DATE no significa afegir dies calendari, i pot classificar
incorrectament les dates al voltant de canvis de mes. S'unifica l'operació
en `DATE_ADD`, preservant els mateixos terminis contractuals.

## Canvis de codi

- `web/app/DescompteGrup.php`: dates del selector, portada i edicions
  amb `DATE_ADD`, sense modificar els terminis ni els trams de descompte.
- `web/public/ajax/mostrar_formulari_inscripcions_grup.php`: errors de
  pas 2 amb HTTP 409 o 503 i capçalera `X-Prisma-Group-Error`;
  mai error HTML disfressat d'èxit. Missatges públics d'una llista tancada,
  detall tècnic exclusivament en `error_log` privat. Es descarta
  qualsevol sessió anterior si falla la reinicialització.
- `web/public/js1619773569/mostrarDescompteGrup.min.js`: error llegible
  de curs/edició, tarifa o sessió en lloc del genèric, amb codis allowlist.
  Es manté la condició estricta del marcador `initialized=0`.
- `web/public/pagina_descompte_grup.php`: versió d'asset nova per evitar
  conservar el JS anterior a la memòria cau.

No s'ha modificat ni bypassat cap CSRF, GET→POST d'acceptació, cita UC091,
resolució econòmica, idempotència, SMS/SMTP, SIF o Redsys.

## Proves i verificacions

- `node web/tests/public_group_step2_failures_no_db.cjs`: contractes
  estats HTTP, renderitzat, anti-leak, dates i cinc errors simulats,
  sense dades personals o xarxa.
- `node web/tests/public_group_direct_bootstrap_no_db.cjs`: actualització
  de versió de l'asset; conserva el bootstrap canònic de sessió per slug.
- Validació efectiva MySQL8 / PHP hosting / HTTP / E2E / preus reals: **pendent**.
- L'error concret del servidor encara es desconeix; no afirmar que les
  taules o preus existeixen sense consultar `web_dev`.

## Diagnòstic per l'operadora WEB-DEV

1. Transferir els quatre fitxers de runtime llistats a l'apartat anterior,
   segons la separació `htdocs/public` / `htdocs/app`.
2. Obrir la URL informada amb DevTools > Network i revisar la resposta al
   POST `/ajax/mostrar_formulari_inscripcions_grup.php`. HTTP 200 només és
   correcte si inclou exactament el marcador `data-state='initialized'`
   amb `value='0'`; en cas contrari, HTTP 409/503 i
   `X-Prisma-Group-Error` haurien de donar la categoria.
3. Si retorna `UC118_GROUP_COURSE_NOT_AVAILABLE`, comprovar cursos,
   dates, publicació i `params`. Si retorna
   `UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS`, comprovar l'ID_PREU,
   la vigència, els solapaments i l'abast CURS/MES de les tarifes. Si
   retorna `UC118_GROUP_PREVIEW_FAILED`, mirar el log PHP privat.
4. Executar només en `web_dev` la consulta
   `web/database/diagnostics/web_dev_group_course_step2_readonly_2026_11_03.sql`
   (no és una migració i no modifica registres).
5. No introduir preus sintètics, no fer fallback a descomptes genèrics i
   no aprovar cap càrrec fins a validar les dades reals i els guards.

**Estats:** documentat i codi preparat en PR; HTTP/BD/FTP no verificats.
La fusió del codi no autoritza l'activació del cobrament ni modifica
l'estat d'evidències ajornades de la UC-118 (#1368).
