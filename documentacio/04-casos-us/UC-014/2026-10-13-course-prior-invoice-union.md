# Unió #785 + #803 — cobrament CURS sobre F1 preemesa

DEC-PR-HYGIENE-2026-10-12-01; aplicació de les regles ja aprovades de cobertura/fraccionament, no nova decisió fiscal. Base `a1f3c4efb7f7101e1b85ab73f4b37ece963fe5d2`.

## Canvi consolidat

- #803 aporta **CourseReceiptCoveragePlanner**, invocat tant al preflight PAY com al worker. Es conserva el planificador fiscal compartit i l'exclusió de relacions alienes.
- #785 aporta **CourseBeforePaymentCollectionGuard**, destinatari fiscal original, UUID de F1 congelada al snapshot i al replay, i revalidació al callback que impedeix reemissió/substitució.
- La preparació ordinària crida el guard i el planner abans de staging/DS_ORDER i exigeix que el pla assigni tot el rebut a la factura congelada; USOC/Alumne PrisMa amb claim no reben aquest bypass.
- Al callback es torna a llegir claim/factura sota el caller transaccional i es comprova el pla amb la mateixa UUID congelada. No crea una segona F1 per recobrar una factura ja emesa.
- Cinc blobs exactes, dos serveis reconciliats i un runner nou; els nou registres originals de les dues PRs (set paths distints) es preserven al [manifest](2026-10-13-course-prior-invoice-union-manifest.json). Els dos serveis de main eren iguals als del merge-base de #803 abans del port.

## Evidència real local

PHP 8.3.6: **24 comprovacions sense BD PASS** (16 originals de #785 + 8 del planificador compartit), lint de 9 PHP sense error i 7 comprovacions estàtiques de connexió. Els tests no creen factures, cobraments ni connexions MySQL. [Transcript](../../05-proves-i-evidencies/2026-10-13-course-prior-invoice-union.log).

Cobert per fixtures: cobrament íntegre/fracció sobre mateixa F1, descomptes negatius explícits, destinatari diferent, origen compartit, rectificada/històrica, claims múltiples/canviats, sobrecobrament, subcèntims, pla de reemissió/substitució i ruta ordinària descoberta.

## Pendents preservats

- Executar createForPayCheckout→createUsingTrustedContext→callback→settlement real, concurrència UC004/PAY i saldo/locks MySQL; els tests de guard/planner no executen els serveis complets.
- CoursePaymentCommercialStager continua rebutjant un mateix COURSE_PAYMENT ja facturat: aquest guard no es relaxa. Revisar el staging/replay real i el codi d'operació per cada fracció abans de GO.
- La guarda de #785 és conservadora davant REFUND/moviments revertits i famílies transformades; aquesta unió no implementa ni habilita nous cobraments després de baixa/canvi/rectificació. No interpretar el parser net de #803 com a autorització per saltar aquests bloquejos.
- Es conserven els checks grossos de claim/línies/saldo de #803; hi ha validació d'elegibilitat repetida amb el guard específic. El **rutatge fiscal** és compartit; una futura simplificació dels checks requereix proves d'equivalència, no retirar-los ara silenciosament.
- MySQL/HTTP/Redsys, dues connexions, E2E WEB/PAY, PDF/QR/AEAT i FTP/hosting **NO EXECUTATS**. Sense flags/DDL/secrets/deploy.

## Estat

CODIFICAT en candidata i PROVAT LOCALMENT només l'abast anterior. DRAFT / NO-GO d'entorn; no fusionada a main. Les fonts #785/#803 són retirables com a candidates duplicades després de verificar blobs/head consolidats; branches originals i tots els pendents anteriors es conserven. No es declara GO de codi de tot el circuit només per superar les fixtures.
