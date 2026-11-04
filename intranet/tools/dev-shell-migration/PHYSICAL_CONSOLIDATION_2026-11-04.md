# Consolidació física de la intranet — 2026-11-04

## Origen de la candidata

- Base: branca de la PR #1553 (trasllat de pàgines, AJAX i classes a `app/`).
- Addicions seleccionades de la PR #1552: 9 fitxers `app/`, 19 fitxers `templates/`, 10 JS públics, 8 ajustos a l'arrel privada, dues proves, una sonda i documentació.
- S'han preservat les implementacions `app/pages/` i `app/ajax/` de la #1553 quan les passarel·les de la #1552 encara apuntaven a ponts antics.
- 83 passarel·les `public/ajax/` resolen directament `app/ajax/` amb verificació de fitxer i denegació de symlink; mantenen `chdir` privat temporal per compatibilitat amb dependències existents.
- 3 pàgines privades canvien `include('inc/comprovarSessio.php')` pel `require` absolut del comprovador de sessió d'`app/inc/`. No s'empra `require_once` per a la revalidació.

## Seguretat i límits

**NO-GO.** No hi ha hagut cap desplegament, importació SQL, fusió a `main` ni accés a secrets. La branca encara manté ponts PHP privats a l'arrel perquè hi ha dependències heretades i tests que els fan servir. No s'han eliminat sense una prova de resolució de referències. El login, els 48 pins del manifest privat, Apache/FTP i els 6 JavaScript pendents de comparació amb l'hosting continuen sense verificació real.

Executar `php intranet/tests/test-direct-public-ajax-gateways.php` i les proves de frontera, seguides del lint PHP 8.4 i smoke HTTP real després de conciliar l'export complet de Comvive; no fusionar fins que totes les portes necessàries passin.
