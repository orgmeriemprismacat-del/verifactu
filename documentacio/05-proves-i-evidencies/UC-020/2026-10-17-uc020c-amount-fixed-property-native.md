# UC-020c — evidència PHP nativa dels codis d'import i preu fix

**Data:** 17/10/2026 · **PR:** #1089 (proves complementàries), apilada sobre #978 · **Candidat de funcionalitat integrada:** #1097, DRAFT i sense merge. Aquesta evidència és exclusivament de càlcul comercial pur; **NO certifica un checkout, un cobrament ni una factura**.

## Fonts executades, exactes de GitHub

| Fitxer | Git blob (verificat amb git hash-object local) |
| --- | --- |
| `web/inc/CoursePromotionSequentialQuote.php` | `f6741feec6675bfd846b310fa14b742205ae68d6` |
| `web/tests/uc020c_coupon_amount_fixed_property_offline_test.php` | `160a7d5382379f6d160d57da823806311714c0b1` |

El test s'ha executat contra el **codi PHP complet del calculador de producció**, copiat byte-a-byte del blob GitHub, no contra una reproducció de la seva fórmula. Prova sintètica: no es fan lectures de `promocions`, ni s'utilitzen documentació real d'alumnes o credencials.

## Comandes i resultats executats al contenidor PHP 8.4.24

`php -l web/inc/CoursePromotionSequentialQuote.php` → **PASS**.

`php -l web/tests/uc020c_coupon_amount_fixed_property_offline_test.php` → **PASS**.

`php web/tests/uc020c_coupon_amount_fixed_property_offline_test.php` → **23.103/23.103 PASS** (2.100 parelles).

Reexecució independent `php -n web/tests/uc020c_coupon_amount_fixed_property_offline_test.php` → **23.103/23.103 PASS** (2.100 parelles, sense extensions PHP configurades).

`php -n -l` dels dos PHP → **2/2 PASS**. Els dos `git hash-object` locals coincideixen amb la taula anterior.

La bateria verifica per a ambdós modes `TIPUS_CALC=1` i `2` sobre `ACUM=0` i `1`:

- preu base, primer net temporal, base del codi i net final;
- descompte preexistent i reducció promocional com a components diferenciats, suma base = net + descomptes;
- marca de substitució i reconfirmació quan ACUM0 provoca un preu superior al preexistent;
- fingerprint comparatiu diferent entre modes, sense presentar-lo com una signatura;
- imports en cèntims i quantitats límit, inclosos imports grans representables;
- denegació de descompte zero, excessiu o preu fix ACUM1 que faria augmentar el net.

## Revisió de codi i frontera

**Revisió estructural dels blobs actuals #1089:** 12/12 contractes PASS: el preflight compila en V8, el test s'inclou una sola vegada al preflight i al workflow amb lint, es conserven proves WEB→SIF i el plan de l'owner #978, duplicats de commands rebutjats amb `DUPLICATE_OFFLINE_EXECUTOR`, absència dels helpers i tests de checkout obsolets. Aquesta revisió és **estàtica**, no una execució completa de Node sobre un checkout.

**SUPERADA PER #1097** la proposta antiga de crear `CourseTemporalClaimedCouponQuote` i `CourseTemporalStackedClaimTicket` com a nous helpers runtime: s'han retirat del HEAD de #1089 i dels runners, mantenint-ne l'històric Git. La #1097 ja conté claim/càlcul WEB amb CAS sota lock i dues proves immutables en la transacció UC107; continua només EN BRANCA.

**Pendents NO EXECUTATS:** preflight combinat complet, Actions amb passos, MySQL 8 de dues sessions, integritat de GRANTs/triggers i DDL, SMTP, Redsys sandbox/KO/replay, recuperació UC107, SIF fiscal/fraccionament i factura/PDF/QR/XML/AEAT, E2E DEV/PRE/PROD. La prioritat de `TIPUS=15` amb UNIQUE continua sota decisió i proves propietàries [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097#issuecomment-6234574713). `ACUM=0` sobre un descompte temporal manté el circuit d'alta fail-closed, tot i que la base aritmètica estigui aprovada.

**Estat:** PASS natiu només per al càlcul pur; funcionalitat completa/no-go d'entorn, cap merge, DDL, flags, FTP, pagament o desplegament en aquesta continuació.
