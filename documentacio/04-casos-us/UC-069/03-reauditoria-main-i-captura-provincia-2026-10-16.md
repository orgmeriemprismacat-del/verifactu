# UC-069 — Reauditoria de main i consolidació de la captura fiscal

**Tall:** 16/10/2026. **UC PARCIAL / NO-GO.** Codi candidat a la mateixa PR #944, sense crear un front competidor, fer merge, desplegar, aplicar DDL ni activar flags.

## SHA i límits de la revisió

- `main`: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, reconsultat abans de publicar.
- #944 OPEN/DRAFT: pare del present delta `a428a0ba8a3e5f80c48869791b2dfed68bb4225b`; base històrica `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. No es reutilitzen els PASS anteriors com a prova d'aquesta sessió.
- Dependències rellegides: #852 `0ea489d3a2e9fb3e01a5a84c448eacc77bfa6506`; #871 `a0704acd9bbe533e1d621c8165d2dc0d55d7b4db`; #885 `a86de5f8436742b72bc2bca6dce276a74a80317f`; #945 `a972af8c962757cefe7fb9c64ea16b4cda598467`; #942 `93b0c7a362c98765cf94039ba7b025e217933d10`; #856 `87fd02d5ba85e4db67459a2e6a4fd2c4fe4347a8`. Totes OPEN, no fusionades al tall.
- Llegits AGENTS.md, README del repositori, documentació, SIF i INTRANET, registre/protocol de decisions, plantilla PR i fitxa/UML històrics UC-069. Els arbres recursius dels canals revisats no contenen un AGENTS.md addicional.
- Comparació base de #944 → main: 257 commits, **cap path de runtime de #944 coincident**; el registre de decisions sí coincideix. No s'ha fet rebase/merge: abans d'integrar cal preservar els acords actuals de main i els de #942/#945, afegint només el delta UC-069. Absència de solapament no acredita compatibilitat funcional.

**Abast:** frontera de confirmació/congelació fiscal d'UC-069; recorregut d'operador UC-004 revisat amb més profunditat i fronteres de CURS, PACK, GRUP i REGAL contrastades estàticament. No és auditoria completa de cada cobrament, worker o notificació dependent. main no acredita configuració ni producció.

## Regla i estat integrat/en branca

A main continua documentada DEC-PAY-BILLING-CONFIRM-2026-10-12-01: confirmar fiscalitat abans de pagar, distingir receptor i pagador i no alterar intents congelats. DEC-UC069-CONFIRM-2026-10-16-01 és l'acord funcional documentat **només en #944** que permet una confirmació de comanda equivalent i editable; **SUPERADA PARCIALMENT** l'obligació universal d'una pantalla addicional. Aquest lot no afegeix una aprovació fiscal ni elimina les pantalles PAY integrades.

| Frontera | Implementació observada | Límit real |
| --- | --- | --- |
| INTRANET UC-004 a main | Pàgina i proxy fiscal amb `503` abans de dependències; validador d'IDs i client intern existents | No arriba a emetre des d'aquesta pantalla |
| UC-004 a #944 | Acceptació explícita, fingerprint revalidat, perfil fiscal i auditoria dins del callback transaccional | Només en branca; transport del proxy/client incomplet |
| CURS WEB/PAY a main | `pagina_confirmar_facturacio_automatic.php`, sessió/CSRF/nonce a `CourseBillingConfirmation`; `RedsysCoursePaymentIntentService` exigeix confirmació, congela billing/payer/moment i comprova reús | No és absent; flags i E2E no comprovats. Província ES opcional al validador main; correcció propietat #945 |
| PACK/GRUP a main | Pantalles pròpies i policies amb abast; serveis d'intenció congelen dades segons variant/gates | No implica consentiment individual multireceptor: #856. No certificar totes les vies com a equivalents |
| REGAL a main | Pantalla pròpia; `GiftBillingConfirmationPolicy` afegeix gift_id/import/hash de codi a la política comuna; servei d'intenció captura el snapshot quan correspon | No certifica tots els modes ni l'activació; hereta les dependències postals/identificació |

No s'ha comprovat en aquesta sessió la confirmació fiscal de totes les altres variants del catàleg. No es declara absència global ni completitud perquè existeixi una policy.

## Recorregut UC-004 i recuperació comprovats estàticament

