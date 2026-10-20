# UC-111 / PR #1109 — Replay UC-107 i reconciliació selectiva main (20/10/2026)

## SHA i fonts canòniques

- **Main vigent en aquest tall:** `d195e5a2b8d5057ab6bccd0eb3c6e5841db9341a`.
- **Main de partida de la PR:** `2e896a69ed75921cf65d157b1264f8590341eec5`.
- **HEAD propietari abans de reconciliar:** `be2ed8218775830a47999fe44f082bb99573393a`.
- **Arxiu de preservació:** `archive/uc111-pr1109-before-main-d195e5-20261020`, amb exactament el HEAD anterior.
- **Mètode de consolidació:** transport selectiu de tots els 30 paths de #1109, byte-idèntics, a un arbre construït sobre main vigent; només s'afegeix aquest dossier. Sense arrossegar els commits divergents de main, sense reintroduir codi legacy ni tocar altres UC.
- **Revalidació de solapaments:** des de main `2e896a69...` fins a `d195e5a2...` hi ha 6 commits, exclusivament cinc paths de documentació UC-116. **0 de 30 paths de #1109 solapats**.
- Consultats `AGENTS.md`, registre i protocol de decisions. Es conserva `DEC-USOC-JASOM-SALDOS-2026-10-15-01`: revisió de Secretaria no dóna saldo; una concessió única arriba després de pagament totalment conciliat. `DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02` valida la correspondència acadèmica Moodle-WEB però no una persona fiscal canònica.

## Defecte corregit dins de la #1109

**Abans:** al replay UC-107 de JASOM, `Uc111JasomStageOutbox::assertReplayQueued()` verificava només cinc camps de `web_sif_integration_outbox`. Un `PROCESSING` sense claim, un ACK formal amb intents zero o una petjada de staging deslligada de l'IDPAG podien passar el control pur i permetre retornar el token acadèmic antic, malgrat una incoherència que exigeix revisió.

**Ara:** a la mateixa connexió WEB, SELECT preparat `(ID_INSC, IDEMPOTENCY_KEY)` sobre l'outbox + `inscripcions` + `recent_titulat` + `uc107_enrollment_receipt`, quatre engines InnoDB i cardinalitat exactament una. S'exigeix JASOM, inscripció acadèmica 0/1, VALIDAT cru canònic 0/1/2 (no tornar a decidir), rebut UC107 `CHANNEL=CURS` i `STATUS=COMMITTED`, IDPAG concordant, petjada tècnica SHA256 idèntica al productor i `ATTEMPTS` 0–5 canònic. Les transicions tenen invariants diferents: PENDING sense claim/ACK, PROCESSING amb claim UUIDv4, ACKNOWLEDGED amb ACK UUIDv4 i sense claim. Errors `REVIEW_REQUIRED`, `FAILED`, absències, duplicats i dades inconsistents fail-closed. **Cap POST PAY ni escriptura addicional.** La petjada d'intent NO és un snapshot fiscal.

**Blobs preservats:**

| Ruta | SHA Git blob exacte | Estat |
|---|---|---|
| `web/inc/Uc111JasomStageOutbox.php` | `f3de0c4cd76699795a5522b3ad9e468088b5d939` | Implementació propietària modificada |
| `web/tests/uc111_jasom_stage_outbox_fake_mysqli.php` | `420b4b9e9468880ccce620687e5d5b82e34de14a` | Proves ampliades de replay i errors |
| `documentacio/04-casos-us/UC-111/2026-10-19-pr1109-conciliacio-main.md` | `c0fcee115d75a7a7cea82f2a95784649ad181f01` | Addenda prèvia conservada |

## QA: diferenciar amb precisió

- **Revisió estàtica de fonts Git:** 20/20 comprovacions de presència del JOIN, bind `is`, engines, cardinalitat, fingerprint, estats PENDING/PROCESSING/ACKNOWLEDGED, test de curs/receipt/IDPAG/claim, i absència de crides de xarxa/grant al helper. Això NO és un runner PHP.
- **Proves noves redactades però NO EXECUTADES nativament en aquest tall:** `php -n web/tests/uc111_jasom_stage_outbox_fake_mysqli.php` (fake mysqli), `php -n web/tests/uc111_jasom_stage_outbox_delivery_fake_mysqli.php` (inclou l'anterior) i `php web/tests/uc111_jasom_stage_outbox_wiring.php` (escriptor). No adjudicar cap recompte PASS ni `lint` no executat al HEAD nou.
- **CI de GitHub:** en talls anteriors s'ha observat fallada prèvia al runner (`steps=[]`/logs 404); inspeccionar el HEAD d'aquest nou commit per separat. Un check en vermell sense passos no és prova d'error PHP però tampoc prova superada.
- **NO EXECUTAT:** MySQL 8, connexions concurrents, SQL/DDL real, transacció UC107, HMAC/TLS HTTP #1018, host, SMTP, Redsys, AEAT i E2E.
- **Documentat i implementat EN PR #1109**. Verificació d'entorn: NO. Desplegament: NO. Integració a main: NO. UC-111 global: DESENVOLUPAMENT PENDENT.

## Dependències que continuen absents a main

- `#1173` font autoritativa de persona canònica i snapshot fiscal congelat JASOM **PENDENT DE DECISIÓ/IMPLEMENTACIÓ**. No inferir-los de DNI, USUARI, Moodle, tarifes del moment, `$_POST` ni hash d'outbox.
- `#1018` client HMAC i receptor PAY encara en DRAFT (codi separat); sense cutover.
- `#915` Secretaria i journal, `#1046` concessió postpagament, `#878` quarantena, `#965/#1044` custòdia i upload privat també segueixen en PRs. No duplicar ni atribuir-los com a integrats.
- Sense fusió, activació de flags, migració, FTP, correus ni desplegament. Aquest dossier substitueix només les referències a `main` antic i l'estat concret del replay; conserva el contingut històric dels dossiers anteriors.
