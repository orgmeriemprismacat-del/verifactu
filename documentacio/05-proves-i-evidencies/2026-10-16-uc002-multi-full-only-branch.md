# UC-002 · Cobertura de factura completa multiinscripció, ORIGIN i reintents — evidència offline

**Tall comparat de main:** `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` (16/10/2026). **Àmbit d'execució:** exclusivament el helper PHP canònic de la branca `fix/uc002-confirmed-workspace-projection-20261015` i proves unitàries sobre arrays SIF sintètics. **No és una execució MySQL, HTTP o en servidor.**

## Regla funcional vigent

D'acord amb `DEC-FRAC-2026-10-11-01..06` i `DEC-INT-PACK-GRUP-2026-10-12-01`, un rebut confirmat ha de preservar les assignacions de factura/línia/inscripció en cèntims exactes, sense inventar descomptes ni titularitat dels fons. Les línies negatives de descompte requereixen evidència comercial/neteja d'imports i no es poden tractar com inscripcions.

El preflight UC-002 d'aquesta PR **només** pot preparar una distribució automàtica per a una factura CURS sense moviments anteriors, amb una línia positiva única per inscripció, relacions consistents i **rebut pel total**. La suma dels imports de les línies ha de coincidir exactament amb el total de factura; una sola assignació `payment_allocation` al document i N `enrollment_allocations` derivades de les línies, mai del navegador. Repartiment parcial de diversos alumnes, descompte separat, PACK/GRUP/USOC, fonts de pagament diferents, import ja cobrat o línies dubtoses => `REVIEW_ENROLLMENT_ATTRIBUTION`, sense mutació.

**Reintent de COMMIT amb resposta perduda:** es permet reconstruir el mateix pla complet només si la vista SIF conté exactament un rebut `CHARGE CONFIRMED` coincident amb referència, import, mètode, UUID i banc quan correspongui. És una **candidatura** a reús; `PaymentService/PaymentRepository` han de provar-ho en transacció i no permetre un segon `CHARGE`.

**Fraccions UC-023:** `PaymentRepository::assertInstallmentAllocationsAllowed` exigeix un `fact_rels` **directe**, `SOURCE_TYPE=INSCRIPCIO` i `RELATION_TYPE=ORIGIN`. Una línia `factura_linia` directa o una relació heretada de rectificativa no són suficients per a aquest tipus d'assignació. El workspace publica la llista separada `installment_enrollment_ids` i el selector JS en mostra exclusivament els IDs elegibles, evitant truncaments d'identificadors. El SIF verifica igualment amb SQL `FOR UPDATE` abans de crear res.

## Blobs exactes executats en PHP CLI 8.4.24

| Fitxer canònic | SHA Git object (blob) | Validació |
| --- | --- | --- |
| `intranet/SifPaymentWorkspace.php` | `e51ed235a93c296b8f52e91fe6e646ce5f7ded39` | lint PASS, tres suites |
| `intranet/tests/uc002-confirmed-projection-test.php` | `62f92ad38581a5160416d5175a80eba5a745f2a4` | **60 PASS, 0 FAIL** |
| `intranet/tests/uc002-enrollment-attribution-test.php` | `9a18f43b932fcdb59281d8ba5d7d1378ecf3a16e` | **56 PASS, 0 FAIL** |
| `intranet/tests/uc002-multi-enrollment-full-payment-test.php` | `7594903139313270abd19676eb879edb429d26e8` | **42 PASS, 0 FAIL** |
| `intranet/tests/run-uc002-tombstones.sh` | `10efc98538a3a4e6e57328ff07c4bef90c792055` | bash -n PASS; runner complet no executat |

**Total PHP offline: 158 PASS / 0 FAIL**, via execució de les classes PHP reals de la branca. `php -l` del helper i dels tres tests PASS; `bash -n` del runner PASS. S'han comprovat els cinc SHA de GitHub contra `git hash-object` local.

Comandes reproduïbles:
```bash
php -l intranet/SifPaymentWorkspace.php
php -l intranet/tests/uc002-confirmed-projection-test.php
php -l intranet/tests/uc002-enrollment-attribution-test.php
php -l intranet/tests/uc002-multi-enrollment-full-payment-test.php
bash -n intranet/tests/run-uc002-tombstones.sh
php intranet/tests/uc002-confirmed-projection-test.php
php intranet/tests/uc002-enrollment-attribution-test.php
php intranet/tests/uc002-multi-enrollment-full-payment-test.php
```

SHA-256 dels logs locals:
- Projecció 60: `46c5a7451b7d69f31906a14925922913c9d829e80e29a560d472fec58901ed33`
- Atribució 56: `9db63963096d67f5ea0ed0247964db305b959c11b7ce3e914a554ecc4c05bda5`
- Multiinscripció 42: `c8385bc8389206461c084db384dde7ca8b3362eb42eaf070f7cf86849527aafa`
- Lint: `378beae6bda92fc7af3b97df7166b85e68b929b4dd53d25773e8ccdecbc957fe`

## Limitacions i GO/NO-GO

- `intranet/js/alumnes-pagaments.js` prepara el selector ORIGIN; canvi revisat per diff, però **no s'ha executat el JS en un navegador ni Node sobre el blob final**.
- **NO EXECUTAT** el runner canònic complet, DB MySQL real, dues transaccions concurrents, HMAC/sessió/CSRF, HTTP end-to-end, SIF real, Redsys, SMTP, AEAT, PDF, FTP o hosting.
- `PaymentEnrollmentFundAllocationService` i `PaymentRepository` són autoritat transaccional que revaliden imports, línies, inscripcions i capacitat. Aquestes comprovacions no s'han executat en MySQL en aquest increment.
- El helper no desbloqueja les dues entrades intranet `503` ni els `410` legacy. No habilita el modal «desar/enviar» ni soluciona la recuperació després d'un COMMIT incert al servidor.
- La PR #903 continua **DRAFT / NO-GO**. No es fusiona, no es desplega i no s'apliquen migracions, secrets, canvis de BD o flags. #738/#751 i els fronts UC-024/#911 i UC-086/#927 continuen separats.

El recompte de 116 proves a l'evidència anterior és una fotografia del commit anterior d'aquesta mateixa PR. La suite publicada i comprovada en aquest tall arriba a 158 comprovacions PHP; les dues evidències es conserven per traçabilitat.
