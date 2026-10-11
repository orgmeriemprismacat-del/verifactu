# Protocol obligatori de decisions — VeriFactu / SIF PrisMa

**ID:** DEC-GOV-2026-10-11-01  
**Data d'aprovació:** 2026-10-11  
**Estat:** ACORDADA (norma documental transversal).  
**Origen:** instrucció explícita de la responsable del projecte el 2026-10-11.  
**Abast:** ChatGPT, Work, Codex, repositori, UC, PR, especificacions, codi, dades i desplegaments.

## Regla principal

**Tota decisió funcional, fiscal, tècnica, arquitectònica, de dades, d'integració, de seguretat o de desplegament aprovada s'ha de registrar i versionar en aquest repositori.** Una conversa, record de model, targeta Trello o descripció de PR no és, per si sola, substitut d'una decisió canònica integrada a `main`.

Les decisions aprovades es registren **abans o en la mateixa PR** que les implementa. Si la decisió afecta diverses PR o UC, cal registrar-la com a transversal i enllaçar-la des de les peces consumidores. Si no hi ha confirmació explícita, no inventar una aprovació: registrar-la com a **PENDENT DE DECISIÓ**.

## On es registra

1. **Índex històric i canònic de decisions:** [registre-decisions.md](registre-decisions.md). No esborrem l'històric ni els motius.
2. **Contractes transversals extensos:** documents monogràfics en aquesta carpeta per governança o sota `documentacio/` per especificacions funcionals/arquitectòniques. Sempre enllaçats des del registre.
3. **UC específica:** `documentacio/04-casos-us/UC-XXX/`, amb enllaç al registre i correspondència amb fitxa, UML, classes, proves i evidències.
4. **Codex:** `AGENTS.md` obliga a consultar aquest protocol i les decisions pertinents abans de proposar o programar canvis.
5. **Trello:** és el seguiment de feina, no la font de veritat d'una regla funcional/fiscal.

## Fitxa mínima d'una decisió

- **ID estable** i títol; data d'aprovació; qui l'aprova i font de confirmació verificable.
- **Estat de decisió:** `PROPOSADA`, `PENDENT DE DECISIÓ`, `ACORDADA`, `SUPERADA` (amb substitut i motiu) o `DESCARTADA`.
- **Problema i context**, alternativa rebutjada, regla exacta i excepcions, exemples/contraexemples.
- **Àmbit:** UC, canals, dades i serveis afectats; conseqüències per a casos límit.
- **Traçabilitat:** document, PR/commits, fitxers, proves, evidència i dependències.
- **Estat de lliurament independent:** DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT (cadascun per separat).
- **Punts oberts i riscos:** especialment els fiscals o normatius pendents d'assessorament/validació externa.

## Flux de treball obligatori

1. **Abans de començar:** llegir `AGENTS.md`, `00-control/01-governanca/registre-decisions.md`, aquest protocol, decisions de la UC/àmbit i PR dependents. Comprovar `main` i les branques pertinents.
2. **En prendre una decisió:** identificar confirmació de la responsable, registrar ID i contracte amb impactes. Si és una proposta de Codex/ChatGPT sense acceptació, deixar-la PENDENT.
3. **En implementar:** vincular la decisió a fitxes UC, codi, migracions, tests i PR. Evitar crear dues implementacions de la mateixa regla.
4. **Abans de fusionar:** revisar la checklist documental de la PR. Si canvia una regla aprovada sense nova aprovació i registre, NO-GO per al canvi. Actualitzar explícitament la decisió anterior com a SUPERADA quan correspongui.
5. **Després de fusionar:** verificar que el document canònic és a `main`; marcar la PR i estat de proves. **Un document en una branca encara no és autoritat per a agents que només llegeixen `main`.**
6. **Abans de desplegar:** verificació tècnica i fiscal separada amb evidències d'entorn i autorització. Mai deduir-la de l'aprovació funcional.

## Jerarquia i conflictes

- **Per a implementació estable:** regles aprovades i versionades a `main`, contrastades amb normativa vigent, precedeixen suposicions de xat, memòries, fitxes històriques i documentació d'una PR sense fusionar.
- **Una nova decisió expressa** pot canviar el criteri, però cal documentar el canvi (nou ID o versió; `SUPERADA PER`), revisar codi i no aplicar-la silenciosament.
- Els requisits legals no els pot anul·lar una decisió interna. Si el tractament fiscal requereix confirmació, marcar **PENDENT VALIDACIÓ FISCAL**, sense presentar-lo com a resolt.
- Les PR #622 i #631 sobre fraccionament són treball desenvolupat en branques: no equivalen a codi integrat, E2E superada ni autorització fiscal.

## Traça mínima recomanada

`DEC-ID -> UC -> especificació -> PR / commit / fitxers -> proves -> evidències -> entorn`

Aquest protocol no revalida automàticament els centenars de registres històrics: s'auditen i es reconcilien per prioritat, sense convertir textos antics en decisions aprovades noves.
