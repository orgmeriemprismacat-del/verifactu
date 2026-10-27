# UC-111 #1109 — integració canònica dels cinc fronts

27/10/2026 (Europe/Madrid). Encàrrec exprés «fes» després d'identificar les
integracions pendents. [Decisió i restriccions](../../../00-control/01-governanca/DEC-UC111-INTEGRACIO-DEPENDENCIES-2026-10-27-02.md).
Main incorporat: `0d5b08197dd7e6683f7cd8f1ba5e721f71e2190f`, dins de la branca
propietària a `9f5c0123e`. Mai s'ha fusionat la candidata a main.

**Reconciliació final:** main avança a `1232ce6906fa06949d88aa495093e66599af4a8a`
amb UC005/UC088. Incorporat dins de la candidata a `6168edac4`; únic conflicte al
registre documental, conservant ambdós fronts. S'ha repetit la suite completa:
150 lints i totes les proves seleccionades tornen a passar. Una única cua, client,
API i storage canònics; les autoritzacions de merge dels altres UC no s'apliquen a UC111.

## Codi integrat, amb procedència

| Front | HEAD font revisat | Merge dins #1109 | Resultat |
|---|---|---|---|
| #1018 | `81dfe148ca6dd8d9f1e0a207184c3ac1a47a1560` | `875ef6beb` | Client canònic, APIs stage/lookup i estats crus estrictes |
| #965 | `bbd29de72d1af0f50e09080fe209bee2f2a6387d` | `a7d454f33` | MIME dels bytes i storage privat immutable |
| #1044 | `305c7e00a747003fd7ae800735b9238497340828` | `d2f128938` | Portal autenticat i bridge privat WEB→PAY |
| #915 | `30e63c2c7c484eef03dc43aaafb76cd472494bcb` | `4e82ce8ae` | Preclaim/journal, writer sense correu, projecció i outbox |
| #1046 | `53e74aa8524228184cfde06de946e644ebac522e` | `cd95f68e6` | CLI manual de concessió postpagament i gates |

[Inventari per fitxer: origen, blob, destí, prioritat, dependències i estat](2026-10-27-inventari-integracio.json).
Les 73 entrades són procedència, no una afirmació que cada document sigui una
prova executable. Els cinc HEAD són ancestres de la candidata. No hi ha un segon
client, storage, journal o transport: es conserven els paths canònics. Les PR
d'origen continuen obertes; això no vol dir que el seu codi encara falti a #1109.

`sif/config/sif.php` conserva el main actual (inclòs UC088) i incorpora només el
camp opcional de correu de Secretaria sense valor per defecte. La resta de
merges de codi no ha tingut conflictes. Es preserven DNI/NIE complet, classificació
UC087, correspondència UC106 i exempció JASOM EXEMPT/E1, sense reobrir el saldo.

El manifest PAY/WEB declara ara els onze fitxers SIF i vint-i-set WEB de runtime
que faltaven. S'han comprovat existència i unicitat, sense construir ni publicar
cap paquet. Intranet/portal conserven els seus propis paths i el codi compartit
privat requereix la configuració del seu canal.

## Correccions executables durant la consolidació

### Stager PAY i ACK incert

`NovicePromotionEnrollmentStager` exigeix WEB confirmat i transacció SIF pròpia.
Es comproven BEGIN, cada prepare/execute i COMMIT abans de retornar èxit. Un
COMMIT fals o amb confirmació perduda no pot produir un ACK positiu; si el commit
ja ha estat confirmat per la connexió, no es fabrica un rollback.

El replay només pot presentar una operació i una validació encara pendents.
Una operació/validació avançada o una lectura amb múltiples coincidències entra
en conflicte i reconciliació, d'acord amb el lookup existent. No es reinicia la
decisió de Secretaria ni s'emet un dret nou. Runner PDO nou: 54 PASS, sense BD.

### Transport privat del portal

El relay Moodle→WEB fallava en comprovar el retorn de `curl_setopt_array` i del
protocol HTTPS. Ara una configuració parcial de TLS/transport impedeix executar
cURL. La resposta continua limitada a 4096 bytes, sense redirects ni reintents.
La prova aïlla el mètode privat de transport mitjançant reflexió i cURL simulat;
no evita el control d'upload real a l'entrada pública `send()`.

### Proves i CI sobre el codi canònic

La composició HMAC carrega per defecte el client canònic integrat, amb el blob
revisat `db91b5a17196239670b53f40d73ed09f0285af14`. El workflow ja no descarrega un
segon checkout de #1018. Les proves CLI s'adapten a la dependència present i
continuen fallant abans de BD si falta mysqli; no es relaxa el control d'entorn.

