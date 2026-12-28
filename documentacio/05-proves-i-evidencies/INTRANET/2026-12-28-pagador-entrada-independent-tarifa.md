# AL-021 · Entrada independent de tarifa opcional · 28/12/2026

**Base de treball:** `4952ee2cba61b319f4ff61b01d32b63595330e91`. #2668 integrada. [DEC-INTRA-PAGADOR-V2-ENTRADA-2026-12-28-01](../../../00-control/01-governanca/DEC-INTRA-PAGADOR-V2-ENTRADA-2026-12-28-01.md). Encàrrec de Meriem: solucionar el bloqueig mantenint l'abast transitori i els controls.

## Correcció

El render del pagador ja no usa `PREVIEW.active` ni el resultat de la consulta opcional de `preu`. L'entrada és una consulta exacta amb la connexió WEB ja disponible, després de l'evidència econòmica completa i l'ACL d'OTP. Comparteix amb el servei de pagador la mateixa clàusula d'àmbit amb DNI binari, CURS I, estat 1, curs únic i IDPAG no compartit; exigeix ordre positiu i coincidència amb la projecció de pagament. Si és elegible, manté el botó encara que la tarifa falti o sigui ambigua. Si no és elegible o la lectura no queda acreditada, avís i cap botó V2. Les condicions de curs, lectura parcial, legacy OTP i altres entrades no es modifiquen.

La consulta és read-only, sense nous endpoints, transport, escriptures, flags o requisits. El servei continua revalidant totes les operacions, i recupera el resguard abans de la comprovació mutable. Manté forma i ordre dels camps del snapshot existent; no invalida intencionadament els tiquets. Cap canvi a PAY, SIF, motor de diners, saldos, titularitat, fiscalitat o mandats.

## Proves efectuades

- `node --check intranet/public/js/gestio-pagador-v2.js`, `node intranet/tests/payer-v2-corrective.test.cjs` i `node intranet/tests/consulta-alumne-pay-invitation.test.cjs`: **13 blocs PASS** amb codi actual de main i correcció (unitari/estàtic).
- `node --test intranet/tests/consulta-informacio-dev-regressions.test.cjs`: **5 regressions PASS** (lectura parcial i fronteres dels altres apartats, reintents i estètica).
- `python3 intranet/tests/payer-v2-entry-scope-sqlite.py`: **11 comprovacions PASS** sobre SQLite en memòria; adaptació sintàctica només de BINARY MySQL. Cas elegible sense tarifa o amb dues tarifes, DNI/ID incorrecte, 0/M/2, GRUP, IDPAG compartit, curs duplicat o absent. No és una prova MySQL.
- `php intranet/tests/payer-v2-entry-scope.php`: preparada per a classificació d'ordre i HTML real, incloses absència/ambigüitat de tarifa, controls de lectura parcial, ACL, flags, fora DEV i preservació de previsualització de condicions. No executada (PHP CLI absent). Cap prova visual, MySQL, HTTP ni DEV del codi nou.

## Desplegament i acceptació

Publicar conjuntament `intranet/app/IntranetPayerEnrollmentScope.php`, `intranet/app/IntranetPayerV2.php` i `intranet/app/IntranetEnrollmentPaymentReader.php` quan es disposi de les validacions del hosting. No activar flags. Repetir Consulta informació > Pagament amb una matrícula CURS individual Inscrit [1], IDPAG únic i evidència completa: sense dependència de tarifa ha d'aparèixer el gestor amb el disseny existent. Comprovar que una No inscrit [0], ordre compartit, falta d'ACL/evidència o gates OFF no exposen accions V2. Si el lector compartit retorna unavailable abans de l'entrada, revisar `INTRA_DEV_ENROLLMENT_PAYMENT_READ_UNAVAILABLE` (i correcció transversal 503); si falla l'àmbit propi, `INTRA_PAYER_V2_FAIL stage=ENTRY_SCOPE`. Les dues mostres DEV anteriors eren No inscrit [0] i la causa del 503 no s'ha acreditat al servidor. **DEV NV / NO GO operatiu fins a retest.**
