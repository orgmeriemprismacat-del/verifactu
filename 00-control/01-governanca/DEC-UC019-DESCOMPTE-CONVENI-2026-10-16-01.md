# DEC-UC019-DESCOMPTE-CONVENI-2026-10-16-01 · Descompte real als cursos finançats per USOC

**Aprovació funcional:** confirmació expressa de la responsable del projecte el 16/10/2026, en l'auditoria UC-019/019a/019b: els cursos presentats per a USOC també tenen un descompte. En aquesta conversa també confirma que l'alumne aporta 10 € i l'entitat assumeix la resta del **preu descomptat**.  
**Estat:** ACORDADA en el model comercial; **PENDENT VALIDACIÓ FISCAL** del conveni/factures; **NO-GO** de cobrament fins a disposar de preu contractual autoritatiu.  
**Abast:** UC-019, UC-019a (pota alumne), UC-019b (pota entitat), UC-023, WEB → PAY/SIF → Redsys/facturació i dependències de UC-013. No substitueix la validació separada d'afiliació ordinària.

## Regla exacta

1. **Afiliació ordinària USOC:** `AFFILIATE_DISCOUNT`: alumne paga `preu base − descompte afiliació`; l'entitat no adquireix cap deute per aquest sol fet. No crea `USOC_ENTITAT`.
2. **Curs personalitzat presentat per a USOC:** `ENTITY_FINANCING`: a més del finançament hi ha **un descompte comercial sobre el curs**. `preu original − descompte comercial = preu contractual`. D'aquest net l'alumne aporta **10,00 €** segons el conveni informat i **USOC assumeix la resta**. Els imports no es poden deduir exclusivament de `TIPUS_DESC=4`.
3. Per a l'exemple **no vinculant** `100 − 20 = 80 = 10 + 70`. El descompte real, la quantia del conveni, la seva vigència i el preu per edició **no** s'han acreditat en cap font de dades verificada: no hardcodejar 20 €, no convertir la diferència de pagadors en descompte fictici i no derivar el preu de la tarifa d'afiliació ordinària sense una clàusula contractual.
4. La doble obligació comercial no prova per si sola les obligacions de facturació i els destinataris legals: mantenir l'acceptació fiscal separada. Mai duplicar cobertura o cobrar els 20 € de l'exemple com a deute.

**SUPERADA PARCIALMENT per aquesta decisió:** la lectura econòmica sense descompte comercial dels exemples de cursos personalitzats de `documentacio/04-casos-us/UC-023/2026-10-11-descomptes-linies-i-financament-usoc.md` i la semàntica de `LegacyUsocPriceSnapshotResolver.php` que assignava `discount_amount=0.00` per regla general. Es conserva aquell històric: segueixen vigents la separació afiliació/finançament, la prohibició de descompte fictici equivalent a quota USOC i la precaució fiscal.

## Implementació i procedència

- Branca de desenvolupament **#938** (no integrada a main): `UsocFundedCourseAmounts` usa cèntims exactes; `LegacyUsocPriceSnapshotResolver` exigeix `usoc_approved_terms` llegits per servidor amb `source=WEB_USOC_CONTRACT`, `contract_ref`, `price_id`, descompte/preu contractual/aportació alumne. La mera cadena `source` no demostra cap autorització: només és admissible un lector WEB autenticat i verificat; **aquest lector de termes encara no existeix**. Sense aquests termes, 409 abans de crear intenció/factura. No és un flag d'activació.
- `LegacyCourseSnapshotRepository` recupera `USOC_PAYMENT_MODEL` en una consulta WEB addicional només per `TIPUS_DESC=4`; absència de migració o classificació i conflicte `ENTITY_FINANCING`/entitat → 409. Conserva la precisió monetària del `main` revisat.
- `LegacyUsocInvoicePayloadBuilder` reconcilia `base − descompte comercial = alumne + entitat` sense repetir el descompte al total de cadascuna de les dues factures. `RedsysCoursePaymentIntentService` congela en snapshot els termes i el descompte (no els rep del navegador).
- #900 (OPEN) és propietària de `web/ajax/enviarInscripcio.php`, `web/ajax/enviarInscripcioAfiliat.php` i `web/database/migrations/2026_10_15_usoc_payment_model.sql`. No reimplementar; no assumir que és a main ni aplicar-la.
- Els fitxers de `original/` i `codi-drive/` romanen intactes; #906/#907/#902/#708 continuen independents.

## Requisits pendents sense inferència

