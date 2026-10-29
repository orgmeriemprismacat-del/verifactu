# UC-076 — consolidació a la candidata existent #1332

**Històric de composició anterior a l'avanç de main. SUPERADA PARCIALMENT PER**
la [reconciliació amb main `33f16191f`](07-reconciliacio-main-33f-2026-10-26.md)
quant a font AEAT encara en branca, inventari i bloqueig de la proposta UC-054.
Els 42 runners descrits pertanyen al seu SHA; no es traslladen al codi nou.
La seva evidència és al commit `8477ccf6884299344a84e2315802daedb41092ad` i
es conserva al mateix path històric. El criteri actual de reintents és el
confirmat a main; la proposta d'alertes no és un bloqueig d'implementació.

## Fonts revisades

| Font | SHA i estat |
| --- | --- |
| main | `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`, sense aquest increment |
| #1332 anterior | `fff23b69d13cfc0bbbf27d2b228605492c64052f`, candidata UC-075/AEAT sense el backend UC-076 nou |
| #1316 propietària UC-074/075/076 | `2ee892600b5adea43c48f55e31f81acf25d29fad`, backend i consumidor específic provats en branca |
| #1297 propietària AEAT | `17016214f71e90b0eaa3a065fe5babfab5690ba0`, precisió BIGINT de lectura/consumidor i proves locals |
| #1333 pantalla comuna | `756858770288101617bcbf0338956fb5245917f4`, UC-005 de destinatari en branca; connexió UC-076 absent |
| #1296 política/productor general | `a8e0cb0be880b84cdedf2fde1d108680c9a9c238`, nova proposta de destinatari en branca, sense donar-la per integrada |

L'encàrrec de continuar materialitza l'objectiu de consolidació inicial. S'estén
**la mateixa branca/PR #1332**, sense fusionar les fonts, escriure a main o crear
un integrador competidor. Els seus dotze commits font es conserven amb
`cherry-pick -x` i la seva autoria. Les PR propietàries mantenen els seus heads.

## Codi compost i procedència

[Matriu individual de fonts, blobs i arbres protegits](2026-10-26-integracio-candidata-fonts.json).
Els **41 paths de codi/proves** necessaris del delta tenen classificació i
origen fixats. La promoció és des del codi canònic revalidat; els contrasts amb
`codi-drive/`/`original/` del [dossier de backend](03-implementacio-reconstruccio-snapshot-2026-10-26.md)
i [consumidor](05-consumidor-intranet-2026-10-26.md) es conserven. Aquells arbres
no són dependències operatives ni es tornen a copiar.

- **Promogut idèntic:** backend UC-076, font immutable, consumidor/sessió, API i
  proves de #1316. També lectura BIGINT i JS/proves canònics de #1297.
- **Adaptat:** manifest PAY, només unió additiva. Conserva totes les 1.091 fonts
  SIF anteriors i afegeix les cinc classes UC-076: **1.096 SIF / 128 WEB /
  678 WEB-runtime**, sense duplicats ni fonts crítiques no declarades.
- **Ja consolidat/preservat:** writer UC-075, client HMAC, lifecycle amb timezone
  UC-054 i capacitat de test, millora WEB de main i les altres fonts del candidat
  anterior. No se sobreescriuen per versions antigues dels propietaris.
- **Adaptat només en metadades:** procedència UC-009. Composició semàntica del JSON
  conserva els canvis independents i l'històric; només es repina la unió PAY.
  El checker és idèntic a #1297, sense rebaixar guards ni recomptes: **73 + 109
  pins**. La fotografia de release anterior es desa amb nom explícit.
- **Substituït:** fotografia #1332 que afirmava que UC-076 només era 503; queda
  històrica amb SUPERADA PER. Writers retirats continuen retirats.
- **Pendent del seu front:** enllaç UC-076 a la pantalla comuna #1333, que no
  s'importa ni es modifica en aquesta passada; proposta general de #1296 i
  consolidació PRE/PROD del bootstrap compartit.

Els únics conflictes de composició han estat la unió de manifest PAY i dues
zones del JSON de procedència UC-009. No hi ha conflicte de comportament resolt
reescrivint un servei fiscal. Tot el runtime UC-076 és byte-idèntic a #1316;
els nous paths de runtime/proves AEAT són byte-idèntics a #1297.

