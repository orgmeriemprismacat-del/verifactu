# UC-111 — Validar docent novell i generar dret de descompte futur

> **ESTAT VIGENT (27/10/2026): DESENVOLUPAMENT COMPLET · INTEGRADA A `main`.** [PR #1109](https://github.com/orgmeriemprismacat-del/verifactu/pull/1109) fusionada al commit [`c9f054da327c43d4d789ae59acc8aa0753d75b56`](https://github.com/orgmeriemprismacat-del/verifactu/commit/c9f054da327c43d4d789ae59acc8aa0753d75b56). Una única implementació canònica de matrícula JASOM, staging HMAC, custòdia/portal, Secretaria condicionada, journal/outbox i concessions idempotents. **Les proves funcionals d'entorn es faran després de penjar el codi**, per instrucció expressa de la responsable; no són un bloqueig per a la fusió del desenvolupament. **PROVAT A HOSTING / E2E / DESPLEGAT / ACTIVAT: NO** en el moment d'aquest tall. Les portes de Secretaria, SMTP i concessió continuen OFF per defecte; no s'han executat migracions, SMTP ni drets reals. Les notes històriques següents (incloses les que diuen «sense merge» o «503 incondicional») descriuen estats anteriors i no invaliden aquest estat vigent. [Dossier de correcció PDO final](2026-10-27-pdo-grant-service-silent-results.md).

> **Tall vigent 27/10 — Secretaria amb circuit de desenvolupament condicionat:** [implementació del handler, gates OFF, objectes autenticats i proves de dos fases](2026-10-27-secretaria-handler-mergeready.md). El **503 deixa de ser incondicional en el codi**, però continua sent la resposta per defecte. Només una configuració qualificada i expressa permetrà provar POST al DEV; la producció té una tercera porta. **69 + 16 + 18 proves PHP PASS** amb fonts reals i IO sintètica; sense MySQL/SMTP/HMAC reals, ni validació global ni merge a main. [Decisió registrada](../../../00-control/01-governanca/DEC-UC111-CUTOVER-CONDICIONAL-2026-10-27-04.md).

> **Tall vigent 27/10 — preflight complet de candidats i SQLSTATE de concessions:** [codi, 37 proves natives amb PDO simulat, regressions compartides i límits](2026-10-27-pdo-silent-grants-preflight.md). `NovicePromotionGrantReconciler` no transforma un error silenciós SQLSTATE en `candidates=0/ok=true`, encara que `fetchAll()` retorni una llista buida. `Uc111FaultPdo` i el runner de fases durables s'han adaptat a `errorCode()`; suite consolidada íntegra i MySQL/HTTP DEV **pendents**. **Secretaria 503 incondicional, flags OFF, sense merge ni deploy.**

**Tall vigent · fases durables:** [Secretaria/outbox/concessions, 726 comprovacions
noves, 156 lints i regressions compartides](2026-10-27-fases-durables-i-concessions.md).
BEGIN/SQL/COMMIT comprovats, fonts unívoques, WEB confirmat i lot interromput si
el rollback deixa una transacció oberta. 503 i gates OFF preservats.

**Tall anterior · cinc fronts consolidats:** [integració #1018/#915/#965/#1044/#1046,
correccions, 150 lints i suite offline completa](2026-10-27-integracio-consolidada.md).
Una única implementació canònica per path; dependències presents a la candidata.
Quarantena HTTP de Secretaria, gates OFF i qualificació d'entorn pendents.

**Tall anterior · 27/10, consulta recovery i remesa:** [CLI de consulta, sessió
neta, continuïtat i USUARI zero](2026-10-27-cli-recovery-i-sessio.md).
50 lints i 23 runners UC111 executats, composició HMAC 63 PASS. #1018 continua
separada; cap migració executada, activació, merge a main o desplegament.

**Tall anterior · exempció confirmada:** [regla real aprovada, factory completa i
59 comprovacions de composició HMAC](2026-10-26-exempcio-confirmada-i-factory-real.md).
JASOM exempt d'IVA com a formació; decisió versionada. 46 lints i 21 runners
UC111 executats. Queden integració #1018, esquemes i qualificació real dels
fronts propietaris; cap DDL, flag, merge a main o desplegament.

**Tall anterior · main UC087 `9755203d5`:** [identitat tipada, preu/factory i
46 lints/21 runners UC111 executats](2026-10-26-uc087-i-tall-final.md).
Fonts reals reutilitzades; IVA/exempció encara sense acreditar. Cap DDL,
activació, merge a main o desplegament.

**Tall anterior · lliurament sobre main:** [reconciliació amb main `1cd9bfc12`,
proves executades i límits de tancament](2026-10-26-reconciliacio-main-i-lliurament-font-preu.md).
La captura del preu original, el lector i la factory estan implementats. Falta
la dada fiscal real; #1018 i la qualificació d'entorn continuen separades.

**Tall posterior · imports originals i factory:** [preu calculat al servidor,
snapshot transaccional a l'outbox i factory implementada](2026-10-26-font-preu-congelada-i-factory.md).
El registre de regles fiscals continua buit fins a confirmar IVA/exempció JASOM.
Migració només preparada; cap DDL executat ni activació. Substitueix el pendent
anterior de codi de font d'imports/factory, però no acredita la dada fiscal.

**Tall posterior · identitat desbloquejada per la responsable:** [DNI/NIE complet,
proveïdor implementat, ACK CAS i 35 lints/18 runners executats](2026-10-26-identitat-dni-nie-i-ack-cas.md).
Ja no és requisit crear/acreditar un directori independent per al titular inicial.
Resta el component autoritzat de preu/fiscalitat i la integració corresponent.

**Tall anterior #1109 · 26/10/2026:** [correccions, fonts reals,
proves PHP executades i contractes pendents](2026-10-26-execucio-offline-i-limits-integracio.md).
33 lints, 17 runners WEB (inclosa composició amb el client real #1018), gates
SIF i proves de dependència executats offline. Inclou el candidat existent
`external_identity_link` i explica per què no acredita encara la factory.
Regles comercials ja aprovades; manca d'integració/procedència, sense nou
tràmit de Secretaria. La UC continua parcial, sense merge ni activació.

Les fotografies històriques de sota no substitueixen aquesta evidència datada.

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

## Increment de secretaria en dues fases — 15/10/2026 (branca sobre #900)

Nou [increment A111-03: preclaim, writer, projecció, outbox i recuperació](2026-10-15-secretaria-two-phase-increment.md). El dossier és una **candidata en PR**, no una certificació de `main`, SQL, correu ni desplegament. L'upload segur i els consumidors reals continuen pendents.
