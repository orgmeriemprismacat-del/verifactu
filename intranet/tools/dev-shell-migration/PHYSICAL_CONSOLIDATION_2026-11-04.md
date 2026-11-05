# Consolidació física de la intranet — 2026-11-04

> **Fe d'errades del 05/11/2026:** aquest document registra decisions
> històriques que ja no són vigents pel que fa al host compartit,
> `intranet-pre.prisma.cat`, el prefix `/intranet-dev/` i l'Alias Apache.
> L'accés confirmat per a DEV és **`https://intranet-dev.prisma.cat/`**
> amb DocumentRoot `intranet/public/` i rutes des de `/`.
> L'acceptació del servidor continua pendent (DRAFT / NO-GO).
> Per operar, preval el runbook actualitzat
> `ACCEPTACIO_PUBLIC_PRIVATE_DEV_2026-11-04.md`.

## Origen de la candidata

- Base: branca de la PR #1553 (trasllat de pàgines, AJAX i classes a `app/`).
- Addicions seleccionades de la PR #1552: 9 fitxers `app/`, 19 fitxers `templates/`, 10 JS públics, 8 ajustos a l'arrel privada, dues proves, una sonda i documentació.
- S'han preservat les implementacions `app/pages/` i `app/ajax/` de la #1553 quan les passarel·les de la #1552 encara apuntaven a ponts antics.
- 83 passarel·les `public/ajax/` resolen directament `app/ajax/` amb verificació de fitxer i denegació de symlink; mantenen `chdir` privat temporal per compatibilitat amb dependències existents.
- 3 pàgines privades canvien `include('inc/comprovarSessio.php')` pel `require` absolut del comprovador de sessió d'`app/inc/`. No s'empra `require_once` per a la revalidació.

## Seguretat i límits

**NO-GO.** No hi ha hagut cap desplegament, importació SQL, fusió a `main` ni accés a secrets. La branca encara manté ponts PHP privats a l'arrel perquè hi ha dependències heretades i tests que els fan servir. No s'han eliminat sense una prova de resolució de referències. El login, els 48 pins del manifest privat, Apache/FTP i els 6 JavaScript pendents de comparació amb l'hosting continuen sense verificació real.

Executar `php intranet/tests/test-direct-public-ajax-gateways.php` i les proves de frontera, seguides del lint PHP 8.4 i smoke HTTP real després de conciliar l'export complet de Comvive; no fusionar fins que totes les portes necessàries passin.

## Segona passada de separació física

- Migrades 81 implementacions PHP addicionals a `app/`, conservant ponts privats d'una sola crida a l'arrel.
- Migrats també els monòlits `Intranet.php` i `IntranetProva.php` a `app/`, preservant amb `dirname(__DIR__)` les 144 i 153 referències `__DIR__` originals. **La transformació és estructural; no hi ha prova de PHP/HTTP funcional.**
- Moguts cinc preflights explícitament CLI-only a `cli/`; els entrypoints privats antics deleguen sense convertir-los en pàgines web.
- Comprovada identitat byte a byte (Git blob SHA `6c8e6aebbe89a85bbbf701085e70d1267c19d733`) de `img/sidebar.jpg` i `public/img/sidebar.jpg`: es retira únicament el duplicat de l'arrel.
- Inventari Git: 242 fitxers PHP a l'arrel, tots amb una destinació canònica `app/`, `app/pages/` o `cli/`, amb mida màxima de 202 bytes; 83 de 83 destins AJAX disponibles a `app/ajax/`.
- Nova prova de només lectura `intranet/tests/test-physical-private-root.php` per verificar la frontera i els ponts. La seva execució contra el checkout complet és pendent.

**No eliminar els ponts `intranet/ajax/` o `intranet/inc/` fins conciliar el runtime i substituir-ne totes les referències internes. Eliminar-los ara podria trencar UCs/CLI/tests. NO-GO de desplegament i merge a main.**

## Tercera passada: passarel·les públiques de pàgina (04/11, ca043bf)

