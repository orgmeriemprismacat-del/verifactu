# UC-023 — Connexió del workspace a la ruta dedicada (16/10/2026)

**Implementació coordinada en #929 (connector/receptor) i #903 (consumidor propietari). No integrada a main ni activada.** Main fixat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; bases de treball #929 `59f04a2f311022ff56c41c621da6bbdb6754b347` i #903 `1b674027f3358bd9896fc9a142f2569ff3b03a37`.

## Regla i procedència

DEC-GOV-2026-10-11-01 i DEC-FRAC-2026-10-11-01/05. No hi ha regla fiscal nova. El registre d'una fracció sobre cobertura existent no reemet F1 i conserva identitat del rebut, assignació, lots i traça.

**SUPERADA PER aquest contracte** la qualificació de «pendent de determinar» del client específic i la manca de derivació dedicada dels talls previs. No se substitueixen les proves d'entorn, el tall d'activació, les variants compartides ni els pendents lifecycle de #702.

SifInternalInstallmentClient s'adapta selectivament de `codi-drive/intranet-actual/SifInternalInstallmentClient.php@2becdf0c77a95c0cdaba74c6b66d182398de8bdc`. En lloc de copiar el seu HTTP antic, usa SifInternalApiClient::registerPayment amb URL/path de la ruta dedicada. El client compartit no es modifica, inclòs el treball #852.

## Recorregut desenvolupat

1. El formulari/JS de #903 conserva is_installment, inscripció i command_id estable. L'AJAX propietari conserva ACL, POST/JSON, CSRF i relectura autoritativa SIF.
2. SifPaymentWorkspace::buildPaymentPayload continua preparant el mateix payload. Si és fracció, l'AJAX deriva a SifInternalInstallmentClient::registerWorkspace; la resta manté registerPayment. Mòdul absent o configuració incompatible: 503 abans d'enviar el cobrament.
3. El connector signa amb el transport canònic `POST /api/payments/installment.php`, envelope `contract_version=UC023-WORKSPACE-V1`, `action=register`, UUID i payment_payload. URL i path han de coincidir exactament amb el domini de l'entorn. Sense redireccions ni fallback cap a producció.
4. L'endpoint existent autentica HMAC/nonce i aplica el gateway/rols existents. El gateway rebutja envelope desconegut, input i payment_payload simultanis o selecció ambigua, i imposa created_by de l'actor autenticat.
5. ManualInstallmentPaymentPayloadBuilder::forWorkspacePayment valida l'estructura, CHARGE manual/transferència d'INTRANET, matrícula exacta, referència estable, banc de transferència, un únic INSTALLMENT_PAYMENT, factura/import coincidents i UUID de comanda. Rebutja instruccions de redistribució, provider_ref sintètic o DS_ORDER. No reconstrueix el payload amb una clau MANUAL|FRACCIO.
6. ManualInstallmentPaymentService::registerWorkspaceByUuid usa el mateix guard PACK/GRUP i PaymentService/PaymentRepository. Saldo, pertinença i idempotència continuen al servidor amb locks.
7. **Preservació del writer de fons:** el callback de la transacció crida el mateix InstallmentEnrollmentFundAllocationService de la ruta genèrica, abans de l'auditoria positiva. Blob del servei a main i #903: `5d20a1d5c7eed24b57baa7ea89da85b0a127c940`, sense canvis. Un error d'atribució propaga rollback; el reús conserva el lot original. La via legacy MANUAL|FRACCIO manté el seu comportament anterior.
8. L'ACK i la relectura continuen a SifPaymentCommandResult de #903: timeout/ACK invàlid implica resultat desconegut, no rollback provat ni segon POST automàtic. Un UUID confirmat sobreviu a una relectura fallida; un reús no es presenta com una nova mutació.

## Identitat i recuperació

Es conserven **exactament** clau `INTRANET|PAGAMENT|COMMAND:<UUID>`, mètode, data ja normalitzada pel workspace, camps i hash del payload. No s'afegeix provider_ref, no s'emet F1 ni es creen dos writers. Això permet que un rebut confirmat abans per la ruta genèrica sigui recuperat per la dedicada sense renumerar la comanda. Si canvia materialment la comanda, PaymentService conserva el 409.

