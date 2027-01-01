# UC071 · prova inicial del canvi ordinari parcialment pagat (V9.40)

AL-010/AL-011 · PR #3033. Candidat DEV, no autorització d'execució. Mateixes decisions comercials, sense nova classificació fiscal: DEC-INTRA-CANVI-DESPESES-20261220, DECISIONS-FRACCIONAMENT-2026-10-11, DEC-INTRA-UC071-WEB-REUSE. No moneder, consentiment nou, fiscalitat o emissor.

## Correcció

El circuit existent MANUAL_REPLACEMENT per una sola F1 prèvia amb cobrament parcial ja permet la substitució acreditada. S'endureix la detecció i el NEW (no el replay d'un efecte consumat):

- Abans de preparar un draft de destí, la relació exclusiva de l'original conserva el seu IDPAG i la rectificativa UC074/UC005 ha de ser posterior a l'original rectificat.
- La captura i la relectura de l'evidència final exigeixen l'IDPAG original i el nou IDPAG reservat, diferents i coincidents amb les relacions ORIGIN de les seves F1; ordre fiscal original RECTIFIED → rectificativa ISSUED → destí ISSUED.
- Amb cobertura completa i pendent positiu, el destí ha de tenir la F1 UC004 vàlida, línia de matrícula, despeses separades quan pertoca, claim únic i confirmació fiscal UC069 real (inclòs perfil fiscal). La comprovació es repeteix abans de consumir el NEW i dins la transacció que precedeix el debit. No es creen claims ni ACKs. Amb una factura només de cobrament segueix vigent el seu contracte; no es converteix en una factura emesa abans de cobrar.
- El modal, Template.php i la política de represa no es modifiquen.

## Prova sintètica amb una mateixa operació

| Magnitud | Import |
|---|---:|
| Curs original i factura prèvia F1 | 80,00 |
| Cobrament original acreditat a la fixture | 30,00 |
| Curs destí | 80,00 |
| Nova despesa de gestió | 15,00 |
| Total nova F1 | 95,00 |
| Traspàs (identitat de cobrament preservada) | 30,00 |
| Pendent curs + despesa | 50,00 + 15,00 |
| Pendent PAY | 65,00 |
| Import vinculat a l'origen després del traspàs | 0,00 |

El test PHP invoca els contractes reals d'entrada, cobertura fiscal, identitat, projecció WEB, represa, verificació de journal/ACKs i routing PAY amb fixtures. Verifica tant el cas sense despesa (pendent 50,00) com amb 15,00 de despesa (pendent 65,00), sense nova factura en el cobrament de la diferència; rebutja IDPAG incorrecte/compartit, relació incorrecta, ordre fiscal inconsistent, debit superior al disponible, ACK absent, moviment duplicat i un nou intent després d'incertesa. El test DOM recorre la mateixa sol·licitud (una confirmació i clics duplicats també a cada represa): previsualització → evidència pendent → preparació → PAY origen bloquejat → destí i fiscalitat pendent → Moodle pendent → comunicacions → resultat WEB terminal. Respostes del servidor simulades, no efectes reals; no s'ha signat ni publicat cap evidència operativa.

## Estat QA

PHP 8.5 WASM sense BD 39/40 PASS: publicació/represa POSIX no qualificada, mateix bloqueig de flock del runtime que V9.39. Lint 18/18 PASS; Node 22/22 PASS; Chromium DOM PASS, layout 1280/390 px sense overflow i amb capçalera i tancament originals. El test estàtic valida la connexió UC004/UC069 abans de la signatura i debit; les consultes SQL reals no s'han executat.

Intent d'obrir Intranet DEV: sessió caducada (401), pantalla d'accés disponible. No hi ha una prova autenticada ni confirmació que DEV contingui aquesta branca. Validació real amb una matrícula de prova, signants independents, PHP natiu/MySQL i comprovació PAY/Redsys, Moodle i SMTP continua pendent. Sense GO, merge a main, desplegament, migracions, flags ni efectes econòmics/fiscals reals.
