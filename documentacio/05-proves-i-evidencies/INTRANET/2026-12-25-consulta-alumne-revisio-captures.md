# Consulta alumne — correcció de regressions visibles a DEV (25/12/2026)

Referències: DEC-INTRA-CONSULTA-V12-READ-2026-12-25-01,
DEC-INTRA-CONSULTA-V12-PARITAT-2026-12-25-01,
DEC-INTRA-CONSULTA-CINC-HTML-2026-12-25-01 i DEC-INTRA-SHELL-COMU-2026-12-25-01.
La responsable lliura de nou les cinc maquetes HTML (Consulta alumne, Consulta informació,
Canvi de curs, Baixa de curs, Pagador) i captures amb regressions. No s'incorporen ni dades
personals de les captures ni els valors ficticis dels HTML al runtime.

## Correccions implementades

- Fitxa: aïllar `card-blau` en la fitxa de resultats, eliminar capçalera flotant redundant,
  amplada comuna, graella i etiquetes sobre els valors, accions separades,
  subtítol d'última matrícula, lectura i edició preservades. CSS específic després dels
  CSS de canvi i baixa; el shell comú i el menú continuen vigents.
- Modals: estructura, capçalera #486aa9, botons, peu complet, camps verticals, certificat
  amb títol accessible. No es canvien els estats acadèmics ni els permisos.
- UC111: generació capturada abans del POST, invalidació/avortament en canviar de
  fitxa, timeout, errors visibles; no més càrrega infinita per variable indefinida.
- Canvi de curs: el lector no transaccional usa `ConnexioWeb` (mateix canal de lectura
  que la cerca), sense exigir un compte writer; conservar la transacció
  `LegacyConnexioWeb` quan la passa el propietari de l'escriptura. La tutoria opcional
  no elimina el context llegible. Cap estimació esdevé autorització econòmica.
- Provincia: primer coincidència exacta; segon només CP amb localitat+CP acreditats
  al catàleg actiu i una província única al catàleg històric WEB. Sense estimar
  províncies a partir d'un prefix ni triar entre candidats ambigus.
- Factures: s'ha detectat també desfasament del pin d'inventari del JS UC001
  respecte del main que incorpora el panell opcional UC004. S'actualitza el pin
  de codi al blob `101e159bac21e9f6a14d3d632522d93e94ae9dba`; no s'atorga
  l'aprovació privada `SIF_UC001_APPROVED_JS_BLOB` ni s'alteren els pins de sessió.
  El botó de ruta UC007 usa la preflight completa del destí, no només els
  dos flags. En cas contrari es reutilitza el lector contextual FULL ja existent,
  amb els documents que tenen relació explícita amb la matrícula. Els PDFs READY
  es poden descarregar només via el canal UC080 existent, amb el seu gate i ACL
  independents. No es recupera cap endpoint GET llegat ni es crea cap document.
  Els imports de factura no es presenten com a deute de la matrícula. Si els
  canals existents no tenen autorització, no hi ha dades de factura inventades.

## Abast i estat

No s'activa cap flag, no es canvia cap secret, pin d'aprovació, ACL, permís de BD,
transacció fiscal, estat de release ni escriptor. Es corregeixen regressions de codi;
això no equival a paritat visual i funcional completa ni a GO operatiu.

- **PROVAT** localment: 13 suites Node (async-race, economic-history, economic-race,
  incoming-transfer, pay-invitation, read-isolation, reminder-payer, v12-context,
  v12-html, v12-paritat, v12-shell, withdrawal-transfer, uc111-race); contracte
  sense BD de PDF contextual i província (PHP WASM); sintaxi PHP modificada i JS.
- **NO VERIFICAT**: navegació amb browser real (el binari de Chromium no està
  instal·lat al runtime), sessió autenticada DEV, SQL real, observacions, journal
  d'identitat, Moodle, PAY, SIF, PDF real, paritat dels cinc HTML en pantalla,
  canvis/baixes confirmats i desplegament. Les suites són proves aïllades, no E2E.
- Evidència necessària per als avisos encara visibles en DEV: correlació de
  `INTRA_DEV_STUDENT_CONSULTATION_FAIL` (stage, mysql_errno, sqlstate), lectura
  `aobservacions`, presència/permisos del journal `academic_identity_projection_history`,
  connexió i resposta d'economia SIF, ruta Moodle de l'aula i prerequisits
  UC001/UC080. No desactivar la verificació acadèmica ni simular imports, pagadors
  o disponibilitat de fons. Corregir fonts/infraestructura amb l'evidència real.

**Següent pas:** desplegar només els fitxers revisats de la branca fusionada i
comparar amb les cinc maquetes usant una sessió DEV autoritzada i una matrícula
de prova, incloent els casos de no-factura i múltiples factures. Registrar
evidència física abans de considerar Consulta alumne tancada.
