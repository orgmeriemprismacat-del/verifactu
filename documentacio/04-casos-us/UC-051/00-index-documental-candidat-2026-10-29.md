# UC-051 — Índex documental candidat i precedència de fonts

> **Tall GitHub final contrastat el 02/11:** `main@befc1c18e5e1120c3b4804986b54f874eb9cdacf`, manifest PAY `5c070b1f525664c3d47eff2e65bf24aafba7329e`: **1.505 SIF / 150 WEB / 765 WEB-runtime**, sense duplicats. Els canvis de l'últim delta són de WEB contacte i manifest; no hi ha ruta UC-051 en aquest delta. [Evidència amb el tall](evidencia-uc051-revalidacio-main-2026-11-02.json). Els números 760/762/764 del mateix dia representen talls successius, no configuració vigent.


> **Última revisió del 02/11:** cinc diagrames Mermaid **5/5 PASS de parsing real** (l'activitat, la seqüència, els estats, els components i l'ER); el parser ha reproduït un defecte de punts i coma al diagrama de seqüència, corregit. [Evidència amb comprovació exacta dels cinc blocs](evidencia-mermaid-sintaxi-2026-11-02.json). Render gràfic GitHub encara **NO VERIFICAT**. Reconsulta de `main@0654d87f`: manifest PAY **1.505 SIF / 150 WEB / 764 WEB-runtime**; recomptes anteriors del 02/11 històrics.


