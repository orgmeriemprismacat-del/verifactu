# UC-009 — SENT no equival a acceptació fiscal (16/10/2026)

**Base de lectura i branca candidata:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. Canvi exclusivament de presentació del panell i regressió estàtica. **DRAFT, no integrada a main, no desplegada; UC-009 continua oberta.**

## Regla vigent i defecte

La cua fiscal `fiscal_queue.STATUS=SENT` identifica una remissió remota processada. **No és una acreditació d'acceptació fiscal del registre.** Aquesta requereix consultar l'estat remot persistit (`ACCEPTED`, `ACCEPTED_WITH_ERRORS` o `REJECTED`) i l'evidència corresponent. No s'introdueix cap decisió fiscal nova: es respecta la distinció ja documentada al dossier UC-009 i a la PR #877.

Al `main` revisat, `intranet/js/sif-registres-aeat.js` (blob `444a8b5289bb9fef563ace42cb6a00c3f98a92b9`) tenia `SENT: 'text-bg-success'`, el mateix color d'`ACCEPTED`. El llistat i el detall pintaven amb aquesta funció l'estat de **cua**, cosa que podia induir a confondre remissió amb acceptació. La pàgina té una columna separada d'estat AEAT.

## Correcció acotada

- `intranet/js/sif-registres-aeat.js`: `SENT` passa a distintiu neutre; `queueBadge` mostra «Tramesa processada; no implica acceptació AEAT» tant al llistat com al detall. `ACCEPTED` conserva l'estil confirmat i `ACCEPTED_WITH_ERRORS`/`REJECTED` els estils previs.
- `intranet/tests/test-uc009-panel-static.php`: quatre assercions addicionals de regressió per a distinció visual, explicació i ús en els dos consumidors. La prova és **estàtica**, no simula navegador ni acredita el comportament real de l'AEAT.
- **No s'han tocat** el worker, el SOAP, la cua, el ledger, `sif/public/api/aeat/operations.php`, la sessió, la configuració, les migracions ni els flags.

## Frontera i procedència

`intranet/sif-registres-aeat.php` i `intranet/ajax/sif/sifAeat.php` continuen retornant HTTP 503 incondicional abans del bootstrap. **Aquest canvi no activa el panell ni el menú.**

Font històrica UI: `codi-drive/intranet-actual/js/sif-registres-aeat.js`, adaptada al codi canònic. `original/` continua immutable; no cal restituir-lo. Les millores HMAC/TLS, RBAC i el client canònic no es modifiquen.

Aquesta correcció no competeix amb la #877 (diagnòstic de menú), #922 (read model de conflictes d'integritat), ni #924 (preflight REVIEW). La #877 és OPEN/DRAFT i queda pendent; les issues #723 i #732 no es tanquen. Conservar l'històric: els estats de les fitxes del 09/10 queden **SUPERATS PER** els talls posteriors només quant a existència de peces integrades, no pel que fa a requisits o verificacions pendents.

## Comprovacions i acceptació

- Revisió de les rutes i blobs al SHA fixat: **PASS estàtic**.
- Invariants de font comprovats abans de publicar: `SENT` neutre, `ACCEPTED` separat, missatge al llistat i al detall, sense tocar cap tall HTTP. Compilació sintàctica JS en motor V8 aïllat: **PASS** (no és una execució del panell ni `node --check` de checkout complet).
- `php -l` **PASS (1/1)** sobre còpia exacta del test nou: Git blob `22cd404e6170714131c5b4cded76c02af1b887a8` contrastat amb `git hash-object`, PHP 8.4.24. Només sintaxi, no assercions ni accés a fitxers del repositori complet.
- Encara cal executar en checkout complet: `php intranet/tests/test-uc009-panel-static.php`; `php intranet/tests/run-uc009-panel-disabled.php`; `node --check intranet/js/sif-registres-aeat.js`.
- **NO EXECUTAT en aquest lot:** suites PHP/Node sobre checkout complet, navegador real, sessió, RBAC, MySQL, API, SMTP, certificat, AEAT TEST, PRE/PROD i desplegament. No declarar CI PASS sense passos executats.

**Pendent de codi/decisions:** reconciliació selectiva #877, inventaris #723/#732 i tall de sessió/menú/RBAC. **PRE/PROD: NO-GO**; la revisió documental i aquest fix no certifiquen tota la UC.
