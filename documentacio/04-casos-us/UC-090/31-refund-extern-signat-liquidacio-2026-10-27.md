# UC-090 · Devolució externa confirmada: Ed25519 → UC028 → certificat (27/10/2026)

**Estat: implementació additiva en PR #1295, encara DRAFT / DESENVOLUPAMENT GLOBAL PENDENT.** No existeix cap ordre de devolució al banc ni cap import, DDL, flags o desplegament executats.

## Decisions respectades

Regla expressa de `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`: el pagador legítim tria `REFUND` o `CREDIT_BALANCE`; la concessió/rectificativa **no** crea diners. Un `REFUND` requereix que la sortida bancària real estigui confirmada independentment. No inferir pagador bancari del destinatari fiscal. Per a la factura emesa, conservar la classificació humana UC-074 i l'emissor canònic UC-005; **PENDENT VALIDACIÓ FISCAL** en els casos especials.

Aquest lot no canvia aquests criteris comercials o fiscals. Implementa el recorregut conservador en **una F1 de curs complet, línia única, un únic pagador directe ja verificat i rectificativa de diferències**. Pot haver-hi més d'un CHARGE, però NO diverses fonts propietàries ni repartiment fictici entre matrícules.

## Autoritat bancària i custòdia externa

1. El pagador/representant ha escollit `REFUND` al canal autenticat existent; el consentiment privat, mandat i lligam de matrícula romanen immodificables.
2. Un **col·lector independent de la plataforma PAY** consulta el banc o proveïdor i només **després de confirmar que els diners realment han sortit** custodia el comprovant, la prova de titularitat de destí i firma amb clau privada externa Ed25519 un JSON amb les claus **en ordre canònic** definit a `LateDiscountExternalRefundAttestation`. Domini criptogràfic `UC090\0EXTERNAL_REFUND\0`. El JSON conté `case_id`, `settlement_request_id`, pagador, fingerprint d'origen i tria, F1 i matrícula, import exacte, data de moviment, `external_source`, referència bancària, hash de comprovant/certificat de destinatari, revisor i data.
3. `sif/scripts/import-uc090-confirmed-refund.php` és un **CLI privat DEV-only**. Llegeix exclusivament un fitxer JSON signat del directori privat allowlisted, mai dades postades per Secretaria. `LateDiscountRefundAttestationImporter` verifica la firma contra la **clau pública** aprovada, coincideix amb el cas immutable, l'estat `CHOICE_RECORDED_PENDING_SETTLEMENT`, l'opció REFUND, el consentiment original i el banc després de la tria. Insereix un registre immutable `uc090_refund_attested_confirmation`, de referència externa globalment única. Repetició idèntica reutilitza; divergència falla tancat. L'importador **no emet** cap `payment_transaction`.
4. `sif/public/api/late-discount/settle-refund.php` exigeix API interna HMAC signada, rol `SIF_UC090_REFUND_SETTLEMENT_ROLES`, grant viu `UC090_SETTLE_REFUND` i flag DEV independent, sense compartir credencial del portal. `LateDiscountAttestedRefundSettlementService` bloqueja la matrícula, rellegeix el context, la tria i la prova privada del consentiment, exigeix la firma externa vigent, la rectificativa UC005 i el dret monetari disponible amb `CreditCreationSourceResolver` canònic (codi de main incorporat byte-a-byte en aquesta branca).
5. Amb previsualització i petjada explícita, `ManualRefundService::registerByUuid` reutilitza el writer canònic UC028/006 de `payment_transaction`, `payment_allocation`, `REFUND_EXIT` i la procedència dels `EXTERNAL_ALLOCATION` de la mateixa factura. Després valida la totalitat dels lots, l'import i el mateix pagador; `LateDiscountCanonicalOutcomeJournal` grava el certificat terminal i `LateDiscountNotificationOutbox` en la mateixa transacció SIF. L'ACK incert **no** és èxit: recuperar amb el mateix UUID de `settlement_request_id`, mai transferir de nou.
6. `intranet/uc090-liquidacio-devolucio.php` + AJAX + JS + `SifInternalLateDiscountRefundClient.php`: sessió Secretaria, CSRF, rol REFUND independent i pantalla de previsualització; cap import, compte, bank reference, pagador o `verified=true` del formulari. El REQUEST_ID es recupera del justificant signat, no se'n genera un de nou al client. `status` no fa cap operació econòmica.

## Activació i dependències

