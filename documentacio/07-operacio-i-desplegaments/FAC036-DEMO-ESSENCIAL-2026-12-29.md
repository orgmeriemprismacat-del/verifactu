# FAC-036 — demostració del 29/12/2026 (DEV, mode transitori)

## Abast i estat

Revisió de main del 28/12, base final 1a58963e16ca3d1799d9a81da1b9e4abf29ab791.
L'assistent ja conté l'etiqueta de tipus, modal d'inscripció, cerca, les rutes de cobrament, proposta, correu i PDF, terminals UC004/UC023/UC002 i especialistes, rectificatives i recuperació del resultat. S'han conservat els propietaris i els dissenys originals. La signatura de l'especialista USOC ja estava corregida a main.

| Bloqueig de codi | Correctiva |
|---|---|
| NONE de compra vinculada amagat i descartat abans d'enviar el pla | Botó Preparar factura pendent i ordre NONE exacta, després proposta real i aprovació del propietari UC004/PACK/GRUP. |
| Previews PAY depenien de connexions legacy amb fence d'escriptura | Sessions d'observació WEB/INTRA ja existents, autenticades i read-only per DEV. Cap concessió de permís, no substitueix ni anticipa la validació final; PRE/PROD intactes. |
| Dades d'import incorrectes podien arribar al servidor i produir 422 | Validació prèvia de totals, decimals, descomptes i comparació amb rebut. Els guards PHP i SIF segueixen vigents. |
| Confusió entre cobrament nou, consulta del rebut i factura existent | Prioritzar el registre de transferència també quan hi ha factura anterior; consulta i recuperació TPV continuen disponibles, cap recàrrec o reemissió implícits. |
| Errors insuficientment diagnosticats a la proposta manual | Referència PAY retornada i correlacionada a INTRA, etapa, estat, classe, errno i basename/línia sense dades privades. Els 503 reals no es maquillen. |

## Què penjar

Desplegar el paquet coherent del main a DEV (PAY i INTRANET). Si l'entorn ja és a la base anterior a aquesta correcció, el delta runtime propi és:

- INTRANET: `public/js/facturacio-crear-factura-manual.js`, `app/SifInternalApiClient.php`, `app/ManualInvoicePageDiagnostic.php`.
- PAY, arrel privada SIF: `public/api/factures/manual-workspace.php` (DocumentRoot PAY apunta a public).
- No penjar proves ni documentació al web públic. Conservar runtime-secrets i ACL. Recarregar asset eliminant cache de navegador. No substituir un únic fitxer si PAY/INTRA encara són revisions incompatibles (plantilles, contracte de previsualització, crons i autoload han de ser de la mateixa versió).

### Migracions existents, no noves

No hi ha DDL nou. Comprovar l'estat de les migracions **del manifest de release vigent**; aplicar només les que encara falten, en l'ordre i BD del manifest. No repetir DDL ja aplicat ni modificar registres per forçar un cas.

| BD | Fitxer relatiu a la carpeta database/migrations | Funció |
|---|---|---|
| sif_dev | 2026_10_04_000033_add_payment_external_receipt_claim.sql | referencia bancària única |
| sif_dev | 2026_10_11_000002_add_commercial_course_invoice_coverage.sql | cobertura CURS |
| sif_dev | 2026_10_11_000002_course_redsys_fiscal_links.sql | vincle fiscal Redsys |
| sif_dev | 2026_10_12_000008_manual_shared_receipt_payer_source.sql | font titular del rebut compartit |
| sif_dev | 2026_11_16_000201_manual_independent_invoice_bank_audit_dev.sql | auditoria transferència independent |
| sif_dev | 2026_11_20_000202_manual_independent_pending_invoice_dev.sql | factura independent pendent i cobrament posterior |
| sif_dev | 2026_12_24_999001_historical_fund_fiscal_link.sql | vincle original |
| sif_dev | 2026_12_24_999002_historical_fund_fiscal_slice.sql | esquema llegit pels consultors de cobertura |
| sif_dev | 2026_12_24_999003_historical_fiscal_lot_provenance.sql | procedència fiscal original |
| sif_dev | 2026_12_27_000095_manual_independent_tpv_recovery.sql | recuperació/retirada de comanda independent |
| sif_dev | 2026_12_27_000096_manual_independent_tpv_authorization.sql | evidència independent |
| sif_dev | 2026_12_28_000097_manual_external_tpv_receipt.sql | font acreditada TPV extern |
| sif_dev | 2026_12_28_000098_manual_external_tpv_invoice_receipt.sql | vinculació TPV extern a factura |
| intra_dev | 2026_11_15_000002_manual_invoice_menu_dev.sql | entrada i ACL de secció, si falta; no substituir permisos vigents |
| intra_dev | 2026_11_16_000003_manual_invoice_entity_writer_dev.sql | entitats fiscals |
| intra_dev | 2026_12_25_000301_manual_invoice_entity_contacts_dev.sql | responsables desats |

La llista especifica els fitxers vinculats a la manual; no és un bootstrap complet de sif_dev/web_dev/intra_dev. Per USOC cal també l'esquema vigent de finançament i projecció, per TPV els intents/notificacions, per PDF/SMTP les cues i documents, per rectificatives les relacions fiscals.

## Configuració i desplegament físics (no verificats)

