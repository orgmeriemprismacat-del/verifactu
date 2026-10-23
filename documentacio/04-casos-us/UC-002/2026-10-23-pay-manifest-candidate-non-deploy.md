# UC-002 — composició additiva revisable del manifest PAY (sense desplegament)

**23/10/2026 · Propietari de la consolidació funcional:** #903, incorporat per SHA a #1218. `main` contrastat: `cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`. **No és una decisió de desplegament.** El manifest compartit continua essent propietat del front corresponent i **NO s'ha editat**, ni s'ha fet merge, FTP, DDL, SQL, SMTP, flag ON o cobrament.

## Problema i resolució de codi

`sif/config/pay-domain-deployment.json` de la candidata conté 985 rutes `sifFiles` i **cap** de les 17 dependències UC-002 que exigia el release checker anterior. Per preparar una integració sense sobreescriure feina paral·lela, ara hi ha un inventari UC-002 separat de **18 rutes**: les 17 originals + la pròpia classe d'inventari, necessària per executar els controls al paquet.

S'ha implementat:
1. `Uc002PayRuntimeInventory::PATHS`: única llista canònica de les 18 rutes del subflux.
2. `run-uc002-release-contract-no-db.php`: consumeix aquesta constant en lloc de mantenir una llista duplicada. Continua essent de **només lectura** i requereix les 18 peces.
3. `Uc002PayManifestCandidate::compose()`: funció pura que comprova el format, duplicitats i travessia de directoris, exigeix existència de totes les fonts, i afegeix **només** les rutes absents preservant l'ordre original i els camps `webFiles`, `webRuntimeFiles`, `kind` i `webScope`. Retorna sempre `production_authorized=false` i `deploy_allowed=false`. Error o font absent = cap candidat.
4. `sif/scripts/inspect-uc002-pay-manifest-candidate.php`: CLI privat que llegeix el manifest real però **no l'escriu mai**. `--summary` imprimeix el diagnòstic i rutes a incorporar; `--candidate` imprimeix un **embolcall de revisió** amb `candidate_manifest`, no un manifest oficial ni un senyal GO. El servei verifica que cada font és un fitxer real dins del checkout i rebutja symlinks directes o destinacions fora del directori SIF.

Comandes previstes dins d'un checkout PAY/SIF autoritzat:

```bash
php sif/tests/run-uc002-pay-manifest-candidate-offline.php
php sif/tests/run-uc002-pay-manifest-cli-offline.php
php sif/tests/run-uc002-release-contract-no-db.php --self-test
php sif/scripts/inspect-uc002-pay-manifest-candidate.php --summary
php sif/scripts/inspect-uc002-pay-manifest-candidate.php --candidate
```

Ni `--candidate` ni cap altra ordre generen o modifiquen fitxers del projecte, ni truquen a serveis fiscals. La propietat del manifest compartit ha de revisar i incorporar el conjunt additiu quan correspongui, després de reconciliar el HEAD.

## SHA de les peces publicades (byte-idèntiques #903 / #1218)

| Fitxer | Blob Git |
|---|---|
| `sif/src/Service/Uc002PayRuntimeInventory.php` | `60610740fa5bd30d2f7f0cd584ce5a89194a7e6e` |
| `sif/src/Service/Uc002PayManifestCandidate.php` | `a40f51c509230d3bf3abd16fe07dc9e7b954389b` |
| `sif/scripts/inspect-uc002-pay-manifest-candidate.php` | `6083e8af5c7a1dd65574ae707ce3045f6d8c164e` |
| `sif/tests/run-uc002-pay-manifest-candidate-offline.php` | `0c7a627e66852dee0beaaa5a900eab3e6eda553f` |
| `sif/tests/run-uc002-pay-manifest-cli-offline.php` | `5e5c685b192e50dd7f50e3952e1015fdcc733a07` |
| `sif/tests/run-uc002-release-contract-no-db.php` | `d977b301aaee15a794afa53b7141de399cd4b10e` |

## Evidència concreta i límits

**Provat nativament a l'entorn PHP 8.4.24 aïllat, amb fitxers byte-idèntics GitHub:** `php -l` de les classes, CLI i els dos runners PASS; **18/18** assercions del compositor i **10/10** proves del procés CLI amb manifest i 18 fonts sintètiques, procés nou `proc_open`, `--summary`, `--candidate`, errors i font absent, comprovant que l'original és byte-idèntic després. **28/28 comprovacions natives** en total.

**Inspecció actual de la candidata #1218 per connector GitHub:** les 18 rutes de l'inventari s'han consultat individualment i **18/18 fitxers existeixen en branca**; el manifest compartit encara no n'enumera cap, **18/18 absents del manifest**. Les 985 rutes originals del manifest passen la revisió de format i unicitat, sense aplicar cap canvi.

**No confondre amb verificació de release:** aquestes proves NO són un builder PAY complet, ni E2E, ni PHP a l'host, MySQL8/dues sessions, HTTP/CSRF/HMAC, AEAT, SMTP, FTP, PRE/PROD o prova de lectura/traçat QR. El manifest és una dependència del desplegament; l'existència del codi i un candidat pur no acrediten els serveis, la configuració, les connexions ni l'autorització de cobrament. Tots els 503/410 i flags desactivats continuen intactes.

**Estat:** DOCUMENTAT i IMPLEMENTAT EN BRANCA, TESTS AÏLLATS PASS, paquet compartit pendent de reconciliació, NO-GO.
