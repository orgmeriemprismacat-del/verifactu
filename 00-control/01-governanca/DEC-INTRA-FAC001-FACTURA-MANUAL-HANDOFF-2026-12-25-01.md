# DEC-INTRA-FAC001-FACTURA-MANUAL-HANDOFF-2026-12-25-01 — Accions per moviment i traspàs de context a Factura manual

**Estat:** ACORDADA per Meriem el 25/12/2026, implementada i provada localment; verificació HTTP/MySQL/visual DEV i desplegament NV.

**Aprovació i motiu:** «doncs implementa les tres icones i la connexió amb factura manual amb les dades del cobrament i la inscripció precarregades. integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.» Secretaria ha de poder consultar l'alumne, veure els detalls i iniciar la factura manual quan correspongui, sense interpretar columnes tècniques.

## Contracte FAC-001 → FAC-036

- Tres accions accessibles (consultar alumne amb titular vàlid, detalls del moviment, factura manual). El traspàs només es proposa per autorització amb import positiu, comanda vàlida, titular i data vàlids, absència confirmada al SIF i GESTIÓ i sense coincidències. No s'ofereix amb consulta incompleta, discrepància, devolució, duplicat ni pagament ja registrat.
- L'AJAX de l'analitzador genera una referència opaca de sessió (15 minuts, actor vinculat, invalidació amb una nova anàlisi); cap dada personal o import es traspassa per URL. Factura manual revalida sessió, CSRF, ACL de destinació i READ de l'origen al seu flux DEV existent.
- Cerca canònica de matrícules pendents i amb cobraments, deduplicació per àmbit amb fingerprint. Només se suggereix automàticament un CURS individual inequívoc per titular i títol exacte normalitzat; no equival a vinculació fiscal ni acredita l'edició. Matricula ambigua, àmbits especialistes o discrepàncies requereixen tria/revisió. La selecció passa per la comprovació existent.
- Precarrega referència DS_ORDER i mètode TPV; mostra import, data i concepte del CSV com a context de lectura. El CSV no autoritza l'emissió ni substitueix evidència Redsys/SIF. Conserva tots els controls de cobrament, import i emissió existents.
- Cap alta de pagament/factura a l'analitzador, cap conciliació, cap flag, cap DDL, cap migració. No es modifica el SIF, ni les ACL ni els gates d'emissió, ni el comportament PRE/PROD.

## Alternatives descartades

URL amb imports/DNI manipulables, reutilitzar només cerca de pendents, identificar matrícula per inferència d'edició o preu, registrar automàticament un cobrament del CSV. La presentació de detalls en línia de DEC-INTRA-FAC001-UX-OPERATIVA-2026-12-25-01 queda superada per la finestra accessible; la resta vigent.

## Evidències i traçabilitat

- FAC-001: `IntranetTpvManualHandoff.php`, `analitzadorTPV.php`, pàgina, JS i CSS. FAC-036: `facturaManual.php`, JS i CSS de factura manual.
- PHP WASM 8.5 lint i prova sense BD `tpv-manual-handoff-no-db.php`; Node sintaxi, `tpv-analyzer-shell.test.cjs`, `manual-invoice-enrollment-search.test.cjs`, `manual-workspace-tpv-boundary.test.cjs`. Fixtures locals, no prova MySQL ni hosting. Provar CSV real, permisos, flux de selecció, evidència TPV i validació visual en DEV amb gates vigents; no GO d'emissió/producció.