> **Última reconsulta 02/11 — main `5586b5c7`:** la branca documental ja incorpora els 10 commits nous al merge de branca `c928a5e715dcea6a5cc47fcbe9f4010db93885ef`. Manifest PAY actual: **1.505 SIF / 150 WEB / 762 WEB-runtime** (0 duplicats, 4/4 rutes UC-051 declarades). El [JSON d'evidència](evidencia-uc051-revalidacio-main-2026-11-02.json) conté el tall de les dues reconsultes d'avui. El 1.505/150/760 de la revisió anterior queda com a fotografia intermèdia.


> **ACTUALITZACIÓ 02/11/2026 — NOU MAIN:** [revalidació del SHA `dd9fb575`, manifest PAY 1.505/150/760, 16 comprovacions estàtiques i gates](2026-11-02-revalidacio-main-manifest-i-gates.md) · [evidència JSON del nou tall](evidencia-uc051-revalidacio-main-2026-11-02.json). Les xifres del 18 i 29 d'octubre són històriques. #1421 continua DRAFT, sense fusió a main ni proves bancàries.


**Data:** 29/10/2026 · **main de comparació:** `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` · **Estat:** únicament a [PR #1421](https://github.com/orgmeriemprismacat-del/verifactu/pull/1421) fins a fusió autoritzada. **No substitueix automàticament [README.md](README.md)**, que està afectat per una altra PR oberta (#1158).

## 1. Ruta de lectura de la documentació UC-051

| Ordre | Document | Ús |
| --- | --- | --- |
| 1 | [Especificació funcional i contracte HTTP](2026-10-29-especificacio-funcional-i-contracte-http.md) | Objectiu, actors, pre/postcondicions, estats, fluxos, excepcions, entrada, sortida i responsables |
| 2 | [UML contrastat post-UC086](2026-10-29-uml-contrastat-post-uc086.md) | Activitat, seqüència, estats, components i ER lògic; no substitueix el DDL |
| 3 | [Criteris d'acceptació i matriu de proves](2026-10-29-criteris-acceptacio-matriu-proves.md) | 24 criteris, fonts de tests, evidències històriques i gates NO EXECUTAT |
| 4 | [Runbook d'observabilitat i recuperació](2026-10-29-runbook-observabilitat-i-recuperacio.md) | Consultes només de lectura, correlació d'incidències i prohibicions de replay/settlement manual |
| 5 | [Encaix Veri*Factu/SIF](2026-10-29-encaix-verifactu-sif-i-control-documental.md) | Impacte fiscal indirecte, obligacions legals globals i controls tècnics interns |
| 6 | [Diccionari de persistència, claus i transaccions](2026-11-02-diccionari-persistencia-i-fronteres-transaccionals.md) | Model físic contrastat, restriccions reals, correlacions i COMMIT independents |
| 7 | [Auditoria, inventari i matriu traçabilitat](2026-10-29-auditoria-documental-traçabilitat-post-uc086.md) | SHA, font de veritat, dependències, contradiccions, cobertura i accions pendents |

**Històric integrat a main:** [estat postmerge de 18/10](2026-10-18-estat-postmerge-main.md), [composició/manifest](2026-10-18-composicio-receptor-manifest-main.md), [120 PASS en vuit runners al tall 17/10](evidencia-php-8-runners-2026-10-17.json), [contracte Redsys de caducitat i primera autorització REVIEW](../../03-contractes-i-integracions/REDSYS-CALLBACKS-CADUCATS-2026-10-12.md).

**Fonts pendents/històriques, no promocionables com a estat executable:** [fitxa funcional antiga](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-051.md) i [UML antic](../../../documentacio-pendent-validacio/07-uml-integrat/uc-051-callback-redsys-anomal.md). Els seus fragments que neguen comprovació de `EXPIRES_AT` o descriuen un operador que confirma la recepció queden **SUPERATS EN COMPORTAMENT** pel codi canònic; la procedència històrica es conserva.

## 2. Estats de les PR i compatibilitat

| Font | Estat consultat | Aplicació |
| --- | --- | --- |
| [#968](https://github.com/orgmeriemprismacat-del/verifactu/pull/968) | MERGED | Codi receptor i quarantena original, no reprendre codi dels antics blobs |
| [#1148](https://github.com/orgmeriemprismacat-del/verifactu/pull/1148) | MERGED | Dossier postmerge del 18/10 |
| [#1158](https://github.com/orgmeriemprismacat-del/verifactu/pull/1158) | OPEN / DRAFT | Dossier de proves de 25 PASS i README a la seva branca, **no integrats** |
| [#1421](https://github.com/orgmeriemprismacat-del/verifactu/pull/1421) | OPEN / DRAFT | Aquest índex i annexos del 29/10 post-UC-086/UC-013 |
| [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) | OPEN | Dependència GRUP; no considerar el front complet integrat |
| [#1085](https://github.com/orgmeriemprismacat-del/verifactu/issues/1085) | OPEN | QA MySQL, concurrència, Redsys sandbox, release i entorns |

### Reconciliació segura del README

La PR #1158 modifica `documentacio/04-casos-us/UC-051/README.md`, a més del seu dossier de reauditoria i el JSON de proves de 25 PASS. **Cap dels documents de #1421 substitueix aquests tres fitxers.** Aquest índex és un punt d'entrada temporal deliberat, per no introduir solapaments mentre #1158 està oberta.

**Després de resoldre #1158:** revisar `main` i l'SHA del README resultant, posar-hi un únic apartat destacat amb enllaços als annexos del 29/10 i la seva precedència, preservar els resultats del 18/10 com a històrics, i eliminar/convertir aquest índex provisional només si es pot fer sense trencar enllaços.

## 3. Qualificació separada per dimensió

| Dimensió | Estat verificat |
| --- | --- |
| Codi d'entrada i de quarantena | Integrat a main al tall consultat, amb canvis UC-086 del 26/10 |
| Documentació del 29/10 | **PREPARADA EN PR #1421**; no forma part de main |
| UML post-UC086 | Cinc Mermaid versionats a la PR; validació de renderització real pendent |
| Proves del receptor | 120/120 offline històrics; nova reexecució sobre SHA 29/10 no feta |
| Proves de #1158 | 25/25 històrics a la seva PR, no main |
| MySQL concurrent, Redsys sandbox, worker integrat, PRE/PROD | No acreditats dins d'aquest treball; issue #1085 |
| Obligacions fiscals | Responsabilitat del SIF global i de la versió/modalitat efectiva; no declaració responsable per UC |

**Regla de tancament:** DOCUMENTACIÓ PREPARADA no és DOCUMENTACIÓ COMPLETA A MAIN; cap prova nova s'infereix dels diagrames o de la presència d'un runner. Cap merge, migració, flag, FTP o canvi funcional es produeix per aquest índex.

## 4. Evidència de sintaxi Mermaid validada el 02/11

- [Resultats Mermaid 5/5 del parser real](evidencia-mermaid-sintaxi-2026-11-02.json) i [cinc blocs de font](2026-10-29-uml-contrastat-post-uc086.md). La sintaxi s'ha comprovat amb `mermaid.parse` i checksum per bloc; **el render visual GitHub continua pendent**.

## 5. Evidència tècnica de l'auditoria documental

- [JSON de comprovacions estàtiques i SHA dels documents](evidencia-auditoria-documental-estatica-2026-10-29.json): enllaços locals, destinacions del repositori, blocs Mermaid i límits explícits. **No s'ha executat un renderer Mermaid, PHPUnit/MySQL ni Redsys en aquesta comprovació.**
