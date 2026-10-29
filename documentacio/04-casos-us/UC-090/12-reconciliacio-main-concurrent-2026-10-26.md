# UC-090 · Reconciliació amb l'avanç concurrent de main

**Data:** 26/10/2026. **Estat:** reconciliació de `main` dins la branca DRAFT de la PR #1295. La UC-090 continua pendent d'integració funcional i de fusió a `main`.

## Tall i procedència

El lot de cobertura persistent i fraccions es publica al commit
`8ef1087802abf81444c5aaf3867ec051ddf86507`, amb les proves del
[dossier 11](11-expedient-multipagament-i-origen-pagador-2026-10-26.md).
Durant la comprovació final, `main` avança des de
`c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` fins a
`cf062bcf0260d551f0c0f2d6dfd4471adfbc718c`:
49 commits i 203 fitxers canviats. Aquest segon tall inclou la fusió #1336
d'UC008 autoritzada en la seva decisió pròpia; no autoritza fusionar UC090.

La incorporació té com a primer pare el commit UC090 `8ef1087` i com a
segon pare el `main` `cf062bc`. No es reescriu la història de la branca.

## Resolució exacta

La PR aporta 69 fitxers nous respecte de la base comuna i modifica el
registre de decisions. L'únic solapament amb els 203 fitxers de `main` és
`00-control/01-governanca/registre-decisions.md`.

Les dues modificacions del registre són addicions al final de la mateixa
base: 6 línies d'UC090 i 108 línies concurrents. Es conserva, en aquest
ordre, la base comuna, el bloc UC090 i totes les addicions de `main`,
literalment i una sola vegada. No s'aprova cap decisió nova.

L'arbre reconciliat parteix de l'arbre complet de `main` i hi conserva
els 69 blobs UC090, amb l'única actualització documental del README per
enllaçar aquesta comprovació i precisar l'escriptura del lock canònic.
S'hi afegeix aquest dossier. Els altres fitxers de `main` es mantenen
amb els seus blobs exactes, inclosos els fronts UC008/009/054/077.

## Continuïtat de l'evidència de proves

La comparació del nou `main` no modifica cap dels **41 fitxers PHP**
enumerats a l'evidència executada. Les quatre dependències externes al
lot mantenen els mateixos blobs:

| Dependència | Git blob SHA-1 |
|---|---|
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/Service/SharedDeclaredPayerIdentityPolicy.php` | `71b7911a35bf635b8b03d676f45483da67efb0fe` |
| `sif/src/Service/SharedReceiptCheckoutPayerResolver.php` | `32032a61663ae165bd8463f92e7ceb379245528c` |
| `sif/src/Repository/EnrollmentPaymentFlowLockRepository.php` | `f32d4647c90c19405ee48b23640cee689ec396ff` |

Per tant, **22/22 runners, 711 PASS / 0 FAIL i 41/41 lints PHP** continuen
corresponent als mateixos bytes. No es presenta aquesta comparació de
blobs com una nova execució, ni com a prova de tot el repositori.
[Registre original, logs i hashes](../../05-proves-i-evidencies/UC-090/2026-10-26-cobertura-persistent-i-fraccions.md).

## Límits vigents

La reconciliació no canvia els pendents de codi del dossier 11: productor
autenticat de concessió, consum dels guards prepagament, superàvit i lots
del titular, handoff fiscal, resposta del client i execució/terminal/outbox.
Les proves MySQL, concurrència, HTTP, DEV i E2E continuen separades.
No s'ha fusionat UC090 a `main`, aplicat migracions, desplegat ni activat
flags, diners, AEAT o correus.
