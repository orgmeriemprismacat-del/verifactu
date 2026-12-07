# UC-031 — Subsanar un registre fiscal

## Estat actual — DESENVOLUPAMENT COMPLET INTEGRAT A MAIN

La PR [#1392](https://github.com/orgmeriemprismacat-del/verifactu/pull/1392) s'ha fusionat amb autorització expressa. **Main verificat: `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`**, arbre `780313b27196c2d6fd48e0582e5ef0edc8efff2f`, idèntic al de la candidata revisada. **123/123 fonts executades i 185/185 fitxers necessaris coincideixen amb els blobs previstos.** Cap pendent de codi o integració conegut dins del recorregut de subsanació sobre factura immutable correcta, amb rebuig i recuperació.

[Integració, SHA, verificació i límits](06-integracio-main-2026-10-28.md). [Rebut de verificació](../../05-proves-i-evidencies/UC-031/2026-10-28-integracio-main/main-integration-verified.json). Configuració efectiva, validació fiscal operativa, proves d'entorn i desplegament continuen separats i pendents. No s'han repetit bateries runtime en la fusió ni s'han activat flags.

**SUPERADA PER aquesta integració** la limitació «en candidata / pendent d'integració» dels apartats històrics següents. Les proves i els SHA anteriors mantenen el seu context.

## Fotografia en candidata — implementació posterior a l'auditoria

**DESENVOLUPAMENT COMPLET EN LA CANDIDATA #1392**, per al recorregut de subsanació sobre factura immutable, inclosos rebuig conegut i recuperació. Main revisat continua a `ebc252d5fbe687741405b14262c1feddb821b272`; aquest encàrrec no autoritza integrar-lo, desplegar-lo, migrar BD ni activar flags.

- [Codi completat, regla vigent, recorregut, errors i límits](04-desenvolupament-complet-2026-10-28.md).
- [Consolidació final per fitxer, procedència i commits font](05-consolidacio-implementacio-2026-10-28.json).
- [Proves finals executades i hashes](../../05-proves-i-evidencies/UC-031/2026-10-28-implementacio/README.md).
- [Decisió d'implementació](../../../00-control/01-governanca/DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.md).

F-01/F-02/F-03/O-01 estan corregits i provats en la composició: font terminal coherent, modes AEAT vinculats a l'aprovació, certificat atòmic de correcció i FIFO compartit amb worker/mètriques. La sonda actual retorna **6 PASS / 0 FAIL / 0 observacions**. Els terminals originals i les incidències es conserven. Les proves d'entorn i els casos fiscals operatius segueixen ajornats; no hi ha cap pendent de codi conegut dins d'aquest perímetre.

## Fotografia inicial preservada — SUPERADA PER la implementació anterior

Tot el text següent descriu l'auditoria del commit `00cb2042be913e8a36f488fee5cc5377a535c1e3`, anterior a l'encàrrec de completar. Els seus FAIL i dependències són evidència històrica, no l'estat de la candidata actual.

**Auditoria nova de 28/10/2026. UC-031 NO COMPLETA per al recorregut amb rebuig i recuperació.** El recorregut principal ja està integrat a main mitjançant UC-074/076. Aquesta revisió reprodueix una incompatibilitat entre la font de subsanació i els terminals UC-077, una discrepància de marques AEAT i una dependència de continuació de cua. Les proves positives de components no resolen aquests punts.

## Tall, autorització i fonts

- Repositori: orgmeriemprismacat-del/verifactu.
- Main revisat: **ebc252d5fbe687741405b14262c1feddb821b272**; arbre **60d4e64bfb154c302c0308201e93bf0f9b494949**. Reconsultat abans de preparar la publicació.
- Encàrrec exprés: auditar UC-031, consolidar el codi/documentació necessaris, executar proves disponibles i documentar les correccions de fronts concurrents. No autoritza merge, desplegament, FTP, migracions de BD ni activacions.
- Llegits AGENTS.md, registre/protocol de decisions, README de repositori/documentació/SIF/Intranet, fitxa i UML històrics UC-031, dossiers UC-074/076/009/054/077 i PR relacionades. La memòria de converses no s'ha fet servir com a prova d'integració.
- Regles consultades: política de correccions de 10/10; DEC-UC074-APROVACIO-ROLS-2026-10-24-01; DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01; DEC-UC076-IMPLEMENTACIO-2026-10-26-01; DEC-UC077-WORKER-2026-10-26-01 i la seva integració. El conflicte entre política històrica i codi integrat s'explicita al dossier de troballes; no es declara resolt per una nova aprovació inventada.

## Lliurament d'aquest lot

1. [Recorregut, contracte observable, rutes, persistència i UML](01-recorregut-i-contracte-2026-10-28.md).
2. [Troballes, responsabilitats, proves reproduïbles i criteris pendents](02-auditoria-proves-i-dependencies-2026-10-28.md).
3. [Inventari per fitxer amb SHA i comparació main/codi-drive/original](03-inventari-consolidacio-2026-10-28.json).
4. [Evidència executada i límits](../../05-proves-i-evidencies/UC-031/2026-10-28/README.md).
5. [Diagnòstic executable nou](../../../sif/tests/run-uc031-composition-diagnostic.php): consumeix el workflow, validador, factory i repositori canònics; no implementa un segon writer. Retorna exit 1 mentre els dos defectes reproduïts continuïn presents. És una eina explícita de diagnòstic, fora del discovery ordinari.

S'han preservat els productors, consumidors i millores de main. No hi ha fitxers runtime d'aquest recorregut identificats com a absents de main i pendents de copiar literalment des de codi-drive. La funcionalitat que falta és la composició correcta després del rebuig, no una classe o pantalla que s'hagi de restaurar del llegat.

L'inventari fixa 134 fitxers de codi/proves/recursos del recorregut: 121 ja consolidats, 11 adaptats i 2 vies substituïdes; inclou també 27 fonts documentals/de governança. Els 161 blobs de la base materialitzada coincideixen amb el tall GitHub. «Ja consolidat» expressa presència i procedència, no absència de defectes. La política 10/10 i el README UC-076 conserven la reconciliació pendent del front propietari.

## Integrat, en branca i absent

| Peça | Estat comprovat |
|---|---|
| Proposta/confirmació UC-074, font immutable, writer, auditoria i consumidor UC-076 | Integrats per #1332, merge c9c055b642502ceab7777dc7256348061e807a30; preservats al tall revisat |
| Cua, intents i recuperació UC-009/054 | Integrats per #1297, merge 33f16191f1d8006c94a742e011ddd04162a02a90 |
| Terminals/alertes UC-077, REJECTED a DEAD_LETTER | Integrats per #1340, merge 688bbd7051c5f448f3a94c363bf317fbb64f0caa |
| Entrada comuna de factures i recuperació UC-005/074 | Integrades selectivament per #1358, merge a1479e8ff1f309ab423f37f13edd19d4c4a82b05; entrada UC-076 preservada |
| Fonts #1316 i #1333 | Obertes/DRAFT; part seleccionada ja integrada. No equivalen a absència de la implementació ni s'han importat en bloc |
| Dossier UC-031 i diagnòstic d'aquest lot | Nous en la branca d'auditoria; no s'atribueix aquesta publicació a main ni es fa merge |
| Compatibilitat de subsanació amb REJECTED/DEAD_LETTER | Defecte de codi reproduït, pendent del front UC-074/076 |
| Continuació segura després del terminal rebutjat | Dependència UC-031/076 amb UC-077/054; no hi ha tancament acreditat |
| Classificació/marques d'alta inicial rebutjada | Discrepància reproduïda amb AEAT §9.1.3; pendent reconciliació de codi/política i validació fiscal |

L'inventari de PR compara 50 paths runtime de #1316: tots són a main, 39 amb el mateix blob i 11 adaptats. S'han consultat les llistes de fitxers de les 192 PR obertes per als paths documentals que es proposa tocar. Els dos històrics UC-031 i l'addenda UC-076/12 no tenien solapament identificat. Política 10/10, README UC-076 i índex global conserven els seus propietaris i no es modifiquen aquí.

## Dictamen separat per dimensió

| Dimensió | Resultat d'aquesta auditoria |
|---|---|
| DOCUMENTAT | Recorregut i discrepàncies revalidats per aquest SHA; històric preservat |
| IMPLEMENTAT | Motor i canals a main; composició completa de rebuig/recuperació pendent |
| PROVAT | 199 comprovacions positives existents; diagnòstic nou 3 PASS / 2 FAIL / 1 observació |
| VERIFICAT LOCALMENT | PHP 8.3.6, SQLite en memòria, XML/XSD locals, Node amb dobles DOM i HTTP loopback sintètic |
| VERIFICAT EN ENTORN | NO EXECUTAT / AJORNAT; no s'infereix MySQL, AEAT o hosting de les proves locals |
| DESPLEGAT | No s'ha desplegat ni activat res en aquest lot |

Els 199 resultats existents es desglossen en 22 workflow SIF, 36 offline (34 runtime i 2 estàtics) i 141 de consumidor. No s'han comptat els 3 controls del diagnòstic com si corregissin els seus 2 FAIL. CI remota no acreditada.

## Pendents de codi, política i entorn

El traspàs als fronts compartits queda registrat a [#1389](https://github.com/orgmeriemprismacat-del/verifactu/issues/1389) i ha de resoldre conjuntament F-01/F-02/F-03 del [dossier de troballes](02-auditoria-proves-i-dependencies-2026-10-28.md), inclosa l'observació O-01. No s'ha de canviar un terminal a SENT, saltar un element bloquejat ni obrir flags per fer passar la prova.

Per a una validació posterior autoritzada cal configurar causes i rols efectius, versió de política, identitat/sessió, credencial HMAC i orígens del mateix entorn; després comprovar l'esquema, locks/durabilitat MySQL, recuperació real i transport AEAT TEST. Els defaults de SIF_UC074_RECORD_APPROVAL_ENABLED, SIF_UC074_RECORD_EXECUTION_ENABLED i SIF_UC076_INTRANET_ENABLED continuen OFF. Les dades sintètiques dels tests no són causes, rols o justificacions aprovats per operar.

Es reutilitzen [#1309](https://github.com/orgmeriemprismacat-del/verifactu/issues/1309) i [#712](https://github.com/orgmeriemprismacat-del/verifactu/issues/712) per a les verificacions d'entorn ja ajornades; [#723](https://github.com/orgmeriemprismacat-del/verifactu/issues/723) conserva el paraigua fiscal. Acabar aquest dossier no tanca la UC ni les dependències.
