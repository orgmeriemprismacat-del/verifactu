# UC074-RECIPIENT-PROPOSAL-V1 — productor i aprovació al front #1296

**26/10/2026. IMPLEMENTAT / PROVAT LOCALMENT EN BRANCA; UC-074 i UC-005 PARCIALS.**

Main revisat `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`; #1296 base d'aquest increment `5c9619d01917a5c5add5e2d7e65481f49c760158`. Consumidor al front `feat/intranet-invoice-treatment-review-20261024`, base `7b29731d544cb33d945731b5d9a22ca4e6efe74a`. #880 `a565d4e3c4a6a158896f66ce94ed458f298d2b63`; #1322 `c16f379bd970d8293571fa31cf5cd9f857a459b0`. Cap d'aquests estats es dona per main. El commit contenidor fixa aquesta versió.

## Decisions i regla vigent

AGENTS, registre/protocol, política de 18/06 i 10/10, DEC-SIF-2026-10-12 i DEC-UC074-APROVACIO-ROLS-2026-10-24-01 preservats. Les decisions `DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01` i `DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01` es consulten a la branca consumidora 7b29731, encara no main. No s'edita el registre compartit d'altres fronts ni s'inventa una nova regla jurídica causa→R.

Es fa consumible la regla existent `RECIPIENT_CORRECTION`, R4/SUBSTITUCIO, de `assertClassificationSpecificPolicy`: destinatari fiscal diferent i imports originals preservats, sempre amb aprovació humana específica. Proposta restringida; email/contacte sol, tipus incompatible, font no verificable o mixt sense línies congelades no activen una rectificativa. La classificació general de les altres vies continua **PENDENT VALIDACIÓ FISCAL / IMPLEMENTACIÓ** segons el seu front.

## Contracte propietari

Ruta existent POST `/api/factures/rectify.php`, autenticació HMAC/replay existent i `InternalFiscalCorrectionScopeResolver`, configuració UC074 enabled i write_roles. Màxim body 1 MiB; només claus per acció:

| action | Entrada addicional a action/uuid_factura | Resultat |
| --- | --- | --- |
| propose_recipient_correction | billing canònic i facts de 12–4000 caràcters | PROPOSED, proposal_uuid, expires_at, classification, billing, totals i facts |
| proposal_status | cap | NONE o última proposta de l'actor/factura/entorn: PROPOSED/EXPIRED/APPROVED |
| approve_proposal | proposal_uuid persistent, confirmed exactament true | APPROVED, decision_event_uuid, correction i evidència canònica |

Status pot retornar correction al consumidor intern autenticat per reconstituir el canal; la Intranet no l'exposa al navegador. Rols, source_environment i policy_version són resolts pel servidor. Cap import/tipus/mode/snapshot s'accepta a la proposta. L'antiga acció approve_classification i preview/confirm es preserven amb els guards previs; aquest contracte no les substitueix per una via lliure de navegador.

`FiscalCorrectionClassifier::proposeRecipientCorrection` usa TransactionRunner i repositoris existents amb lock de factura i registre. Deriva imports exactes des de BD i valida builder/guard/tipus/font. Per mixtos, només copia claus fiscals explícites de PAYLOAD_JSON.lines immutable, màxim 100; valida desglossament contra AEAT original. No infereix impostos de quantitats ni converteix floats en strings. Referència estable per factura+destinatari normalitzat, independent d'UUID de proposta o política, per reutilitzar identitat d'aprovació en reintents equivalents.

Persisteix append-only `FISCAL_CORRECTION_PROPOSED` a sif_audit_event existent (sense DDL): snapshot normalitzat, fingerprints de font/correcció, política, fets, actor, factura, entorn i expiració 15 minuts. No escriu ni emet factura. L'aprovació recupera aquesta evidència i reutilitza approveRectification: caducitat i font s'avaluen dins el lock real abans de l'append d'aprovació. CAUSATION_ID correlaciona aprovació/reús amb proposta. Status retorna aprovació ja existent fins i tot després d'expirar o canviar la política per poder recuperar el resultat; això no salta la revalidació independent de l'executor UC005.

Errors tipificats de revisió: `UC074_SOURCE_TYPE_NOT_SUPPORTED`, `UC074_ORIGINAL_LINES_UNAVAILABLE`, `UC074_CONTACT_ONLY` (409). La pantalla mostra missatges de revisió, mai executa una alternativa fictícia. Altres errors mantenen els codis/guards existents. No s'obren incidències automàtiques ni es comunica per correu en aquest increment.

## Propietat, consolidació i límits

Es modifiquen només classifier, rectify.php i workflow que ja són del front #1296; s'afegeix runner offline i aquest dossier. No es toca `classify-correction.php` de #1313, cap fitxer #880, #1322, UC075/076 ni compartit de desplegament. No hi ha runtime nou al SIF que requereixi duplicar un manifest. [Manifest](../../05-proves-i-evidencies/UC-074/2026-10-26-recipient-proposal/sources.json): fonts, blobs, codi-drive/original, dependències i estat per fitxer; no s'han modificat els orígens.

