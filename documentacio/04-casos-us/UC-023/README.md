# UC-023 — Registrar fracció

**Registre manual sobre factura existent: implementació de desenvolupament coordinada en #929 i #903. UC global parcial, sense activació.**

- [Connexió actual del workspace, contracte de reintent, fons, configuració i proves](2026-10-16-connexio-workspace-dedicada.md).
- [Gate de família fiscal activa (17/10): noves fraccions, rectificatives, replay i evidència local](2026-10-17-gate-familia-fiscal-i-replay.md).
- [Primera F1 manual: evidència independent, DS_ORDER prohibit i comprovació de rebut ja reclamat](2026-10-18-evidencia-manual-f1-sense-redsys.md): gate de només lectura, regressions incloses ara al runner de 37 casos definits; cap emissor/atestador operatiu ni nova F1.
- [Primera fracció manual sense factura (18/10): prevalidació executiva, barrera ISSUE_AND_PAY, SHA i emissor pendent](2026-10-18-primera-fraccio-manual-sense-factura.md).
- [Lector d'atestació independent signada (20/10): 46 PASS locals, dades/fonts externes i emissor encara NO-GO](2026-10-20-lector-atestacio-independent.md).
- [Contracte atòmic de primera F1 MANUAL (20/10): 133 PASS locals, font signada, entorn SIF físic, transacció original, línies E1 i auditoria; emissor fiscal canònic pendent](2026-10-20-tancament-branca-contracte-atomic.md).
- [Prova precommit del graf fiscal (21/10): ALTA, hash canònic, cadena i cua AEAT; 16 PASS natius + 192 casos integrats preparats i pendents d'execució](../../05-proves-i-evidencies/UC-023/2026-10-21-integritat-alta-cadena-cua-static.md).
- [Autorització per intersecció de rols i llista autenticada obligatòria (21/10)](2026-10-21-autoritzacio-privilegis-emissor-manual.md): implementació a #929; 12 PASS del fragment de política, runner complet 144 preparat i NO EXECUTAT; fiscal MANUAL pendent.
- [Revalidació del handoff (21/10): resultat del callback sense sobreescriure la verificació, transacció conservada fins després d'auditoria i recuperació COMMIT+THROW](2026-10-21-handoff-audit-transaccio-i-replay.md): 3 regressions noves en #929, runner 197 preparat, NO EXECUTAT en aquest tall.
- [Primera F1 manual des de preu SIF congelat i snapshot E1](2026-10-19-esborrany-primer-rebut-sif-congelat.md): constructor de preu/descomptes, gate de rebut independent, assembler fiscal canònic i bloqueig del generic issuer; **sense emissió ni pagament**.
- [Projecció WEB UC-023 de múltiples F1 i contracte congelat SIF, 74 PASS offline (#903)](https://github.com/orgmeriemprismacat-del/verifactu/blob/fix/uc002-confirmed-workspace-projection-20261015/documentacio/04-casos-us/UC-002/2026-10-18-projeccio-familia-f1-uc023.md): consumidor propietari separat; en aquesta #929 només hi ha el handoff post-COMMIT opcional, mai un segon CHARGE.
- [Handoff post-COMMIT SIF→WEB i preservació del rebut confirmat](2026-10-18-handoff-projeccio-web-multif1.md): un sol gateway CHARGE, PENDING/REVIEW en errors WEB, `retry_payment=false`, no merge.
- [Evidència PHP local byte-idèntica](../../05-proves-i-evidencies/UC-023/2026-10-17-policy-local-php84.md): `php sif/tests/run-uc023-policies-no-db.php`, 6 PASS; no substitueix MySQL/E2E.
- [Correcció del rebut directe: referència externa obligatòria per a altes noves](../../05-proves-i-evidencies/UC-023/2026-10-18-referencia-externa-directe-php84.md): 5 PASS PHP de política; compatibilitat de replay històric, sense certificació bancària.
- [Registre genèric UC-002 només per replay d'INSTALLMENT_PAYMENT](https://github.com/orgmeriemprismacat-del/verifactu/blob/fix/uc002-confirmed-workspace-projection-20261015/documentacio/04-casos-us/UC-002/2026-10-18-uc023-replay-nomes-endpoint-generic.md): correcció a #903, 25 PASS amb PDO simulat; les altes noves pertanyen a #929.
- [Avís explícit de fracció tipificat a la PR propietària #903](https://github.com/orgmeriemprismacat-del/verifactu/blob/fix/uc002-confirmed-workspace-projection-20261015/documentacio/04-casos-us/UC-002/2026-10-17-notificacio-tipificada-uc023.md): mateix outbox/worker que el rebut ordinari, nou template i opt-ins; **només en branca, sense SMTP, activació ni merge**.
- [Auditoria i històric de procedència, SHA i correccions](2026-10-15-auditoria-consolidacio-main-i-origens.md).

El consumidor propietari #903 deriva les fraccions a la ruta dedicada de #929, conservant el payload/clau/hash i el mateix writer de lots en transacció. El registre conserva la factura i el rebut; no reemet F1. El client compartit i els fluxos ordinaris es preserven.

PASS locals: 24 tests SIF, 52 comprovacions legacy, 18 d'envelope/configuració, 10 del signador real capturat sense xarxa; en combinació amb #903, 15 de canal/resultat i 21 del seu ACK existent. 12 lint PHP PASS del lot actual. No sumar aquests resultats com si fossin E2E.

NO EXECUTAT en el tall 19/10: runners complets de 37 casos (evidència) i 15 casos (payload E1), MySQL, concurrència, rollback de BD, HTTP/TLS/HMAC amb nonce real, navegador i serveis externs. Els 22 PASS nous són smokes de dos components amb dependències simulades, no proves fiscals reals. Fixtures d'integració afegides i pendents. Les entrades continuen en 503/410.

Pendents separats: integració de les PR, configuració/dades i proves d'entorn; avisos/projecció del canal propietari; variants compartides i lifecycle #702. Cap merge, desplegament, FTP, migració o flag activat.
