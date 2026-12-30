# FAC-044 · Rectificació individual i recuperació de baixa (30/12/2026)

## Evidència DEV observada abans d'aquest canvi

- Safata FAC-044: 4 de 4 expedients, tots només consulta (452 €). No s'han creat els 15 expedients operatius; no convertir registres QA en operacions reals.
- A2026/2947: consulta exacta de dades i línies de factura relacionada accessible. PDF UC080 contextual rebutjat pel pin de sessió divergent; el control no es modifica. Revisar la còpia binària FTP del fitxer canònic i els pins corresponents, sense desactivar la verificació.
- Matrícula 125458: es recupera la baixa original en REVIEW, 180 € i F1 A2026/2956 visible; encara sense efecte acadèmic/fiscal, reserva ni retorn. La consulta de cobrament PAY disponible.
- Al terminal natiu de factura manual, A2026/2956 ISSUED/PAID i AEAT ACCEPTED, PDF fiscal verificat obert correctament. Cerca exacta per rectificació troba la F1, però «Rectificar imports» retorna HTTP 409. El proxy anterior amaga el motiu exacte. No s'ha emès ni confirmat cap rectificativa ni moviment.

## Implementació

- Manté el disseny de safata i modal aprovat, inclosos els controls operatius segons estat i permisos. Enllaç explícit a Facturació des d'una factura exacta consultada, en DEV i amb ACL pròpia; no substitueix ni relaxa UC080, ni és un fallback automàtic.
- Compatibilitat amb l'emissió automàtica ordinària incorporada concurrentment a main: es conserva aquest camí AUTO; l'enllaç manual no es presenta en AUTO ni amb intenció fiscal bloquejada. El reconeixement de l'enllaç fiscal no modifica la validació autoritzada de cobertura/atribució de PAY.
- A la baixa ordinària recuperada, enllaç a la rectificativa de l'única F1 original quan la prova PAY/fiscal ho permet; el terminal natiu preselecciona la cerca, sense substituir una operació pendent ni executar cap proposta o emissió. Reconeix una rectificativa vinculada inequívocament a l'original individual; no infereix titularitat ni crea una prova econòmica.
- El classificador existent incorporava rectificació per membres agrupats o especialistes, però faltava l'abast directe ordinari. Nou abast INVOICE_TOTAL limitat a F1 ordinària emesa, no migrada, exempció i IVA zero comprovats a la instantània immutable, una inscripció i descomptes compatibles, reducció per diferències, import exacte, sense rectificativa prèvia. Proposta, aprovació i emissió pels serveis natius amb validació i confirmació explícita. Tipus R1/R3/R4 i motiu seleccionats pel gestor segons el cas; no es determina un criteri fiscal nou. PENDENT VALIDACIÓ FISCAL de la decisió concreta abans d'emetre. Revalidació i bloqueig de duplicat a la transacció d'emissió.
- Diagnòstic tancat de rebuig rectificatiu (HTTP real i referència, log INTRA_MANUAL_RECTIFICATION_REJECTED), sense dades personals. El nou abast és una mancança funcional de codi confirmada, però encara no s'ha reproduït el motiu intern exacte del 409 de DEV.
- Respecta DEC-FAC044-ACCIO-INTRANET-2026-12-28-03, DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05 i DEC-FAC044-CONSULTA-CONTEXTUAL-2026-12-28-06. No introdueix autoritzacions externes, canvis de flags, cron, migració, simulació de moviments, ni dades artificials.

## Proves locals

12 suites Node/contractes estàtics PASS; 13 comprovacions PHP focals de l'abast ordinari PASS (PHP WASM CLI); 7 PHP lint i 3 JS syntax PASS. Sense MySQL ni execució HTTP de la nova versió: acceptació fiscal, rectificativa, baixa final, 15 expedients i devolucions reals NV. No es marca QA històric com a operatiu.

## Desplegament FTP a DEV

PAY (arrel del canal sif):
- `sif/src/Service/FiscalCorrectionClassifier.php`
- `sif/src/Service/RectificationCommandService.php`

INTRANET (arrel del canal intranet):
- `intranet/public/js/gestio-devolucions.js`
- `intranet/app/pages/gestio-devolucions.php`
- `intranet/public/js/baixa-curs.js`
- `intranet/public/js/facturacio-crear-factura-manual.js`
- `intranet/app/pages/alumnes-mostrar-alumne.php`
- `intranet/app/ajax/facturacio/facturaManual.php`
- `intranet/app/IntranetCancellationCommand.php`
- `intranet/app/ManualInvoicePageDiagnostic.php`

No cal executar SQL ni crons ni activar flags per aquest canvi. Transferència binària dels fitxers amb pins i verificació exacta de la còpia. Després recuperar la baixa 125458 (no duplicar-la), si el circuit indica AUTO, seguir la confirmació nativa; si indica REQUIRED, obrir «Preparar rectificativa», verificar l'original i motiu/tipus/import aplicables i confirmar únicament si correspon. Tornar al mateix esborrany de baixa i comprovar la decisió econòmica. Si falla el terminal, revisar el log INTRA_MANUAL_RECTIFICATION_REJECTED amb referència, sense secrets. Verificar expedients i reserves abans de crear-ne altres, un per acció real i sense duplicats.

Escenaris complexos ajornats: grafs monetaris històrics, compensacions indirectes multi-expedient, devolucions conjuntes amb diferents propietaris i regularitzacions de diners consumits.
