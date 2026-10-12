# UC-006/015/016/021 — Deute del curs de baixa i anul·lació de links PAY

**Decisió:** DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01. **PR:** #747.  
**Estat:** IMPLEMENTACIÓ PARCIAL EN DRAFT. NO-GO PRE/PROD.

## Regla econòmica confirmada

Una persona que es dona de baixa continua vinculada econòmicament al **curs del qual s'ha donat de baixa** per l'import que realment quedi pendent després de la baixa. La matrícula pot estar inactiva, però la relació `ID_INSC / curs` original no s'esborra ni es traspassa fictíciament a una altra matrícula per facilitar el pagament.

El deute exigible NO s'obté simplement de `web.inscripcions.A_PAGAR - PAGAMENT` quan hi ha canvis, baixes, rectificatives, devolucions o compensacions; cal llegir i conciliar SIF. Els pagaments originals i la seva titularitat no es reescriuen. Un enllaç de pagament és només l'autorització per iniciar un pagament.

## Dades i dependències

- WEB: `inscripcions.ID`, `IDPAG`, `ANY`, `MES`, `CURS`, `DATA_BAIXA`, `A_PAGAR`, `PAGAMENT`. Encara que no sigui una inscripció activa, segueix sent la font de la identitat acadèmica original.
- SIF: `commercial_operation`, `factura`, `fact_rels`, `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `credit_balance`. La lectura read-only completa per matrícula és `StudentEconomicReadService`, ja disponible.
- Autoritzacions: `redsys_payment_intent`, nova `redsys_payment_intent_revocation` i nova `payment_link_source_block`. Aquestes últimes **no contenen deute** ni canvien import.
- Les reclamacions UC-012 (`debt_claim_case`) són expedients de morositat, no el ledger econòmic universal. No forçar una migració de la branca #393.

## Part del circuit implementada en la PR

1. `PaymentLinkSourceBlockService::block()`: entrada privada signada, comprova a WEB l'origen de la inscripció sense filtrar per estat actiu, adquireix mutex de curs i lock d'inscripció; persisteix bloqueig encara que mai s'hagi creat intenció bancària.
2. Intents `PENDING` sense notificació/CHARGE: `CANCELLED` i traça auditada, dins la mateixa transacció. Si hi ha resultat bancari previ, retorna 409 i reclama conciliació, sense ignorar el cobrament.
3. `PaymentLinkSourceBlockGuard`: rebutja un nou intent de checkout CURS/USOC de la mateixa matrícula-IDPAG quan existeix bloqueig, amb el flag de revocació actiu.
4. `RedsysPaymentIntentService`: no retorna com a intenció reutilitzable un `DS_ORDER` ja no PENDING, fins i tot en carrera de duplicat.
5. `sif/public/api/redsys/payment-link/block.php`: HMAC intern, actor signat i rol explícit en `SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES`; únicament DEV/TEST. No es confia en rol, actor, saldo o destí de navegador.
6. `intranet/SifInternalApiClient` i `intranet/SifPaymentLinkAdminService`: adaptador d'aplicació per al controlador autenticat existent; també consulta els moviments originals a `StudentEconomicReadService`. **Pantalla i controlador AJAX preparats en aquesta branca, sense desplegament:** `intranet/facturacio-sif-bloquejar-enllac.php`, `intranet/ajax/facturacio/sifBloquejarEnllacPagament.php` i JS/CSS locals. Sessió, permís d'edició, rol financer, CSRF propi i confirmació expressa. La previsualització SIF no autoritza cap CHARGE.
7. SQL SELECT-only de diagnòstic i runner de tests purs preparats.

## Casos diferenciats

| Cas | Què ha de passar | Estat |
|---|---|---|
| Baixa amb import exigible | Conservar saldo al curs original; invalidar link antic | Invalidador preparat; nou link pendent |
| Baixa amb saldo zero | No cobrar més | Regla aprovada; verificació de saldo pendent |
| Canvi de curs | Anul·lar link origen; tractar deute destí segons traspassos reals | Només invalidador |
| Grup d'individuals → escola | Anul·lació atòmica dels links afectats + assumpció de deute + fiscalitat coherent | Pendent; `PAYER_TRANSFER` individual rebutjat 409 |
| Callback després de revocació | Conservar dada Redsys; REVIEW, mai càrrec/factura automàtica | Guarda existent, E2E pendent |
| Reintent del mateix pagament | Idempotència i no recuperació de DS_ORDER anul·lat | Codi preparat, proves reals pendents |

## Estats, problemes i proves

S'han mantingut les restriccions fail-closed de #711 i els controls de quadratura de #719, sense saltar el tractament de devolució, compensació o rectificativa. No crear cap CHARGE fictici o nova factura com a efecte de la revocació. La pàgina intermèdia de confirmació de dades fiscals és la decisió #713 i segueix pendent d'implementació.

La cobertura física completa i les condicions de release són a [UC006-PAY-REVOCACIO-FTP-2026-10-12](../../07-operacio-i-desplegaments/UC006-PAY-REVOCACIO-FTP-2026-10-12.md).  

**Executat al repositori:** canvis de PHP/SQL/documentació preparats.  
**No executat:** php-l dels fitxers versionats, runner PHP, proves amb MySQL 8, dues sessions, callback Redsys real, E2E de PAY/Intranet, pujada FTP, migracions al servidor.  
**Pantalla de bloqueig ja enllaçada al controlador a nivell de codi, encara NO desplegada:** requereix una baixa registrada (`DATA_BAIXA`) per al motiu `WITHDRAWAL`, bloqueja tant CURS com USOC i no toca saldo ni factures. **No implementat:** enllaç substitutiu del deute de baixa, canvi atòmic a escola, confirmació fiscal PAY abans del TPV i facturació de deute residual.  
**NO-GO PRE/PROD:** sí. No dir que tota l'UC-006 estigui completada.

Traçabilitat: [issue #741](https://github.com/orgmeriemprismacat-del/verifactu/issues/741), [issue #702](https://github.com/orgmeriemprismacat-del/verifactu/issues/702), PR #747, #711, #713 i #719.
