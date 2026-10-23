# UC-023 — Handoff post-COMMIT cap a WEB de la família F1 (18/10/2026)

**Codi d'entrada:** PR #929, `sif/public/api/payments/installment.php` (blob `d186d1144c80ff3c191be1598443f67919b6b302`). **Projector propietari:** PR #903, classes `CourseInstallmentFamilyProjectionPlan`, `CourseInstallmentFamilyWebProjection` i `Uc023WebPaymentProjectionRuntime`. Els dos fronts encara estan en DRAFT; no equivalen a main ni a servei desplegat.

## Ordre invariant del recorregut

1. `InternalApiAuthenticator` verifica el POST signat, actor/rol i nonce, i `InternalInstallmentPaymentGateway::register` registra el CHARGE i el lot de matrícula en la transacció pròpia. Aquest canvi **no toca** el writer monetari ni la cadena fiscal.
2. Només després del retorn de `$gateway->register($db, $actor, $payload)` amb `ok=true`, s'intenta consultar opcionalment `Uc023WebPaymentProjectionRuntime` si la classe de #903 està instal·lada.
3. L'autoload opcional de la classe està **dins de try/catch**. Manca de dependència, classe defectuosa, credencial WEB absent, bloqueig de projecció o fallada de transacció WEB mai converteixen un rebut ja confirmat en un resultat econòmic FAILED. Es retorna `web_projection.status=PENDING`, `retry_payment=false` i codi operacional. El mateix UUID_PAYMENT/ACK confirmat es conserva.
4. El consumidor #903 exigeix `SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED=1` (OFF), infraestructura WEB del mateix entorn i el mateix mutex SIF.CURS. Només reemplaça el resum WEB després de reconciliar totes les F1; no crea un segon CHARGE, F1, assignació, lot ni email. El recovery està a `sif/scripts/recover-uc023-web-family.php` amb inspecció per defecte i --apply separat.

**SUPERADA PER aquest increment exclusivament en branca:** absència del handoff entre el receptor d'UC-023 i el projector de múltiples F1; no es canvia la decisió DEC-FRAC-2026-10-11-01..06 ni s'assumeix integrada la PR #903. No es restaura cap via legacy.

## Fitxers i comprovacions

- `sif/public/api/payments/installment.php` adaptat en #929; `sif/tests/run-uc023-postcommit-boundary-no-db.php` incorporat, amb set assercions de font per garantir un únic `gateway->register`, ordre del COMMIT, autoload protegit, resultat PENDING i no-retry.
- **7/7 comprovacions estàtiques PASS** fetes sobre el blob del nou endpoint a GitHub; el runner PHP complet del repositori no s'ha executat amb el SIF real. `php -l` del runner PHP local PASS.
- #903 té **48 PASS** entre política de família fiscal, PDO simulat i runtime, més quatre controls locals d'arguments del CLI. Els set blobs de codi/tests coincideixen amb els publicats. **No es consideren E2E**.
- **NO EXECUTAT:** composició de les dues PR sobre main, MySQL8/dues sessions, HMAC/HTTP després dels 503, A_PAGAR real, credencials/grants, worker CURS concurrent, navegador, AEAT/SMTP/PDF/QR, PRE/PROD.

**Pendents:** la família fiscal postcanvi/baixa/devolució continua en #702, la primera fracció manual sense factura demana emissor fiscal atòmic amb comprovació d'origen (no disponible encara); ni aquest handoff ni el projector poden substituir-lo. Sense merge, desplegament, FTP, migracions ni activació de flags.
