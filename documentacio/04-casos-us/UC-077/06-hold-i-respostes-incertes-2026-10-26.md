# UC-077 — conservar HOLD quan el termini remot és desconegut

26/10/2026. Mateix encàrrec de continuació local i [DEC-UC077-WORKER-2026-10-26-01](../../../00-control/01-governanca/DEC-UC077-WORKER-2026-10-26-01.md).

## Defecte i correcció

`FlowControlledTransport` desa un HOLD persistent abans de la xarxa, però el camí d'excepció substituïa aquest bloqueig per 60 segons fins i tot en resultats remots incerts. El camí de temps d'espera invàlid també aplicava aquest valor per defecte. Això contradeia la frontera existent: sense termini de resposta fiable, el bloqueig global no s'ha d'alliberar implícitament.

Ara només `AeatNotSentException` permet programar els 60 segons normals després d'una fallada: certifica que no s'ha intentat l'enviament. Una excepció incerta o no classificada conserva/reafirma el sentinel `9999-12-31 23:59:59`, i el processador manté REVIEW/UNCERTAIN.

Si el resultat terminal o l'objecte de resposta no és vàlid, es manté el HOLD i el circuit de revisió. Si el resultat fiscal és conegut però el termini és invàlid, es conserva l'acceptació/rebuig i es registra l'avís de control de flux; no s'inventa una espera de 60 segons ni es reenvia el registre. Es manté el mínim de 60 segons per terminis numèrics vàlids, i el valor per defecte existent quan el camp opcional falta; un null explícit no es considera un camp absent.

La reconciliació des d'evidències confirma el resultat d'una factura, però **no allibera implícitament el HOLD global**. Aquesta separació es comprova amb ACCEPTED, ACCEPTED_WITH_ERRORS i REJECTED. La recuperació operativa del bloqueig continua sent una acció explícita separada; aquest canvi no afegeix un desbloqueig automàtic ni una escriptura alternativa al llegat.

## Proves executades

`php sif/tests/run-uc077-mysql.php`: **92 PASS, 0 FAIL** amb MySQL8 sintètic, evidències privades sintètiques i HTTP en loopback. Inclou:

- fallada certificada anterior a l'enviament: RETRY, intent FAILED i espera MySQL de 60 segons;
- excepció genèrica després de transport: REVIEW i HOLD persistent, també si la fixture simula un deadline anterior vençut;
- excepció explícita incerta: intent UNCERTAIN i HOLD persistent;
- resposta malformada o estat remot desconegut: cap alliberament del HOLD;
- espera invàlida amb ACCEPTED: acceptació persistida, incidència oberta i segon job bloquejat per HOLD;
- reconciliació amb evidència: els tres resultats mantenen el sentinel global.

Lint **37 PHP** PASS i `git diff --check` PASS. Paquet reconstruït amb `--require-complete`: 2.690 fitxers, dependències/sintaxi i hashes verificats, readyToActivate=false. [Evidència](../../05-proves-i-evidencies/UC-077/2026-10-26-flow-hold.json) · [Log de 92 casos](../../05-proves-i-evidencies/UC-077/2026-10-26-flow-hold-mysql.log).

## Estat

Implementat i provat localment. Es conserva el criteri preexistent de HOLD fins a recuperació explícita; no s'ha aprovat ni activat cap nova política de desbloqueig. Sense credencials DEV/PRE o certificat AEAT TEST disponibles, no s'han executat proves remotes. No hi ha integració a main, modificació de flags operatius, SOAP/SMTP real ni desplegament. MySQL temporal aturat en acabar.
