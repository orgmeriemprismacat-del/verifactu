# UC-025 — Custòdia dels bytes TPV i permisos locals (18/10/2026)

**Implementació propietària en #916; pendent integrar i validar l'entorn.** Sense merge, FTP, migració, dades empresarials o flags.

## Context i defecte C-025-CUSTODY-MODE-01

La classe `TpvStatementEvidenceStore` ja feia custòdia per SHA-256 immutable, fora de DocumentRoot i d'INTRANET, amb `link()` sense overwrite, `chmod(0600)`, detecció de symlink i relectura. Però la verificació d'un artefacte preexistent només comparava mida/hash; un canvi posterior de mode a **0644** permetia tornar a declarar la còpia segura sense detectar accés de lectura d'altres usuaris locals. De la mateixa manera, si el directori privat es tornava **0777** després d'inicialitzar el store, no es tornava a comprovar.

## Correcció selectiva

- En obrir o reutilitzar la custòdia es comprova amb `fileperms()` que l'arrel no té permisos d'escriptura per grup ni per altres (`mode & 0022 == 0`). La comprovació es repeteix a cada `put()` per detectar ampliacions després de crear la instància.
- Durant `verify()`, els fitxers custodiats han de tenir **cap bit de permisos de grup/altres** (`mode & 0077 == 0`), a més de passar el SHA-256, mida, regularitat i bloqueig de symlink existents. El `chmod(0600)` dels fitxers nous i la publicació amb hardlink atòmic es mantenen.
- Un mode insegur retorna 503 sense reescriure el CSV ni modificar el mode existent a cegues. Les correccions de permisos són una operació separada i controlada; aquest canvi no restaura writers o documents legacy.

## Proves executades sobre fitxers exactes

- **11 PASS / 0 FAIL**, PHP 8.4.24, runner `php intranet/tests/uc025-custody-no-db.php`. S'han verificat amb `git hash-object` els bytes de la classe PHP de producció (blob `8c957e2be2d257eecd754f77351db6e62fcc3b27`) i del runner (blob `2c152896b7d98bf089acdf41168dddbcca64a0b3`) contra l'arbre candidat.
- **2 lints PHP PASS**: classe sencera + runner. Prova sobre un filesystem local real amb directori temporal, no sobre simulador. Verificats SHA correcte, 0600, reús, denegació de fitxer 0644, no overwrite, restauració 0600, denegació d'arrel 0777 (inclòs canvi després de construir la instància), restauració 0700, prohibició de root públic i rebuig de bytes corruptes.
- **No s'ha executat el parser**: el runner defineix exclusivament la constant de límit `TpvStatementParser::MAX_BYTES`. Cap dada personal o fitxer del banc; prova sense connexions ni SIF.
- **NO EXECUTAT**: suite PHP de workflow amb `mbstring`/PDO SQLite, servidor Comvive, MySQL, HTTP, concurrència, navegador i Redsys real. Els permisos/propietat efectius del hosting i les ACL avançades continuen pendents.

## Proves i límits

- Regressió afegida a `sif/tests/Contract/Uc025DiagnosticWorkflowTest.php` per arxiu amb mode 0644, recuperació amb 0600, arrel 0777 i restauració a 0700.
- Nou runner `intranet/tests/uc025-custody-no-db.php`: filesystem temporal amb dades *sintètiques*, invocant la **classe completa** `TpvStatementEvidenceStore` i substituint només `TpvStatementParser::MAX_BYTES` (constant), sense MySQL, REDSYS ni xarxa.
- **Pendent verificar runtime del hosting**: uid/gid del procés, suport de `link()`, propietat/directori real fora de DocumentRoot, permisos i backups en DEV/PRE. L'accés per altres processos privilegiats o ACL avançades no és demostrable només amb bits POSIX.
- No reobre el CSV real ni dedueix validació bancària; la custòdia és evidència de bytes rebuts, no d'assentament o liquidació.

**SUPERADA PARCIALMENT** la nota anterior que hash/mida/symlink per si sols certificaven la custòdia privada quan es reutilitza un fitxer. Es conserven els dossiers 00–10 i les regles vigents de governança.
