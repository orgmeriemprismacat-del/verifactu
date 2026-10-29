# UC-019 / UC-019a / UC-019b · Registre de proves ajornades

**Data de l'auditoria:** 17/10/2026. **Codi revisat:** `main@b34fd91cb226e69cd621e8b52eb0a2aaa853eeb0`, [merge selectiu #1076](https://github.com/orgmeriemprismacat-del/verifactu/pull/1076) `013171efcc02ba0974211900107cf104375399a1`. **Implementació de codi:** integrada a main, per l'abast canònic actual de desenvolupament. **Objectiu d'aquest fitxer:** tenir les proves organitzades per a després de publicar i configurar el codi, sense confondre-les amb feina funcional pendent d'escriure.

**REGLA D'ESTAT:** qualsevol check d'aquesta llista és una **prova PENDENT**, no «implementació parcial». Només si el check revela un defecte reproduïble s'obre una correcció de codi amb fitxer, entrada, resultat esperat i prova. No marcar cap PASS d'aquesta matriu mentre no s'hagi executat. Cap migració/FTP/flag/cobrament/SMTP o petició AEAT s'executa per aquesta anotació.

## 1. Suites offline de codi — després de tenir un checkout executable del SHA real

- [ ] `php -l` de les classes, AJAX, PAY i runners UC019 que consten a `sif/scripts/preflight-uc019-integration-offline.cjs`; comprovar PHP 8.4 i dependències d'autoload.
- [ ] `node sif/scripts/preflight-uc019-integration-offline.cjs` amb entorn de proves, **sense** claus reals ni accés de BD. Inclou 15 runners PHP, 4 tests Node i lints; guardar SHA, versions, codi de sortida, stdout/stderr.
- [ ] `node sif/scripts/preflight-uc019-functional-code.cjs`: considerar `code_ready=true` només si tots els hooks i manifest existeixen. Aquest preflight sempre retorna `operational_go=false` i pot sortir amb codi 3; **no confondre amb test fallat**.
- [ ] Regressions UC106/107 (IDPAG únic, alta sota lock, rollback), UC014 (confirmació fiscal, saldo, DS_ORDER i reintents), UC020 (AP ordinari no canviat), UC116 (tipus documentals 5–8), UC023 (fraccions i factures) sobre el checkout conjunt.
- [ ] Repetir GitHub Actions de la [PR #1076](https://github.com/orgmeriemprismacat-del/verifactu/pull/1076): els jobs de l'auditoria anterior van registrar `completed/failure` **sense cap step** i els logs no es van poder recuperar; no imputar-los a fallada del codi.

## 2. Estructures i bases de dades — només després d'autoritzar el pas DEV

- [ ] Inspecció **read-only** dels esquemes físics `web_dev/sif_dev/intra_dev` a l'host correcte, sense consultar ni alterar PROD. Verificar claus `IDPAG`, `ID_INSC`, serialització de la decisió, tipus i collations.
- [ ] Verificar prèviament i aplicar **només amb autorització separada** les migracions WEB: `2026_10_17_uc019_affiliate_enrollment_price_snapshot.sql`, `2026_10_16_usoc_secretary_denial_offer.sql` i dependències de cita finançada/journal ja preparades. Les taules `inscripcions/curs/preu/descomptes` que participa el freeze han de ser InnoDB; no forçar canvis sobre dades reals.
- [ ] Comprovar `INSERT` immutable del preu afiliat en la mateixa transacció UC107, `UNIQUE(ID_INSC)`, `UNIQUE(IDPAG)`, els triggers anti UPDATE/DELETE, grants WEB insert-only i PAY/SIF select-only. **No backfill des del catàleg actual** dels històrics sense prova.
- [ ] Prova de dues sessions MySQL: dos clics/dues altes, canvi concurrent de `preu.IMPORT` o `descomptes.PREU`, error després d'INSERT i rollback complet de matrícula + quote + recibo; cap preu posterior reescriu una còpia congelada.
- [ ] Reintents de secretaria en el tall `REQUESTED → WEB COMMIT → SIF COMMITTED`, recuperació amb el mateix requestId, doble actor i decisió discrepant; provar que no es creen dos avisos, cobraments o factures.

## 3. WEB, secretaria i accés PAY en DEV

- [ ] Recórrer afiliació `AFFILIATE_DISCOUNT`: alta, verificació amb secretaria, `VALID_DESC=1`, preu WEB immutable i un pagador alumne; zero deute USOC.
- [ ] Recórrer finançament `ENTITY_FINANCING`: quote contractual específica per curs/edició, model explícit i import d'alumne (10 € segons contracte), import USOC independent; mai barrejar amb afiliació ordinària.
- [ ] Denegació tant d'afiliació com de finançament: `VALID_DESC=2`, mateix `ID_INSC/IDPAG`, oferta **ordinària target0** o **Alumne PrisMa target1**, import íntegre alumne i USOC `0.00`; manca/ambigüitat del preu o journal → 409, sense intents.
- [ ] Sessió real, rol, CSRF, HMAC, host i context WEB/SIF; comprovar prohibició d'accedir a matrícula aliena, `usoc2` expirat/alterat/amb model canviat, domini erroni, antigues URL v1 i tokens llegats. El token d'accés no és autorització de cobrament.
- [ ] Confirmació expressa del preu alternatiu: checkbox obligatori, `CourseBillingConfirmation` lligada a target, requestId i total; canviar import/edició/requestId invalida el nonce anterior.
- [ ] Outbox + SMTP **només en bústia QA autoritzada**: PENDING/SENDING/SENT, timeout després del claim, recuperació sense reenvia automàticament un missatge ambigu, cap PII/token en outbox, destinatari correcte.

## 4. SIF, cobrament i facturació

- [ ] Redsys sandbox: import alumne exacte, terminal, `DS_ORDER` immutable, callback signat, doble callback, webhook retardat, reintent bancari, timeout, contracàrrec i referència a la matrícula única.
- [ ] Validar que un cas `TIPUS_DESC=4` pendent o desestimat no crea un intent, una factura o un deute USOC; els descomptes documentals tipus 5–8 continuen bloquejats fins aprovació explícita.
- [ ] Pagament fraccionat AP després de denegació sense duplicar intents/factures; bloquejar factures emeses prèviament sense conciliació, i reassignar cobrament a factura ja emesa quan correspongui.
- [ ] Factura de l'alumne i eventual factura a USOC lligades al mateix cas financer, pagaments independents, totals base/descompte/net a cèntim exacte, custòdia PDF/QR i control d'emissió AEAT; **tractament fiscal multireceptor pendent de validació quan pertoqui**.
- [ ] Repetir les mateixes proves funcionals a PRE quan la direcció autoritzi el cutover i l'entorn disposi de l'esquema i les credencials pròpies; després, GO operatiu específic per a PROD. Cap prova en dades productives sense autorització.

## 5. Punt de tall NO CONFONDRE amb una prova

Les peces de secretaria i `usoc2` actuals són **expressament DEV-only** per la decisió `DEC-UC019-SECRETARIA-DEV-2026-10-16-01`: l'API de gestió, el token `UsocPaymentHandoffToken::context()`, el guard `Uc019DeniedWebOfferGuard::assertDevSifRoute()` i `UsocSecretaryPaymentAccessService` (URL `pay-dev.prisma.cat`) no obren PRE/PROD. **Habilitar altres entorns és un canvi de cutover i configuració/codi futur que exigeix decisió/autoria separada; no és un test que pugui sortir PASS simplement quan es publiqui el merge**. Això no es presenta com un defecte pendent del recorregut DEV implementat.

## Resultat de l'auditoria actual

- **CODI UC019 en l'abast aprovat DEV:** **IMPLEMENTAT A MAIN** (PR #1076).
- **PROVES DE LA MATRIU:** **PENDENTS D'EXECUCIÓ**; no són condició per descriure el codi com a escrit.
- **CUTOVER PRE/PROD / DDL / flags / desplegament:** **NO EXECUTATS**.
- **Línia de base canònica:** el fitxer `documentacio/04-casos-us/UC-019/README.md` i el dossier d'implementació `2026-10-17-tancament-implementacio-separat-validacio.md`.
