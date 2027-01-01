# UC071 — Verificació V9, PHP 8.5 i conciliació de main (01/01/2027)

PR #3033, AL-010/AL-011. Revisió contra el candidat `ff2b3ab0a23b7a536797a44442026792cd757298` i main observat `3990b975e0c55225eb962ba6ba4936c928e8b0a9`.

## Correccions

- Dos rebuigs del pla de reserva FAC044 llançaven una classe DomainException sense el namespace global. Ara els casos amb rebut original absent o fora d'àmbit tornen el rebuig de domini previst, sense efectes.
- Diagnòstic V9: el transport autenticat natiu pot funcionar sense la closure opcional del fitxer privat INTRA. Es distingeix transport configurat de les proves independents i dels fences; cap permís ni aprovació es relaxa. Quan la càrrega privada falla no s'anuncia transport disponible.
- Es manté el modal compartit de Secretaria: paleta aprovada, X a la dreta, documents, dades, efectes, correus i imports; espai addicional a les etiquetes de la comparativa estreta i focus de títol no interactiu. Versió de cache CSS/JS renovada.
- S'ajusten les fixtures antigues al contracte vigent: atribució de línies FULL amb ID i UUID, límit real de cinquanta entrades d'historial, checkpoint de comunicació/ACK, tractaments de devolució i reserva amb despeses, revisió amb Moodle, Tutoria i PAY reals. Es proven dues disposicions noves del test de FAC044, línies duplicades/alienes, idempotència del comandament i diagnòstic natiu.
- Conciliació del canvi de main a Redsys: es conserva la prova signada de retirada del denegat en PROD qualificada incorporada a main i el circuit UC071 DEV. No s'activen flags.

## Resultats de proves

- 21 suites Node locals: PASS (fixtures i contractes de codi).
- PHP 8.5 via runtime WASM aïllat, amb OpenSSL i claus efímeres de prova: 36/37 suites sense BD PASS, incloses 181 assertions del comandament, 112 de l'owner, 35 de replay, evidències natives, cobertura multi-F1, reserves, devolucions, Moodle, invitació impagada i correus.
- L'única suite no validada és `course-change-publication-resume-no-db.php`: el sistema de fitxers WASM crea l'inode amb mode 0666 tot i `umask(0077)` (reproduït separadament); la protecció de fitxer privat rebutja l'accés correctament. Cal repetir la prova en PHP CLI POSIX real; no s'ha relaxat la protecció.
- Chromium real, sense xarxa, dades fictícies, DOM de la pàgina compartida, Bootstrap 5.3.3 i CSS reals de la branca: PASS del test V9, càrrega de destí obsoleta rebutjada, ajust justificat, previsualització, confirmació única, represa sense imports, pendents i resultat terminal. Comprovació visual i geomètrica a 1280 i 390 px: fons capçalera #486aa9, X #f0f8ff dreta, editor i revisió, footer comú ocult, sense desbordament horitzontal del cos.
- No s'ha contactat cap BD, Moodle, TPV, AEAT ni SMTP real. Aquestes proves no qualifiquen el desplegament.

## Estat

No és un GO funcional: cal qualificar els productors/signatures independents reals i la represa física sota MySQL/DEV. Continua la revisió manual/REVIEW quan la fiscalitat no té prova admissible (històrics NO_VERIFACTU sense ALTA immutable, fonts compartides i combinacions multiàmbit de despeses/excés no cobertes). No es fabriquen autoritzacions, cobraments, saldos ni consentiments.
