# UC-015 / UC-087 · Reconciliació de confirmació fiscal PACK i límit AEAT de 120 caràcters

**Tall:** 20/10/2026. **Main contrastat:** `d195e5a2b8d5057ab6bccd0eb3c6e5841db9341a`. **Integradora candidata:** [PR #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), OPEN/DRAFT, NO-GO fiscal i sense merge. **Propietària originària del component PACK/retorn:** [PR #1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), HEAD revisat `d83042e76599bb165c95b4953571e2ffd2fd6756`, també oberta i sense merge.

## Decisions i estat de codi

S'han consultat `AGENTS.md`, el registre i protocol de decisions, DEC-INT-PACK-GRUP-2026-10-12-01 (cobertura neta, F1 múltiples quan sigui legítim; **SUPERADA PER** aquesta decisió la regla històrica de factura única general), DEC-GOV-UC-DEV-2026-10-16-01 (separar implementació, proves, verificació, integració i desplegament), el dossier #1006 UC-015/24 i les PR afectades. Aquesta correcció **no inventa una política fiscal nova**: recupera els guards vigents de la propietària #1006 i conserva F-01/UC-088 defensiu a la #1099.

### Regressió contrastada entre #1006 i #1099

El PAY integrador havia conservat el consentiment multi-sessió i la revocació després de CSRF de #1006, però **sense el guard nou del màxim de 120 caràcters Unicode del destinatari fiscal**. El formulari integrador encara permetia 180 caràcters a `billing_name`. En aquest estat, un destinatari de 121 caràcters podia ser acceptat com a correcció fiscal abans de descobrir-se que no es podia representar al camp `NombreRazon` de l'emissor; el pagador declarat i el destinatari fiscal no són la mateixa persona.

La reconciliació selectiva preserva:
- `web/inc/PackBillingConfirmation.php@8537bc974bd6bc15c2ace772d24bd4c2c5030a65`: després d'autenticar CSRF/scope i revocar el nonce previ per al mateix `IDPAG`, exigeix `preg_match_all('/./us', name) <= 120` i retorna el codi editable `BILLING_FIELD_INVALID_name` davant 121 caràcters. El nom del **pagador declarat** manté el seu límit independent de 150.
- `web/pagina_confirmar_facturacio_pack.php@7509c012d0391acb295c96a947b8bbd811f8158d`: camp HTML de nom fiscal limitat a 120, dependència `FiscalRecipientIdentification.php` explícita; l'origen PAY, CSP, CSRF, formularis i recuperació HTTP 422 preexistents romanen intactes. Aquest blob coincideix amb l'original #1006.
- `sif/src/Service/PackBillingConfirmationPolicy.php@19e896b84898a1e8ea00f2238f0cddbbba7f7b99`: normalització fiscal server-side més límit 120 Unicode del destinatari, **sense esborrar el guard F-01** contra múltiples receptors. Rebutja també mapes ocults a `billing` o `payer`, abans de normalitzar-los i perdre'n la procedència, i ID_PACK/IDPAG no canònics al snapshot SIF confirmat.
- El servei de creació d'intents `RedsysPackPaymentIntentService` conserva els guards d'#856: els receptors fiscals no poden venir de `snapshot.items[].inscription`, ni utilitzar floats/arrays/identitats falsejades. L'executor compartit encara exigeix **un sol destinatari fiscal**.

### Tests i fonts propietàries incorporats

Còpia exacta de #1006, sense esborrar els tests ja presents:
- `web/tests/uc015_pack_billing_confirmation_test.php@905c4954eccba45fcc733ea8a0901c0535639b7e`, incloses la validació de 120/121 Unicode, nonce de correcció, separació pagador/destinatari i IDOtro deshabilitat.
- `web/tests/uc087_pack_fiscal_screen_wiring_no_db.cjs@9b5a63267b2cb0aa29a39f64c1bae58b0ba36451`, contracte de nom, helper UC087 WEB/SIF idèntic, CSP i formulari.
- `sif/tests/run-uc015-pack-manifest-parity-main-no-db.cjs@2af8cf3f1d4a73cb41165fc2fe478899bf40f18b` més dossier original `documentacio/04-casos-us/UC-015/24-uc087-integracio-fiscal-pack-2026-10-19.md`.
- `sif/tests/run-uc087-pack-signed-boundary-no-db.php@0747f77302790ec5494b6aaf8dfec00ec760b7ab`, prova de SIF Unicode 120/121, origen fiscal i IDOtro, ampliada a la integradora per provar mapes F-01 aniuats, identificadors comercials no canònics i negatives.
- `.github/workflows/uc015-pack-billing-session-isolation.yml@9068029ed384382005c53b0a8007273975a27ff9` (proves WEB/PAY) i `.github/workflows/uc015-pack-verified-return.yml@cae7baea3beac75e5ff5549356f184207a2bcfdc` (proves SIF i comprovació de manifest). Els workflows només són **preparats**, no equivalen a proves executades si Actions no rep runner.

**Reconciliació de main:** mentre es consolidava, main va passar de `2e896a69ed75921cf65d157b1264f8590341eec5` a `d195e5a2b8d5057ab6bccd0eb3c6e5841db9341a`, 6 commits i 5 fitxers de documentació UC116; **0 solapaments** amb els 256 paths del candidat. Antic HEAD guardat a `backup/uc015-pr1099-pre-main-sync-20261020-57314cb0`. La branca #1099 s'ha reconstruït sobre el nou main amb exactament els 256 blobs propis, amb actualització condicionada al SHA anterior, sense cap merge sobre `main` ni substitució de fitxers de tercers.

## Proves realment executades

- **PASS estàtic 16/16**: comprovacions amb fonts i SHA de GitHub del límit Unicode WEB/SIF, ordre CSRF→revocació→normalització, mapa F-01 aniuat, identitats canòniques, helper explícit, fixtures i contractes versionats. No és execució del runner Node original.
- **PASS PHP aïllat 7/7** sobre el càlcul `preg_match_all('/./us')`: 120/121 ASCII, 120/121 caràcters Unicode accentuats, 120/121 emoji i UTF-8 malformat (PHP 8.4.24). **No és execució del servei original complet**.
- **NO EXECUTATS en aquest tall:** `php web/tests/uc015_pack_billing_confirmation_test.php`, `php sif/tests/run-uc087-pack-signed-boundary-no-db.php`, `node web/tests/uc087_pack_fiscal_screen_wiring_no_db.cjs`, `node sif/tests/run-uc015-pack-manifest-parity-main-no-db.cjs`, la suite general Node/PHP, MySQL, Redsys signat, SMTP, PDF/QR, AEAT i WEB-DEV/PAY-DEV PRE/E2E. El repositori privat no és clonable per xarxa des de l'entorn local de PHP; no marcar falsos PASS.

**Estat de desenvolupament:** correcció WEB/PAY/SIF feta a la #1099 i reconciliada amb el nou `main`. **UC-015 encara NO-GO**, perquè falta el connector fiscal multi-receptor N F1/un CHARGE i les validacions integrades/tributàries de desenvolupament. Cap canvi de BD, certificat, secrets, flags, FTP, pagaments ni AEAT.


### Evidència addicional de PHP amb el codi SIF literal

A la mateixa represa s'ha copiat `sif/src/Service/PackBillingConfirmationPolicy.php` des de GitHub a un directori temporal i s'ha verificat l'exactitud amb `git hash-object`: **`19e896b84898a1e8ea00f2238f0cddbbba7f7b99`**, igual al blob del commit candidat, sense cap modificació. El fitxer original ha passat `php -l` amb PHP 8.4.24. Un harness no-DB ha invocat directament `PackBillingConfirmationPolicy::normalize` i `::scope`: **34/34 comprovacions PASS**, incloent 120/121 caràcters ASCII, accentuats i emoji, UTF-8 malformat, mapes F-01 al nivell superior/billing/payer, PACK_ID/IDPAG amb floats, zeros i sufixos, i formes canòniques de text.

**Límit important:** per executar aïlladament la classe SIF original, el harness injecta un doble compatible de `CourseBillingConfirmationPolicy` i de `SifException`; per tant **no valida la normalització tributària real de CourseBillingConfirmationPolicy**, ni prova el runner versionat `run-uc087-pack-signed-boundary-no-db.php` complet. El codi SIF propi de PACK sí que s'ha executat i el seu blob s'ha acreditat exactament, diferència important respecte a l'assaig de fórmula Unicode 7/7 anterior. Evidència ampliada a [2026-10-20-uc087-pack-120-f01.json](../../05-proves-i-evidencies/UC-015/2026-10-20-uc087-pack-120-f01.json). Aquestes proves no autoritzen el runtime multi-F1, merge ni desplegament.
