# UC-051 — Estat postmerge del receptor Redsys a main

**Data de verificació:** 18/10/2026. **Main integrat:** `bdc13ab8cb4e44711b4cda63e5d4a1a9d74cb653`.

## Codi integrat i procedència

- PR [#968](https://github.com/orgmeriemprismacat-del/verifactu/pull/968), **MERGED**, mètode squash. Integra el callback Redsys `sif/public/api/redsys/callback.php` (Git blob `9f9f95b3a0851f1847fb673dec18ba3057570de7`), validació V1/V2 i camps malformats `RedsysSignatureValidator.php` (blob `d61a1cbcd7d5dd35697ed7859f6b73cacb60b889`) i quarantena durable `RedsysSignedCallbackReviewService.php` (blob `14e98d9f262d1111ee537e4f27583c0ee9e58078`).
- El guard d'intents genèrics i l'endpoint de creació, originaris de #968, **ja eren a main** per la integració selectiva #1057 i no s'han duplicat.
- La declaració del servei `RedsysSignedCallbackReviewService.php` al manifest PAY s'ha integrat des del front propietari [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), sense integrar en bloc les funcionalitats GRUP d'aquesta PR.
- També s'han declarat sis classes de confirmació fiscal abans del cobrament **ja existents a main** des de #1125, però absents al manifest de release. No s'ha modificat la seva funcionalitat.
- La PR documental antiga [#917](https://github.com/orgmeriemprismacat-del/verifactu/pull/917) s'ha tancat sense merge: els seus 11.580 caràcters originals estan conservats byte a byte en el dossier integrat a main, amb un prefix de procedència i precedència `SUPERADA PER`.

## Recorregut i errors

`POST /api/redsys/callback.php` valida signatura, `DS_ORDER`, codi de comerç, imports, divisa, terminal i forma dels camps; custodia el callback signat abans de la classificació; manté el lock de l'ordre; classifica per intenció i estat; i preserva l'evidència durable després de fallades del processador. La primera autorització **tardana o d'intenció no PENDING** queda a **REVIEW** amb incidència idempotent i sense feina fiscal nova. Repetir exactament una notificació signada `REVIEW` reutilitza la mateixa incidència canònica, si ordre, hash i identitat coincideixen; les contradiccions es rebutgen i mantenen quarantena, no es liquiden automàticament.

Les notificacions `VALIDATED` ja acceptades conserven el job original en un replay sense crear un segon pagament. Un callback rebutjat no crea `factura`, `payment_transaction`, `payment_allocation`, `CHARGE`, cua AEAT, PDF o QR només perquè la MAC sigui vàlida. **REVIEW no implica devolució, anul·lació bancària ni desbloqueig manual**, que necessiten conciliació autoritzada.

**Decisions canòniques:** DEC-REDSYS-2026-10-12-01, DEC-REDSYS-REVIEW-FIRST-2026-10-12-01, DEC-GOV-2026-10-11-01 i DEC-FRAC-2026-10-11-01/05. Sense política fiscal nova.

## Release preparada en codi, no desplegada

**Manifest PAY integrat a main:** `sif/config/pay-domain-deployment.json`, blob `2baaa37e0c4ff285035df63fb8f01d74091ce966`: **963 SIF / 124 WEB / 673 WEB-runtime**. Verificació estàtica d'arbre Git `7b0e7df68a35361d17ef111ee20da2b901e1e8f1`: cap ruta del manifest amb font absent, cap fitxer PHP de `sif/src` / `sif/public/api` ni migració SQL de `sif/database/migrations` no declarats, cap entrada duplicada.

La branca propietària #976 conserva el seu abast GRUP. El seu manifest s'ha reconciliat **byte a byte** amb el manifest del main ja integrat (`2baaa37e...`), sense alterar serveis GRUP, sense desplegar ni activar res.

## Proves i límits exactes

**PASS executat localment (PHP CLI 8.4.24):** **120/120 assercions, 0 FAIL**, sobre **8 runners** i **17 blobs Git exactes**, amb dobles de PDO/auth/HTTP. Inclou MAC V1/V2 sintètiques, camps JSON/POST malformats, límits, errors 4xx/5xx, quarantena, recuperació i replay canònic; **aquestes no són 120 E2E de Redsys**. Dossier i proves reproduïbles: [evidència dels vuit runners](evidencia-php-8-runners-2026-10-17.json). La comprovació de paritat de manifest és **estàtica**, no un build complet.

**NO EXECUTAT / NO-GO d'explotació:** 9è runner UC-063 del llançador complet, MySQL 8 amb connexions concurrents, Redsys sandbox HTTP/HMAC real, conciliació de captura bancària, concurrència de dues ordres/workers, fraccions/factura prèvia, outbox/notificacions, PDF/QR/AEAT/SMTP, build físic `build-pay-dev-overlay.cjs --require-complete`, rols/secrets, hosting, PRE/PROD. GitHub Actions havia informat `failure` amb jobs sense passos disponibles; no és prova de PASS del CI ni d'una fallada funcional.

**Checklist de validació d'entorn oberta:** [issue #1085](https://github.com/orgmeriemprismacat-del/verifactu/issues/1085). Es poden executar aquestes comprovacions més endavant en entorn segregat, sense atribuir-les a la fusió del codi.

## Estat

- **DOCUMENTAT:** sí, codi i decisions amb procedència conservada.
- **IMPLEMENTAT A MAIN:** sí, commit `bdc13ab8`.
- **PROVAT:** els 8 runners offline indicats (120/120 PASS) i paritat estàtica del manifest.
- **VERIFICAT EN ENTORN REAL / DESPLEGAT:** **NO**. PRE/PROD **NO-GO** fins a les proves, permisos i autoritzacions d'operació.

**Sense FTP, migracions, activació de flags, pagaments bancaris reals ni desplegament en aquesta consolidació.**