- PAY DEV HTTPS, SIF_ENV=development, connexions a sif_dev, web_dev i intra_dev autoritzades, credencials/identitats d'entorn vàlides; HMAC INTRANET/PAY i rellotges coordinats; lectura i escriptura de l'ACL de secció existent `/facturacio/factures/crear-factura-manual/`, rol real de l'operador. No crear rols ni activar flags.
- Gate i propietari canònic de cada terminal: conservar configuració real. Si els flags d'escriptura necessaris estan desactivats o el fence no està qualificat, les propostes no concedeixen permís per confirmar. En aquest cas informar exactament del gate existent, no activar-lo ni evitar-lo.
- Dompdf, recursos de la plantilla fiscal, directori privat de documents, worker de documents i cua de correus `sif/scripts/cron/correus-factures-manuals.php` amb MailConfig coherent amb Workspace/Comvive. Verificar PDF READY i SMTP acceptat (no confondre en cua amb enviat).
- Referències i rebuts reals del banc, DS_ORDER i confirmació original signada o font privada acreditada (TPV extern); un CSV o referència introduïda no acredita per si sola un cobrament. OTP al destinatari autoritzat per la invitació web d'una inscripció; mai obtenir el codi per Secretaria.
- Per al 503 anterior de consulta, buscar `INTRA_MANUAL_LINKED_REPLY ... pay_ref=3b2c1a9b532df0c5` i el corresponent `SIF_MANUAL_LINKED_SETTLEMENT` a PAY-DEV. Per al nou terminal `INTRA_MANUAL_WORKSPACE_REPLY ... pay_ref=...` i `SIF_MANUAL_WORKSPACE_FAILURE/ERROR ref=...` a PAY-DEV. Si MySQL 1146, revisar l'esquema/migració real; si denegació, revisar identitat/gate/ACL; no inferir que el 503 era exclusivament el fence sense el log PAY original. Error 422: comprovar import, línies, dades fiscals i data reals.

## Guió de verificació real

Utilitzar dades DEV reals i acreditades; no crear un pagament fictici ni reutilitzar un rebut. Verificar abans/després la numeració, UUID de factura, UUID de cobrament, assignacions, estat i resultat. No permetre una segona emissió per un timeout: recuperar l'ordre existent.

1. Cerca parcial per nom o IDPAG; etiquetes de CURS/PACK/GRUP/USOC, modal de detall i imports. Dades no acreditades s'indiquen com a pendents, no com a zero.
2. CURS sense rebut (NONE): proposta pendent dins l'assistent; dades fiscals, PDF i correu de factura pendent amb opcions de pagament quan pertoquin; confirmar només si el terminal és disponible.
3. CURS amb transferència real total o primera fracció: verificar referència/data/importe, factura corresponent només a l'import sense factura, actualització econòmica. Segona fracció: nova factura només quan no hi ha factura prèvia que cobreixi el cobrament.
4. Si hi ha factura abans de pagar, assignar la transferència parcial/total a l'original, comprovar mateix número i saldo; format de correu posterior sense convidar a pagar allò ja cobrat.
5. TPV ja efectuat: localitzar DS_ORDER, comprovar autorització i si ja hi ha factura. Recuperació només per font autoritzada i mai repetir càrrec. Per fer un pagament nou CURS, invitació segura i OTP al correu autoritzat, verificació del banc i resultat real.
6. PACK i GRUP ordinaris amb un titular fiscal inequívoc: verificar compra i participants, proposta pendent o cobrament acreditat, factura/assignació i correu del propietari; no duplicar cadascuna de les inscripcions en un cobrament compartit.
7. USOC: verificar la quota de l'alumne i, quan pertoqui, expedient i obligació de l'entitat per separat; usar terminal especialista, mai cobrar la quota de l'altre pagador.
8. Independent sense inscripció, servei prestat: emetre pendent o amb transferència acreditada total. Per cobrament parcial d'una factura independent, emetre sense registrar moviment (si procedeix) i assignar l'import real sobre aquesta mateixa factura; no ometre un rebut ni tancar la gestió fins a registrar-lo. Per avançaments vinculants utilitzar el circuit fiscal que correspongui, no simular servei prestat.
9. Rectificativa ordinària a partir d'una F1 original, motiu i classificació correcta; conservar original, visualitzar PDF/correu rectificatiu i no registrar una devolució només per haver rectificat.
10. En cada factura: previsualització fiscal PAY, plantilla de correu acordada, destinatari/contacte real, còpia de gestió, botó d'enllaç segur del domini de l'entorn quan hi ha saldo, pantalla de resultat amb estat fiscal/PDF/correu. No substituir previsualització PAY fallida per un PDF fictici.

## Proves locals

29 programes Node de `intranet/tests/manual*.test.cjs` i `manual-invoice-editor-no-db.cjs` (29/29). 74 programes PHP de `intranet/tests/manual*.php` i `sif/tests/manual*.php` sense suites MySQL/integració (PHP WASM/SQLite, recuperant dependències dels fitxers del main; els logs no contenen warnings, errors fatals ni FAIL). Execució de proves amb fixtures locals, no operacions simulades al sistema de negoci. S'han corregit les expectatives del mode NONE, la càrrega autoload de dos tests UC004/UC023 i el fixture de lectura especialista per incloure la identitat comercial i la història de comandes. No s'ha executat CI natiu, HTTP navegador, MySQL real, Redsys, SMTP ni AEAT. No hi ha evidència d'acceptació física fins que Meriem completi la comprovació DEV.

## Casos ajornats (no bloquegen la demostració ordinària)

- Una única CHARGE conjunta amb diferents destinataris fiscals, famílies heterogènies i múltiples expedients.
- Cobertura parcial superposada, particions complexes o diferents arrels fiscals sobre un mateix lot.
- Reassignació/regularització d'import històric ja consumit en compensació, crèdit o devolució; atribucions incompatibles sense evidència.
- Validació massiva de rebuts mixtos històrics sense procedència o cobertura. No inventar acreditacions.

Conservar codi i guards ja existents; no relaxar-los per la demostració. Si un cas ordinari de DEV requereix una d'aquestes excepcions, documentar el cas concret i triar un altre exemple ordinari acreditat.
