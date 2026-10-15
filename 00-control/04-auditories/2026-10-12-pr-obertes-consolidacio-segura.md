# Auditoria de PR obertes — 12/10/2026

## DEC-PR-HYGIENE-2026-10-12-01

ACORDADA quant a l'encàrrec de Meriem: «AUDITA LES PRS ANTIGUES ... FUSIONAR-LES O TANCAR-LES. DEIXA ... LES QUALS ESTEM TREBALLANT ARA MATEIX».

Abast: higiene de PR, sense canviar contractes fiscals, codi executable, flags o desplegament. Conservar branques i commits. No tancar una PR només per antiguitat/conflicte o per haver recuperat parcialment el seu codi. Tancar candidates redundants amb prova d'ascendència, preservant una successora oberta i reorientada a main. Alternativa descartada: fusió massiva o tancament per títols semblants.

## Evidència i límits

Inventari: 71 PR obertes; metadades individuals i comparacions Git de les 71 amb main, més 29 comparacions entre candidates. Main observat a les comparacions: `45afc35cbdf081175bd997c9a5b71bddceb3d4d9`. 61 amb conflictes, 10 mergeable contra la seva base (no necessàriament main). Totes 71 divergeixen de main: això NO prova absència d'integracions per squash o recuperació selectiva. Revisats AGENTS, protocol, registre de decisions i README.

Aquesta és auditoria d'inventari/dependències/ascendència, NO revisió completa de tots els hunks ni certificació funcional. No s'han executat tests PHP/MySQL ni CI. Checkout Git local no disponible (autenticació del proxy requerida); connector GitHub sí operatiu. Cap fusió funcional autoritzada tècnicament per aquesta evidència.

## Consolidacions verificades

- #215 → #386: cap antic `bbe8538b42bbb53403a32bb23639fc9083011873` és avantpassat del cap successor `55e4c2473a8177f99af36ef1b8073aa78dafbe89`, behind=0. Revalidats els dos caps abans d'actuar. Reorientar successora a main i tancar antiga sense esborrar branca; successora conserva DRAFT/NO-GO i tots els pendents.
- #224 → #393: cap antic `1de72fc81b3ecca094cf9d43c182307cb9e6a180` és avantpassat del cap successor `1a30673c76bed3bdcb316fbb3a8d2e83ea020695`, behind=0. Revalidats els dos caps abans d'actuar. Reorientar successora a main i tancar antiga sense esborrar branca; successora conserva DRAFT/NO-GO i tots els pendents.
- #229 → #242: cap antic `39cdc906581fe14112175e27ca3deec4139695e6` és avantpassat del cap successor `6442f447d50a6ba1dfba2f8241c01b1c8a7d1b67`, behind=0. Revalidats els dos caps abans d'actuar. Reorientar successora a main i tancar antiga sense esborrar branca; successora conserva DRAFT/NO-GO i tots els pendents.

## Treball actiu preservat

Privadesa #666/#678 i fonts #271/#612; lock #681 amb fonts #144/#633; PACK/GRUP #687/#690 i fonts #216/#240/#627/#658; atribució #629; checkout #211/#227; reconciliació AEAT #313/#316/#324/#381/#541. No tocar aquestes PR en aquesta neteja. #687 és avantpassat de #690, però és una dependència activa: es preserva expressament. #313 també és avantpassat de #316, però es conserva amb #324, que divergeix de #316.

## Dependències que impedeixen tancar per simple substitució

#210 → #234 divergeix (17 commits exclusius al cap #210); #317 → #343 divergeix (35); #633 → #681 divergeix (1); #627 → #687 divergeix (9). La divergència exigeix contrast de contingut i no significa necessàriament funcionalitat absent. Fonts antigues grans #140/#143/#144/#147/#152/#156/#166 i candidates successores requereixen matriu de deltes per fitxer, incloent documents moguts i migracions. No fusionar en bloc codi-drive/original ni restaurar snapshots de serveis fiscals antics.

## Inventari complet i següent acció