`sif/tests/run-uc111-consolidated-offline.sh` és l'ordre única reproduïble. Inclou
els tests de domini existents mitjançant un runner separat, sense el bootstrap
destructiu del runner d'integració. Corregit el detector estàtic antic del lookup
per exigir la representació int/string canònica ja aplicada pel servei.

## Proves efectivament executades

[Ordres, sortides i 156 blobs exactes](../../05-proves-i-evidencies/UC-111/2026-10-27-integracio-consolidada-offline.txt).
Contenidor sense xarxa, fonts/runtime/Node només lectura. PHP 8.4.24 per fakes i
lints; PHP 8.4.27 amb PDO/finfo per tests purs; Node 24.19.0. Exit final 0:

- **150 lints**; **27 runners WEB**, **14 SIF**, **9 Intranet**, **1 portal**, set
  regressions PHP compartides i tres contractes Node.
- **132 mètodes de domini/unitat existents PASS**. Inclouen regles del saldo,
  estats i polítiques de recuperació; no equivalen a SQL o fiscalitat real.
- Stager real amb PDO simulat **54 PASS**; client signat **43 PASS**; composició
  factory/coordinador/client/ACK/lookup **63 PASS**; lector PAY recovery **65 PASS**.
- Custòdia: **11 PASS, 0 SKIP**, inclosa cursa real de dos processos sobre
  fitxers temporals sintètics, sense sobreescriure el guanyador. MIME **7 PASS**.
- Bridge d'evidències **34 PASS**; portal **41 PASS**; transport relay **20 PASS**.
- Gates de concessions **74 PASS**; writer de Secretaria amb mysqli simulat
  **47 PASS**; cutover guard **15 PASS**; handler/worker de correu OFF provats.
- També es reexecuten remesa, sessió Performance Schema simulada, DNI/NIE,
  fiscalitat aprovada, preu, atomicitat i regressions del pricing compartit.

No sumar suites compartides ni mètodes repetits com a cobertura independent.
La primera passada detectà una expectativa CLI obsoleta (client absent); es
corregí i es repetí. Una passada posterior completà PHP però no Node perquè el
contenidor no en tenia binari; la passada final reutilitza el Node disponible
amb muntatge només lectura. No s'han descarregat paquets ni obert xarxa per les proves.

## CI remota: límit investigat

Al HEAD anterior `2655681eb`, witness-offline `121917520108` (run `40421718530`)
consta failure amb passos buits i logs_url=null. El log retorna **404 BlobNotFound**.
El connector no exposa anotacions de checks; la consulta de lectura amb `gh api`
retorna **Forbidden**. Això no identifica la causa ni acredita una fallada de PHP.
No s'han canviat facturació del compte, proteccions, checks o configuració Actions;
CI remota no és PASS. L'estat del HEAD publicat es comprova separadament a la PR.

## Què continua impedint el tancament funcional

**SUPERADA** la manca de codi canònic de #1018/#915/#965/#1044/#1046 a la candidata.
No hi ha cap altra dada pendent per al proveïdor inicial de persona/preu/IVA.
La integració a main i l'activació d'entorn no estan autoritzades.

- Migracions UC111/UC087/journal/evidències/concessions preparades; cap executada
  en aquest encàrrec, sense afirmar quin és l'estat físic del hosting.
  Cal verificar esquema efectiu, InnoDB, índexs, permisos i Performance Schema.
- Els gates de stage, lookup, portal, ingress, SMTP i concessions continuen OFF.
  El handler HTTP de Secretaria manté expressament el **503 incondicional** de
  main: el codi de dues fases és a sota, inactiu; cap flag el pot activar.
  Retirar aquesta quarantena/cutover requereix la qualificació del recorregut,
  sense presentar-ho com un endpoint ja utilitzable.
- Configuració real de rols, claus separades, arrels privades, límits i política
  de retenció de titulacions requerida per l'ingress: no s'omplen amb valors
  inventats. No s'assimila automàticament a retenció d'altres UC.
- MySQL real, dues sessions SQL, HTTP/TLS/HMAC entre dominis, CLI positiva amb
  BD, resultats incerts, notificacions i concessió postpagament completa no s'han
  executat. Les proves de storage són concurrència de fitxers, no de MySQL.

El runner `sif/tests/run-uc111-tests.php` no s'executa perquè invoca
TestDatabase::fresh()/DDL. Els flags només es fan servir en processos de prova
amb E/S simulada; cap flag operatiu ha canviat. Sense SMTP, Redsys, factura,
concessió real, desplegament o merge a main. Validació fiscal d'entorn quan
pertoqui, sense afirmar dictamen extern. DOCUMENTAT/IMPLEMENTAT/PROVAT OFFLINE:
sí, al perímetre descrit; HOSTING/E2E/DESPLEGAMENT: no.
