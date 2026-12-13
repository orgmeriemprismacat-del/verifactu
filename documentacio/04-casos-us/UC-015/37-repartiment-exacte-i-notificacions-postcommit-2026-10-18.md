# UC-015 — repartiment comercial exacte i avisos post-commit (18/10/2026)

> **Actualització 11/12/2026 — SUPERADA la regla comercial greedy** per [DEC-UC015-PACK-PREU-PROPORCIONAL-2026-12-11-01](../../../00-control/01-governanca/DEC-UC015-PACK-PREU-PROPORCIONAL-2026-12-11-01.md) (PR #2174): les noves altes han de repartir el preu del PACK proporcionalment en cèntims; l'ordre de cobrament real no varia. El text següent documenta el comportament històric, no és la regla nova. Es preserven les altres garanties, l'idempotència i l'ordre de notificació.

> **SUPERADA PARCIALMENT PER [dossier 38](38-shape-post-rh1-i-notificacio-abans-auxiliars-2026-10-18.md)** la fotografia d'aquest document sobre el moment del postcommit i els dos helpers: ara els tres avisos de confirmació s'intenten enviar just després del commit i **abans** de mailing/poblacions; s'ha afegit el tercer helper `PackEnrollmentRequestFingerprint`, que conserva RH1 per valors escalars i rebutja arrays/UTF-8 invàlid amb 422 abans de BD. El resum vigent de dependències és de **tres** rutes `web/inc/`, comunicades a #1099. Aquest dossier conserva les regles de preu en cèntims, la decisió dels tres SMTP interns pre-INSERT i les proves d'aquell tall.

**Abast del canvi executable:** alta ecommerce PACK a `web/ajax/enviarInscripcioPack.php` i dos helpers locals nous a `web/inc/`. **BASE:`main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`**. Candidat a [PR #1138](https://github.com/orgmeriemprismacat-del/verifactu/pull/1138), **DRAFT / NO MERGED / NO DEPLOY / NO-GO d'activació**. No s'han executat DDL, FTP, flags, TPV, cap SMTP real ni cobrament.

**Regles canòniques respectades:** DEC-FRAC-2026-10-11-01..06; DEC-INT-PACK-GRUP-2026-10-12-01 i, expressament, **DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01**. La regla de factura única general antiga de #240 està **SUPERADA PER** la DEC-INT-PACK-GRUP. No s'introdueix cap nova decisió fiscal; el multi-receptor (F-01) continua a #856 sense emissor complet i **PENDENT VALIDACIÓ FISCAL**.

## Defecte 1: preus comercials representats amb floats

### Codi original revisat
A main `web/ajax/enviarInscripcioPack.php@2a9199efa57bdeca8ddc9ebe7b03cbd95f59d3e5`, la lectura de `preu.IMPORT` convertia a float, sumava decimals binaris, feia `round(min($aux, $preuCursOriginal),2)` per a cada component i congelava `PACK_BASE/DISCOUNT/PCT/TOTAL` amb `%.2f`. Encara que les sortides habituals fossin 2 decimals, aquesta via **no garanteix per construcció** la conservació monetària en cèntims en tots els casos; admetia fonts `is_numeric` amb subcèntims o notació exponent que després s'arrodonien.

### Implementació candidata
- **Classe:** `web/inc/PackEnrollmentMoneyAllocator.php@0f03cffc5c9f12b969073a84ad841fbc7b1e3b32`. Rep literals de preu autoritatiu MySQL com a **cadenes decimals**, refusa signe negatiu, exponent, comes, més de 2 decimals, pack més car que la suma de cursos, cardinalitat fora de 2..2000 o llistes malformades. Converteix una vegada a enter de cèntims.
- Conserva l'**ordre comercial `PACK_ORDINAL`** i el repartiment *greedy* preexistent (primer component fins al seu preu, següents fins al romanent). El descompte és original menys import assignat, i el percentatge amb dos decimals es calcula també com a enters. Aquesta reparació **no canvia la regla comercial de distribució**, només la representació i la validació.
- Al writer `@123105fb2a4a66c54604ef1d4727bab5eb03200d`, la distribució es calcula **abans** de reservar IDPAG, SMTP o `INSERT`; la línia `A_PAGAR` es passa a mysqli com a cadena decimal, i `OBSERVACIONS` conserva exactament `PACK_BASE`, `PACK_DISCOUNT`, `PACK_DISCOUNT_PCT`, `PACK_TOTAL`, `RID`, `RH1` i ordinal amb dues decimals. L'últim guard compara suma de cèntims contra preu del pack sense cap float.
- Un preu no representable en cèntims es rebutja abans dels efectes; **no** es corregeix arbitràriament una dada històrica. No s'han reescrit matricules, `fact_rels`, factures ni imports del SIF.

## Defecte 2: fallada d'un SMTP post-commit podia saltar avisos següents

A main hi havia **sis construccions de `MailSMTPComvive`**: tres abans dels inserts, tres després del commit. Com que el constructor ja executa `send()`, una excepció en el primer dels tres últims podia saltar la resta, malgrat l'alta confirmada.

**La distinció és crítica.** La decisió aprovada DEC-IDPAG exigeix que els **tres SMTP interns de recuperació** segueixin **després de reservar IDPAG i abans dels `INSERT`**. No són una confirmació acadèmica pública. En la candidata s'han conservat **literalment els tres punts d'enviament i els seus destinataris**, sense relaxar l'ordre ni invalidar el registre de recuperació.

Els altres **tres avisos postcommit** (còpia interna, resguard de secretaria i correu de l'alumne) es preparen amb els mateixos arguments i ordre i passen per `web/inc/PackEnrollmentPostCommitMailer.php@0ded50f3ec02866a225011615ba5488b4166cb4c`:
- Exigeix explícitament `packEnrollmentCommitted=true`, llista finita i 10 paràmetres de tipus string per missatge **abans del primer enviament**.
- Prova els tres enviaments independentment; si un envia `false` o llença excepció, continua amb els altres i retorna `failed` per diagnòstic **sense exposar dades personals ni secrets** ni alterar el commit.
- Distingueix `WEB_DEV_SMTP_MODE=mock` sense confondre `enviat=false` amb una entrega real fallida. No inventa una cua durable de reintents ni envia dues vegades de forma automàtica.

**Límit conegut:** hi pot haver caiguda del procés entre el commit i la notificació. Això continua necessitant la política d'outbox/idempotència de notificacions que sigui aplicable (UC-058 i altres fronts); no s'afirma lliurament garantit per aquesta PR.

## Rutes, dependències i propietats de fitxers

| Fitxer | Estat | Abast |
|---|---|---|
| `web/ajax/enviarInscripcioPack.php` | **Adaptat**, candidata #1138 | Preu exacte, tres mails pre-INSERT preservats, tres postcommit aïllats |
| `web/inc/PackEnrollmentMoneyAllocator.php` | **Nou**, candidata #1138 | Política monetària comercial pura, sense BD |
| `web/inc/PackEnrollmentPostCommitMailer.php` | **Nou**, candidata #1138 | Gating després de commit amb transport injectat |
| `web/tests/uc015_pack_enrollment_money_no_db.php`, `web/tests/uc015_pack_enrollment_money_property_no_db.php`, `web/tests/uc015_pack_postcommit_mail_no_db.php` | **Nous**, candidats | 44 + 10.000 + 20 comprovacions nadiues |
| `web/tests/uc015_pack_enrollment_writer_contract.cjs` i `.github/workflows/uc015-pack-enrollment-no-db.yml` | **Nous**, candidats | Guard estructural del writer i CI sense BD/SMTP |
| `sif/config/pay-domain-deployment.json` | **Propietat #1099, NO EDITAT** | **Bloqueig de release**: afegir tots dos helpers a `webRuntimeFiles` després de reconciliar #1138 |
| `web/inc/PackPaymentGate.php`, retorn PACK PAY/SIF i els treballs UC-016 | **Propietat #1099/#1006**, NO EDITATS | No crear duplicats de checkout/estat/càrrec |
| `sif/src/Service/RedsysPackPaymentIntentService.php`, F-01 | **Propietat #856**, NO EDITATS | Multi-receptor continua bloquejat |
| `codi-drive/` i `original/` | **Fonts històriques**, immutables | No es restaura cap callback o writer fiscal legacy |

El PAY-DEV de release ha de conservar el seu DocumentRoot i topologia vigent; cap helper no s'ha copiat físicament a cap hosting. El manifest principal de #1099 (blob `7d11e0bcc3fd004e3fe70ccf84e201dc295a975b`) encara conté 674 `webRuntimeFiles` sense aquestes dues rutes: [avís a la propietària #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099#issuecomment-6243029103). **No integrar/desplegar el writer sense les dependències físiques.**

## Proves efectivament executades

[Registre de resultats, fonts i exclusió d'entorns](../../05-proves-i-evidencies/UC-015/2026-10-18-pack-enrollment-money-postcommit-no-db.json).

- **PHP 8.4.24 local, codi byte-idèntic als blobs GitHub:** `php -l` dels dos helpers i tres tests nous — PASS.
- **Unitàries monetàries:** 44 PASS / 0 FAIL; **notificació postcommit amb transport simulat:** 20 PASS / 0 FAIL; amb `php -n` també 44/44 i 20/20.
- **Prova determinista de propietats monetàries:** 10.000 PASS / 0 FAIL amb `php` i `php -n`, sense serveis.
- **Node 22:** `node --check` del test estàtic — PASS. **Verificació de font GitHub del writer exacte:** 20 comprovacions estructurals PASS / 0 FAIL (preu abans de IDPAG, mails interns previs, resta després del commit, camps i links). Aquesta última **no és un PHP runtime ni l'execució nativa del contracte Node**.

**NO EXECUTAT:** `php -l` de tot el writer, el workflow GitHub amb runner real, la suite del checkout #1099, MySQL8/doble sessió, SMTP real, Redsys TEST/retorn/callback, cua/outbox durable, PDF/QR/AEAT, verificació fiscal, package `--require-complete` i DEV/PRE/PROD. Sense cap dades o flags d'entorn modificats. Cap `FAIL` d'aquestes comprovacions ajornades perquè no s'han executat.

## Estat i criteri de tancament

El lot corregeix **codi executable candidat** i deixa regressions natives verificades **sense passar les proves ajornades**. Això **NO tanca UC-015**: cal integrar coherentment #1099 i #856 quan pertoqui, completar el connector fiscal N F1/1 CHARGE per destinataris reals diferents (subjecte a revisió fiscal), fer que la release contingui les dependències WEB i executar les verificacions físiques i operatives autoritzades. Sense GO de fiscalitat, banc i entorn no s'activen les rutes de cobrament ni es declara desplegament.


## Bloqueig funcional addicional reproduït: % informatiu ≠ descompte exacte

Durant la verificació de compatibilitat del snapshot he comprovat que `web/inc/PackPaymentGate.php` **a main** (blob `22abf17d149eab8152bfb67a3e8b55691ae915fd`) i **a la candidata #1099** (blob `214f58982fca5449396c88231c2847fec802bb42`) reconstitueix l'import del descompte amb `intdiv(baseCents * percentHundredths + 5000, 10000)` i rebutja una discrepància de més d'un cèntim. Això no és una inversió vàlida d'un percentatge arrodonit a dues decimals.

**Exemple executat sobre l'assignador exacte i fórmula del gate amb PHP 8.4.24 (no el gate complet):** dos components de 1.000,00 €, PACK total 1.999,98 €; segon component amb `PACK_BASE=1000.00`, `PACK_DISCOUNT=0.02`, `PACK_TOTAL=999.98`, `PACK_DISCOUNT_PCT=0.00` (0,002% → 0,00% informatiu). La comprovació del lector produeix 0 cèntims en lloc de 2 i, com que la diferència és 2, **rebutjaria** un snapshot legítim amb `PACK_PAYMENT_NOT_AVAILABLE`.

S'ha afegit el vector monetari a `web/tests/uc015_pack_enrollment_money_no_db.php`: **44/44 PASS**, inclosa la preservació dels 0,02 € i del percentatge 0,00% sense convertir-lo de nou en diners. La **prova de l'endpoint/lector complet NO EXECUTADA**. Cal corregir la validació **en el front propietari #1099**, conservar `base-discount=net` exacte i una comprovació de coherència del percentatge que no inventi imports. [Defecte i prova comunicats a #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099#issuecomment-6243114827). No s'ha editat `PackPaymentGate.php` des de #1138.

**CI en aquest tall:** [run 39079078020](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39079078020), job `117532163456`, `failure` amb **`steps=[]` i `logs_url=null`**; cap checkout, PHP o Node executat en aquell job. Classificació correcta: **CI SENSE EXECUCIÓ**, no un FAIL funcional reproduït.
