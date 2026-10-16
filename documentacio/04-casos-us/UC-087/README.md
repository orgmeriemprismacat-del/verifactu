# UC-087 · Receptor estranger o amb dades fiscals incompletes

> **Tall vigent (16/10/2026):** [07 · Validació Unicode coordinada i proves de la classe real](07-validacio-invisible-integrada-candidates-2026-10-16.md). Còpies del guard exactes a #942/#945/#880; #944/#852/#856 mantenen les dependències pendents. Sense merge ni habilitació internacional; estat global parcial.

**Estat vigent: PARCIAL / NO-GO.** Codi de la candidata #942, encara no integrat a main ni desplegat.

- [07 · Correcció IDOtro invisible i sincronització de propietaris](07-validacio-invisible-integrada-candidates-2026-10-16.md) — tall vigent: 52 PASS locals exactes amb auxiliars doblats, 20+12+8 asserts noves preparades a les PR, sense E2E ni integració main.
- [06 · Presència Unicode, origen i dependències respecte al main actual](06-presencia-utf8-i-estat-main-2026-10-16.md) — tall històric: incidència IDOtro declarada pendent **SUPERADA PARCIALMENT PER 07**. Es preserva la resta del NO-GO.
- [05 · Reauditoria main, contrast d'origen i barrera de província ES](05-reauditoria-main-barrera-provincia-2026-10-16.md) — tall històric amb runner llavors no executat.
- [04 · Captura connectada i lectura immutable](04-connexion-captura-i-identitat-immutable-2026-10-16.md) — candidata repartida entre #942/#945/#880.
- [03 · Correccions XML/F2, 114 PASS locals i dependències obertes](03-correccions-xml-f2-i-regressions-2026-10-16.md) — evidència històrica del tall anterior.
- [02 · Reauditoria de barreres reals i recorregut](02-reauditoria-barreres-reals-2026-10-16.md) — estat del tall anterior; limitació de mapper/XML superada per 03.
- [01 · Contracte NIF/IDOtro](01-contracte-identificacio-nif-idotro-2026-10-16.md) — contracte tècnic i gate OFF, sense aprovació fiscal internacional.
- [00 · Auditoria inicial i procedència](00-auditoria-frontera-receptor-estranger-2026-10-16.md) — antecedent preservat.
- [Decisió funcional parcial](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md).
- [Evidència actual de classe real i runner exacte: 52/52 PASS, dependències doblades](../../05-proves-i-evidencies/UC-087/2026-10-16-guard-idotro-52-pass.md).
- [Evidència del tall previ: prova pura 11/11 PASS, blob exacte](../../05-proves-i-evidencies/UC-087/2026-10-16-presencia-unicode-11-pass.md).
- [Evidència històrica: XML/F2 114 PASS locals a un HEAD anterior](../../05-proves-i-evidencies/UC-087/2026-10-16-xml-f2-114-pass.json).

La captura/preflight #945 i la lectura immutable de rectificatives #880 **tenen codi publicat en branques, no a main**. Queden integració/reconciliació coherent amb #944/#852/#856, cas d'operador estranger UC004, política documental/fiscal i NIF, i verificacions d'entorn ajornades. Els PASS dels dossiers anteriors són històrics, no resultats transferibles al HEAD d'aquesta reauditoria. El runner real UC087 d'identificació publicat, byte-idèntic al Git blob de #942, té 52 PASS PHP amb catàleg/SifException doblats; això **no** acredita el conjunt WEB/PAY, rectificatives, XML/XSD ni entorn. Els 11 PASS purs del tall 06 també són històrics i separats. Les suites integrades dels tres fronts i les proves d'entorn resten NO EXECUTADES en el nou HEAD.
