# UC-051 · Quarantena durable i recuperació de la incidència

**Base:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Candidata única:** PR #968, reconciliació selectiva sobre aquesta base amb un commit d'un sol pare; no és un merge ni una actualització de main. Cap operació de BD/hosting/flags.

## Defecte implementat

El callback anterior (`15bf0259ffab16f13c4c5ee31626a3db17a25e14`) guardava `markReview()` dins la transacció de `openDetailedWithJournal()`. Quan fallava la incidència d'una ordre desconeguda, mismatch o contradicció, el rollback també eliminava la marca REVIEW del journal ja capturat. Un reintent posterior, amb un intent ara elegible, podia tornar a entrar al servei canònic. És un defecte de frontera de recuperació, no un incident bancari observat.

A més, el camí de replay amb `review_required=true` retornava REVIEW sense reparar una incidència absent. La restricció de clau retirada ja era durable des de `archiveVerified`; no se'n debilita el tractament.

## Comportament final de la candidata

`RedsysSignedCallbackReviewService::quarantine()` exigeix absència de transacció exterior. El seu únic caller de producció és `/api/redsys/callback.php`, dins del lock `RedsysOrderCriticalSection` compartit amb el worker:

1. Transacció pròpia per marcar l'evidència REVIEW_REQUIRED i fer commit. En error, rollback i resposta d'error; no passar al processador.
2. Buscar la incidència pel mateix idempotency key existent `REDSYS_SIGNED_REVIEW|DS_ORDER|hash-prefix`. Si ja existeix, exigir identitat de font/ordre/tipus i ordre/hash/acció del detall. Preservar contingut, motiu original i lifecycle, sense reobrir ni sobreescriure.
3. Si falta, `IncidentRepository::openDetailedWithJournal()` crea incidència i journal d'accions dins la seva transacció pròpia. El seu error no pot desfer el commit de quarantena.
4. El replay de qualsevol evidència ja en REVIEW torna a aquesta recuperació, mai a `receiveCallback()`. Si el procés va morir abans de guardar el motiu original, la incidència reparada usa `SIGNED_EVIDENCE_REVIEW_REQUIRED`: informa d'un motiu no recuperat, sense inventar que era unknown/mismatch/conflict.

No es canvia el payload signat, DS_ORDER, import, factura, pagament, cua o titular. No s'afegeixen taules, migracions, flags, devolucions o desbloquejos. Una incidència resolta no rehabilita automàticament l'evidència. Una col·lisió d'identitat de la incidència falla tancada i exigeix revisió.

El procés pot morir entre els dos commits. La barrera segura ja és REVIEW; el banc pot repetir el callback, i la incidència es repara idempotentment. No s'introdueix cap reconciliador que liquidi automàticament els ingressos en revisió.

## Coordinació i procedència

Contrastats noms de fitxer de **106 PR obertes**, sense errors de consulta. Cap altra toca callback.php, el nou servei/runner, la nova Integration, el runner MySQL focalitzat o el README UC-051. #994 continua propietària del resultat terminal del worker; #919 de les eines operatives; #852 de l'assumpció escolar. No s'importen ni es reimplementen.

La #968 anterior queda preservada a `archive/uc051-before-reconcile-1888ee0e-20261016` → `1888ee0e0c9f763785a367f5c89c52ce7e824443`. Es reprodueixen selectivament els seus vuit paths sobre main, sense tocar fitxers no inclosos al delta. La candidata anterior i els seus PASS històrics no s'esborren.

El dossier de #917, head `88847014ed728f15c038e2f35b82086c7a3f8a96`, blob `1eb7e59586f996c21bbaaa051020ced045f0d7cf`, es conserva com a antecedent amb avís de precedència de la revalidació. No s'afirma fusió de #917 ni s'eliminen els seus antecedents. `original/` i `codi-drive/` intactes; el receptor SIF no té homòleg legacy segur per promocionar.

Aplicació de DEC-REDSYS-2026-10-12-01, DEC-REDSYS-REVIEW-FIRST-2026-10-12-01 i DEC-GOV-2026-10-11-01: preservar evidència i revisió davant errors, sense settlement automàtic. No és una nova política de facturació o devolució.

## Proves

- `php sif/tests/run-uc051-callback-recovery-no-db.php`: endpoint complet sense alterar bytes; signatura, servei canònic, incidents i PDO simulats. **Main: 2 PASS / 11 FAIL, exit 1; candidat: 13 PASS / 0 FAIL, exit 0.** Unknown/mismatch/conflict, error d'incidència, reintent després d'elegibilitat canviada, replay múltiple, conflicte d'identitat, error de lookup/marker i transacció exterior.
- El runner simula les transaccions; **no acredita durabilitat InnoDB, MAC real, HTTP ni processament fiscal**. El baseline s'executa amb el nou servei disponible però sense usar-lo a l'endpoint; el control negatiu detecta el wiring i la recuperació absents.
- `php sif/tests/run-uc051-offline.php`: cinc runners PASS: signatures 10/10, fonts 10/10, endpoint genèric 17/17, recuperació 13/13 i UC-063 36/36. Hi ha solapament de cobertura; no és un recompte de casos funcionals únics.
- `RedsysSignedCallbackReviewServiceTest`: tres proves MySQL **preparades i NO EXECUTADES**. Incidència rebutjada després de commit REVIEW i reparació; replay preservant motiu; rebuig de transacció exterior. Incloses al runner existent `run-redsys-callback-review-tests.php`.
- PHP lint i hashes a [evidència de continuació](evidencia-recuperacio-2026-10-16.json).

No s'ha executat la suite MySQL: no hi ha pdo_mysql ni servidor local. No reprendre cap prova destructiva o ajornada sobre dades reals. Sense CI remota acreditada, HTTP/HMAC real, sandbox bancari, dues DS_ORDER/dos workers, SMTP, PDF/AEAT o hosting.

## Estat i límits de tancament

Les dues correccions pròpies del receptor/entrada estan **IMPLEMENTADES EN BRANCA i PROVADES OFFLINE**: bloqueig de fonts genèriques i recuperació de quarantena/incidència. El receptor existent conserva denegació, caducitat, REVIEW, duplicat i contradicció. La candidata incorpora el main fixat, no una versió antiga dels serveis compartits.

**UC global encara no certificada com acabada:** manca integració autoritzada, regressió MySQL i qualificació transversal de dues ordres/factura prèvia/fraccionaments, resultat terminal del worker i conciliació de l'ingrés bancari real. Aquesta PR no implementa un UI de devolució ni acredita tots els consumidors d'events, documents i notificacions. Qualsevol mancança de domini compartit ha de continuar al front propietari, sense crear-ne un de competidor.

Les afirmacions anteriors «quarantena normal i incidència en una mateixa transacció» i «replay REVIEW sense reparar incidència» queden **SUPERADES PER aquesta candidata quan s'integri**. Els talls anteriors i la divergència de 247 commits es conserven com a històric; queden superats per la reconciliació selectiva actual només quant a la base de #968. **No GO PRE/PROD ni desplegament.**


## Continuació del receptor i resposta

[Completament de la frontera de resposta](2026-10-16-completament-receptor.md): el bootstrap es carrega dins el try i els errors interns retornen JSON 500 constant; la resposta només es publica després d'alliberar el lock. 15 regressions de frontera PASS, sis runners offline PASS. **SUPERADA PER aquesta continuació** la qualificació de desenvolupament parcial del nucli propi; es mantenen els pendents d'integració, dependències i proves d'entorn, i tot l'històric anterior. Cap merge/hosting/BD/flag.
