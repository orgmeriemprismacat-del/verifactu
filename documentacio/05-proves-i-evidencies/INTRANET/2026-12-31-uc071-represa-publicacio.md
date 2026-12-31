# UC071 — represa de la publicació independent (31/12/2026)

PR #3033, AL-010/AL-011. Segona correcció al cap
`c608a18db1e44ec2a57f056c7647c6be48fd4740`, sense integrar a main.

## Defecte

La publicació de l'original de dues signatures i el paquet final de
tres rols independents pertanyen a dos magatzems privats distints.
Si l'original ja es va publicar però el segon escriptori va fallar,
el següent escaneig tornava a demanar un original complet sense
indicar la identitat immutable prèvia. Un productor podia emetre
un UUID o un abast distint, que el publisher legítimament rebutjava.
La represa no s'ha de confondre amb un NEW econòmic.

## Correcció

- Lectura opcional de l'original històric només al CLI DEV de
  publicació. El lector comprova el fitxer/lock estable, signatura,
  actor i clau. Un magatzem retirat, malmès, ocupat o amb symlink
  no compta com a absent. L'executor conserva `withCurrent` i
  revalida les signatures vigents.
- Si l'original està vigent més de 120 s, es reaprofiten exactament
  les seves bytes signades. Si el paquet final també està vigent,
  es retorna CURRENT; altrament només es torna a demanar la prova
  final independent i es recaptura la sol·licitud.
- Si ha expirat o és a punt d'expirar, el productor independent rep
  el mateix candidat i els camps `original_approval` i
  `original_approval_sha256` per renovar les signatures de la mateixa
  aprovació. La resposta ha de ser actual, vàlida i amb digest igual;
  el contracte del candidat original es torna a comprovar.
  Si el proveïdor extern no admet la renovació, queda en REVIEW.
- Mateix comportament per a la via pagada V1 i la via impagada amb
  documents ja resolts. La via V2 d'un únic magatzem i la renovació
  d'events ja compromesos continuen emprant els seus propietaris.
- Els publishers existents comproven la immutabilitat, dates,
  retirada i relectura. No es creen events, documents, moviments
  de diners ni autoritzacions/consentiments nous.

## Evidència

21 suites Node han passat, inclòs
`sif/tests/course-change-publication-resume-no-db.cjs`. La fixture
`sif/tests/course-change-publication-resume-no-db.php` copia les dues
classes a un directori temporal aïllat, amb dues claus TEST; comprova
absència, reús byte a byte, canvi de pla rebutjat, actor aliè, lock ocupat,
expiració, renovació, retirada i fitxer orfe. No utilitza els magatzems
privats reals. No executada per absència de CLI PHP.

DEV pendent: simular error abans de la segona publicació, reintentar
amb original vigent i caducat, comprovar el contracte real del
productor independent, i verificar que no es fa cap primer intent
econòmic fins que ambdós paquets siguin consistents i actuals.
No flags, migracions, desplegament ni merge a main.
