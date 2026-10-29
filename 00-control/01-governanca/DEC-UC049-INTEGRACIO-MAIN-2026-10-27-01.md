# DEC-UC049-INTEGRACIO-MAIN-2026-10-27-01 · Fusió del codi UC049

**Estat:** ACORDADA EXPRESSAMENT, condicionada a la completitud del codi.  
**Data:** 27/10/2026 (Europe/Madrid).  
**Aprovació:** responsable del projecte, en aquesta conversa.  
**Instrucció literal:** «SI ESTA TTOT IMPLEMENTAT, INTEGRAHO EN EL MAIN».  
**PR:** [#1188](https://github.com/orgmeriemprismacat-del/verifactu/pull/1188).

## Context i condició comprovada

El circuit manual fiscal i QA es va completar a `28428eac6e1f8bd32bdd84c9dfb16514f9bae96b` i reconciliar amb main a `b67762ad957f7cc849eea416619e0aa0a08cf9ab`. Tall de main contrastat abans d'aquesta decisió: `5e5a7f90c21bed9f7ed574969fbda4fc57389e81`, 20 commits propis i cap commit de main pendent en aquella comparació.

La revisió final de codi, amb contrast independent, no identifica implementació pendent dins el perímetre UC049 documentat:

| Peça | Estat de codi |
| --- | --- |
| UI de factura i passarel·les Intranet | Preview, confirmació, estat, cancel·lació i recuperació connectats |
| Contacte fiscal | ALTA immutable, dades coherents i confirmació UC069 vinculada a la factura |
| Autorització | Sessió/edició/origen/CSRF; HMAC, FULL i permisos existents d'escriptura per mutacions |
| Cua i auditoria | Productor transaccional i idempotent sobre UC058 |
| Preparació i enviament | Compositor fix, PDF verificat, revalidació abans/després del claim i transport compartit |
| Resultat i cancel·lació | Actor/comanda/scope vinculats, ACK durable i cancel·lació abans d'intent |
| QA i entorns | DEV redirigit a bústia privada; TEST sense SMTP; controls PRE/PROD preservats |
| Paquet i traçabilitat | Manifests, runner, workflow, dossier i evidència publicats |

**Conclusió de completitud:** DESENVOLUPAMENT COMPLET del perímetre UC049 de la PR #1188. El lliurament a destinataris arbitraris i la conciliació econòmica d'altres UC no s'incorporen implícitament a aquest perímetre.

## Regla acordada

Fusionar la PR #1188 a `main` després de registrar aquesta decisió i comprovar que el HEAD no ha canviat respecte del candidat revisat. Fer servir el mecanisme normal de fusió de GitHub, conservant les proteccions del repositori i els canvis dels altres fronts.

**SUPERADA PER aquest acord** la restricció anterior de mantenir UC049 en DRAFT/sense merge per manca d'autorització de fusió o només per validacions d'entorn encara ajornades. Les condicions d'integritat documental, autorització de destinatari i controls d'entorn continuen vigents. No es modifica cap regla fiscal.

Les fonts funcionals continuen sent DEC-UC069-CONFIRM-2026-10-16-01, DEC-UC078-FORMATS-2026-10-16-01, DEC-DEV-MAIL-REDIRECT-2026-10-26-01 i el [dossier UC049/08](../../documentacio/04-casos-us/UC-049/08-reconciliacio-main-receptors-correus-2026-10-24.md). La reconciliació de la proposta genèrica de destinataris es conserva a #1374 i al dossier 28.

## Dependència GRUP i alternativa descartada

La PR #1017 continua OPEN/DRAFT en el tall revisat, HEAD `3ae9ff4e3689fe8f97bdbf068f701740d552077b`. El seu increment és la revalidació d'assignacions del ledger GRUP; el recorregut manual UC049 no l'executa ni en depèn. El compositor de #1188 ja denega factures individuals al rebut GRUP i aplica els guards fiscals d'adjunts.

Es descarta bloquejar aquesta fusió per la implementació econòmica d'UC016 o donar #1017 per integrada. També es descarta esperar una validació de hosting per descriure com a complet el codi ja revisat. Les proves d'entorn mantenen el seu seguiment propi.

## Proves i estat de lliurament

- **DOCUMENTAT:** aquesta decisió, [README UC049](../../documentacio/04-casos-us/UC-049/README.md) i [dossier 28](../../documentacio/04-casos-us/UC-049/28-enviament-fiscal-confirmat-i-ui-2026-10-27.md).
- **IMPLEMENTAT:** perímetre de la taula, PR #1188; resultat i SHA de fusió registrats a la PR.
- **PROVAT LOCALMENT:** passada anterior de 109 invocacions correctes, 1.109 assertions PHP, 158 controls estructurals i 28 proves UI. [Evidència amb ordres i blobs](../../documentacio/05-proves-i-evidencies/UC-049/2026-10-27-scoped-mail-native.json). Els 77 fitxers declarats conserven els hashes; aquesta revisió de fusió no reexecuta la suite.
- **CI:** el run UC049 `40486054722` del HEAD revisat va retornar `failure`, runner buit i `steps=[]`. No acredita CI verda ni assertions del projecte fallides.
- **VERIFICAT AL HOSTING / DESPLEGAT:** pendent; [#1378](https://github.com/orgmeriemprismacat-del/verifactu/issues/1378) continua oberta per MySQL, HMAC/HTTP, navegador, concurrència, SMTP QA i hosting.

L'autorització és de fusió de codi. No ordena desplegament, DDL, FTP, canvis de flags o secrets, SMTP real, AEAT ni proves amb dades reals. La idempotència per comanda i el localitzador per pestanya conserven els límits documentats.
