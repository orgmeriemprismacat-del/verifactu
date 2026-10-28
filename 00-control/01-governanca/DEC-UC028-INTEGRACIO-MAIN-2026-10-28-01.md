# DEC-UC028-INTEGRACIO-MAIN-2026-10-28-01 — UC028: desenvolupament i merge selectiu

**Data:** 28/10/2026. **Estat:** ACORDADA EXPRESSAMENT per la responsable: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET. SI JA ESTA COMPLET INTEGRA'L AMB EL MAIN».

## Regla i abast

Autoritza integrar la PR #1390 quan estigui completa, només per al registre d'un **retorn monetari extern ja executat** en una factura existent: prova independent i custòdia, operador ACL/CSRF, HMAC, proposta i confirmació, REFUND únic amb N trams/assignacions, procedència, titular i consentiment, auditoria, replay i comunicació recuperable. No ordena devolucions al banc ni altera el circuit fiscal UC005/074.

El defecte de procedència indirecta del repositori compartit, propietat de #903, s'ha implementat a `431315be15166b26a5ce45d2da0bcd52f6679f11`; com que la PR #903 conté altres UCs parcials no fusionables, #1390 porta **exactament el mateix hunk de 14 línies**, sobre el ledger canònic que conserva els filtres de scopes. És una extracció coordinada, no una implementació competidora. Només un cas UC028 COMPLETED amb journal, evidència, claims, pagament, assignacions, origen, titular i hashes íntegres permet reconèixer un REFUND_EXIT indirecte **existent**. Mai autoritza una sortida genèrica nova ni accepta PREVIEWED; l'absència de la classe verificadora conserva el rebuig preexistent.

**SUPERADA PER aquesta decisió**, només per a UC028, la prohibició de merge de l'encàrrec EXEC-UC028-DESENVOLUPAMENT-2026-10-28-02 i el bloqueig de code compartit #903 per al registre de retorn. Els SHA històrics i les proves abans/després es preserven. No es fusiona en bloc #903, #927, #905 ni #1295.

**Proves executades:** 72 PASS de la combinació main + hunk exacte amb PHP 8.3.6/PDO simulat; 61 workflow, 40 notificacions, 42 lector CourseChange, 41 Cancellation, 34 signatures, 37 signador offline, 40 regressió manual, 59 Intranet i 13 navegador; 49/49 lints PHP. Són suites parcialment solapades i no es sumen. El blob final del ledger és `20ba6e18edf8d7678cae4e45aa379731df1dba90`, exactament el candidat assajat.

**Límit separat:** CREDIT_CREATE d'UC071 amb scope sobre traspassos físics sense scope pot fallar abans de qualsevol REFUND; #739/#927 conserven la incidència del productor/consumidor aliè. UC028 no crea aquell crèdit ni inventa drets; exigeix fonts ja persistides i verificables. Tampoc tanca els processos acadèmics, fiscals o d'execució bancària d'altres UCs.

**Estats:** DESENVOLUPAMENT COMPLET EN CANDIDATA; certificació A MAIN només després del merge i verificació SHA segons DEC-GOV-UC-DEV-2026-10-16-01. CI amb `steps=[]` no acredita proves (#235); MySQL real, concurrència, HTTP entre hosts, prova bancària, SMTP i hosting **NO EXECUTAT/AJORNAT** a #1396. No desplegament, FTP, DDL/migracions, flags, secrets, banc, AEAT ni correus reals.

[Abast, fases, proves i dependències](../../documentacio/04-casos-us/UC-028/07-tancament-desenvolupament-2026-10-28.md) · PR #1390 · #903 · #739 · #1396 · DEC-FRAC-2026-10-11-05.
