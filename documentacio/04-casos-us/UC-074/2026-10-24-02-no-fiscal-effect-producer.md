# UC-074 · Productor de NO_FISCAL_EFFECT · 24/10/2026

**Base immutable d'aquest lot:** main `175bb506144a2b13223f310a83e5a79e8eb4536f`. Branca independent `feat/uc074-no-fiscal-effect-producer-20261024`. Cap merge, FTP, DDL, canvi de dades reals, flag, correu, AEAT ni desplegament.

## Què s'ha implementat, i què no

A `main`, `FiscalCorrectionClassifier` produeix aprovacions `RECTIFICATION` R1/R3/R4. `CancellationNoFiscalEffectEvidenceGuard` consumeix `NO_FISCAL_EFFECT`, però no hi havia productor. Aquest lot incorpora la **producció explícita, humana, auditable i acotada** d'una decisió sense efecte fiscal, no una heurística que decideix automàticament que una baixa no afecta una factura.

Aquesta decisió ja figurava al catàleg UC074 i al dossier fiscal canònic: si cap dada o operació facturada canvia, es pot documentar no-efecte. No es crea una rectificativa ni un registre d'anul·lació, ni es mouen diners. El servei només emet una classificació amb evidència immutable i traça `sif_audit_event` + `operational_event`.

**Canal:** `POST /api/factures/classify-correction.php`, `action=approve_no_fiscal_effect`, signatura HMAC i nonce ja existents, `SIF_UC074_CLASSIFICATION_ENABLED` i gate nou `SIF_UC074_NO_EFFECT_ENABLED` (tots dos OFF per defecte). Allowlist de rols **pròpia**, independent de l'aprovació de R i de l'execució UC005; només pot configurar-se després de mapar els rols reals de Secretaria/Gestió/Facturació. L'actor/rol mai no es prenen del JSON del client.

### Petició interna (esquema de contracte, no instrucció d'activar)

```json
{
  "action": "approve_no_fiscal_effect",
  "uuid_factura": "uuid-v4-de-la-factura-original",
  "approval_request_id": "clau-funcional-irrepetible",
  "reason_code": "NO_PRICE_OR_SERVICE_CHANGE",
  "source_operation_type": "CONTACT_CHANGE",
  "source_operation_id": "INSCRIPTION:123",
  "approval_evidence": {
    "legal_basis": "Justificació concreta del fet no fiscal",
    "business_facts": "Quins camps s'han canviat i per què no afecten la factura",
    "no_fiscal_change_confirmed": true
  }
}
```

Els codis de l'exemple **no estan habilitats automàticament**: `SIF_UC074_NO_EFFECT_REASON_CODES` i `SIF_UC074_NO_EFFECT_OPERATION_TYPES` són allowlists pròpies, buides de sèrie. `SIF_UC074_POLICY_VERSION` és server-owned. Camp `source_operation_id` és referència traçable, **NO** una prova de l'operació real. L'aprovació requereix fets/base jurídica, confirmació humana explícita, UUID vàlid, rol propi i factura amb ALTA immutable de font coherent; original HISTORICAL/NO_VERIFACTU/REJECTED, cancel·lat o ja rectificat fallen tancats.

### Transacció, recuperació i contractes

- Lock MySQL de sessió pel `approval_request_id` compartit amb l'aprovació UC074 existent; transacció pròpia, factura i registre fiscal `FOR UPDATE`; `source_fingerprint` calculat des del snapshot SIF, no proporcionat pel client.
- Auditoria amb `classification.decision=NO_FISCAL_EFFECT`, `source_uc=UC-74`, motiu, versió i operació; **sense** `invoice_type` ni `rectification_mode` R. `operational_event` té `fiscal_impact=NONE` / `economic_impact=NONE`.
- Reintent equivalent amb mateix ID i evidència retorna **el mateix UUID_EVENT**, sense segon efecte. Canvi de factura, actor, política, fets o fingerprint -> **409**. Error en l'append -> rollback; lock alliberat. HMAC pot persistir nonce abans de la validació.
- **Respostes:** 403 gate/rol/codi fora de l'allowlist, 422 dades/motiu/evidència invàlids, 409 font/codi idempotent conflictiu i 503 política/entorn absent.

