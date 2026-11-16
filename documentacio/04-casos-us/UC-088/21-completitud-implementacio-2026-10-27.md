# UC-088/21 — Implementació completa del circuit per receptor

**Data:** 27/10/2026. **Base:** `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`, preservant els canvis del dossier18. **Encàrrec:** [DEC-UC088-IMPLEMENTACIO-2026-10-27-01](../../../00-control/01-governanca/DEC-UC088-IMPLEMENTACIO-2026-10-27-01.md). Es completa el desenvolupament actiu PACK/GRUP educatiu amb NIF; l'activació, el hosting i la qualificació fiscal de casos especials són estats separats.

## Cobertura executable

| Necessitat | Implementació |
| --- | --- |
| Família autoritativa | `LegacyPackSnapshotRepository::loadCommercialByIdpag` i equivalent GRUP llegeixen el servidor sense inventar un rebut. `SharedRecipientCommercialStager` conserva preu, descompte, curs/edició i matrícula, reutilitzant l'operació sense convertir participants en receptors |
| Saldos i cobertura | `SharedRecipientScopeRepository` llegeix sota locks parts, bindings, factures, links quantitatius, assignacions, fons, titularitat i evidència bancària. Reconcilia factures multilínia sense repartir imports per heurística |
| Receptor seleccionat | `SharedRecipientPartyBindingService` persisteix només les matrícules confirmades pel checkout autenticat, separadament dels participants/pagadors. Les altres poden quedar sense receptor |
| Intents independents | `SharedRecipientPaymentIntentService` revalida selecció, import i scope hash, fa el preflight fiscal i reserva una petició durable. Cada petició nova té UUID_INTENT/DS_ORDER propis; una equivalent reutilitza els originals |
| Liquidació atòmica | `RecipientScopedReceiptSettlementService`, delegat d'`InvoiceService`, commet F1 quan cal, links nets, CHARGE, assignacions, fons, titularitat, auditoria, PDF/outbox i resultat durable en una transacció |
| Cobertura prèvia | Routing per línia/receptor: saldo de factures ja emeses abans de nova cobertura; admet rebut mixt contra factura antiga i nova sense duplicació |
| Cèntims i descomptes | Reutilitza `SharedInstallmentFiscalLineBuilder` i els planificadors existents, amb origen/text congelats i repartiment acumulatiu exacte de cada fracció |
| Callback i concurrència | MAC Redsys i custòdia originals, protocol explícit `UC088_V1`, mutex DS_ORDER fins al commit i lock de l'operació. Els writers antics continuen rebutjant selectors nous |
| Notificació/document | Outbox i composer existents ampliats amb receptor del snapshot SIF i només factures d'aquell cobrament; sense fallback al primer alumne o responsable |
| Estat i recuperació | Consulta de font/IDPAG/intent/ordre exactes, retorn opac i recuperació postcommit. SETTLED reconciliat acredita cobrament encara que resti projecció; cap error posterior repeteix factura o CHARGE |

La confirmació de qui usa el checkout autenticat és la font operativa del receptor prevista a DEC-UC088. No s'afegeix revisió manual de personal ni es dona valor fiscal al titular de la targeta. La qualificació jurídica de serveis especials/tercers continua PENDENT VALIDACIÓ FISCAL.

## Persistència i procedència

La migració additiva `2026_10_27_000001_add_recipient_scoped_checkout.sql` crea `commercial_operation_line_recipient` (línia, operació, part BILLING_RECIPIENT i consentiment inicial) i `shared_recipient_payment_request` (REQUEST_KEY/hash, operació, receptor, import, intent, ordre i snapshot hash). PENDING → SETTLED afegeix UUID_PAYMENT, resultat i SETTLED_AT amb el mateix commit fiscal/econòmic. No es modifica `PARTICIPANT_PARTY_KEY` ni les migracions anteriors.

El preflight i la liquidació comparteixen contracte/preparació fiscal. Es contrasten terminal, font comercial, caducitat congelada, selecció i hashes originals; el replay no reconstrueix imports o receptor del catàleg actual. Les fonts noves són codi canònic sobre main revisat; no s'han copiat `original/`, `codi-drive/` ni PR obertes en bloc. El manifest PAY incorpora cada dependència nova.

## Frontera WEB/PAY/SIF

| Endpoint POST | Entrada | Sortida |
| --- | --- | --- |
| `/api/redsys/recipient-scope.php` | Font i IDPAG | Família, pendent SIF, UUID_OPERATION i scope hash |
| `/api/redsys/recipient-intent.php` | Font/IDPAG, selecció/import, confirmació fiscal, REQUEST_KEY, scope hash i terminal del backend | Intent nou o identitat original reutilitzada; només PENDING permet formulari bancari |
| `/api/redsys/recipient-status.php` | Font, IDPAG, UUID_INTENT i DS_ORDER | Estat d'aquell cobrament i dels seus documents |

HMAC sobre camí/cos exactes, nonce, rol PAYMENT_CHANNEL, cos limitat, no-store i errors sense informació interna. Els endpoints reconstrueixen la família des del servidor, respectant la propietat UC130; no accepten snapshots, preus, operacions o mapes fiscals del navegador.

PAY conserva tokens PACK/GRUP, CSRF/nonce i clau idempotent. El formulari permet matrícules/import; els receptors aliens del scope resten al servidor. Consentiment i retorn usen sessions separades. El retorn opac no confia en paràmetres bancaris i un resultat no PENDING només obre consulta. Una petició ja intentada es reprèn amb la mateixa clau davant una resposta perduda; la validació criptogràfica del gateway precedeix la reserva SIF.

