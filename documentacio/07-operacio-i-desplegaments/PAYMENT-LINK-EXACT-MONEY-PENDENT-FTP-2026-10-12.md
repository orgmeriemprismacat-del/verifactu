# PAY — precisió monetària exacta als enllaços de pagament

Data 12/10/2026. Correcció limitada de `sif/src/Service/PaymentLinkService.php`, sense alterar codi de Redsys ni comandes de cobrament.

## Problema corregit
El servei utilitzava `number_format((float) ...) ` i `round(((float)...) * 100)` per crear i resoldre enllaços. Una petició de 1.999 podia acabar normalitzada a 2.00, sense rebutjar la precisió extra. Els imports grans també podien patir aproximació binària.

## Comportament nou
- Només s'accepten **strings decimals exactes** o enters en unitats monetàries, amb 0–2 decimals i màxim 12 dígits enters. Es rebutgen `float`, exponent, signe, imports negatius, zero en un enllaç nou, separadors locals, valors amb 3 decimals i valors no canònics.
- La comparació amb `commercial_operation.NET_AMOUNT` i el retorn de `payment_link.EXPECTED_AMOUNT` utilitzen cèntims enters, sense arrodoniments implícits.
- Les dades econòmiques històriques que presentin precisió no canònica provoquen fallada segura fins a revisió; el servei **no transforma ni altera imports persistits**.
- No es modifiquen regles d'idempotència, expiració, revocació, selecció de moneda, ni Redsys.

## Proves preparades
- `sif/tests/Unit/PaymentLinkExactMoneyTest.php` i `sif/tests/run-payment-link-exact-money-no-db.php`: quantitats vàlides (0.01, 90.9, 90.99), zero no pagable, precisió extra, floats, valors negatius i límit alt.
- Proves d'integració històriques de `PaymentLinkServiceTest` es mantenen. **No s'han executat PHP/MySQL/FTP en aquesta tasca**, i s'ha de validar el contracte actualitzat amb clients que enviïn import com a string decimal.
- No activar en PROD sense proves sobre les dades reals i clients: la correcció és fail-closed.

Aquesta integració de codi queda independent de les cinc rutes V1 de la WEB, que continuen 404.