## Límits deliberats i dependències sense duplicar

**AQUEST LOT NO CONNECTA NI AUTORITZA UNA BAIXA.** En especial, UC027/072 té un guard que exigeix l'esdeveniment `NO_FISCAL_EFFECT`, però el consumidor actual encara no recalcula el `source_fingerprint` ni vincula inequívocament la decisió a l'operació de baixa sota lock. Només l'evidència de la factura no prova que una prestació s'hagi mantingut. **No habilitar cap `ENROLLMENT_CANCELLATION` a l'allowlist fins que el front propietari UC027/072 afegeixi preflight de l'operació real, validació de snapshot i una prova de TOCTOU.** Coordinar amb #908/#905; no modificar els seus executors en una PR competidora.

La interfície de classificació i la reconstrucció dels mètodes del monòlit antic són responsabilitats del front UC001/007 i del cas específic de pantalla d'anul·lació, no d'aquest productor. Reutilitzar la navegació de consulta sí; no restaurar els endpoints 410 ni els seus antics writers. La política de versió de la segona via `rectify.php?action=approve_classification` està a la PR #1296, **no en aquest lot**: dependència de reconciliació, no implementació duplicada.

La subsanació UC076 i anul·lació registral UC075 tenen el seu propi motor `FiscalRecordService`; encara resta el classificador/unió de decisió a aquests motors. La paraula històrica «complementària» no constitueix un tipus fiscal nou aprovat. Cap via R2/R5/F3, R→R, recàrrec o morositat s'activa en aquest canvi.

## Matriu de fitxers

| Ruta | Estat |
| --- | --- |
| `sif/src/Service/FiscalNoEffectApprovalPolicy.php` | Nou; motiu, operació, evidència, allowlist i política |
| `sif/src/Service/InternalFiscalNoEffectScopeResolver.php` | Nou; rol separat i no autodeclarat |
| `sif/src/Service/FiscalNoEffectApprovalService.php` | Nou; SIF, lock, transacció, auditoria i idempotència |
| `sif/public/api/factures/classify-correction.php` | Adaptat; acció nova sense substituir R1/R3/R4 |
| `sif/config/sif.php` | Adaptat; quatre controls OFF/buits |
| `sif/tests/run-uc074-no-effect-no-db.php` | Nou; validació sense BD |
| `sif/tests/Integration/FiscalNoEffectApprovalServiceTest.php` i `sif/tests/run-uc074-no-effect-mysql.php` | Nous; integració MySQL descartable, amb opt-in obligatori, NO EXECUTAT |
| `original/`, `codi-drive/`, `intranet/`, `FiscalRecordService`, `FiscalCorrectionClassifier` | Intactes |

## Proves i portes

**Revisió estàtica:** noms, camps, rol no heretat, sense aparició de writer monetari/AEAT, verificació que `approve_rectification` conserva l'endpoint anterior, flags OFF, resposta sense R.

**PASS LOCAL PARCIAL (fora de checkout):** PHP 8.4.24; `php -l` del policy i del resolver de rol exactes als blobs Git `05f26bef3c54f19061de5d9a4209726292927eae` i `a1fefa1961d47a3382f6ee623554faec45d2c521` (2 PASS), més harness aïllat de 13 casos **13 PASS / 0 FAIL**. No equival a executar el runner versionat.

**No executades encara en checkout/entorn:** `php -l` de l'endpoint i servei PHP complet, `php sif/tests/run-uc074-no-effect-no-db.php`, `FiscalNoEffectApprovalServiceTest` sobre MySQL8 `sif_test*` descartable, HTTP signat HMAC i ACL reals, 2 connexions concorrents, ACK perdut, rollback del segon append, factura amb font canviada, consum per baixes amb font revalidada, AEAT/QR/SMTP i navegador. GitHub Actions KO no és un FAIL funcional. **No executar tests MySQL destructius en DEV/PRE/PROD.**

