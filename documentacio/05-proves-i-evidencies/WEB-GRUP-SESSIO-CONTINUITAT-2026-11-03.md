# WEB-DEV / UC-118 · «Sessió de grup no disponible» en avançar al formulari

Data de la incidència: 03/11/2026.
URL informada: `/descompte-curs-grup/acompanyar-infants-adolescents-perdues-dol`.
Canvi de tarifes: **cap** en aquesta reparació; la responsable indica que ja ha
actualitzat per separat el mínim de participants del tram 70 €.

## Diagnòstic de codi font

L'error literal «Sessió de grup no disponible.» prové de dos endpoints POST:
- `web/public/ajax/mostrar_formulari_dades_contacte.php` (pas 3).
- `web/public/ajax/mostra_dades_curs_i_grup.php` (pas 4).

En tots dos, el token CSRF es verifica **abans** de deserialitzar
`$_SESSION['descompteGrup']`. Per tant, quan s'obté aquest error concret
el servidor ha acceptat el control CSRF, però no disposa d'un objecte
`DescompteGrup` vàlid. No és una prova que el navegador no tingui cookies.

**Defecte de procedència confirmat:** l'endpoint GET de cerca de cursos
`web/public/ajax/mosrar_cursos_descompte_grup.php` escrivia a la
mateixa clau `$_SESSION['descompteGrup']` un objecte acabat de crear
només per mostrar cursos. Una consulta tardana podia sobreescriure la
sessió comercial inicialitzada en el pas 2. En aquesta correcció, aquest
GET passa a ser estrictament de consulta i no inicia ni modifica sessió.
No es pot afirmar que aquesta fos l'única causa al hosting sense una
captura de Network/session i les respostes reals.

## Canvis selectius

- `mostrar_formulari_inscripcions_grup.php`: després de construir i
  serialitzar el grup al pas 2, es fa `session_write_close()` abans de
  retornar el marcador `initialized=0`. Una fallada de persistència
  retorna 503 i `UC118_GROUP_SESSION_SAVE_FAILED`, no fals èxit.
- `mostrar_formulari_dades_contacte.php` i
  `mostra_dades_curs_i_grup.php`: absència de sessió de grup =
  409 `UC118_GROUP_SESSION_MISSING`; objecte no vàlid o
  deserialització fallida = 409 `UC118_GROUP_SESSION_INVALID`.
  Es conserva el control `Uc118GroupFormTransport::authorizePreview`
  POST/CSRF/origen abans de mirar la sessió comercial.
- `mostrarDescompteGrup.min.js`: a pas 3/4, les respostes tipades
  recuperen visibilitat i ofereixen tornar a començar només amb un clic
  explícit. No es reconstrueix ni s'envia cap inscripció automàticament;
  s'avisa que les dades introduïdes s'han de conservar abans de reiniciar.
- `pagina_descompte_grup.php`: nova versió d'asset per evitar el
  JavaScript antic en memòria cau.

La correcció no toca quotes acceptades, pagaments, IDPAG, SMTP,
emissió fiscal, SIF, Redsys, ni altera els preus 76/70 de l'ID_PREU=4.
No s'introdueix recuperació que reconstrueixi una sessió perduda a partir
de camps del navegador. Continua prohibit auto-reintentar un POST d'alta
si l'estat és incert.

## Proves

- `web/tests/uc118_group_session_continuity_no_db.cjs`: comprova el
  GET sense mutació de sessió, l'escriptura del pas 2 abans de l'HTML,
  409 tipats del pas 3/4, manteniment del CSRF i simulació de l'UI de
  recuperació sense cap enviament de dades.
- Actualitzats els tests del bootstrap direct-entry i del pas 2 a la
  nova versió de l'asset JS.
- Realitzades comprovacions estàtiques sobre els fitxers de GitHub
  i simulacions JS amb resultat correcte durant l'edició.
- **No executats** PHP HTTP/MySQL8 del servidor, sessió real del hosting,
  navegació de Chrome, SMTP, pagaments ni suite Node completa.
  La prova funcional d'entorn continua pendent (#1368).

## FTP selectiu a WEB-DEV

1. `web/public/ajax/mosrar_cursos_descompte_grup.php` →
   `htdocs/public/ajax/mosrar_cursos_descompte_grup.php`
2. `web/public/ajax/mostrar_formulari_inscripcions_grup.php` →
   `htdocs/public/ajax/mostrar_formulari_inscripcions_grup.php`
3. `web/public/ajax/mostrar_formulari_dades_contacte.php` →
   `htdocs/public/ajax/mostrar_formulari_dades_contacte.php`
4. `web/public/ajax/mostra_dades_curs_i_grup.php` →
   `htdocs/public/ajax/mostra_dades_curs_i_grup.php`
5. `web/public/js1619773569/mostrarDescompteGrup.min.js` →
   `htdocs/public/js1619773569/mostrarDescompteGrup.min.js`
6. `web/public/pagina_descompte_grup.php` →
   `htdocs/public/pagina_descompte_grup.php`

Repetir la navegació en una pestanya privada i mirar a Chrome DevTools
els POST a `mostrar_formulari_inscripcions_grup.php`,
`mostrar_formulari_dades_contacte.php` i
`mostra_dades_curs_i_grup.php` per ordre. No compartir contingut de
dades personals de requests/responses.

Si després del FTP persisteix un 409, llegir només el valor de
`X-Prisma-Group-Error`. Si és `UC118_GROUP_SESSION_MISSING`,
verificar que el servidor accepta `session_write_close()`, el
`session.save_path` és escrivible i tots els PHP serveixen la mateixa
sessió/cookie. Si és `UC118_GROUP_SESSION_INVALID`, investigar la
serialització/classe carregada i la versió dels fitxers desplegats.
Si hi ha un 403, revisar CSRF/cookie/origen abans d'atribuir-ho a la
persistència del grup.

**Estats:** DOCUMENTAT i IMPLEMENTAT en PR; PROVES PARCIALS de font/JS;
VERIFICACIÓ HOSTING PENDENT; DESPLEGAMENT PENDENT.
