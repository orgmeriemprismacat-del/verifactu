> **27/10/2026 · UC005 reconciliada amb main159, en candidates:** [canvis, fonts i límits](2026-10-27-uc005-main159-owner.md). 43 runners locals PASS en composició selectiva; font revisada vinculada sota lock, un únic formulari i aportacions UC075/076 preservades. SUPERADA PER aquest tall l'acreditació de main46 per al main nou. No integrat aquest lot ni desplegat; entorn i CI separats.

> **Reconciliació vigent amb main46 (26/10):** [circuit comú preservat, snapshot estricte i proves](2026-10-26-main46-owner.md). La revisió manual explícita ja està integrada a main; aquests deltes de #1296 són candidates. SUPERADA PARCIALMENT la manca de circuit manual, sense classificació jurídica automàtica ni desplegament.

> **Increment de proposta (26/10):** [UC074-RECIPIENT-PROPOSAL-V1](2026-10-26-recipient-proposal-owner.md), productor/aprovació dins #1296, 20 PASS offline. Consumidor Intranet separat. SUPERADA PARCIALMENT la manca de proposta només per destinatari R4/S; no main, no circuit general complet.

> **CONTINUACIÓ 26/10 — contracte UC005 dins #1296:** [snapshot executable, normalització compartida i línies fiscals](2026-10-26-rectification-snapshot-owner.md). 26 PASS offline propis i 30 amb helpers #880; no MySQL/HTTP ni confirm complet. SUPERADA PARCIALMENT la manca de snapshot al productor alternatiu i de línies al lector, només a la candidata. Main i circuit comú continuen parcials; sense merge/DDL/flags/deploy.

# UC-074 · Classificar una correcció fiscal

**Decisió expressa del 24/10/2026:** Secretaria, Gestió i Facturació poden aprovar les **classificacions fiscals ordinàries** amb ACL específica; davant una factura emesa, mostrar proposta fiscal segons els fets i requerir confirmació humana abans d'executar. L'antiga pantalla `anul·lar factura` **s'ha de redissenyar pel front propietari**, no reutilitzar-la sense canvis. [Decisió amb antecedents i límits](../../../00-control/01-governanca/DEC-UC074-APROVACIO-ROLS-2026-10-24-01.md). L'índex general compartit queda pendent de reconciliació en la integració; cap merge ni flags.

**Auditoria independent 24/10/2026:** [recorregut i consolidació sobre `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`](2026-10-24-auditoria-consolidacio.md). El lot d'aquesta carpeta afegeix un guard d'igualtat de versió de política i proves pures a una **branca de PR**, no a `main` fins a merge autoritzat.

**Estat:** PARCIAL / NO-GO PRE-PROD. El productor canònic d'aprovació humana **RECTIFICATION** (R1/R3/R4) i dues entrades SIF estan presents a `main` després de la consolidació #824. Això no acredita tota l'UC-074, cap activació, dades d'entorn o execució MySQL/HTTP/AEAT. El classificador general entre cinc vies fiscals continua incomplet i **PENDENT VALIDACIÓ FISCAL**.

**Contractes:** [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [UC-005](../UC-005/README.md), [evidència i contractes fiscals](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md). La [fitxa](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-074.md) i l'[UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-074-classificar-correccio-fiscal.md) estan **pendents de revalidació**, no promoguts en bloc.

**SUPERADA PARCIALMENT PER #824:** l'afirmació històrica que `FiscalCorrectionClassifier` i `classify-correction.php` no existeixen a `main`; **NO superats** els pendents de criteri fiscal, classificació de vies no rectificatives, permisos i E2E.
