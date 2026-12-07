## Finalitat i abast

**Abast acotat el 26/10/2026:** DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01. La implementació de baixes UC-027/072 i canvis UC-026/071 (economia UC-006) correspon als seus fronts i no és criteri de tancament d’aquesta PR; es preserva l’auditoria com a traspàs. La verificació d’entorn es farà quan es pengi el codi, separada de completar la implementació i les proves locals.

Lots 1, 2, 3, 4, 5 i 6 de la reconstrucció de l'antiga pantalla «Anul·lar factura»: nova pantalla consumidora factura-tractament.php amb consulta immutable SIF, última classificació exposada (execució booleana/desconeguda), context canònic d’orígens/assignacions, navegació original/rectificativa amb permisos independents, documents vinculats/descàrrega PDF pel proxy existent, estats de cobrament/AEAT i divergència declarada per SIF, i esborrany temporal dels fets amb avís de sortida. El POST de lectura accepta exactament UUID o número visible. La cerca per número fixa criteri exacte i límit 2, exigeix unicitat i rerelectura autoritativa UUID/número amb permisos revalidats; no genera, classifica, aprova, rectifica o retorna diners.

La resposta actual de consulta exposa una decisió ja registrada, no una proposta nova. La UI ho distingeix explícitament. Proposta/confirmació continuen bloquejades fins al contracte propietari UC-074 i permisos reals; el backend rebutja accions, rols, correccions o fets del navegador. No es modifica UC-074 ni cap fitxer propietat de #1296/#1313/#880. Inclou l'auditoria prèvia i els seus SHA, SQL, dependències i contracte de pantalles.

## Decisions del projecte

Criteri de tancament del circuit comú ratificat a DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01: integració amb UC-005/075/076, UC-001/004, evidència de NO_FISCAL_EFFECT i revisió/UC-008/081; futurs iniciadors de baixa/canvi reutilitzen el mateix contracte. Aquesta PR de consulta no declara encara completa aquesta integració.

Revisió acotada UC-074 del 26/10: `uc074-revisio-acotada-20261026.md`, manifest i logs. 79 PASS de runners existents (main i refs #1296/#1313 separats); diagnòstic offline nou amb **1 control PASS / 2 FAIL de contracte**: snapshot absent a l’aprovació alternativa i no-efecte ocult pel lector. No és un test d’execució de productors/BD ni prova que totes les vies estiguin integrades. Les correccions es deriven als propietaris dels serveis, sense PR competidora. Estats informats: UC-001 implementada, UC-004 pendent i UC-008/081 en curs; UC-005/075/076 es revisaran després.

- [x] AGENTS.md, registre i protocol canònic revisats.
- [x] Decisions 02/06 i 18/06/2026 i ratificació de pantalla/rols DEC-UC074-APROVACIO-ROLS-2026-10-24-01 (#1296, encara no integrada) respectades.
- [x] Autorització expressa de la responsable per començar la implementació, registrada al dossier implementacio-lot1.md.
- [x] Abast de factures i separació de verificació d’entorn registrats a 00-control/01-governanca/DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01.md.
- [x] Cap regla fiscal nova ni segon classificador. PENDENT VALIDACIÓ FISCAL quan el tractament material requereixi assessorament.

## Verificació i estat real

DOCUMENTAT: documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/implementacio-lot1.md, implementacio-lot2.md, implementacio-lot3.md, implementacio-lot4.md, implementacio-lot5.md, implementacio-lot6.md i evidències separades per lot.
IMPLEMENTAT: pantalla, recursos locals, adaptador/proxy read-only i proves en aquesta branca.
PROVAT: PHP pur 90 PASS; projector de context 58 PASS; família fiscal 41 PASS; documents/PDF 83 PASS; estats/identitat 82 PASS; Chromium real 40 + 14 + 11 grups PASS; HTTP real 65 PASS; composició Chromium + PHP + gate/origen/descàrrega PDF PASS (sessió i SIF de fixture); lint del lot actual 4 PASS (lots previs documentats). Retirada preexistent 80+6 PASS.
VERIFICAT: UUID i resposta coincident, allowlist sense dades bancàries, provider, DS_ORDER, XML o correcció executable; assignacions i relacions canòniques sense totals/refund inferit; graf familiar complet coherent i navegació UUID amb nova ACL, propietari UUID de línies/registre/documents validat, estats independents i divergència sense recalcular, execució desconeguda preservada, MIME/mida validats, avís de sortida amb esborrany, mateix origen amb capçalera AJAX, gates/pins existents, redacció MINIMAL preservada, XSS, esborrany sense storage/xarxa i protecció de respostes antigues.
DESPLEGAT/ACTIVAT: NO. Cap migració, merge, FTP, dades de PrisMa, flags o pins operatius.

## Dependències i límits

- #1296 versió de política i rols; #1313 productor NO_FISCAL_EFFECT; #880 adaptador UC-005: intactes.
- Cap canvi a monòlits, original/, codi-drive/, SIF, JS existent fixat per SHA, pins o tombstones.
- Nova pàgina amb enllaç des de Consulta de factures; cap canvi de menú global ni .htaccess. Recurs JS/CSS v6. PDF READY/ARCHIVED només; CREATED/XML/QR com a metadades. Cap generació; la descàrrega revalida permisos al proxy existent i pot escriure auditoria d’accés canònica, sense mutació fiscal/econòmica. DEC-UC078-FORMATS-2026-10-16-01 preservada. Projecció MINIMAL preservada; pagaments repetits no es sumen ni es dedupliquen. Utilitza autorització de consulta UC-001/007; aquesta no concedeix aprovació.
- Connexió de proposta/aprovació/execució: pendent del contracte UC-074 i executors propietaris, dependència d’implementació d’aquesta pantalla. Baixa/canvi: fora de l’abast actiu, als seus UC. Sessió/rols reals, HMAC contra PAY-DEV i entorns de PrisMa: NO EXECUTAT/AJORNAT fins que es pengi el codi; no és un bloqueig de programació.
- API GitHub denegada per proxy impedeix inventari global d'OPEN; refs i diffs específics inspeccionats i sense col·lisió dels camins nous. No confondre una ref de PR amb estat obert.

Circuit fiscal complet NO-GO. Aquesta draft és revisió de codi, no autorització per activar la pantalla ni els flags.
