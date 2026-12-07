# DEC-UC128-INTEGRACIO-2026-10-28-01 — Autorització expressa d'integració de la implementació UC-128

**Data:** 28/10/2026 (Europe/Madrid). **Estat:** ACORDADA.  
**Responsable:** Meriem, responsable del projecte PrisMa.  
**Aprovació expressa:** «SI EL CAS ESTÀ IMPLEMENTAT AUTORITZO EL MERGE», després de publicar i revisar la candidata [#1387](https://github.com/orgmeriemprismacat-del/verifactu/pull/1387).

## Condició, abast i motiu

S'autoritza integrar la implementació del **perímetre mínim fiscal UC-128** ja revisat: captura, confirmació, correcció i consum del receptor fiscal a CURS, GRUP, PACK, REGAL i checkout PACK/GRUP separat per receptor. La condició és que la candidata continuï implementada i compatible amb el `main` comprovat, sense un defecte de codi essencial identificat en aquest perímetre.

El codi revisat és `cc972ed14c55e95c6f331f006eb7349dbd087899`, sobre `main@ebc252d5fbe687741405b14262c1feddb821b272`. Aquesta decisió i la seva entrada al registre s'afegeixen abans de la fusió. El HEAD resultant s'ha de fixar i reconsultar abans del merge; els dos documents d'autorització no modifiquen el codi revisat.

La [compleció de la implementació](../../documentacio/04-casos-us/UC-128/2026-10-28-complecio-implementacio.md) i la seva [evidència](../../documentacio/05-proves-i-evidencies/UC-128/2026-10-28-complecio-implementacio.json) identifiquen correccions, fonts propietàries, dependències i límits. La fusió queda limitada a #1387 i als seus canvis selectius; no autoritza fusionar en bloc les PR antigues #945, #1006, #1182 o #1370.

## Aplicació i comprovació

1. Reconsultar base, HEAD, estat i compatibilitat de #1387; comprovar que el codi revisat es conserva després de registrar aquesta autorització.
2. Fer una fusió ordinària amb el SHA de capçalera esperat i els controls vigents, sense bypass.
3. Només després que GitHub confirmi la fusió, fixar el SHA real de `main`, contrastar-hi els blobs correctors i les dependències i actualitzar l'estat documental.

**Estat en registrar aquesta decisió:** integració autoritzada, encara no acreditada per aquest document. La publicació d'aquesta autorització no es presenta com una fusió executada.

## Vigència i límits preservats

**SUPERADA PER DEC-UC128-INTEGRACIO-2026-10-28-01**, exclusivament per a #1387 i sota la condició anterior, la manca d'autorització de merge descrita a [DEC-UC128-COMPLECIO-2026-10-28-01](DEC-UC128-COMPLECIO-2026-10-28-01.md) i al dossier de compleció. La resta dels seus límits continua vigent.

[DEC-GOV-UC-DEV-2026-10-16-01](DEC-GOV-UC-DEV-2026-10-16-01.md) continua governant la certificació: **DESENVOLUPAMENT COMPLET** només quan el codi i les dependències del perímetre revisat siguin presents al SHA verificat de `main`. Les proves natives i d'entorn de [#1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150) continuen **AJORNADES / NO EXECUTADES**; la fusió no les converteix en PASS.

No s'autoritza desplegament, FTP, migracions de BD, activacions de flags, operacions reals de pagament, AEAT o SMTP. Tampoc s'amplia la fase postal, la política internacional, el producte o el perímetre fiscal. No s'altera `original/` ni `codi-drive/`.

**Alternatives descartades:** declarar integrat el codi abans de comprovar el merge; fusionar branques propietàries obsoletes en bloc; exigir les proves d'entorn ajornades per completar només el desenvolupament; confondre autorització d'integració amb autorització de desplegament.
