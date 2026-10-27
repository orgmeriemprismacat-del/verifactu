# UC076 — identitat compartida PRE/PROD preparada

**68/68 runners PASS, 112 lints PASS, 190 pins PASS, inspector940 PHP PASS.**
Codi GitHub `eba9b7a00c9841f9f32ffa87ef16dfd2ff766a1b`, arbre complet
`81f0a4d98b6e2594af8f84ed46754090303a99cd`, idèntic al checkout net local
`74d8772137abe1911b4f721e9e66fdc431554ede`. Font #1316
`8e888c791caeab0a881b5202a217b3f07411905b`, arbre idèntic al local
`cabca08e93a04148311dc032eeef29ff39ceb422`. SHA diferents per metadades API;
no s'atribueixen proves a un arbre de fitxers diferent.

[Ordres/resultats](results.json) · [Sintaxi](lint.json) · [Pins](uc009-provenance.log) ·
[Inspector](sif-inspector.json) · [Fronteres](boundaries.json) · [Runner executat](executed-runner.py.txt).

- Nova prova `php -n .../test-uc076-identity-environments.php`: **79 comprovacions
  PASS**. Connectors, bootstrap, contextos, credencial i rols/menú reals PHP;
  driver mysqli simulat i sessions locals. PRE/PROD OFF, pins absents/incorrectes,
  parelles de BD, DSN, creds separades, destinació PAY exacta, revocació i rotació.
- Regressions compartides: bootstrap16/pins38/cutover85/inventari11/lector14 PASS.
- Els 62 runners de la composició anterior s'han tornat a executar, inclosos
  selecció/SQLite, consumidor fiscal, recuperació, Chromium/HTTP i AEAT, amb
  resultats individuals al JSON. No s'aprofita un PASS d'un codi anterior.
- Defaults UC074 OFF/llistes buides, tres contractes UI estàtics i builder PASS.
  Builder local: 2.713 fitxers seleccionats, readyToActivate=false; no publicat.

PHP8.4.27, Node24.19, Chromium segons JSON. Nova prova amb `-n` per reemplaçar
només el transport mysqli; no s'ha carregat el driver o obert MySQL. Les proves
PHP/SQLite van amb Docker sense xarxa i repo readonly; les proves HTTP comunes
fan servir el wrapper de fixtures loopback descrit al tall anterior.

**Main reconsultat** `76261957de7c39f780273b360e017fcf69965779`; candidata sobre
`cf062bcf0260d551f0c0f2d6dfd4471adfbc718c`. Els avanços UC077/UC044 posteriors no
es declaren incorporats a aquest checkout. El nou delta d'identitat no modifica
worker, SIF config, SQL o altres fitxers runtime d'aquells fronts; la reconciliació
de la candidata amb main més nou es distingeix de la prova d'aquest arbre.

[Contracte i preparació inactiva](../../../04-casos-us/UC-076/10-preparacio-identitat-pre-prod-2026-10-26.md).
**SUPERADA PARCIALMENT** la manca de codi de la dependència PRE/PROD. Queden
configuració/autoritzacions efectives, causes/rols/política fiscal, seguretat del
format legacy i proves d'entorn. NO EXECUTAT / AJORNAT: global#1309, MySQL real,
concurrència/durabilitat, credencials/ACL/hosting, HMAC/TLS entre servidors,
AEAT/PDF/SMTP. La prova sintètica no habilita ni qualifica cap entorn real.

CI es consulta separadament; cap PASS local s'atribueix a Actions. Sense merge,
desplegament, FTP, migracions, secrets o activacions efectives.
