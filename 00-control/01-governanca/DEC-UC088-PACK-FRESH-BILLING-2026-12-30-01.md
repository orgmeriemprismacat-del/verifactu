# DEC-UC088-PACK-FRESH-BILLING-2026-12-30-01 — Continuïtat d'accés fresh PACK/GRUP a la confirmació fiscal

**Data:** 30/12/2026. **Estat:** correctiva acordada expressament per Meriem: «resol aquest bloqueig i comprova que es pot arribar a Redsys amb el mateix pack. integra-ho amb el main, en mode transitori, sense activar cap flag ni efectuar el pagament». No és una nova regla fiscal ni una autorització de producció.

## Evidència i causa

Revalidació HTTP PAY DEV després de #2963: el mateix PACK TIC IDPAG 3000069 mostra 0,00 € abonats i 140,00 € pendents, les dues inscripcions i el formulari fiscal. En prémer CONTINUAR AMB EL PAGAMENT, HTTP 403 «Cal verificar el codi temporal abans de consultar dades fiscals o pagar.» abans del resum i de l'intent bancari. Cap pagament o nova inscripció.

A `pagina_confirmar_facturacio_receptor.php` el guard `$sourceType !== 'GRUP'` anul·lava el camp `fresh_authorization` per al PACK, tot i que `pay-web.php` ha verificat el token p1/g1 i la sessió original (font, IDPAG, caducitat, proof, inscripció, contacte, scope, invitació vigent). La pantalla d'entrada i la de revisió/edició han de transportar el mateix proof via POST cap als guards originals, no crear una sessió ni exigir un codi redundant dins la sessió fresh verificada.

## Abast i controls

- Mateixa plantilla canònica de WEB i còpia privada PAY: permet exclusivament PACK/GRUP, proof hexadecimal de 64 caràcters, marca server-owned de verificació agrupada, font PAY_ACCESS_FRESH_ENROLLMENT i coincidència estricta de tipus i IDPAG amb el contacte verificat pel gateway. El proof es conserva als dos formularis existents (també quan s'edita la revisió), mai en URL, JS, logs o emmagatzematge nou.
- OTP d'enllaços ordinaris, caducitat, revocació, verificació de sessió i abast a cada POST, signatura HMAC, CSRF, nonce, selecció fiscal, restriccions d'imports, intent idempotent i autoritat SIF intactes. No es canvien gateways, secrets, flags o política de Redsys. No es recupera una sessió caducada a cegues; usar l'enllaç original del mateix PACK i la verificació autoritzada si escau.
- Alternatives descartades: eliminar OTP/guards, reutilitzar proof d'un altre producte o IDPAG, sintetitzar prova o crear una inscripció/intenció duplicada. Complementa DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01, DEC-PAY-ACCESS-OTP-2026-11-14-01 i DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01; no supera cap regla de negoci. No afecta l'inventari funcional INTRANET (canvi de transport d'una prova PAY, no consulta/editor/cobrament INTRA).

## Proves i desplegament

PHP WASM 3 lints i `web/tests/uc088_recipient_fresh_handoff_no_db.php` 44/44 PASS: fragments PHP originals de filtre i de render de dos formularis, fresh PACK i GRUP, review/edit, OTP ordinari, proof absent/array/invàlid, tipus o IDPAG divergent, marca no verificada i paritat SHA256. Node: shell UC088 34/34 PASS, handoff Redsys parity PASS, UC118 direct checkout PASS (dobles DOM). El contracte antic `web/tests/fresh_confirmation_session_contract_no_db.cjs` falla a main per assert GRUP confirmationProof, ja substituït per confirmationState (fitxers no tocats per aquesta correctiva); no es modifica el test transversal preexistent.

Desplegament PAY DEV manual: fitxers `sif/private/checkout-release/pagina_confirmar_facturacio_receptor.php` i `sif/private/checkout-release/release-manifest.json` al mateix directori privat del hosting. Còpia WEB canònica versionada; no desplegar tests o documents. Confirmar físicament mateix IDPAG (inclòs saldo i absència de cobrament pendent), resum fiscal i entrada al TPV de proves; parar abans de targeta/pagament. Si sessió caducada, recuperar mitjançant invitació i OTP reeixit, no reemetre inscripció. HTTP/MySQL/FTP i Redsys després de desplegament NV, NO GO d'acceptació global. Cap modificació de dades o flags.
