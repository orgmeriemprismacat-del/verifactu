# UC019 / UC106 · integració coordinada #938 · 16/10/2026

Autorització expressa de Meriem per integrar #900/#937/#938 amb main, després de #933. Sense desplegament, DDL aplicat, flags ni diners/correus reals.

## Traçabilitat i canvis

- #933 fusionada a `ffcf93b7aabec563a81f426d4a4819367082cc41`.
- #900 reconciliada i fusionada a `8eed1ba7385305f3ef4fd46fa547468496c7bb2a`, preservant les decisions UC106 i USOC/JASOM. Corregida la prova PHP mal formada i conservat 503 abans d'includes al cutover incomplet de secretaria.
- #937 reconciliada amb tots els commits concurrents i fusionada a `3f0a7c7daca4612bd8aa94e808e7a4540bd28287`, inclosa la ratificació del predicat DNI/CURS/ANY/MES i estat 0/1. El mutex continua no connectat als writers.
- #938 HEAD original `066cfdc35e3a04bf79cbbbd6cea623ffe24e13d6`, reconciliat amb el main que inclou aquests dos merges. Reconciliació de tres vies sense conflictes de codi; cap trasplantament del main antic ni regressió de precisió/UC014.
- Lector únic PAY/SIF: `LegacyCourseSnapshotRepository.php` blob `faaace012a7b89fd6a694b4f941f38a01ba13a09`; preserva les lectures USOC i DecimalAmount, bloqueja qualsevol altre registre del mateix IDPAG (també inactiu) i TALLER en CURS.
- Fixture MySQL UC106 corregit amb columna TIPUS_INSC i prova TALLER únic=409; prova unitària sense driver ampliada amb aquest rebuig. El fixture MySQL està preparat, NO EXECUTAT.
- Decisions UC019 i propietat del lector indexades al registre sense substituir DEC-UC106, DEC-UC107 o DEC-USOC-JASOM.

## Execucions sobre l'arbre combinat candidat

PHP 8.3.6, fonts de GitHub més deltes de reconciliació, arbre local parcial:

| Grup | Resultat |
| --- | --- |
| Lint dels PHP canviats/afegits de #900/#937/#938 | 47 fitxers PASS al primer tall; regressions UC107 actualitzades reexecutades |
| Cinc runners UC107 després dels commits concurrents | 119 assercions PASS |
| Vuit runners USOC sense BD | 139 comprovacions PASS |
| Lector persistent UC106 sense driver | 9 tests PASS, inclòs TALLER |
| Pagament diferit WEB UC106 | 8 tests PASS |
| Contractes PHP UC111 | 2 mètodes PASS |
| Guard HTTP 503 executat en PHP CLI | PASS abans d'includes; mutation_performed=false |
| CURS/JORNADA precisió i routing | 102 assercions PASS sense BD |
| Propietats de routing i descomptes UC014 | 346434 assercions PASS sense BD |
| Node CLI boundary USOC / precheck VM UC107 / lector compartit / wiring UC014 / dos contractes UC106 | 6 scripts PASS (VM UC107: 65 assercions) |

Els primers intents locals van detectar dependències del harness absents i ctype no carregat; després de carregar el runtime i les fonts requerides, els runners anteriors passen. No s'han ignorat fallades de producció ni simulat MySQL.

## Pendent funcional i proves finals

**La integració d'aquest lot no tanca les UC.** El criteri de duplicat ja està decidit; queda connectar la protecció transaccional als escriptors i completar recuperació/privacitat. El 503 de secretaria es manté perquè falten dependències canòniques. USOC exigeix una quote aprovada real amb permisos, vigència i font; el DDL candidat no s'ha aplicat ni s'han acreditat dades de conveni. Es manté PENDENT VALIDACIÓ FISCAL quan pertoqui. El guard d'API genèrica #968 continua un front separat, no reimplementat aquí.

MySQL/InnoDB, dues sessions, HTTP real, SMTP, Redsys sandbox, AEAT, PDF i E2E DEV/PRE NO EXECUTATS: **proves operatives diferides al final del desenvolupament**, segons la instrucció de la responsable i el pla UC107 integrat. CI GitHub anterior continua en failure sense passos/logs útils: no és CI verd acreditat.

La fusió d'aquest lot completa la integració de les tres PR revisades, no el desplegament ni el GO operatiu. Les mencions històriques «no integrada», «draft» o «sense autorització de merge» queden SUPERADES PER la petició d'integració i l'estat terminal de les PR, conservant els seus SHA i límits de prova.
