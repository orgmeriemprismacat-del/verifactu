# UC-051 — Revalidació de main, manifest PAY i gates documentals (02/11/2026)

> **Últim tall contrastat el 02/11:** [main@0654d87f1fc8b04aba96ddbe10086393998ee27f](https://github.com/orgmeriemprismacat-del/verifactu/commit/0654d87f1fc8b04aba96ddbe10086393998ee27f), 37 commits posteriors a `5586b5c7`. El manifest PAY és ara `f43c0b717b32255d05f45b12cbb8cdcb5c3d7190`, **1.505 SIF / 150 WEB / 764 WEB-runtime**, sense duplicats. Els blobs del callback/classificador/REVIEW segueixen intactes. [Evidència de la revisió](evidencia-uc051-revalidacio-main-2026-11-02.json). Paral·lelament, [Mermaid 5/5 PASS de sintaxi](evidencia-mermaid-sintaxi-2026-11-02.json) amb resultat de parser real, però **no de renderització visual**. Les fotografies de 1.505/150/760 i 1.505/150/762 d'aquest document són intermèdies i queden superades.


> **ADDENDA DEL MATEIX 02/11, PREVAL SOBRE ELS RECOMPTES INFERIORS:** reconsulta de [main@5586b5c7e4a22498408641fbe9a637043572d3d8](https://github.com/orgmeriemprismacat-del/verifactu/commit/5586b5c7e4a22498408641fbe9a637043572d3d8) i reconciliació de la branca a `c928a5e715dcea6a5cc47fcbe9f4010db93885ef`. **Manifest PAY blob `b1d8812b860e58a3550bcf8e67053b6299e8331b`, 1.505 SIF / 150 WEB / 762 WEB-runtime** (zero duplicats), 4/4 paths UC-051 encara declarats. Els 10 commits nous afecten el manifest i WEB de competència digital, no els blobs principals del receptor. El recompte `1.505/150/760` d'aquest mateix dossier és una fotografia anterior del dia; **no** és el recompte actual. Contrast exclusivament estàtic; no build ni desplegament.


**Tall auditat:** [main@dd9fb575890413e0dae155faa0a2c60c76aef890](https://github.com/orgmeriemprismacat-del/verifactu/commit/dd9fb575890413e0dae155faa0a2c60c76aef890), reconsulta del 02/11/2026. **PR documental:** [#1421](https://github.com/orgmeriemprismacat-del/verifactu/pull/1421), **oberta en esborrany**. El seu contingut s'ha reconciliat amb el nou main mitjançant el commit de branca `deb5c361b10ed2b39c00c0f6b696a62d69cf3508` (dos pares: HEAD anterior de la branca i el main indicat). **No és un merge a main** ni una validació funcional.

**Evidència reproduïble d'aquesta revisió:** [JSON d'assertions i SHA](evidencia-uc051-revalidacio-main-2026-11-02.json). El [dossier inicial del 29/10](2026-10-29-auditoria-documental-traçabilitat-post-uc086.md) continua sent una fotografia del SHA anterior, i aquest document n'actualitza només els punts efectivament contrastats.

## 1. Resultat de la reconciliació amb el repositori

Entre `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10) i el nou main hi ha **158 commits** (consulta GitHub). La branca #1421 havia quedat 158 commits per darrere i 25 per davant; després de la reconciliació és una candidata que conserva **exclusivament els vuit fitxers documentals** anteriors afegits sobre el main nou (cap fitxer existent substituït, cap canvi PHP/SQL/JS/manifest ni decisió fiscal). S'ha conservat tot l'historial, sense force push.

**Blobs del receptor que continuen exactament iguals** al tall del 29/10:

| Ruta | Blob actual contrastat |
| --- | --- |
| `sif/public/api/redsys/callback.php` | `07933f95ec31767e2db47a9ad97d2229d6b09546` |
| `sif/src/Service/RedsysSignedCallbackReviewService.php` | `3fefc01d207a359650ab041868b09325f4b11771` |
| `sif/src/Service/RedsysCallbackService.php` | `49fa0c87b45ec30e387896a8bd90d35fc7fe364b` |
| `sif/src/Service/RedsysSignatureValidator.php` | `d61a1cbcd7d5dd35697ed7859f6b73cacb60b889` |
| `sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php` | `34f7ce049eb23759a123c869aa7c7bc5a98ddb6b` |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `2d46056012135c5a491ce6d4b0ce82dbe69f9042` |
| `documentacio/04-casos-us/UC-051/README.md` | `7b1ad123f55411a1ddce2db2bef8f11f402fd0dc` |

**Conseqüència documental:** els contractes de callback, REVIEW, idempotència per DS_ORDER i auditabilitat UC-086 descrits als annexos del 29/10 continuen referits als **mateixos blobs**. El dossier històric d'UC-051 del 18/10 no s'ha reescrit; els SHA antics continuen essent històrics i les modificacions UC-086/UC-013 han estat cobertes en els annexos nous.

## 2. Manifest PAY: fotografia anterior SUPERADA com a recompte vigent

El manifest `sif/config/pay-domain-deployment.json` de main ha passat a **Git blob `aedc8aa4c8a82640c82a5ded48a330d4f5c9fe2f`**.

| Inventari de release | Dossier 18/10, fotografia històrica | Main 02/11/2026 |
| --- | ---: | ---: |
| `sifFiles` | 963 | **1.505** |
| `webFiles` | 124 | **150** |
| `webRuntimeFiles` | 673 | **760** |

**Inspecció real del JSON actual:** les tres llistes existeixen, tenen 0 entrades duplicades cadascuna i declaren les quatre rutes obligades del contracte UC-051:

- `public/api/redsys/callback.php`
- `public/api/redsys/intents/create.php`
- `src/Service/RedsysSignedCallbackReviewService.php`
- `src/Service/RedsysGenericIntentSourceGuard.php`

**No s'ha construït el paquet PAY**, ni executat `build-pay-dev-overlay.cjs --require-complete` ni verificat un directori FTP. La xifra 1.505/150/760 representa **el JSON versionat**, no els fitxers efectivament instal·lats, presents al hosting ni una prova de disponibilitat de totes les dependències. Els recomptes 963/124/673 dels documents de 18/10 no són erronis per a aquell tall: **deixen de ser vigents per al main del 02/11**.

**Ampliació de documentació tècnica:** [Diccionari de persistència, claus i transaccions](2026-11-02-diccionari-persistencia-i-fronteres-transaccionals.md), sense crear ni executar migracions.

## 3. Comprovacions estàtiques contrastades el 02/11

El JSON adjunt registra **16/16 assertions estàtiques PASS** en els blobs exactes de main/branques reconciliades: tres llistes sense duplicats, quatre rutes obligades incloses, custòdia abans del processament canònic, marca REVIEW en transacció pròpia, cap settlement automàtic en quarantena, auditoria UC-086, lock per DS_ORDER, defenses de forma/mida, estats VALIDATED i QUEUED diferenciats, unicitat de `DS_ORDER`, notificació→job i `DS_ORDER+PAYLOAD_HASH`, camps `RESULT/IS_TERMINAL` i guard de revocació del worker.

**Aquests PASS són de lectura/anàlisi estàtica**, no d'execució de PHP, concurrència, MySQL o banc; no cal sumar-los amb els 120/120 antics ni els 25/25 de la PR #1158. El JSON conserva la llista concreta dels checks i SHA.

## 4. Dependències documentals que continuen segregades

| Font | Estat reconsultat | Política de consolidació |
| --- | --- | --- |
| [#968](https://github.com/orgmeriemprismacat-del/verifactu/pull/968), [#1148](https://github.com/orgmeriemprismacat-del/verifactu/pull/1148) | MERGED | Codi/docs origen; antecedents a main |
| [#1158](https://github.com/orgmeriemprismacat-del/verifactu/pull/1158) | **OPEN/DRAFT**, no merge | Preservar README, dossier 18/10 i JSON dels 25 tests sense absorbir-los silenciosament; **no modificar els 3 paths** des d'aquesta PR |
| [#1421](https://github.com/orgmeriemprismacat-del/verifactu/pull/1421) | **OPEN/DRAFT** | Documents additius revalidats i sincronitzats amb main nou; no solapa paths de #1158 |
| [#1085](https://github.com/orgmeriemprismacat-del/verifactu/issues/1085) | QA operatiu pendent | MySQL8 real, dues sessions/workers, sandbox Redsys, build PAY, PRE/PROD, permisos/secrets i desplegament |
| [UC-003](../UC-003/README.md), [UC-052](../UC-052/README.md), [UC-063](../UC-063/README.md), [UC-086](../UC-086/README.md) | Fonts compartides | Reutilitzar els seus límits, registres i UML amb advertiments dels SHA històrics |

**Encara pendent per qualificar la DOCUMENTACIÓ COMPLETA a main:** revisar la renderització real dels Mermaid i coherència final, decidir la precedència #1158, incorporar la navegació al README canònic i integrar els documents per procediment autoritzat. Les proves E2E i el GO d'entorn es qualifiquen **independentment**; la seva absència no transforma automàticament una especificació documental correcta en incompleta, però els pendents han de quedar explícits.

## 5. Encaix normatiu, sense confusió amb el journal Redsys

La regla de separar `payment_action_event` i `redsys_signed_callback_evidence` del **registre d'esdeveniments fiscal específic** continua confirmada per l'AEAT. La [FAQ AEAT de registre d'esdeveniments](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html) (actualitzada el 21/10/2026) explica que aquest registre és obligatori per al SIF **NO VERI*FACTU**, no per al mode VERI*FACTU. La [FAQ de declaració responsable](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/certificacion-sistemas-informaticos-declaracion-responsable.html) la vincula al sistema/producte, no a cada cas d'ús. El SIF efectiu de PrisMa i els documents de la seva versió desplegada continuen **pendents de verificació** per al paquet fiscal general.

**Qualificació a 02/11/2026:** Codi de recepció principal **PRESENT a main**; documentació del 29/10 **PREPARADA** i conciliada amb main en PR; comprovacions estructurals **PASS (16/16)**; evidència de MySQL, Redsys, AEAT, render Mermaid i PRE/PROD **NO EXECUTADA en aquesta revisió**. No hi ha autorització implícita de merge, finances, migracions, secrets, flags o hosting.
