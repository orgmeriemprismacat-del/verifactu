# UC075 — evidència de la implementació consolidada

**Codi provat:** `72969168e13a60eb1131acaca7b11f6a179f8e09`, fill de main
`46da43261aa29de0360ac4d99bf7830c6a7c5e6a` i candidata #1332
`5df0d1d717221fb590f512f966e80c61974376b6`. Arbre a
[tested-source.json](tested-source.json). Els commits posteriors documenten
resultats; el runtime es conserva. No hi ha fusió a main ni desplegament.

**PASS final:96/96 runners**, [ordres, exits, àmbits i logs](results.json).
No són96 proves d'entorn ni una suma d'assertions independents. Es proven
serveis i repositoris reals amb models SQL/PDO/SQLite en memòria, sessions de
fitxer, HTTP/HMAC loopback i DOM/Chromium amb transport sintètic.

Inclou l'aprovació UC074 → writer UC075 → registre/control/cadena/cua/audit,
font immutable, denegacions, pèrdua de resposta i represa, handoff a un altre
executor, rebuig AEAT i dades inconsistents, més regressions UC005/076 i les
fronteres AEAT/identitat compartides. No s'ha canviat el worker per passar-les.

La [primera passada](results-initial.json) conserva95 PASS/1 FAIL: el PHP8.4.24
triat per al fixture HTTP UC005 no tenia cURL. El runtime exigeix cURL i va
retornar503 abans d'autoritzar. La mateixa prova amb PHP8.4.27+cURL passa
64 comprovacions,8 peticions HMAC i un únic confirm sintètic. Es conserven el
[log inicial](test-invoice-treatment-workflow-http-without-curl.log) i el
[log corregit](test-invoice-treatment-workflow-http.log). Aplicació intacta.
Les altres95 proves no es repeteixen sense necessitat; `results.json` identifica
la repetició i el seu motiu.

**Revisió estàtica executada:**

- [114 lints PHP/JS PASS](lint.json).
- [Inspector canònic:988 PHP, zero absències/errors](sif-inspector.log).
- [Comprovador/loader de main:190 binds i1.956 fonts PASS](provenance.log).
  Ledger de candidata actualitzat; manifest històric immutable, cap guard relaxat.
- [16 fonts UC074 ja integrades però no declarades al manifest](main-manifest-omissions.json):
  només s'hi afegeixen les entrades. Manifest final1.150 SIF/128 WEB/678 WEB-runtime.
- [Fronteres preservades](boundaries.json): original/codi-drive, BD/config SIF,
  worker/cua, comprovadors i manifest històric exactes de main.
- [Builder local existent](builder.json):2.764 fitxers, readyToActivate=false,
  sense secrets ni dependències absents. Paquet temporal fora de Git, no publicat.

[Contraproves UI sobre5df](counterproof-ui-base5df.json): la revisió aprovada
del SIF i la frontera PRE/PROD no s'exigien abans. Aquests FAIL són reproduccions
històriques deliberades; les regressions equivalents passen al nou codi.
La revisió independent també ha reproduït i resolt el contracte SENT/REJECTED,
la carrera de font abans d'aprovació i la manca d'audit en recuperació comuna.

Per reproduir amb PHP8.4 amb PDO SQLite, DOM i cURL, Node/Playwright i Chromium:

```sh
python3 documentacio/05-proves-i-evidencies/UC-075/2026-10-26-finalitzacio/run-local.py \
  --php php --php-http php --output /tmp/uc075-final-results
```

[Allowlist exacta](runner-list.json). Al taller s'ha usat PHP8.4.27 Docker amb
xarxa externa desactivada i repositori de només lectura per a les proves PHP;
Node24.19/Chromium locals. Els fixtures HTTP usen localhost amb identitat i
upstream sintètics. La repetició amb cURL ha usat la imatge PHP ja disponible,
amb xarxa host només per connectar els dos fixtures localhost; no BD ni serveis
PrisMa. Les ordres concretes del taller són a `results.json`.

**NO EXECUTAT / AJORNAT:** global#1309; MySQL i migracions, locks/concurrència/
constraints/durabilitat reals; login/RBAC/hosting PrisMa; HMAC/TLS entre servidors;
certificat i AEAT TEST; PDF/QR/SMTP i E2E d'entorn. Sense flags, pins/credencials
efectius, FTP, correu o enviament real.

[Dossier vigent, recorregut i pendents](../../../04-casos-us/UC-075/2026-10-26-finalitzacio-implementacio.md)
· [169 fitxers revalidats i procedència](../../../04-casos-us/UC-075/2026-10-26-fonts-finalitzacio.json).
Integració autoritzada, configuració/validació fiscal efectiva i proves d'entorn
continuen separades de la implementació provada localment.


## Publicació i CI remota observades

Publicació `5dee99cd84f323474a8b5ce20e297e5414c97145` a la mateixa PR#1332.
[15 fitxers crítics llegits de GitHub](published-files.json) coincideixen amb
els blobs locals provats. Main46da i els heads font1316/1333 s'han reconsultat
sense canvis; no s'han sobreescrit ni fusionat.

[CI remota d'aquell tall](ci-observation.json):40 workflows FAILURE. Quatre
workflows inspeccionats (cinc jobs) exposen `steps:null`; mostra de log
404/BlobNotFound. Causa i execució no establertes: cap PASS remot, ni atribució
sense prova a un error d'aplicació. No rerun manual ni execució del gate global
ajornat. La restricció de CI és un pendent d'integració, separat dels96 PASS locals.


El control posterior a la documentació ha detectat el pin antic del registre de
decisions. S'ha refrescat la seva vinculació al ledger existent, sense tocar
comprovadors ni runtime. [Comprovador final PASS](final-provenance.log):190
vinculacions/1.956 fonts. Les fonts d'aplicació continuen byte-idèntiques al
codi729 provat; no es trasllada cap PASS d'un runtime diferent.
