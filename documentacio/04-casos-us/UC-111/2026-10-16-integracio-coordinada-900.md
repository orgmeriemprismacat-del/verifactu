# Integració coordinada #900 · 16/10/2026

Petició expressa de la responsable: integrar les dependències #900/#937/#938 amb main, preservant UC-014, sense desplegament. Base reconciliada: `ffcf93b7aabec563a81f426d4a4819367082cc41`; HEAD original #900: `c0d48fb49dc6abadcfa1d24d4c45eba38b42b3bd`.

Reconciliació de tres vies; únic conflicte textual al registre, resolt conservant DEC-UC106 i DEC-USOC-JASOM-SALDOS íntegres. Cap canvi competidor al lector de #938 ni al precheck/mutex de #937. Preservats els canvis de main.

## Correccions necessàries abans del merge

- Mantingut 503 + return abans de qualsevol include a sendMsgValidatProfessorNovell.php. #900 proposava retirar-lo, però falten ConnexioMoodle.php, ConnexioMoodleAntic.php i Date.php canònics. El nou writer/journal queda preparat darrere el bloqueig. SUPERADA PER aquesta correcció la proposta de cutover del dossier anterior; no s'ha activat la ruta.
- Prova del contracte UC111 actualitzada per verificar aquest bloqueig i conservar les comprovacions del candidat mail-free/journal.
- Corregida interpolació de variables dins cadenes de codi a NovicePromotionBalanceAccessContractTest.php: error de sintaxi preexistent de la branca.
- Provat el 503 en PHP CLI abans d'includes: PASS, mutation_performed=false.

## Evidència del candidat combinat

PHP CLI 8.3.6: lint dels 47 PHP dels tres fronts PASS; dos contractes PHP estructurals UC111 PASS. Node: boundary USOC PASS, UC107 precheck VM 65 assercions PASS, lector compartit PASS i regressions UC106/UC014 PASS. Cinc runners PHP UC107 115 assercions PASS; vuit runners USOC 139 comprovacions PASS; lector UC106 9 tests PASS i pagament diferit WEB 8 tests PASS. Regressions monetàries integrades: 102 + 346434 assercions pures PASS. Proves sobre arbre parcial recuperat de GitHub i les resolucions documentades; no equival a hosting.

MySQL/dues sessions, migracions SQL, HTTP real, SMTP, Redsys, AEAT, DEV/PRE i E2E: NO EXECUTATS; proves operatives pendents per al final del desenvolupament. CI GitHub continua sense execució acreditable: failures sense passos/logs útils. El merge és integració de codi, no GO operatiu ni desplegament.

## Pendents que el merge no resol

Connexió del mutex als writers (#937 encara prepara helpers), cutover canònic de secretaria, dades/validació del conveni USOC, DDL i proves d'entorn. L'aportació d'USOC no és un descompte fictici; el descompte comercial del conveni es conserva separadament segons #938.
