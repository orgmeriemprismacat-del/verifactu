# UC-077 — reconciliació des d'evidència i visibilitat del worker

26/10/2026. Mateix encàrrec local «continua» i [DEC-UC077-WORKER-2026-10-26-01](../../../00-control/01-governanca/DEC-UC077-WORKER-2026-10-26-01.md).

## Problema i comportament resultant

L'UC-077 té dos camins de reconciliació: resposta terminal ja guardada al ledger, i intent UNCERTAIN recuperat des dels fitxers privats d'evidència. El primer ja respectava REJECTED → DEAD_LETTER; el segon encara retornava SENT i desava aquest valor a la seva traça, encara que la BD ja indiqués DEAD_LETTER. També resolia les incidències després d'haver creat la incidència terminal nova, cosa que podia tancar-la indegudament.

`AeatEvidenceReconciliationService` ara resol la incertesa anterior **abans** de projectar el resultat terminal, dins la mateixa transacció. El resultat retornat, l'estat de cua i l'event de reconciliació coincideixen:

| Evidència validada | Cua | Nova incidència |
| --- | --- | --- |
| ACCEPTED | SENT | Cap incidència de rebuig |
| ACCEPTED_WITH_ERRORS | SENT | AEAT_ACCEPTED_WITH_ERRORS oberta per classificar |
| REJECTED | DEAD_LETTER | AEAT_REJECTED oberta |

No s'envia cap nova petició remota ni es crea una segona factura, registre o intent. Es mantenen els controls de fitxer privat, hash de petició, ancoratge independent de resposta al ledger, identitat de factura/ordre/intent, HTTP 200, entorn, endpoint i release.

S'ha afegit la suite preexistent `AeatEvidenceReconciliationServiceTest` al runner habitual UC-077 i s'ha ampliat el camí nominal als tres resultats. Aquesta suite no s'havia executat als talls anteriors del runner UC-077, encara que era al repositori; ara forma part de la cobertura permanent. Les noves proves detecten tant l'estat retornat incorrecte com la incidència terminal tancada indegudament.

## Projecció d'incidències

El lector AEAT filtrava només prefix AEAT_ i FISCAL_PAYLOAD_CONFLICT. Això podia amagar els bloquejos UC005 de font de rectificació, tot i ser produïts pel worker AEAT sobre una cua fiscal. Ara summary i detail inclouen també incidències amb `RESOURCE_TYPE=FISCAL_QUEUE` i `SOURCE_TYPE=AEAT_WORKER`. Una prova real de repositori contrasta AEAT_DEAD_LETTER, FISCAL_PAYLOAD_CONFLICT i UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED, i confirma que una incidència comercial d'intranet queda exclosa. No canvien els rols de lectura ni s'exposa XML/payload privat.

## Validació

- `php sif/tests/run-uc077-mysql.php`: **89 PASS, 0 FAIL** amb MySQL8 sintètic i HTTP en loopback.
- D'aquests, **13 casos** validen reconciliació d'evidència, inclosos els tres resultats i denegacions per petició, entorn, endpoint, canal, release, estat d'intent, HTTP, identitat d'intent i ancoratge de resposta incorrectes.
- **37 PHP** modificats/nous amb lint PASS; `git diff --check` PASS.
- Paquet reconstruït de 2.690 fitxers, inspectors de dependències/sintaxi PASS i hashes contrastats contra les fonts actuals; readyToActivate=false.
- El workflow incorpora els dos fitxers de reconciliació d'evidència als triggers i executa la suite mitjançant el runner ampliat. Execució real GitHub Actions pendent.

[Evidència amb hashes](../../05-proves-i-evidencies/UC-077/2026-10-26-evidence-reconciliation.json) · [Log dels 89 casos](../../05-proves-i-evidencies/UC-077/2026-10-26-evidence-mysql.log). Les carpetes privades de fixtures s'eliminen en acabar cada cas; MySQL temporal aturat al final.

## Estat

Correccions implementades i provades localment, sense regla fiscal nova, canvi de permisos, migració o activació. No es declara verificació amb AEAT real, hosting/PRE/PROD ni integració a main. Accés DEV/PRE i certificat AEAT TEST continuen sense configurar en aquesta tasca. No hi ha correus reals, reenviament SOAP, merge, flags o desplegament.
