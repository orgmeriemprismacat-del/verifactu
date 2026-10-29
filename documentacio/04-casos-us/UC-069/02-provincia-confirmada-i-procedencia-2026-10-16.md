# UC-069 · Província fiscal confirmada, procedència i hash de proposta

**Data:** 16/10/2026 · **Main reconsultat:** `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` · **PR:** [#944 DRAFT](https://github.com/orgmeriemprismacat-del/verifactu/pull/944)  
**Estat:** nou contracte SIF IMPLEMENTAT EN BRANCA, provat localment sense BD; **NO-GO** HTTP complet/UC-004/UC-069 global. No s'ha fet merge, desplegament, FTP, migració física, activació de flags ni prova amb dades reals.

## Necessitat i decisions vigents

UC-069 exigeix confirmar la identitat del receptor fiscal i guardar la fotografia exacta **abans d'emetre**. DEC-UC069-CONFIRM-2026-10-16-01 aprova confirmació explícita de comanda o d'operador de gestió amb traça. UC-128 (DEC-UC128-MINIM-2026-10-16-01 a PR #945) ajorna la normalització CP–població avançada, **no** la captura de dades fiscals necessàries. La UC-087/PR #942 confirma domicili, població, província, país i identificació diferenciada; els IDOtro i tractaments d'altres països continuen en el seu propi front.

La font llegat `InvoiceBeforePaymentBillingPartyRepository::loadByEntityId` selecciona `entitats.ID/CIF/RAO/ADRECA/CP/POBLACIO/ID_RESP` i retornava `province=null`; el codi canònic no pot inferir la província a partir del CP, població o adreça de l'alumne. L'anterior fixture de `run-uc069-confirmation-no-db.php` amb `ES/province=null` que es considerava positiva queda **SUPERADA PER** aquest contracte d'exigibilitat per a ES.

## Contracte executable afegit sense tocar el llegat

1. **Entrada SIF autenticada:** `sif/src/Service/InvoiceBeforePaymentHttpInputValidator.php` accepta el nou camp opcional `billing_province` en el JSON HMAC `UC004-V1` per a `preview` i `confirm`. `InvoiceBeforePaymentProvinceInput::normalize` exigeix un text real, 2–100 caràcters, sense etiquetes HTML o controls, i retorna el valor retallat. El valor va a `context.billing_province`, no a un UPDATE de l'entitat.
2. **Preparació des del servidor:** `InvoiceBeforePaymentLegacyPreparationService::prepare` continua llegint les inscripcions i entitat des de BD. Només quan rep una província explícita validada, la situa a `billing.province` per a aquesta proposta i afegeix `uc004_context.billing_province_source = OPERATOR_DECLARED`. El constructor de payload conserva l'origen; el fingerprint canònic inclou el valor i la procedència. Això significa **declarat/confirmat per operador**, no postalment verificat.
3. **Regla de confirmació:** `InvoiceBeforePaymentFiscalConfirmation::fromPreview` exigeix per receptor amb `country=ES`: `billing.cp` i `billing.province` no buits **i** procedència `OPERATOR_DECLARED` en el snapshot. Altres camps bàsics continuen requerits. Si falta cap dada, 422 sense factura; si es canvia la província entre preview i confirm, 409 i cal reconstruir la proposta i acceptar-la de nou.
4. **Integritat d'emissió:** el receptor/rol i hash acceptats passen als registres `billing_profile_history` i `sif_audit_event` en la mateixa transacció, amb postcondició abans del COMMIT. No s'editen factures emeses i UC-069 no registra cap pagament.
5. **UI INTRANET (encara 503):** `intranet/js/alumnes-genera-factura-abans-pagar.js` mostra les dades fiscals i desactiva la casella d'acceptació quan el receptor ES no té CP o província; afegeix explicació sense inventar dades. La captura editable/transport signat del nou camp **no estan enllestits**: no presentar aquesta visualització com a un formulari funcional de correcció.

## Dependències que es mantenen sense duplicar

- **#852:** propietària d'`intranet/SifInternalApiClient.php`, encara no transmet `confirmed_fiscal_snapshot:true` ni `billing_province` pel cos signat de preview/confirm. [Comentari de dependència](https://github.com/orgmeriemprismacat-del/verifactu/pull/852#issuecomment-6206387891) actualitzat. No copiar signadors ni inventar rol d'operador. El contracte de UI/proxy de captura s'ha d'integrar i provar juntament amb aquest client abans de retirar cap `503`.
- **#945 (UC-128):** pantalles WEB/PAY i regles de província a canals públics; no tocar-les des d'aquesta PR.
- **#942 (UC-087):** `id_type/id_country` i validadors AEAT per receptor no ES. No deduir tipus del país ni prometre factures internacionals habilitades.
- **#871 (UC-004):** imports monetaris exactes del builder; no sobreescriure'l amb codi de la branca antiga.
- **#885 i #856:** checkout CURS i fiscalitat multireceptor PACK/GRUP respectivament.
- **`InvoiceService::issueInvoice` directe:** frontera central compartida; els callers PHP que esquiven `InvoiceBeforePaymentService` requereixen guard i prova separada amb el seu propietari. La barrera UI/UC-004 no és un control universal de qualsevol emissió.

## Proves i evidència

| Prova | Estat d'execució | Límits |
| --- | --- | --- |
| `run-uc069-confirmation-no-db.php` | **12 PASS / 0 FAIL** | Amb/sense província, origen, CP, canvi de hash, receptor i rol |
| `run-uc069-persistence-no-db.php` | **15 PASS / 0 FAIL** | Persistència/replay/rollback **amb doble PDO**, no MySQL |
| `run-uc069-sif-http-consent-no-db.php` | **8 PASS / 0 FAIL** | Normalització del cos, no petició HTTP signada real |
| `run-uc069-issue-gate-no-db.php` | **12 PASS / 0 FAIL** | Gate per entorn/servei, no emissió fiscal |
| `run-uc069-province-no-db.php` | **10 PASS / 0 FAIL** | Normalització i cos SIF; comprovació estructural de la procedència |
| `run-uc069-preparation-no-db.php` | **9 PASS / 0 FAIL** | Preparació/confirmació/hash reals amb repositoris/assembler/builder sintètics |

**Total:** **66 PASS / 0 FAIL**, PHP 8.4.24 en arbre local selectiu de blobs GitHub exactes. [Evidència nova amb SHA](../../05-proves-i-evidencies/UC-069/2026-10-16-provincia-confirmada-66-pass.json). L'evidència anterior de 42 PASS es conserva separadament com a tall històric; no se'n reescriuen les conclusions.

**Només preparat / NO EXECUTAT:** test MySQL de `InvoiceBeforePaymentCommandServiceTest` ampliat per província i reintents; test de navegador `intranet/tests/test-uc069-preview-boundary.cjs` a checkout complet; validació HMAC real i sessió/CSRF; MySQL8 i concurrència; AEAT/XML/PDF/QR, SMTP, Redsys i hosting. GitHub Actions ha retornat `failure` amb zero passos, que no acredita una fallada funcional.

## Criteri pendent abans de GO

Un operador autoritzat ha de poder introduir/corregir la província, obtenir una **previsualització nova enviada i signada pel client de #852**, veure-la completa amb el receptor legítim, confirmar-la i obtenir perfil fiscal i esdeveniment d'auditoria persistits atòmicament al SIF. Només després es pot valorar retirar el 503 d'UC-004 amb proves reals i autorització diferenciada. La falta del servei geogràfic avançat no bloqueja automàticament el desenvolupament; la falta de dades fiscals obligatòries sí.

**UC-069 PARCIAL / NO-GO.**


## Addenda: resposta tardana de preview i consentiment obsolet (UC069-RACE-01)

En l'anàlisi estàtica del JavaScript `intranet/js/alumnes-genera-factura-abans-pagar.js` s'ha identificat que les peticions `preview` asíncrones podien tornar fora d'ordre i mostrar una proposta antiga després d'un canvi d'entitat, selecció o observacions. El SIF tornaria a comprovar el fingerprint abans d'emetre, però això no evita una UI confusa o una acceptació visual obsoleta.

**Correcció en branca:** nou `uc004PreviewGeneration`, incrementat en invalidar. Cada `refreshUc004Preview()` invalida el consentiment anterior abans de l'AJAX i conserva `requestGeneration`, `requestIds`, `requestEntityId` i observacions de la petició. Els `done/fail` tardans s'ignoren quan la generació o les dades visibles han canviat. Una resposta vàlida també ha de coincidir amb els IDs d'inscripció i identificador d'entitat retornats pel SIF. No es restaura cap confirmació antiga després de l'error d'una altra petició.

**Proves i límits:** compilació sintàctica V8 PASS dels dos blobs JS i 11 invariants estructurals PASS sobre el codi exacte; `intranet/tests/test-uc069-preview-boundary.cjs` incorpora comprovacions focalitzades **preparades però NO EXECUTADES dins d'un checkout complet**, igual que les proves de navegador/JQuery/CSRF. [Evidència estàtica amb SHA](../../05-proves-i-evidencies/UC-069/2026-10-16-preview-concurrency-static.json).

Aquest canvi és específic de la gestió de previsualització; no modifica l'API fiscal, cap entorn ni el 503 actual. **No converteix el recorregut UC-004/UC-069 en operatiu.**


## Revalidació posterior de captura (mateixa PR #944)

**SUPERADA PARCIALMENT** la indicació que la UI i el validador no capturen/conserven la província: la [reauditoria 03](03-reauditoria-main-i-captura-provincia-2026-10-16.md) incorpora la declaració editable, enviament a la frontera INTRANET, invalidació immediata i retorn tipat de consentiment/província. El proxy/client signat encara no els transporten fins al SIF: dependència #852, **NO-GO**, sense activació ni canvi del 503. Cap equivalència amb verificació postal externa.
