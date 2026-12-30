# UC-047 — Resum postcommit SIF → WEB/llegat

**Estat verificat el 29/10/2026:** implementació UC-047 integrada a `main` mitjançant [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946), `merged=true` (26/10/2026, `bf529eff422da73372b4441a9e2944f9456cd4b8`), i integració compartida [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), `merged=true` (27/10/2026). SHA de `main` auditat: [`6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`](https://github.com/orgmeriemprismacat-del/verifactu/commit/6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7). **Documentació viva preparada en PR:** [fitxa](27-fitxa-funcional-tecnica-vigent-2026-10-29.md), [UML](28-uml-operatiu-vigent-2026-10-29.md), [auditoria](29-matriu-auditoria-2026-10-29.md), [contractes](30-contractes-interns-cli-i-errors-2026-10-29.md), [runbook](31-runbook-migracions-i-recuperacio-2026-10-29.md) i [proves](32-matriu-proves-i-evidencies-2026-10-29.md). **Validació MySQL8, HTTP/DEV/PRE, migracions aplicades, flags activades i desplegament: no acreditats.** Les frases antigues «candidata no integrada» dels annexos datats són històriques, no l'estat de `main` actual.

## Documentació viva i consolidada (branca de la PR #1419)

- [**Fitxa funcional i tècnica viva, amb estat main del 29/10, errors, criteris d'acceptació, proves i impacte fiscal**](27-fitxa-funcional-tecnica-vigent-2026-10-29.md).
- [**UML actual (6 diagrames Mermaid): casos, activitat, seqüència, estats, components i ER**](28-uml-operatiu-vigent-2026-10-29.md) · [evidència parser Mermaid 6/6](../../05-proves-i-evidencies/UC-047/2026-10-29-mermaid-syntax-parser.json) (6/6 sintaxi, render visual pendent).
- [**Auditoria documental: SHA, PR, inventari, cobertura, traçabilitat i pendents**](29-matriu-auditoria-2026-10-29.md).
- [**Contractes PHP/CLI, lectura WEB, resultats i errors exactes (30)**](30-contractes-interns-cli-i-errors-2026-10-29.md).
- [**Runbook segur de migracions, gates i recuperació, sense desplegament (31)**](31-runbook-migracions-i-recuperacio-2026-10-29.md).
- [**Matriu de proves funcionals i d'entorn, amb evidències i pendents (32)**](32-matriu-proves-i-evidencies-2026-10-29.md).

## Documents cronològics i antecedents (conservar SHA i estat del moment)

Els documents següents són fotografies històriques del seu tall. Els seus títols, PASS i descripcions de PR **no acrediten per si sols** l'estat actual de `main` o d'un desplegament.

- [Regla aprovada i consumidor WEB segons el tall 16/10 (històric)(03-estat-vigent-versionat-2026-10-16.md).
- [Seqüència UML revalidada: commit SIF, journal, postverificació, conflictes i recuperació](04-sequencia-postcommit-i-errors-2026-10-18.md).
- [Regressió històrica d'historial WEB orfe consolidada des de #1169 (18 PASS en aquell tall)](06-regressio-historial-orfe-reader-2026-10-18.md).
- [Correcció del lector amb historial WEB orfe i regressió executada (NO-GO d'entorn)](07-correccio-lector-historial-orfe-2026-10-18.md).
- [Validació de PROJECTION_KEY entre estat WEB i història, 7 PASS locals i límits](08-verificacio-projection-key-2026-10-18.md).
- [Preflight del writer WEB abans del projector monetari Redsys; 9 PASS PHP amb processador real](09-preflight-writer-abans-projector-monetari-2026-10-18.md).
- [Separació de les tres sessions SIF/WEB, sense PDO compartits, amb 17 PASS PHP focalitzats](10-frontera-sessions-sif-web-2026-10-18.md).
- [Postcondicions del journal SIF abans de VERIFIED: 6 PASS d'un banc de mètode exacte, suite completa pendent](11-journal-checkpoint-postcondicions-2026-10-19.md).
- [Reconciliació selectiva de 63 fitxers amb main 19/10: zero commits enrere, sense merge](12-reconciliacio-main-2026-10-19.md).
- [Postcondicions de beginAttempt, reopen i supersede contra updates SQL silenciosos; proves pendents](13-transicions-journal-postcondicions-2026-10-21.md).
- [Codi propi consolidat a 21/10, contracte de composició del worker i NO-GO de #976](14-codi-propi-i-contracte-release-2026-10-21.md).
- [Tall de codi propietari reconciliat amb main, gates executats acotadament i handoff a #976](15-tall-final-codi-propi-2026-10-21.md).
- [Gate de mutacions del worker al workflow, sense executar el worker bancari](16-worker-release-mutations-ci-2026-10-21.md).
- [111 comprovacions PHP reals amb SHA verificats en set executables i límits de cobertura](17-contractes-reals-111-pass-2026-10-21.md).
- [**Tall 21/10:** consumidor WEB REGAL real i 152 PASS en vuit processos PHP, amb límits explícits](18-consumidor-regal-152-pass-2026-10-21.md).
- [**Cursor de revisió SIF:** postcondició contra UPDATE silenciós, 15 PASS específics i 167 PASS focals](19-cursor-revisio-167-pass-2026-10-21.md).
- [**Cursor íntegre:** SHA anterior i sentinella CHAR(64), 19 PASS de cursor i 171 PASS PHP focals](20-cursor-hash-integritat-171-pass-2026-10-21.md).
- [**Journal:** estats terminals i ítems comprovats abans de WEB, 184 PASS focals i #1169 consolidada](21-journal-invariants-184-pass-2026-10-21.md).
- [**Journal:** integritat UUID header/payload i límit SQL INT, comprovació de mètode 5/4→9/0](22-guard-identitat-journal-i-limits-int-2026-10-22.md).
- [**Checkpoint:** codis d'error coherents amb VERIFIED/RETRY/REVIEW, prevalidació 12/12 i reconciliació amb main (94 fitxers)](23-error-code-i-reconciliacio-main-2026-10-22.md).
- [**Tall 23/10:** reconciliació selectiva amb main, correcció dels marcadors per estat, regressió red/green delimitada i nou estat de la composició #976](24-reconciliacio-main-notes-per-estat-2026-10-23.md).
- [**Tall OFF/ON UC-015 PACK (26/10):** regressió del writer obligatori amb flag OFF, compatibilitat legacy i noves proves PHP enfocades](25-cutover-off-on-pack-2026-10-26.md).
- [Connexió WEB d'escriptura amb permisos separats (NO-GO fins a configuració i validació)](05-frontera-credencials-escriptura-web-2026-10-18.md).
- [Journal durable i recuperació; fotografia anterior, regla pendent superada pel dossier 03](02-journal-i-recuperacio-2026-10-16.md).
- [Reauditoria de main i signatures CLI](01-reauditoria-main-cli-2026-10-16.md).
- [Auditoria i addendes precedents conservades](00-auditoria-postcommit-2026-10-16.md).
- [Fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-047.md).
- [UML històric parcialment superat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-047-sincronitzar-estat-cap-llegat.md).

La regla vigent és l'últim estat confirmat SIF, amb revisions operatives creixents, historial i reintents sense regressió (DEC-UC047-STATE-2026-10-16-01). Recuperar/refrescar el resum no emet ni cobra. Les proves locals no substitueixen MySQL, HTTP, reconciliació amb main ni autorització de migracions/desplegament.

