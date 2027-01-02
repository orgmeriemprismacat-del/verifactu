# DEC-INTRA-FAC036-IDPAG-ESTATS-CX-2027-01-02-01 — Factura manual vinculada CURS amb històric C/X

**02/01/2027 · ACORDADA expressament per Meriem:** «corregeix el circuit de factura manual perquè ignori les inscripcions C i X del mateix IDPAG i comprova que funcioni correctament. integra-ho amb el main, sense modificar dades ni activar cap flag.»

## Diagnòstic i abast

DEV: una matrícula individual activa (estat 0, total 60,00 €, pagat 0,00 €) comparteix IDPAG amb una matrícula C. La cerca SQL troba l'activa però la relectura completa de família la qualificava ambiguament. La mateixa unicitat física bloqueja a PAY la previsualització, el preu original i els guards de confirmació. Abast FAC-036, CURS ordinari; no inclou nous tractaments fiscals ni els terminals independents FAC-010/011.

**SUPERADA PARCIALMENT** la interpretació d'unitat física estricta de [DEC-INTRA-FAC036-CERCA-FILTRES-2026-12-30-01](DEC-INTRA-FAC036-CERCA-FILTRES-2026-12-30-01.md), només pel que fa a germanes C/X d'una compra individual. Extensió acotada del criteri de [DEC-UC058-CURS-ESTATS-CX-2027-01-02-01](DEC-UC058-CURS-ESTATS-CX-2027-01-02-01.md), sense modificar el recordatori.

- En cerca i selecció read-only, únicament C/X no competeixen amb l'àncora I activa 0/1/M; no es pot triar una C/X ni substituir l'ID exacte, i el resultat no qualifica una emissió/cobrament. Qualsevol altra germana (activa, D, NULL o estat desconegut) continua bloquejant. Es conserva el límit del cens i la relectura física completa.
- PAY aplica la mateixa pertinença a la lectura de preu original i liquidació, primera fracció UC023, cobertura UC004, fraccions posteriors, cobrament vinculat, invitació i recuperacions històriques/TPV. No s'oculta evidència econòmica: una germana C/X amb PAGAMENT diferent de zero/desconegut o FACTURA_RELACIONADA no buida continua en revisió; es mantenen totes les consultes SIF de rebuts, relacions, intents, claims, cobertura i no duplicació per IDPAG.
- Només els propietaris manuals CURS indiquen l'àncora ordinària al fence de roster; s'exigeix una única fila competidora exacta i relectura sota els locks existents. No es canvien els locks, els gates ni la qualificació. PACK/GRUP mantenen la verificació íntegra de família, empremta i propietat canònica; no s'aprova descompondre una família compartida eliminant línies històriques.
- Alternatives rebutjades: canviar estat/IDPAG o esborrar històric; ignorar tots els estats no actius; modificar només la UI; saltar una relació fiscal o autoritzar dues matrícules actives. Cap canvi de fiscalitat, flags, ACL, configuració, DDL, dades, cues o cron.

## Implementació i proves

Fitxers de runtime revisats (sif/ correspon a htdocs de PAY, intranet/ a htdocs INTRA):
- `intranet/app/ManualInvoiceEnrollmentReadModel.php`
- `sif/src/Repository/ManualInvoiceOriginalPricingReader.php`
- `sif/src/Repository/ManualLinkedSettlementReader.php`
- `sif/src/Service/ManualWorkspaceUc023Guard.php`
- `sif/src/Service/ManualLinkedCollectionCommand.php`
- `sif/src/Service/Uc023ManualCommercialSnapshotProducer.php`
- `sif/public/api/students/economics.php`
- `sif/src/Service/CourseCancellationIngressFence.php`
- `sif/src/Service/ManualWorkspaceUc023Command.php`
- `sif/src/Service/ManualWorkspaceUc004Command.php`
- `sif/src/Service/ManualWorkspaceLaterInstallmentCommand.php`
- `sif/src/Service/ManualHistoricalReceiptFamily.php`
- `sif/src/Service/ManualWorkspaceHistoricalFiscalCommand.php`
- `sif/src/Service/ManualWorkspaceHistoricalReceiptCommand.php`
- `sif/src/Service/ManualWorkspaceTpvRecovery.php`

**PROVAT localment (PHP 8.5 WASM, sense BD real):** cerca/selecció i tres filtres, preu original, snapshot comercial UC023, 54 assertions d'admissió UC023 i 100 de SQL SQLite + guard real de cobrament (C/X, estats actius, D, NULL, llegat econòmic i àncora retirada); lint dels 18 fitxers PHP i suite Node de cerca, preu, filtres i TPV PASS. El test de gates existent només usa variables del seu procés aïllat. Cap execució de MySQL, HTTP DEV, cobrament, TPV, AEAT, SMTP o emissió real. E2E i FTP pendents. No GO de desplegament acreditat.

**FTP:** pujar conjuntament els fitxers de runtime anteriors (només codi PHP); cap migració. Retest DEV: cercar la matrícula activa, seleccionar, validar el resum i el PDF de mostra sense emetre; després acceptació controlada dels propietaris autoritzats. La recuperació d'antecedents monetaris C/X no conciliats continua fora de l'acceptació automàtica.
