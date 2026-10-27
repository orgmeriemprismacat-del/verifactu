# UC-080 · Continuació després de la integració: fronteres externes

## Abast i procedència

**Encàrrec:** «CONTINUA AMB LA IMPLEMENTACIO DEL UC-080», 27/10/2026.
**Base contrastada:** `main@39901472e3092d98e775ed0377c510d1c5bb7c55`.
La [PR #1373](https://github.com/orgmeriemprismacat-del/verifactu/pull/1373)
ja està fusionada a aquesta base. El circuit intern i la política PDF/UUID
s'havien integrat mitjançant #1362 i #1369. No es reimporta la branca antiga #1363.

S'apliquen els contractes existents d'auditoria UC-080, separació de credencials,
destins PAY del mateix entorn i errors sense dades privades. Aquest increment
corregeix implementació i seguiment; no aprova una nova política fiscal,
d'identitat o representació.

La [decisió 03](../../../00-control/01-governanca/DEC-UC080-INTEGRACIO-MAIN-2026-10-27-03.md)
manté l'autorització d'integrar el codi complet i l'ajornament de les proves.
La [issue #1376](https://github.com/orgmeriemprismacat-del/verifactu/issues/1376)
continua oberta per executar-les després de la pujada.

## Correccions implementades

| Frontera | Problema observat a la base | Comportament corregit |
| --- | --- | --- |
| Configuració PAY | Les flags es llegien abans del loader privat; una flag configurada només a `runtime-secrets.ini` no arribava a llegir-se. | Els dos endpoints externs carreguen el loader canònic abans del gate. OFF conserva 503; mètode i mida es rebutgen abans de configurar SQL. Errors del loader retornen un missatge genèric. |
| Auditoria administrativa | S'autenticava `$operator`, però el catch consultava `$actor`, sempre nul. | Es conserva l'operador autenticat i la correlació signada en els intents fallits. Una autenticació que no ha acabat no atribueix actor ni reutilitza l'ID entrant. |
| Auditoria externa | Errors previs a resoldre document sempre es registraven com anònims. | Després d'HMAC vàlid, es conserva el compte autenticat com `EXTERNAL_USER` i el request-id. No s'inventa cap UUID de factura. |
| Errors HTTP | Replay administratiu es convertia en 503; JSON invàlid es convertia en error de servidor. | Replay conserva 409. JSON malformat retorna 422 a les dues API PAY i al proxy del campus. Errors interns/auditoria retornen 503; el journal distingeix `FAILED` de `DENIED`. |
| Destí del campus | S'admetia qualsevol host HTTPS amb la ruta esperada, inclòs un PAY d'un altre entorn. | El client exigeix la URL exacta de `PrismaPayUrls::url()` per a `SIF_ENV` abans de construir/transmetre la petició signada. |
| Credencials | Noms de variables diferents no impedien reutilitzar la mateixa credencial entre administració i portal. | Si la credencial del canal parell està configurada, ambdós endpoints rebutgen ID o secret coincident abans d'obrir BD. Cada canal pot configurar-se separadament. Els IDs de clau admeten només caràcters segurs i longitud acotada. |

L'atribució d'un actor al journal acredita autenticació, no concessió de dret al PDF.
La vinculació fiscal, el grant, la representació, les revocacions i la política
PDF/UUID continuen decidint l'autorització efectiva.

## Fitxers de producció

- `sif/public/api/documents/external-admin.php`.
- `sif/public/api/documents/external-download.php`.
- `intranet-alumne/inc/CampusFiscalDocumentClient.php`.
- `intranet-alumne/ajax/documents/download.php`.

No s'introdueix cap dependència de producció nova: el loader privat ja és del
SIF i `PrismaPayUrls` ja es carrega des del pont privat del portal. El manifest
PAY existent inclou els endpoints i el loader. Es preserven custòdia, servei
documental únic, esquema fiscal, pagaments i cadena de hash.

## Regressions preparades; execució ajornada

- `sif/tests/run-uc080-external-boundaries-http-no-db.php`: endpoints, loader,
  HMAC, replay i repositori d'auditoria reals; configuració/PDO sintètics;
  24 peticions previstes sobre loopback. Cobreix flags INI, OFF, mètode/mida
  abans de BD, JSON, actor/correlació, replay, fallades internes/auditoria i
  col·lisions de credencials. Un checkout incomplet retorna `NOT EXECUTED`.
- `intranet-alumne/tests/run-uc080-fiscal-document-client-boundary-no-network.php`:
  39 escenaris previstos; quatre destins canònics, entorns diferents o absents,
  URL incorrecta, claus i entrades invàlides. Transport substituït per un espia
  que sempre interromp abans de transmetre; no fa peticions de xarxa.
- `.github/workflows/uc080-document-access.yml`: incorpora els dos runners,
  les seves comprovacions de sintaxi i els disparadors de les dependències.

**En aquesta continuació no s'ha executat PHP, lint, cap runner, MySQL, Moodle,
HTTP de validació ni cap workflow manual.** S'ha fet inspecció de fonts,
comparació amb la base fixada i revisió independent del diff. Els nombres
anteriors descriuen casos escrits, no resultats PASS.

## Estat de lliurament

- **DOCUMENTAT:** correccions i procedència en aquest dossier.
- **IMPLEMENTAT:** quatre fronteres corregides i regressions versionades.
- **DESENVOLUPAMENT COMPLET:** per al recorregut definit i revisat; la inspecció
  no ha identificat cap altre buit concret en el circuit intern o extern.
- **INTEGRACIÓ:** la base #1373 ja és a main; aquest increment es lliura per PR
  ordinària amb HEAD esperat. El resultat i SHA de la fusió consten a GitHub.
- **VALIDACIÓ:** pendent i ajornada a #1376, inclosos els dos runners nous.
- **DESPLEGAMENT / ACTIVACIÓ:** pendents; flags OFF, sense DDL ni FTP executats.

**SUPERADES PER aquest dossier:** les fotografies que situen el circuit intern
o tota la capa externa fora de main després de #1369/#1373. Es conserva el seu
històric, sense convertir proves antigues en verificació d'aquest increment.
