# UC-082 — Reconciliació selectiva de PR #992 amb main (21/10/2026)

**Base revisada:** main `bf492db536817dd200d075a8308df656cd75fb84`. HEAD propietari anterior `a735710635fbb9fee94f5c88e2af54d7f1d4ca0b` arxivat a `archive/uc082-992-before-main-reconcile-20261021-a7357106`. Transport selectiu de 40 fitxers (els blobs exactes de #992) sobre l'arbre nou de main, amb un commit de pare main. **No és merge a main** ni declaració GO.

## Abast i traçabilitat
- Comparació des de `ad46034fa540eb50013149d2db46b833623e7eac`: 198 commits i 200 fitxers canviats a main, **cap** coincident amb els 40 paths de #992. Preservades les millores de main; cap codi fiscal reconstruït.
- La branca anterior queda a archive amb els mateixos blobs; cap font transportada no s'ha reescrit. La governança compartida és propietat de #1027, no editada aquí.
- Les dependències #918 (UC-053), #926 (RunIdentity) i #1027 (gate econòmic) són PR DRAFT no integrades; no es copien ni es declaren disponibles. La prova `run-uc082-recheck-predecessor-pure.php` és idèntica a #1027.

## Comportament i límits
L'inventari `COMPLETED` és diagnòstic; `ECONOMIC_SCOPE_NOT_VERIFIED` continua pendent. Controls InnoDB, marcadors read_finished_at, posterioritat i replay immutable descrits a `08-captures-transaccionals-i-finalitzacio-2026-10-20.md`.

## Evidència
PASS: revisió estàtica de refs, SHA, procedència, absència de conflictes de fitxers i creació d'arbre Git. NO EXECUTAT al nou commit: suite PHP combinada, CI PHP funcional, MySQL/locks, HTTP/ACL, DEV/PRE ni E2E. No hi ha merge, DDL, flags, FTP ni desplegament.
