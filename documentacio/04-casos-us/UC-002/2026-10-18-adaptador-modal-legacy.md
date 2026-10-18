# UC-002 / UC-023 — Consumidor transitori segur del modal econòmic llegat

**Data:** 18/10/2026 · **main de partida:** `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc` · **branca pròpia derivada de main**, per no incorporar ni sobreescriure les versions antigues de `intranet/alumnes-mostrar-alumne.php` a #903.

## Camí antic verificat

`codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` (blob `e2c11a4db8b19b3783ac859a46fabe1ea91dec95`) defineix `guardarPagamentInfo('save'|'save-send')`. Tots dos casos llegeixen el mateix modal `#modalConsultaInformacio #dades-pagament` i fan **GET** sobre `guardarDadesPagament_ConsultaInformacio.php` o `guardarEnviarDadesPagament_ConsultaInformacio.php`, enviant `idInsc,apagar,pagament,datapag,idpag,pagobs,fraccio,comfraccio,factura,datarec,rec,recPag`.

La segona ruta llegat, blob `627575a766158d3d26013ffb82c041131c2ad5d2`, enllaça dues operacions diferents, `guardarDadesPagament_modalsresultatCerca` i `enviarNotificacioObsPagament_modalsresultatCerca`; no és una notificació de rebut monetari i **NO** es pot reutilitzar `MANUAL_COURSE_RECEIPT`. Les dues rutes canòniques a `intranet/ajax/alumnes/` continuen responent 410 sense mutacions.

## Codi efectivament implementat

- `intranet/js/uc002-legacy-modal-guard.js`: listener natiu en fase **capture**, anterior al handler jQuery antic `#dades-pagament`. Intercepta `editar-apartat`, `save-result` i `send-result`; aplica `preventDefault`, `stopPropagation` i `stopImmediatePropagation`. Renderitza avisos amb `textContent` i un enllaç mateix origen a `/alumnes/pagaments/`. No fa GET, POST, fetch, cap actualització, cap reenviament ni generació de factura.
- `intranet/alumnes-mostrar-alumne.php`: carrega la barrera al costat del JS legacy, sense condicionar el bloqueig de seguretat a un flag. Les altres funcionalitats de consulta alumne conserven el seu codi.
- `intranet/tests/uc002-legacy-modal-guard.test.cjs`: escenaris Node de fase capture, clics no relacionats, bloqueig de save/save-send/edició econòmica, avís sense injectar HTML, repetits i absència de xarxa.

## Abast del que es pot declarar tancat

**Implementat en branca:** substitució de les crides legacy GET per una denegació explícita amb instrucció operativa; bloqueig abans dels handlers, de manera que el 410 no depèn només de la ruta del servidor.

**Encara no implementat:** desament de notes/observacions en un servei separat de només metadades i `save-send` amb outbox propi i receptor verificat. No tractar un pagament manual, una fracció, una reclamació o una notificació històrica com si fossin simples notes. Tampoc modificar els camps `A_PAGAR`, `PAGAMENT`, `IDPAG`, `FRACCIO`, `FACTURA_RELACIONADA`, dates de reclamació o `REC` des d'aquest camí. Els consumers antics deixen d'escriure; **no s'ha implementat encara la substitució funcional completa de les notes**.

La primera F1 manual sense factura, d'altra banda, té preflight a #929 però **NO** emissor fiscal verificat. `CommercialCourseInvoiceCoverageRepository::lockAndAssertCanIssue` a main restringeix la via parcial a `REDSYS` amb signatura i `DS_ORDER`; una referència de banc introduïda al navegador no ho substitueix. El programa nou no altera el servei fiscal ni duplica #929.

**Estat UC-002:** parcial/no-go. **Proves obligatòries després de la integració:** Node canònic, navegador click/capture, PHP HTTP 410, sessió/ACL de consulta alumne, ambdós canals, no-writes en WEB/SIF; emissor UC-023 exigeix aprovació fiscal específica i evidència bancària real. Cap merge, DDL, FTP, canvi de flag o correu d'aquest lot.
