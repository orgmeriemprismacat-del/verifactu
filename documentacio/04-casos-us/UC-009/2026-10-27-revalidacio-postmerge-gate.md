# UC-009 — Revalidació postmerge de la clausura PAY/SIF (27/10/2026)

**Tall immutable inspeccionat:** `main@1597450897953a9b8f4252aebec943292a21376b`  
**Abast:** inspecció ESTÀTICA dels Git trees recursius i dels blobs de GitHub, sense executar el codi de negoci, SOAP, migracions ni el runner PHP/Node sobre un checkout complet.  
**Conclusions:** nucli UC-009 integrat a `main`; manifest PAY complet al SHA inspeccionat; gate oficial de 25 controls **PENDENT D'EXECUCIÓ sobre aquest HEAD**; cutover **NO-GO**.

## Procedència de la integració

- [PR #1297](https://github.com/orgmeriemprismacat-del/verifactu/pull/1297): UC-009/UC-054 integrada, sense activació fiscal.
- [PR #1340](https://github.com/orgmeriemprismacat-del/verifactu/pull/1340): UC-077 integrada; recuperació, retry, `REVIEW`, `UNCERTAIN`, `DEAD_LETTER` i alertes segures.
- [PR #1332](https://github.com/orgmeriemprismacat-del/verifactu/pull/1332): integrada abans d'aquest tall; ha resolt la manca de 16 fonts crítiques de UC-074/075/076 detectada anteriorment. No cal portar aquelles fonts una segona vegada.
- [Issue #1309](https://github.com/orgmeriemprismacat-del/verifactu/issues/1309): seguiment del gate i l'acceptació d'entorn; [#712](https://github.com/orgmeriemprismacat-del/verifactu/issues/712): E2E general, independent.

No es modifiquen els manifests històrics d'UC-009 ni les 190 classificacions de procedència. La capa candidata `documentacio/04-casos-us/UC-077/2026-10-26-candidate-provenance.json` continua preservant la relació amb la font històrica, encara que s'hagi actualitzat per als blobs de `main`.

## Execució efectiva d'una auditoria estàtica remota

Consulta dels arbres Git recursius **no truncats** de `sif/`, `web/`, `intranet/`, `documentacio/`, `00-control/` i `.github/`. Comparació de SHA Git contra `release_sources`, `historical_files` i el manifest històric, comprovant presència, duplicats, inventaris i control d'accés inactiu.

| Comprovació | Resultat al SHA |
| --- | --- |
| SIF declarat, existent i sense duplicats | **1.196/1.196** |
| WEB declarat, existent i sense duplicats | **131/131** |
| WEB-runtime declarat, existent i sense duplicats | **696/696** |
| Fonts de release amb blob SHA exacte a la capa candidata | **2.023/2.023** |
| Dependències privades WEB presents, sense duplicats | **89/89** |
| Fonts crítiques PHP/SQL de `sif/src`, `sif/public/api` i migracions | **969**, totes declarades |
| Historial de procedència preservat i lligat al blob actual | **190/190** (163 `UNCHANGED`, 22 `UC077_ADAPTED`, 5 `MAIN_INTEGRATED`) |
| Intersecció WEB / WEB-runtime | **0** |
| Fonts crítiques físiques no declarades | **0** |
| Punts d'entrada `intranet/sif-registres-aeat.php` i `intranet/ajax/sif/sifAeat.php` | **503 incondicional abans de sessió** |
| Plantilla `production.runtime-secrets.example.ini` | `SIF_AEAT_PRODUCTION_ENABLED="0"` |
| Controls estàtics independents agrupats | **12/12 PASS** |

**Límit important:** són comprovacions de noms, SHA, contingut de les barreres i declaracions. No s'ha executat el `check-integrated-manifest.php` original sobre aquest checkout ni cap dels altres 24 fills del runner. No presentar el resultat com a **25/25**.

## Gate executable existent i execució pendent

Des d'un checkout complet del SHA que es vulgui certificar, amb PHP CLI 8.4 i Node 22, sense credencials operatives:

```bash
php -l sif/scripts/run-uc009-offline.php
php sif/tests/run-uc009-offline-gate-selftest.php
php sif/scripts/run-uc009-offline.php --list
php sif/scripts/run-uc009-offline.php --uc077-candidate
```

La darrera opció és necessària: el mode per defecte contrasta expressament la fotografia històrica. Cal conservar el SHA de HEAD, versions de PHP/Node, stdout/stderr, codis de sortida i les comprovacions de la superfície HTTP 503/PROD OFF.

L'accés al repositori es disposa aquí a través del connector GitHub, no d'un checkout complet muntat al contenidor. A més, el reintent del workflow de la revisió anterior (run **40335309918**, nou job **121868773878**) torna a mostrar `failure`, `steps=null` i `logs_url=null`; no acredita ni PASS ni FAIL funcional. No s'atribueix el reintent antic al HEAD present.

Per a MySQL 8/concurrència, fer servir una **BD efímera i exclusivament destructible**, mai `sif_dev`, `sif_pre` o `factures`; les proves AEAT TEST/mTLS, HMAC/CSRF/rols al hosting i la validació PRE/PROD continuen en fase d'entorn autoritzat.

## Dictamen separat per dimensions

- **Documentat / codi implementat i integrat:** SÍ, per al nucli propi de UC-009, la seva cua i reconciliacions ja fusionades.
- **Clausura estàtica de manifest a aquest `main`:** SÍ, 12/12 comprovacions, amb SHA i cardinalitats indicades.
- **Gate executable 25/25 del darrer HEAD:** **NO ACREDITAT** en aquesta sessió, per falta de checkout complet i runner CI funcional.
- **Operació AEAT / Intranet / hosting / desplegament:** **NO EXECUTADA, NO AUTORITZADA**; les dues entrades HTTP 503 i PROD OFF romanen.
- **Requisits fiscals/documentals externs:** seguiment específic #723/#732; aquest dictamen no aprova cap política nova.

Aquest document és una **evidència de revalidació estàtica datada**, no una autorització de merge de serveis fiscals, migració, FTP, secrets, activació ni enviament AEAT. Si `main` avança abans del test executable, revalidar tots els blobs i dependències sobre el SHA final.