1. **Entrada actual:** `intranet/alumnes-genera-factura-abans-pagar.php` i `ajax/alumnes/sifFacturaAbansPagar.php` retornen 503. El circuit següent és codi candidat darrere d'aquest bloqueig.
2. **Preparació UI:** selecció d'inscripcions i entitat per ID intern, token CSRF i llista d'entitats. La nova captura permet declarar la província fiscal, sense extreure-la de l'alumne o inferir-la del CP. Canviar d'entitat buida la declaració.
3. **Preview:** JSON amb IDs, entitat, observacions i província opcional. El validador INTRANET conserva aquests valors normalitzats. La resposta només es mostra si la generació, selecció, entitat, observacions i província continuen vigents; si hi havia província declarada, la resposta ha de retornar-la amb font `OPERATOR_DECLARED`.
4. **Dependència interrompuda:** el proxy encara usa les signatures antigues de `SifInternalApiClient`. Ni a main ni al HEAD #852 el contracte UC004 revisat incorpora consentiment/província. El validador els retorna després d'aquest delta, però **encara no arriben al cos signat**. No es canvia el client compartit ni es retira el 503.
5. **SIF candidat:** POST → HMAC i rol d'escriptura → `InvoiceBeforePaymentHttpInputValidator` → preparació autoritativa des de WEB/INTRANET → comparació fingerprint. El rol auditat prové del rol que ha passat l'ACL; el navegador no el decideix. Falta acceptació booleana estricta → 422; rol absent → 403; proposta divergent → 409.
6. **Acceptació i emissió:** `InvoiceBeforePaymentFiscalConfirmation` exigeix receptor mínim i, per ES, CP/província/procedència. `InvoiceBeforePaymentService` embolcalla el writer i comprova `assertRecorded` abans del commit. `InvoiceService` executa el callback tant en alta com en reús i en recuperació de clau duplicada. No es modifica aquest servei compartit.
7. **Persistència:** factura/línies/registre/cadena/cobertura i treball PDF al nucli; evidència candidata a `billing_profile_history` versió 1 i exactament un `sif_audit_event` SUCCEEDED amb UUID/hash coincidents. Replay equivalent no afegeix versió ni auditoria; replay històric sense evidència fa 409, sense fabricar acceptació retroactiva. La migració 2026_09_15_000003 declara aquestes taules; **existència física i SQL real no comprovats**.
8. **Documents:** el servei separa fallada de cua documental posterior (`UC004_DOCUMENT_ADAPTER_FAILED`) d'una emissió fiscal ja confirmada; es reintenta la mateixa ordre. El JS conserva polling limitat i descàrrega per UUID/READY; `sifFacturaAbansPagarDocument.php` també conserva 503. No es recuperen PDFs temporals originals. PDF/QR reals no executats.
9. **Notificacions/pagament:** aquest delta no afegeix correu ni CHARGE. No hi ha evidència E2E de consumidor SMTP/outbox des d'aquesta acceptació. AEAT, notificacions i cobrament posterior són dependències del nucli; no atribuir-los PASS.

Errors asíncrons antics no esborren una preview nova. Un input material invalida de seguida el checkbox/snapshot; confirmar amb província canviada sol·licita nova preview. Els errors d'identitat, dades, cobertura o evidència no autoritzen un writer fiscal legacy. Les vies CLI i l'emissor central directe mantenen els límits descrits al dossier 01.

## Consolidació i procedència per fitxer

El [manifest](../../05-proves-i-evidencies/UC-069/2026-10-16-reauditoria-fonts.json) fixa blobs, paths i classificació individual de tots els fitxers SIF/INTRANET de #944 al tall, amb els homòlegs trobats. No s'han modificat `original/` ni `codi-drive/`.

| Fitxer/grup | Classificació i contrast |
| --- | --- |
| `intranet/js/alumnes-genera-factura-abans-pagar.js` | **Adaptat** sobre main + #944. codi-drive `b801e84…` no té confirmació UC-069 ni les millores actuals de polling/rutes relatives; original `7ed2f0a…` envia empresa/imports a un generador fiscal legacy. Preservades les millores modernes; no copiar l'origen |
| `SifUc004IssueRequestValidator.php` | **Adaptat**, sense homòleg a codi-drive/original. Ara retorna consentiment verificat i província opcional normalitzada; abans els perdia |
| Proxy `sifFacturaAbansPagar.php` | **Ja consolidat/adaptat a main**, amb IDs estrictes, classes de sessió i gate 503 que no ofereix la còpia codi-drive `11bd886…`. Adaptació final al client signat **pendent** de #852 |
| Pàgina `alumnes-genera-factura-abans-pagar.php` | **Ja consolidada**, porta 503 respecte de codi-drive `e3cc579…`. No promocionar la còpia per eliminar el bloqueig |
| Serveis/repositori UC-069 i gates de #944 | **Adaptats/nous en branca**, no són fitxers SIF pendents de copiar de codi-drive; integració pendent. Core main preservat |
| `SifInternalApiClient.php`, `InvoiceService.php`, assembler monetari | **Ja consolidats per funcions existents; adaptació pendent** dels fronts #852/#871. No substituir-los per versions històriques |
| Generador original `generaFacturaElectronica_Factures.php` | **Substituït**, no existeix al canal canònic main consultat. #871 tracta la retirada amb tombstone; no restaurar l'original `350ab3d…` |
| Confirmadors WEB/PAY | **Ja consolidats/adaptats** per variant a main; canvis postals/identificació/multireceptor en #945/#942/#856. No duplicats aquí |
| Fitxa/UML històrics UC-069 | **Pendents de promoció** íntegra; revalidats només els requisits d'acceptació, immutabilitat i traça aplicables. Aquest dossier conserva les referències i no avala totes les etiquetes històriques |