**SUPERADA PARCIALMENT PER aquest increment** la manca de productor de proposta consumible indicada al dossier de snapshot i al front Intranet, exclusivament per destinatari R4/SUBSTITUCIO. L'històric i els pendents de proposta general, causes d'operació i vies no rectificatives es conserven. No s'assumeix integrat cap canvi en PR.

## Evidència i pendents

PHP8.4.27, servei real/repositoris/builder amb FakePDO: proposta **20 PASS** (font canviada sota transacció, caducitat, actor/política, reús, recuperació, float, contacte, mixt absent/present), snapshot/aprovació/lector **26 PASS**; lint, YAML i diff PASS. FakePDO no certifica locks ni rollback del MySQL real. El consumidor té 22 PASS PHP, 54 PASS HTTP loopback HMAC, 15 PASS DOM i 18 PASS Chromium; respostes SIF i identitat de sessió de fixture. Logs de productor en aquesta branca, de canal a la seva. CI preparada, cap PASS remot pressupostat.

**NO EXECUTAT / AJORNAT:** procés HTTP real de SIF amb BD, confirm fiscal complet i concurrència real, hosting/sessió/ACL, PDF final amb QR òptic, AEAT/SMTP/banc i crash ajornat. TestDatabase::fresh no executat perquè aplica migracions/truncats. Preparar posteriorment esquema auditable existent, política/rols específics, HMAC i dades sintètiques; cap valor secret al repositori. No flags, merge, deploy, FTP ni migració.

Cal composició selectiva revisada amb #880/#1322 i consumidor abans de declarar implementat el recorregut conjunt. La resta de causes UC005 i el circuit general UC074 continuen al seu front; retorn/devolució/baixa/canvi no són efectes implícits d'una factura R. Aquesta candidata no declara ni activa funcionalitat global.

## Continuació — UC005-RECOVERY-02, execució de la proposta exacta

Una altra aprovació posterior d'un altre operador pot substituir la decisió visible al lector general. El servei de proposta retorna ara `execution` de l'event aprovat concret, reutilitzant el repositori canònic existent; només SUCCEEDED/REUSED, no REQUESTED. El contracte v1 manté APPROVED per a l'aprovació i exposa l'execució com a dada separada. Intranet verifica correlació i UUID, conserva l'event de decisió privat i marca COMMITTED sense reenviar confirm. Una resposta invàlida no substitueix l'estat UNKNOWN.

**SUPERADA PARCIALMENT PER aquesta continuació:** la recuperació només per l'última decisió llegida, no els límits de confirm fiscal, concurrència MySQL o verificació d'entorn. Prova composta als serveis reals fins a preview/recuperació: baseline 17 PASS/3 FAIL, corregit **20 PASS/0 FAIL**. 22 PASS productor; regressions snapshot26/resolver14/proxy44/document8/HTTP54/DOM15/Chromium18 PASS. SQL i evidència terminal sintètics, cap emissió real. [Dossier de composició al front #1322](https://github.com/orgmeriemprismacat-del/verifactu/pull/1322); correccions de productor a #1296 i de canal a #1333, encara no main. Sense merge/deploy/DDL/flags/FTP.

## Continuació — consumidor de correccions ja aprovades i confirm estricte

El circuit UC005 ara pot reprendre qualsevol correcció **ja aprovada** UC074 R1/R3/R4 en modes I/S, amb política/font/fingerprint/tipus revalidats al servidor. Contracte `UC005-APPROVED-CONTEXT-V1`, acció interna `approved_rectification_context`; el navegador només envia `load_approved` i factura. Snapshot/event privats, preview nou i confirmació expressa. El consumidor exigeix scope UC005, separat del permís d'aprovació UC074; no crea una nova aprovació ni una regla jurídica. Status fixa l'event seleccionat i recupera execució terminal també després de drift de política.

A #1322 es corregeix la pèrdua de source_fingerprint en prepare, que bloquejava confirm estricte; a #880 es traspassa la data d'operació original immutable; a #1333 es corregeix dirty després de buidar fets i es rebutgen respostes de components retirats. **SUPERADA PARCIALMENT** la limitació anterior a destinatari i de prova només fins a preview. [Dossier de cobertura i pendents](https://github.com/orgmeriemprismacat-del/verifactu/pull/1322).

Confirm real dels serveis amb persistència en memòria **183 PASS**, context38/canal35/HTTP64/DOM19/Chromium20/lectura65 i regressions source/lines/documents PASS. No motor MySQL, durabilitat o concurrència real; integració/entorn encara pendents. La matriu jurídica general de causes/fonts continua sent dependència UC074, no resolta per un context executiu. Sense merge/FTP/DDL/flags/deploy.
