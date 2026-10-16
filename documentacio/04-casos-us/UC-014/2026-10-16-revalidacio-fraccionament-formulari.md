# UC-014 · Reauditoria de formulari fraccionat i saldo pendent (16/10/2026)

**Base llegida:** `main@ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`. **Abast:** pagament ordinari CURS, entrada fraccionada de targeta i contracte de presentació compartit. **Estat:** correcció de codi EN BRANCA, no integrada fins a fusió de la PR corresponent. Sense execució de proves o desplegament per ajornament exprés de la responsable.

## Troballa demostrada per lectura del codi

`web/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php` selecciona `$vistaImportAPagar = '[INPUT_FRACC]'` quan `$potsFracc && $fracc`, però el bloc `$missatge` concatena **`$textImportAPagar`** en lloc del fragment seleccionat. No emet el camp editable `name='importPagare'`. El JS `web/js1619773569/mostrarPagamentAutomatic.min.js::validarImport` requereix precisament aquest camp; el checkout servidor també valida `importPagare`. **El pagament fraccionat ofert pot quedar inutilitzable tot i que els serveis SIF sí implementen l'assignació de fraccions.** Aquest és un defecte de codi, no manca d'evidència E2E.

Hi havia també un desajust de saldo: `web/PagamentCursAutomatic.php::__mostrarPagamentTargeta` omplia l'input ocult `#import` amb `A_PAGAR` total quan `FRACCIONAT=1`, però el JS compara l'import introduït contra aquest valor com si fos el pendent. Amb pagament previ, es podia mostrar una acceptació errònia al navegador, encara que el guard de BD posterior la rebutgés. `$valueInputPayFalta` només s'inicialitzava en la via no fraccionada; també hi havia `$formNom .=` i `$formDni .=` previs sense inicialització i un possible retorn `$mostrar` no inicialitzat quan el descompte no era vàlid.

## Correcció selectiva

1. La plantilla HTML concatena `$vistaImportAPagar` en lloc de `$textImportAPagar`. Així mostra el camp editable a FRACCIONAT, manté el paràgraf de saldo + import ocult quan NO FRACCIONAT, i conserva el comportament REGAL `$potsFracc=0`.
2. En CURS, `$pendingCents = A_PAGAR - PAGAMENT` es calcula en cèntims textuals exactes en ambdues vies. Si no és positiu, no es genera el formulari. `$valueInputPayFalta` sempre es defineix; per al fraccionament, l'input ocult `#import` utilitzat pel JS limita l'elecció **al pendent actual** en lloc del preu contractual.
3. `$mostrar` s'inicialitza a cadena buida, `$formNom` i `$formDni` s'assignen en lloc de concatenar-se sense valor inicial.
4. `web/tests/uc014_billing_checkout_wiring_test.cjs` incorpora comprovacions estructurals del fragment realment renderitzat i del límit en cèntims. La validació de dades i imports **al servidor** (JasomNovicePaymentGate, token UC-014, SIF) queda intacta: el navegador mai autoritza per si sol el cobrament.

## Comparació d'origen i efecte transversal

- **`original/web/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php`:** blob `a1be43de8076c1830a4512b5acbb04b68a07ab78`, **ja usa `$vistaImportAPagar`** en render. Font històrica IMMUTABLE, no copiada en bloc.
- **`codi-drive/web-actual/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php`:** blob `a14c1436a93760514278630d4844f80d2995546a`, com la base de `main`, **ignora** el fragment seleccionat. Referència històrica IMMUTABLE.
- **`web/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php`:** ADAPTAT en branca, previ blob `a14c1436a93760514278630d4844f80d2995546a`. L'única substitució afecta l'elecció de fragment; la plantilla és compartida amb GRUP/PACK i REGAL: també mostra el camp fraccionat preparat quan aquests canals el sol·liciten, sense activar cap cutover o canviar autoritat econòmica.
- **`web/PagamentCursAutomatic.php`:** ADAPTAT en branca, previ blob `f62fd6f7194826fbe4ebd4383ddf333b89f0c340`.
- **`web/js1619773569/mostrarPagamentAutomatic.min.js`:** JA INTEGRAT, no modificat. El control visual segueix sent complementari i no substitueix la validació de diners a BD.
- **`sif/config/pay-domain-deployment.json`:** JA INCLOU el fitxer compartit sota `webRuntimeFiles`, i les plantilles `inputText.php` i `inputFraccionat.php`, sense requerir un manifest nou.
- **`sif/src/Service/RedsysCoursePaymentIntentService.php`/InvoiceService/worker:** JA INTEGRATS i no modificats en aquesta PR.

## Estat i pendents

**Revisió estàtica:** defecte i correcció identificats al render de `$missatge`, JS que exigeix `importPagare`, dades ocultes i límit de servidor. **NO EXECUTADES per instrucció expressa:** PHP/Node, tests de DB, Redsys sandbox, SMTP, AEAT, verificació visual real. No representar cap prova com a PASS. **NO desplegat:** cap FTP, migració, flag ni operació econòmica.

**Dictamen reauditoria del desenvolupament:** UC-014 ordinària té els components fiscals i econòmics integrats, però **el formulari de fraccionament tenia una incidència executable pendent en `main`**. El desenvolupament no es pot marcar acabat fins integrar aquesta correcció, revisar el canvi compartit i revalidar-ne els fitxers. Les proves d'entorn continuen ajornades i no són el motiu de l'estat pendent.
