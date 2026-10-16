# UC-087 · Receptor estranger o amb dades fiscals incompletes

> **Tall vigent (16/10/2026):** [11 · Paritat exacta de l'operador i fallback fiscal fail-closed](11-paritat-operador-guard-i-proves-2026-10-16.md). Main revalidat a 094250c2: els nous commits són de UC-106, sense UC-087 integrada. Correccions i proves publicades a #944/#852, gate IDOtro OFF, sense merge, deploy ni declaració GO.

**Estat vigent: PARCIAL / NO-GO.** Codi de la candidata #942, encara no integrat a main ni desplegat.

- [11 · Fallback de número fiscal declarat, província Unicode i contracte V2](11-paritat-operador-guard-i-proves-2026-10-16.md) — **tall vigent**: 23/23 fallback, 9/9 composició amb catàleg doblat, 24/24 proxy, 22/22 província i 12/12 document V2; suites separades, no E2E.
- [10 · Diagnòstic matemàtic de NIF sense consulta censal](10-nif-control-matematic-no-censal-2026-10-16.md) — tall anterior: 28/28 PASS de classe real exacta; no es connecta a emissió, no verifica cens ni valida fiscalitat internacional.
- [09 · Receptor immutable al PDF i operador UC004/UC069 en candidates](09-connexio-pdf-operador-2026-10-16.md) — tall previ: fixes a #928/#944; control addicional del PDF **SUPERADA PARCIALMENT** per evidència posterior #928. Suites completes pendents.
- [08 · Format Unicode invisible (ZWSP, BOM, bidi) i paritat de les candidates](08-controls-format-invisible-2026-10-16.md) — tall previ: 67/67 PASS guard amb auxiliars doblats, +15/+15/+10 assertions noves; **SUPERADA PARCIALMENT per 09** la mancança PDF/operador, sense E2E.
- [07 · Correcció IDOtro Unicode en blanc i sincronització de propietaris](07-validacio-invisible-integrada-candidates-2026-10-16.md) — tall anterior 52 PASS locals; **SUPERADA PARCIALMENT PEL 08** quant als caràcters Cf, no quant al NO-GO.
- [06 · Presència Unicode, origen i dependències respecte al main actual](06-presencia-utf8-i-estat-main-2026-10-16.md) — tall històric: incidència IDOtro declarada pendent **SUPERADA PARCIALMENT PER 07**. Es preserva la resta del NO-GO.
- [05 · Reauditoria main, contrast d'origen i barrera de província ES](05-reauditoria-main-barrera-provincia-2026-10-16.md) — tall històric amb runner llavors no executat.
- [04 · Captura connectada i lectura immutable](04-connexion-captura-i-identitat-immutable-2026-10-16.md) — candidata repartida entre #942/#945/#880.
- [03 · Correccions XML/F2, 114 PASS locals i dependències obertes](03-correccions-xml-f2-i-regressions-2026-10-16.md) — evidència històrica del tall anterior.
- [02 · Reauditoria de barreres reals i recorregut](02-reauditoria-barreres-reals-2026-10-16.md) — estat del tall anterior; limitació de mapper/XML superada per 03.
- [01 · Contracte NIF/IDOtro](01-contracte-identificacio-nif-idotro-2026-10-16.md) — contracte tècnic i gate OFF, sense aprovació fiscal internacional.
- [00 · Auditoria inicial i procedència](00-auditoria-frontera-receptor-estranger-2026-10-16.md) — antecedent preservat.
- [Decisió funcional parcial](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md).
- [Evidència actual: 28/28 PASS classe matemàtica exacta, cens NO COMPROVAT](../../05-proves-i-evidencies/UC-087/2026-10-16-nif-control-28-pass.md).
- [Evidència anterior: 67/67 PASS guard amb auxiliars doblats i 16/16 PASS del runner pur fiscal](../../05-proves-i-evidencies/UC-087/2026-10-16-format-invisible-67-pass.md).
- [Evidència anterior: 52/52 PASS amb auxiliars doblats](../../05-proves-i-evidencies/UC-087/2026-10-16-guard-idotro-52-pass.md).
- [Evidència del tall previ: prova pura 11/11 PASS, blob exacte](../../05-proves-i-evidencies/UC-087/2026-10-16-presencia-unicode-11-pass.md).
- [Evidència històrica: XML/F2 114 PASS locals a un HEAD anterior](../../05-proves-i-evidencies/UC-087/2026-10-16-xml-f2-114-pass.json).

La captura/preflight #945 i la lectura immutable de rectificatives #880 **tenen codi publicat en branques, no a main**. La correcció explícita del document d'operador i la paritat Unicode/contracte V2 es troben a #944 i #852, també en branques; cap de les proves d'aquests fragments acredita desplegament o HMAC/SQL real. Queden integració/reconciliació coherent amb #944/#852/#856, validació i activació del circuit d'operador UC004 amb #944/#852, política documental/fiscal i verificació censal NIF, i verificacions d'entorn ajornades. Els PASS dels dossiers anteriors són històrics, no resultats transferibles al HEAD d'aquesta reauditoria. El runner real UC087 d'identificació publicat, byte-idèntic al Git blob actual de #942, té **67 PASS PHP** amb catàleg/SifException doblats; això **no** acredita el conjunt WEB/PAY, rectificatives, XML/XSD ni entorn. Els 11 PASS purs del tall 06 també són històrics i separats. En l'addenda 08 el Factory i l'InvoicePayloadValidator rebutgen també camps fiscals complets formats només per caràcters invisibles; hi ha 24 noves regressions preparades i 16/16 PASS del probe exacte, **no** PASS del Factory/Validator amb autoload complet. Les suites integrades dels tres fronts i les proves d'entorn resten NO EXECUTADES en el nou HEAD.
