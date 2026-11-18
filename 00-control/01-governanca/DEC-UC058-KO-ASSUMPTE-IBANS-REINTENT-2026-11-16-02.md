# DEC-UC058-KO-ASSUMPTE-IBANS-REINTENT-2026-11-16-02 — Assumpte original, instruccions de transferència i URL de reintent funcional

**Data:** 16/11/2026.
**Aprovació:** correcció explícita de la responsable del projecte: «no, no ha de posar c101 tampoc. l'assumpte ha de ser el mateix que el codi original. no elimins lo dels ibans antics aixo ha de funcionar i l'enllaç de pagament l'has de construir».
**Decisió:** la restauració de l'estètica i la firma de les denegacions (DEC-UC058-CORREU-DENEGAT-PARITAT-ORIGINAL-2026-11-16-01) ha de conservar també **les instruccions bancàries originals** i **un enllaç de pagament reconstruït per les rutes del checkout actual**. Aquesta decisió **SUPERa** l'excepció de la decisió anterior de no mostrar IBAN ni emetre l'enllaç xifrat. No supera la decisió de worker únic negatiu, signatura original, QA exclusiva DEV ni els controls SIF de revocació/idempotència.

## Paritat de l'assumpte del codi original

- CURS: `original/web/realitzaPagamentAutomatic.php`, línia aproximada 892, `"Pagament denegat - ".$codiCurs." - ".$ordre`. `codiCurs` és el **CURS real de la inscripció** consultat per `IDPAG`, congelat al `SNAPSHOT_JSON` de l'intent SIF. **No** reutilitzar literalment cap codi de test (com `C101`) ni crear `P4`, `GRUP` o labels `· comprador` per a l'assumpte.
- GRUP: `original/web/realitzaPagamentGrupAutomatic.php`, línia aproximada 772, el mateix format, amb el `CURS` real congelat del grup, no un valor construït.
- PACK: `original/web/realitzaPagamentPackAutomatic.php`, línia aproximada 1096, conté textualment `$codiCurs` **sense cap assignació prèvia en aquell fitxer**. Per no emular un error de variable indefinida ni inventar un codi, la versió recuperada utilitza `Pagament denegat - <DS_ORDER>`; el títol real del pack apareix al contingut.
- Gestió: l'original utilitzava un assumpte TPV intern diferent. Sense el rol tècnic literal, mantenir `Pagament TPV Denegat: <codi real> | <ordre>` i per PACK, sense un codi no verificat, només ordre.
- El transport DEV conserva `[DEV]` prefixat al subject; l'HTML/text comença per `Prova DEV · destinatari original previst: <adreça original>`.

## Transferències amb el mateix codi propietari de WEB

Recuperar els IBAN i beneficiaris literalment de **l'única font de veritat de codi per al checkout PAY**, sense duplicar els números en un nou `Service`:
- `sif/private/checkout-release/templates/dades/pagaments/missatgeTextManeresPagar.php` per CURS i GRUP;
- `.../missatgeTextManeresPagar2.php` per PACK.

Són les versions mirall dels originals `original/web/templates/dades/pagaments/`. Inclouen els IBAN originals La Caixa `ES30 2100 4279 21 2200080678` i BBVA `ES04 0182 5117 00 0201534816`, beneficiaris exactes, avís sobre denominació bancària, concepte per CURS/GRUP `CURS-MES + NIF/NIE/Passaport` i per PACK `IDPAG + NIF/NIE/Passaport`. Ambdues fonts han de romandre idèntiques en el paquet PAY-DEV.

Els IBAN tenen estructura formal vàlida; la seva **titularitat i vigència bancàries no s'han verificat** des d'aquesta revisió. La decisió expressa de la responsable és mantenir l'operativa bancària original, no inventar números nous.

> **18/11/2026 — SUPERADA PARCIALMENT la regla GP2 incondicional:** el cutover PAY/WEB de PACK/GRUP encara emet tokens V1 quan SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED és OFF. Per coherència i compatibilitat amb la clau keyEncriptar original de 6 bytes, el correu denegat també utilitza V1 en aquest mode; només usa GP2 (mínim 32 bytes) amb cutover ON. Aquesta precisió s'aprova a [DEC-UC058-DENIED-PRE-SMTP-RECOVERY-2026-11-17-01](DEC-UC058-DENIED-PRE-SMTP-RECOVERY-2026-11-17-01.md) i no canvia l'assumpte ni els IBAN, la revalidació ni la idempotència.\n\n## Enllaç de reintent del checkout actual

La URL es genera en el **worker privat després de revalidar el KO bancari** i abans d'enviar SMTP, a partir d'un `IDPAG` provinent exclusivament de `redsys_payment_intent`, `SNAPSHOT_JSON` i una lectura **acotada i actual** de `web_dev.inscripcions`. Cal comprovar el saldo pendent, titularitat, tipus d'inscripció, que no hi hagi participants diferents, codi de descompte bloquejat i les revocacions/takeover:
- **CURS**: reusar `CoursePaymentContinuationLink::url()` amb `web_dev.params.keyEncriptar`, `https://pay-dev.prisma.cat/pagament/#<token>`; el consumidor actual `LegacyPaymentToken::decode` comprova HMAC i recupera IDPAG, i el checkout revalida permisos abans del TPV.
- **PACK/GRUP**: reutilitzar literalment `GroupedPaymentAccessToken::encode()` i la política `GroupedPaymentTokenPolicy` de les classes privades del checkout. `https://pay-dev.prisma.cat/pagaments/#gp2.<token>`. Expiració per `SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS` si està configurada, o per defecte limitada a 7 dies per aquesta invitació. El navegador comprova expiració i les dades comercials per IDPAG. El link no crea un càrrec per si mateix.
- **Idempotència SMTP:** l'URL inclou un IV aleatori. Cacheu-la **només a memòria dins el mateix procés worker** per `SOURCE_TYPE`, `DS_ORDER`, `IDPAG` i empremta de clau de xifrat; les dues lectures pre/post-claim han de renderitzar exactament el mateix HTML. Les còpies comprador/Resguard d'una mateixa ordre han de compartir enllaç dins del mateix lot. No escriure el token a outbox, logs o URL de petició al servidor.
- Amb dades, clau, codec, saldo o revocació invàlids, **fallar abans d'SMTP** en lloc de comunicar un enllaç de pagament fals o generar un segon càrrec.
- No alterar `public/api/redsys/callback.php`, `payment_transaction`, `factura`, les cues AEAT/SMTP o `notification_outbox` més enllà dels avisos ja aprovats.

## Traçabilitat i prova

Fitxers: `OriginalPaymentMailTemplate.php`, `RedsysDeniedPaymentRetryLink.php`, `CourseLegacyNoticeComposer.php`, `RedsysDeniedPaymentNoticeComposer.php`, `NotificationMailComposer.php`, `sif/config/pay-domain-deployment.json`, els tests offline i la documentació del worker.

**Estat:** ACORDAT / DOCUMENTAT / IMPLEMENTAT EN BRANCA, no es considera PROVAT/VERIFICAT/DESPLEGAT sense PHP CLI, MySQL8, SMTP, prova real dels tres enllaços al browser en PAY-DEV i comprovació que un canvi de curs/baixa/revocació bloqueja el reintent. Cap modificació de PROD/PRE; el worker negatiu actual segueix autoritzat només DEV/QA.
