# UC076 — evidència de l'entrada comuna

**62/62 runners PASS; 108 lints PASS; 190 pins PASS; inspector 940 PHP PASS.**
Main `cf062bcf0260d551f0c0f2d6dfd4471adfbc718c`. Codi GitHub
`72890bc63fbc075789e8535941e6e61d7e7aa6a3`, arbre complet
`1e8bef5efde1549c483fb509ecae049326efeb41`, idèntic al checkout net provat
local `7169f8eddec55ada770b0b506eec0c0529dc3bcb`. La diferència d'identitat de
commit correspon a metadades de publicació API, no a fitxers diferents.
Els commits posteriors només afegeixen documentació i evidències.

[Ordres i resultats individuals](results.json) · [Sintaxi](lint.json) ·
[Inspector](sif-inspector.json) · [Pins i barreres](uc009-provenance.log) ·
[Defaults OFF](config-defaults.json) · [Builder](builder.log) ·
[Runner executat, còpia exacta](executed-runner.py.txt) ·
[Wrapper PHP loopback emprat](php-loopback-fixture.sh.txt).

| Prova nova o afectada | Resultat i límit |
| --- | --- |
| Selecció fins a productor/executor SIF | 26 PASS; SQLite en memòria, serveis i repositoris canònics, aprovació/execució/audit, identitat/actor/caducitat/incertesa. |
| Selecció client | 11 PASS; DOM/fetch doblats, no HTTP real. |
| Entrada comuna HTTP | 20 PASS; PHP, sessió/origen/CSRF/adaptadors reals; autenticació i SIF doblats. Sense DB o writer fiscal. |
| Entrada comuna Chromium | 6 PASS; DOM/POST/navegació reals, HTTP sintètic. |
| Consumidor UC076 | Workflow38/access19/sessió7/gates7/DOM13 PASS; serveis SQLite o fixtures segons runner. |
| Comuna backend | Lectura90/estat82/context58/família41/documents83/workflow35 PASS; gateways/projeccions de fixture. |
| Comuna client | Chromium lectura40/estat11/documents14/workflow20 PASS; DOM/fetch workflow27 PASS. |
| Comuna PHP HTTP | Lectura65, workflow/HMAC64 PASS; loopback amb identitat i SIF sintètics, cap emissió fiscal real. |
| UC074/075, AEAT, main UC008/081 | Runners previs reexecutats al nou arbre; resultats individuals al JSON. No es transfereixen PASS de talls anteriors. |

PHP8.4.27 en Docker `verifactu-php:8.4` (imatge registrada al JSON), Node24.19,
Chromium real del sistema (versió al JSON). PHP puro/SQLite amb xarxa desactivada
i repo readonly; la prova HTTP nova viu dins del mateix contenidor sense xarxa
externa. Les dues proves comunes PHP/Chromium/HMAC usen network host només per
comunicar fixtures de loopback generades sota `/tmp`; no munten configuració del
projecte o secrets. El navegador intercepta HTTP sintètic en les proves de DOM.

Builder canònic local: **2.713 fitxers seleccionats**, 2.716 fitxers físics amb
metadades de paquet; `readyToActivate=false`, `containsSecrets=false`, cap runtime
absent. No es publica el paquet. No acredita un paquet autònom d'Intranet.

Regressió reproduïda: buidar fets deixava dirty=true i bloquejava navegació de
família a la prova comuna PHP/Chromium. Fix reconciliat amb el front concurrent
#1333 `3278c3e85`, que corregia la mateixa causa; es preserven país inicial i
respostes de components retirats. Contraprova lectura65 PASS. El guard separat
d'incertesa bloqueja la sortida UC076 fins i tot després de descartar/editar.

**Revisió estàtica executada:** sintaxi, 190 pins/barreres, closure físic, tres
mètodes de contracte UI i defaults. **Proves funcionals locals executades:**
62 runners descrits. **CI:** observació separada després de publicació, sense
atribuir-hi els PASS locals. **Entorn NO EXECUTAT / AJORNAT:** global #1309,
MySQL/concurrència/durabilitat/migracions, login/RBAC/hosting reals, HMAC/TLS
entre servidors, AEAT TEST/certificat, PDF/QR/SMTP i E2E d'entorn.

[Recorregut, configuració pendent i consolidació](../../../04-casos-us/UC-076/09-consolidacio-entrada-comuna-2026-10-26.md).
Cap merge, deploy, FTP, migració, activació efectiva o enviament. UC076 continua
en candidata, no integrada a main ni declarada acabada.

Revalidació documental: 374 destinacions relatives inspeccionades, 370 presents;
cap enllaç nou o promogut trencat. Quatre enllaços ja trencats a main es
registren amb fitxer/prova i propietari UC130/UC001 a [la comprovació](document-links.json),
sense modificar aquells fronts. Àncores, URLs remotes i Mermaid no s’han renderitzat.

CI observat al commit publicat `0cf89f42dc4ad4a67d6876c3d2aafe6819f06614`: 36 runs en failure. Cinc jobs UC009/UC054/UC005/SIF inspeccionats amb `steps=[]`; mostra de log 404/BlobNotFound. Causa no exposada; cap error de codi executat acreditat ni PASS de CI. [IDs i observació](ci-observation.json). No es fa rerun del gate ajornat ni es modifiquen workflows.
