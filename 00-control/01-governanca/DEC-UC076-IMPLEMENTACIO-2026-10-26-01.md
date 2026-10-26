# DEC-UC076-IMPLEMENTACIO-2026-10-26-01 — executar la implementació UC-076

- **Estat:** ACORDADA pel que fa a l'encàrrec d'implementar; cap aprovació nova de causes fiscals o activació.
- **Origen:** instrucció expressa de la responsable en aquest xat el 26/10/2026: «hauries de realitzar la implementació del cas uc-076».
- **Abast:** completar el recorregut backend UC-076 reutilitzant UC-074 i el motor de registres existent. Es mantenen totes les prohibicions de merge, desplegament, FTP, migracions i flags.
- **Regla fiscal conservada:** política canònica de correccions de 10/10/2026. El registre corrector manté la mateixa identitat de factura; no modifica la factura emesa ni produeix diners.
- **Materialització tècnica revalidada:** reconstruir els camps de registre amb `FiscalMapper` a partir del `fiscal_snapshot` immutable, verificat i vinculat a l'ALTA original. Aquesta font ja existeix al writer canònic `InvoiceRepository`; no s'inventa una taula, perfil mutable o corrector fiscal del navegador.
- **Variant implementada:** correcció del registre perquè reflecteixi la factura immutable correcta. Si és errònia la factura o el snapshot mateix, aquesta font no ho corregeix: retornar conflicte/revisió al classificador UC-074, que decidirà el tractament corresponent.
- **Alternatives descartades:** segon executor de registres; acceptar `corrected_fields` des del canal; modificar l'original; afegir una migració; deixar únicament un verifier que retorni 503.
- **No competència:** continuació al front propietari #1316; incorporació dels tres commits propis de #1325 sense reescriure el seu contingut. #1325 queda administrativament substituïda quan es publiqui aquesta continuació. No es modifica el projector `InvoiceQueryService` de #1296 ni es duplica la pantalla comuna.
- **Traçabilitat:** [implementació, contracte i límits](../../documentacio/04-casos-us/UC-076/03-implementacio-reconstruccio-snapshot-2026-10-26.md), codi `de479894352dc6b3d0e8036d987b1a198352bb9b`.
- **Proves:** 22 casos SQL amb SQLite en memòria, 32 comprovacions prèvies, 7 runners UC-074 i 5 de consumidors compartits; tots PASS. No són MySQL ni HTTP real.
- **Pendent de decisió/configuració:** causes admeses, permisos/identificadors reals de rol, habilitació i validació fiscal d'entorn. Les llistes i flags es mantenen buits/OFF per defecte. Cap causa sintètica de test és política de producció.

DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT segons el perímetre anterior;
MAIN, verificació d'entorn i desplegament continuen separats. L'encàrrec no
aprova una segona via per corregir dades d'una factura emesa ni permet classificar
qualsevol causa com a subsanació.

## Continuació del consumidor — 26/10/2026

La responsable indica «continua» després del lliurament del backend i de la
identificació dels pendents del consumidor. Es materialitza el mateix encàrrec
amb un espai específic UC-076 a Intranet, sobre `preview_record`, `approve_record`,
`execute_record` i `get_record` del contracte propietari. No canvia cap regla
fiscal, criteri de classificació, causa aprovada o rol efectiu.

El canal conserva referències/proposta/evidència abans d'enviar l'aprovació i
desa l'estat incert abans de cada escriptura remota. Un paquet de continuació
és només una referència de recuperació, **mai una prova d'aprovació**: SIF torna
a comprovar l'actor, l'event autoritatiu, factura, font, política i fingerprint.
L'executor rep només factura i UUID de decisió; no reconstrueix payloads fiscals.

