# DEC-INTRA-FAC036-BANK-PREVIEW-409-2026-12-29-01 · Validació de referència bancària abans de previsualitzar el correu

**ACORDADA (correcció tècnica):** Meriem, 29/12/2026, demana corregir el 409 de la mostra de correu i integrar a main, en mode transitori i sense activar flags. Complementa DEC-INTRA-MANUAL-REVISIO-PREDEV-2026-12-28-01 i DEC-INTRA-FAC036-DESCARTAR-ROL-AUDITORIA-2026-12-29-01. FAC-010/FAC-036. No nova interpretació fiscal.

## Incidència acreditada

HTTP 409 de PREVIEW a DEV a les 07:03:05 CET; INTRA ref 4c12132bb3eaac4a, PAY ref 201b64ed1e139866: DISPATCH, ManualWorkspaceIndependentIssueService.php:179 (origen de SifException::conflict). La consulta de l'auditoria manual per comanda o referència retorna una fila no concordant amb la proposta. No s'ha consultat la fila física: no es pot afirmar si existeix encara el CHARGE/F1 original, si la referència es reutilitza o si l'auditoria ha quedat sense correspondència després de neteges DEV. El conflicte no és SMTP/PHPMailer ni un gate d'emissió.

## Contracte

- CHECK_BANK_REFERENCE, DEV signat amb la mateixa ACL, consulta els aliases i moviment original mitjançant PaymentRepository i també l'auditoria de transferència independent per referència exacta. FOUND si consta cobrament; REVIEW_REQUIRED si l'auditoria és ambigua, no té cobrament o apunta a un altre UUID; NOT_FOUND només si no hi ha cap evidència d'aquestes fonts. La resposta conserva camps i no exposa identitat, imports ni UUID; lectura fallida tanca el pas.
- Continuar del pas 2 per transferència independent exigeix nova lectura satisfactòria NOT_FOUND; no prova cobrament bancari real. No canvia altres modalitats. Les respostes tardanes després de canviar referència o mode no poden avançar.
- PREVIEW manté empremta, propietari, F1/CHARGE i auditoria concordants. Si hi ha una acreditació sense F1, no s'admet ni amb mateix UUID/empremta. No es canvia l'emissor ni el bloqueig de duplicitats, no es crea una nova comanda per esquivar el conflicte.
- La Intranet tradueix els conflictes bancaris coneguts, conserva HTTP 409, exposa referència opaca PAY si la resposta en conté una de vàlida i la referència INTRA. Si el conflicte apareix durant la mostra PDF o correu, torna al pas 2 conservant l'editor; cap ISSUE ni enviament. Per a referència usada, recuperar el cobrament/factura originals en els circuits de consulta. Si falta evidència, conciliació humana; no inventar una altra referència.
- Alternatives descartades: ometre/actualitzar/esborrar l'auditoria, reutilitzar una referència d'una altra comanda, deixar passar el 409, permetre un enviament o emissió amb una mostra fiscal invàlida, activar flags. No s'autoritzen mutacions de DEV.

## Traçabilitat i proves

Fitxers de runtime: sif/src/Service/ManualWorkspaceIndependentIssueService.php; intranet/app/ajax/facturacio/facturaManual.php; intranet/public/js/facturacio-crear-factura-manual.js (asset cache-busting per hash existent). Sense canvis de secrets, DDL, ACL, flags, document fiscal, SMTP, transport, PRE/PROD. El servei PAY ja és al manifest de desplegament.

DOCUMENTAT/IMPLEMENTAT: candidata. PROVAT: PHP WASM lint 3 fitxers i 10 comprovacions reals de servei/repositori amb fixture PDO sense BD (nou, present, alias, auditoria concordant, òrfena, contradictòria, ambigua, pagament ambigu, lectura fallida, ACL); Node syntax, test bancari, editor i revisió fiscal final PASS. VERIFICAT: causa PHP DEV anterior acreditada; QA HTTP/MySQL/FTP i emissió/SMTP reals no verificades. DESPLEGAT: no.

