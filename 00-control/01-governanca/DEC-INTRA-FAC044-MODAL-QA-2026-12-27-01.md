# DEC-INTRA-FAC044-MODAL-QA-2026-12-27-01 · Revisió del modal i dades DEV

**Data/estat:** 27/12/2026 · ACORDADA en l'abast de la correcció sol·licitada per Meriem (captures i instrucció de revisar gestió de devolucions, corregir les incidències i preparar les proves dels casos ficticis; mode transitori, cap flag ni simulació).
**Abast:** FAC-044, FAC-004, UC028, UC007/UC080; Intranet i preparació QA DEV; cap regla fiscal nova.

**Decisió:** recuperar contrast del títol, selecció TPV Redsys, accés a la factura individual i diagnòstic honest dels permisos de justificant, referència, decisions, incidència i cancel·lació. Mantenir els circuits natius amb les seves ACL, gates, evidència i propietaris. Conservar diners requereix protecció acreditada; el canvi pendent només es presenta per anul·lació de curs. No convertir expedients de consulta en autorització econòmica; generar casos operatius separats pels productors existents. No executar moviments bancaris des del modal, ni fabricar documents fiscals o justificants. La vista contextual UC007 només pot usar lectura autoritzada de les matrícules del cas i el PDF UC080 verificat; no depèn de l'aprovació del visor complet. Rectificar l'inventari estàtic del JS no equival a aprovar el pin runtime. No se substitueix cap decisió fiscal ni cap gate.

**Alternatives descartades:** permetre escriptures sobre expedients QA ficticis; omplir justificants/referències de mostra com a prova d'acreditació; saltar el gate UC001 o construir una URL PDF a partir d'un número de factura. Risc fiscal i d'atribució; es mantenen les reserves intactes.

**Traçabilitat:** [evidència i desplegament](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-fac044-modal-qa.md), [inventari viu](../03-inventaris/inventari-funcional-intranet.md) i [preparació operativa](../../sif/database/dev-fixtures/fac044/README-operatiu-web-sif.md). Complementa DEC-INTRA-FAC044-BLOQUEJOS-DEV-2026-12-27-01 i DEC-INTRA-SHELL-COMU-2026-12-25-01.

**Lliurament:** DOCUMENTAT i IMPLEMENTAT; proves focals locals, QA visual, HTTP, MySQL i desplegament DEV/PRE/PROD NV. Cap flag ni simulació de runtime.
