# UC071 · primera despesa coberta i F1 impagada mixta (V5)

**PR:** #3033. **Data:** 01/01/2027. **Estat:** candidat DEV, NO GO operatiu.
**Inventari:** AL-010 i AL-011. **Governança:** [DEC-INTRA-CANVI-DESPESES-20261220](../../../00-control/01-governanca/DEC-INTRA-CANVI-DESPESES-20261220.md).
Implementació del mateix criteri comercial i fiscal ja documentat per V3/V4; no es canvia la política d'IVA, de rectificació o de devolució. PENDENT VALIDACIÓ FISCAL i E2E real.

## Problema i correcció

V3 admetia una F1 dedicada UC004 sense cobrament, combinada amb una o diverses F1 directament cobrades. V4 admetia la primera despesa de gestió coberta íntegrament, però excloïa explícitament aquesta F1 impagada. La combinació no era executable pel productor natiu.

- `UC071_FISCAL_ISSUE_PLAN_V5` i `UC071_MULTI_FISCAL_HANDOFF_V5`: manté els plans i segells V1–V4 immutables. V5 obliga a identificar exactament una F1 impagada de forma independent, mai com un lot ni com una reserva.
- El descobridor natiu accepta el cas només si la família d'origen és completa i tots els rebuts són directes i atribuïts. Selecciona l'esquema V5 a la preparació. Abans del primer efecte fiscal, el productor torna a comprovar F1, origen, IDPAG, ALTA, claim UC004, absència d'assignació/moviment, titular, casos UC074 i composició de totes les línies d'origen. Mateix propietari UC005 i emissor F1; no crea cap autorització UC004 ni altre cobrament.
- La F1 impagada es rectifica íntegrament, sense parella econòmica fictícia. Una nova F1 conté curs i despesa separada; el total es cobreix només amb els diners reals. L'excés roman a l'origen sota la reserva FAC044 existent; cap moneder ni saldo disponible.
- El handoff durador i el lector CURS/PAY vinculen el segell de la F1 sense cobrament, els parells reals de traspàs i la línia de despesa. Un nou cobrament sobre el total íntegrament cobert continua rebutjat. No es canvien les pàgines, Template.php, ACL, flags, migracions o escriptors externs.

## Proves locals

Exemple: dos F1 d'origen amb rebuts de 30 i 60 €, una tercera F1 UC004 sense rebut; destinació 60 € + 5 € de gestió. Traspàs 65 €, reserva a l'origen 25 €. Alternativa: un rebut de 65 € i una F1 impagada, sense reserva. Es verifiquen el mateix traspàs i reserva que V4, el segell nou i el rebuig de rol/esquema incorrectes, import alterat, despesa acumulada no acreditada, F1 impagada amb lot, duplicat o claim absent i nou cobrament indegut.

- `sif/tests/course-change-native-surplus-no-db.php`, `sif/tests/course-change-native-collection-no-db.php`: PASS a PHP 8.5 WASM (incloent V5 i regressions V1–V4).
- `sif/tests/course-change-native-surplus-no-db.cjs`: PASS, contracte de connexió del productor, descobridor i handoff.
- Regressió seleccionada del canvi de curs: 21/21 Node i 36/37 PHP 8.5 WASM. `course-change-publication-resume-no-db.php`: NV en aquest runtime (protecció de lock/permissions POSIX de publicació; no rebaixada). Les dues proves PHP modificades s'han repetit amb la verificació addicional dels parells del lector V5.

## Pendents reals

No es dona per funcional el circuit complet encara: despeses parcials amb diverses F1 requereixen l'emissió UC004 real i la conciliació del cobrament posterior; cadenes amb despeses acumulades i lots transferits necessiten una verificació històrica completa. No substituir evidències independents per un supòsit o un consentiment inventat. Qualificar les signatures i els escriptors, POSIX/PHP natiu, MySQL, HTTP/SIF/WEB/PAY/Moodle/avisos a DEV. Cap prova de cobrament real, migració o desplegament executada. V9 no modificada.
