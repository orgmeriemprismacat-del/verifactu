# UC-018 — Regal concret per un altre curs de les mateixes hores

Data: 2026-11-27. Candidata independent sobre main; NO-GO de merge/desplegament.

## Contracte recuperat, no ampliació fiscal
La incidència reportada el 27/11 és una divergència amb `BescanviaRegal.php::mostrarCursos()` i el contracte preexistent UC18-PRE-002 / UC18-GAP-010 de la fitxa funcional preservada a la PR #160 (ca6bfd1099397a1e09126866cb5b599196954ac0). La selecció d'un curs diferent de les mateixes hores abans del bescanvi és una elecció de matrícula, no un canvi d'una matrícula existent. Es preserven la factura/cobrament de compra, el FACE_VALUE, la compensació única i el snapshot immutable.

Es recupera només la branca de validació d'hores en el resolver i el stager, sense importar tota la #160. El curs original es resol per hores positives unívoques a l'històric del catàleg i l'alternatiu per CURS/ANY/MES. Absència o ambigüitat: 409, sense ampliar drets. No s'infereix equivalència de preu de catàleg; romanents, diferències de valor i caducitat continuen fora d'abast. El criteri de dades ambigües és conservador i requereix revisió manual.

## Evidència
S'han afegit sis regressions a cadascuna de les dues classes d'integració: alternativa d'hores iguals, hores diferents, manipulació del snapshot, origen ambigu, origen absent i edició de destí absent. Es mantenen les proves existents. Verificació efectuada: lectura de les fonts i comprovació dels quatre blobs recuperats de la branca. No s'han executat PHP, MySQL ni CI.

## Dependències i límits
#722, #1916, #1962 (solapament a GiftEnrollmentStager.php i la seva classe de proves; reconciliar deltes) i #160 (font). Respectar DEC-UC017-UC018-REPRESA-2026-11-23-01, en branca #1962. No es declara una nova decisió funcional ni fiscal. La validació WEB abans d'inserir la inscripció, els tokens i els regals històrics són fronts separats i no queden resolts en aquesta candidata. Pendent validar en DEV que la selecció, matrícula, consum únic i compensació completen el flux, sense noves factures/CHARGE. Sense DDL, canvi de flags, merge ni desplegament.
