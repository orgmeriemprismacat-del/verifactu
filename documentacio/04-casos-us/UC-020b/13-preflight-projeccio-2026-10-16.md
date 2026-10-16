# UC-020b · Preflight de projecció WEB–SIF i alliberament fiscal

**Data:** 16/10/2026. **Estat:** codi nou a la PR #973 (DRAFT), no fusionat ni desplegat.
**Main revisat:** d86dbe48e24dc3156296b071f99cc0354ad4f418. **Dependències:** UC-116 #958/#972 i pagaments #996 continuen en PR, no són codi de main.

## Límit funcional

El servei `SensitiveDiscountProjectionPreflight` és de **lectura sense escriptures**. Necessita dues connexions proporcionades pel caller (SIF i WEB), actor autenticat i identificador de validació. Mai accepta rol, preu, import, estat de prova ni identitat comercial del navegador com a autoritat. Tres closures configurades amb fonts fiables són obligatòries: permís per expedient, cotització de servidor i comprovació que no existeixen intents/cobraments econòmics alternatius. Sense estat pendent explícitament configurat, falla 503.

### Comprovacions reals

1. A SIF rellegeix discount_validation resolta (`APPROVED`/`REJECTED`, categories documentals 5–8) i la commercial_operation pendent, en EUR, d'INSCRIPCIO amb factura, pagament i intent absents.
2. A WEB consulta exactament una fila inscripcions per SOURCE_ID i confirma TIPUS_DESC, VALID_DESC=0, CURS, MES i A_PAGAR contra l'operació congelada. La comprovació de ledger addicional del caller no pot inferir l'absència de diners únicament de UUID_PAYMENT=NULL.
3. Requereix una única feina UC-116 REVIEW amb STATUS=PENDING_PROJECTION. Valida UUID, actor, subjecte, operació, decisió i hash. El hash es recomputa amb el contracte JSON ordenat del productor #972, perquè MySQL JSON pot normalitzar l'ordre de claus.
4. Requereix una sola evidència privada READY, RESTRICTED i no suprimida, amb el mateix UUID i hash que el treball REVIEW. No retorna nom, bytes ni referència física.
5. La cotització autoritativa ha d'incloure confirmació, revisió, regla, outcome i tipus d'oferta explícit. APPROVED exigeix import ja vinculat i frozen gross-discount=net. REJECTED només proposa AP o ordinària, mai reaprova el descompte sensible.
6. Retorna empremta SHA256 de la proposta, preu proposat, tipus comercial, reconfirmació obligatòria, price_applied=false i payment_enabled=false. **No és token d'autorització** ni una ordre de cobrament.

## Barrera fiscal addicional

`SensitiveDiscountPublicLineFactory::fromApprovedSnapshot` ara exigeix un tercer argument, el REVIEW durable UC-116. Només accepta STATUS=DONE, UUID_VALIDATION i vinculació d'operació/persona/revisor/decisió/hash idèntics, abans de generar el component d'import amb text públic genèric. Rebutja un APPROVED manual sense projecció comercial acabada. Aquest resultat continua sense executar emissió, preparar QR, enviar correus o validar una política fiscal nova.

## Errors, reintents i recuperació

El preflight retorna 409 en canvi d'inscripció/versió, pagament o intent existent, treball absent/duplicat, prova no READY, import desquadra't, actor/decisió/hash inconsistents o operació fora d'estat; 403 sense permís cas-specific, 422 amb UUID o actor malformats i 503 quan la política/quote no està configurada. És determinista mentre les dues bases no canvien però NO adquireix locks; la futura escriptura haurà de rellegir els dos costats sota locks amb una recepció idempotent a WEB.

**Important:** no completar WEB.VALID_DESC amb un simple APPROVED o amb el preflight. El gate de pagament de #996 avui només acredita controls parcials i no s'ha verificat que tots els escriptors rebutgin VALID_DESC=1 mentre REVIEW no sigui DONE. Sense aquest fencing i un rebut durable WEB/SIF, un crash entre dues transaccions podria habilitar un cobrament abans de la conciliació. Aquest punt impedeix activar un projector mutador.

## Font i proves

| Fitxer | SHA blob publicat | Resultat local PHP 8.4.24 |
| --- | --- | --- |
| `sif/src/Service/SensitiveDiscountProjectionPreflight.php` | `cfae5b30637e8f608aeb9121c70a4344bf469b2c` | php -l PASS |
| `sif/tests/run-uc020b-projection-preflight-fakepdo.php` | `988d3513877b305164faadacb6922ef0e07d2cde` | 37 PASS, 0 FAIL; php -l PASS |
| `sif/src/Service/SensitiveDiscountPublicLineFactory.php` | `6f644b3b1e4f0fcccee7f1969add1dae781d4ef6` | php -l PASS |
| `sif/tests/run-uc020b-public-line-pure.php` | `71809a565bc21d72a5792beb436abdd566334c5f` | 21 PASS, 0 FAIL; php -l PASS |

El lot actual de cinc runners (25 registre + 27 vinculació d'import + 20 denegació + 37 preflight + 21 component) ha obtingut **130 PASS / 0 FAIL**, amb **10 lints PHP PASS**, sobre fitxers exactes per hash Git i FakePDO. Les 27 proves anteriors de mitigació de consulta i alta són una passada diferent i NO es compten una altra vegada. [Evidència JSON del lot](../../05-proves-i-evidencies/UC-020b/2026-10-16-implementacio-pont-local.json).

**NO EXECUTAT:** MySQL/locks entre connexions, sessions/HMAC/CSRF a hosting, UI WEB/INTRA, política comercial real, import de proofs, SMTP, PDF/QR, factura, Redsys, AEAT, migracions, desplegament i flags. Aquestes verificacions d'entorn continuen ajornades, no se substitueixen per FakePDO.

## Treball de codi i decisions que continua pendent

Cal el productor autoritzat d'operació/validació per 5–8, els permisos reals per cas (cap rol assignat per defecte), el consumidor de PENDING_PROJECTION amb registre de recepció idempotent a WEB i conciliació post-crash, la reconfirmació comercial, les notificacions post-commit sense motiu personal, el fencing real del pagament compartit #996 i la integració amb les UC fiscals. La configuració i el catàleg sensible, política de retenció i text fiscal definitiu continuen **PENDENT DE DECISIÓ / PENDENT VALIDACIÓ FISCAL**. No modificar original ni codi-drive, no forçar merges d'#958/#972/#996.

**Conclusió: DESENVOLUPAMENT PARCIAL avançat en branca, UC-020b no completada.**


## Verificació addicional: regla fiable i transport de moneda

El preflight també exigeix el snapshot original `SENSITIVE_DOCUMENTARY_PENDING` amb categoria, versió, text neutre i hash del sol·licitant coherents; rebutja camps públics que revelin el motiu i imports de cotització en `float`. Quatre regressions negatives noves: **41/41 PASS** del preflight. La bateria actual suma **134/134 PASS**, 10 lints PHP, cap BD real ni HTTP.

En el `main` posterior s'ha integrat el parseig UC-020a del tipus descompte i el mutex UC-107. S'han adaptat els dos guards a `web/ajax/enviarInscripcio.php` sobre el blob `981782d947158257a7cc5eabaa5846b4dd2311a0`, preservant exactament la versió de `main` més els dos guards UC-020b. El guard posterior a la cotització **allibera explícitament** `Uc107EnrollmentWriteScope` abans de retornar HTTP 503. Test de wiring actualitzat i comprovació estàtica PASS; lint del writer complet i HTTP segueixen NO EXECUTAT.
