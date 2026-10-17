# UC-117 — Consolidació neta sobre main (17/10/2026)

**Branca candidata:** `integration/uc117-main-clean-20261017`. **Main exacte de base:** `999286dba23351ee60692858e8bd337fc643520b` (arbre `9fd2caa008cdc5f902a46f1f1a637d2f857496f5`). **Font:** [PR #1113](https://github.com/orgmeriemprismacat-del/verifactu/pull/1113), `994d37be3e651a6b43b63577878f6a241875cfcc`. **Estat:** GIFT/preview implementats només en branca; UC020c/d ja a main; UC117 global **PARCIAL / NO-GO**. Sense merge, desplegament, migracions, FTP o flags.

## Codi, procedència i canvis
Branca nascuda directament del commit de main. Traslladats **53 fitxers nous propis d'UC117**, **10 fitxers GIFT/preview/tests adaptats**, i `sif/config/pay-domain-deployment.json` recompost des de main. Altres **12 fitxers divergents** (especialment UC106) i **6 fitxers exclusius de main** preservats byte per byte; no reintroduïts antics writers WEB, UC020cd ni cap via fiscal retirada. El registre [JSON de fonts i SHA](../../05-proves-i-evidencies/UC-117/2026-10-17-candidata-main-neta-procedencia.json) identifica cada origen. `original/` i `codi-drive/` no s'han modificat.

## Recorregut comprovat estàticament
- **WEB / previsualització:** `web/ajax/obtenirDadesPromo.php` fa POST i omet DNI de resposta; `web/ajax/obtenirCodisPromo.php` verifica `trobades` per curs. `PersonalPromotionPreview` permet `ACUM=1` en consulta d'un codi, sense autoritzar consum/acumulació per si sola.
- **Matrícula UC020c/d a main:** `CourseRegistrationPromotionGuard`, `CoursePromotionSequentialQuote` i `enviarInscripcio.php` decideixen import i titular al servidor; claim CAS, snapshots i matrícula es validen sota lock/transacció. `ACUM=1` calcula el cupó sobre net anterior; `ACUM=0` substitueix sobre tarifa original. Canvi de preu ⇒ reconfirmació; error de claim/snapshot ⇒ rollback. IDPAG i recuperació a UC106/107. SIF consumeix evidències congelades.
- **GIFT (UC017/018/117, només candidat):** compra cobrada/facturada ⇒ `GiftEntitlementIssuerService` registra operació i event `ISSUE/SUCCESS` immutable. `GiftRedemptionService::preview` és read-only; `redeem` exigeix `ISSUE` original i rellegeix sota transacció/lock. `CommercialEntitlementRepository` implementa `CLAIM → RESERVE → CONSUME`, idempotència per causa/destí i events append-only. `GiftEnrollmentStager` l'aplica a matrícula. `RELEASE` exigeix una causa explícita; no hi ha reversió automàtica per Redsys KO. L'auditor CLI és read-only, no inventa events històrics ni edita factures.
- **Sortides i recuperació:** persistència comercial/events a SIF, matrícules i snapshots a WEB; emissions, notificacions/outbox i recuperació segons UC017/018/106/107, sense camins de fiscalitat llegats.

## Manifest i comprovacions
Base `956/124/673` + quatre SIF GIFT ⇒ `960/124/673` = **1757 fonts PAY**. El manifest conserva les entrades i metadades de main: 0 absents, 0 duplicats, 0 camins insegurs. **PASS estàtic** de l'arbre Git i el manifest; aquest resultat no acredita execució del codi.
Les **53 proves PHP anteriors** (31 preview, 22 transicions GIFT) són evidència offline de blobs exactes de la #1113, **NO reexecutades sobre checkout nou** en aquest tall. MySQL, PHP/Node integral, HTTP, concurrència real, SMTP, Redsys, factures/PDF/QR/AEAT i hosting: **NO EXECUTAT**.

## Dependències i límits
- [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963) és el propietari de privadesa de `web/ajax/calcularPreu.php` (`$_GET['doc']`): no crear canvi competidor PHP/JS.
- [#1106](https://github.com/orgmeriemprismacat-del/verifactu/pull/1106) té el guard de vies promo retirades: revalidar abans de promocionar-lo.
- #1092 i #1115 són fonts històriques o alternatives solapades, no fer merge en bloc; #1097 ja és a main.
- Els drets no GIFT encara requereixen regla aprovada per família sobre elegibilitat, caducitat, reserva vs consum en inscripció impagada, consum parcial, cancel·lació/restitució/transferibilitat i acumulació. La fitxa UC117 de `documentacio-pendent-validacio` segueix draft.
- **PENDENT VALIDACIÓ FISCAL** de compensacions/rectificacions; **PENDENT ENTORN** DDL, índexs, grants, proves WEB/PAY, locks dues connexions, SMTP, Redsys sandbox i AEAT.

**SUPERADA PARCIALMENT PER AQUEST DOCUMENT:** la conclusió dels dossiers 21–24 segons la qual #1113 era la candidata actual i els seus SHA de main eren els vigents. Les proves i procedència anteriors es conserven com a històric. Cap GO funcional/fiscal ni permís de merge o deploy.


## 5. Nova execució PHP nativa, mateixa PR #1128

**SUPERADA PARCIALMENT** la frase anterior que deia que les 53 comprovacions no s'havien reexecutat en aquest tall. Ara s'han executat **en un directori temporal aïllat** els fitxers exactes de la branca, amb `git hash-object` idèntic als sis blobs de GitHub: `php -n web/tests/uc117_personal_promotion_preview_test.php` **31/31 PASS**, `php sif/tests/run-uc117-gift-transition-guard-no-db.php` **22/22 PASS**, i **6/6 `php -l` PASS** amb PHP CLI 8.4.24. **Total 53 PASS / 0 FAIL.** [Evidència detallada de SHA i comandes](../../05-proves-i-evidencies/UC-117/2026-10-17-main-clean-native-php-53-pass.json).

**Límit:** és una execució de proves pures de sis fitxers representatius, no la suite completa en el checkout integrat. MySQL, HTTP/navegador, SMTP, Redsys, factura/PDF/QR/AEAT i proves d'entorn continuen **NO EXECUTAT**. Aquesta evidència no autoritza fusionar ni desplegar i no resol les decisions no GIFT.