Identificar el **document/conveni i preu net aprovat** per curs/edició, versió, període de vigència, titular autoritzat, persistència WEB immutable de base/descompte/net/alumne/entitat i un lector SELECT-only de PAY amb control d'entorn i permisos. No omplir `usoc_approved_terms` des de POST o frontend, ni modificar factures històriques. Validar el patró fiscal de la factura/nota de descompte (inclòs desglossament si s'exigeix), idempotència, imports i proves MySQL/Redsys/PDF/AEAT abans de GO.

**Traça de registre:** decisió formal íntegra en aquest fitxer i dossier UC-019 del mateix PR. `registre-decisions.md` està també modificat per la PR oberta #900; la referència al registre global s'ha de reconciliar sense sobreescriure aquesta branca concurrent abans d'integrar. No declarar la decisió disponible a main fins fusionar una versió reconciliada.

**Proves d'aquest tall:** 12 PASS / 0 FAIL del càlcul pur amb hash Git coincident; 16 PASS / 0 FAIL del resolver contra PDO simulat i blob Git coincident, amb classe de model stub. Proves natives del constructor complet, repositori WEB, HTTP/ACL, MySQL, concurrència, factures, Redsys i CI: **NO EXECUTADES**.

## Addenda tècnica 16/10/2026 · pressupost aprovat a WEB, sense executar cap DDL

**Proposta implementada en DRAFT #938, sense aprovació de desplegament ni dades contractuals importades:** `web/database/migrations/2026_10_16_usoc_enrollment_contract_quote.sql` defineix la taula WEB `usoc_enrollment_contract_quote`, una única cotització immutable per inscripció, i una taula separada de revocacions append-only. Inclou referència de conveni i d'aprovació, preu base, descompte comercial, preu contractual, 10 € de l'alumne i resta USOC; constraints de suma exacta, no seeds. **El model físic és candidat tècnic, no migració executada ni validada a MySQL.** Necessita revisió d'esquema, permisos, responsable d'aprovar imports, font documental i procés de rectificació/renovació d'acords.

**Lectors implementats a branca:** `UsocWebEnrollmentClassificationReader` (dada WEB `USOC_PAYMENT_MODEL`, dependent de #900), `UsocApprovedContractQuoteReader` (SELECT-only del pressupost immutable i revocació), i `UsocAffiliateDiscountSnapshotReader` (per afiliació ordinària, des de tarifa WEB `preu`/`descomptes` activa i `A_PAGAR`). El segon no crea deute d'entitat, el primer només s'aplica a `ENTITY_FINANCING`. Sense taula, sense aprovació, imports incompatibles, quota revocada/caducada o classificació desconeguda: **409 abans d'emetre/cobrar**. El caller no pot completar els termes contractuals a partir de camps del navegador.

**SIF:** les vies de Redsys i d'emissió de l'alumne validen el snapshot congelat abans d'efectes fiscals. `LegacyUsocSnapshotRepository` revalida la mateixa cotització abans de crear la factura d'UC-019b, compara imports amb el `usoc_financing_case` del SIF en el seu caller, i elimina conversions float pròpies. `UsocCommercialStager` guarda la **mateixa** cotització original/descompte/net en ambdues operacions comercials, sense descomptar-la dues vegades a les factures de 10 i resta, i compara reintents en cèntims exactes.

**Dependència fiscal:** dues operacions comercials/dues potes no impliquen necessàriament dos destinataris fiscals en qualsevol conveni. La classificació fiscal del descompte als documents (línia negativa o distribució/nota contractual) és pendent de validació. No reformar factures ja emeses automàticament.

**Pendents explícits de codi i operació:** #900 és propietària del writer i la migració `USOC_PAYMENT_MODEL`; #867 propietària del cas econòmic i servei d'emissió d'entitat; #968 bloqueja l'API genèrica d'intents; #906/#907 i #708 conserven la validació d'afiliació. El circuit automàtic d'UC-019b després que la vigència d'un pressupost acabi o sigui revocat requereix una política de reconciliació del snapshot emès abans de permetre un cobrament posterior. No anul·lar un deute ja nascut pel sol fet que el pressupost hagi caducat.

**Estats independents:** DOCUMENTAT/IMPLEMENTAT **en branca**; proves locals purs parcials; migració SQL **NO EXECUTADA**; dades del conveni **NO CARREGADES**; MySQL i facturació E2E **NO EXECUTADES**; main/integració **NO**; PRE/PROD **NO**. Aquesta addenda no declara acabada la UC.
