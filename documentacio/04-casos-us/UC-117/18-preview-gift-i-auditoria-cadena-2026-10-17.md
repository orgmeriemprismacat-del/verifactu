# UC-117 — Previsualització GIFT segura i auditoria de la cadena de dret

**Tall:** 17/10/2026. **Implementat en la branca DRAFT #1092, no a `main`; NO-GO d'entorn.** No hi ha merge, desplegament, migracions, flags nous, reparació d'històrics o operacions sobre dades.

## 1. Problema i criteri

El GIFT és especialitzat (UC-017 emissió, UC-018 reclamació/bescanvi) però forma part de les garanties transversals UC-117. L'emissor i el bescanvi de #1092 ja exigeixen `ISSUE/SUCCESS` original sota transacció i lock; `GiftRedemptionService::preview()` encara podia retornar dades de regal elegible sense comprovar la seva emissió immutable. Això podia crear una contradicció entre la consulta prèvia i el bescanvi. No consta un incident reproduït a l'entorn; és un buit observat al contracte del codi.

L'auditoria `CommercialEntitlementLifecycleAudit` ja comptava anomalies d'emissió/claim/consum, però encara no correlacionava explícitament la causa de la reserva amb el consum en tots els estats GIFT.

## 2. Codi funcional implementat

**Previsualització sense autorització de consum:**

- `CommercialEntitlementRepository::assertIssuedGiftEventReadOnly()` comprova que hi ha **exactament un** event `ISSUE` original, amb consulta `SELECT ... LIMIT 2` **sense `FOR UPDATE` ni DML**. El mètode pur `assertIssued()` valida UUID, tipus GIFT, hash del codi, origen, causa, data, resultat, actor i snapshot immutable.
- `GiftRedemptionService::preview()` invoca la prova **després** de validar el titular i l'elegibilitat i **abans** de mostrar la compra d'origen. Això preserva la resposta neutra d'identitat denegada. El preview no reserva ni consumeix, no obre una transacció de mutació i no garanteix que el dret continuï disponible després de la consulta.
- `GiftRedemptionService::redeem()` conserva la seva comprovació **independent i autoritativa sota lock** abans de reservar, consumir o reconciliar fons. Un GIFT sense prova original continua rebutjat.

**Diagnòstic històric read-only:** pla de `CommercialEntitlementLifecycleAudit` ampliat de 12 a **14 consultes SELECT**, amb `gift_reserved_without_matching_event` i `gift_consumed_without_matching_reserve_event`. El segon requereix que l'event `CONSUME/SUCCESS` i un `RESERVE/SUCCESS` original comparteixin el mateix `CAUSATION_ID`. Retorna únicament recomptes; no mostra identificadors ni crea events.

## 3. Proves i procedència

| Font | Blob Git #1092 |
| --- | --- |
| `sif/src/Repository/CommercialEntitlementRepository.php` | `7c9274a5ecd151b32321a60b7762b92e74a8e328` |
| `sif/src/Service/GiftRedemptionService.php` | `860f5bf7fb5a36fcc61546b7d57795df482cadd1` |
| `sif/tests/run-uc117-gift-issue-preview-no-db.php` | `baefd63125b342e809c695c1f64c08147214e114` |
| `sif/tests/Integration/GiftRedemptionServiceTest.php` | `04213c7e1faf039ea488e96f735ea9398abf832a` |
| `sif/src/Service/CommercialEntitlementLifecycleAudit.php` | `0872f1851ef425a323725bc8cc05ebb1d16f6e5d` |
| `sif/tests/run-uc117-entitlement-lifecycle-audit-no-db.php` | `960b9d22dae9867c3eb7dcdc4181fc16bcecb945` |
| `sif/tests/uc117_gift_replay_wiring_contract.cjs` | `8355f0cadbc740ddca8061d10ccbbc8572db1a2b` |

**Execució real local PHP 8.4.24:** un harness PDO simulat amb el **mètode literal del repositori** `assertIssuedGiftEventReadOnly()`, empremta FNV-1a32 `2533538729` contrastada amb la font exacta de GitHub, **11/11 PASS**. L'altre col·laborador de la prova és un validador pur compatible, no la classe completa del checkout. S'han cobert dret emès/consumit, original absent o duplicat, causa/origen/hash incorrectes, JSON invàlid, consulta sense lock i no mutació. Lint PHP PASS.

**Proves versionades però no executades íntegrament aquí:** `run-uc117-gift-issue-preview-no-db.php` fa servir el repositori complet amb PDO fake, i `GiftRedemptionServiceTest` incorpora dos tests MySQL per a ISSUE absent i duplicat. El workflow PHP 8.2/8.4 els inclou però **GitHub Actions no acredita passos executats**.

**Revisió estàtica exacta** de codi GitHub: ordre del preview, consulta no bloquejant, invocació del validador, tests negatius i 14 consultes del pla d'auditoria. No es presenta com a prova d'execució de MySQL. [Evidència JSON](../../05-proves-i-evidencies/UC-117/2026-10-17-gift-preview-event-chain-evidence.json).

## 4. Bloquejos que continuen

- La #1092 és una branca DRAFT no fusionada. Les 14 consultes no s'han llançat contra una BD real; cal confirmar índexs, rendiment i resultats sota `sif_test` autoritzat abans d'activar l'auditoria en un entorn.
- Les PR #1052 i #978 continuen propietàries de UNIQUE/MEETING, temporals, `ACUM`, claim atòmic i snapshot. #1052 té implementació **en branca** per a apilament temporal+UNIQUE sota flags i validació fiscal; no implica cobertura universal ni que s'hagi integrat.
- La fitxa UC-117 té decisions de negoci pendents sobre cancel·lació, restitució, transferència i venciment per família. La inscripció UC106 impagada continua persistent: un KO TPV no allibera automàticament codis.
- **NO EXECUTAT:** MySQL dues connexions, HTTP/navegador, SMTP, Redsys, factura/PDF/QR, AEAT, PRE/PROD. No declarar UC117 totalment completada o habilitar flags.

**Estats separats:** implementació acotada EN BRANCA / 11 comprovacions PHP d'extracció exacta PASS / integració MySQL PENDENT / CI sense evidència / DESPLEGAMENT NO / **UC117 PARCIAL NO-GO**.
