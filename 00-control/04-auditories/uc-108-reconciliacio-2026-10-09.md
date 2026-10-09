# Control UC-108 · reauditoria i reorganització selectiva
**Data:** 09/10/2026. **Font base:** `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078`. **Resultat:** PARCIAL / NO-GO funcional.

## Lliurables nous
- `documentacio/04-casos-us/UC-108/00-auditoria-i-fitxa-2026-10-09.md`: flux funcional, quatre estats, inventari, troballes.
- `documentacio/04-casos-us/UC-108/01-uml-actual-final-reconciliats.md`: classes i seqüències, activitats per les quatre pàgines; ACTUAL estàtic i FINAL proposat.
- `documentacio/04-casos-us/UC-108/02-matriu-tracabilitat-i-acceptacio.md`: cada acció → pàgina → classe/endpoint → dades → diagrama → prova i evidència.
- `web/Uc108Validation.php` i `web/tests/uc108_validation_test.php`: promoció byte-a-byte del mòdul desenvolupat nou (absent a ORIGINAL), no connectat encara a una ruta executable.
- No tocar `original/`, `codi-drive/`, `sif/`, les carpetes d'intranet ni `documentacio-pendent-validacio/`.

## Fonts comprovades
- PR fusionades #8, #9, #10; hashes de blob ORIGINAL vs desenvolupat per PHP/JS/plantilles; codi actual de handlers PHP i JS.
- Problemes bloquejants: B01 variables `$input`/`$esPost`; B02 camps POST absents; B03 doble bloc i token; B04 concurrència; B05 verificador CBC no v2; B06 token en GET; B07/B09 contractes BD/mailing.
- Històrics NO reactivats com documentació vigent: `documentacio-pendent-validacio/07-uml-integrat/uc-108-*.md`.

## Prova real d'aquesta represa
- Validació unitaria pura: PHP lint de 2 fitxers OK, test **10 de 10 OK**.
- Comprovació Git blob: SHA de l'origen `cae231363a864650006cea59c40467ddd74269e4` i de test `69415bcb2efa28fe535a84fa2a664522a028991f`, reproduïts en còpia local.
- No afirmar comprovació HTTP, SQL, SMTP, Moodle, CI ni desplegament.

## Decisions pendents
- DEC-108-01: expiració i finestra de compatibilitat token.
- DEC-108-06: integrar o no operació gratuïta al SIF.
- Mailing A → baixa → B i estat de supressió UC-125.
- Esquema real i significat de `inscripcions_reptes.INSC_CURS`, `DATA_INSC` i `USUARI_MDL`; corresponsabilitat d'activació de secretaria.

**Condició d'integració:** només es pot considerar merge d'aquesta PR de documentació + mòdul pur després de contrast amb `main`; NO donar per integrats ni activats els handlers; no desplegar.
