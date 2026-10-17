# UC-053 / UC-082 — comprovació econòmica PACK/GRUP per ID ASC (18/10/2026)

**IMPLEMENTAT EN BRANCA #918 · PROVAT LOCALMENT · PARCIAL / NO-GO GLOBAL.** Aquesta continuació afegeix una previsualització CLI de només lectura per a una única obligació comercial PACK o GRUP. No constitueix la consolidació total d'UC-082, no canvia els lots propietat de #992 i no crea cap escriptura fiscal, pagament, rectificativa, PDF, notificació, migració ni configuració d'entorn.

## Regla i procedència

Ratificada expressament per la responsable: cada matrícula WEB ja té A_PAGAR individual, determinat per descomptes_grup i la quantitat registrada (GRUP) o per la distribució comercial del PACK. La suma per IDPAG és el total de la compra. Cada cobrament confirmat s'atribueix a inscripcions.ID ASC numèric fins a esgotar el saldo pendent de cada inscripció i després segueix amb la següent. Fraccions acumulatives i cèntims exactes, sense divisió proporcional fictícia.

DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01 es troba documentada a la PR #1027, **encara no integrada a main**; aquest canvi respecta AGENTS.md, DEC-GOV, DEC-FRAC i el registre de decisions sense alterar criteris fiscals.

Fonts originals contrastades, inalterades: original/web/DescompteGrup.php (blob dcda092f484ddf962d0ad4869514b32aa093846e), original/web/PagamentGrupAutomatic.php (172d1d17260c03b54bf2672a00388373ad4d46d0), original/web/realitzaPagamentGrupAutomatic.php (4e78c6f7f1b495d5b6e27c968e5057363fbe8a74), original/web/realitzaPagamentPackAutomatic.php (2663169e20954190f312b441aa7fcd6c60ad1d5f). GRUP antic no imposava ORDER BY; PACK antic ordenava per A_PAGAR DESC. No restaurar les escriptures fiscals antigues ni el càlcul parcial que podia ometre pagaments previs.

**SUPERADA PER** aquesta lectura la inferència que faltava implementar un repartidor PACK/GRUP. A main existeixen GroupPaymentAllocationPlanner (f68b507afe64b0cf991944999ed808514d5600b1), SharedReceiptLegacyLedgerPolicy (779eed96bd87e5df9c6475197eecce4a095f9652) i els guards de prioritat per ID. Encara falta la reconciliació global versionada d'UC-082.

## Entrada, recorregut i persistència

1. La CLI privada existent sif/scripts/reconcile-legacy-divergences.php incorpora l'acció preview_shared_economic, sense --apply. Exigeix source_type GRUP/PACK, idpag, uuid_operation, required_uuid_payment, request_id i correlation_id; reutilitza els rols de lectura de config uc053, exclusivament DEV/PRE. No incorpora endpoint HTTP ni activa flags.
2. PdoLegacySharedEnrollmentEconomicSource verifica dues sessions PDO independents, parella física sif_dev/web_dev o sif_pre/web_pre, taules InnoDB i transaccions pròpies REPEATABLE READ + READ ONLY. No declara instant atòmic entre servidors. La consulta és acotada (fins a 500 inscripcions i límits explícits d'assignacions/lots).
3. Llegeix totes les inscripcions d'IDPAG, sense ocultar altres tipus o estats acadèmics. Contrasta commercial_operation/line i la seva procedència fiscal, factures i rectificatives, cobraments confirmats, payment_allocation, enrollment_fund_movement, shared_receipt_fund_ownership i enllaços entre línies. Una factura aliena, moviment lifecycle, operació incoherent o rebut omès provoca revisió, no un fals MATCH.
4. LegacySharedEnrollmentEconomicVerifier compara A_PAGAR amb imports nets comercials SIF, crida SharedReceiptLegacyLedgerPolicy sobre la família completa de cobraments i lots verificats, i usa GroupPaymentAllocationPlanner per reconstruir la quantitat atribuïble segons ID ASC. Contrasta finalment PAGAMENT de WEB per cada inscrit. No s'executa cap servei de projecció mutador.
5. El resultat és EVIDENCE_CONSISTENT únicament per l'evidència d'aquest abast i instant, o REVIEW_REQUIRED amb codi tipificat. S'exposa només ID, imports, codi i horaris de captura, no dades personals. SEMPRE diagnostic_only=true, financially_verified_globally=false, uc082_complete=false i cap instrucció de factura/cobrament.

**Lectures SIF:** commercial_operation, commercial_operation_line, operation_line_invoice_link, factura, factura_linia, factura_rectificacio, payment_transaction, payment_allocation, enrollment_fund_movement, shared_receipt_fund_ownership. **Lectura WEB:** inscripcions. No s'escriu a reconciliation_run/item, sif_audit_event, WEB, SIF, outbox o estat UC-053. No s'envien comunicacions.

### Errors, recuperació i límits

Parella física equivocada, taula no InnoDB, font SQL invàlida o transacció no owned: fallada tancada, amb rollback de les dues fonts quan estiguin obertes. Abast econòmic incomplet, pagament sense atribució, moviment no CHARGE, rectificativa, canvi de curs, devolució, factura forana o desquadraments: REVIEW_REQUIRED, sense reparar ni alterar l'històric. No es repeteix automàticament una escriptura, perquè aquest camí només llegeix.

Casos amb múltiples obligacions comercials o lifecycle complex: no declarar reconciliació total. No alterar els snapshots i hashes congelats d'UC-082 V1/V2. La #992 continua essent la propietària del lot persistent i dels seus items; la #918 és la propietària de la investigació i comparació individual. La integració i versionat de l'evidència econòmica als lots segueix pendent, igual que els fluxos #903 i #946.

## Estat exacte i proves

**Base inicial #918:** main 6f72def5b5b638e0582733a174190da7717bd9c6. **Main reconsultat:** 055e37d75ff5981290f998a5560f0a9eaeb0a670, que NO incorpora aquesta branca. Fitxers nous: LegacySharedEnrollmentEconomicVerifier.php, PdoLegacySharedEnrollmentEconomicSource.php, run-uc053-shared-economic-no-db.php i run-uc053-shared-source-no-db.php. Adaptació del CLI preexistent. Fonts dels altres fronts intactes.

PHP 8.4.24 local: 18/18 casos PASS del verificador pur contra les classes reals de ledger/ordre de main; 7/7 PASS del lector amb dobles PDO; sintaxi PHP 5/5 PASS. Els blobs Git publicats coincideixen exactament amb els fitxers locals executats. Evidència: documentacio/05-proves-i-evidencies/UC-053/2026-10-18-shared-economic-readonly.txt.

**NO EXECUTAT:** MySQL real, sessions READ ONLY sobre hosts, permisos efectius de la CLI, dades reals, multi-host temporal, concurrència InnoDB, CI global, E2E, navegador/HTTP, SMTP, Redsys/AEAT/PDF, DEV/PRE/PROD ni cap desplegament.

**PENDENT DE CODI:** connectar aquest contracte de lectura i evidència al lot UC-082 versionat, als items/resolucions UC-053 i als avisos UC-081 sense sobreescriure resultats antics. No retirar el sentinel ECONOMIC_SCOPE_NOT_VERIFIED fins a acreditar l'abast complet. La verificació de lifecycle/rectificatives i casos complexes exigeix altres proves i contractes. La funcionalitat acotada està en branca i no equival a GO global ni a publicació.
