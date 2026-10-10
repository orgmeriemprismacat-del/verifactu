# UC-002 — Reconciliació de l'API compartida de pagaments

**Auditoria documental, 2026-10-09.** Base examinada: `main@3696eefb3125925bfd9a6a84b0674a0ae34e1595`; candidata funcional: PR [#215](https://github.com/orgmeriemprismacat-del/verifactu/pull/215), `audit/uc-002-closeout-2026-10-07@bbe8538b42bbb53403a32bb23639fc9083011873`. Aquesta nota **no aprova ni integra** els canvis funcionals de #215.

## 1. Contrast directe de codi principal

| Superfície | main (blob) | PR #215 (blob) | Resultat contrastat |
|---|---|---|---|
| `sif/public/api/payments/register.php` | `62311110809ece8b2142a3944ec7177446b6f45d` | `2b8f1e98c84e222030735c348543bc894782a582` | El nou endpoint introdueix derivacions de flux/denegacions, context d'auditoria, assignacions per inscripció i resultats tipificats |
| `sif/src/Service/PaymentPayloadValidator.php` | `54eff259af58f4a6975d67d017f8f78c243ed152` | `b27292b18847b1bcac4a00513e8c445e14a5a573` | Es restringeix el catàleg de `source_channel`, s'afegeix data de moviment, límits de magnitud, contracte de `INSTALLMENT_PAYMENT` i `enrollment_allocations` |
| `sif/src/Service/PaymentService.php` | `5cc1bee0a6910bd9c0ba4c3a3daec10208119093` | `f9119fd45fa0c88935b02acc386d8d85db010e2b` | S'afegeix savepoint a l'intent d'alta i comparació de tipus d'assignació davant rebuts externs repetits |
| `sif/tests/Unit/PaymentPayloadValidatorTest.php` | Versió actual a main | `9145e5e65f32912be6b8ec9d3f8344ec7614145f` | La PR amplia les proves unitàries; el seu resultat en MySQL/preproducció no s'ha certificat en aquesta auditoria |

La validació actual a main exigeix `idempotency_key`, `movement_type`, `method`, `source_channel`, `amount`, `movement_date` i `allocations`; requereix `SUM(allocations)=amount`, però no aplica les noves restriccions de #215. No atribuir aquestes regles noves a la versió desplegada.

## 2. Canvi potencialment transversal, no local a UC-002

La PR #215 introdueix a `register.php`:

- `UC002_RECONCILIATION_ROUTE_REQUIRED`: desvia `REDSYS`/TPV al flux de conciliació; **cal confrontar UC-003/063** i tots els callers que feien servir aquest endpoint.
- `UC002_TRANSFER_BANK_REQUIRED` i `UC002_EXTERNAL_RECEIPT_REQUIRED`: noves exigències de metadades bancàries/referència per als pagaments manuals de la intranet. **Cal demostrar que el client real les envia o adaptar-lo**.
- `UC002_COMPENSATION_ROUTE_REQUIRED`: desvia les compensacions al flux UC-006, abans de la guarda general de tipus de moviment.
- `UC002_MOVEMENT_ROUTE_REQUIRED`: deriva moviments no `CHARGE`; **cal revisar els clients de devolucions i rectificacions**.
- `UC002_CLAIM_ROUTE_REQUIRED`: deriva `CLAIM_PAYMENT` a UC-024, amb dependència dels processos de reclamació UC-012.

L'endpoint de `main` avui comprova `POST`, signatura/autenticació interna, rol permès i registra mitjançant `PaymentActionGateway`; no conté aquestes rutes específiques. **Un desplegament parcial del nou endpoint pot fer fallar consumidors d'altres UC encara que el cobrament de la UC-002 funcioni.**

## 3. Evidències que s'han de contrastar abans d'aprovar #215

| Porta de sortida | Evidència exigida | Estat aquí |
|---|---|---|
| Consumidors d'API | Inventari de tots els callers reals de `/api/payments/register.php` i dels builders que generen `source_channel`, `movement_type`, `method`, `reference`, `bank` i `allocations` | PENDENT |
| Compatibilitat | Proves d'acceptació per INTRANET, ECOMMERCE, REDSYS/TPV, devolucions, compensacions, pagaments de reclamació i fraccionats, amb derivació definida | PENDENT |
| Dades i idempotència | Concurrència MySQL, retry, rebuts externs duplicats, addició d'assignacions, transacció i control de saldo/inscripció | PENDENT |
| Seguretat/actor | Signatura, replay, permís, bloqueig de GET, CSRF del client de navegador (no confondre amb autenticació interna SIF) | PARCIALMENT DESENVOLUPAT / NO VALIDAT E2E |
| Contracte UI | Revisar errors i estats `CREATED/REUSED/CONFLICT/PENDING_RETRY/ERROR` a totes les pantalles afectades | PENDENT |
| Integració Git | Comparar #215 amb el `main` que continuen canviant altres xats i Codex; resoldre conflictes per mètode/contracte, no substituir fitxers complets | PENDENT |
| Producció | Versions exactes de codi, BD i configuració efectivament desplegades, proves TEST/PREPROD i sign-off | NO VERIFICAT |

## 4. Relació amb el modal i PR #242

El modal de `alumnes-mostrar-alumne.js` conserva `GET` als dos mutadors antics i el seu `save-send` barreja persistència SQL amb SMTP. Aquest contracte no es pot absorbir cegament en `registerPayment()`: camps de reclamació, observacions, import total, fraccionament i correus han de tenir responsables i operacions separades (vegeu les peces `01`, `02`, `03` i el gate `04` d'aquesta carpeta).

PR [#242](https://github.com/orgmeriemprismacat-del/verifactu/pull/242) va sobre una candidata de la UC-001 (#229), no sobre main; `intranet/IntranetMutationCsrf.php` ja s'ha integrat independentment en main des de PR #292. **No recrear aquest helper ni fusionar una pila antiga sense discriminar què ja s'ha portat.**

## 5. Decisió i límits

**PR #215: NO_GO de merge funcional a partir d'aquesta auditoria.** La feina proposada pot ser necessària, però el canvi al registre compartit demana inventari de consumidors, proves específiques de compatibilitat, reconciliació dels canvis simultanis i evidència d'integració MySQL.

**Aquesta peça és només documentació de contrast de SHA i comportaments visibles al codi de les dues revisions.** No s'han executat noves proves HTTP, PHP CLI, SQL, SMTP, CI ni E2E per validar #215; tampoc no s'ha identificat cap versió de producció ni s'ha canviat `original/`, `codi-drive/`, `sif/` o cap executable.
