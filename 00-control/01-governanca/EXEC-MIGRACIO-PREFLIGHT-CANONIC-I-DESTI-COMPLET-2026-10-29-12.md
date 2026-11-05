# EXEC-MIGRACIO-PREFLIGHT-CANONIC-I-DESTI-COMPLET-2026-10-29-12

**Estat de l'encàrrec:** ACORDAT, continuació expressa «continua» després del
lliurament `094f9d46593eb5948c7602bb9ee0de1aad48ecae` de #1410.
La responsable autoritza continuar preparació i proves locals, amb totes les
prohibicions anteriors. Aquest acord registra l'abast tècnic de la continuació;
no aprova noves regles funcionals/fiscals, dades divergents o efectes SIF.

## Problemes i composició dins l'encàrrec

1. El guard canònic UC010 no qualifica els tres primers pendents SIF identificats
   al dossier11. Afegir comprovacions només de lectura al dispatch existent,
   que ja comparteixen MigrationRunner i ReadinessInspector. Contrastar els
   predecessors físics, rebutjar objectes ja presents sense registre, dades
   incompatibles i visibilitat desconeguda. Reutilitzar la prova conservadora
   de grants de triggers del guard dashboard mitjançant una extracció comuna,
   sense duplicar-ne el parser ni relaxar-la. Cap reparació, adopció o executor.
2. El lector econòmic canònic reconeix INSCRIPCIO i ENROLLMENT, però el diagnòstic
   de referències només avalua el primer. Completar els comptadors separats
   d'ENROLLMENT amb evidències PHP pinades, preservant IDs estrictes, dubtes
   de tags/col·lació i els comptadors previs. És cobertura de lectura, no un
   alias fiscal universal, una FK inferida o un dret d'accés. No tocar UC011.
3. La prova incremental anterior només restaurava81 files de mostra. Afegir
   un opt-in separat que restauri totes les files dels destins de les23 taules
   sense conflictes, en nous esquemes `migration_lab_*`. Preservar-les totes,
   inclosa una sentinella sintètica només destí; exercir dry-run, represa,
   replay i verify amb el runner/parsers existents. No aplicar lots de taules
   divergents ni restaurar SIF, factures, cobraments d'alumnes o cues fiscals.

Les alternatives descartades són un altre migrador/ledger, un guard que es
limiti a donar READY sense consultar les precondicions i una prova completa
només pel nombre de files de lot. La selecció de23 taules no és una restauració
de totes les BD ni una conciliació de les976 divergències.

## Dependències, autorització i límits

El perfil UC011126b continua seleccionat. Consultar la branca propietària
actual per detectar canvis materials; no atribuir-li integració a main ni
substituir automàticament el perfil per qualsevol HEAD nou. Si cal un canvi
de contracte o regla, registrar-lo amb l'estat que realment correspongui.

El primer bloc SIF continua bloquejat per manca de ruta de recuperació,
propietat acreditada i efectes prohibits. Un preflight correcte només permet
revisió manual: no autoritza executar SQL ni editar el ledger. Els SQL canònics,
seeds i el comportament d'execució del runner es conserven.

Sense SQL a `web_dev`, `gestio_dev`, `intra_dev`, `sif_dev` o producció; sense
DROP/TRUNCATE, sobreescriptura de divergències, factures reemeses, pagaments,
AEAT, hashes fiscals, permisos activats, desplegament o merge. Dumps, lots i
proves amb files personals romanen fora de Git. DOCUMENTAT/IMPLEMENTAT/PROVAT
es consignen separadament de VERIFICAT AL HOSTING/DESPLEGAT.

Traça: acord08, acord11, procediment consolidat, dossier del primer bloc SIF,
`StudentEconomicReadRepository` i prova incremental privada existent.
