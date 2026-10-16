# DEC-GOV-UC-DEV-2026-10-16-01 — Certificació de desenvolupament de casos d'ús

**Estat:** ACORDADA.  
**Data:** 2026-10-16.  
**Aprovació:** instrucció explícita de la responsable del projecte, en la revisió d'UC-003 del 16/10/2026.  
**Abast:** qualificació de desenvolupament de les UC; no altera requisits fiscals, criteris de negoci ni gates d'operació o desplegament.  
**Relació:** DEC-GOV-2026-10-11-01 i [protocol de decisions](PROTOCOL-DECISIONS-2026-10-11.md).

## Problema i criteri aprovat

Les revisions anteriors barrejaven «falta desenvolupar» amb «falta provar en un entorn». Quan la responsable pregunti si una UC està acabada, la resposta per defecte serà sobre **l'estat del desenvolupament** i es farà **sense executar proves**, tret d'un encàrrec de proves separat i explícit.

Per certificar desenvolupament, cal contrastar **estàticament** el codi de `main` a un SHA fixat, les regles vigents, el recorregut executable i els seus consumidors, persistència, errors i recuperació; comprovar que les dependències necessàries per a l'abast declarat existeixen i estan integrades, i separar les PR obertes del codi canònic. Una classe aïllada, un dossier, una PR no fusionada o una proposta no són suficients per certificar.

## Estats independents

1. **DESENVOLUPAMENT ACABAT:** cap manca de codi o integració identificada dins de l'abast funcional explícit, segons revisió estàtica. Es pot declarar encara que les proves i el desplegament estiguin ajornats.
2. **DESENVOLUPAMENT PENDENT:** hi ha una manca de codi, contracte, integració o decisió essencial dins de l'abast revisat. Cal citar el fitxer, defecte i front responsable; no amagar el pendent darrere «falten proves».
3. **PROVES:** `NO EXECUTAT` si no s'han executat en aquesta revisió; els PASS històrics només s'atribueixen als seus SHA i entorns verificats, i mai al codi nou per inferència.
4. **VERIFICACIÓ D'ENTORN / DESPLEGAMENT:** estats separats, subjectes a autoritzacions. Certificar el desenvolupament no autoritza activar flags, migrar BD, enviar correus, cobrar diners, fer merge o desplegar.

El resultat ha d'indicar expressament **quin subrecorregut s'ha certificat** i quines UC consumidores o productores mantenen el seu propi desenvolupament pendent. No es pot qualificar de complet un cas amb defectes de codi essencials simplement perquè no s'executin les proves.

## Alternatives i preservació històrica

Queda **SUPERAT PARCIALMENT** el criteri anterior que equiparava «UC en desenvolupament» i «tests MySQL/CI/E2E pendents», **només per al camp estat del desenvolupament**. Es conserven els resultats i gates d'acceptació funcionals i fiscals anteriors; la seva exigència per a GO d'entorn no canvia.

**Alternatives descartades:** exigir proves abans de considerar desenvolupament acabat, o bé declarar «ACABAT» per mera existència documental o per codi en una branca.

**Traçabilitat inicial:** [UC-003 — certificació estàtica 16/10/2026](../../../documentacio/04-casos-us/UC-003/16-certificacio-desenvolupament-2026-10-16.md). Aquesta decisió entra en vigor com a autoritat documental per als agents que llegeixen només `main` quan la PR de consolidació sigui integrada; fins aleshores és una decisió expressa recollida en branca.
