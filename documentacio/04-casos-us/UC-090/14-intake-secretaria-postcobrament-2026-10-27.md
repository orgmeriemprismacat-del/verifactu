# UC-090 · Registre de sol·licituds de Secretaria després de cobrar (27/10/2026)

**Estat:** Codi executable en PR #1295 DRAFT, desactivat per defecte, **NO-GO global**. Implementa un primer tram del bloqueig P0-A: **capturar una petició**, no resoldre-la comercialment, fiscalment ni econòmicament. La decisió de negoci aprovada es conserva a `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`; una sol·licitud presentada després del pagament no crea cap dret a diners.

## Contracte implementat

- Intranet: `uc090-sollicitud-descompte.php`, `UC090SecretaryRequestAccess.php`, `ajax/uc090-descompte-tarda.php`, `SifInternalLateDiscountRequestClient.php` i `js/uc090-sollicitud-descompte.js`. La pantalla requereix sessió de Secretaria verificada, rol explícit i CSRF, utilitza únicament POST intern HMAC cap a PAY-DEV, i ofereix recuperació per UUID de petició encara que la pàgina s'hagi recarregat.
- SIF: `public/api/late-discount/request.php` autentica el missatge intern signat i limita les accions a `open` i `status`. Només habilitable en development i amb flag explícit. Comprovació de rol també dins el servei SIF, independent de la sessió Intranet.
- `LateDiscountPostpaymentRequestService`: adquireix primer el lock de matrícula del repositori SIF canònic; després bloqueja un CHARGE CONFIRMED i les seves atribucions exactes a `factura_linia`. No atribueix el pagament per IDPAG ni receptor fiscal. Conserva un snapshot sense PII amb els UUID de moviments/factures/línies i cèntims enters; digest SHA-256 i clau idempotent lligada a actor/petició/source. Rebutja pagaments aliens, lots sense línia, reversió no classificada, moneda inesperada, decimals inexactes i canvis d'evidència.
- `sif/database/migrations/2026_10_27_000093_uc090_postpayment_request.sql`: taula additiva `uc090_postpayment_request`, només estat `PENDING_COMMERCIAL_REVIEW`, FK a CHARGE, unicitat de petició/origen, snapshot JSON amb límit i índexs. **DDL preparat, NO executat a cap BD**.

La nova pantalla **no accepta ni calcula preu comercial nou**, no marca elegibilitat/retroactivitat aprovades, no recull dades bancàries ni documentació sensible; un ús incorrecte no pot generar factura, rectificativa, saldo, REFUND ni cobrament. Per consultes d'expedient preexistent, SIF comprova actor creador, request hash i integritat del snapshot.

## Controls de desplegament (NO activar fins al preflight DEV)

Ambdós canals necessiten `SIF_ENV=development` i `SIF_UC090_INTAKE_DEV_ENABLED=1`. Només un cop instal·lada i validada la migració en `sif_dev`, configurar explícitament:
- A Intranet: `SIF_UC090_SECRETARY_ROLES` (rols de sessió autoritzats).
- A PAY/SIF: `SIF_UC090_INTAKE_ALLOWED_ROLES` (rols signats autoritzats). Han de coincidir amb el rol real en la petició HMAC.
- Parella HMAC interna `SIF_INTERNAL_API_KEY_ID` / `SIF_INTERNAL_API_SECRET` ja gestionada de forma privada. Destí del nou client fixat a `https://pay-dev.prisma.cat/api/late-discount/request.php`, sense redirecció ni HTTP.
- Accés des de `/uc090-sollicitud-descompte.php` en Intranet DEV. **No integrat encara al menú de Secretaria**.

No registrar secrets en fitxers versionats. Encara no existeix un preflight físic de MySQL8/locks/concurrència o HTTP entre servidors per aquest canal.

## Proves nadiues realment executades

PHP CLI 8.4.24, codi font i tests versionats **byte-idèntics al GitHub**, amb dependències canòniques `DecimalAmount.php` i `EnrollmentPaymentFlowLockRepository.php` també contrastades per SHA:
- `LateDiscountPostpaymentRequestServiceFakePdoTest.php`: **31 PASS / 0 FAIL**. Recuperació/idempotència, locks canònics, autorització, origen fals, import decimal, moneda **només EUR**, manca de línia, versions i persistència errònia.
- `Uc090InternalRequestClientPureTest.php`: **12 PASS / 0 FAIL**. Signatura HMAC, path, rol, actor, deduplicació, UUIDv4 i bloqueig de production.
- **8/8 lints PHP nous PASS** i `node --check` del JavaScript PASS. Vegeu `2026-10-27-secretaria-intake-local.md` a les evidències.

Els dobles PDO **no** comproven MySQL real, FK, trànsit HTTPS, ACL efectiu ni concurrència entre dos processos. Les proves de DEV han quedat expressament separades.

## Mancances de desenvolupament pendents

1. **P0-A encara no tancat:** productor d'aprovació comercial autentificat, comprovació de regla aplicable i compatibilitat/acumulació/retroactivitat, snapshot original/definitiu, evidència privada i connexió segura d'una petició PENDING amb `LateDiscountPostpaymentApprovalJournal::recordWithCoverage()`. El tipus de descompte sol·licitat **no és una concessió**.
2. **P0-B:** controls comercials d'enllaç en CURS/GRUP/PACK i reemissions, sense modificar la ruta canònica d'UC020b/UC116 que ha avançat a main.
3. **P0-C/D/E:** conciliació real liquidable N:M per pagador i lots, correcció fiscal propietària UC074/005, elecció autenticada client/representant, executor canònic i outbox/recuperació de fases.
4. Proves MySQL8, migracions, HTTP, sessió/CSRF/HMAC, concurrència, AEAT, banca, Redsys i E2E DEV després del codi.

**Sense merge, FTP, flags, DDL aplicat, correus o moviments econòmics.** Aquest lot és un increment provat localment, no una certificació d'UC-090 acabada.