Es preserva el front comú `feat/intranet-invoice-treatment-review-20261024`
a `7b29731d544cb33d945731b5d9a22ca4e6efe74a`, inclosa la seva
[decisió de circuit comú encara en branca](https://github.com/orgmeriemprismacat-del/verifactu/blob/7b29731d544cb33d945731b5d9a22ca4e6efe74a/00-control/01-governanca/DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md).
No es duplica la seva pantalla ni el classificador de #1296. La connexió d'entrada
des d'aquella pantalla és una dependència de codi, identificada amb fitxer i
prova al [dossier del consumidor](../../documentacio/04-casos-us/UC-076/05-consumidor-intranet-2026-10-26.md).
Reconsulta final: aquella branca ha avançat a
`756858770288101617bcbf0338956fb5245917f4` i s'ha publicat a #1333 amb proposta,
aprovació i execució UC-005 per destinatari. **SUPERADA PER aquesta reconsulta**
la fotografia de només lectura de `7b29731`; la connexió UC-076 hi continua absent.
La candidata #1332 conserva una versió anterior de #1316 i ha de recollir aquest
increment al seu front; no es crea una candidata competidora.

La configuració nova d'Intranet és OFF amb allowlists buides, sense canviar la
configuració efectiva de cap entorn. Proves locals noves: 79 PASS segons el
dossier. Hosting, MySQL, HMAC real i AEAT queden NO EXECUTATS / AJORNATS segons
l'encàrrec. No s'autoritza merge, FTP, desplegament, migracions ni flags.

## Seguiment de consolidació sobre main després de #1297

La continuació expressa «continua» es materialitza a la mateixa candidata
[#1332](https://github.com/orgmeriemprismacat-del/verifactu/pull/1332), amb font
executable congelada d'aquesta PR `2ee892600b5adea43c48f55e31f81acf25d29fad`.
Main reconsultat `33f16191f1d8006c94a742e011ddd04162a02a90` ja ha integrat #1297
fins a `147145f699cfdd7422bbfc366459c9a261995c40`. Es preserva el codi canònic,
no es duplica el seu worker ni es declara integrada UC-076 per aquell merge.

La confirmació `DEC-UC054-RETRY-CONFIRMACIO-2026-10-26-01` de main supera el
bloqueig d'implementació que s'havia atribuït a la proposta d'alertes: tres
intents totals per defecte, incidència/revisió i incertesa sense autoreenviar.
No s'alteren llindars o capçal ni s'aprova cap activació. Es conserva el límit
de la font immutable correcta i la derivació comuna UC-076 pendent de #1333.

La candidata i les proves pròpies són al seu dossier; aquest front font només
rep documentació i la restitució de dos IDs UC aliens al seu valor `021` de
main. L'històric anterior de #1332 es conserva en branca d'arxiu per poder
rebasar la mateixa candidata amb lease al SHA revisat, sense merge propi.
Cap canvi de runtime, secrets, dades o configuració efectiva aquí.

## Continuació: entrada des de la pantalla comuna

La responsable torna a demanar «continua» després del lliurament que deixa
pendent l'entrada comuna. Es completa aquesta peça en els fronts existents:
suport de context/consumidor a #1316, hooks a la mateixa #1333 i composició
posterior a la mateixa #1332. Cap implementació paral·lela del classificador.

La pantalla comuna rellegeix amb SIF la factura seleccionada i crea un context
temporal de sessió vinculat a actor/factura. Navega amb POST, només token de
context i CSRF; UUID i fets no entren a la URL. El formulari UC-076 prepara
exactament la factura del context i conserva qualsevol operació fiscal incerta
o aprovada pendent. La proposta i la verificació de modalitat/font/causa segueixen
a `preview_record`, l'aprovació a `approve_record` i l'execució al writer existent.
L'entrada no genera classificació, aprovació, registre, PDF o diners.

Es mantenen els rols/causes efectius pendents, defaults OFF, regla fiscal i
controls de recuperació. Aquesta continuació no aprova una nova causa ni variant.
La CSP comuna permet formularis només al mateix origen per a aquesta navegació;
el backend revalida sessió, lectura/edició, scope, origen i CSRF. El POST de la
pàgina valida el token de propòsit i context de sessió abans de mostrar la factura.

[Contracte, procedència, errors i proves](../../documentacio/04-casos-us/UC-076/08-entrada-comuna-2026-10-26.md).
**SUPERADA PARCIALMENT** la manca d'entrada UC-076 per a aquesta variant als
talls anteriors. No equival a tancar totes les sortides UC-074, habilitar PRE/PROD,
verificar entorn o autoritzar merge, FTP, BD, desplegament o flags.

## Preparació de la dependència compartida d’identitat PRE/PROD

Continuació tècnica de l’encàrrec d’implementar UC076: s’adapten el connector
read-only i el gate existents als noms de BD/PAY ja acordats a ENVIRONMENTS.
Nou gate de preparació OFF i aprovació externa de fonts, sense valors efectius
aprovats, secrets, canvis d’autenticador o regla fiscal.
**SUPERADA PARCIALMENT** la manca de codi d’aquesta dependència; es conserven
la validació ajornada, seguretat legacy, causes/rols i activació pendents.
[Contracte i proves](../../documentacio/04-casos-us/UC-076/10-preparacio-identitat-pre-prod-2026-10-26.md).
