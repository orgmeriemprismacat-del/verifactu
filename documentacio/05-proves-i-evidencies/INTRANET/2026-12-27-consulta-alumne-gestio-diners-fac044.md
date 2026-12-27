# Consulta alumne — Gestió de diners, FAC044 (27/12/2026)

Base inicial `b8eae006` (#2454), reconciliada amb `c94159f6` (#2455 i #2457) ; `b0b35008` (#2458) i `224c1507` (#2459). Abast AL-008, AL-025 i FAC-044. Referència: HTML lliurat **Consulta-alumne-DEV-v3 (1).html**, original `original/intranet/ajax/alumnes/mostraModalConsultaInformacio.php` i `mostrarModalInfoPag.php`, documentació de captures de 25/12. No s'han lliurat captures noves en aquesta conversa ni s'ha accedit a una sessió DEV.

## Diferències corregides

- Les sis mètriques es mantenen com a imports de la matrícula acreditats pel propietari: verd per al límit consultat i ambre per l'import compromès, botons secundaris #f0f8ff/#486aa9, CSS limitat a .v3-money, mateixa estructura del modal i mateixa navegació al shell. Les inscripcions d'un alumne no acrediten titularitat comuna. No es copien els imports, la simulació ni les accions fictícies de la maqueta.
- El resum especifica que els indicadors de conservació i disponibilitat no es sumen i que no hi ha saldo acumulat. Si no hi ha acreditació, no es presenta un zero. REGAL verificat deshabilita també multiorigen i facturació monetària USOC a la fitxa del beneficiari, sense alterar el dret acadèmic.
- Relectura contextual de l'històric real després de resposta de l'owner (traspàs individual/conjunt, registre SIF amb projecció pendent, nova factura USOC, incorporació d'expedient o dret REGAL confirmat). Els resultats previs a l'operació no repinten l'històric; si hi ha lectura en curs, una sola relectura pendent. La vista mai substitueix ACK WEB amb el registre SIF. Selecció i UUID del traspàs lliure immobilitzats a la mateixa instància de formulari després d'intentar confirmar/recuperar o acreditar una operació existent; revisió/recuperació originals disponibles. No és una garantia de bloqueig entre pestanyes: el propietari valida l'operació.
- A `sif/public/api/payments/pending-refunds.php`, la guarda final exclou `walletMulti` i `usocInvoice` tal com ja feia la d'inici. Abans es podia retornar 503 perquè el controlador reclamava una transacció que havia finalitzat el propietari. Les guardes no es debiliten per a altres accions: la prova REGAL verifica la simetria exacta de les dues llistes i exclusions explícites. No es modifiquen els escriptors ni els checks de rollback.
- Revisió del cache-busting del JS/CSS compartit sense revertir la revisió de les pestanyes de Consulta informació.

## Propietaris i cobertura inspeccionada (codi, no validació física)

| Circuit | Propietari / abast | Estat |
|---|---|---|
| Lectura import, titularitat i reserves | WEB exacta + SIF `StudentWalletSummary`, `StudentWalletFamilyEvidence`, `PendingRefundCases` | Límits per lot, null quan no acreditat; no saldo d'alumne. |
| Individual, parcial i multifactura | `StudentWalletDirectTransfer`, `PendingRefundScopedTransfer` i `TransitionalEnrollmentMultiInvoiceScopePlan`; reserva de baixa via propietari FAC044 | Proposta no executable, aprovació independent i romanent explícit; MySQL/HTTP no verificats. |
| Reassignacions fiscals | `StudentWalletFiscalHandoff`, `StudentWalletFiscalProducer` i propietaris UC074/UC004 | Preparació i relectura abans del moviment; no escriptors duplicats. Validació fiscal pendent. |
| REGAL | `GiftRightTransfer`, `GiftRightCourseChange`, `IntranetGiftCourseChangeMoodle` | Dret acadèmic, no caixa del beneficiari; ACK i recuperació originals. Moodle real NV. |
| USOC | `Fac044UsocEntityInvoice` → `ManualWorkspaceSpecialistCommand` (UC086) | F1 entitat amb quota acreditada i sense cobrament inventat. No és el propietari monetari de l'entitat. |
| Multiorigen | `StudentWalletMultiOriginTransfer`, `PendingRefundRuntimeOwner` | 2–10 orígens, famílies/arrels i factures disjuntes, signatura conjunta, commit SIF i ACK WEB. No generalitzar arrels compartides. |
| Històrics | `IntranetEnrollmentEconomicHistory`, `HistoricalReceiptExactPartition`, `HistoricalCompensationFiscalAttribution` | Moviments documentats, atribució individual quan acreditada; REVIEW per absència d'evidència. Mai recrear ingressos ni crèdits. |

## Proves i evidència

Node v24: 24/28 fitxers `consulta-alumne-*.test.cjs` amb sortida 0 (inclou V12 paritat estàtica; fixture navegador omesa); 4 falles ja reproduïdes amb el JS de main actual (family-transport, identity-payer-scope-contract, identity-positive-contract, identity-race), fora d'aquest abast. REGAL, traspassos lliures, reserves de baixa, multifactura contractes, wallet, historials/races i V12 HTML PASS; nova regressió de relectura quan la consulta anterior és en vol. `consulta-alumne-v3.cjs` PASS i la suite pròpia de Consulta informació #2455 3/3 PASS. L'assert de versió de seguretat s'ha actualitzat amb la nova revisió; 94 PASS. `node --check` i `git diff --check` PASS.
No PHP CLI operatiu ni binari Chromium funcional; les proves PHP/MySQL/HTTP/QA visual, fiscal, correus i operacions reals no s'han executat. Sense desplegament i sense flags/migracions/gates/ACL/secrets modificats per aquesta PR.

## Pendent i criteri de no tancament

Com estableix DEC-INTRA-FAC044-MULTIORIGEN-USOC-2026-12-27-01, resta pendent el propietari monetari de reassignació lliure de la quota d'entitat USOC (compte propi), F1 d'alumne USOC sense rebut natiu preexistent i automatització quota d'entitat a partir de rectificativa, orígens dins d'una mateixa família/arrel i preparació fiscal V3 coordinada multiorigen. En històrics sense prova individual inequívoca, mantenir REVIEW. No es presenten aquests casos com a implementats. Falta validar en DEV amb dades de prova reals, permisos, PHP/MySQL, PAY/WEB, Moodle quan REGAL, recuperació i replay (inclòs no 503 després de commit), conciliació i paritat visual. No GO operatiu.
