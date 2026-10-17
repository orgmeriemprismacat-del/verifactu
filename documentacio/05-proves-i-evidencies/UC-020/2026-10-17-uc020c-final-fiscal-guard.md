# UC-020c · Guard de contracte immutable al constructor fiscal compartit

**Data:** 17/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`. **Estat:** codi publicat en draft PR #978, **NO INTEGRAT / NO-GO E2E**.

## Troballa i correcció

El camí de Redsys amb intenció SIF persistida i el recuperador poden invocar `LegacyCourseInvoicePayloadBuilder::build()` directament a partir d'un `snapshot` que ja era a PAY. Els guards nous de `ManualCourseInvoiceService` i `RedsysCourseInvoiceService::issueFromValidatedNotification()` només protegien les vies amb un `discountSnapshot` explícit, **no aquest camí del constructor compartit**. Un futur error de serialització de l'intent podia convertir una promoció temporal en una factura sense reducció desglossada o en una reducció incoherent.

`sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php` s'invoca **al principi** de `LegacyCourseInvoicePayloadBuilder::build()`, després d'identificar el bloc d'inscripció i abans de calcular imports i línies fiscals. Per matrícula `TIPUS_DESC` 11–99 o origen de descompte `PROMOCIO_TEMPORAL`, exigeix:

- Origen exacte, id positiu, mode PERCENT/AMOUNT, sense codi manual ni components apilats pendents d'aprovació.
- Base/descompte/net en cèntims decimals exactes, estrictament positius, amb `base − descompte = A_PAGAR`.
- Si `mode=PERCENT`, percentatge enter positiu concordant amb el net i l'arrodoniment en cèntims ja validat a WEB. En `mode=AMOUNT`, cap percentatge residual.
- `payment.contract_total` igual al net original si existeix, i cap `paid_before` o `covered_before` no nul sense aquest total.
- Un snapshot temporal absent, alterat o incompatible falla tancat amb `SifException::conflict` **abans** de la construcció de línies. Els altres tipus de matrícula conserven el seu camí preexistent.

Aquesta comprovació és **defensa en profunditat, no una prova de signatura criptogràfica**. L'empremta i la identitat de fila es validen al punt d'entrada amb `TemporalCourseSnapshotReader` i `TemporalCourseSnapshotPolicy`; el constructor no inventa procedència ni rellegeix el catàleg.

## Evidència executada en aquesta continuació

| Fitxer exactament executat | Git blob verificat amb `git hash-object` | Resultat |
| --- | --- | --- |
| `sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php` | `6f73f63ad33dbcd13f9223a5e443febaa7d4bd08` | `php -l` PASS |
| `sif/tests/Offline/Uc020cTemporalInvoiceSnapshotGuardOfflineTest.php` | `5fad19d8afc3e6366b01c2fd8212240ea7453208` | `php -l` PASS; **39/39 PASS** |

Entorn local: PHP CLI 8.4.24, sense DB/MySQL, RedSys, SMTP ni AEAT. S'ha executat amb les fonts byte-a-byte idèntiques a les de la branca GitHub:

```bash
php sif/tests/Offline/Uc020cTemporalInvoiceSnapshotGuardOfflineTest.php
```

La prova cobreix contracte correcte complet, primera/segona fracció, reducció per import, tipus 11/15/99, tipus no temporals, absència de descompte, origen, identitat, codis, acumulacions, imports, percentatges, contract_total, `paid_before` i `covered_before` incoherents.

També s'han verificat **9/9 condicions estàtiques sobre fonts retornades per GitHub**: el guard és cridat abans de `lineAmounts`, el manifest `sifFiles` inclou el nou guard i el builder existent, el nou test consta al contracte de CI i la ruta de Redsys real utilitza el builder compartit. Aquest PASS estàtic no equival a haver executat tot el constructor fiscal.

## Publicació i límits

- `LegacyCourseInvoicePayloadBuilder.php` incorporat a la PR #978 amb la crida al guard; `sif/config/pay-domain-deployment.json` incorpora el nou PHP sense desfer la resta de dependències del `main`.
- `sif/tests/Offline/Uc020cTemporalSnapshotWiringTest.php` carrega el guard també en els escenaris de prova complets.
- `sif/scripts/preflight-uc020c-code-release.cjs` inclou la prova com un **20è executor offline**; `.github/workflows/uc020c-temporal-offline.yml` inclou els lints i prova.
- **NO EXECUTAT** en aquest tall: suite completa de 20 proves contra checkout GitHub, PDO-spy de builder real, MySQL real amb dues sessions, FTP, migracions SQL, triggers/GRANTs, Redsys, factura SIF/PDF/AEAT, E2E DEV/PRE. No equiparar-los a PASS.

**Dependència transversal de release detectada al main del 17/10:** `sif/scripts/build-pay-dev-overlay.cjs` exigeix enumerar tot PHP de `sif/src` al manifest `sifFiles`. Després de la fusió d'UC-087 (#1063), quatre classes PHP d'aquell front no consten al manifest de `main`: `AeatRecipientCountryCatalog.php`, `FiscalRecipientIdentificationBoundary.php`, `FiscalTextXmlGuard.php` i `SpanishNifControlDiagnostic.php`. Aquest bloqueig afecta la construcció estricta del paquet global i s'ha notificat al front propietari [#1063](https://github.com/orgmeriemprismacat-del/verifactu/pull/1063#issuecomment-6227412764). **No s'hi ha duplicat la correcció des d'UC-020c**, i el preflight PHP 39/39 de la nova classe continua essent independent del paquet FTP.

**Pendents de decisió funcional/fiscal:** precedència `TIPUS=15`, interpretació de `PERCENTATGE`, acumulacions. El nou guard és conservador i no concedeix cap acumulació ni aprova una regla comercial nova. **No s'han modificat dades, flags ni entorns; cap merge.**
