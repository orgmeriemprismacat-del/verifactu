# UC-111 — Validar docent novell i generar dret de descompte futur

## Revalidació acotada del 14/10/2026

[Auditoria de fronteres, correccions executables i proves del lot](2026-10-14-auditoria-fronteres-i-vigencia.md), sobre `main@78e6878c15b86092f80fc294c69df74a97a77d6c`.

**SUPERADA PER aquesta revalidació**, únicament pel que fa a l'estat d'integració, la lectura dels apartats del 12–13/10 que presenta el handler com a absent de `main` i el journal/guards com a mera candidata: la **PR #825 es va fusionar el 13/10**, merge `8680b6e9076117ca7f89568e5208657442c6087b`. El handler integrat és **503 incondicional** i no coordina el writer amb el journal. Les issues **#311 i #755 continuen obertes**; integració de fitxers no equival a recorregut executable.

**Canvis d'aquest lot, en branca fins a fusió autoritzada:** validació estricta de l'estat llegat abans de convertir-lo, IDs d'inscripció sense truncament a l'API i quarantena 503 de l'upload públic insegur. La quarantena **no implementa la pujada privada** ni acredita cap venda. Proves locals sense BD: **88 casos PASS** i set fitxers PHP modificats/nous amb lint PASS. Runners MySQL, transport, navegador i E2E: **NO EXECUTATS**.

**UC-111 NO TANCADA.** Es conserva a continuació l'històric datat: no s'han revalidat totes les accions A111-01…12 ni els 48 UML, i el límit antic «sense canvis executables» descriu aquell lot, no aquest. Cap canvi de regla fiscal/comercial, merge, desplegament, migració ni activació.

---

**Tall de revisió:** 09/10/2026 · **`main` de partida:** `3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078`.

**Estat:** **AUDITORIA PARCIAL CONTRASTADA · NO APTA PER CERTIFICAR PROD NI LLIURAMENT FINAL**. La documentació vigent en aquesta carpeta és una auditoria de diferències i contractes revalidats, **no** una còpia acrítica del paquet històric.

1. [Fitxa funcional, els quatre estats i inventari](00-fitxa-funcional-i-auditoria.md).
2. [Matriu de traçabilitat, fitxers, mètodes i decisions de trasllat](01-tracabilitat-i-reorganitzacio.md).
3. [UML parcials recontrastats per endpoint/acció i arquitectura FINAL](02-uml-contrastats.md).
4. [Proves, riscos, evidències, criteris d'acceptació](03-proves-evidencies-i-bloquejos.md).
4a. [A111-03 — idempotència de secretaria lligada a actor i decisió (proves del helper, handler pendent)](04-idempotencia-secretaria-candidat-2026-10-09.md).
5. [A111-03 — bloqueig P0 de l'ordre de mutació legacy, SMTP i projecció SIF (NO-GO)](05-bloqueig-secretaria-smtp-sif-2026-10-09.md).
6. [A111-03 — outbox privat postprojecció SIF (candidat inactiu, MySQL pendent)](06-notificacions-post-projeccio-candidat-2026-10-09.md).
7. [A111-03 — lector de validació sobre BD WEB, d'acord amb la connexió del writer](07-lector-validacio-bd-web-2026-10-09.md).
8. [A111-03 — writer transaccional llegat sense SMTP (candidat inactiu, MySQL pendent)](08-writer-validacio-sense-smtp-2026-10-09.md).
9. [A111-03 — journal durable de decisió i checkpoints legacy/SIF/outbox (candidat NO-GO)](09-journal-durable-secretaria-2026-10-09.md).
10. [A111-03 — gate abans del claim SMTP, vinculat al journal de decisions (candidat NO-GO)](10-preclaim-journal-gate-2026-10-09.md).
11. [Evidència real PHP 8.4 — 10/10 proves pures PASS, MySQL i SMTP NO-GO](11-evidencia-proves-pures-php-2026-10-10.md).

## Procedència i documentació històrica preservada

- [Fitxa extensa, històrica i estratificada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-111.md).
- [A111-01…12 — fitxes d'acció històriques](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-111-accions.md).
- [48 UML d'acció històrics: **no tots estan validats**](../../../documentacio-pendent-validacio/07-uml-integrat/uc-111-diagrames-per-accio.md).
- [Traçabilitat històrica](../../../documentacio-pendent-validacio/07-uml-integrat/uc-111-tracabilitat-implementacio.md).
- [Guia de proves de preproducció històrica](../../../documentacio-pendent-validacio/05-governanca-operacio/uc-111-execucio-proves-local-preproduccio.md).

El paquet antic és font documental per comparar, **no** font executable ni certificat d'exactitud. No s'ha mogut ni alterat.

## Regles de custòdia

`original/` immutable; `sif/` existent i reutilitzat, sense duplicació; `codi-drive/` referència de contrast; `web/`, `intranet/` i altres canals només reben fitxers revalidats amb dependències; `ACTUAL PRODUCCIÓ` = **NO VERIFICAT** fins que es disposi de versió/hash/deployment reals.

**Límit d'aquest avenç:** sense migració a producció, sense canvis executables, sense afirmar un resultat nou de tests MySQL ni traslladar endpoints insegurs.

## Consolidació de fonts #290/#390 — 12/10/2026

#390 conserva el handler i totes les proves/addendes de #290, així com journal i guards preclaim/SMTP. És candidata única del conjunt, **no flux validat ni desplegable**. El handler font encara fa la crida legacy abans de projectDecision; cal reconnectar-lo al writer sense SMTP i al journal durable, mantenint identitat actor/payload i replay. No activar-lo aïllat. Dependències originals, transport SMTP auditat, proves de fallada/concurrència i reconciliació amb main pendents; #311 continua oberta. El helper/prova/addenda de #290 ja tenen cobertura exacta parcial a main, però el handler no hi és.

## Candidata conjunta de notificacions — 13/10/2026

La unió UC111/SIF→INTRA manté el handler actual incondicionalment 503 i els guards/journal a candidata, sense SMTP ni DDL. Els estats anteriors són snapshots; consultar [dossier de consolidació](2026-10-13-consolidacio-notificacions-390-609.md).