**Estat:** codi proposat en branca, no integrat, proves d'entorn NO EXECUTADES, desplegament NO. El producte UC074 complet continua **PARCIAL / NO-GO** mentre les altres vies i consumidors no estiguin connectats.

Fonts: registre de decisions 18/06/2026 i 24/10/2026 (aquesta última en #1296), dossier de política AEAT del 10/10, #734, #528, #1296, UC-005, UC027/072 i `AGENTS.md`.


### Evidència local posterior

[Log dels 13 casos locals i 3 lints amb SHA exactes](../../../documentacio/05-proves-i-evidencies/UC-074/2026-10-24-no-effect-pure.log). Les tres classes noves de domini/scope han passat `php -l` (3/3). El harness aïllat ha verificat 13/13, amb les mateixes classes exactes de la branca. L'endpoint, el runner versionat i MySQL continuen NO EXECUTATS; no extrapolar aquest PASS a E2E.

## Addenda de seguretat — verificació real de l'operació (24/10/2026)

**Aquest apartat actualitza i limita qualsevol expressió anterior del dossier que pogués donar a entendre que el productor estava disponible per a ús operatiu.**

La primera versió del productor validava la factura SIF, però no podia demostrar que el fet de negoci real identificat per `source_operation_id` fos fiscalment neutre. **Una autorització humana i una allowlist no constitueixen una prova de negoci verificable.** Per tant, s'ha incorporat una nova frontera obligatòria:

- `FiscalNoEffectSourceVerifier`: contracte per al *verificador autoritatiu de l'operació*, que només pot implementar el front propietari amb consulta real del seu origen.
- `FiscalNoEffectSourceUnavailableVerifier`: adaptador de producció actual, **rebuig 409 incondicional**; no confondre flag habilitat amb un productor segur. Cap esdeveniment UC074 queda aprovat per aquesta acció mentre continuï instal·lat.
- `FiscalNoEffectSourceEvidenceGuard`: comprova dins del commit el mateix UUID original, `source_operation_type`, `source_operation_id`, `source_fingerprint` fiscal i `business_source_fingerprint` SHA-256 de l'operació, decisió `NO_FISCAL_EFFECT` i `source_uc=UC-74`; exigeix `no_fiscal_change=true` retornat pel **verificador de servidor**, no pel navegador.
- `FiscalNoEffectApprovalService`: exigeix/verifica aquest contracte amb la factura i registre original bloquejats, desa el nou hash de negoci a l'esdeveniment immutable i el compara en el reintent idempotent.

**Criteri d'integració a UC027/072 i altres callers:** el verificador específic ha de recuperar l'operació de la seva font real, comparar-ne l'estat i efectes sobre preu/prestació/receptor, lligar-la al mateix UUID fiscal i retornar una prova reproduïble. Per a sistemes d'origen en un altre host/BD, definir protocol de lectura/versionat autoritatiu, idempotència i control TOCTOU; no inventar un lock SQL interhost. El consumidor ha de revisar la prova quan executi la baixa. Fins llavors, totes les operacions de baixa continuen en revisió/fail-closed.

**Prova executada realment en PHP local:** blobs Git exactes de `FiscalNoEffectSourceEvidenceGuard.php` `a9d9aa9a1539e815911c8b1cd5565b15c1f9f78f` i `run-uc074-no-effect-source-evidence-no-db.php` `fa5d3c993ffa11b73f760a8e24a0a8db0aadd499`; `php -l` dels dos PASS; runner pur **11 PASS / 0 FAIL**. Aïllada amb autoload mínim; no és la suite de checkout. La lògica de verificació de la font, MySQL, concurrència, API HTTP real, intents AEAT i entorns **NO EXECUTATS**. [Evidència detallada](../../../documentacio/05-proves-i-evidencies/UC-074/2026-10-24-source-evidence-guard.log).

Aquest lot continua **PARCIAL / NO-GO**; cap merge, desplegament, FTP, SQL, dades ni flags.