La primera fixture de combinació tenia una data només amb dia; la classe real del workspace retorna `2026-06-12 00:00:00`. S'ha corregit la fixture per comprovar el payload real, sense canviar el normalitzador de producció.

## Configuració posterior, sense secrets

Cal configurar externament SIF_ENV, SIF_INTERNAL_INSTALLMENT_URL i, si es declara, SIF_INTERNAL_INSTALLMENT_SIGNED_PATH. Path únic: `/api/payments/installment.php`. Key-id/secret són els del canal intern, fora del repositori.

| Entorn | Domini permès |
| --- | --- |
| development/dev/local | pay-dev.prisma.cat |
| test/testing | pay-test.prisma.cat |
| pre/preproduction | pay-pre.prisma.cat |
| production | pay.prisma.cat |

Només HTTPS, port 443 o implícit, sense credencials a URL, query, fragment ni path alternatiu. Entorn desconegut o configuració absent falla amb 503. Aquesta taula no configura ni activa cap entorn.

## Proves executades i límits

PHP 8.3.6, mbstring nativa per les classes que la requereixen:

- `php sif/tests/run-uc023-unit-no-db.php`: **24 tests PASS**, incloent payload/hash, entrades incompatibles, metadades i envelopes ambigus.
- `php sif/tests/run-uc023-payload-no-db.php`: **52 comprovacions PASS**, regressió legacy preservada.
- `php intranet/tests/uc023-workspace-installment-test.php`: **18 PASS**, transport doble i pins/configuració/envelope.
- `php intranet/tests/uc023-canonical-signature-test.php`: **10 PASS**, execució del transport/signador canònic capturat amb stream wrapper local. Cap socket ni HTTP/TLS; aquest probe requereix PHP sense cURL.
- En combinació amb #903, `php intranet/tests/uc023-command-routing-test.php`: **15 PASS**. Usa el projector/constructor reals del workspace i valida el mateix payload al SIF; comprova el resultat ambigu, el rebut confirmat, el reús, el binding de consumidor i el 503 en CLI. Transport doble, sense ledger real.
- `php intranet/tests/uc002-command-result-test.php` de #903: **21 PASS**, regressió existent sense canvis.
- **12 lint PHP PASS** dels fitxers PHP tocats en aquesta continuació.

**Proves MySQL afegides / NO EXECUTADES:** InternalInstallmentPaymentGatewayTest inclou creació de fracció preparada i replay genèric→dedicat conservant hash/clau/UUID, una sola F1/CHARGE/assignació/lot i terminals d'auditoria. No s'han executat MySQL, DDL/migracions, concurrència, rollback de BD, HMAC/nonce amb BD, HTTP/TLS real, navegador, SMTP, PDF/QR/AEAT o PRE/PROD. Un transport doble o un wrapper de signatura no són E2E.

## Estat i allò que encara no queda implementat/verificat

El recorregut de **registre manual de fracció sobre factura existent** té receptor, connector i derivació del consumidor desenvolupats a les dues PR propietàries. Els guards 503/410 es conserven; cap flag nou ni activació. La peça #929 s'ha d'integrar amb el consumidor #903 abans de qualsevol cutover; no donar aquestes branques per incorporades a main.

Continuen separats: avisos manuals/modal i canals de notificació en els fronts propietaris de #903/#969; projecció acadèmica WEB posterior; noves cobertures fiscals i PACK/GRUP/USOC compartits; nou CHARGE després de canvi/baixa/compensació/devolució del lifecycle #702. No es retiren els 409 protectors ni es declaren aquests casos executables perquè la derivació manual estigui implementada.

**UC global encara parcial. Implementació de desenvolupament del circuit manual acotat: sí. Verificació completa/activació/desplegament: no.** No s'ha fet merge, FTP, migració, canvi de flags ni accés a dades reals.
