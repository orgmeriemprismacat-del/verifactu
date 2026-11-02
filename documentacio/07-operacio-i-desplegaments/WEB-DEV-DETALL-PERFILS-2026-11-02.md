# WEB-DEV · Recuperació del detall de perfils professionals (02/11/2026)

**Incidència:** la ruta `/perfils-professionals/creacio-materials-pedagogics-inteligencia-artificial` responia HTTP 503, `WEB_ACCREDITATION_DETAIL_NOT_READY`. El controlador compartit amb CDD oferia, a més, una llista reduïda que no reproduïa la fitxa original.

## Fonts i abast

- Entrada canònica: `web/public/pagina_perfil.php`; controlador: `web/app/inc/PublicAccreditationDetailPage.php`.
- Referència visual i funcional immutable: `original/web/pagina_perfil.php` + `original/web/ajax/mostrar_pagina_un_perfil.php` + `original/web/js1619773569/mostrarPerfil.min.js`. **No s'han promogut** l'AJAX ni el JS originals: carregaven `www.prisma.cat` i incloïen altres fluxos fora de l'abast.
- Presentació recuperada: capçalera i peu comuns `PublicPrismaShell`; titular i text informatiu, enllaç al curs, agrupació per perfil, nom del Departament, desplegables per curs escolar, taula de títol de l'activitat/hores/mes/any/codi GTAF, codis subvencionats del perfil 7 quan existeixen i retorn al catàleg.
- CSS existent: `web/public/css1619773569/perfil.min.css`, a més de `estructura.min.css` i `pagina.min.css`. L'accordion es basa en Bootstrap del shell, sense nou JS.
- Les consultes són `SELECT` preparats sobre `informacio`, `amigable`, `perfils`, `perfils_list`, `curs`, `aula` i `gtafs_subv`, amb filtres de publicació per a cada edició. L'enllaç acreditat exigeix sempre coincidència exacta `perfils.CODI_GTAF` amb `curs.GTAF` (font del llistat restaurat a `main`) o amb `aula.GTAF_AULA` (font original), sense traspassar acreditacions entre cursos escolars. No es migren ni s'escriuen dades. Es conserven les edicions històriques publicades encara que ja no estiguin obertes a inscripció.

## Gates i aïllament

- `SIF_ENV=development`, `HTTP_HOST=web-dev.prisma.cat`, mètode GET/HEAD i slug validat són obligatoris.
- Els detalls de perfils i de CDD continuen exigint **`WEB_ACCREDITATION_DETAIL_ENABLED=1`**. El llistat de perfils continua amb el seu propi gate **`WEB_PROFILES_READ_ONLY_ENABLED=1`**. No s'han unit aquests flags ni modificat cap valor efectiu del hosting. Contracte aprovat: `DEC-WEB-PERFILS-ORIGINAL-MAIN-2026-11-02-01`.
- La resposta és de només lectura i manté `noindex`, `no-store`, CSP i controls d'origen. En absència de dades de perfil, s'informa sense inventar acreditacions.
- No reobre inscripcions, pagaments, Redsys, correus, formularis ni endpoints mutables.

## Comprovacions i desplegament

1. Sense BD ni xarxa, executar `php -l web/app/inc/PublicAccreditationDetailPage.php`, `php web/tests/public_profile_original_detail_test.php`, `php web/tests/public_accreditation_tutor_test.php`, `node web/tests/public_accreditation_tutor_gate_test.cjs`, `node web/tests/public_prisma_shell_contract_test.cjs`. **No donar-les per passades si no s'han executat**.
2. A l'entorn amb `WEB_ACCREDITATION_DETAIL_ENABLED=1` (i el llistat amb `WEB_PROFILES_READ_ONLY_ENABLED=1`), provar la URL indicada; verificar que les edicions tenen codis GTAF i que els panels s'obren/tanquen en ordinador i mòbil. Comprovar que `/competencia-digital/{slug}` no canvia.
3. Si el detall continua retornant `WEB_ACCREDITATION_DETAIL_NOT_READY`, verificar que el flag **separat** és efectiu al procés PHP de WEB-DEV; activar-lo és una operació de configuració del hosting i no queda feta amb un commit.
4. Confirmar que `web_dev` té migrades les taules d'aquest lector, especialment `perfils`, `perfils_list`, `aula.GTAF_AULA`, `curs` i `gtafs_subv`; les dades originals han de tenir GTAF coherents. Si no hi ha dades, no inventar-les ni llegir de la producció.
5. Copiar a WEB-DEV només **`web/app/inc/PublicAccreditationDetailPage.php`** a **`htdocs/app/inc/PublicAccreditationDetailPage.php`** (i verificar el CSS preexistent a **`htdocs/public/css1619773569/perfil.min.css`**). `web/public/pagina_perfil.php` i `PublicPrismaShell` no s'han de sobreescriure si ja són la versió canònica; no copiar `original/`, la BD, SIF o PAY.
6. No existeix càrrega automàtica d'un fitxer d'entorn: els flags han de ser variables efectives del procés PHP. Verificar-les en el hosting. Després del desplegament, repetir comprovació HTTP i navegador.

**Estats independents:** implementat en branca a partir del `main` revisat; proves de PHP/HTTP/BD i desplegament FTP encara no acreditats. La fusió a `main` tampoc acredita desplegament.
