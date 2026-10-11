# UC-014 · Liquidació de cobraments Redsys sobre factures existents i bestretes

## Actualització transversal 11/10/2026 — preval sobre descripcions anteriors

Aplicar la política de la [PR #622](https://github.com/orgmeriemprismacat-del/verifactu/pull/622) i la decisió d'arquitectura `DECISIO-FACTURACIO-FRACCIONADA-SIF-2026-10-11.md`:

- `ADVANCE` només quan una data de començament comprovable acredita cobrament anterior a la prestació; `INSTALLMENT_INVOICE` per una fracció posterior a l'inici, `INVOICE_COLLECTION` per cobertura fiscal prèvia i `FULL_PAYMENT_INVOICE` per cobrament íntegre sense cobertura anterior. Si la data del curs no és fiable, no inventar classificació d'avançament.
- El fet que una F1 cobreixi una fracció anterior **no bloqueja** l'emissió d'una altra F1 per un rebut nou i no facturat. No emetre la factura total restant pel simple inici/finalització del curs; separar morositat i resultat acadèmic.
- `CourseInstallmentDiscountAllocator` i `LegacyCourseInvoicePayloadBuilder` de la PR #622 distribueixen el descompte aprovat per cèntims entre els rebuts; no duplicar la base ni el descompte complet a cada factura.
- El camp `CAUSA_EXEMPCIO_NO_SUBJECTA=E1` no substitueix la menció visible de l'art. 20.Uno.9 LIVA a les factures de formació exempta.
- El worker actual no dona suport encara a un únic rebut que exigeixi **imputació mixta** (part a factures prèvies i part en factura nova), ni al cas general de factures amb múltiples inscripcions. Aquests escenaris necessiten el `ConfirmedReceiptInvoiceRoutingPolicy` de la PR #622 connectat amb persistència transaccional i assignacions per línia. No declarar E2E fins verificar-ho.
- Les branques #622 i #631 s'han de reconciliar abans de fusionar. La PR #631 roman **NO-GO** sense proves MySQL/Redsys/PRE i validació fiscal, incloent obligació de factura abans del cobrament per destinatari empresa/entitat.



Estat: **implementació de branca / pendent de proves MySQL i qualificació fiscal**. No equival a una autorització de desplegament.

## Circuit del worker

1. El callback de Redsys ja ha estat validat contra la intenció (DS_ORDER, import, moneda, terminal) i incorporat a la cua. `RedsysCourseSettlementHandler` verifica també IDPAG i import del snapshot contra la notificació validada.
2. L'operació es serialitza per inscripció/IDPAG amb `GET_LOCK`. Si ja existeix un `payment_transaction` per l'ordre, es reutilitza i es completa l'enllaç fiscal/traça sense crear un segon cobrament.
3. Es comprova el **saldo confirmat del SIF** i es rebutja l'import que supera el total de contracte. Si hi ha cobraments històrics a WEB que encara no s'han reconciliat al SIF, el flux queda aturat per conciliació (no es pot prendre com a autoritat només `PAGAMENT` de la inscripció).
4. Si existeix una única factura F1 ordinària `ISSUED` vinculada per `fact_rels` a aquella inscripció, i el pendent la pot cobrir, s'insereix un cobrament addicional mitjançant `PaymentService::registerPayment`. **No es reemet la factura**.
5. Si no existeix factura cobrable, cada cobrament anticipat genera factura F1 únicament per l'import rebut i marcada com a `ADVANCE` a `course_payment_fiscal_link` (també al detall de línia); el moviment econòmic es desa a `payment_transaction`.
6. `course_payment_fiscal_link` conserva el vincle immutable `DS_ORDER → ID_INSC / IDPAG → UUID_PAYMENT → UUID_FACTURA`, amb import, total contractual i classificació. `enrollment_fund_movement` vincula l'import a la inscripció i a la línia fiscal; la mateixa `DS_ORDER` reutilitza el moviment.
7. Si l'intent Redsys té una operació comercial `CURS_PAYMENT`, aquesta s'enllaça també amb la factura corresponent. El worker continua la projecció econòmica a la BD llegat i la notificació via outbox.

## Invariants de conciliació

- Un únic cobrament real per `DS_ORDER`, recolzat en les claus d'idempotència i `payment_external_receipt_claim`.
- Un cobrament de CURS no es pot atribuir a una altra inscripció: `fact_rels`, `payment_allocation`, `course_payment_fiscal_link`, `enrollment_fund_movement` han de coincidir.
- Cap fracció pot excedir el pendent real de la factura, comprovat amb locks `FOR UPDATE`.
- Cap pagament excedeix el total de contracte confirmat per SIF.
- Els reintents després de commits parcials tornen a trobar el cobrament i els enllaços, i no creen un nou cobrament o una nova factura.
- L'import s'expressa amb cèntims exactes quan es valida saldo, sense `float` als nous controls monetaris.

## Límits de la implementació (NO-GO fins validar)

- La regularització de **factura final amb compensació de bestretes** no és automàtica. Si existeixen bestretes i una factura final pendent, el worker **bloqueja** el cobrament fins a disposar del flux fiscal d'imputació que eviti tributar/facturar dos cops la base ja anticipada. Cal una UC específica de liquidació final, segons el model de rectificatives/substitució del SIF.
- Aquesta implementació no reparteix una ordre de CURS entre diverses factures ni admet línies de diferents inscripcions: aquests casos requereixen una decisió explícita d'assignació. PACK/GRUP/USOC/REGAL mantenen els seus handlers existents.
- Les factures històriques no es classifiquen retroactivament com a bestretes de forma heurística. Cal una reconciliació amb evidència.
- El règim d'IVA `EXEMPT / E1` prové de `LegacyCourseInvoicePayloadBuilder`: la qualificació d'exempció, base, data de meritació, data real de cobrament i contingut obligatori de la factura de bestreta s'han de validar amb secretaria/assessoria i normativa AEAT abans de producció.
- Queden pendents proves MySQL de concurrència (dues ordres d'una mateixa inscripció), callback duplicat, timeout després de commit, rollback, referències creuades, preproducció, firma Redsys real i observabilitat d'incidències.
- Revisar el benefici JASOM/UC-111 quan el cobrament sigui parcial: mai inferir el pagament complet d'una sola fracció.

## Ordre d'implantació

1. Migrar `2026_10_11_000002_course_redsys_fiscal_links.sql` només a `sif_dev` i `sif_test`; no aplicar directament a `factures` de producció.
2. Executar `sif/tests/run-tests.php` a BD `sif_test*` segura, més `sif/scripts/preflight-redsys-callback-queue.php` i proves d'integració sobre factures parcials.
3. Conciliar els rebuts històrics, tipologies de factures i exempció de formació. Verificar que la projecció a WEB no altera el llibre fiscal.
4. Fer proves reals controlades a PAY-DEV i PRE, completar l'offset fiscal de bestretes i qualificar abans de fusionar/desplegar.

**Cap migració ni execució de cobrament real s'ha fet en aquesta branca per aquest canvi.**

