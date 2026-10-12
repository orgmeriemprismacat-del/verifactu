# REVIEW Redsys — continuació després de #698

**Baseline inspeccionada:** main `224deb379e2ea9a8d875b4b00de2e3340392a385`; fusió #698 `d59229027b6167b9370cb90f4243c362c9337206`.
**Decisions:** DEC-REDSYS-REVIEW-FIRST-2026-10-12-01 i DEC-REDSYS-2026-10-12-01.

## Resultat de revisió estàtica

El receptor conserva el guard de primera autorització només per PENDING no caducada. La lectura d'intenció i notificació és amb FOR UPDATE dins la transacció. REVIEW es persisteix abans del commit sense encolar job; el replay idèntic manté la revisió i la incidència idempotent. El flux d'una notificació ja VALIDATED continua llegint el job existent, sense reencuar-lo. Cap canvi al servei de producció en aquesta continuació.

## Regressió ampliada, pendent d'execució

- Primer callback i replay: CURS, PACK, GRUP, REGAL i USOC_ALUMNE, tant amb EXPIRES_AT NULL com futur: 10 combinacions.
- Denegació bancària sobre intenció REVIEW: els 5 canals, notificació ERROR, intenció encara REVIEW, sense job/factura/CHARGE/assignació/AEAT.
- Replay amb hash divergent després de primera autorització REVIEW: els 5 canals, conflicte 409, evidència original intacta, sense job/factura/CHARGE/assignació/AEAT.
- PACK crea intenció mitjançant el servei real amb dos cursos de 40.00, ordinals 1/2, IDPAG 700 i pack 700; REGAL amb gift 700 de 80.00, codi explícit i IDPAG NULL. No es muta SOURCE_TYPE per saltar validadors ni s'insereix una intenció directament.
- Els casos previs de notificació acceptada i caducitat posterior es conserven.

**PROVAT PHP/MySQL:** NO EXECUTAT. PHP i MySQL no disponibles en aquest runtime; sense accés als entorns remots de prova. La revisió de fixtures contra validadors és estàtica, no equival a executar-los. No reusar els 65 PASS de #660 per aquesta ampliació.
**VERIFICAT al hosting / DESPLEGAT:** NO. #699 continua oberta per E2E.

No preparar ni desplegar DEV/TEST en aquesta continuació: la responsable ha deixat aquesta preparació pendent. Quan es reprengui, el servidor es gestiona per FTPS, navegador i phpMyAdmin, sense Bash/SSH. El runner TestDatabase::fresh() continua reservat a BD aïllada sif_test*; no convertir-lo en endpoint públic ni executar-lo contra sif_dev/sif_pre.
