# UC-008: consolidació de #315 sobre main — 12/10/2026

## Estat i abast
IMPLEMENTAT A BRANCA, DRAFT / NO-GO. No desplegat. No flag activada.
Font: PR #315, head `5f3442f642335eb18ca090f581cbd4cb00a30987`.
Base exacta de la candidata: `27297c91de50d9a0efe1111b21e4b6b54623772c`.
Els deu paths font són absents de main en aquesta revisió. No es toca original/, codi-drive/, sif/ ni serveis fiscals compartits.

## Canvi de preparació
La pàgina i els dos AJAX invoquen SifIncidentPanelRuntimeGate abans de carregar sessió, generar CSRF, contactar SIF o crear un launch. Per defecte retornen HTTP 503 JSON amb UC008_PANEL_NOT_ENABLED.
La política només permet flag exacta SIF_INTRANET_INCIDENT_PANEL_ENABLED=1, SIF_ENV exactament dev/development i bootstrap de sessió existent/llegible. PRE/TEST/PROD es bloquegen sempre. Aquesta política és una restricció tècnica de preparació, no una aprovació funcional o d'entorn.
Comprovar l'existència del bootstrap no acredita seguretat, ACL ni dependències transitives: cal validar-les abans de qualsevol activació DEV. No s'ha configurat cap entorn.

El client conserva la correcció de #315: cURL FOLLOWLOCATION=false i streams follow_location=0/max_redirects=0. El contracte HMAC/actor/rol no ha de seguir Location.

## Procedència completa
| Path | Blob font | Tractament |
| --- | --- | --- |
| .github/workflows/uc008-intranet-boundary.yml | e3dbfbe86682c9866be4bfc9679431b633ac712a | Font amb gate / prova / workflow ampliat |
| documentacio/04-casos-us/UC-008/04-lot-intranet-frontera-entorn-2026-10-09.md | 4f4b7bda2065f6addd3bf969aaceb154687eae1b | Exacte |
| intranet/SifInternalIncidentClient.php | 4d5142da474e0d2cd839e19439d3197b49c740cb | Exacte |
| intranet/SifPanelLaunchToken.php | 69d9de368ee0aaa576abc360c503b7568e43c259 | Exacte |
| intranet/ajax/sif/sifIncidents.php | 87aa720f9d4b8aab102a29baacdc75cf2732d20a | Font amb gate / prova / workflow ampliat |
| intranet/ajax/sif/sifPanelLaunch.php | 482a98e77402cdb9a45fc75c22410ecbc471ca26 | Font amb gate / prova / workflow ampliat |
| intranet/css/sif-verifactu.css | 538e4fe27aed5a407a17c4617ecd376c452636af | Exacte |
| intranet/js/sif-verifactu.js | 17fc401500ad96c636547168d5e2f430f7127276 | Exacte |
| intranet/sif-verifactu.php | 2fd8df0bd7cf4475f52717c4db4f09fb45ee0641 | Font amb gate / prova / workflow ampliat |
| intranet/tests/test-uc008-intranet-boundary.php | db04886ab4b0ce675ee61e0f3ff5352d094c2f04 | Font amb gate / prova / workflow ampliat |

Fitxers nous: intranet/SifIncidentPanelRuntimeGate.php i aquest dossier. README només rep una addenda, sense substituir el contingut de main. La documentació font es conserva com a registre històric; l'estat actual el fixa aquest dossier.

## Proves i bloquejos
PROVAT: node --check sobre els bytes exactes de intranet/js/sif-verifactu.js: exit 0.
REVISAT ESTÀTICAMENT: gate abans de sessió a les tres entrades; política default-off/DEV; redireccions desactivades en ambdós transports; deu paths conservats.
ESCRIT, NO EXECUTAT: runner PHP amb invocació de les tres entrades desactivades, política de flags/entorns/bootstrap i contractes existents. Workflow ampliat amb lint del nou gate.
PENDENT: PHP lint/runner al head, HTTP 302 real en cURL i streams, sessió/actor/ACL/CSRF, navegador/assets, launch/deep-link, conjunt complet de dependències i E2E amb SIF.
No s'ha fet PHP, MySQL, SMTP, pagament, AEAT, FTPS ni hosting. Sense PHP CLI local. No declarar PASS PHP ni safe_to_deploy.

## Tancament de font
#315 es pot tancar administrativament només després de verificar tots els fitxers font a la nova candidata. Aquest tancament no equival a merge ni a GO; la candidata conserva els bloquejos i la branca font es manté.

## Evidència posterior i integració acotada — 12/10/2026

Encàrrec explícit: «arregla-les per integrar-les o tancar-es», dins DEC-PR-HYGIENE-2026-10-12-01. Es permet integrar aquest lot preparatori desactivat després de les proves locals; això no elimina el NO-GO d'activació/desplegament.
PHP CLI temporal 8.3.6, sense php.ini, sense MySQL/SMTP/SIF extern: lint de 7 fitxers PHP PASS; runner test-uc008-intranet-boundary.php 44 PASS / 0 FAIL / exit 0; node --check JS exit 0. Git blob de les 7 fonts PHP i JS local coincideix amb GitHub al head 1ae4ed5d4b1acd63ab37430bc56c76242c93200c. No són proves en PHP 8.4 ni E2E. La prova invoca les tres entrades HTTP desactivades en CLI i constata 503 abans de sessió; la política DEV s'executa amb bootstrap fixture que no es carrega.
Els avisos previs de PHP pendent queden superats únicament per aquest lint/runner aïllat. Continuen pendents transport real 302/nonredirect, sessió/ACL/CSRF, dependències, navegador, deep-link, SIF i hosting. Cap flag configurada, cap deploy. CI continua sense evidència útil de passos.
