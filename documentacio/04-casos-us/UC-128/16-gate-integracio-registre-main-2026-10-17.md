# UC-128 — Barrera de conciliació del registre abans de promocionar codi (17/10/2026)

> **Execució comprovada / no és autorització de merge.** `main` ha integrat documentalment DEC-UC069, DEC-UC087 i DEC-UC088 per #1065 mentre #945 tenia un registre de la setmana anterior. #945 ja ha reconstruït el registre sobre main i ha preservat l'única DEC-UC128; aquest lot automatitza que un canvi posterior de main no es perdi a la PR.

## Sources i decisions

- `main@489c2bcff4a1dae1b95c369c171e817f199a1142`, registre canònic blob `1d524fe2f35e9ee732654266e356f7df650265e0`.
- PR #945, registre blob `6bf6ab011496cde1cdc26ec6d582c9e0152ebdc3`: **una única** `DEC-UC128-MINIM-2026-10-16-01`, acord de prioritzar receptor fiscal confirmat abans de congelar i **ajornar geonormalització**. S'hi preserven DEC069/087/088 de main, sense crear decisions fiscals internacionals ni multireceptor noves.
- Històric `documentacio/04-casos-us/UC-128/15-extracte-historic-registre-2026-10-17.md` conserva l'antic text de la branca amb el seu SHA, **SUPERADA PARCIALMENT** la seva fotografia sobre el registre incomplet.
- Dependències: #944 operador SIF, #1064 signador UC004-V2 (separat de #852), #942 mappers estrangers, #856 fail-closed multireceptor, #1006 confirmador PACK; cap PR substituïda automàticament, cap activació.

## Codi executable i condició de fallada

- **`sif/scripts/check-uc128-decision-register.py`**, blob `b74507cde597899067dd5a362aabf263231af883`: rep dos fitxers de registre (`--main` i `--candidate`). Verifica que les línies substantives de main, fins i tot repetides, sobrevisquin en el mateix ordre; detecta decisions UC069/087/088 perdudes, exactament una capçalera DEC-UC128 i que l'ajornament postal segueixi constando. Qualsevol pèrdua/duplicació fa **FAIL**.
- **`sif/tests/test-uc128-decision-register.py`**, blob `903c54ba98d73322e3a8695debc5fbf2e0b85950`: 12 proves positives/negatives pures sense repositori, secrets ni xarxa.
- **Workflow `.github/workflows/uc128-minimum-fiscal-address.yml`**, blob `43d511858d892f551fb753f436b805a49b4eeeaf`: abans de PHP, obté amb `git fetch origin main` només la referència de lectura, sense merge/rebase, extreu el fitxer canònic amb `git show FETCH_HEAD:path` i executa el guard amb els registres reals. `main` nou pot canviar el resultat i exigir nova conciliació abans de publicar.
- El guard compara **text preservat**, no valida la legitimitat legal de les decisions, ni resol conflictes de codi. No esborra o escriu res i tampoc pot certificar que els mappers/clients siguin compatibles.

## Proves executades

| Prova | Resultat real |
| --- | --- |
| `python3 -m py_compile` dels dos fitxers exactes, verificats per `git hash-object` | **PASS** |
| `python3 sif/tests/test-uc128-decision-register.py` en checkout temporal dels mateixos blobs | **12/12 PASS** |
| Comparació estàtica dels registres GitHub del main i de #945 | **PASS: 1.332 línies canòniques no buides preservades en ordre, cap perduda, 1 DEC-UC128** |
| GitHub Actions del nou HEAD | **NO EXECUTAT/NO ACREDITAT** |

[Evidència JSON completa](../../05-proves-i-evidencies/UC-128/2026-10-17-decision-registry-gate.json).

**No resol** les decisions fiscals no aprovades: document NIF/IDOtro (OFF), CP no-ES, tipus 07, comprovació censal, procedència de consentiment i repartiment 1 CHARGE / N factures. [Matriu pendent UC-087/14](../UC-087/14-criteris-internacionals-pendents-2026-10-17.md). La normalització CP–població avançada continua **AJORNADA EXPRESSAMENT**.

**NO-GO de la UC completa:** proves d'integració reals MySQL, HTTP/CSRF/HMAC, Redsys, PDF/XML/AEAT, notificacions i entorns diferides. No s'ha fet merge, rebase, DDL, FTP, flag o desplegament.
