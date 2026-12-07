# DEC-UC130-INTEGRACIO-CODI-INACTIU-2026-10-26-10

26/10/2026. Estat: encàrrec de fusió de desenvolupament autoritzat en aquesta conversa; criteri tècnic acotat documentat per l’agent. No autoritza activació, fiscalitat nova ni desplegament.

## Origen i interpretació exacta

Després d’informar que el codi UC130 és implementat i provat localment, amb CI/DEV/revisions pendents, la responsable pregunta literalment «podem fusionar doncs la branca amb main?». Es tracta com a encàrrec de fusió de la branca Intranet de #1315. No s’atribueix a la responsable una aprovació de CI fictícia ni una excepció general per a altres fronts.

La conversa ja identificava la indisponibilitat d’Actions abans d’executar passos i havia deixat expressament DEV per després. El criteri tècnic per a aquest encàrrec és una integració **només de codi de desenvolupament inactiu**: prendre les proves locals verificades de #1315, retre compte de la CI no executada i emprar la fusió normal de GitHub amb SHA esperat. Qualsevol regla/protecció o rebuig de GitHub es respecta. No es canvien proteccions, no es forcen refs ni es publiquen checks verds ficticis.

## Abast autoritzat

1. Fusionar únicament #1315, branca `feat/uc130-commercial-workbench-20261024`, sobre main. El codi executable auditat és `f8a3e327cdfbe9bdbe1058a35079c6b7bf41a069`; el commit de registre d’aquesta decisió només afegeix documentació, sense alterar aquest runtime.
2. Mantenir intactes flags, configuració efectiva, servidors, bases de dades, grants i automatismes. `HttpBootstrap::runtime` exigeix `PRISMA_UC130_ENABLED=1`, DEV/TEST i configuració privada; absent flag retorna503. La presència del codi a main no activa la UC.
3. **No fusionar #1099 ni #1319.** El checkout econòmic UC130 continua depenent del companion #1319 sobre #1099, no integrat. La petició d’aquesta branca no incorpora silenciosament tot el front propietari GRUP/PACK ni amplia els seus criteris fiscals.
4. Conservar l’ajornament de llista d’espera UC115 i de les17proves UC107. DEV, validació fiscal postcobrament, acceptació de càrrega/permisos del protocol -05 i desplegament continuen pendents.

## Evidència abans de la fusió

main reconsultat: `175bb506144a2b13223f310a83e5a79e8eb4536f`; #1315 OPEN/DRAFT, mergeable=true, HEAD `f8a3e327cdfbe9bdbe1058a35079c6b7bf41a069`. Cap review ni fil de review registrats. main protected=false observat; s’usa l’API normal de merge sense anul·lar cap regla.

- 43 comprovacions de navegador/PHP/MySQL i58per cadascuna de dues variants del pont sobre el companion reconciliat PASS locals.
- 39 regressions d’espera/contenció,72SIF/admissió,9WEB,36repositori i10casos concurrents PASS. Preflight37purs/84totals MySQL PASS; l’informe offline63PASS/10BLOCKED/0FAIL conserva honestament els punts privats pendents.
- Arxiu de revisió56fonts/58membres verificats,23tests de límits PASS. Hashes de fonts executable contrastats amb l’evidència del25/10, sense canvis posteriors de runtime. Assaig conjunt amb #1319 sense conflictes, no equivalent a una fusió ni aprovació del seu owner.
- CI remota encara sense PASS:14runs failure al head de #1315 i32al de #1319; mostres de jobs sense passos/logs, patró de la incidència235oberta. No es coneix la causa de compte/runner i no s’atribueix aquest failure a l’execució de PHP/MySQL.

Fonts: [resultats locals verificats](../../documentacio/05-proves-i-evidencies/UC-130/2026-10-25-main-technical-review-results.json), [prova de paquet](../../documentacio/05-proves-i-evidencies/UC-130/2026-10-25-main-final-package-proof.json), [revisió tècnica23](../../documentacio/04-casos-us/UC-130/23-revisio-tecnica-integracio-local-2026-10-25.md) i [revisió fiscal tècnica24](../../documentacio/04-casos-us/UC-130/24-revisio-contracte-fiscal-2026-10-25.md).

## Delimitació respecte dels NO MERGE anteriors

**SUPERADA PARCIALMENT PER aquesta instrucció**, només per integrar el codi inactiu de #1315, la manca d’autorització de merge de les notes -05/-06/-09 i del cos anterior de la PR. El requisit autoimposat d’esperar CI remota per a aquesta integració de desenvolupament s’acota a l’evidència local descrita; no es dona per superada cap prova remota ni cap criteri d’activació.

El precedent DEC-INT-FRAC-2026-10-11-04 era exclusiu de #655 i no s’aplica automàticament: aquesta decisió documenta l’encàrrec actual i el seu criteri propi. No es converteix en permís general per fusionar PR amb tests fallits, reviews bloquejants o fiscalitat pendent de canvis operatius.

## Estat de lliurament

DOCUMENTAT abans de l’acció. IMPLEMENTAT/PROVAT/VERIFICAT localment segons els snapshots anteriors; el SHA final de merge s’ha de contrastar a GitHub abans de declarar INTEGRAT A MAIN. DESPLEGAT: no. Cap DDL, grant, flag, FTP, banc, correu o AEAT autoritzat per aquesta decisió.
