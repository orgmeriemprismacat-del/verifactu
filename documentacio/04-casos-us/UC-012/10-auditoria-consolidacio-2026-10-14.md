# UC-012 — Reauditoria i consolidació acotada, 14/10/2026

**Estat:** correcció executable de política i consolidació documental en aquesta branca; **UC no acabada / NO-GO de cutover**. No és una certificació E2E ni de producció. Cap merge, FTP, desplegament, SQL de migració o activació de flags en aquest lot.

## 1. Tall, fonts i autoritat

Repositori `orgmeriemprismacat-del/verifactu`. Main fixat i tornat a consultar abans de publicar: **`78e6878c15b86092f80fc294c69df74a97a77d6c`**, arbre `b67889ed369c932ac3bc1830112b423cca759050`.

Consultats AGENTS.md, README arrel, README de documentació/SIF/intranet, plantilla de PR, registre canònic, protocol de decisions, decisions de fraccionament, ENVIRONMENTS, dossier UC-012 i consolidació #821. El README UC-012 antic té blob `680adf288d3ddbe7dd172d55c29abd18f878f2d3`; es conserva íntegre al nou índex.

| Referència | Tall / estat comprovat | Conseqüència |
|---|---|---|
| PR #821 | head `9baf448df4af147f068d327e3b1cfd8a9b2aa96f`; merge `6a68f4aff499b8352dae782f6a2df4bc95f72369`; **merged=true**, 13/10/2026 | Nucli incorporat a main. El text DRAFT de la descripció i del dossier del 13/10 és històric, no l'estat actual de la PR. |
| Font #393 | `1a30673c76bed3bdcb316fbb3a8d2e83ea020695` | Font preservada del lifecycle/replay i d'adaptadors pendents; el primer writer s'ha contrastat directament a aquest SHA. No es considera tot el seu diferencial absorbit. |
| Font #140 | `76a57daf46800e2dc50f34fe91ebe51ea58fcf4e`, conservada a #705 | Snapshot/coordinator i esquema antic pendents de mapatge; no s'ha reexecutat tota aquesta branca. |
| Font #174 | `7fb7b7e94928b4e6936f3b348d5b34ab3ddbf8d1`, conservada a #717 | Recuperació de cobrament i deltes històrics encara oberts. |
| PR #841 | **open/draft**, head `44a1080dcbdb0238cd1023fb88e239b68007f40c` | Front de consumer SMTP privat UC-019; inspeccionada la llista de 13 fitxers. No se'n modifica ni duplica cap. La mateixa PR exclou UC-012. |

