# Coordinació UC-111 amb Codex i altres xats — 09/10/2026

**Branca exclusiva:** `feat/uc-111-secretary-outbox-post-projection-v2-2026-10-09` · **Base inicial:** `8a9053bb1f36d88d3956244d9228a31c0f818450`. **Abast:** A111-03, encolament privat d'avisos de decisió de secretaria després de verificar la projecció SIF.

## Fets i no duplicar

- La [PR #300](https://github.com/orgmeriemprismacat-del/verifactu/pull/300) ja ha integrat a `main` `intranet/NoviceValidationRequestMemo.php` i les proves pures; **no tornar-los a modificar ni copiar**.
- La [PR #309](https://github.com/orgmeriemprismacat-del/verifactu/pull/309) ja ha integrat la troballa P0 de SMTP prematur i el scanner read-only. No substituir aquest NO-GO.
- La [PR #290](https://github.com/orgmeriemprismacat-del/verifactu/pull/290) conté el handler AJAX candidat, encara DRAFT i NO MERGE. Continua invocant la mutació+SMTP antiga abans del SIF.
- La [issue #311](https://github.com/orgmeriemprismacat-del/verifactu/issues/311) continua bloquejant el cutover fins a journal durable, correus post-confirmació, retry/reconciliació i E2E.

## Canvis nous en aquesta branca

- Planificador pur ja integrat a `main` via PR #326 i servei d'encolament (només en aquesta branca) a `sif/src/Service/`: `NovicePromotionSecretaryNotificationPlan` i `NovicePromotionSecretaryNotificationService`.
- Reutilització del `NotificationOutboxRepository` existent; cap migració, cap nova cua ni SMTP.
- Unitari ja integrat a `main` per PR #326 i integració MySQL nova en aquesta branca, recollits automàticament pel runner de UC-111 pel prefix `NovicePromotion*`.
- Fitxa/UML/QA nova a `documentacio/04-casos-us/UC-111/06-notificacions-post-projeccio-candidat-2026-10-09.md`.

## Evidències i límits

- PHP 8.4.24: `php -l` sobre el blob exacte de plan `325f5f6eb6a24df77375857a3a6e26af12db4584` **PASS** i 4 assercions locals del pla **PASS**.
- PHP 8.4.24: `php -l` sobre el blob exacte del servei `c3e1b2d479d273f8e44a6e4114b71226e199c620` **PASS**.
- Proves de fitxer PHP i d'integració MySQL **no executades** en aquesta iteració; falta `pdo_mysql` i servidor MySQL de test en el runtime local. GitHub Actions actualment no dona PASS del HEAD.
- **NO connectat** al handler, ni al processador de correu, ni a producció. El servei llegeix tant SIF com legacy i pot encolar només quan les dues decisions concorden, però **no garanteix atomicitat entre DB separades ni recupera automàticament failures**.

## Gates abans del merge

1. Executar PHP lint de tots els fitxers nous i suite UC-111 en MySQL 8 aïllat, amb base `sif_test*`.
2. Validar schema de `inscripcions.CORREU` en la BD de test legacy i `notification_outbox`.
3. Proves de dues connexions concurrents + injecció de fallada entre les dues insercions a outbox, verificació rollback.
4. Revisar idempotència quan email/estat canvia entre retries i contracte de resolució privada de destinataris.
5. Comparar de nou contra `main` just abans del merge. CI del SHA actual amb logs, o registrar bloqueig d'infra. No convertir el candidat en cutover automàtic.

**Revisió fiscal/operativa:** cap concediment de dret ni correu de codi en aquest lot. Actors, tokens i transport real segueixen pendents.
