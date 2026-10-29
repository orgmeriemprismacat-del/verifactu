# UC-015 / UC-128 · PACK: autorització abans de dades recuperables i pagador visible (17/10/2026)

> **Complement executable a la candidata propietària [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006).** Les proves i els registres antics de #1003 es conserven pel seu SHA però la PR #1003 queda **SUPERADA PER #1006**, tancada sense merge. No implementar el mateix confirmador a #945.

## Tall, decisió i propietat

- Main observat a l'inici: `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. #1006 abans del canvi: `32faf540b3d959e07ccab03a0c7cc87bf5f1a68f`. HEAD executor després del lot `0dbbeede433c17e6ce4f97dd75215aab93fdb032`. **DRAFT, no fusionada, sense activacions.**
- Referents: `AGENTS.md`, `DEC-GOV-2026-10-11-01`, `DEC-PAY-BILLING-CONFIRM-2026-10-12-01`; el criteri mínim `DEC-UC128-MINIM-2026-10-16-01` continua documentat a #945, no integrat a main. Sense política postal nova ni canvi fiscal.
- Fitxer propietari únic: `web/inc/PackBillingConfirmation.php` a #1006. #945 té les pàgines PAY, el guard SIF, els altres confirmadors i les proves de render; són **candidates separades**, no una aplicació integrada a main.

## Error reproduït per inspecció del codi i correcció

La font anterior `web/inc/PackBillingConfirmation.php@7f79058c7e54f57be73d541fd76dacb661fffc04` normalitzava el receptor i el pagador **abans** d'obrir i comprovar la sessió `PRISMA_BILLING`, identitat de `pack_scope` i `billing_csrf`. El consumidor PAY de #945 podia classificar una dada fiscal incorrecta com a **422 editable** encara que la sessió presentés un CSRF fals. No s'acredita cap nonce/càrrec per aquesta via; el defecte comprovat és el tractament de l'error sense autorització prèvia.

- **Codi nou:** `web/inc/PackBillingConfirmation.php@4d84ef4b86e7ea867845dcd77595d8462cee0aa7`, commits `4ae0d87d7e0f2115cf490dc40c9c7a65e7ae3a6c` i `8ef882a110c0f12edd23226fdbf3a143d4cc63f0`. Primer comprova token i abast, obre sessió, resol l'entrada exacta per IDPAG i comprova CSRF; només després normalitza receptor/pagador. Un error fiscal o de pagador tanca la sessió amb `session_write_close()` i no genera nonce.
- El nom del pagador declarat necessita almenys un caràcter fora de Unicode `Z/C`, amb document sintàcticament vàlid. Campos `name` i `document` de tipus array no es converteixen a `"Array"`: rebuig tipat abans de cast. Conservar noms accentuats legítims. Aquesta validació és coherent amb PAY/SIF a #945, sense afirmar que el pagador és el titular del compte bancari.
- Es preserva el model multi-PACK de #1006: màxim vuit entrades simultànies per sessió, IDPAG separat, reobertura del mateix IDPAG revoca el seu nonce, compatibilitat de lectura v1, caducitat i comparació immutable d'abast. El navegador no pot inventar `IDPAG`, imports ni receptor fiscal autoritatiu.

## Recorregut i recuperació

1. `web/pagina_confirmar_facturacio_pack.php` (candidata #945) rellegeix l'operació WEB a través de `PackPaymentGate` i prepara token i dades editables; cap càrrec en aquesta fase.
2. `PackBillingConfirmation::begin` valida token, pagador i emet un repte CSRF per IDPAG dins la sessió PAY.
3. `confirm`: comprovació del context comercial i CSRF **abans** de normalitzar dades. CSRF fals + fiscal incomplet ⇒ denegació stale **409 sense formulari editable, nonce ni intenció**. CSRF autoritzat + fiscal incorrecte ⇒ error recuperable per la plantilla de #945 **422, sense nonce**, conservant valors escapats. Amb pagador invàlid/nom invisible, no hi ha nonce; les seves dades no són una prova de titularitat bancària.
4. Amb totes les dades confirmades, `requireConfirmed` compara nonce SHA-256, abast i expiració. L'API signada PAY→SIF revalida `confirmed_billing`, pagador i intent congelat segons els fronts #945/#856; una diferència posterior de receptor, import o IDPAG provoca conciliació, no UPDATE de snapshot/DS_ORDER.
5. Redsys, callbacks, settlement, assignacions, factura, PDF/QR/XML/AEAT i avisos postcommit segueixen altres fronts. No s'afirma E2E o desplegament per la correcció del guard de sessió.

## Fitxers i proves d'aquest increment

| Fitxer | SHA vigent a #1006 | Estat |
| --- | --- | --- |
| `web/inc/PackBillingConfirmation.php` | `4d84ef4b86e7ea867845dcd77595d8462cee0aa7` | **ADAPTAT EN LA PR PROPIETÀRIA** |
| `web/tests/uc015_pack_parallel_checkouts_test.php` | `fe4ff329afe2b3bf9ffb17f844e77c251538be36` | **AMPLIAT:** 19 originals + 4 d'ordre CSRF i errors fiscals/pagador + 10 de nom invisible i arrays ⇒ **33 esperats** |

**Revisió estàtica executada PASS:** pre-canvi, posició de `CourseBillingConfirmation::normalize` era anterior a `hash_equals($session['csrf'], $csrf)`. A la font corregida és **posterior**; comprovats `session_write_close()` en excepció, tipus estrictes de pagador i presència Unicode. Blobs retornats per GitHub després de publicar.

**Proves reals de la nova font NO EXECUTADES:** `php web/tests/uc015_pack_parallel_checkouts_test.php` (33 previstes), `php web/tests/uc015_pack_billing_confirmation_test.php` (10 històriques), prova render de #945 amb contracte combinat, CI d'aquest HEAD, PHP -l de l'HEAD exacte, MySQL, TLS/HMAC, navegador, Redsys, AEAT/SMTP, DEV/PRE/PROD. Els 10/19 PASS de #1003 i els PASS propis de #1006 continuen vinculats als SHAs anteriors, **no** al codi corrector actual. No declarar PASS del nou increment a partir d'una revisió estàtica.

**Dependències i NO-GO:** #945 ha de reconciliar la seva plantilla i política fiscal amb aquest guard. #852/#944 aporten emissor/operador, #942 la identificació NIF/IDOtro, #856 la cobertura multireceptor, i les UC de cobrament/retorn conserven decisions i proves pròpies. Normalització postal avançada ajornada segons UC-128. **Cap merge, rebase, desplegament, FTP, DDL, secrets, dades reals ni flags.** La implementació del guard PACK queda publicada, però la UC-128 global encara no és verificable com a acabada.
