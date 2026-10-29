> **Vigència de proves i guards, 14/10/2026 — SUPERADA PER [validació executable](GRUP-V1-VALIDACIO-EXECUTABLE-2026-10-14.md)** la descripció inicial d'aquest lliurament quant a comprovacions locals pendents i abast dels guards de consulta. Prova original PASS, 24 comprovacions noves PASS, DSN/BD física validats, IDPAG contrastat i assignacions òrfenes visibles. MySQL/HTTP/Redsys/FTP i resolució econòmica continuen pendents. El cos històric següent es conserva íntegre.

# P1 — Consulta segura de rebuts Redsys GRUP V1 contra el SIF

**Data:** 14/10/2026 · Evolució de [#847](https://github.com/orgmeriemprismacat-del/verifactu/issues/847) · Després de la [PR #854](https://github.com/orgmeriemprismacat-del/verifactu/pull/854). **NO-GO d'activació i conciliació de diners.**

## Abast implementat

El callback històric WEB guarda en privat cada notificació signada com `GRUP_REDSYS_V1_REVIEW/1`. Aquest component proporciona un **preview read-only** d'una notificació concreta contra el SIF, sense inventar un vincle entre `GET.idPag` i un pagament ni reconstruir automàticament una factura.

- `GroupV1ReviewEvidence::load` només admet l'ordre signat de 4–12 dígits i SHA-256 del payload, deriva un nom canònic i llegeix un fitxer regular 0600 dins un directori absolut no públic 0700, sense seguir l'últim symlink. Revalida esquema, estats i hash.
- `GroupV1ReviewEvidence::reverify` **torna a calcular** la signatura V1 amb les credencials històriques privades, comprova comerç, terminal, moneda, tipus, import exacte en cèntims, ordre i resposta. El boolean custodiat `signature_verified` no és autorització independent.
- `GroupV1SifReadOnlyPreviewService::inspect` fa només SELECT de `redsys_payment_intent`, `redsys_notifications`, `payment_transaction`, `payment_allocation` i `factura` sota snapshot MySQL `REPEATABLE READ`, transacció `READ ONLY`. Detecta intencions alienes, notificacions contradictòries, més d'un CHARGE, imports alterats, assignacions insuficients i factures no emeses.
- `classify` (policy pura) **sempre** retorna `REVIEW_REQUIRED`, `ready_for_write=false`, `may_create_invoice=false`, `may_create_payment=false` i `bank_settlement_verified=false`, fins i tot si una sola transacció SIF i les seves assignacions quadren. `PENDING_RECONCILIATION` no vol dir paid; `CONFLICT` implica revisió prioritària.
- Nou endpoint **només PAY-DEV**, `POST /api/payments/group-v1-review-preview.php`: autenticació interna HMAC, rol financer de lectura explícit `SIF_LEGACY_RECOVERY_READ_ROLES`, flag `SIF_GROUP_V1_REVIEW_PREVIEW_ENABLED=1`, `SIF_ENV=development`, host `pay-dev.prisma.cat`. Per defecte **OFF**. Accepta únicament JSON `{"ds_order":"123456789012","payload_sha256":"<hex64>"}`. Només retorna hashes, recomptes, codis de motiu i estat; no PII, imports ni UUID fiscals en la resposta. No exposa la ruta privada ni els paràmetres signats.

**Seguretat:** el token HMAC del client intern només autentica la petició de consulta. L'autenticació pot utilitzar la seva protecció existent contra replays, però **no crea cap moviment de negoci**. Els permisos de BD per aquest endpoint han de ser de SELECT per a les taules econòmiques.

## Fora d'abast: el que no hem d'afirmar

La signatura V1 només mostra que algú amb accés a la clau antiga ha signat un payload. Aquesta clau havia existit dins el codi legacy, així que cal **comprovació de l'adquirent/banc** independent: estat definitiu, transacció, retorns/reversals, data de cobrament i import. Tampoc `GET.idPag`, `FACTURA_RELACIONADA`, un receptor fiscal o les dades llegades proven per si sols quina persona va pagar.

**No hi ha en aquesta fase** importació automàtica del fitxer de review a una nova intenció SIF; ni emissió de F1, CHARGE, assignacions, efectes de fons, correus, outbox o projecció WEB. Per lligar el DS_ORDER a inscripcions, factura i pagador cal evidència d'origen fiable (ordre històrica al banc/checkout/ERP i dades fiscals) i una decisió operativa auditada. `HISTORICAL/NO_VERIFACTU` no es converteix en una factura nova.

## Proves de codi

`php sif/tests/run-group-v1-sif-preview-pure.php` valida cryptografia amb clau sintètica, falsificació de MAC, comerç, terminal, cèntims, integritat del fitxer privat, duplicats de CHARGE, cobertures 60+20, 79,99 contra 80,00, resposta rebutjada i invariant `ready_for_write=false`. Són **proves pures, no MySQL real**.

Validació d'entorn posterior: `php -l` sobre endpoint, serveis i runner; executar proves pures localment; permisos 0700/0600 i secrets via PHP privat; simulació d'HTTP HMAC amb rols de lectura; provar MySQL 8 amb connexió SELECT-only i canvis concurrents; contrast Redsys TEST i doble notificació; comprobar que quan la BD/custòdia no és disponible retorna 503 sense declarar que s'ha cobrat.

## Pendents P1 de conciliació

1. Contracte de prova bancària independent per `DS_ORDER`, import, data, autorització i reversals.
2. Lectura i correlació fiscal de l'antic `gestio.factures` (i el `web.fact_rels` ja migrat) amb `sif.fact_rels`, amb origen d'inscripció verificat. No confiar en `GET.idPag`.
3. Comanda humana autoritzada i idempotent per **resoldre** una revisió després d'identificar el resultat real (ja enregistrat, cobrament pendent d'assignar o conflicte). Ha de preservar F1, CHARGE i historial, i només el SIF pot fer una nova emissió legal si escau.
4. Runner real d'integració i DEV/PRE, supervisió i rotació de l'antiga clau V1. PRE/PROD NO-GO fins GO separat.

**Aquesta implementació resol inspecció i triatge, NO la liquidació final.** La #847 no es tanca com a funcionalitat econòmica completa.
