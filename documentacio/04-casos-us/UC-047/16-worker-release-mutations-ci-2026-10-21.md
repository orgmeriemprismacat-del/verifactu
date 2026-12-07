# UC-047 — Gate de mutacions del worker executat a CI quan hi hagi executor (21/10/2026)

**Propietat i estat:** PR #946, sense merge; manifest i bootstrap propietat #976 no modificats. El contracte `sif/tests/Contract/uc047-worker-release-mutations-no-db.php@0a2448ba6ef3a66f1739bc05b8cc27093f7db59d` ja era al HEAD anterior de #946. En aquest tall s'ha connectat al **job uc047-release** del workflow, commit `bd4aab18e1d28d817ec7f82be83de60bbf22a204`, per provar onze mutants sintètics i denegar una integració quan el guard es relaxi. El worker bancari real no s'inclou ni s'executa.

El contracte comprova: writer amb opt-in exacte, flag no estrictament igual a '1', obertura sense guard, comentari enganyós, absència d'inicialització a null, reutilització de lector o PDO fiscal, variable de writer aliena, constructor duplicat i constructor només comentat. Es creen fixtures temporals sense accedir a la DB, ni a Redsys, ni a credencials.

**Nova execució funcional: NO EXECUTADA**. El GitHub Actions del commit `bd4aab18`, [run 39607730260](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39607730260), mostra jobs `uc047-release` i `uc047-offline` en *failure amb zero passos*. Per tant, no és prova de FAIL funcional PHP ni de PASS de 11 mutants. Cal un executor PHP 8.4 que llegeixi el checkout sencer i `php sif/tests/Contract/uc047-worker-release-mutations-no-db.php`.

**Main revisat:** `917a77c4c9e3547e31fae4ad6826cbf01428d0f2`. Candidata #946 al moment del tall: `bd4aab18e1d28d817ec7f82be83de60bbf22a204`, oberta DRAFT; després de la darrera reconciliació només hi ha canvis concurrents UC088 i cap solapament nou amb els fitxers UC047. No es fa merge/rebase automàtic en aquesta nota.

**NO-GO extern:** #976 continua sense compondre el sisè writer ni el manifest amb 8 rutes SIF i un lector WEB; cal també provar permisos dels escriptors comercials. MySQL/GET_LOCK real, HTTP REGAL, Redsys E2E, DDL, flags, FTP/deploy i cron no executats.
