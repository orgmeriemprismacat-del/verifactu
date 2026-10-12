# PACK/GRUP — Procediment d'acreditació dels propietaris dels fons

**ID:** DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01  
**Estat:** PENDENT DE DECISIÓ. Proposta operativa, sense aprovador designat ni autorització d'activació.  
**Data:** 12/10/2026. **Responsable del projecte:** Meriem.  
**Origen:** encàrrec de revisar el buit d'acreditació; aquest encàrrec no aprova implícitament el procediment proposat.  
**Abast:** UC-015/016, cobrament compartit Redsys; connexió futura al cobrament manual UC-006 de #707 amb contracte propi de referència bancària.  
**Regles vigents preservades:** DEC-INT-PACK-GRUP-2026-10-12-01 i DEC-FRAC-2026-10-11-01..06.

## Problema verificat

La PR #701 consta fusionada, amb transacció atòmica i workers connectats sota opt-in DEV/TEST. A main, SharedReceiptVerifiedOwnerResolver consulta shared_receipt_verified_owner per DS_ORDER, UUID_OPERATION, IDPAG i el conjunt exacte d'ID_INSC. Comprova pagador únic, identitats, font, referència, aprovador i data sota FOR UPDATE.

El lector no autentica l'aprovador ni inspecciona el document: assumeix una verificació prèvia. Les etiquetes PROVIDER_VERIFIED i ACCOUNTING_APPROVED no constitueixen aquesta verificació. Falta un escriptor autenticat i la seva operativa aprovada. El diagnòstic de procedència de #533 tampoc acredita titularitat ni autoritza moviments.

Fonts revisades: AGENTS.md, registre-decisions.md, PROTOCOL-DECISIONS-2026-10-11.md, DECISIONS-FRACCIONAMENT-2026-10-11.md, DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md, #690, #701 i abast declarat de #707. Lector revisat: sif/src/Service/SharedReceiptVerifiedOwnerResolver.php, blob a423074dc0847bee4e8818eeae78bc6971c184a5. No s'ha inspeccionat la configuració ni les dades del hosting.

## Procediment proposat per aprovar

1. **Obrir expedient del rebut al backoffice autenticat.** El servidor carrega l'intent congelat, DS_ORDER, UUID_OPERATION, IDPAG, import exacte, moneda, terminal i inscripcions. El navegador pot proposar dades o aportar documents; aquests romanen no verificats. No pot determinar rol, estat aprovat, font, VERIFIED_BY o VERIFIED_AT.
2. **Acreditar el pagador real.** Contrastar un document independent del registre comercial amb el rebut concret: confirmació verificable de l'entitat financera/proveïdor o document comptable contrastat amb aquesta font. Un callback signat confirma el rebut; per si sol no prova el nom del titular. Si el proveïdor no facilita identitat acreditable, no marcar PROVIDER_VERIFIED.
3. **Acreditar el titular econòmic per inscripció.** Registrar persona/entitat amb referència canònica comprovada independentment del destinatari fiscal. DIRECT requereix prova que pagador i titular coincideixen. THIRD_PARTY requereix document que expliqui en quin concepte paga el tercer i a qui corresponen els fons; ASSIGNMENT requereix cessió acreditada i el seu abast. Un pagament per un tercer no transfereix automàticament la titularitat a l'alumne.
4. **Revisar l'abast.** L'evidència ha d'identificar aquest rebut i totes les inscripcions afectades. Si és un mandat més ampli, conservar-lo i enregistrar una aplicació explícita a cada DS_ORDER/import/scope; no copiar files d'una fracció anterior. El model actual admet un titular per ID_INSC dins el rebut; titularitat dividida dins la mateixa inscripció requereix revisió i un model quantitatiu addicional.
5. **Aprovar amb capacitat explícita.** Un verificador comptable autenticat amb permís específic comprova identitat, procedència, titularitat i abast. El servidor obté actor i permisos de la sessió/backend i els revalida en el moment d'aprovar. Tenir accés FTP, administració tècnica o permisos de facturació no concedeix aquesta capacitat.
6. **Publicar l'atestació de forma atòmica.** Sota locks del rebut i del scope comercial, tornar a contrastar l'intent i publicar totes les files compartides juntament amb l'expedient, digest documental i esdeveniment d'aprovació. Si falla una inscripció, no publicar-ne cap. Mai INSERT manual com a substitut del procediment.
7. **Reprocessar el rebut existent.** El worker torna a consumir la notificació validada original i la mateixa ordre; no crea una ordre nova ni executa un segon càrrec bancari. Si la cua ja ha passat a REVIEW, utilitzar una acció de reconciliació autenticada i auditada que revalidi estat i proves. La manca d'evidència atura la liquidació interna però no desfà un cobrament que el banc ja ha confirmat.
8. **Conservar i corregir amb traça.** Evidència privada fora del DocumentRoot, amb referència opaca, SHA-256, origen, actor, data i versió del procediment. No incloure documents personals, PAN complet ni secrets al repositori. Repetició idèntica reutilitza l'atestació; mateixa clau amb contingut diferent falla. Correcció/revocació exigeix un nou esdeveniment i bloqueig de consum; mai sobreescriure titularitats de lots ja creats.