- S'han normalitzat les **53/53** entrades `public/*.php` de pàgina
  (excloent les quatre del shell). Abans, moltes encara feien `require`
  del pont de l'arrel, tot i existir `app/pages/<fitxer>.php`.
- Ara totes carreguen `app/pages/<fitxer>.php` directament, preserven
  `chdir` privat temporal i rebutgen destí absent o symlink amb 503.
- S'ha afegit `tests/test-direct-public-page-gateways.php` per evitar
  regressions del destí. No s'ha canviat ni cap controlador canònic
  `app/pages/` ni el contracte de les 83 rutes AJAX.
- Comprovació local acotada amb PHP 8.4.24 i fixture sintètica de la
  passarel·la: destí vàlid EXECUTAT, destí absent 503, symlink 503 i lint
  sense errors. **No és una execució de les 53 pantalles sobre el checkout
  complet ni una prova HTTP del servidor.**

## Incompatibilitat d'entorn que bloqueja el GO

La decisió vigent `DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01`
estableix `intranet-pre.prisma.cat/intranet-dev/`; no existeix
el host `intranet-dev.prisma.cat`. En canvi,
`app/IntranetDevAccess.php` i `app/IntranetDevEnvironmentCheck.php`
encara exigeixen aquest host i empren URL absolutes i un model de
`DOCUMENT_ROOT` que no està comprovat per al muntatge DEV/PRE en
subcarpetes. S'ha afegit el diagnòstic privat i només CLI
`cli/preflight-shared-intranet-host.php`, que ha de fallar fins
que el model Apache/Alias, el prefix i les cookies se separin i
es comprovin de manera segura. **Mai fer que el control accepti
el DocumentRoot pare sense demostrar la no exposició d'`app/`,
`templates/`, secrets, proves i SQL.**

Pendents sense canvis: 48 pins del manifest privat, versions reals dels
assets de Comvive, revisió dels ponts interns `ajax/` i `inc/`,
lint PHP de tot el checkout, tests funcionals i seqüència
`login -> home -> logout`. Es manté **DRAFT / NO-GO**.

## Reconciliació de la topologia i de les URL del navegador (04/11/2026)

- `IntranetDevAccess`, `IntranetDevHome`, `IntranetDevEnvironmentCheck`, el bootstrap de sessió i el smoke HTTP apunten ja al host compartit aprovat `intranet-pre.prisma.cat/intranet-dev/`. Cookie `PRISMA_INTRA_DEV_SESSION` restringida a `/intranet-dev/`; validació física del `SCRIPT_FILENAME` i del `DocumentRoot` fail-closed.
- 53 fonts `app/pages/` inspeccionades; atributs de CSS/JS i enllaços/formularis interns seleccionats s'han prefixat a `/intranet-dev/` sense canviar mètodes, payloads ni flags.
- 63 JS públics inspeccionats; literals de rutes AJAX i navegació DEV prefixats. No s'han promocionat els JS legacy absents des de `codi-drive` perquè no són necessàriament la versió del servidor i poden apuntar a producció.
- `public/css/general.min.css` conserva l'estil però la URL del fons lateral apunta a `/intranet-dev/img/sidebar.jpg`. L'auditoria d'assets reconeix el prefix.
- `public/.htaccess` afegeix `RewriteBase /intranet-dev/` i cinc rutes històriques explícites sense wildcard general; cada destí és un gateway públic amb PHP privat i control d'accés. Referència Apache: documentació oficial mod_rewrite RewriteBase.
- Proves noves de frontera URL: `tests/test-dev-url-boundary.php` (retorn NO-GO quan falten assets) i `tests/test-dev-explicit-rewrites.php`. El test de procedència de pàgines preserva el baseline Git de 53 fitxers anterior als canvis d'URL i informa separadament de l'històric original.
- Codi no desplegat. No s'ha verificat el `public.zip` complet vigent, els 48 pins de configuració privada, PHP-FPM/Apache, cookies efectives, MySQL, ni login/logout al servidor. **DRAFT / NO-GO.**