Fonts de continuïtat: [dossier #821](../UC-002/2026-10-13-consolidacio-cobraments-reclamacions-543-393.md) i [manifest amb paths i blobs de les dues fonts](../UC-002/2026-10-13-consolidacio-cobraments-reclamacions-543-393-manifest.json), blob `f87c27066cd54a5b4464c7e8c5fb6a34a2c5f94e`; issues [#705](https://github.com/orgmeriemprismacat-del/verifactu/issues/705) i [#717](https://github.com/orgmeriemprismacat-del/verifactu/issues/717), llegides obertes. El manifest és procedència al tall #821, no una nova prova funcional de cadascun dels 92 paths.

**SUPERADA PER aquesta revalidació**, únicament quant a baseline i estat d'integració: l'afirmació antiga que el lifecycle/replay només és candidat o inert. No se suprimeixen antecedents ni es declaren resolts els seus deltes. Les set peces `documentacio-pendent-validacio/UC-012/font393/` continuen com a història pendent de revalidació, no es promocionen en bloc.

## 2. Regla vigent i canvi segur

Aplicables [DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) i [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md). El deute reclamable no exigeix automàticament una factura prèvia. Un avís no crea un cobrament ni una factura, i una data acadèmica no crea diners. Una reclamació no és el saldo universal d'una persona.

La correcció exigeix que la política conegui un `pending_amount` vàlid i positiu abans d'autoritzar un avís. **No exigeix UUID_FACTURA.** És un tancament defensiu del context incomplet, no una nova decisió comercial o fiscal. Es mantenen la versió V1, les finestres temporals, el veto de pròrroga, l'estat acadèmic i les branques de pagador/certificat.

`FIRST` conserva la seva condició existent de cobrament zero: això no es transforma en una prohibició de reclamar qualsevol deute parcial. El recorregut aplicable a fraccions posteriors necessita el seu snapshot i cobertura correctes. No s'aproven excepcions fiscals ni s'activa cap canal.

## 3. Recorregut real i límits

### 3.1 Entrades i consumidors

El directori **`intranet/ajax/facturacio/` a main només conté `sifBloquejarEnllacPagament.php`** al tall consultat. Els sis writers de reclamació següents no hi són. No s'ha considerat una pantalla de lectura ni un helper com a substitut d'aquests recorreguts.

| Fase | Pantalla/JS de referència inventariats a codi-drive | Writer que cal adaptar a intranet |
|---|---|---|
| FIRST | `facturacio-primera-reclamacio-pagament.php`; `js/facturacio-primera-reclamacio-pagament.js` | `ajax/facturacio/updDadesPrimeraReclamacio.php` |
| COURSE_END | `facturacio-recordatori-pagament-final.php`; `js/facturacio-recordatori-pagament-final.js` | `ajax/facturacio/updDadesRecordatoriPagament.php` |
| FINAL | `facturacio-reclamacio-final.php`; `js/facturacio-reclamacio-final.js` | `ajax/facturacio/updLastClaimPay.php` |
| DEFAULTER | `facturacio-control-morosos.php`; `js/facturacio-control-morosos.min.js` | `ajax/facturacio/updEntityClaimPayDefaulter.php`, `updAlumnNoCertClaimPayDefaulter.php`, `updAlumnCertClaimPayDefaulter.php` |

Els noms i deltes de pantalles/JS procedeixen del manifest versionat; aquest lot no acredita el seu arbre complet d'includes ni un recorregut navegador. Per al primer writer hi ha contrast directe triple:

- `original/intranet/ajax/facturacio/updDadesPrimeraReclamacio.php` i `codi-drive/intranet-actual/ajax/facturacio/updDadesPrimeraReclamacio.php` a main: mateix blob **`9ef43273851f188b7164a81d838ba2a205dde25b`**. Deserialitzen objectes de sessió i criden `__updateSendMsg_Facturacio_Primera_Reclamacio`; no són l'adaptador nou.
- La versió #393 té blob **`0c1461bf1db782024821aff5d09200042a698986`**. Crida `restoreSessionObjects()`, `persistSessionObjects()` i `assertAllowed($user,$intranet)`.
- El guard canònic `intranet/ClaimLegacyMutationGuard.php`, blob **`e7b1d4e74798fefca63845344ce981820c4a9a34`**, no té els dos mètodes de sessió i exigeix `assertAllowed($user,$intranet,$stage)`. La fase és fixa al servidor, mai inferida del referer. **Incompatibilitat estàtica reproduïble per contrast de signatures; no prova HTTP executada.** Copiar el writer amb el guard actual no és una promoció vàlida. Retornar al guard antic per encaixar-lo perdria la millora canònica.

A PAY, el recorregut públic efectiu acaba abans del nucli: `sif/public/api/debt-claims/manage.php` i `sif/public/api/claim-payments/register.php` retornen **503 JSON incondicional abans de config, sessió o connexió**. No es retiren aquests bloquejos.

### 3.2 Codi integrat darrere del bloqueig, revisió estàtica

`debt-claims/manage.php` prepara POST, autenticació interna/HMAC, rols, configuració i `DebtClaimLifecycleService`. `prepare_notice` manté el veto de pròrrogues: el codi preparat només contempla `LEGACY_NONE` explícit; no s'ha activat. La integració UC-096 continua separada.

`prepareNotice` valida font `LEGACY_INSCRIPTION`, clau idempotent i actor; construeix el context rebut del servidor consumidor. `DebtClaimCaseRepository::openOrReuse` bloqueja/reutilitza l'expedient per font, verifica identitat i crea `debt_claim_case` si cal. La política decideix elegibilitat; el repositori crea `debt_claim_event` i el notifier encola `notification_outbox` amb `NOTIFY|UC012|UUID_EVENT`, pagador hash i factura opcional. Cap d'aquests passos genera un PDF fiscal o cobra diners.

Un replay pendent amb la mateixa clau revalida el payload; només `PENDING` permet reprendre entrega. APPLIED no es repeteix; FAILED/REVIEW/ambigüitat no es presenten com a èxit nou. `claimNotificationDelivery` comprova enllaç cas/esdeveniment, cancel·la si el cas ja no és OPEN i reavalua la política. **Reavalua el snapshot guardat, no acredita un saldo autoritatiu actualitzat ni absència de carreres amb cobraments.** Cal resoldre això abans d'enviar correus.

`DebtClaimNotificationService` produeix `UC012_DEBT_CLAIM_{FIRST,COURSE_END,FINAL,DEFAULTER}`, versió v1; declara `recipient_resolution=LEGACY_WRITER_AT_DELIVERY`. Una fila outbox no és SMTP enviat. #841 no implementa aquestes plantilles UC-012. La vinculació entre acceptació real, `complete_delivery`, `complete_notice`, marcatge legacy i recuperació d'ambigüitat necessita prova integrada; no s'ha certificat en aquest lot. No es crea un segon transport SMTP.

### 3.3 Cobrament, relacions, fons i recuperació

L'API UC-024 preparada resol una factura per UUID, número o origen únic de la inscripció i exigeix un `IDPAG` vàlid. `ClaimPaymentReceiptResolver` separa el rebut econòmic extern de la referència de reclamació. El replay comprova factura, IDPAG i import; un nou cobrament passa per sincronització de baseline, `ClaimPaymentBalanceGuard`, `ClaimPaymentService`, `PaymentService` i `PaymentActionGateway`.

El guard de saldo consultat usa `factura.TOTAL` menys assignacions confirmades de `payment_allocation/payment_transaction`, amb signe segons CHARGE/COMPENSATION/REFUND. Es conserva el parser exacte i no es restaura PaymentService/Repository antic. **No s'ha acreditat en aquest lot l'atribució completa dels fons per línia, inscripció i pagador ni la cobertura de múltiples factures o factures compartides.** El saldo d'una factura no es dona per equivalent al deute total d'una inscripció.

Després del commit econòmic, l'API invoca `resolveAfterPayment`: `PAYMENT_LINK` APPLIED a `debt_claim_event`, amb identitat de cas i hash; saldo zero tanca el cas, saldo positiu conserva seguiment. El tercer argument de rebut històric verificat es calcula al servidor, no es pren d'un flag del payload. Això ja consumeix el helper de replay a main; no és únicament una classe inert.

Si falla la resolució UC-012, el resultat conté `requires_reconciliation`. Si falla la projecció legacy o la seva auditoria després del cobrament, l'API preparada retorna 409 amb **`payment_persisted=true`**: no s'ha de repetir el cobrament com si no existís. El mateix rebut s'ha de recuperar i reconciliar. La implementació s'ha llegit; la concurrència, els locks i la recuperació real no s'han executat.

El recorregut examinat de cobrament exigeix factura existent. **No acredita el cobrament de deute encara no facturat**, tot i que reclamar-lo sigui funcionalment permès. Emissió de cobertura nova, documents/custòdia i notificació posterior són dependències que s'han de seguir pel circuit fiscal corresponent, no afegir una factura fictícia des de la reclamació.

## 4. Fitxers i procedència: consolidar no és copiar

| Fitxer / família necessària | Classificació al tall / en aquest lot |
|---|---|
| `sif/src/Service/DebtClaimPolicy.php` | **Adaptat** des del canònic, blob `845636590b29500940a0736851d41f9d3e1d1ade` → `90689e0717b8ece34dc2b1ecb53e89414f667373`. No s'ha restaurat una còpia legacy. |
| `sif/src/Domain/StrictMoneyCents.php` | **Ja consolidat**, `672e608abc8c76f6a9976e33a1d227776bab649f`; reutilitzat sense canvis. |
| `sif/src/Exception/SifException.php`, `sif/src/autoload.php`, `sif/tests/Support/Assert.php`, `sif/tests/Unit/DebtClaimPolicyTest.php`, `sif/tests/run-uc012-policy-offline.php` | **Ja consolidats**, copies locals byte exactes verificades i executades; hashes a l'evidència. No es dupliquen. |
| `sif/tests/Contract/uc012-debt-policy-context-no-db.php`, `sif/tests/run-uc012-policy-context-no-db.sh` | **Nous/adaptats al contracte canònic**, regressions executables i runner acotat d'aquest lot. |
| `DebtClaimLifecycleService.php`, `DebtClaimCaseRepository.php`, `DebtClaimNotificationService.php` | **Ja consolidats com a components** per #821, no circuit activat. Blobs revisats `0d7807aa8d8b4fd27be88173a2589645ee41a099`, `5db8567baa594a9f7f7e3b0a277ca419440b00f4`, `edc99440e4512b122be37498c5e639caa8d40c1f`. Sense canvis en aquest lot. |
| `sif/public/api/debt-claims/manage.php`, `sif/public/api/claim-payments/register.php` | **Adaptats/bloquejats** a main: `e5dcb133a8fb2637589ca10c7ca137ac1afec6b5`, `333cdf18caf958ebac647332b0adf0c53a006aec`. No promocionar una versió anterior per saltar 503. |
| `sif/src/Service/ClaimPaymentBalanceGuard.php` | **Ja consolidat**, `9ce93f599d01c81b05032716e0ecec99b9e98e66`; es preserven imports exactes. No acredita per si sol fons multiinscripció. |
| Guard de mutació #393 | **Substituït en la funció de seguretat** pel guard canònic de fase fixa; helpers de sessió de la font no estan absorbits. Adaptació del consumidor pendent, no equivalència funcional íntegra. |
| Sis writers de la taula 3.1 | **Pendents de promoció adaptada**, absents de la destinació canònica; primer writer contrastat byte a byte amb original/main/font393. |
| `ClaimLegacyMutationExecutor.php`, `ClaimLegacyMutationLifecycle.php`, `SifInternalDebtClaimClient.php`, canvis a `Intranet.php` i `Template.php` de font393 | **Pendents de determinar/reconciliar**; inventariats al manifest #821 i #705/#717, no qualificats com a absència de desenvolupament. No es copien sense dependències, sessió actual, autoria, dades i outbox. |
| Quatre pantalles/JS de la taula 3.1 i `js/claim-legacy-mutation.js` | **Pendents de promoció/revalidació de consumidors** segons font393; ús efectiu de JS/minificats, includes i AJAX encara no acreditat en navegador. No es dona per executable el circuit pel fet de tenir helpers purs. |
| Migracions de claim/cancel·lació i esquema antic #140 | **Consolidació física pendent de determinar**. Fonts amb `UUID_CLAIM/STATUS/VERSION_NO` i `UUID_CASE/STATE/LOCK_VERSION` no són intercanviables. Cap segona migració equivalent ni SQL aplicat. |
| Històric `font393/` i dossiers 00–09 | **Conservats**, no promoció automàtica. Estat d'integració antic SUPERAT PER aquest document; altres continguts no revalidats íntegrament. |

La discrepància amb l'origen no es considera un defecte per si mateixa. La prova concreta d'incompatibilitat de signatures justifica no copiar els adapters, mentre que el guard nou, el ledger actual i el replay s'han de preservar.

## 5. Defecte corregit i proves executades

Amb context vàlid de dates/estat però sense `pending_amount` o amb null, la política original autoritzava avisos en les quatre fases. També acceptava alguns tipus monetaris coercibles i produïa TypeError/Error amb altres valors en lloc de 422. El contracte nou, executat contra la còpia exacta original, dona **65 PASS / 32 FAIL**.

Correcció: saldo absent/null → `POLICY_CONTEXT_MISSING`; saldo zero/negatiu → `NO_OUTSTANDING_DEBT`; validació de tipus i parser `StrictMoneyCents` compartit, amb excepció 422 per import malformat. Es manté la representació exacta de cèntims, coma decimal compatible i límit de 15 dígits del parser existent.

**Límit important:** les proves de tipus són del contracte directe de la política. `DebtClaimLifecycleService` normalitza camps abans de cridar-la; no es presenta aquest canvi com una validació HTTP tipada completa ni com una lectura autoritativa de deute. Aquestes dues tasques continuen pendents.

Ordre reproduïble des de l'arrel:

```bash
bash -n sif/tests/run-uc012-policy-context-no-db.sh
bash sif/tests/run-uc012-policy-context-no-db.sh
```

PHP **8.4.24 CLI, enters de 64 bits**, sense drivers PDO. S'han materialitzat només les fonts necessàries i comprovat el seu Git blob SHA contra les lectures de main; no s'ha simulat una suite de servei amb una reimplementació de la política.

| Verificació executada | Resultat |
|---|---|
| Nou contracte contra Policy original | **FAIL reproduït**: 65 PASS, 32 FAIL; exit 1 |
| Mateix contracte contra Policy corregida | **PASS**: 97/97, exit 0 |
| Suite existent `DebtClaimPolicyTest` | **PASS**: 7/7 |
| `php -l` sobre les 8 fonts del runner | **PASS** |
| `bash -n` del runner | **PASS** |
| Servei/repositori, MySQL, dues connexions, HTTP/navegador, SMTP, PDF/AEAT | **NO EXECUTAT en aquest lot** |

[Evidència versionada amb hashes, ordres i extractes de sortida](../../05-proves-i-evidencies/2026-10-14-uc012-policy-context.log). Les 102 comprovacions del dossier #821 són evidència històrica del seu lot, no execucions noves d'aquesta auditoria. Tampoc els PASS antics de JS/guard/replay es recompten ara.

## 6. Pendents separats i acceptació

### A. Codi, decisions i dependències

1. **Canal UC-012:** adaptar els sis writers amb sessió actual, fase fixa, rols, CSRF, HMAC i retorn JSON; resoldre executor/client/context i JS de lot. Dependència #705/#717. No publicar només wrappers 503 ni restaurar mutadors antics com a funcionalitat completa.
2. **Deute autoritatiu:** context de saldo/pagador/pròrroga al servidor, revalidació abans de reclamar/enviar, prova de curs pagat entre prepare i delivery. Fitxers `DebtClaimLifecycleService::prepareNotice/claimNotificationDelivery` i adapters pendents. La correcció de política no fa aquesta lectura.
3. **Cobertura/fons:** deute no facturat, diverses factures d'una inscripció i factura compartida no s'han de resoldre amb el saldo d'una sola factura; mantenir assignació a línia/inscripció/pagador. UC-024, fraccionament, #705/#717 i deltes #738/#751 preservats. No es declara absent tot el cobrament existent.
4. **Notificació:** contracte UC-012 amb destinatari resolt, plantilles, prova de lliurament, estat APPLIED coherent i recuperació d'acceptació ambigua. #841 és front compartit de transport però exclou aquestes plantilles: ampliar coordinadament, no crear transport competidor ni donar-lo per integrat. Fitxers de #841 intactes.
5. **UC-096 i altres decisions:** resolució real de pròrrogues; política de deute parcial segons fase i excepcions fiscals quan pertoquin. No es canvien silenciosament en aquesta correcció. Baixa acadèmica, assumpció escolar i panell/intranet completa són recorreguts separats, no bloquejos automàtics de tot P1.
6. **Fonts històriques:** conservar #140/#174/#393 i justificar deltes recuperats/substituïts encara pendents. Els 21 adapters legacy del manifest no s'han absorbit en aquest lot.

### B. Configuració, dades i proves d'entorn posteriors

Verificar l'esquema físic efectiu UC-012/outbox, permisos i compatibilitat de migracions sense inferir BD buida a partir de notes antigues. No s'ha consultat ni alterat el dump poblat del 13/10; sincronització de dades noves i migració històrica són qüestions diferents.

Verificar pins INTRANET/WEB/PAY del mateix entorn, claus privades/HMAC, rols i configuració externa. `sif_test` no autoritza connectar amb legacy productiu. Les fixtures locals no són noves BDs TEST oficials.

Executar posteriorment MySQL amb dues connexions, replay/cross-case, cobrament confirmat amb projecció fallida i sense duplicar CHARGE, pagament entre prepare/send, pròrroga sobrevinguda, recàrrega/doble clic/token caducat, errors HTTP/JSON, SMTP acceptat amb caiguda posterior, comprovació documental quan existeixi factura i evidència E2E. Els escenaris són **pendents**, no resultats.

**Acceptació del lot:** revisió del diff acotat i regressions locals PASS. **Acceptació de la UC:** continua pendent; no es retira cap 503 ni s'aprova PRE/PROD. Les proves d'entorn ajornades no s'executen per aquesta publicació.
