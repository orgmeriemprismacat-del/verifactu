# UC-063 — Crear intenció Redsys des de l'ecommerce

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
