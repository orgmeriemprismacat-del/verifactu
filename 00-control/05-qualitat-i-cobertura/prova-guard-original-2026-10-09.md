# Prova manual reproduïble del guard d'original — 2026-10-09

**Tipus:** prova local d'script amb repositoris Git temporals; **no** execució acreditada a GitHub Actions ni protecció obligatòria de `main`.
**Tall base del lot:** `main@c67432821755888ef03e46df7099b75346750583`.
**Abast:** només el comportament del control preventiu, sense llegir secrets reals ni canviar `original/`.

## Execució

Comanda: `bash .github/scripts/test-original-immutability.sh`.

S'han executat vuit escenaris en repositoris Git de prova aïllats. Tots els continguts, inclosos els noms ficticis de credencials, s'han creat per a la prova: **no s'ha llegit cap fitxer confidencial de la còpia històrica**.

| Escenari | Esperat | Obtingut |
| --- | --- | --- |
| Alta d'un PHP nou a original | Acceptat provisionalment | PASS |
| Modificació d'un PHP preexistent | Bloquejat | PASS |
| Eliminació d'un PHP preexistent | Bloquejat | PASS |
| Alta de `client_secret_fake.json` | Bloquejat | PASS |
| Alta de `CREDENTIALS.json` | Bloquejat (independent de majúscules) | PASS |
| Alta de fitxer de clau fictici `fake.pem` | Bloquejat | PASS |
| Alta d'un `.env` a original | Bloquejat | PASS |
| Canvi exclusiu de README fora original | Acceptat | PASS |

**Resultat:** 8/8 escenaris passats, sortida de l'script `RESULTAT: 8/8 escenaris correctes`.
**Bash:** sintaxi comprovada amb `bash -n` abans de les proves.

### Identitat entre script examinat i arxiu de GitHub

- Guard `.github/scripts/check-original-immutability.sh`: blob SHA `904e7c0456f7cd98dc53cee53437319331e64351`.
- Test `.github/scripts/test-original-immutability.sh`: blob SHA `afae6a3b99d6c6aba1aa718f04249f7585d32589`.

Els SHA `git hash-object` dels dos arxius locals executats coincideixen amb els blobs de la branca GitHub (comparació explícita). D'aquesta manera, la prova sintètica correspon als arxius proposats a la PR, no a una versió semblant.

## Condicions encara pendents

1. L'estat del workflow real es manté **no verificat**; els jobs recents fallen i la descàrrega de logs ha retornat `404 BlobNotFound`. No atribuir efectivitat obligatòria al control.
2. `main` consta sense protecció obligatòria; el push directe pot saltar-se checks.
3. El guard fa filtratge per nom i comparació de rutes, no detecció del contingut, no revisa historial Git i no impedeix que un secret s'introdueixi en PHP/JS de nom corrent.
4. Les credencials ja versionades continuen essent un **risc P0**. Cal tractar vigència, ús, revocació/rotació, accessos i procediment de preservació sense publicar-les ni modificar originals indiscriminadament.
5. Quan acabi la càrrega d'`original/`, bloquejar també les altes i registrar un manifest complet d'arbres/blobs.

**Decisió:** es pot preparar un PR preventiu i auditable, però no es pot declarar la seguretat de tot el repositori ni donar la fase 1 per tancada.