La comprovació de preservació del registre ha detectat dues referències alienes
canviades de `021` a `022` al commit font `58a3b04eb` de l'anterior lliurament
UC-076. S'han restituït literalment els dos textos de main, sense modificar
regles PACK/GRUP/deute ni obrir aquell abast. La prova final compara totes les
línies no buides de main i no n'hi falta cap. També es corregeix al front font
#1316; no es considera una nova decisió funcional.

## Recorregut i recuperació conservats

Intranet UC-076 → mateix client HMAC → API fiscal-record-correction → preview
de font congelada → aprovació humana immutable UC-074 → executor únic →
registre/control/cadena/cua/audit atòmics → consulta i recuperació pel mateix
event. El consumidor mostra els fets aprovats a un altre executor abans de
confirmar. Timeout/ACK perdut conserva exactament la mateixa operació, sense
reintents fiscals automàtics ni camps AEAT del navegador.

La cua existent segueix el worker serial i els guards AEAT del candidat. La
millora de #1297 manté IDs BIGINT com a decimals exactes des de la projecció
fins a consulta i reconciliació simulades; no es converteixen en `Number` de JS.
No s'obren panells, ni s'envia SOAP per aquest canvi. Remès i acceptat/rebutjat
continuen sent estats separats.

La variant UC-076 continua sent **registre incorrecte / factura immutable
correcta**. Una factura/snapshot incorrectes requereixen revisió UC-074. No es
genera factura nova, devolució, matrícula, PDF nou o SMTP en aquesta subsanació.

## Verificació i límits

Els PASS de #1316 i del candidat anterior són històrics. Aquest arbre conjunt
requereix proves pròpies; [resultats, ordres, hashes i límits del nou tall](../../05-proves-i-evidencies/UC-076/2026-10-26-integracio-candidata/README.md).
L'inspector i el checker només acrediten el seu perímetre; no substitueixen
proves de negoci, infraestructura o fiscalitat.

**PASS sobre `2463ac38d02172d6665c044a431568495c358ba2`: 42/42 runners**,
40 lints PHP/JS, 182 pins UC-009, tres mètodes estàtics de contracte UI i
inspector de 938 PHP sense fonts absents/errors. Builder local: **2.710 fitxers
de codi**, `readyToActivate=false`, zero dependències runtime absents i sense
secrets. El tall era net; els canvis posteriors són documentació/evidències,
inclosa la restitució de les dues referències del registre. No es repeteixen
proves sobre codi que no ha canviat ni es trasllada aquest PASS a main.

**NO EXECUTAT / AJORNAT:** MySQL8 i locks/concurrència/COMMIT reals, migracions,
hosting, sessió/menú/RBAC reals, HTTP/HMAC/TLS entre servidors, navegador real,
AEAT TEST/certificat, PDF/QR/SMTP i gate global #1309. Es manté el límit DEV/TEST
del bootstrap d'Intranet, sense autoritzar-ne una expansió a PRE/PROD.

**PENDENT DE RATIFICACIÓ:** `PROP-UC054-QUEUE-HEAD-2026-10-18-01`, segons el
[dictamen propietari UC-054](../UC-054/2026-10-26-dictamen-certificacio-global.md).
Es manté el llindar agregat DEAD_LETTER i bloqueig al capçal; no s'ha decidit
si una fila posterior sota llindar ha de bloquejar globalment el preflight.
Aquest increment no aprova aquella regla ni un GO de merge per inferència.

**Pendents de codi:** entrada comuna UC-076 #1333; proposta general #1296 quan
correspongui al cas; canal de sessió compartit PRE/PROD. **Pendents de decisió /
configuració:** ratificació UC-054, causes i rols efectius, política/versionat,
validació fiscal i paràmetres d'entorn. Cap causa/rol sintètic dels tests és
política autoritzada.

La candidata conserva OFF, allowlists buides, les dues entrades AEAT 503,
mutadors antics 410/default-deny i PROD AEAT enabled=0. Arbres `original/`,
`codi-drive/`, BD/migracions i configuració efectiva intactes respecte de #1332
anterior. Codi en candidata, main, verificació i desplegament són estats separats.
UC-076 no queda tancada per aquesta consolidació. Sense merge, FTP, SQL, activació,
desplegament o enviament de missatges.