| PR | Títol | Base | Ahead / behind main | Dictamen |
|---|---|---|---|---|
| [#140](https://github.com/orgmeriemprismacat-del/verifactu/pull/140) | feat(UC-012): auditoria + cicle SIF de morositat i reclamació | main | 110 / 3259 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#143](https://github.com/orgmeriemprismacat-del/verifactu/pull/143) | Auditoria UC-019 — validar afiliació USOC | main | 92 / 3259 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#144](https://github.com/orgmeriemprismacat-del/verifactu/pull/144) | Auditoria UC-021: empresa/responsable, Redsys, ledger i AEAT | main | 81 / 3167 | PRESERVAR treball actiu / dependència |
| [#147](https://github.com/orgmeriemprismacat-del/verifactu/pull/147) | UC-016: auditoria, invariants de grup i traçabilitat ACTUAL/FINAL | main | 98 / 3167 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#152](https://github.com/orgmeriemprismacat-del/verifactu/pull/152) | audit(UC-013): tancament reconciliat sobre main 2026-10-04 | main | 46 / 3167 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156) | audit(UC-003): Redsys asíncron, factura UC-004 prèvia i hardening (rebased) | main | 57 / 3189 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#160](https://github.com/orgmeriemprismacat-del/verifactu/pull/160) | audit(UC-018): revalidació exhaustiva, hardening web i traçabilitat final | main | 3 / 1196 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#166](https://github.com/orgmeriemprismacat-del/verifactu/pull/166) | audit(UC-004): revalidació exhaustiva ACTUAL/FINAL sobre main 2026-10-04 | main | 111 / 1125 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#170](https://github.com/orgmeriemprismacat-del/verifactu/pull/170) | Auditoria UC-022: transferències segures i preproducció | main | 1 / 1125 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#174](https://github.com/orgmeriemprismacat-del/verifactu/pull/174) | audit(uc-024): completar flux segur de cobrament de reclamació | main | 2 / 1125 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#180](https://github.com/orgmeriemprismacat-del/verifactu/pull/180) | AEAT compliance: mapper fiscal central, PDF/QR, entorns i correccions | main | 93 / 1125 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#210](https://github.com/orgmeriemprismacat-del/verifactu/pull/210) | UC-016: tancar checkout GRUP, ledger per participant i sync post-SIF | main | 65 / 1085 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211) | audit(UC-003): delivery package on current main | main | 125 / 1085 | PRESERVAR treball actiu / dependència |
| [#213](https://github.com/orgmeriemprismacat-del/verifactu/pull/213) | UC-009 · hardening TEST/PROD, ledger, preflight i revalidació final | main | 214 / 1085 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#215](https://github.com/orgmeriemprismacat-del/verifactu/pull/215) | UC-002: tancament funcional, ledger per ID_INSC i paquet d’acceptació | main | 202 / 1085 | Consolidar i tancar → #386 |
| [#216](https://github.com/orgmeriemprismacat-del/verifactu/pull/216) | UC-015 · SEC-015-02 + acceptació dirigida DS_ORDER · frontera PACK/GRUP | main | 218 / 1085 | PRESERVAR treball actiu / dependència |
| [#218](https://github.com/orgmeriemprismacat-del/verifactu/pull/218) | fix(UC-005): tanca gaps tècnics, productor UC-074 i evidència E2E | main | 323 / 1085 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#219](https://github.com/orgmeriemprismacat-del/verifactu/pull/219) | UC-007: tancament documental i CI dirigit | main | 253 / 1085 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#221](https://github.com/orgmeriemprismacat-del/verifactu/pull/221) | audit(UC-004): tancar mancances documentals i A004-P06 | main | 201 / 1085 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#222](https://github.com/orgmeriemprismacat-del/verifactu/pull/222) | UC-011: tancar identitat legacy i reconciliar documentació | main | 229 / 1085 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#223](https://github.com/orgmeriemprismacat-del/verifactu/pull/223) | audit(UC-013): iniciar tancament sobre main 2026-10-08 | main | 157 / 1085 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#224](https://github.com/orgmeriemprismacat-del/verifactu/pull/224) | UC-012: completar auditoria, UML i endurir fluxos de reclamació | main | 142 / 1085 | Consolidar i tancar → #393 |
| [#227](https://github.com/orgmeriemprismacat-del/verifactu/pull/227) | fix(UC-014): tancar frontera navegador-checkout i reconciliar auditoria | main | 197 / 1085 | PRESERVAR treball actiu / dependència |
| [#229](https://github.com/orgmeriemprismacat-del/verifactu/pull/229) | integration(UC-001): candidata d'entrega F-112 + F-107 + F-114 + F-115 | main | 334 / 1085 | Consolidar i tancar → #242 |
| [#234](https://github.com/orgmeriemprismacat-del/verifactu/pull/234) | UC-016A/B: preview-plan segur i sagues postemissió | fix/uc-016-sif-checkout-2026-10-07 | 125 / 1085 | CONSERVAR: mergeable no acredita proves; revisar base i deltes |
| [#236](https://github.com/orgmeriemprismacat-del/verifactu/pull/236) | UC-008 final: hardening frontera d’entorn i paquet d’entrega | main | 221 / 1085 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#240](https://github.com/orgmeriemprismacat-del/verifactu/pull/240) | feat(UC-016): GRUP Redsys amb factura única i cobraments múltiples (F-119) | main | 23 / 1085 | PRESERVAR treball actiu / dependència |
| [#242](https://github.com/orgmeriemprismacat-del/verifactu/pull/242) | fix(UC-002): cutover definitiu del workspace Passar pagaments (F-123) | integration/uc-001-delivery-candidate-2026-10-08 | 352 / 1085 | PRESERVAR successora; retarget main; reconciliar i provar |
| [#271](https://github.com/orgmeriemprismacat-del/verifactu/pull/271) | feat(SEC-015-02): migració navegador gp2 PACK/GRUP amb caducitat (DRAFT) | main | 2 / 939 | PRESERVAR treball actiu / dependència |
| [#288](https://github.com/orgmeriemprismacat-del/verifactu/pull/288) | fix(UC-019/020): serialitzar decisions USOC pendents i conciliar denegacions reclassificades | main | 9 / 892 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#290](https://github.com/orgmeriemprismacat-del/verifactu/pull/290) | fix(UC-111): preparar idempotència de secretaria lligada a actor i payload | main | 6 / 892 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#313](https://github.com/orgmeriemprismacat-del/verifactu/pull/313) | fix(UC-009): ledger AEAT TEST/PROD, RELEASE_ID i gates schema/F3 del worker | main | 30 / 762 | PRESERVAR treball actiu / dependència |
| [#315](https://github.com/orgmeriemprismacat-del/verifactu/pull/315) | fix(UC-008): frontera intranet same-origin i entorns aïllada de #236 | main | 15 / 819 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#316](https://github.com/orgmeriemprismacat-del/verifactu/pull/316) | fix(UC-009): conciliar REVIEW/UNCERTAIN només amb evidència i release coherents | fix/uc-009-ledger-worker-gates-2026-10-09 | 39 / 762 | PRESERVAR treball actiu / dependència |
| [#317](https://github.com/orgmeriemprismacat-del/verifactu/pull/317) | feat(UC-004 P06): recuperar backend documental signat i proves dirigides | main | 35 / 743 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#320](https://github.com/orgmeriemprismacat-del/verifactu/pull/320) | audit(UC-010): reconciliar hardening i UML de PR212 sobre main actual | main | 26 / 639 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#324](https://github.com/orgmeriemprismacat-del/verifactu/pull/324) | fix(UC-009): preflight API schema/F3, required checks i projeccio release | fix/uc-009-ledger-worker-gates-2026-10-09 | 41 / 762 | PRESERVAR treball actiu / dependència |
| [#331](https://github.com/orgmeriemprismacat-del/verifactu/pull/331) | feat(UC-009): preparar panell AEAT nou en intranet amb actor compartit | main | 15 / 761 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#343](https://github.com/orgmeriemprismacat-del/verifactu/pull/343) | feat(UC-004 P06): migració intranet amb polling protegit, proxy PDF i proves | main | 73 / 743 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#366](https://github.com/orgmeriemprismacat-del/verifactu/pull/366) | draft(UC-005/074): productor reconciliat amb guards AEAT #357 | main | 11 / 764 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#381](https://github.com/orgmeriemprismacat-del/verifactu/pull/381) | draft(UC-005/009): worker AEAT reconciliat amb 13 proves #378 | main | 8 / 765 | PRESERVAR treball actiu / dependència |
| [#386](https://github.com/orgmeriemprismacat-del/verifactu/pull/386) | fix(UC-002): recuperar PROVIDER_REF i BANK_REFERENCE en la PR #215 | audit/uc-002-closeout-2026-10-07 | 227 / 1085 | PRESERVAR successora; retarget main; reconciliar i provar |
| [#390](https://github.com/orgmeriemprismacat-del/verifactu/pull/390) | fix(UC-111): impedir claim SMTP sense journal complet i hashes validats (DRAFT stacked) | main | 62 / 804 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#393](https://github.com/orgmeriemprismacat-del/verifactu/pull/393) | fix(UC-012): reintentar rebuts verificats sense perdre saldo històric | fix/uc-012-entrega-2026-10-08 | 173 / 1085 | PRESERVAR successora; retarget main; reconciliar i provar |
| [#416](https://github.com/orgmeriemprismacat-del/verifactu/pull/416) | fix(UC-008/UC-003): OPEN atòmic al worker Redsys amb fencing preservat | fix/uc-003-redsys-fencing-result-2026-10-09 | 4 / 762 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#474](https://github.com/orgmeriemprismacat-del/verifactu/pull/474) | fix(UC-011): detectar orígens històrics no canònics al preflight | main | 33 / 731 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#475](https://github.com/orgmeriemprismacat-del/verifactu/pull/475) | fix(UC-006): recuperar POST completat via UUID SIF, sense recrear el pagament | main | 256 / 1085 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#501](https://github.com/orgmeriemprismacat-del/verifactu/pull/501) | Fiscal: consolidar exempció E1 acreditada i eliminar fallbacks EXEMPT | main | 35 / 550 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#516](https://github.com/orgmeriemprismacat-del/verifactu/pull/516) | fix(UC-027/072): no confondre evidència de rectificació amb absència d'efecte fiscal | main | 14 / 526 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#541](https://github.com/orgmeriemprismacat-del/verifactu/pull/541) | integration(UC-005/009): guard AEAT sobre UC-074 #540 i UC-006 integrada | main | 2 / 509 | PRESERVAR treball actiu / dependència |
| [#543](https://github.com/orgmeriemprismacat-del/verifactu/pull/543) | integration(UC-002): reconciliar PR #215 i correcció #386 sobre main | main | 70 / 508 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#550](https://github.com/orgmeriemprismacat-del/verifactu/pull/550) | fix(UC-006/013): aïllar els lots d'origen per factura abans d'una devolució USOC | audit/uc-006-reconciliada-2026-10-08 | 219 / 1085 | CONSERVAR: mergeable no acredita proves; revisar base i deltes |
| [#554](https://github.com/orgmeriemprismacat-del/verifactu/pull/554) | UC-071: registrar motiu de canvi de curs a INTRA després de COMPLETED SIF | main | 36 / 467 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#558](https://github.com/orgmeriemprismacat-del/verifactu/pull/558) | WEB/GESTIO DEV: 66+14 taules i pont grup FACTURA_RELACIONADA → UUID SIF (sense imports) | main | 156 / 467 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#578](https://github.com/orgmeriemprismacat-del/verifactu/pull/578) | refactor(pay): fonts canòniques WEB/PAY i runtime privat amb gates de desplegament | main | 135 / 330 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#597](https://github.com/orgmeriemprismacat-del/verifactu/pull/597) | docs(bd): mapa 4 BDs DEV, diccionari SIF i bootstrap pendent de validació | main | 69 / 317 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#608](https://github.com/orgmeriemprismacat-del/verifactu/pull/608) | fix(UC-013/006/074/005): integració neta de baixes USOC i refunds sobre main | main | 40 / 305 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#609](https://github.com/orgmeriemprismacat-del/verifactu/pull/609) | feat(notifications): consolidar sync SIF → INTRA amb contracte únic (staged) | main | 33 / 304 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#612](https://github.com/orgmeriemprismacat-del/verifactu/pull/612) | fix(web/pay): Font Awesome 7.3.1 Free SVG+JS, sense CSS legacy | main | 14 / 301 | PRESERVAR treball actiu / dependència |
| [#627](https://github.com/orgmeriemprismacat-del/verifactu/pull/627) | SIF: contracte comú de distribució de fraccions per packs, grups i factures manuals | main | 9 / 291 | PRESERVAR treball actiu / dependència |
| [#629](https://github.com/orgmeriemprismacat-del/verifactu/pull/629) | UC-006/UC-023: traçabilitat de fraccions en devolucions, canvis i baixes | main | 16 / 291 | PRESERVAR treball actiu / dependència |
| [#633](https://github.com/orgmeriemprismacat-del/verifactu/pull/633) | draft(UC-021): serialitzar pagament d'empresa i Redsys per inscripció (#144) | main | 1 / 288 | PRESERVAR treball actiu / dependència |
| [#637](https://github.com/orgmeriemprismacat-del/verifactu/pull/637) | draft(UC-020): recuperar P05, idempotència i conciliació USOC de #200 | main | 1 / 285 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#645](https://github.com/orgmeriemprismacat-del/verifactu/pull/645) | draft(UC-007): unificar PR antigues #321 i #409 sense retrocedir main | main | 1 / 278 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#656](https://github.com/orgmeriemprismacat-del/verifactu/pull/656) | docs(UC-006): revalidar baseline i detectar dossiers històrics desfasats | main | 10 / 270 | CONSERVAR: conflictes; auditar deltes abans de tancar/fusionar |
| [#658](https://github.com/orgmeriemprismacat-del/verifactu/pull/658) | audit(UC-003/004/015/016): reconciliar PR antigues amb #655 i protegir imports PACK/GRUP | main | 29 / 263 | PRESERVAR treball actiu / dependència |
| [#666](https://github.com/orgmeriemprismacat-del/verifactu/pull/666) | fix(PAY): política interna, recursos locals i tokens fora de les URLs | main | 7 / 141 | PRESERVAR treball actiu / dependència |
| [#678](https://github.com/orgmeriemprismacat-del/verifactu/pull/678) | security(pay): frontera d'analítica pròpia, CSP i protecció de dades (NO-GO) | main | 3 / 150 | PRESERVAR treball actiu / dependència |
| [#681](https://github.com/orgmeriemprismacat-del/verifactu/pull/681) | draft(UC-021/UC-006): connectar lock bilateral UC-021 ↔ Redsys sobre main | main | 12 / 141 | PRESERVAR treball actiu / dependència |
| [#687](https://github.com/orgmeriemprismacat-del/verifactu/pull/687) | fix(SIF): enllaços nets exactes per fraccions PACK/GRUP multiproducte | main | 13 / 131 | PRESERVAR treball actiu / dependència |
| [#690](https://github.com/orgmeriemprismacat-del/verifactu/pull/690) | SIF: transacció atòmica PACK/GRUP de factura descobert + CHARGE + assignacions + fons | fix/shared-installment-fiscal-net-links-20261012 | 43 / 131 | PRESERVAR treball actiu / dependència |

## Estat de lliurament

DOCUMENTAT: sí. Comprovació d'ascendència: sí, via GitHub. Tancaments: planificats en aquest registre i verificables a l'estat remot de cada PR; no confondre tancament amb merge. Revisió funcional exhaustiva dels deltes restants: PENDENT. Fusió funcional, proves runtime, desplegament: NO.

## Resultat executat i segona passada de contingut

Primera passada: #215/#224/#229 tancades, successores #386/#393/#242 reorientades a main. Segona passada: #416/#516/#627/#656 tancades després de contrast de contingut i preservació/correcció documental. El dictamen inicial de conservar #627 queda superat pel contrast de tres blobs de codi/proves idèntics i preservació dels dos artefactes històrics; #687/#690 continuen com a desenvolupament actiu. No s'esborren branques.

[97 parelles de fitxers i evidència detallada](2026-10-12-pr-antigues-contingut-segona-passada.md). #501/#288/#290/#315/#550/#637/#645 tenen contingut absent o diferent i queden pendents de reconciliació. Aquesta actualització no certifica proves runtime ni despliegament.


## Tercera passada completada

#317 i #343 tancades després de consolidar tots els deltes en #703 DRAFT (32 blobs exactes + configuració additiva + manifest/procediment). #633 tancada després de comprovar recuperació íntegra via #681, inclosa la migració reanomenada amb mateix blob. Total de tancaments executats per aquesta auditoria: 10 (#215/#224/#229/#416/#516/#627/#656/#317/#343/#633). Branques preservades.

#681 s'ha fusionat en un treball paral·lel; no és una fusió executada per aquesta neteja. #474/#554/#597/#609 conserven deltes realment absents/diferents; #578 requereix mapatge de rutes. [Evidència i candidata #703](2026-10-12-pr-antigues-tercera-passada.md). Recompte remot al final d'aquesta passada: 66 PR obertes; xifra temporal per activitat paral·lela.


## Quarta passada completada

#381 tancada com a delta de worker recuperat via #677; document històric arxivat. #366 tancada després de comprovar cobertura en #541 i recuperar-hi el document absent. #541 oberta/DRAFT; #578 i #156 tenen deltes encara no reconciliats. Corregits els delimitadors de conflicte del registre, conservant DEC-QR-LOCAL i DEC-PR-HYGIENE.

Total de tancaments de l'auditoria: 12. PR obertes al tall final: 61. [Mapatge i evidència](2026-10-12-pr-antigues-quarta-passada.md).


## Cinquena passada: fonts històriques amb feina pendent

#140/#143/#152/#166 retirades com a candidates antigues de fusió directa, amb branches/commits/manifests conservats i deltes oberts a #705/#708/#706/#709. Això actualitza els dictàmens inicials de conservar-les com a PR obertes; no es declaren absorbides ni funcionalment completes. Candidates actuals i feina pendent continuen. [Evidència, riscos d'esquema i manifests](2026-10-12-pr-antigues-cinquena-passada.md).

Total de tancaments executats: 16 (12 per recuperació/consolidació verificada; 4 arxius administratius amb pendents explícits). PR obertes al tall: 57. No barrejar tancament de PR amb tancament de UC.


## Sisena passada completada

Fonts #147/#210/#240/#219/#170/#174 tancades administrativament; pendents en #714/#715/#716/#717, manifest de 235 rutes i caps originals preservats. #234 passa a main com a base de PR amb mateix head; #645/#386/#393 mantenen seguiment explícit. [Evidència i riscos](2026-10-12-pr-antigues-sisena-passada.md).

Total d'aquesta auditoria: 22 PR retirades de la cua oberta (12 per recuperació/consolidació, 10 arxius amb deltes pendents). Recompte directe paginat al final: 53 PR obertes. Treball actual preservat; no barrejar aquest tancament administratiu amb implementació o desplegament.


## Setena passada completada

Fonts #156/#160/#180/#144 tancades administrativament; issues oberts #721/#722/#723/#724, 152 rutes amb blobs/fonts immutables i branches preservats. #211/#213/#331/#703 enllaçades; #697/#696/#711/#713/#719 preservades. [Informe de deltes i criteris de recuperació](2026-10-12-pr-antigues-setena-passada.md).

Verificació posterior: quatre PR CLOSED, no MERGED, amb mateix head; manifest complet i issues oberts. Total executat per aquesta auditoria: **26 PR retirades de la cua** (12 per recuperació/consolidació, 14 arxius administratius amb feina pendent). **48 PR obertes** al tall directe paginat posterior; inclou canvis simultanis externs a aquesta passada, per això el decrement global no és només quatre. L'auditoria completa de la cua restant continua pendent; no inferir que les 48 són totes candidates finals.


## Vuitena passada completada

#666/#678/#612 tancades administrativament, preservant fonts/branches i 224 rutes. Pendents oberts #726/#727; #700 consta integrada. **#271 mantinguda oberta** per gp2/TTL/productors/cutoff, també amb 15 rutes al manifest (239 en total). #697/#696/#703/#711/#713/#719 i nova #725 de treball simultani preservades. [Evidència i criteris de recuperació](2026-10-12-pr-antigues-vuitena-passada.md).

Total executat per aquesta auditoria: **29 PR retirades** (12 recuperació/consolidació, 17 arxius amb deltes pendents). Recompte directe paginat al final: **46 PR obertes**, inclosa candidata creada simultàniament fora d'aquesta passada. Verificats tancaments sense merge i mateix head, manifest de 239 blobs i seguiment. No s'ha completat tota la cua restant ni es declaren verificats els subfluxos arxivats.


## Novena passada completada

#227/#216/#658/#629 tancades administrativament, fonts i branches conservats. Seguiment obert #728/#729/#730/#731 i manifest verificat de 151 blobs. Les integracions #684/#701/#664/#673/#698 s'han contrastat com a MERGED, sense atribuir-los proves d'entorn. #271/#711/#719 i les altres candidates actuals preservades. [Comparacions, riscos i deltes](2026-10-12-pr-antigues-novena-passada.md).

Acumulat executat per aquesta auditoria: **33 PR retirades** (12 per recuperació/consolidació, 21 arxius administratius amb feina pendent). Recompte REST directe paginat al final: **42 PR obertes**. Verificats quatre estats CLOSED/no-MERGED, mateix head, branch existent i issues oberts. No s'ha acabat tota la cua restant; cap UC es declara funcionalment tancada per l'arxiu de la seva font.


## Desena passada completada

#313/#316/#324 tancades per cobertura verificable de fonts a main. #213/#236 tancades administrativament amb deltes a #732/#733. #331/#315 continuen obertes i sense canvi de head; bodies distingeixen dependències de codi integrades de verificació operativa pendent. [Comparacions i manifest de 158 rutes](2026-10-12-pr-antigues-desena-passada.md).

Acumulat executat per aquesta auditoria: **38 PR retirades** (15 per recuperació/consolidació/cobertura, 23 arxius administratius amb feina pendent). Tall directe REST paginat final: **37 PR obertes**. Els cinc tancaments són CLOSED/no-MERGED, amb head i branch originals verificats, dos issues oberts i manifest rellegit. La cua restant encara no s'ha acabat d'auditar. No confondre cobertura del codi amb suite executada, E2E AEAT, acceptació PRE o desplegament.


## Onzena passada completada

#218/#221/#222 arxivades administrativament amb deltes pendents #734/#736/#737. Font/branch/head preservats, manifest de 286 rutes rellegit (234 fonts retirades i 52 de #320 conservada). #541/#703/#474 mantenen head i estat obert amb referència als nous issues. #320 continua oberta com a candidata canònica UC010 de migracions/versions. [Troballes i manifest](2026-10-12-pr-antigues-onzena-passada.md).

Acumulat executat per aquesta auditoria: **41 PR retirades** (15 recuperació/consolidació/cobertura, 26 arxius administratius amb deltes pendents). Recompte directe REST final: **34 PR obertes**. Tres fonts CLOSED/no-MERGED, mateix head/branch i issues oberts verificats; candidates de treball actual preservades. La cua restant i els deltes administrativament arxivats encara tenen feina. No s'han executat suites funcionals, DDL/imports/backfill, activació o desplegament.


## Dotzena passada — vespre 12/10/2026

Recompte REST directe actual: **27 PR obertes**; el pas de 34 a aquest tall prové de treballs simultanis, no d'aquesta passada. Mantingudes #543/#541/#475/#393 amb blocs de codi pendents documentats i seguiment existent. #761/#767 divergents, reorientades a main perquè #743 ja està fusionada, amb heads/branches idèntics als originals. No es tanca cap de les sis.

[Dictamen de vespre i manifest de 208 rutes](2026-10-12-pr-antigues-dotzena-passada-vespre.md). Verificats metadata, bases, branches i manifest remot després de les anotacions; sense proves funcionals noves, merge, DDL, secrets, imports o activació. **Acumulat de tancaments executats per aquesta auditoria: 41**, sense afegir tancaments d'altres tasques. La unificació REGAL i la recuperació de connectors romanen pendents, no una prova de redundància pel títol.


## Continuació 13/10/2026 — unió efectiva #787/#789

Les dues fonts s'han unificat a [#810](https://github.com/orgmeriemprismacat-del/verifactu/pull/810), DRAFT, head e6735d8c6619c3d7d9d254250f9c732b33568b80. Fonts tancades després de verificar 12 paths remots, sis blobs exactes, tres hashes de fitxers reconciliats provats i branches originals. 15 tests purs PASS/0 FAIL i lint PHP local; MySQL/integració/hosting pendents. No és fusió a main ni desplegament.

[Traça completa](2026-10-13-pr-787-789-consolidacio-810.md). **Acumulat: 43 PR fonts retirades** (17 per recuperació/consolidació/cobertura, 26 arxius amb feina pendent). **27 PR obertes** al tall REST final: una candidata nova i dues fonts retirades en aquesta passada. Candidates del treball actual preservades; #785/#803 encara no s'han unificat ni es declaren redundants. Cap DDL/flags/secrets o canvi productiu.


## Continuació 13/10/2026 — #785/#803 unificades a #811

Unió de les dues candidates de cobrament CURS preemès en #811 DRAFT, head f0871806edb643f80b005e2aa1fd088e280bd870; fonts tancades sense merge, branches/heads preservats. Cinc blobs exactes i dos serveis reconciliats; 24 fixtures pures PASS, lint PHP i 11 paths/hashes remots verificats. Pendents de staging/retry/MySQL/E2E i guards de famílies transformades explícits. [Manifest i evidència](2026-10-13-pr-785-803-consolidacio-811.md).

**Acumulat propi: 45 fonts retirades** (19 recuperació/consolidació/cobertura, 26 arxius amb feina pendent); **26 PR obertes** al tall REST paginat. #810/#811 són candidates noves, no fusions a main ni desplegaments. No DDL, flags, secrets, pagaments o activació.


## Continuació 13/10/2026 — candidata única CURS #812

#810/#811 es concentren a #812 DRAFT amb 23 blobs EXACTES, sense cap fitxer superposat ni canvi de runtime addicional. Els dos heads són pares Git del commit 65ffc539cad2c282aae96622364c3d3b414482e4, i les dues fonts es tanquen com a candidates **intermèdies**, amb branches/heads preservats. Reunió local: 39 fixtures PASS i lint de 19 PHP; 26 paths remots i ascendència verificats. [Manifest i límits](2026-10-13-pr-810-811-consolidacio-812.md).

**Acumulat: 47 PR tancades** (21 recuperació/consolidació/cobertura, incloses dues intermèdies; 26 arxius amb deltes pendents). **25 PR obertes** al tall REST paginat. Aquesta passada redueix una candidata neta (+1/-2); no augmenta les funcionalitats implementades per haver reunificat la mateixa feina ni acredita MySQL/E2E/hosting. No fusió a main o desplegament.


## Continuació 13/10/2026 — inventari UC i auditoria PAY #813

#768/#773 reunides a [#813](https://github.com/orgmeriemprismacat-del/verifactu/pull/813), DRAFT,13blobs exactes i17paths totals, sense supressions. Insercions dels README preservant main i nota de vigència per separar snapshots històrics d'integracions posteriors. Fonts CLOSED/no-MERGED, heads/branches preservats i ascendència comprovada. Node:sintaxi PASS,setJSON parsejats,142IDs únics/239pantalles/192conceptuals contrastats; cap reexecució de l'auditoria completa o circuits. [Traça i manifest](2026-10-13-pr-768-773-consolidacio-813.md).

**Acumulat:49 PR tancades** (23 recuperació/consolidació/cobertura, incloses dues intermèdies;26 arxius amb deltes pendents). **24 PR obertes** al tall REST final. Net d'aquesta passada:-1 (+1/-2). No fusió de la candidata a main ni desplegament; revisió semàntica i proves de negoci pendents. Treball actiu conservat.


## Continuació 13/10/2026 — gestor únic UC010/UC011 #814

#320/#474 reunides a [#814](https://github.com/orgmeriemprismacat-del/verifactu/pull/814), DRAFT. Gates de migració conjunts sobre runner actual, conservant TPV i rutatge històric/main; 46 blobs exactes, 13 paths coberts per main, vuit reconciliats, 58 paths candidats rellegits. Fonts tancades amb heads/branches conservats i ascendència verificada. 88 casos purs PASS, lint 43 PHP; MySQL real/DDL/HTTP/FTP no executats. 13 migracions no aplicades, cutover/ledger/schema/quiescència i proves de circuit pendents. [Evidència i manifest](2026-10-13-pr-320-474-consolidacio-814.md).

**Acumulat propi: 51 PR tancades** (25 recuperació/consolidació/cobertura, incloses dues intermèdies; 26 arxius amb deltes pendents). **23 PR obertes** al tall REST final. Aquesta passada net -1 (+1/-2); no fusió funcional de la candidata a main ni desplegament. Treball actual preservat.


## Continuació 13/10/2026 — UC074/USOC/REFUND #815

#541/#608 concentrades a [#815](https://github.com/orgmeriemprismacat-del/verifactu/pull/815), DRAFT. 39 blobs exactes, cinc main i 14 reconciliats; 57 paths rellegits. Fonts tancades amb branques/heads preservats i pares Git. **#541 no té absorció funcional completa:** restricció F3 històrica pendent a #734 OPEN; candidata conserva main. 95 casos purs PASS, lint 67 PHP, sense MySQL/AEAT/banc/DDL/FTP. [Manifest i evidència](2026-10-13-pr-541-608-consolidacio-815.md).

**Acumulat propi: 53 PR tancades** (26 recuperació/consolidació/cobertura, incloses dues intermèdies; 27 arxius amb deltes pendents). **22 PR obertes** al tall REST final. Net -1 (+1/-2); cap fusió funcional/desplegament. #223/#475/#501 i els issues pendents conservats.

Corregit també el workflow #814: la primera resolució perdia push i part dels passos malgrat YAML vàlid. Workflow final exacte de #320, tres disparadors/watchers/set passos comprovats; manifest/dossier actualitzats. Final #814: 47 blobs exactes, 13 main i set reconciliats. Correcció sense tancament addicional, PHP/DDL/flag o Actions executades.


## Continuació 13/10/2026 — consulta UC007 i evidència PDF #816

#645/#696 reunides a [#816](https://github.com/orgmeriemprismacat-del/verifactu/pull/816), DRAFT. 11 paths font: set exactes, bootstrap actual de main i tres reconciliats; repositori amb família A→R1→R2 i tots els altres mètodes actuals preservats. 24 fixtures PASS, lint vuit PHP; les quatre peces PDF són exactes però crash/entorn romanen BLOQUEJATS/NO EXECUTATS. Fonts CLOSED/no-MERGED, heads/branches/ascendència i 14 paths remots verificats. #715 conserva deltes històrics/funcionals. [Evidència i manifest](2026-10-13-pr-645-696-consolidacio-816.md).

**Acumulat propi: 55 PR tancades** (28 recuperació/consolidació/cobertura, incloses dues intermèdies; 27 arxius amb deltes pendents). **21 PR obertes** al tall REST final. Net -1 (+1/-2), sense fusió funcional a main, activació, DDL o desplegament. Bloqueig PDF i treball actiu preservats.


## Continuació 13/10/2026 — notificacions #817

#390/#609 reunides a [#817](https://github.com/orgmeriemprismacat-del/verifactu/pull/817), DRAFT. 40 blobs exactes, set main i quatre reconciliats; 48 paths rellegits. Client shared actual preservat, handler secretaria 503, error de sintaxi SQL/PHP del guard reparat. Vuit suites/102 comprovacions locals PASS i lint 41 PHP; sense MySQL/HMAC HTTP/sync/SMTP/DDL/FTP. Fonts CLOSED/no-MERGED, heads/branches/ascendència comprovats; #311/#755 i altres pendents conservats. [Evidència i manifest](2026-10-13-pr-390-609-consolidacio-817.md).

**Acumulat propi: 57 PR tancades** (30 recuperació/consolidació/cobertura, incloses dues intermèdies; 27 arxius amb deltes pendents). **20 PR obertes** al tall REST final. Net -1 (+1/-2), sense fusió funcional a main o desplegament. No correus ni DDL, ni tancament dels bloquejos d'entorn/transport.


### 13/10/2026 — UC-019/020: #637/#759 → #818
Consolidació verificada, no merge funcional: #818 OPEN/DRAFT (00dbb9cffc095425009053925e0de3ebb9b948bf), 9 blobs exactes + 3 adaptacions explícites, 18 paths. Promoció individual a intranet/ amb 503 abans de sessió/includes; codi-drive intacte. Replay actor/requestId/inscripció/decisió i reconciliació COMMITTED després de reclassificació reparats en candidat. 36 comprovacions locals/17 lint PHP/sintaxi JS PASS; MySQL/HTTP/SMTP/DDL/deploy no executats. Fonts tancades sense merge, heads/ascendència i branques verificats/preservats; #708 continua OPEN, deltes #143 i cutover pendents.
Auditoria: 00-control/04-auditories/2026-10-13-pr-637-759-consolidacio-818.md. DEC-PR-HYGIENE-2026-10-12-01. REST: 19 PR obertes; acumulat 59 tancades (32 cobertura/consolidació, inclou 2 intermedis; 27 administratives amb seguiment).


### 13/10/2026 — #597/#817 → #820: BD i notificacions
DEC-PR-HYGIENE-2026-10-12-01: #820 OPEN/DRAFT, head 8c6505d559b584b023739786c050228b715a2396. 79 paths font:61 blobs exactes (48 de #817,13 de #597),12 main,6 reconciliats; diff71 paths. Font #817 tancada per cobertura exacta; #597 administrativament amb deltes explícits a #819 OPEN (feed alternatiu/claus numèriques versus UUID, CSV originals, diagnòstics/ledger/custòdia històrica). Branques/heads/ascendència preservats. Es manté sync_page, client/API/servei #817 exactes; runner alternatiu exit2 abans de dependències/config/connexions. Dos inventaris de text processat relocats exactes a historic/*.source597.txt; no CSV reconstruït ni recompte físic actual certificat.
138 comprovacions locals/46 lint PHP/JS syntax PASS; no MySQL/HTTP/SMTP/SQL/DDL/flags/deploy. #311/#755 continuen OPEN; planner WEB ready_to_write=false i supòsits fiscals pendents. Auditoria: 00-control/04-auditories/2026-10-13-pr-597-817-consolidacio-820.md. REST:18 PR obertes. Acumulat61 tancades:33 cobertura/consolidació (inclou3 intermedis),28 administratives amb seguiment. Les línies de treball actives continuen obertes; no merge funcional de #820 a main.


### 13/10/2026 — cobraments/reclamacions #543/#393 → #821
DEC-PR-HYGIENE-2026-10-12-01: fonts tancades ADMINISTRATIVAMENT amb branches/heads preservats i deltes explícits a #705/#717/#738/#751 OPEN; no absorció completa ni descart. #821 OPEN/DRAFT (9baf448df4af147f068d327e3b1cfd8a9b2aa96f).55 diffpaths:43 source exactes en destinacions documentades (7 dossiers històrics reubicats),8 reconciliats i4 nous;20 main preservats.21 paths legacy i9 core/proves pendents. Main PaymentRepository/PaymentService i guards actuals exactes; quatre entrades noves503 abans de dependències/config/sessió, sense bypass. Corregit error PHP source void/usort, amb3 casos d'atribució.102 comprovacions locals/64 lint PHP/JS PASS;100 blobs exactes i15 dependències. No MySQL/HTTP/SMTP/SQL/DDL/FTP/flags/deploy ni merge funcional. Arbres codi-drive/original exactes a main. Auditoria 00-control/04-auditories/2026-10-13-pr-543-393-consolidacio-821.md. REST:17 PR obertes; acumulat63 tancades (33 cobertura/consolidació inclou3 intermedis,30 administratives amb seguiment). Candidates actives mantingudes.


### 13/10/2026 — factura abans de cobrar/consulta/documents #703/#816 → #822
DEC-PR-HYGIENE-2026-10-12-01: #822 OPEN/DRAFT, head 727fdab89f820796c3479daea627d61f4104cc33.49 paths font:37 exactes (23 #703,14 #816),11 adaptats/reconciliats i1 client compartit main preservat. Les operacions UC004 del client font es mantenen en nou SifUc004DocumentClient específic amb target/entorn/HMAC estrictes et20MiB; no s'amplia Uc001ReadChannelGate ni es restaura un client antic.53 diffpaths incloent client/runner/dossier/manifest/log. Set entrades503 abans de sessió/config/dependències, sense bypass ni menú activat. Sources closed sense merge, heads/refs/ascendència i branches preservats. #715/#724/#736 OPEN conserven deltes històrics.208 comprovacions locals/40 lint PHP/JS/CJS et bash-n PASS;55 blobs exactes,9 dependències main. Loopback HTTP et PDF crash no executats (crash BLOQUEJAT); no MySQL/HTTP/AEAT/SMTP/DDL/FTP/flags/deploy ni merge funcional. Auditoria 00-control/04-auditories/2026-10-13-pr-703-816-consolidacio-822.md. REST:16 PR obertes; acumulat65 tancades (35 cobertura/consolidació inclou5 intermedis,30 administratives amb seguiment).


### 13/10/2026 — fiscal/USOC #501/#815 → #824
DEC-PR-HYGIENE-2026-10-12-01: #824 OPEN/DRAFT (66e60fd347dc8190dc18315b6b5cf505e39357f4).57 paths #815 exactes; #501 ADMINISTRATIVA amb18 deltes core/proves exactes en .txt i manifest,18 versions main preservades. No substituir InvoiceService/Repository/validator/builders ni perdre cobrament compartit,fraccionaments,locks/PDF/precisió. Contracte main E1-E8 sintàctic sense inferir elegibilitat mantingut; restriccions/aprovació/wiring per caller a #823 OPEN, no aprovació nova de les declaracions fiscals font. #734 F3 et #739 REFUND/cutover OPEN.85 paths font et18 snapshots,89 diffpaths;142 comprovacions locals/90 lint PHP/YAML PASS,151 blobs exactes et24 dependències. Sense emissió/MySQL/AEAT/HTTP/SMTP/banc/DDL/flags/hosting/deploy ni merge funcional. Branches/heads/ascendència preservats. Auditoria 00-control/04-auditories/2026-10-13-pr-501-815-consolidacio-824.md. REST:15 PR obertes; acumulat67 tancades (36 cobertura/consolidació inclou6 intermedis,31 administratives amb seguiment).


### 13/10/2026 — panell AEAT i notificacions #331/#820 → #825
DEC-PR-HYGIENE-2026-10-12-01: candidata #825 OPEN/DRAFT (ff45b5ab59628eb632cc4d7572e51c9fd49b21fa). 81 paths font: 79 exactes, dues entrades amb barrera 503 abans de sessió/config/dependències; 71 paths #820 exactes. Client/runner AEAT i actor compartit main preservats. 83 diffpaths, 85 elements remots verificats. 204 comprovacions locals/53 lint PHP/JS syntax/YAML parse PASS. Fonts CLOSED sense merge, branques/heads/ascendència preservats. #723/#732/#819/#311/#755 OPEN; permisos/menú/sessió/reconciliació/feed/inventaris/journal/cutover pendents. No MySQL/HTTP/AEAT/SMTP/banc/DDL/flags/hosting/deploy ni fusió funcional. NO-GO runtime, sense regla fiscal nova. Auditoria: 00-control/04-auditories/2026-10-13-pr-331-820-consolidacio-825.md. REST: 14 PR obertes; acumulat 69 tancades (38 cobertura/consolidació, inclou 7 intermedis; 31 administratives amb seguiment).


### 13/10/2026 — canvi de curs #223/#475 → #827
DEC-PR-HYGIENE-2026-10-12-01: #827 OPEN/DRAFT (fe0dddc75e8551f3e6e43755273f3da35b996396). Fonts CLOSED ADMINISTRATIVAMENT, sense absorció completa; branques/heads/ascendència preservats.114 occurrences/109 paths:30 paths nous candidats exactes,19 occurrences main exactes,15 documents històrics reubicats i50 deltes shared/legacy exactes en .txt amb mapping i #826 OPEN. #706/#746/#702 OPEN actualitzades. CourseChangeCommandService main afegeix només tres camps persistits de statusResult; test main reparat escapant tres $ literals, sense relaxar assertions.101 paths remots verificats; codi-drive/original i serveis centrals main preservats.26 comprovacions locals/83 lint PHP/JS PASS;153 blobs exactes. FISCAL_EXECUTING i bloqueig de replay interromput preservats; wiring/API/repositoris/adaptadors legacy/checkpoints/reconciliador/locks entre escriptors i fiscalitat pendents. No MySQL/HTTP/AEAT/SMTP/banc/DDL/flags/hosting/deploy ni fusió funcional. NO-GO runtime, PENDENT VALIDACIÓ FISCAL dels callers. #790/#806 treball actiu separat. Auditoria: 00-control/04-auditories/2026-10-13-pr-223-475-consolidacio-827.md. REST:13 PR obertes; acumulat71 tancades (38 cobertura/consolidació, inclou7 intermedis;33 administratives amb seguiment).