```mermaid
sequenceDiagram
  participant U as Checkout PAY autenticat
  participant A as API HMAC SIF
  participant O as Operació i ledger SIF
  participant B as Redsys / callback verificat
  participant F as Emissor i cobrament
  participant Q as Outbox i projecció
  U->>A: Consultar família / pendent
  A->>O: Conciliar sota locks
  A-->>U: Scope i hash autoritatius
  U->>A: Confirmar un receptor, selecció i import
  A->>O: Revalidar hash, binding i REQUEST_KEY
  A-->>U: UUID_INTENT i DS_ORDER independents
  U->>B: Pagament concret
  B->>F: Callback signat i custodiat
  F->>O: Revalidar cobertura i petició
  F->>F: Factura quan cal + CHARGE + assignacions + fons
  F->>Q: PDF/outbox/resultat SETTLED amb el mateix commit
  Q->>Q: Projecció posterior dels seleccionats
  U->>A: Consultar aquest intent
  A-->>U: Cobrament i estat documental
```

El replay anterior continua reparable encara que hi hagi una fracció posterior pendent: es comprova el seu graf immutable. Una denegació bancària definitiva només permet una petició nova amb evidència original íntegra, sense contradiccions ni diners registrats. Una expiració sola no prova impagament. Un callback tardà contradictori deriva a revisió i bloqueja noves liquidacions.

## Acceptació i estats

La [evidència consolidada](../../05-proves-i-evidencies/UC-088/2026-10-27-completion-validation.json) registra versions, ordres, resultats, concurrència i hashes de fonts. Els casos inclouen: dos receptors/dos pagaments en un IDPAG, un receptor/una F1 multilínia, fraccions seleccionades, preinvoice i rebut mixt antic/nou, descompte de 20,01 € entre rebuts de 0,01 € i 79,99 €, replays i callbacks dobles/contradictoris, fallades abans/després de commit, concurrència multiprocés i HTTP HMAC en loopback amb worker real i MAC V1 sintètica.

Resultat final amb PHP 8.4.27, MySQL 8.4.13 i Node 24.19.0:

| Grup | Resultat |
| --- | --- |
| 22 runners PHP UC-088 sense BD | 718 comprovacions correctes |
| Checkout WEB/PAY PHP | 69 comprovacions correctes |
| 15 runners JS UC-088 i retorn WEB | 388 controls correctes, inclosos 40 del retorn WEB |
| 7 runners MySQL | 41 mètodes correctes; 3 de concurrència real i 2 HTTP complets |
| Regressió focal de 41 classes | 239 PASS / 70 FAIL; les 70 fallades són idèntiques a la base, sense regressions noves ni canvis de missatge |
| Sintaxi i consistència | 77 PHP, YAML, diff check i 87 hashes de fonts estables correctes |
| Plantilla administrativa de permisos | 8 GRANT nous acceptats amb rols temporals locals, després retirats; no acredita privilegis del hosting |

El conjunt general no es declara verd: la base completa del tall anterior ja tenia 3.271 PASS / 367 FAIL. Aquesta execució compara el conjunt focal i executa tota l'acceptació nova; no repeteix ni certifica totes les altres UC. La prova de JavaScript usa DOM/transport sintètics; els dos recorreguts HTTP exerceixen els formularis i les sessions PHP reals en loopback, sense enviar el formulari de targeta a cap banc extern. Les primeres execucions exploratòries fallides no es compten com a validació final.

Els processos HTTP, BDs sintètiques auxiliars i caches pròpies s'han retirat; la instància MySQL existent torna al seu estat inicial aturat. Els logs locals i les evidències es conserven.

**IMPLEMENTAT LOCALMENT:** circuit actiu complet; les fotografies PARCIAL dels dossiers anteriors queden superades en aquest abast. **PROVAT:** resultats exactes a l'evidència. **FUSIONAT / VERIFICAT AL HOSTING / DESPLEGAT:** no. `SIF_UC088_RECIPIENT_PAYMENTS_ENABLED` roman OFF a les plantilles, exigeix DEV/TEST, la migració i una release WEB/PAY/SIF coherent. Les rutes anteriors conserven el seu comportament amb el flag OFF.

La verificació de Redsys/AEAT/SMTP reals, permisos i hosting forma part de release. Amics, llibres inactius, emissors aliens, IDOtro no autoritzat, rectificacions i ajustos històrics no acreditats mantenen els límits de les seves UC; no es transformen automàticament en un nou cobrament.

## 16/11/2026 · Consolidació visual de facturació

La decisió [DEC-UC088-CONFIRMACIO-ESTILS-COMPARTITS-2026-11-16-01](../../../00-control/01-governanca/DEC-UC088-CONFIRMACIO-ESTILS-COMPARTITS-2026-11-16-01.md) concentra els estils compartits per CURS i receptor PACK/GRUP a `inc/PrismaBillingSharedStyles.php` (WEB i mirall PAY). Els punts d'entrada originals de PACK i GRUP continuen seleccionant el formulari de receptor quan UC-088 està habilitada en DEV/TEST; el codi alternatiu anterior no s'ha retirat perquè la promoció a PRE/PROD no està aprovada. No s'han canviat contractes fiscals ni rebuts. Proves PHP/HTTP/FTP pendents.
