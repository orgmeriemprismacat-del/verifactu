# DEC-UC004-RESULTAT-CORREU-COBRAMENT-2026-12-29-01

**Aprovació:** instrucció expressa de Meriem, 29/12/2026, corregir els tres bloquejos del resultat UC004, integrar a main, mode transitori, sense activar cap flag. FAC-009/FAC-037. Complementa DEC-UC004-RESULTAT-RECUPERACIO-2026-12-29-01 i DEC-UC004-GRUP-UC088-2026-12-28-01; no substitueix les fronteres fiscals.

## Evidència i causa de codi

La prova DEV anterior d'A2026/2964 va recuperar una sola F1 pendent (171,00 €, tres participants), PDF READY descarregat, ACK WEB inicial, AEAT pausada, còpia d'arxiu acceptada, primari PENDING, enllaç NOT_CREATED i 503 al botó Veure factura (UC001 independent). La consulta comunicada del GRUP 3000052 acredita UC088-SCOPED-V1 amb tres línies de 57,00 € i receptors per línia. El lector compartit de quotes/cobrament exigia un PAYER i claus legacy-inscription, incompatibles amb aquest propietari UC088. Causa de codi concreta; encara manca correlacionar el log de publicació/worker DEV original.

## Decisió i límits

- Lector de cobertura: només a DEV transitori amb fence existent, GRUP UC088 amb una sola F1 UC004 nativa, completa, sense correcció, lligams comercials i journal originals verificats. Derivar receptor de la fotografia fiscal signada, comprovar claus enrollment, preu per membre, total i qualsevol binding UC088 existent. Mai crear PAYER, receptor, cobertura ni reescriure l'operació. Rebutjar membres o recipients aliens, formes històriques, múltiples documents, particions i altres arrels. Ordenar membres del nou scope signat, sense modificar scopes de tokens llegats.
- Worker: reservar/lliurar els missatges originals amb la mateixa clau idempotent. Només el primari UC004 ja acreditat pot obrir les sessions del propietari DEV UC004 per al cobrament; la còpia i lectura SMTP resten separades. Recuperar PUBLISH només si no existeix link, la decisió original ho permet, root exacte i admission/fence vigents; el PUBLISH original repeteix projecció i totes les verificacions. Read/postclaim no creen tokens. Si la porta de cobrament està activa però no es pot verificar l'enllaç, mantenir el primari en espera, mai inventar import/token ni girar/revocar un link. Si porta OFF, conservar política anterior de transferència acreditada. No reenviar còpia ni alterar el destinatari QA.
- Checkout públic: després de validar HMAC i versió del bearer opac contra la fila persistent, només el document F1 directe UC004 usa les mateixes sessions de cobrament DEV, amb revalidació independent del scope/TPV. Altres tokens/canals no canvien. No iniciar pagament de prova.
- Veure factura / Descarrega el PDF: mateix endpoint documental UC004 amb ACL/CSRF i UUID verificat, només READY i disponible; visor PDF superior, no iframe ni dependència de la porta separada UC001. La consulta general roman separada i conserva les portes i pins; ara registra diagnòstics sanitzats del preflight/runtime 503. Si la porta està tancada no es pot declarar reparada la consulta general.
- Alternatives descartades: crear/reemetre F1, activar flags, relaxar pins, ajustar manualment el brut, inserir PAYER o token, reproduir una resposta SMTP o cobrament. Cap SQL, grant, migració o secret canviat.

## Estat

IMPLEMENTAT i provat localment amb proves Node/PHP WASM i regressions purs/SQLite aïllades; no prova HTTP/MySQL DEV amb aquesta revisió, no SMTP ni Redsys reals. El resultat anterior prova PDF i emissió, no la nova correcció. Desplegament i acceptació pendents; recuperar A2026/2964 sense confirmació ni reenviament manual. Vegeu [runbook](../../documentacio/07-operacio-i-desplegaments/UC004-DEMO-DEV-2026-12-29.md). Casos heterogenis, particions i conciliacions excepcionals continuen ajornats.
