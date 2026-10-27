# UC-015 · PACK íntegre d'un únic receptor — consolidació de codi, 24/10/2026

**Abast tancat d'aquest increment:** una alta PACK amb N inscripcions del mateix `IDPAG`, pagament **íntegre** de l'import pendent no cobrat, un únic receptor fiscal confirmat i **sense factura prèvia**. Cap canvi funcional per multireceptor, fraccions avançades o saldo d'una F1 preexistent.

**Candidata:** [PR #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), sobre `main@175bb506144a2b13223f310a83e5a79e8eb4536f` en el tall de reconciliació; actualitzar els SHA de HEAD abans de qualsevol verificació. **NO està fusionada a main**. Respectar `AGENTS.md`, la decisió `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01` i `DEC-PAY-BILLING-CONFIRM-2026-10-12-01`.

## Camí implementat en la candidata

1. **WEB:** `web/ajax/enviarInscripcioPack.php` reserva `IDPAG` durador abans dels correus interns i de l'INSERT; conserva `RID/RH1`, N línies `PACK_ORDINAL`, import/descompte/total en cèntims exactes, lot UC-107, ACK postcommit i recuperació si l'estat COMMIT és desconegut. La correcció [`143055a`](https://github.com/orgmeriemprismacat-del/verifactu/commit/143055a314cccd823e42912ba9f4204026d485ea) canvia **només el paràmetre #19, IDPAG, de `d` (double) a `i` (integer)** a l'INSERT; els 23 bindings i `A_PAGAR` com a cadena DECIMAL es preserven. Regressió a `web/tests/uc015_pack_enrollment_writer_contract.cjs`.
2. **PAY:** `PackPaymentGate` reconstrueix l'abast total/identitat/import dels membres; la pantalla `pagina_confirmar_facturacio_pack.php` exigeix el token, CSRF i nonce quan la confirmació fiscal està habilitada. Una confirmació immutable per `IDPAG`, import i grup de matrícules; pagador declarat separat del receptor. És **requisit de l'acceptació** tenir actiu el gate de confirmació fiscal abans de permetre cobrament nou. La correcció [`052cc16`](https://github.com/orgmeriemprismacat-del/verifactu/commit/052cc166c31a116f1423e8cd3697b722fb884572) fa que WEB **no ofereixi** un nou formulari de targeta PACK amb flag OFF i que PAY el denegui amb HTTP 503 **abans de crear la intenció SIF**. La correcció [`6c26a45`](https://github.com/orgmeriemprismacat-del/verifactu/commit/6c26a45b140c69e61e62b05288e973c388bf8126) denega també la creació via **API interna signada SIF**, sense tocar el processament de callbacks històrics.
3. **SIF:** `RedsysPackPaymentIntentService` valida tipus, font, DS_ORDER/IDPAG/import, i congela la confirmació fiscal. `RedsysCallbackDispatcher` llegeix **el snapshot de la intenció guardada**, no reinterpreta el formulari WEB o la pàgina de retorn; `RedsysPackInvoiceService::issueFromIntentSnapshot` preserva `confirmed_billing` al payload fiscal. Un callback confirmat ha de donar un CHARGE i una F1 quan hi ha cobertura no facturada, relacions/lots/assignacions i outbox consistents.
4. **Postcommit:** retorn WEB/PAY és només consulta; projector i notificacions són mecanismes postcommit separats, amb reintents i incidències. El lector `web/inc/SifLegacySummaryReader.php` de main es conserva literalment dins #1099 després de la reparació `4a4bb574`.
5. **Evidència decimal:** el verificador `RedsysPackEvidenceVerifier` ha recuperat la correcció exacta de #1286 (`4025d69a`) i ja no pot acceptar subcèntims normalitzats amb float.

## Porta local segura per a la variant íntegra

`node sif/tests/run-uc015-single-recipient-offline.cjs`

`node sif/tests/run-uc015-single-recipient-offline.cjs --list` mostra les proves sense executar-les. El runner agrega **12 ordres PHP/Node sense BD** ja existents: writer, seam WEB/PAY/SIF, manifest físic, moneda/descomptes, PACK fraccionat en mode OFF (per garantir que no es transforma silenciosament en un fraccionament), confirmació fiscal, gp2/V1, denegació fiscal del worker i verificador d'evidències. Estableix els flags de settlement/checkout compartit a OFF com a inici segur; cada prova que ho requereix configura i restaura els propis flags sintètics.

**CI preparat, no executat:** el workflow `.github/workflows/uc015-pack-enrollment-no-db.yml` [commit `8b50ea0`](https://github.com/orgmeriemprismacat-del/verifactu/commit/8b50ea0e55dea5c1be2c48b8eaa04a89bd27d543) queda connectat a la porta offline i s'activa també amb canvis a les rutes WEB/PAY/SIF de confirmació. La fallada de runners de GitHub Actions no es confon amb una prova PHP fallida.

**Verificació feta:** `node --check` sobre el fitxer local byte-idèntic al blob Git `a1f60a1d7eb30dc4b105f03cda468d0cd6a6acfb` PASS; `--list` exposa exactament **12** proves; totes les 12 rutes estan presents a l'arbre de GitHub de la candidata. El contracte de 23 bind-param s'ha comprovat estàticament en el blob Git del writer actualitzat. **NO s'han executat les 12 suites juntes en un checkout complet**, ni MySQL/Redsys/SMTP/AEAT. Un fitxer disponible no és un PASS funcional.

## Gates pendents fora d'aquest increment

- **Validació de codi:** executar la porta completa i els lint PHP de la candidata sobre un checkout idèntic al SHA; conservar els outputs amb versió de PHP/Node. GitHub Actions (issue #235) no proporciona evidència nativa fiable.
- **MySQL 8 i HTTP en DEV/TEST autoritzat:** dues connexions, N inscripcions sota un IDPAG, idempotència RID/RH1 i DS_ORDER, recuperació COMMIT/ACK, import exacte, un únic receptor i CHARGE, F1 i lots; provar callback duplicat/tardà i error recuperable sense segon cobrament. `sif/tests/run-uc015-tests.php` fa `TestDatabase::fresh()`: MAI executar-lo amb BD reals.
- **Postcommit / manifest:** `SifLegacySummaryReader` present i declarat, però encara cal verificar físicament el builder i la projecció UC-047, el missatge/outbox UC-058 i l'accés a documents/QR.
- **Variants separades:** rebut sobre F1 preexistent, fraccions consecutives, diverses factures, multireceptor i pagaments diferenciats continuen sota UC-002/023/047/088. No activar les vies de DEV/TEST en PRE/PROD per intentar saltar aquests pendents.
- **Desplegament:** cap DDL, FTP, flag, nou cobrament, AEAT o merge a main autoritzats ni executats en aquest increment.

**Estat de lliurament:** codi modificat i consolidat en branca; coherència estàtica parcial contrastada; proves locals conjuntes/MySQL/HTTP/PSP pendents; `main` no modificat; **NO-GO operatiu**. Seguiment [issue #1300](https://github.com/orgmeriemprismacat-del/verifactu/issues/1300).
