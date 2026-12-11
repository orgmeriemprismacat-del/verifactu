# #1986 — Contracte compartit transitori (11/12/2026)

Refs #2177, #2178, #2006, #2007, #2008, #1396. No tanca #1986 ni activa #1990. No desplegament.

## Inventari main i límits

- EnrollmentFundMovementRepository::availableAmountForInscription suma EXTERNAL_ALLOCATION, COMPENSATION_ALLOCATION i INTERNAL_TRANSFER entrants, resta transferències sortints, REFUND_EXIT, CREDIT_CREATE i NON_RETURN_EXIT; exclou reversions. És import present, no excés comercial. insertOrReuseInternalTransfer ja comprova disponibilitat, clau idempotent i procedència; no és suficient per autoritzar excés transitori ni acreditar titularitat.
- EnrollmentFundTransferService i EnrollmentFundTransferPayloadBuilder reutilitzables. El builder actual no propaga els dos àmbits de factura que el repositori admet: no extrapolar FIFO genèric a fraccions, factures diverses o pagador tercer sense validar atribució. No modificar consumidors definitius en aquest increment.
- La procedència CONSUMES del repositori i payment_transaction/payment_allocation permeten seguir el CHARGE original; no generar CHARGE nou per traspàs. Els fences existents de descompte sensible i UC090 no equivalen a les reserves #2178. No assumir que qualsevol COMPENSATION_ALLOCATION és diner confirmat: verificar l'arrel i no incorporar drets promocionals.
- RefundRegistrationWorkflow i RefundRegistrationFundWriter: reutilitzar a #1396, no duplicar registre REFUND, verificació o REFUND_EXIT. #2178 és propietari de l'estat i reserva pendents.
- OrdinaryEnrollmentPaymentProjection usa connexions separades, locks SIF.CURS, transacció WEB i recomputació; rebutja PAGAMENT > A_PAGAR i estats X/C. No utilitzar-lo sense adaptació per a baixes i excessos. LegacySummaryProjectionJournal és candidat per recuperar postcommit, revisar el contracte abans d'adaptar-lo.
- HistoricalInvoiceLegacyCoverageRepository, HistoricalInvoiceLegacyCoveragePreflight, InvoiceBeforePaymentCoverageRepository, EnrollmentInvoiceNetCapacity, InstallmentInvoiceCoveragePlanner: candidats a reutilitzar per cobertura, sense confondre l'import fiscal amb diners cobrats. Factura històrica sense prova monetària o cobertura ambigua => REVIEW, no reconstruir cobrament a partir de PAGAMENT.
- Les PR #2112, #2113, #2179 són propietàries de la interfície i fluxos particulars; aquesta branca no modifica INTRA, WEB ni els seus fitxers compartits.

## Contracte inicial (només càlcul pur)

TransitionalEnrollmentFundAvailability rep cèntims de fons SIF reconciliats, PAGAMENT de WEB, obligació econòmica que cal protegir, reserves pendents i verificació de procedència/titularitat. Cap dada és autoritzada si prové del navegador. La protecció inclou preu vigent del curs actiu o retenció/obligació acreditada en baixa. El desconeixement de qualsevol import no equival a zero; retornar REVIEW sense disponibilitat. El total SIF ha d'haver estat reconciliat amb la projecció WEB; excloure promocions. El resultat CALCULATED és només límit superior, no permís. No assignar, reservar, facturar ni pagar des d'aquesta classe.

Exemple: 120 EUR reals en curs de 90 EUR, 10 EUR compromesos en devolució => 20 EUR reutilitzables. Factura prèvia 120 EUR sense CHARGE => zero. Baixa amb 60 EUR, 10 EUR de retenció acreditada, 20 EUR reservats => 30 EUR reutilitzables. Si la reserva supera els fons alliberats o la projecció divergeix, REVIEW. No deduir l'obligació comercial del total de factures.

## Requisits abans de connectar mutacions (pendents)

1. Llegir la traça completa de CHARGE confirmats, assignacions, sortides, reversions i transferències, amb imports exactes i titular econòmic acreditat per origen/destí. Identificar totes les factures i fraccions; un únic IDPAG o DNI no garanteix titularitat. Si l'origen és compartit o ambigu, REVIEW.
2. #2178 ha de definir una lectura de reserves actives i lock comú amb transferència/refund/canvi. Fer relectura i validar límit dins la mateixa transacció que INTERNAL_TRANSFER; locks ordenats i clau idempotent estable. Replays han de retornar el resultat original abans de recalcular disponibilitat; rebutjar payload diferent. No crear reserva paral·lela. Validar fons per lot concret, no únicament agregat.
3. Per retorn, la reserva es consumeix amb REFUND confirmat i evidència externa, no abans; no restar dues vegades reserva i REFUND_EXIT. Revisió parcial o cancel·lació justificada. No generar R duplicada.
4. Postcommit SIF: persistir identificador/estat de projecció recuperable en el commit de l'operació. Reprendre per identificador original i recomputar els dos PAGAMENT (incloent X/C i excessos); no repetir CHARGE, INTERNAL_TRANSFER ni REFUND. Bloquejar altres operacions si la projecció és incerta. No afirmar atomicitat entre BD. Correu/Moodle després dels commits verificats.
5. Fiscalitat: preservar originals; determinar cobertura neta i causes fiscals independentment del disponible. No activar automatismes del motor definitiu; casos amb factura que ja no descriu l'operació o diners conservats requereixen decisió fiscal acreditada. No executar un cas que obligaria a una rectificació que no es pugui fer correctament.

## Format de factura CURS (revisió parcial del codi)

LegacyCourseInvoicePayloadBuilder::line: concepte amb prefix Curs quan el codi és alfabètic; detall de convocatòria (mes/any o data d'inici), marca Pagament fraccionat quan correspon, text d'exempció art. 20.Uno.9 Llei 37/1992; EXEMPT/E1 i IVA 0; línia atribuïda a INSCRIPCIO, relació FACTURA_RELACIONADA si existeix. ManualCourseInvoicePayloadBuilder reutilitza aquest builder; RedsysCourseInvoiceService afegeix marca de bestreta en el cas previst. FiscalInvoiceDocumentModelBuilder recupera línies persistides, i PrismaBrandedTfpdfInvoiceLayout és un renderitzador existent. Revisar visualment PDFs reals, totes les variants i emissor de factura prèvia abans de reutilitzar-los per canvi/traspàs. No canviar plantilla, originals, QR ni flags.

## Validació

Proves unitàries de càlcul preparades, no executades. Pendent validar MySQL8, PHP 8.5, compatibilitat amb PR paral·leles, concurrència, pagador tercer, múltiple fraccionament, error de postcommit i HTTP E2E. Aquest increment no exposa ruta ni autoritza operació. DRAFT / NO GO.
