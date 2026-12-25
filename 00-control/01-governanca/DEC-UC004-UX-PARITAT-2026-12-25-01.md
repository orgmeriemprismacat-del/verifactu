# DEC-UC004-UX-PARITAT-2026-12-25-01 — Paritat visual original i estil compartit

**Petició de Meriem, 25/12/2026:** corregir la presentació de Generar factura abans de pagar, comparada amb l'original; unificar amb l'estil dels apartats nous acordat, no recuperar la intranet antiga.

Captures de DEV: el CSS general de portada (.card-blau, .card-header, #content-page) imposa capçalera flotant, marges i alineació centrada. Original: capçaleres blaves, cerca ampla, taules de files alternes amb accions circulars i formulari compacte. Es manté DEC-INTRA-SHELL-COMU-2026-12-25-01 i DEC-UC004-SHELL-2026-12-25-01: no duplicar navegació; paleta #496baa; controls i tipografia coherents amb els nous apartats. CSS confinat a #uc004-workspace; no aplicar les classes de la portada. Capçalera blava integrada, cerca ampla, taules amb scroll i selecció, camps fiscals en grups compactes adaptables, revisió de factura amb receptor i línies i resum d'emissió. Els camps fiscals estàtics mantenen exactament els IDs, valors inicials, camps obligatoris i opcions previs. No s'inventa cap número fiscal ni QR en esborrany. Es conserva previsualització signada i descàrrega real quan READY.

Alternativa descartada: tornar al frontend original amb dependències i escriptures antigues o aplicar canvis globals al CSS. No modificar ACL, contracte UC004-V4, endpoints, restriccions del mateix curs/edició, gates ni flags. Cap desplegament.

Proves: Node 9/9 i sintaxi JS PASS, lint PHP WASM dels fitxers modificats PASS. Intent de navegador local bloquejat per executable Chromium absent; QA visual real DEV, HTTP, MySQL i emissió NV. FTP dels quatre fitxers runtime modificats i recàrrega. No GO de release.
