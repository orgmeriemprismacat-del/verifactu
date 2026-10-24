# UC-002/023/047/058 · Despatx intern de primera F1 manual, una sola emissió

**24/10/2026** · Codi consolidat selectivament per al cas d'un rebut manual de CURS amb una primera F1 encara sense cobertura. No substitueix ni duplica cap emissor fiscal ni cap registrador monetari.

## Traça del recorregut nou

1. `/api/payments/uc023-first-manual-settlement.php` és una API **HMAC privada amb HTTP 503 incondicional abans d'autoload**. El futur POST accepta exclusivament `action=ISSUE_FIRST_MANUAL_F1` i el `UUID_REVIEW` d'una revisió bancària SIF existent. Aquest UUID no és prova suficient de pagament i mai no autoritza un reintent si una emissió prèvia podria haver estat confirmada.
2. `Uc023FirstManualSettlementDispatcher` verifica l'entorn/rol fiscal signat i el DB real SIF, llegeix la revisió original de `manual_bank_human_review` per UUID, resol l'operació `CURS_PAYMENT` i l'absència de F1 reconciliada amb `Uc023CommercialScopeReadModel`.
3. Llegeix la proposta fiscal persistida a `uc023_fiscal_approval` i comprova `APPROVED`, mateixa operació/matrícula/IDPAG/import, hash i payload E1. **Aquesta lectura és només preflight**: `Uc023FrozenFiscalApprovalRepository::assertApprovedLocked` torna a comprovar-la sota la transacció fiscal definitiva, amb auditoria del mateix actor.
4. Reconstrueix els imports originals exclusivament des de `commercial_operation.PRICE_SNAPSHOT_JSON`: `contract_gross`, `contract_discount`, `contract_total`, `paid_before=0.00`, llista de descomptes aprovada i rebut exacte. Exigeix classificació `ADVANCE` o `POST_SERVICE` i `ON_RECEIPT` **de `TAX_SNAPSHOT_JSON` SIF**, a més d'E1. Si aquestes decisions fiscals/comercials no hi consten, falla tancat. No es dedueixen de camp navegador, data sense aprovació o títol del curs.
5. Prepara identitat de transferència BBVA/Caixa des de la revisió registrada, però només `ManualFirstFractionHumanReviewedEvidenceReader` la declara contrastada **dins del mateix InnoDB PDO, amb `FOR UPDATE`**, comprovant fets immutables i auditoria SIF. La revisió humana **no és una signatura del banc**.
6. Crida exactament `ManualFirstFractionApprovedSettlement::executeHumanReviewed` → `ManualFirstFractionAtomicHandoff` → `ManualFirstFractionCanonicalIssuer`. Aquest servei existent és l'únic propietari de **F1 + CHARGE + assignacions + cadena fiscal + cues AEAT/PDF**, en una sola transacció. Rechecks d'històric, idempotència, receptor i postcondicions també són del servei canònic. Un COMMIT ambigu mai no és permís de tornar a generar pagament o factura.
7. La resposta postcommit separa l'emissió fiscal del **projector UC-047** i l'outbox **UC-058**; retorna `web_projection_status=REQUIRES_POSTCOMMIT_PROCESSING` i `notification_status=NOT_QUEUED`. No emet SMTP ni prova d'afegir un segon CHARGE per recuperar una projecció.

## Límits del codi i pendents reals

Aquest despatx és **encara NO-GO**: no té la ruta oberta (503 hard), flags OFF, migracions UC-023 no aplicades, ni acceptació HTTP/MySQL8/fiscal. Tampoc garanteix tots els casos comercials: contractes amb `TAX_SNAPSHOT_JSON` sense `fiscal_timing/fiscal_classification`, preus sense descomptes congelats, més d'una F1, receptor diferent o dades històriques incompletes són **REVIEW_REQUIRED**, mai una F1 inventada. Per a aquests cal el procés d'aprovació de la font fiscal/comercial abans del cutover.

**Encara falta tancar la continuació postcommit efectiva del resultat**: fer servir únicament `uuid_factura/uuid_payment` originals a `UC-047` per recuperar projecció SIF→WEB i `UC-058` per crear/enviar un avís tipificat *després* de la persistència confirmada. Aquest increment no confon `SAVE_SEND` d'acord/notetes UC-002 amb un rebut pagat.

## Evidència i barreres

- `sif/tests/run-uc023-first-manual-settlement-dispatch-pure.php`: proves pures de font canònica i taxes/descomptes absents (versionades, no executades).
- `sif/tests/run-uc023-first-manual-settlement-release-fence-no-db.php`: inspecció estàtica de 503, HMAC, única ruta fiscal, flags, fonts i manifest PAY (versionada, no executada).
- Manifest PAY: les dues fonts noves es declaren de manera additiva, sense canviar WEB/runtime.

Conservar validació d'entorn ajornada [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). Sense MySQL real, `php -l`, suites completes, FTP, AEAT, SMTP, PDF, F1, CHARGE ni deploy acreditats en aquesta integració. Decisions aprovades: `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01`, DEC-FRAC, i receptor únic per pagament UC-088.
