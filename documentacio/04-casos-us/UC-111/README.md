# UC-111 — Validar docent novell i generar dret de descompte futur

## Reconciliació #878 — 18/10/2026 (candidata en branca, sense merge)

[Detall del lot i de la procedència](2026-10-18-reconciliacio-pr878-quarantena.md). **Aquesta PR #878 reconciliada sobre main@6d7e5b11 només prepara la quarantena fail-closed de l'upload públic WEB, la seva prova i la documentació històrica.** El bloqueig 503 **no** és una implementació de la pujada privada ni un GO del cas d'ús.

**SUPERADA PER aquesta reconciliació només en la distribució de fitxers entre PR:** la #878 antiga també portava un writer i un validador d'ID. La #915 ja incorpora exactament el writer i la seva prova runtime (mateixos blobs Git) i una validació estricta en un controlador PAY posterior amb journal/flags. No importar aquí el controlador anterior que retiraria aquest journal. La font original #878 es preserva a `archive/uc111-pr878-before-reconcile-7988c02-20261018`. El dossier del 14/10 i l'evidència 88 PASS són **històrics del head anterior**, no resultats executats sobre el nou conjunt.

**Proves natives del perímetre d'aquesta reconciliació:** PHP 8.4.24 CLI amb còpies byte-idèntiques de l'upload i test, dos lints PASS, 5 mètodes HTTP simulats (GET/POST/PUT/DELETE/HEAD) PASS i 0 FAIL. **No executat:** suite global, BD, HTTP en servidor, navegador, custòdia privada, HMAC ni SMTP. No s'ha fet merge, FTP, DDL ni flags.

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
