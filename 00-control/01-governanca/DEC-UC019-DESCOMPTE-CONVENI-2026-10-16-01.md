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
