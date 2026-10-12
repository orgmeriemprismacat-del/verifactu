# UC-019: reconciliació de #288 i bloqueig d'esquema

DEC-PR-HYGIENE-2026-10-12-01; encàrrec «arregla-les per integrar-les o tancar-es».
Font #288 head 98a5c8123c2f9f10d0785e05f7fb0ba3489d964d; base main a8ba02899e9001de33640d4f7cffb906793beca5. Els tres fitxers existents a main s'han contrastat: repo/servei font no eliminen cap evolució paral·lela del main inspeccionat; proves font preserven les funcions prèvies. Es conserven els cinc paths font, la migració SQL sense canviar bytes ni hash.

## Correcció
Abans d'INSERT d'una petició nova, el repositori exigeix l'índex únic exacte d'una sola columna ACTIVE_ID_INSC i la columna STORED GENERATED amb CASE de STATE=REQUESTED a ID_INSC. Sense l'esquema físic canònic, conflicte abans d'escriure. Els replays existents encara es reconcilien. Aquest control no substitueix locks, índex ni prova de concurrència MySQL; TOCTOU/DDL exigeix escriptors aturats.
La fixture legacy destructiva ara valida SIF_ENV=test, DSN localhost/sif_test* i nom real SELECT DATABASE() abans de DROP TABLE. No s'ha connectat a cap BD.

## Evidència
PHP 8.3.6 CLI local: 5 lints PASS; guard real invocat via Reflection amb fixtures de metadades PDO: 10 PASS / 0 FAIL / exit 0. Casos: esquema correcte, índex absent/no únic/compost/columna incorrecta i generated absent/virtual/estat/clau equivocats. No és simulació de l'algoritme: s'invoca el mètode real; PDO substitueix únicament les files de metadades.
MySQL, DDL, curses superposades, suite d'integració i E2E NO EXECUTATS. Cap deploy/migració/flag.

## Procedència
- sif/database/migrations/2026_10_04_000033_serialize_usoc_validation_by_inscription.sql: blob font 7256c0bb2ba73bf6218098ba443c22c692ee5b18; exacte.
- sif/scripts/preflight-usoc-validation-serialization.php: blob font 6844f2aa5c5b905e6255197603189fd696e50eec; exacte.
- sif/src/Repository/UsocValidationDecisionRepository.php: blob font b25f9b639c0e2c0740164ceebdf2bfbf596342d1; correcció additiva del guard o fixture.
- sif/src/Service/UsocValidationDecisionService.php: blob font e183adca94e3e92f26251b83835a654424f5bc56; exacte.
- sif/tests/Integration/UsocValidationDecisionServiceTest.php: blob font 41d6ed8fea9fb7aa45f186112e741f7872fd9e77; correcció additiva del guard o fixture.

## Criteri
Candidata DRAFT / NO-GO de merge fins proves MySQL i revisió de migració física. #288 es pot tancar com a font després de rellegir totes les destinacions i comprovar head font estable; branca preservada. #708 conserva altres deltes de la font històrica. No es declara UC-019 completa.
