# DEC-UC088-PAY-DEV-READER-2026-12-30-01 · Correcció WEB lector de la confirmació PACK/GRUP de DEV

**Data:** 30/12/2026. **Aprovació expressa de Meriem:** resoldre el bloqueig de confirmació del PACK, comprovar l'accés fins a Redsys sense efectuar el pagament, integrar amb main sense activar cap flag. No repetir cap inscripció ni esborrar els intents existents.

## Evidència real

- Inscripció QA PACK TIC: IDPAG `3000069`, matrícules `125476` (EINES 2027:01) i `125477` (TSA 2027:02); 70,00 € cadascuna, 140,00 € pendents.
- PAY DEV /confirmarFacturacioPack/: HTTP 503 abans de mostrar el formulari de facturació. PHP 22:03:47: `RECIPIENT_CHECKOUT_API_FAIL action=scope http=503 reason=OTHER_519b83550dda source=PACK idpag=3000069`; `Recipient checkout denied: RuntimeException`.
- El SHA-256 truncat a 12 hexadecimals de «Transitional database privilege boundary not verified» és exactament `519b83550dda` (comprovat). Aquest missatge prové de TransitionalWebGrantBoundary, invocat per ConnectionFactory::makeLegacy; la negativa precedeix el snapshot/staging de UC088. No hi ha prova que un import, receptor fiscal o Redsys sigui la causa.
- El log separat UC014 de CURS a CONNECT_WEB_DB aporta un senyal concordant però no és aquest pack ni es modifica aquest altre circuit en aquesta PR.

## Implementació i límits

L'endpoint HMAC UC088 manté autenticació, rol PAYMENT_CHANNEL, validació de la petició, separació de status i prova fresca/OTP. Només les accions scope/intent fan servir el lector existent ConnectionFactory::makePaymentAccessWebReader, que valida l'HTTPS PAY DEV, esquema WEB, credencials existents, coherència del fence, fiscalitat pausada i sessió no persistent en READ ONLY, sense ampliació de grants ni canvi de credencials. L'escriptor d'intents, staging, imports i conciliació segueix sent SIF. Altres entorns i fence OFF conserven la ruta general. Si PRISMA_UC130_ENABLED=1 es conserva estrictament makeLegacy, ja que la seva autoritat requereix locks de files/rang WEB; no es substitueix ni s'ignora aquesta prova.

El control general TransitionalWebGrantBoundary no es modifica. La taxonomia privada identifica WEB_GRANT_BOUNDARY i refusos del lector sense exposar secrets, dades personals o SQL. No hi ha canvi en les regles fiscals, ni en consentiment/CSRF/replay, ni en la creació de factures, cobrament o Redsys. No hi ha impacte funcional d'INTRANET.

## Verificació

- PHP WASM 8.5.13: 3 lints, 13 casos nous de selecció/context lector, 18 diagnòstics, 13 casos del lector comú, 28 contractes API i 1 suite de bootstrap (PASS). Els valors d'entorn són únicament dels processos locals aïllats. Cap HTTP, MySQL real ni pagament de prova.
- **Pendent desplegament** del sol fitxer runtime `sif/src/Http/RecipientScopedCheckoutEndpoint.php` a PAY-DEV. No es declara reparació efectiva ni accés a Redsys fins a confirmar la mateixa inscripció a l'entorn i aturar-se abans del pagament. Si UC130 exigeix lector amb locks i els grants no el qualifiquen, no es modifica la barrera; cal el tractament específic d'aquesta autoritat.
