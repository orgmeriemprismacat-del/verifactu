# UC-053 · Evidència d'integració a main · 28/10/2026

**DESENVOLUPAMENT COMPLET A MAIN** del perímetre revalidat, després del merge
ordinari autoritzat de [#1393](https://github.com/orgmeriemprismacat-del/verifactu/pull/1393).
SHA verificat: **`3fc0d618dd8d553dda7252dadea29c2206c19373`**.
Arbre: `21e09aa9bcea87a773b8043c95326b14406b8ae2`, idèntic al de la candidata.

La [verificació exacta de main](main-integration-verified.json) fixa el resultat
de GitHub, els pares del commit, el ref main rellegit i els blobs dels fitxers.
El [dossier 10](../../../04-casos-us/UC-053/10-integracio-main-2026-10-28.md)
explica l'abast certificat i els límits.

## PASS estàtic

- **123/123 paths** del lot i autorització amb els blobs esperats.
- **32/32 fitxers de codi/proves** i **67/67 fonts runtime** idèntics als revisats.
- **26/26 promocions** de la matriu candidata confirmades a main.
- **6/6 blobs propietaris** de #918/#980/#997 conservats exactes.
- **108/108 paths concurrents** d'UC-031 preservats; registre compartit amb
  prefix íntegre del main anterior i només les seccions pròpies afegides.
- Manifest PAY actual `68d8c775dd6a28e6184f06e8ef1115964e958ecd` conservat:
  1.294 entrades base i 1.307 compostes segons revisió estàtica.

## Fonts de la revisió

| Evidència | Contingut |
| --- | --- |
| [preflight.json](preflight.json) | Autorització, revisió independent, blobs, portes i condicions abans del merge. |
| [concurrent-main.json](concurrent-main.json) | Delta de 105 paths/5 commits d'UC-031 respecte de la base inicial. |
| [concurrent-main-followup.json](concurrent-main-followup.json) | Addendum posterior UC-031: 14 paths documentals/2 commits, sense runtime nou. |
| [manifest-compatibility.json](manifest-compatibility.json) | Les tres entrades noves PAY i la preservació additiva UC-091/053, sense executar mòdul ni builder. |
| [review-gates.json](review-gates.json) | Reviews/threads sense bloqueig identificat i límits de lectura de proteccions. Les portes normals de GitHub s'han mantingut. |
| [main-integration-verified.json](main-integration-verified.json) | Verificació posterior del merge, fitxers exactes, dependències i CI observada. |

## Proves executades i no executades

Les [proves de desenvolupament](../2026-10-28-desenvolupament-complet/README.md)
són el tall anterior: **14 suites/483 PASS, 0 FAIL i sintaxi 32/32**, sobre el codi
`8c615767c5bd233db3850072ac8f6c1d7de2e90f`. Els seus blobs de codi/tests s'han
comprovat a main. **Cap prova nova executada durant la revisió d'integració.**
La nova base del manifest PAY només té revisió estàtica de compatibilitat;
no es compten les 25 comprovacions històriques de packaging com una nova execució.

**CI del merge: 9 checks FAIL en 8 runs**, amb els nou jobs sense passos ni
runner assignat. Els IDs, conclusions i URLs són a `main-integration-verified.json`.
La causa d'arrencada no es determina aquí; no es declara CI PASS i no s'han
rellançat workflows ni alterat portes.

**NO EXECUTAT / AJORNAT:** MySQL real, HTTP/SSO/navegador, grants, locks,
concurrència i recuperació entre servidors, builder global i hosting.
**NO EFECTUAT:** desplegament, FTP, migracions, activació de flags o operacions reals.

Aquesta carpeta acredita integració de desenvolupament, preservació i procedència.
Les proves d'entorn, la configuració i l'operació fiscal/econòmica de les UC
correctives continuen separades segons la decisió d'integració.
