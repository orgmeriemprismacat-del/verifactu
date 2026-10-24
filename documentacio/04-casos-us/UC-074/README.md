# UC-074 · Classificar una correcció fiscal

**Auditoria independent 24/10/2026:** [recorregut i consolidació sobre `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`](2026-10-24-auditoria-consolidacio.md). El lot d'aquesta carpeta afegeix un guard d'igualtat de versió de política i proves pures a una **branca de PR**, no a `main` fins a merge autoritzat.

**Estat:** PARCIAL / NO-GO PRE-PROD. El productor canònic d'aprovació humana **RECTIFICATION** (R1/R3/R4) i dues entrades SIF estan presents a `main` després de la consolidació #824. Això no acredita tota l'UC-074, cap activació, dades d'entorn o execució MySQL/HTTP/AEAT. El classificador general entre cinc vies fiscals continua incomplet i **PENDENT VALIDACIÓ FISCAL**.

**Contractes:** [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [UC-005](../UC-005/README.md), [evidència i contractes fiscals](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md). La [fitxa](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-074.md) i l'[UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-074-classificar-correccio-fiscal.md) estan **pendents de revalidació**, no promoguts en bloc.

**SUPERADA PARCIALMENT PER #824:** l'afirmació històrica que `FiscalCorrectionClassifier` i `classify-correction.php` no existeixen a `main`; **NO superats** els pendents de criteri fiscal, classificació de vies no rectificatives, permisos i E2E.
