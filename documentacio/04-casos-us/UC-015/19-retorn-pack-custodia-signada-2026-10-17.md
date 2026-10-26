# UC-015 — Retorn PACK coherent amb custòdia Redsys signada

**Data:** 17/10/2026. **Defecte:** UC015-SIGNED-CUSTODY-01. **PR propietària:** #1006. **HEAD abans del canvi:** `cc7606f35c1f4feaabf076cac5c496bc0a904ce3`; `main@e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. Aquest increment només modifica el lector PACK i les seves regressions.

## Problema reproduït

`RedsysCoursePaymentStatusService` ja consulta `redsys_signed_callback_evidence` com a prova de custòdia de callbacks signats. El worker compartit `RedsysSignedCallbackEvidenceRepository::assertWorkerMaySettle()` també evita liquidar evidències quarantinades o contradictòries. En canvi, `RedsysPackPaymentStatusService` només examinava `redsys_notifications`, la cua i el ledger.

En proves sintètiques amb el servei real anterior, un registre de custòdia `STATUS=REVIEW_REQUIRED` o `PAYLOAD_HASH` diferent podia conviure amb notificació validada, cua `PROCESSED`, un únic CHARGE i lots conciliats: el lector PACK retornava **`CONFIRMED`**. La regressió nova contra el servei anterior retorna **FAIL esperat** perquè manca la comprovació de la custòdia. Aquest test no representa un pagament real.

## Correcció estrictament de només lectura

El lector de PACK consulta `redsys_signed_callback_evidence` per `DS_ORDER` amb comparació binària i un límit de tres files **abans de cap confirmació**. Sense files, manté llegibles els rebuts històrics anteriors a l'ús del journal. Amb files, exigeix exactament una evidència `CAPTURED`, hash SHA-256 correcte, import decimal i codi Redsys concordants amb la notificació autenticada, i que `VALIDATED`/ `ERROR` correspongui al codi bancari.

Si manca notificació, hi ha dues evidències, el registre està quarantinat o qualsevol camp discrepa, retorna **`REVIEW`** amb `uuid_payment=null`, `invoice_count=0` i `document_status=NOT_CHECKED`. Una KO signada i coherent, sense CHARGE, continua sent `REJECTED`. No incorpora un segon productor, cap nou esquema, cap mutation ni cap consulta al banc.

**Dependència de release/entorn:** aquest SELECT exigeix la taula `redsys_signed_callback_evidence` del SIF. Si falta, la consulta no es pot acreditar i falla tancada (no és un permís per ometre el control). Abans del GO cal confirmar migració preexistent i permisos de lectura a PAY-DEV, a més de la composició del manifest SIF que coordina #976.

## Evidència d'execució local i límits

Proves executades amb PHP 8.4.24 i Node 22.16.0, només dades sintètiques, fitxers exactes contrastats amb `git hash-object`:

| Prova | Resultat |
| --- | --- |
| `php sif/tests/run-uc015-pack-return-no-db.php` | **88/88 PASS** |
| `php sif/tests/run-uc015-pack-status-service-no-db.php` | **42/42 PASS** |
| `node web/tests/uc015_pack_return_browser_test.cjs` | **30/30 PASS** |
| `php sif/tests/run-pay-web-dependencies-parser-test.php` | **16/16 PASS** |
| `node sif/tests/run-uc015-pack-release-no-db.cjs` | **15/15 PASS** |
| `php -l` servei i test, `node --check` JS | PASS |

**191/191 PASS locals.** L'antic servei sobre la regressió ampliada falla al cas de custòdia signada incoherent, com s'esperava. Ni MySQL real, ni HTTP autenticat, ni Redsys, ni operació AEAT, ni navegador/SMTP, ni runner CI del nou SHA no s'han executat.

[Registre versionat de SHA i resultats](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-signed-custody-no-db.json). El cas d'ús global continua **NO-GO**: executor multireceptor #856/#778/#679 i tres rutes SIF PACK absents del manifest propietat #976. No s'ha fet merge, FTP, DDL, activació de flags ni desplegament.