## FTP i següent pas

Publicar primer la classe PAY a src/Service/ManualWorkspaceIndependentIssueService.php, després AJAX i JS INTRA als paths canònics. Repetir el pas 2 amb referència real no utilitzada i verificar PDF/correu. Referència conflictiva: consultar auditoria, cobrament i factura originals en mode lectura; no eliminar ni reemetre fins conciliació. Cap GO operatiu PRE/PROD ni declaració d'emissió DEV verificada.

## Retest autenticat DEV posterior a #2783 (29/12/2026)

- Inici de sessió recuperat per autenticació normal; la ruta manual carrega. Circuit independent amb referència QA explícitament de mostra no utilitzada i import 1,00 EUR, fitxa existent sense modificar-la. CHECK_BANK_REFERENCE retorna «Referència no localitzada»; pas 3, E1/IVA 0, resum i PDF de mostra SIF disponibles. El pas 4 mostra també l'avís local de província/dades de fitxa, tot i que la proposta amb Girona ha estat acceptada pel SIF; no s'ha desat cap modificació.
- Pas 5: PREVIEW_SIF real de CONTACT i GESTIO retorna mostra completa (assumpte, concepte, total 1,00 EUR, còpia interna, PDF definitiu pendent). Continuar habilitat; s'ha aturat aquí, sense número fiscal, CHARGE, ISSUE, SMTP, DDL, flag, ni accés phpMyAdmin. No s'ha reproduït el 409 per la referència de QA; la referència conflictiva original no ha estat aportada i la conciliació física segueix NV.
- **Discrepància de deployed asset:** el DOM de DEV referencia JS v=c1874d00f061. SHA-256 calculat del blob anterior a #2783 (1d936ab7cc78a23fd894ba6fb4af45dd44375a20, final de línia CRLF) coincideix amb aquest prefix. JS actual de main (046893b6e35d4449bf3a0c6cf858e29874569554) calcula 2015dda77501 (LF) o 189cd7b05906 (CRLF); cap coincideix amb DEV. No queda acreditada la correcció preventiva del pas 2, ni versions exactes PAY/AJAX. Tornar a transferir el JS canònic; recarregar i reprovar NOT_FOUND i una referència original acreditada, sense emissió. QA positiva real de previsualització; desplegament complet i regressió negativa de #2783 NV.

## Retest autenticat DEV després de la nova pujada FTP (30/12/2026)

- **VERIFICAT parcial DEV:** JS servit amb v=25b5f97931ee; coincideix exactament amb el prefix SHA-256 del JS de main (blob b0ebad612d27861a557a5d181886613a4785cd47) en CRLF. Resol la discrepància de l'asset del 29/12; no prova per si sol les versions físiques PHP.
- Circuit independent, mostra de transferència d'1,00 EUR, referència exclusivament QA no utilitzada, sense acreditar pagament real. Consulta NOT_FOUND, Continue bloquejat mentre es consulta abans de passar al pas 3. Proposta E1, fitxa fiscal existent sense modificar, resum i PDF de mostra preparats pel SIF; aprovació expressa de revisió prèvia al correu. Avís local de província/dades de fitxa no bloquejant.
- PREVIEW real a DEV amb CONTACT i GESTIO, successiu: destinatari i còpia interna, assumpte, concepte, total 1,00 EUR, adjunt definitiu pendent d'emissió i botó Continuar habilitat. No s'ha reproduït el 409 per la mostra. Cap ISSUE, enviament SMTP, CHARGE, DDL, flag o accés a phpMyAdmin. Aturat al pas 5, sense confirmació final. No s'ha reproduït el conflicte amb la referència original (no aportada) ni verificat físicament la conciliació, les versions PHP, el PDF definitiu, les cues o l'emissió. Sense GO de PRE/PROD.
