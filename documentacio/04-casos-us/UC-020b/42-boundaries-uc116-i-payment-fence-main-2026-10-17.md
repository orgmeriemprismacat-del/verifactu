# UC-020b — Integració selectiva amb main, UC-116 i payment fence: estat del codi (17/10/2026)

**Propietat:** PR #973; **NO** significa PR fusionada a main ni entorn desplegat. **Main baselined:** c2082d981f7520846b4a1c17286139a3be7a3457. Protocol DEC-GOV-2026-10-11-01 i fitxes UC-020/UC-116 consultats. Cap política funcional/fiscal nova.

## Reconciliació Git executada

1. Merge no destructiu main 5e201bf307a53944bf8139250bd1d4f06792aa26 -> #973: commit **b943e06468c48fedcdb3b715c6a91a52665576d0**, arbre 7cd275044ca6aa9617a19917b016fae0ea0373a4.
2. Durant l'auditoria main va continuar evolucionant. El canvi compartit rellevant era la comprovació de MIME de la prova UC-116 a mostrarInscripcions; reconstruït el JS canònic de main amb el processament pendent UC-020b (blob **6dd9aad1ec33905c4f501b6e90f9c20d7d5f4ba2**).
3. Segon merge no destructiu main c2082d981f7520846b4a1c17286139a3be7a3457 -> #973: commit **5be548195680f514154d6b55a0f1da54e50046e1**, arbre **5d476a1628fb09f117a614a1828cc8137036f80a**. Ambdós commits tenen dos pares i l'actualització de branca es va fer amb `force=false` i `expected_sha`. Main no s'ha modificat.

**Resultat Git verificat:** la #973 després de 5be... era **mergeable=true**, amb **144 fitxers canviats**, **0 behind** del main revisat, sense pèrdua de fitxers main, original o codi-drive. La resta de commits propietaris del UC-020b no s'han eliminat. **No** s'ha efectuat el merge de la PR a main.

## UC-116 i bloqueig transversal: superar el diagnòstic antic

La comparació de **tots els fitxers de codi modificats** a les PR propietàries amb l'arbre de main@5e201... mostra:
- #958 (custòdia UC-116): **5/5 blobs idèntics a main**.
- #972 (revisió/retenció/API UC-116): **17/17 blobs idèntics a main**.
- #996 (payment fence UC-116): **7/7 blobs idèntics a main**, inclosos RedsysCoursePaymentIntentService i JasomNovicePaymentGate.

Per tant, **SUPERADA PER aquesta comprovació** l'afirmació que cal esperar a fusionar aquestes PR per disposar-ne del codi: les PR històriques poden continuar obertes per governança, però el codi necessari existeix a main per una altra integració, i la #973 reconciliada l'hereta sense duplicar-lo. Verificació física de grants, secrets, DDL i rutes segueix **PENDENT**.

## Diferència real entre el worker UC-116 i el circuit UC-020b

La implementació main UC-116 **no substitueix automàticament** la projecció específica UC-020b. Cal distingir dues operacions:

| Recorregut | Entrada i claus exigides | Servei canònic i efectes |
| --- | --- | --- |
| UC-116 existent | REVIEW/PENDING_PROJECTION, operació `SOURCE_TYPE=UC116_DOC`, `CLASSIFICATION=NON_BILLABLE`, snapshot amb `idpag` enter positiu | `DiscountEvidenceCommercialProjectionService` i `sif/scripts/project-discount-evidence.php`. Revalida cas, participant, document READY i WEB abans de fixar resultat/documentary_projection; pot marcar APPLIED o AWAITING_RECONFIRMATION. No paga ni factura |
| UC-020b pendent documental | Matrícula WEB provisional sense IDPAG, stager `SOURCE_TYPE=INSCRIPCIO`, receipt hash i cas sensible | Serveis propis `SensitiveDiscountProjectionCoordinator`, WEB CAS+rebut, SIF finalizer, reconfirmació i outbox opcional. El worker UC-116 anterior **rebutjaria** aquesta altra procedència; no adaptar-lo per força ni canviar-li el tipus per passar el gate |

A `sif/public/api/discount-sensitive/` només hi ha `intake.php` i `stage-pending.php`. Encara cal qualificar i connectar **un consumidor autoritzat** de prepare/reconfirmació/complete per al circuit UC-020b. **PENDENT IMPLEMENTACIÓ / COMPOSICIÓ OPERATIVA** en aquest punt; no confondre classes existents amb un recorregut HTTP/CLI actiu. La decisió manual de UC-116 pot retornar PENDING_PROJECTION sense aplicar preu; això no permet aixecar la barrera de pagament.

## Proves i evidència d'aquest merge

- **16 invariants estàtiques PASS**, relectura dels blobs Git reals de `enviarInscripcio` **d005e4c82834b2ecc26f1ae9f730cfa2b6bcface**, del JS **6dd9aad1ec33905c4f501b6e90f9c20d7d5f4ba2**, del route WEB i del workflow UC-020b: guards abans de BD/IDPAG/SMTP, conserva ACUM/TIPUS15, UC-116 MIME + upload privat, tram JSON pendent abans de token, cap upload públic llegat.
- Suite `web/tests/uc020b_pending_ui_static.php` actualitzada a blob **cd546dd08ef4c2c4ede9ed96de40d4b5da891ed6** per deixar de referir-se a l'upload públic que main ja havia substituït; ara comprova pending/V2, UC-116 privat i UC-020c/d. **No s'ha executat PHP CLI d'aquesta suite.**
- Workflow offline del UC-020b reforçat per incloure els dos fitxers compartits, lints, `node --check` del JS, proves UC-116 de revisió i payment fence exactament presents a main. Workflow blob **768479051da3f9a3b7c44b12774e630f74727638**; configurat, **sense PASS acreditat del HEAD**.
- **CI històrica del primer merge:** run 39062033062 `UC-020b documentary discount offline (no DB)`, job 117481791568 `failure`, però steps **[]** i logs **404 BlobNotFound**. No es pot afirmar que PHP o Node s'hagin executat ni que el codi sigui la causa. No s'han manipulat workflows per simular PASS.
- **NO EXECUTAT:** suite completa de 34 runners en checkout físic d'aquest commit, PHP lint real dels shared writer + JS, MySQL ACID/migració i grants, sessió/HTTP/HMAC UC-116, Redsys/SMTP/PDF/AEAT, E2E DEV/PRE, flags, desplegament.

## Estat i passos següents

**IMPLEMENTACIÓ A BRANCA RECONCILIADA amb main i codi de UC-116/#996 disponible**, però **UC-020b continua PARCIAL / NO-GO** a causa de l'orquestrador autoritzat d'aquest recorregut, les decisions documentals/fiscals i les verificacions reals pendents. La feina d'altres UC no es considera absent perquè llurs PR siguin encara esborrany. El codi principal de main continua com a autoritat per UC-020c/d, UC-107 i preu/USOC.

Cap fusió de #973 a main, FTP, DDL, migració, flag, SMTP o cobrament.
