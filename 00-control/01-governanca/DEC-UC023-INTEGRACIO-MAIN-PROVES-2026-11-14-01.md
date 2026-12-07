# DEC-UC023-INTEGRACIO-MAIN-PROVES-2026-11-14-01 — Integració a main per a validació de PAY-DEV

**Data:** 2026-11-14  
**Estat:** ACORDADA expressament per la responsable: «integra'm el main per fer aixo no?», després de sol·licitar la validació del circuit per poder implementar els canvis.  
**Abast de l'autorització:** fusionar exclusivament la PR #1761 a `main` perquè els fitxers corregits i el diagnòstic puguin ser publicats selectivament i provats a PAY-DEV. **No** autoritza desplegament, activació de flags, execució de pagaments reals ni enviaments AEAT.

## Justificació i antecedents

La PR #1761 corregeix la propagació de `DATA_OPERACIO` per a les factures de bestretes confirmades, comprova la procedència de la data a Redsys i a la primera fracció manual UC-023, i mostra les dades a la consulta fiscal de la intranet. Inclou el diagnòstic de només lectura `comvive-uc023-operation-date-inspect.php`, que comprova els registres existents de `sif_dev` sense modificar-los.

Es mantenen les decisions de fraccionament `DEC-FRAC-2026-10-11-01/02/05/06` i `DEC-SIF-DATA-OPERACIO-2026-11-13-01`. Les dates fiscals de serveis posteriors a l'inici del curs i les regularitzacions històriques continuen **PENDENT VALIDACIÓ FISCAL**.

**SUPERADA PARCIALMENT** la indicació operativa anterior de no fusionar fins completar l'E2E, **només per permetre publicar selectivament el diagnòstic i validar la correcció a DEV**. No se supera el NO-GO de desplegament en PRE/PROD ni de posada en servei de fluxos encara no validats.

## Comprovacions prèvies a la fusió

- Revisió dels 20 fitxers canviats per la PR #1761 contra els 14 fitxers modificats a `main` després de crear la branca: **cap solapament de rutes**; GitHub reporta `mergeable=true`.
- Regressions dirigides aïllades i comprovacions estàtiques documentades a la PR. No són una prova E2E.
- GitHub Actions informa workflows fallits sense evidència de suites executades per limitacions de la infraestructura CI; no s'interpreten com a PASS.
- L'operació de fusió es farà amb el SHA de capçalera esperat per evitar incorporar canvis sobrevinguts no revisats.

## Alternatives i límits

Alternatives: mantenir la PR només en branca (dificulta la promoció selectiva amb els canals canònics) o aplicar directament pedaços per FTP sense integració (descartat per traçabilitat). Es tria integrar a `main` **sense desplegar automàticament**.

**Estats:** DOCUMENTAT i APROVAT per aquesta instrucció; el MERGE quedarà acreditat amb el SHA GitHub resultant; PROVAT només segons les proves realment executades i identificades a la PR; VERIFICAT en entorn PAY-DEV, Redsys/AEAT/PDF, i DESPLEGAT: pendents, sense certificació de GO operatiu.

**Procediment posterior:** publicar selectivament a PAY-DEV els fitxers de la PR i les dependències aprovades, executar una vegada el diagnòstic privat de només lectura, consultar `private/logs/uc023-operation-date-last.json`, validar després el recorregut de cobrament de prova en DEV/TEST i PDF/AEAT. No aplicar SQL de backfill a les factures ja segellades.
