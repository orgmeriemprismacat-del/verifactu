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
