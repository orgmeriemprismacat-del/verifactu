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

## Diagnòstic SQL read-only del replay — increment 20/10

La prova del contracte de replay amb dados reals **encara no ha estat executada**. Per preparar la inspecció segura s'ha ampliat, sense DDL ni efectes, la font propietària `web/database/diagnostics/2026_10_17_uc111_stage_outbox_readonly.sql`, ara blob `44096f7dae11281a596f11bbc0fffd44a105aed2`.

Les noves consultes `SELECT` agrupades en comptadors detecten (a) cua `PENDING/PROCESSING/ACKNOWLEDGED` amb tokens, ACK o límits d'intents incompatibles; (b) manca o contradicció de matrícula JASOM, `VALIDAT`, rebut UC107 `COMMITTED`, IDPAG i petjada tècnica; (c) JOINs no únics entre matrícula, `recent_titulat` i rebut, que l'executor rebutja amb `LIMIT 2`; (d) totals de casos `REVIEW_REQUIRED/FAILED`, que només un operador autoritzat pot classificar. Cap query retorna NIF, alumnat, IDPAG, tokens ni UUID. Executar-les únicament després de confirmar físicament les taules al destí WEB: no s'ha assumit que el bootstrap greenfield s'hagi importat a DEV/PRE/PROD.

**Evidència d'aquest addendum:** fitxer SQL versionat i revisió estàtica; **NO executat contra MySQL** i sense cap recompte real. Els PASS PHP anteriors no es transfereixen al nou HEAD, i el runner del replay reescrit continua pendent d'execució nativa del checkout nou. La situació funcional segueix `IMPLEMENTAT EN PR`, `PROVAT EN AQUEST NOU PERÍMETRE=NO`, `VERIFICAT/DEPLOY=NO`, `UC-111=PARCIAL/NO-GO`. Cap merge, migració ni flags.

## Reconciliació final de concurrència (20/10) — main `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`

Després del tall principal `d195e5a2...`, `main` ha avançat **un commit** a `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Afegeix/modifica 16 paths del front UC-087 (confirmació i límits de receptor fiscal, docs i proves) i **0 paths solapen els 31 fitxers de #1109**. El nou `web/inc/CourseBillingConfirmation.php` de main es conserva intacte. Aquest canvi no implementa el proveïdor personal/fiscal JASOM: continua pendent #1173, que haurà de validar la compatibilitat d'aquest nou contracte fiscal quan existeixi.

Es preserva l'HEAD previ complet de #1109 `0b30651ac58ccd5a8d314e97487beed96c286eb1` a `archive/uc111-pr1109-before-main-0e2d55-20261020`. La reconciliació és **selectiva de 31 paths ja revisats**, sense incorporar en bloc l'historial antic, ni modificar altres fronts. Els 20 controls estàtics sobre el replay són del mateix codi/bytes; no s'han executat runners PHP, MySQL, HTTP, CI acreditada ni proves d'entorn a causa d'aquest desplaçament. No hi ha merge a main, DDL, flags ni deploy. Aquest paràgraf **SUPERA PARCIALMENT** la referència de main `d195e5a2...` de l'inici del dossier; se'n manté l'històric.
