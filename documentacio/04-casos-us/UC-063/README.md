# UC-063 — Crear intenció Redsys des de l'ecommerce

## Estat actual de desenvolupament · 17/10/2026, 21:52 (substitueix la capçalera anterior)

**Tall revisat:** `main@999286dba23351ee60692858e8bd337fc643520b`. **Nucli canònic de creació/reús, callback signat, journal, recuperació bancària i consulta CURS/USOC integrats parcialment a main.** L'entrada HTTP de creació encara té un delta a [#1093](https://github.com/orgmeriemprismacat-del/verifactu/pull/1093) (bootstrap privat, error 5xx constant, límit 64 KiB, autorització abans de legacy i IDPAG canònic); preflight signat/journal/retirement + `mbstring` i OpenSSL en la mateixa PR. **#1093 és DRAFT: no afirmar que aquests deltes estiguin a main.**

**Dependències propietàries obertes:** [#852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852) disposa ara de validació estricta de DS_ORDER literal i IDPAG genèric; [#996](https://github.com/orgmeriemprismacat-del/verifactu/pull/996) endureix el parser `positiveInt` CURS. Les correccions són **EN BRANQUES**, preserven els altres guards escolars/documentals i no constitueixen una integració autoritzada. [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) té una còpia històrica del lector status: preservar els guards de #1019 ja integrats en la seva futura conciliació.

**Proves separades:** per #1093, PHP local offline de frontera HTTP (15 PASS en versió anterior; 20 casos actuals preparats però no reexecutats), HMAC real amb claim sintètic (16 PASS × 3 zones), detecció de taules 9 PASS amb PDO simulat, i 13 comprovacions estructurals. Per les dues PR propietàries, 41 i 24 casos PHP **sobre reproducció dels mètodes**, amb runners versionats per executar les classes completes quan es disposi d'un checkout; no afirmar-ho com a suite PHP original executada. **NO EXECUTAT:** MySQL8, concurrència, HMAC HTTPS real, Redsys/sandbox, worker/cobrament fiscal, E2E, SMTP/PDF/QR/AEAT, hosting i GitHub Actions sense passos. L'ajornament no és un defecte de codi.

**Estats independents:** DOCUMENTAT=parcial; IMPLEMENTAT A MAIN=nucli i lector status #1019; IMPLEMENTAT EN PR=enduriment #1093/#852/#996; PROVAT=offline parcial; VERIFICAT EN ENTORN=NO; DESPLEGAT=NO. **UC-063 global NO ACABADA fins a integrar el codi propietari després de revisió.** Cap merge o flag autoritzat.

**SUPERADA PER AQUESTA CAPÇALERA (només estat vigent):** la secció següent del 16/10 que encara tracta #993/#998/#1001/#1019 i #994 com a futures, quan ja s'han integrat a main. Conservar-ne tots els SHA, diagnòstics i PASS com a històric del seu tall, sense donar-los vigència automàtica.

---


## Estat vigent · consolidació del 16/10/2026

**Nucli de creació/reús implementat a main; correccions de recuperació en branca. Verificació d'entorn pendent. No declarar UC global acabada.**

Tall de main: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. #652/#875/#898/#901/#904 i #984 ja integrades; #960 tancada sense merge propi, **SUPERADA PER #984**. [Contracte del productor i evidència postmerge](16-reconciliacio-producer-redsys-main-2026-10-16.md). No restaurar les versions antigues de les branques.

- **#993**, head revisat `794cd2b13ae07f7a6ec23a81acc8e3b2951d9285`: lector CURS/USOC_ALUMNE amb identitat exacta i caducitat, 50 regressions d'estat. [Cobertura, procedència i límits de la candidata](https://github.com/orgmeriemprismacat-del/verifactu/blob/794cd2b13ae07f7a6ec23a81acc8e3b2951d9285/documentacio/04-casos-us/UC-063/18-cobertura-nucli-i-retorn-usoc-2026-10-16.md). **No integrada**.
- **Provat localment en #993:** 386 comprovacions PHP 8.3.6 i 46 lints; contractes offline, PDO/transport simulats i sessió PHP temporal. No MySQL ni E2E. CI #38894298358 té tres jobs failure sense passos; **CI_BLOCKED**, no FAIL funcional ni PASS remot.
- **Nou pendent real de recuperació:** el lector no consulta la quarantena del journal signat i pot continuar projectant PENDING/CONFIRMED/REJECTED. [Probe i coordinació de fronts a #993](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc063-status-recovery-20261016/documentacio/04-casos-us/UC-063/19-journal-status-i-consolidacio-fronts-2026-10-16.md). Aquesta comprovació **supera** l'afirmació anterior de manca de més buits propis.
- **Solapament que cal consolidar:** #998@`c1b1d7cb2caec8ebe4b254c5df7b079943ca3afc` i #1001@`f1a69c8faeb41b7ee830cb3c80e5322e76f5d81b` també modifiquen `RedsysCoursePaymentStatusService.php`. No fusionar successivament versions completes que perdin USOC/identitat/clock/fallbacks. La renovació verificada de #1001 i la seva decisió només existeixen en branca; no presentar-la com integrada.
- **Fronteres posteriors:** #994 worker/terminal, #962 bridge, #852/#856/#862 casos especials i canals mantenen els seus propietaris. Creació d'intenció no acredita CHARGE, factura, document o entrega.
- **Entorn ajornat:** MySQL 8 dues sessions/col·lació/locks, HMAC servidor, Redsys sandbox/KO/tardà/replay, worker, E2E, SMTP/PDF/QR/AEAT i hosting. Cap execució destructiva ni activació autoritzada per aquest índex.
- **Matrícula persistent** segons DEC-UC106; UC-115 i REGAL continuen pausades. No s'implementa una renovació econòmica automàtica a UC-063.

Aquest canvi actualitza **la mateixa PR #955**, amb un sol path documental. No és una implementació competidora del lector ni una autorització de merge.

**SUPERADA PER aquest estat** la fotografia anterior del README quant a integració de #875/#960 i manca d'execució offline. Es preserven els talls històrics i els seus SHA a continuació; no heretar-ne PASS o diagnòstics sense context.

<details>
<summary>Índex anterior preservat literalment (talls històrics)</summary>

# UC-063 — Crear intenció Redsys des de l'ecommerce

## Estat vigent · 16/10/2026

**IMPLEMENTADA EN CODI MAIN · VERIFICACIÓ FUNCIONAL PENDENT / NO-GO PRE/PROD.**

- **`main@ec5b776ce2a7c9146a2577744c2adc0c705aa092`** — revisat el 16/10/2026. La [PR #875](https://github.com/orgmeriemprismacat-del/verifactu/pull/875) es va **fusionar** el 15/10/2026 a les 23:26:43 UTC (merge `46439fa7fc3927cc236812608a6ee2fd4a27fe32`). Les correccions d'identitat exacta de `DS_ORDER` al callback, recuperació, caducitat genèrica, tests i workflow ja són a `main`. No tornar-les a tractar com a només implementades en branca.
- Ja eren integrades la #652 (col·lisió de clau), la #898 (custòdia signada, lock per ordre i guards), la #901 (CLI) i la #904 (checkout WEB/PAY, inclosa la càrrega prèvia de `CourseRedsysGatewayGuard`).
- **Proves escrites:** 23 mètodes unit d'intencions i 7 de callback, més runner independent de caducitat i suite MySQL de 7 escenaris. L'existència d'aquests tests **no** és prova que s'hagin executat sobre l'últim `main`.
- **CI no acreditada:** el [workflow UC-063 #38813384947](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38813384947), reintentat el **16/10** (`run_attempt=2`), conclou `failure` amb tres jobs de PHP8.2/PHP8.4/MySQL8.4 sense passos ni runner, logs 404 `BlobNotFound`. **Classificació: no executat observable**, no prova de fallada ni de PASS del PHP. Evidència incorporada al [seguiment d'infraestructura #793](https://github.com/orgmeriemprismacat-del/verifactu/issues/793#issuecomment-6205012922).
- **Pendent de verificar:** executar `php sif/tests/run-uc063-offline.php`, `php sif/tests/run-uc063-expiry-probe.php`, PHP lint i 7 proves MySQL únicament contra `sif_test*` descartable amb opt-in; validar callbacks Redsys HMAC, journal, revocació, replay, worker, compatibilitat de fusos horaris de wrappers i E2E en entorn de prova autoritzat.
- **No desplegat ni activat per aquesta integració.** Cap prova de Redsys real, AEAT, SMTP, PDF, FTP, flags ni facturació productiva no es deriva d'aquest merge.
- **Nova correcció encara en branca:** [PR #960](https://github.com/orgmeriemprismacat-del/verifactu/pull/960) harmonitza el format literal del `DS_ORDER` del productor amb el journal signat, incorpora regressions i repara fixtures antics. **No classificar-la com a integrada a `main`** mentre continuï oberta. La seva validació completa PHP/MySQL continua pendent; no concedeix GO de cobrament.

La fitxa incremental del [15/10](14-reconciliacio-main-i-caducitat-2026-10-15.md) i el [dossier 13 del 14/10](13-auditoria-i-consolidacio-2026-10-14.md) es preserven com a antecedents dels seus SHA; els passatges que diuen «#875 no integrada» o «prova de caducitat vermella» descriuen el tall històric i queden **SUPERATS quant a estat del codi**, no quant a cobertura de proves.

**Límit funcional:** UC-063 registra una intenció de pagament, no factura ni liquida diners. La qualificació del cobrament correspon a UC-003 i als altres recorreguts dependents.

---

**Reauditoria 14/10/2026 · VALIDACIÓ PARCIAL.** Base examinada: `main@78e6878c15b86092f80fc294c69df74a97a77d6c`. La UC no es declara acabada, ni desplegada.

## Lectura vigent

[13 · Auditoria, consolidació, procedència, límits i dependències](13-auditoria-i-consolidacio-2026-10-14.md) és el punt d'entrada del tall actual. Inclou una correcció del consumidor immediat (`DS_ORDER` exacte), 25 tests offline executats i un diagnòstic separat de caducitat genèrica que continua fallant. [Evidència reproduïble](13-evidencia-2026-10-14.json).

**SUPERADA PER el dossier 13, només quant a estat actual, rutes canòniques i recuperació de col·lisions:** la fotografia del 09/10 reproduïda més avall i les afirmacions corresponents de 01/02/03. No usar-les per dir que el client només existeix a `codi-drive/` o que la recuperació `23000/1062` està absent. No es revaliden en bloc totes les interpretacions antigues.

La #652 està fusionada (`3fcc2ce23c20f73dc20a6128d359c41513e5b621`). L'[aprovació condicionada del 12/10](12-aprovacio-integracio-condicionada-ci-2026-10-12.md) i l'[evidència històrica del runner](07-evidencia-runner-11-tests-2026-10-09.md) es conserven; els seus resultats no es traslladen al tall actual. Les proves MySQL/E2E ajornades continuen pendents. L'autorització antiga no autoritza un nou merge.

**Límit funcional:** una intenció no és un cobrament ni una factura. El delta del callback només reforça la correlació amb la intenció; no acredita la liquidació, els fons, el PDF, la projecció WEB o el correu.

## Fotografia històrica del 09/10 — conservada literalment

<details>
<summary>Índex i estat anteriors (no descriuen main actual)</summary>

# UC-063 — Crear intenció Redsys des de l'ecommerce

**Estat: VALIDACIÓ PARCIAL (2026-10-09)** · Base: main 3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078.

Aquest directori conté la documentació vigent d'auditoria contrastada estàticament, no una certificació de producció. Les fonts històriques es conserven sota documentacio-pendent-validacio/.

1. [01 · Fitxa funcional, inventari, 4 estats, traçabilitat i decisions](01-fitxa-inventari-tracabilitat.md)
2. [02 · UML ACTUAL_DESENVOLUPAT i FINAL per pantalla, acció i flux](02-uml-actual-final.md)
3. [03 · Matriu de proves, riscos, CI, PR i acceptació](03-proves-i-riscos.md)

**Revisions pendents abans d'entrega:** fer probes de concurrència MySQL i E2E per canal; confirmar identitats/autorització de les pantalles; reconciliar #227, #240, #211, #267 i verificar paritat preproducció/producció. No hi ha codi nou ni canvis en original/, sif/, codi-drive/ o web/ en aquesta branca.

**Límit funcional:** UC-063 registra o reutilitza una intenció prèvia al TPV; NO registra cobrament/factura. El procés asíncron és responsabilitat d'UC-003 i UC relacionades.

</details>

</details>
