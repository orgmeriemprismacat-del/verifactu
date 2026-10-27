# DEC-UC088-CONCILIACIO-GUARDS-2026-10-27-03 — Reconciliar i integrar el treball local

**Data:** 27/10/2026. **Aprovació:** instrucció expressa «fesho» de la responsable, després de concretar que faltaven commit, publicació i integració a main. **Estat:** ACORDADA com a encàrrec d'integració, sense canvi de criteri fiscal ni autorització de desplegament.

L'actualització del remot mostra que la PR #1349 ja ha integrat el circuit canònic PACK/GRUP a main (`0250a89b0a23af2a9180bfdfd51030052afe4d4a`), i que la conciliació posterior de #1346 exigeix conservar un únic circuit. La consulta anterior d'aquest fil reflectia referències locals antigues. La base real d'aquesta candidata és `a1479e8ff1f309ab423f37f13edd19d4c4a82b05`.

Es preserva el treball local alternatiu en el commit local `c621645bd`, amb referència `backup/uc088-local-20261027`. No es publica el seu executor, les taules `shared_recipient_*` alternatives, el flag `SIF_SHARED_RECIPIENT_CHECKOUT_ENABLED` ni una segona pantalla de selecció. Les seves proves no s'atribueixen a l'executor diferent de main.

S'integren selectivament quatre correccions compatibles: rebuig de selectors fiscals en l'entrada GRUP ordinària, en el snapshot abans de preparar intent, en la normalització del consentiment i en tots dos workers ordinaris PACK/GRUP. El circuit separat `UC088_V1` conserva els adaptadors i les proves integrats per #1349. El writer PACK antic també aplica el mateix guard de snapshot abans del stager. No hi ha cap nova regla de receptors o cobrament.

**Alternativa descartada:** reemplaçar el circuit canònic per un segon executor amb un altre flag, o portar en bloc els canvis locals sobre una versió antiga de main. Es mantenen les decisions DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01, DEC-UC088-IMPLEMENTACIO-2026-10-27-01 i DEC-UC088-FUSIO-2026-10-27-02.

[Traçabilitat, reproducció del defecte, comprovacions sobre la candidata i límits](../../documentacio/04-casos-us/UC-088/23-conciliacio-treball-local-main-2026-10-27.md). Integració efectiva: verificar la PR i el SHA publicats; aquesta preparació no declara encara executada la fusió. Flags OFF, sense migracions de hosting, banc, AEAT, SMTP o desplegament. La qualificació fiscal pendent continua pendent.
