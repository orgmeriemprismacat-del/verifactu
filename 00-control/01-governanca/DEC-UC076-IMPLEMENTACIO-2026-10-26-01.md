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

## Continuació de consolidació a la candidata existent

Després del lliurament del consumidor, la responsable torna a indicar «continua».
S'executa la consolidació ja encomanada a **la mateixa #1332**, sense crear una
segona candidata: #1316 `2ee892600b5adea43c48f55e31f81acf25d29fad` i els dos
commits de precisió BIGINT de #1297 fins a
`17016214f71e90b0eaa3a065fe5babfab5690ba0`.
Es preserven autories, procedència `cherry-pick -x`, millores del candidat
anterior i tots els guards. Només es compon el manifest; no es reimplementen
els serveis. [Tall, matriu i estat](../../documentacio/04-casos-us/UC-076/06-integracio-candidata-2026-10-26.md).

**SUPERADA PARCIALMENT PER aquesta consolidació** la dependència anterior que
deixava UC-076 fora de #1332. Les fonts continuen sent propietat de les seves PR;
no s'han fusionat. La connexió comuna UC-076 continua al front #1333, que ara
ofereix UC-005; el classificador general i la sessió compartida no es dupliquen.

La proposta operativa `PROP-UC054-QUEUE-HEAD-2026-10-18-01` segueix **PENDENT DE
RATIFICACIÓ**, amb el mateix abast i regla de la candidata anterior. «Continua»
autoritza seguir desenvolupant/consolidant, sense autoritzar merge, SQL, FTP,
hosting, enviament AEAT o flags. Verificacions d'entorn i gate #1309 ajornats.

## Reconsulta posterior: dependència AEAT integrada a main

Durant la consolidació, main avança a
`33f16191f1d8006c94a742e011ddd04162a02a90`, que integra #1297 fins a
`147145f699cfdd7422bbfc366459c9a261995c40`. Es conserva aquest codi canònic i
la confirmació `DEC-UC054-RETRY-CONFIRMACIO-2026-10-26-01` integrada: tres intents
totals per defecte, retry tècnic limitat, incidència/revisió en esgotar-los i
REVIEW/UNCERTAIN sense autoreenviament quan el resultat remot és incert.

**SUPERADA PARCIALMENT PER la confirmació de main** la motivació de bloqueig
d'implementació atribuïda a `PROP-UC054-QUEUE-HEAD-2026-10-18-01` a les notes
anteriors. La proposta d'alertes continua històrica i no adoptada; no és una
decisió nova necessària per implementar la regla vigent. No s'alteren llindars,
salts de cua o reobertura de DEAD_LETTER. El merge de #1297 l'ha fet el seu
front; aquí no es fusiona cap PR ni es dedueix autorització per fusionar #1332.

La mateixa candidata s'alinea amb el nou arbre main mitjançant composició
selectiva de fonts i un commit amb main com a pare. L'historial anterior es
conserva íntegre a `archive/uc075-main-candidate-before-main33-20261026`
(`8477ccf68`). La PR es reposa amb `force-with-lease` limitat al cap publicat
revisat `fff23b69d`; cap avanç concurrent es pot sobreescriure. Això evita
duplicar el delta AEAT ja integrat al diff, sense merge propi. `original/`, `codi-drive/`, BD i
configuració efectiva es preserven exactament com són al main nou; no s'hi
aplica cap delta UC-076. [Matriu, proves i límits actuals](../../documentacio/04-casos-us/UC-076/07-reconciliacio-main-33f-2026-10-26.md).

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

## Consolidació de l’entrada amb main cf062

La candidata #1332 reuneix el mateix front #1316 `fa0ceb6a6` i #1333 `3eb803f4a`,
preservant l’avanç concurrent UC005 `3278c3e85` i main UC008/AEAT.
**SUPERADA PARCIALMENT** la manca d’entrada comuna d’aquesta variant. No es
modifica la regla fiscal ni l’autorització operativa.
[Fonts, recorregut i límits](../../documentacio/04-casos-us/UC-076/09-consolidacio-entrada-comuna-2026-10-26.md).

## Preparació de la dependència compartida d’identitat PRE/PROD

Continuació tècnica de l’encàrrec d’implementar UC076: s’adapten el connector
read-only i el gate existents als noms de BD/PAY ja acordats a ENVIRONMENTS.
Nou gate de preparació OFF i aprovació externa de fonts, sense valors efectius
aprovats, secrets, canvis d’autenticador o regla fiscal.
**SUPERADA PARCIALMENT** la manca de codi d’aquesta dependència; es conserven
la validació ajornada, seguretat legacy, causes/rols i activació pendents.
[Contracte i proves](../../documentacio/04-casos-us/UC-076/10-preparacio-identitat-pre-prod-2026-10-26.md).

## Consolidació posterior amb main762

Es preserven UC077/UC044 integrades, comprovador i loader canònics. La mateixa
candidata #1332 conserva la font #1316 i la comuna #1333, amb identitat preparada
i sense activació. [Fonts i proves](../../documentacio/04-casos-us/UC-076/11-reconciliacio-main-762-2026-10-26.md).
**SUPERADA PARCIALMENT** la reconciliació pendent del tall anterior, no les
autoritzacions/validacions d’entorn o materials.


**SUPERADA PARCIALMENT PER [DEC-UC076-FUSIO-2026-10-26-02](DEC-UC076-FUSIO-2026-10-26-02.md):** la responsable autoritza expressament la integració d’aquest lot a main. La resta de límits operatius i fiscals continua vigent.