## Matriu d'acreditació proposada

| Cas | Prova exigida | Resultat si falta |
| --- | --- | --- |
| Pagador i titular coincidents | Font independent que identifica pagador, titular i rebut | REVIEW |
| Responsable paga per participants | Prova del pagador i acord explícit sobre titularitat per inscripció | REVIEW; no assumir alumne propietari |
| Entitat paga un grup | Identitat acreditada de l'entitat, representació i document sobre el titular dels fons | REVIEW; factura d'empresa insuficient |
| Cessió | Document de cessió, parts, import i abast comprovats | REVIEW; no transformar en DIRECT |
| Fracció posterior | Atestació del nou DS_ORDER i aplicació acreditada del document vigent | No copiar acreditació antiga |
| Històric sense acreditació | Expedient de conciliació amb proves reals | Cap backfill inferit |
| Dos pagadors en un rebut | Incompatible amb pagador únic del lector actual | REVIEW; model separat pendent |

Acreditar la titularitat no autoritza per si sol una devolució, compensació, cessió nova o canvi de curs. Aquestes accions exigeixen el seu propi mandat i permisos, preservant els lots d'origen.

## Contracte d'implementació derivat, encara no implementat

- Expedient separat de la projecció shared_receipt_verified_owner: identificador, estat, versions, documents/digests, referències canòniques, scope/import/moneda, decisió i auditoria append-only.
- Servei backend d'aprovació amb capacitat específica, validació de document, transacció, locks, idempotència amb comparació completa i escriptura de tot el scope. La taula actual no conté per si sola digest, versió, revocació ni prova del permís de l'aprovador.
- Adapter de proveïdor només si existeix i s'ha verificat un contracte que retorni identitat acreditada. ACCOUNTING_APPROVED exigeix revisió documental real; no és un fallback automàtic.
- Endpoints de backoffice amb autenticació, permís específic i protecció CSRF; pont intern autenticat si travessa INTRANET→SIF. Cap endpoint públic d'autoaprovació.
- Resolver que valida expedient publicat/vigent i binding al rebut abans de consumir-lo; conservar identificador/digest d'aprovació en la prova immutable de cada lot. No confiar només en text no buit.
- Permisos de BD de mínim privilegi: canal WEB i ingressos públics sense escriptura de la taula d'aprovació; separar la capacitat d'ingesta de la de cobrament.
- #707 comparteix la política documental i d'actor, però necessita binding específic BANK_REFERENCE/UUID_PAYMENT/import/moneda; no forçar un cobrament manual al DS_ORDER de Redsys.
- Prova/reconciliació operativa per navegador i desplegament dels fitxers per FTP; no requerir Bash al hosting de la responsable. DEV s'ha de completar abans d'exigir proves a sif_test.

## Proves i criteris d'acceptació pendents

| Prova | Resultat exigit |
| --- | --- |
| Actor anònim o sense capacitat; permís revocat abans d'aprovar | Rebuig sense files aprovades |
| VERIFIED_BY/font/estat manipulats al navegador | Ignorats com a autoritat; actor i font resolts al backend |
| Nom fiscal, token o callback sense document d'identitat | No acrediten titularitat |
| Rebut/import/moneda/operació/inscripció diferents del document | Rebuig íntegre |
| Scope incomplet o inscripció aliena | Cap publicació parcial |
| Tercer o cessió sense prova suficient | REVIEW |
| Replay idèntic i replay amb document/scope canviat | Reutilització i conflicte respectivament |
| Dues aprovacions competidores; caiguda en l'última fila | Una aprovació coherent o rollback complet |
| Revocació concurrent amb worker | Cap consum de prova revocada; lots existents preservats |
| Reprocessament després d'aprovació | Mateix DS_ORDER; un CHARGE; cap nou càrrec Redsys |
| Documents substituïts o digest divergent | Bloqueig i auditoria |
| FTP/HTTP DEV i permisos efectius del hosting | Evidència real conservada abans de promoure |

## Decisió concreta pendent

Aprovar o ajustar la via inicial **revisió comptable documental al backoffice autenticat**, designar qui pot aprovar i quins documents es consideren suficients per DIRECT, THIRD_PARTY i ASSIGNMENT. Definir també si cal un segon aprovador en algun cas. No s'atribueix aquest rol a Adam, Pablo, Isa o Meriem per inferència.

Alternatives proposades com a descartables: destinatari fiscal com a titular; autodeclaració del navegador; signatura Redsys com a prova d'identitat; INSERT SQL/FTP de valors aprovats; còpia d'evidència entre fraccions; ownership fictici per desbloquejar el worker.

## Estat real del lliurament

**DOCUMENTAT:** procediment proposat en aquesta branca.  
**IMPLEMENTAT:** lector i liquidació de #701 existents; aquest procediment i escriptor encara NO.  
**PROVAT:** no s'han executat proves d'aquest procediment.  
**VERIFICAT:** revisió documental i del lector; identitats/documentació real i hosting no verificats.  
**DESPLEGAT:** cap canvi d'aquesta proposta.  
**NO-GO:** activació operativa, PRE/PROD i acreditacions sintètiques. No modifica el criteri fiscal; les excepcions fiscals existents continuen pendents de validació.
