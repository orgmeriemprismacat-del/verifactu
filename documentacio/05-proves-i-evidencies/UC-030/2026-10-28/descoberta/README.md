# UC-030 — Evidències de descoberta i revalidació

> **Fotografia històrica preservada. SUPERADA PARCIALMENT PER [la composició final](../composicio-canonica/README.md)**
> quant als pendents de selectors, diagnòstics i manifest. Els logs i SHA
> d'aquest directori continuen atribuïts al seu tall; no s'han reescrit.

## Tall i qualificació

Base de construcció/proves: `ebc252d5fbe687741405b14262c1feddb821b272`.
Main reconsultat després: `673c94ab332e6495ce823fa0c101b76b0896b46b`, sense canvi
de les dependències runtime materialitzades UC030. [Contrast d'arbres](main-recheck.json).
Pare de l'increment: `9159449ec3c09f5e6340a15ed5b4ba2960093cdc`, PR #1391.
El [manifest de fonts](source-manifest.json) fixa els blobs nous i els que
romanen exactes; el commit contenidor acredita la publicació final.

**PASS del recorregut UC030 amb descoberta. FAIL de composició literal amb
els selectors UC031. NO EXECUTAT en entorn.** Són tres qualificacions
diferents. La implementació pròpia de la candidata és completa; la composició
transversal pendent no es presenta com resolta. La certificació canònica
DESENVOLUPAMENT COMPLET segueix pendent de consolidació a main segons
DEC-GOV-UC-DEV-2026-10-16-01.

## Proves executades de la candidata

| Ordre des de l'arrel | Resultat | Log i abast |
| --- | --- | --- |
| `php sif/tests/run-uc030-offline.php --require-recovery` | **375 PASS; 17 runners PASS / 0 FAIL / 0 NO EXECUTAT** | [offline.log](offline.log): nucli canònic, PDO simulat, SQLite en memòria, transport sintètic. |
| `php intranet/tests/test-uc030-rejected-head-access.php` | **41 PASS / 0 FAIL** | [intranet-access.log](intranet-access.log): permisos, normalització, gates i entrades inactives. |
| `php intranet/tests/test-uc030-rejected-head-client.php` | **26 PASS / 0 FAIL** | [intranet-client.log](intranet-client.log): HTTP/HMAC sintètic a loopback, transport streams. |
| `node intranet/tests/test-uc030-rejected-head-browser.cjs` | **31 PASS / 0 FAIL** | [intranet-browser.log](intranet-browser.log): JS real en Node VM amb DOM/HTTP/storage simulats. |
| `node intranet/tests/test-uc075-cancellation-browser.cjs` | **11 PASS / 0 FAIL** | [uc075-browser.log](uc075-browser.log): regressió del consumidor compartit. |
| `php -l` dels PHP modificats | **8 PASS / 0 FAIL** | [php-lint.log](php-lint.log), comprovació estàtica separada. |

Total: **442 PASS PHP + 42 PASS JavaScript**, sense sumar altra vegada els
runners ni el lint. Les 22 comprovacions del nou
`run-uc030-discovery-no-db.php` i els 55 casos de continuació són subconjunts
dels 375. Runtime: PHP 8.3.6, SQLite 3.45.1 i Node v24.22.1.
[Resultats, ordres i hashes dels logs](results.json).

La descoberta executa el servei real amb ALTA i ANULACIO rebutjades, i retorna
exactament el preview que abans necessitava IDs manuals. Es comprova que no
canvia cap fila fiscal o d'auditoria, que només consulta SELECT i que gates i
rols denegats actuen abans del SQL. Es prova absència tipada, intent/candidat
ambigu, límit de 50 candidates, JSON/prova/aprovació corruptes i errors SQL.
El circuit `discover → confirm → status → worker` envia el successor una sola
vegada amb transport sintètic, conservant el rebuig.

El consumidor prova descoberta sense IDs, ompliment coherent, resposta
incompleta o discordant, tipus no vàlids, absències i comanda incerta. El
botó no altera storage ni prepara una nova comanda si cal recuperar un
resultat anterior. El client comprova el cos exacte de `discover` amb HMAC.

## Contraprova de composició

La [sonda de composició](composicio/README.md) usa el mateix estat sintètic
amb justificant UC030 vàlid. Els fitxers UC030 trien i lliuren el successor;
substituir-los literalment pels de #1392 retorna `HEAD_REQUIRES_REVIEW`.
**23 assertions PASS de contraprova acrediten un FAIL funcional de composició**,
no un desplegament ni una integració correctes. No formen part dels recomptes
de la candidata de la taula anterior.

Els fitxers i SHA de #922/#924 coincideixen amb els compartits de #1392.
[Reconsulta de fronts i propietat](fronts.json). No es modifica aquests fronts
ni es crea una tercera implementació del selector. La dependència queda
identificada com **DEP-UC030-04** a la issue #1388 i al dossier.

## Procedència i configuració posterior

L'increment adapta exclusivament fonts UC030 ja publicades i afegeix un runner
propi. No es promociona codi de `original/` o `codi-drive/`. Els seus inventaris
històrics continuen sent referència de comparació, sense dependència operativa
oculta. Els logs anteriors de l'auditoria i de continuació romanen intactes.

[publication-followup.json](publication-followup.json) fixa els sis fitxers
runtime que el manifest PAY compartit encara no enumera. És una comprovació
estàtica d'inventari per al front de composició del paquet, no un paquet
generat ni una autorització de desplegament. Tots sis són presents al codi
canònic de la candidata.

## NO EXECUTAT

- Concurrència, locks i aïllament de MySQL real; SQLite no acredita això.
- Navegador i sessió reals, recorregut HTTP Intranet → SIF → BD en hosting.
- cURL, TLS real, certificats, secrets i custòdia privada reals.
- Servei AEAT, desplegament, FTP, migracions i activació de flags.
- Composició positiva d'ambdós selectors i productor UC031 complet al sentit
  invers de la contraprova. Continua pendent al front compartit.

Es respecta l'ajornament exprés de les proves d'entorn. Els ports locals del
client han estat efímers i autoritzats, amb dades sintètiques, i s'han aturat.
No s'infereix cap aprovació operativa dels resultats locals.