## Delta executiu i proves d'aquesta sessió

**Reparat en aquesta continuació de #944:** captura de província a UI; reset en canvi d'entitat; invalidació immediata; enviament de la mateixa declaració en preview/confirm; contrast de resposta/procedència; retorn del consentiment i província al validador tipat; runner JavaScript executable i workflow ampliat.

**Regressió reproduïda abans de corregir:** el nou runner contra el JS exacte de #944 `a428a0b` falla amb `actual=undefined`, `expected=Girona` en el POST de preview. Després del delta passa. No és una prova HTTP real.

| Verificació executada | Resultat i límit |
| --- | --- |
| Sis runners SIF `run-uc069-*-no-db.php` | **66 PASS / 0 FAIL**, PHP 8.3.6 amb mbstring. Preparació i persistència amb dobles; no MySQL |
| `intranet/tests/test-uc004-issue-request-validator.php` | **67 PASS / 0 FAIL**; contracte pur i comprovacions de wiring, sense xarxa |
| `intranet/tests/test-uc069-preview-runtime.cjs` | **12 PASS / 0 FAIL**, Node 24.19.0. Executa funcions i handlers reals amb dobles jQuery/selecció; no DOM real |
| `test-uc069-preview-boundary.cjs` | **12 comprovacions estàtiques PASS**, separades dels casos executius |
| Lint PHP / parse JS | **31 PHP PASS**, JS i runner CJS parse PASS |
| MySQL8, dues sessions/locks, HTTP sessió-CSRF-HMAC, navegador/CSP, Redsys, XML/AEAT, PDF/QR, SMTP, hosting | **NO EXECUTAT**; verificacions d'entorn ajornades, cap migració ni connexió de negoci |

[Resultats i hashes dels executants](../../05-proves-i-evidencies/UC-069/2026-10-16-reauditoria-execucio.json). Fonts selectives descarregades i contrastades amb Git blob; no checkout complet ni PHPUnit integral. Les dependències no modificades utilitzades pels runners coincideixen entre main i el HEAD pare de #944. No s'atribueix PASS a la CI remota en aquesta sessió.

## Pendents concrets abans de donar per complet el recorregut

1. **#852, client compartit:** transportar `billing_province` en preview/confirm i `confirmed_fiscal_snapshot === true` només després de validació local de confirm. Adaptar llavors les dues crides del proxy sense inventar defaults d'acceptació; provar el cos exacte inclòs en HMAC i el receptor SIF. No executar mentre continuï el desacord.
2. **#871, imports:** preservar la precisió de l'assembler UC-004. Aquest lot no certifica els totals de dades reals ni repeteix aquell front.
3. **#942/#945, receptor:** identificació NIF/IDOtro i dades mínimes; el lector UC-004 actual encara fixa ES i no captura `id_type/id_country`. No certificar receptor estranger ni reinterpretar document del participant com a document d'entitat. Fiscalitat específica pendent de validació.
4. **#885/#856 i altres callers:** equivalència de confirmació WEB i congelació multireceptor, intents en vol i emissió directa UC-001. El guard d'UC-004 no cobreix tot `InvoiceService`.
5. **Integració documental:** reconciliar l'entrada de registre de decisions compartida, mantenint història i SUPERADA PARCIALMENT. Cap modificació competidora del registre en aquest delta.
6. **Configuració/dades/entorn posteriors:** confirmar esquema/índexs i transaccions MySQL8, fonts fiscals reals, mapes WEB/PAY del mateix entorn, sessió/CSRF, clau/path HMAC, ACL i jobs. Després executar nominal, replay, doble clic, canvi de receptor/província/import, dos operadors, fallada d'auditoria/rollback i recuperació documental. No repetir imports ni activar flags com a conseqüència d'aquest informe.

**Lliurament:** codi i documentació publicables a #944; provats parcialment, no integrats, no verificats en entorn ni desplegats. **UC-069 no acabada.**