Flags OFF per defecte, tots DEV: `SIF_UC090_REFUND_IMPORT_DEV_ENABLED=0`, `SIF_UC090_REFUND_SETTLEMENT_DEV_ENABLED=0`; config/clau pública externa i whitelist explícites a `sif/config/uc090-fiscal.env.example`. **La clau privada Ed25519 del col·lector mai s'instal·la al PAY, WEB ni Intranet**. La migració `2026_10_27_000103_uc090_independent_refund.sql` requereix revisió MySQL8 i un **usuari diferent amb SELECT/INSERT però sense UPDATE/DELETE**; PAY runtime només SELECT. La migració preparada `000095` incorpora el nou action code `UC090_SETTLE_REFUND`, i la migració additiva `000104` actualitza el CHECK també quan `000095` ja s’hagués aplicat amb l’enumeració anterior. Cap grant es crea automàticament.

**No activat ni executat:** cap firma amb clau productiva, import bancari, pagament, factura, saldo, correu SMTP, migració o CLI. La font external no està connectada a cap API bancària automàtica; es requereix un col·lector independent verificat. Sense col·lector i configuració privada correctes, el recorregut resta **fail-closed**.

## Normalització horària i prova de procedència del moviment

El justificant Ed25519 conserva `movement_date` en **UTC**. `PaymentPayloadValidator` / UC028 conserva `DATA_MOVIMENT` en la zona de negoci de SIF (`SIF_BUSINESS_TIMEZONE`, habitualment `Europe/Madrid`). La classe nova `LateDiscountBankSettlementClock` transforma l'instant signat a l'hora local abans d'enregistrar-lo i rebutja timestamps malformats, dates impossibles o zones desconegudes; en relectura compara **el segon exacte enregistrat**, la forma de pagament (`REDSYS`/`TRANSFERENCIA`) i el nom de banc amb l'atestat. El timestamp original en UTC continua custodiat i vinculat al hash de la prova independent; no es reinterpreta com a hora local.

Proves PHP 8.4.24 **executades sobre blobs exactes de GitHub**: `LateDiscountExternalRefundAttestationPureTest` **22 PASS** (Ed25519), `LateDiscountRefundSettlementHttpPolicyPureTest` **16 PASS**, `intranet/tests/Uc090RefundHmacContractTest` **16 PASS**, `LateDiscountBankSettlementClockPureTest` **15 PASS** (hivern/estiu, salt i solapament DST), i `LateDiscountExternalRefundLockedSourceFakePdoTest` **22 PASS** (immutable signed row, FOR UPDATE, replays, signer i hash). **TOTAL 91 PASS / 0 FAIL** en 5 runners locals. Els 5 tests i els 5 fitxers de codi que corresponen a les proves pures passen `php -l` en el contenidor, amb hashes `git hash-object` contrastats contra la PR. PDO és simulat per a la lectura bloquejada; el servei complet d'enregistrament UC028 no s'ha executat amb MySQL.

Aquesta evidència substitueix per a aquests cinc runners la frase «no executats» del tall inicial: **els tres tests originals del REFUND ara sí estan executats**. No representa prova de MySQL8, de signatura real d'un banc, de PSP, de provider HMAC interhost ni del `LateDiscountAttestedRefundSettlementService` complet.

## Proves i estat real

Proves inicialment versionades sense execució, **posteriorment executades** en el tall de normalització horària descrit més amunt:
- `sif/tests/Unit/LateDiscountExternalRefundAttestationPureTest.php`: genera clau Ed25519 temporal i prova mutacions d'import, pagador, font fiscal, referència, verificació, reordre i emissor.
- `sif/tests/Unit/LateDiscountRefundSettlementHttpPolicyPureTest.php`: rebutja import, pagador, referència, flags i aprovació bancària inventats per HTTP.
- `intranet/tests/Uc090RefundHmacContractTest.php`: payload signat immutable, transport intern i petició estable.
Encara no hi ha proves MySQL8 d'import/REFUND/rollback real, ni execució HTTP autenticada, PSP, concurrència ni E2E.

**Pendents de codi per a DESENVOLUPAMENT COMPLET global:** efectivitat del col·lector bancari extern i recuperació amb confirmació real, tots els productors WEB/PAY i la seva revalidació, històric no acumulable, PACK/GRUP/multifactura/multipagador i reconciliació de main amb #1296/UC074, #880/UC005. Cap merge a main sense revisar la divergència.

**Traça:** `AGENTS.md`, `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`, `DECISIONS-FRACCIONAMENT-2026-10-11.md`, dossiers UC090/26-30 i PR #1295.
