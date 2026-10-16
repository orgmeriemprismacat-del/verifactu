# UC-128 · Reauditoria de la recuperació fiscal i ordre CSRF (16/10/2026)

> **Continuació del dossier 07, no substitució integral.** Les proves i afirmacions anteriors són històriques al seu SHA. **SUPERADA PARCIALMENT** l'afirmació del dossier 06 segons la qual no quedava cap canvi de codi identificat en el lot mínim: aquest tall ha detectat un error de classificació de peticions amb CSRF invàlid i dada fiscal corregible. No hi ha evidència de cobrament, nonce o factura creats en aquestes peticions.

## Tall immutable, governança i propietats

- `main` llegit: `d86dbe48e24dc3156296b071f99cc0354ad4f418` (16/10/2026). Repositori privat `orgmeriemprismacat-del/verifactu`.
- #945 (DRAFT, no fusionada), HEAD previ al lot `4f2512374f008fbd06466ba1a71f10f270618cc2`, base GitHub `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. En el tall previ hi havia **349 commits de main no incorporats** i mergeabilitat `dirty`; no donar per reconciliats els deltes concurrents.
- Codi de la correcció a #945: `7d570c21d1d6722fb47565286572804268c0fec7` (CURS), `d7312f524493035dda836da4fb95b786c2aafa79` (GRUP), `ece9a6091ea252227be5113ffb8051a8fbab2e5d` (REGAL) i `34931534ed3a28de4fd024e3b45379322052d2d7` (regressió de render). Els nous commits del dossier/evidència són posteriors.
- Decisions contrastades: `DEC-GOV-2026-10-11-01`, `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` (a main) i `DEC-UC128-MINIM-2026-10-16-01` (només #945). La fase geogràfica CP–població avançada continua ajornada expressament i no es canvia la política fiscal.
- Dependències contrastades, **totes branques obertes i no integrades al main llegit**: #942 (`3efe6c6c818bf03a00428f8ae2dc18f7f4365bf3`, ID fiscal); #944 (`2424635ad74313d91df0a9dffc56b5ccd3d8fb88`, operador i consentiment); #852 (`f2f4227942982356e3f63481d3d7e1eee382c88d`, signador/emissor); #856 (`aded623dd182054e91e7175f99d5773bb9fb80a8`, plurireceptor); #1003 (`7f8c2a4cbcb5acabc2bc6d6dfc4582258fcc615c`, sessió PACK). No s'han fusionat ni rebasat aquestes branques.

## Recorregut revalidat

1. **WEB — entrada:** `web/ajax/enviarInscripcio.php` grava la matrícula a `inscripcions` i pot registrar `poblacions_validar` com a candidats de revisió, **no** com a validació postal. Identitat/import i enllaç del checkout han de venir de lectors autoritatius. La captura acadèmica no és automàticament l'adreça fiscal d'una empresa receptora.
2. **PAY — captura:** quatre pàgines `web/pagina_confirmar_facturacio_{automatic,grup,pack,regal}.php`; `begin()` desa sessió `PRISMA_BILLING`, repte CSRF, identificador de token/abast, pagador declarat i expiració; no genera un `CHARGE`. Forms POST i CSP, valors escapats, consentiment previ al pagament.
3. **PAY — confirmació:** token/abast aprovat → sessió vigent + comparació CSRF → normalització fiscal mínima, classificació `id_type/id_country` condicionada i província obligatòria per ES → nonce temporal vinculat a la sessió només quan tot és vàlid. La correcció nova inverteix **només** l'ordre entre verificació de sessió/CSRF i normalització a CURS, GRUP, REGAL, i tanca sempre la sessió davant excepció del normalitzador. Manté les dades fiscals introduïdes, no reobre cap via legacy.
4. **SIF — frontera signada:** `CourseBillingConfirmationPolicy`, delegació Group/Pack/Gift i els quatre serveis `Redsys*PaymentIntentService` tornen a comprovar receptor/pagador, `confirmed_at`, import, abast, classificació i reús immutable de `confirmed_billing`/`declared_payer`; la creació de nonce PAY no és un pagament.
5. **Després de l'intent:** resposta Redsys/callback/worker, `InvoiceService`, `InvoiceRepository` i `BILLING_*` immutables, PDF/QR, registre/XML/cua AEAT, projeccions i avisos SMTP: dependències reals de sortida, **no executades ni certificades E2E** en aquest lot. La presència de classes/repositòris no acredita emissió efectiva.

### Error i recuperació (diferència provada estàticament)

- Host/origen/mètode/flag no autoritzat → 403 a les pàgines corresponents. Token caducat, abast, sessió, expiració o CSRF fals → 409, sense formulari editable amb el repte fals i sense nou nonce.
- **Defecte antic:** les tres classes cridaven `normalize()` abans de comprovar el CSRF. Una província ES buida o un país fiscal `ZZ` amb CSRF fals podia derivar en excepció corregible i la pàgina presentar un **422**, malgrat una sessió no autoritzada.
- **Corregit a la candidata #945 (CURS/GRUP/REGAL):** la normalització ja s'executa després de validar sessió, token/abast i CSRF; excepció → `session_write_close()`. CSRF vàlid i dada incompleta → 422 editable, valor conservat i cap nonce; nova correcció torna a passar per les guardes. No canvia cap valor de snapshot.
- **PACK — pendent al front propietari #1003:** `web/inc/PackBillingConfirmation.php` `@7f79058c7e54f57be73d541fd76dacb661fffc04` conserva el mateix ordre incorrecte al nou flux per IDPAG. Defecte i prova notificats al comentari [#1003](https://github.com/orgmeriemprismacat-del/verifactu/pull/1003#issuecomment-6217380635). No s'ha editat el fitxer aquí. La correcció ha de preservar l'aïllament simultani dels PACK i les sessions v1.
- Si existeix una intenció Redsys congelada i canvien receptor/província/país/document → 409 i conciliació/nova operació autoritzada, mai editar `DS_ORDER` o el snapshot. Si ja hi ha factura → classificar via UC-120/074/005, mai fer UPDATE de `BILLING_*`.

## Comparació i classificació de fitxers

| Camí / família | Classificació i procedència |
| --- | --- |
| `web/inc/CourseBillingConfirmation.php` | **ADAPTAT a #945**; guard UC128/UC087 preexistent en la candidata, ara també ordre CSRF segur. Base `main@2ad824d326163c186003d239e42b505adcf55007` ≠ #945 inicial `1a0e6ae2defe92a57c4ee20e5f929cde0793643d`; no restaurar el main com si tot delta fos un defecte. Nou blob `2e40ab5b0caef30b17648c5437d66d9f1f7ed2e4`. |
| `web/inc/GroupBillingConfirmation.php` | **ADAPTAT a #945** des del blob igual a main `81d17db2e4d627000ce5bb4f3bce73993359ce23`, nou `9fbad0a481bed193d11c9f823470556e54b636c0`. |
| `web/inc/GiftBillingConfirmation.php` | **ADAPTAT a #945** des del blob igual a main `f9c0475a29dfd203602d1716ab735dd03f259436`, nou `4123e8f071550f7f30bfa595164aa8a60c295a53`. |
| `web/inc/PackBillingConfirmation.php` | **PENDENT DE PROMOCIÓ/DEPENDÈNCIA #1003**, no tocar: nou model multi-PACK amb defecte d'ordre CSRF encara pendent del propietari. |
| Quatre pàgines de confirmació + `web/tests/uc128_form_recovery_test.py` | Pàgines **adaptades a #945** en lots previs; runner ara **adaptat** amb sis negatives de CSRF malformat a CURS/GRUP/REGAL, no PACK fins que ho corregeixi #1003. |
| `sif/src/Service/CourseBillingConfirmationPolicy.php`, `sif/src/Service/FiscalRecipientIdentificationBoundary.php`, duplicats purs UC087 de WEB | **PENDENTS DE PROMOCIÓ** de #945 i coordinació amb #942; no reimplementar ni copiar des d'un altre servidor en runtime. |
| `web/ajax/enviarInscripcio.php` | **JA CONSOLIDAT a main** per al seu paper acadèmic: main `1ed5040aa695d1c281ead8975a10d17ba2aa89f5`; codi-drive `8bbb14c764ca4e576ef5da61812e7a3775a5c970`; original `2c730d9193ff36b698d341e329a8f77273e3f089`. Diferència històrica legítima (IDPAG/promocions), no es promociona el writer antic. |
| Normalització postal avançada, font de CP–població i propagació de discrepàncies | **AJORNAT EXPRESSAMENT / PENDENT DE DECISIÓ**, no declarar implementació. |
| `original/`, `codi-drive/` i edició fiscal legacy retirada | **SUBSTITUÏT/REFERÈNCIA IMMUTABLE**, sense restauracions ni canvis. Fonts `codi-drive/pay-prisma-cat-canvis-verifactu/inc/` i `original/web/inc/` no tenen aquests confirmadors nous. |
| Configuració real, dades/hosting | **PENDENT DE DETERMINAR**, no acreditar amb templates o fixtures. |

## Proves i evidència (sense heretar PASS)

- **REVISIÓ ESTÀTICA EXECUTADA sobre blobs retornats per GitHub:** 3/3 confirmadors modificats tenen verificació CSRF abans de `normalize`, `session_write_close` davant error i creació de nonce després de validar. SHA exactes detallats a la matriu anterior.
- **PROVA AUTOMATITZADA PREPARADA, NO EXECUTADA ARA:** `python3 web/tests/uc128_form_recovery_test.py` exercita les quatre pàgines amb tokens/sessions reals i lectors/BD doblats; la revisió ha afegit 6 negatius (CSRF fals + província buida / país invàlid en tres variants). Total esperat **110 assercions**. Cal executar-la sobre checkout físic de l'HEAD nou, junt amb tests PHP/Node/lint. La xifra **104 PASS** correspon al HEAD precedent i **no** prova aquest nou canvi.
- **CI no acreditada al nou HEAD:** antecedents #945 de workflows amb `failure` i jobs sense passos; no confondre infra amb FAIL funcional. HTTP/TLS, PHP 8.2/8.4 completa, MySQL/locks, navegador/CSP, Redsys, callback, worker, factures, PDF/QR/XML/AEAT, SMTP i E2E **NO EXECUTATS**.
- **Control de regressió PACK pendent al #1003:** amb sessió/token vàlids, `billing_csrf=forged` i `billing_province=''` o `billing_country=ZZ` → 409 sense nonce; amb CSRF vàlid → 422 editable. Validar simultàniament dos PACK del mateix navegador (A/B) sense invalidar el nonce legítim de l'altre.

**Estat:** codi adaptat només a la PR #945, pendent integració/reconciliació amb main; #1003 té una dependència de codi oberta; posteriorment configuració, dades i proves d'entorn. **UC-128 NO ACABADA / NO-GO**, sense merge, rebase, desplegament, FTP, migració, flags, secrets ni dada real.