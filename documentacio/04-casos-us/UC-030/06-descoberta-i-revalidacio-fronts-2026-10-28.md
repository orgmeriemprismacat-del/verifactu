# UC-030 — Descoberta operativa i revalidació dels fronts

> **Tall històric preservat. SUPERADA PARCIALMENT PER [la composició canònica](07-composicio-canonica-2026-10-28.md)**
> la situació dels selectors/diagnòstics/manifest, ara resolta a la candidata,
> i la manca d'integració dels fronts031, ara comprovada a main. La restricció
> pròpia de predecessor ALTA/ANULACIO queda superada: UC075 ja admetia també
> SUBSANACIO rebutjada. Els SHA i resultats següents conserven el seu tall.

## Estat i abast d'aquest increment

**IMPLEMENTACIÓ PRÒPIA COMPLETA I PROVADA EN CANDIDATA #1391; DESENVOLUPAMENT
CANÒNIC PENDENT DE CONSOLIDACIÓ.** L'entrada ja és utilitzable sense consultar
identificadors a la BD. La composició amb les noves branques UC031/077/054 té
un conflicte d'integració reproduït i queda pendent als fronts propietaris.
No es declara completada aquesta composició ni la integració a main.

[DEC-GOV-UC-DEV-2026-10-16-01](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md)
exigeix codi i dependències integrats a main per certificar desenvolupament.
La denominació anterior «DESENVOLUPAMENT COMPLET EN CANDIDATA» queda
**SUPERADA PER aquesta qualificació precisa**: acredita una implementació
de branca, no l'estat canònic demanat. La ratificació operativa i les proves
d'entorn són dimensions separades; no s'usa la seva absència per amagar la
dependència de codi/integració identificada.

Base de construcció i proves: `ebc252d5fbe687741405b14262c1feddb821b272`.
Main ha avançat durant la tasca a `673c94ab332e6495ce823fa0c101b76b0896b46b`
per la integració UC128. S'han contrastat els arbres: cap dependència runtime
SIF/Intranet materialitzada d'UC030 ha canviat; s'ha rellegit el nou registre
de decisions. La candidata no incorpora ni es declara basada en aquest merge.
Candidata abans de l'increment: `9159449ec3c09f5e6340a15ed5b4ba2960093cdc`.
Els blobs del nou codi i les ordres executades consten a les
[evidències de descoberta](../../05-proves-i-evidencies/UC-030/2026-10-28/descoberta/README.md).
La nova petició expressa de completar el desenvolupament manté l'abast i les
prohibicions de merge, desplegament, FTP, migracions i activació de flags.

## Buit reproduït i correcció implementada

La pantalla del commit anterior demanava `head_queue_id`, `successor_queue_id`
i `attempt_uuid`. El readback UC075 disponible no proporcionava aquests tres
identificadors; el panell i l'AJAX AEAT UC009 retornaven 503 abans del lector.
Una ruta directa documentada no resolia aquesta manca de dades d'entrada.
Per tant, la qualificació anterior d'entrada completa queda **SUPERADA
PARCIALMENT PER aquest increment**. Les proves antigues segueixen acreditant
els comportaments que executaven; no acreditaven una descoberta d'IDs.

Ara el botó principal **«Localitza i previsualitza»** envia només
`{"action":"discover"}` al mateix AJAX i endpoint signat. No necessita IDs,
URL, actor, entorn o evidència aportats pel navegador. La ruta directa
`intranet/uc030-revisio-capcal.php` és una entrada operativa documentada quan
s'autoritzin els gates; no es reactiva el panell UC009 ni s'edita el seu front.

La descoberta comparteix autenticació, rol de revisió, permís d'edició, CSRF,
HMAC, lock del worker i transacció. Selecciona el capçal efectiu actual; deriva
l'últim intent sense ambigüitat i busca cues posteriors PENDING/zero intents de
la mateixa factura. Examina com a màxim 50 candidates; una 51a fila fa fallar
la consulta, sense truncar silenciosament. Un successor correlacionat ha de
ser ANULACIO/RECHAZO_PREVIO i referenciar exactament el registre rebutjat.
Si n'hi ha dos, es rebutja l'ambigüitat abans de triar-ne un arbitràriament.

La candidata única passa **la mateixa `AeatRejectedHeadProof` completa** que
el preview explícit, amb comprovació inicial. La resposta és el contracte
existent `READY_FOR_REVIEW`, incloent IDs, empremta i projecció acotada de
prova. El navegador valida tipus i coherència, emplena les referències i
presenta la revisió. La confirmació continua exigint motiu i consentiment
humà explícit; la descoberta no crea ni una comanda ni un justificant.

| Resultat | Comportament |
| --- | --- |
| `EMPTY` | Cap capçal efectiu; observació sense revisió preparada. |
| `HEAD_NOT_TERMINAL` | El capçal actual no és un DEAD_LETTER revisable; no es busca un capçal posterior. |
| `NO_APPROVED_SUCCESSOR` | No hi ha candidata pendent correlacionada; es deriva l'operador al circuit UC075 existent. |
| Intent/candidata ambigu, payload o prova corruptes | Conflicte; no es converteix en absència ni s'escull una alternativa. |
| Error SQL | Error d'infraestructura; mai èxit buit. |
| Comanda incerta, storage corrupte o operació en curs | Descoberta bloquejada al consumidor; identitat i bytes de recuperació preservats. |

Les proves comparen totes les files fiscals, cua, intents, cadena, controls,
estat de worker i auditoria abans/després de descobrir, i exigeixen només
SELECT en el model. El nonce HTTP continua sent el journal d'autenticació
separat del servei funcional, com a la resta d'operacions internes.

## Fitxers i procedència

Aquest increment modifica només el servei i els consumidors **propis UC030**,
els seus tests, el runner agregat i la documentació. No canvia `SerialWorker`
ni `FiscalQueueRepository`, que ara també apareixen als fronts nous. No hi ha
promoció legacy: la implementació s'adapta al contracte canònic de la revisió
ja publicada. `original/` i `codi-drive/` romanen intactes.

La [matriu anterior](05-continuacio-revisada-2026-10-28.md) continua descrivint
el writer, comprovació immutable, continuació, idempotència i recuperació.
S'hi afegeix el requisit executable **«iniciar la revisió sense IDs externs»**,
cobert pel nou runner de descoberta i pel consumidor real en Node VM.

## Proves executades

- **375 PASS** al nucli i suites compartides; **17 runners PASS**, zero FAIL i
  zero NO EXECUTAT. Inclou les 22 comprovacions noves de descoberta i els 55
  casos de continuació, sense sumar-los una segona vegada.
- **41 PASS** d'accés/entrada Intranet, **26 PASS** del client HTTP/HMAC sintètic.
- **31 PASS** del JavaScript UC030 i **11 PASS** de regressió UC075 en Node VM.
- Sintaxi dels PHP modificats comprovada separadament.

Total de comportament de la candidata: **442 PASS PHP + 42 PASS JavaScript**.
MySQL, navegador/sessió en hosting, cURL/TLS real, custòdia privada i AEAT
continuen NO EXECUTATS. La validació d'entorn es manté ajornada expressament.

## Reconsulta de branques: implementat en branca no és integrat

Després de publicar UC030 han avançat aquests fronts, sobre el mateix main:

| Front | SHA reconsultat | Efecte per a UC030 |
| --- | --- | --- |
| #1392 UC031 | `e968050c02b6359412f54076e95b99b3f57641da` | Composa la continuació pròpia de SUBSANACIO. |
| #922 UC077 | `3c40534ac691b8ae8df6f6f97439bd180529bcb9` | Ara també porta els dos fitxers worker/repositori compartits. |
| #924 UC054 | `a06978916f28c56adbb6edba018fb6b2276de3cf` | Diagnòstic i selector que reconeixen el certificat UC031. |
| #1316 UC074/075/076 | `07939f6150571881b1bd480314bac7dff0e02d6c` | Productor UC031 i reconciliació documental de la política històrica. |
| #1296 cas comú | `b55604b9812964e39d6291559621818c2f079a07` | Adaptació del cas comú UC031, sense descoberta UC030. |

La fotografia de propietat de 198 PR era correcta al seu tall i es conserva.
Ara existeix solapament nou als dos fitxers compartits. Les noves branques no
s'han donat per integrades ni s'han importat en bloc.

### DEP-UC030-04 — composició dels selectors, FAIL reproduït

UC030 consumeix `AEAT_REJECTED_HEAD_REVIEWED`, amb revisió humana separada de
l'execució ANULACIO. UC031 consumeix `FISCAL_QUEUE_TERMINAL_RESOLVED`, amb
certificat atòmic de l'execució aprovada SUBSANACIO. La decisió UC031 manté el
contracte UC075 separat i no supera la decisió UC030.

S'ha executat el mateix estat sintètic amb justificant UC030 vàlid en dos
universos de classes. Amb els fitxers UC030, el selector i claim trien la cua
3 i el worker la lliura una vegada. Substituint literalment els dos fitxers
compartits pels UC031, més els seus dos helpers, el selector torna a la cua 2
DEAD_LETTER, el claim és null i el worker retorna `HEAD_REQUIRES_REVIEW`, amb
zero transport i el successor PENDING. El justificant continua íntegre.

**23 assertions PASS acrediten la contraprova; la composició funcional és
FAIL.** No es presenta com un defecte global UC031 ni com un E2E dels seus
productors. La prova inversa amb productor UC031 complet no s'ha executat.
[Fonts, blobs, logs i sonda reproduïble](../../05-proves-i-evidencies/UC-030/2026-10-28/descoberta/composicio/README.md).

Fitxers afectats: `sif/src/Aeat/SerialWorker.php`,
`sif/src/Repository/FiscalQueueRepository.php`, els selectors/lectors de
certificats i les projeccions dels fronts #922/#924. Criteri d'integració:
un únic selector/claim/FIFO ha de preservar ambdós contractes, mantenir gates,
HOLD i els terminals, i passar els dos recorreguts més una cua intercalada.
Seguint la instrucció de no crear implementacions competidores en fitxers
d'altres PR, aquesta composició queda documentada al front propietari i no
s'implementa una tercera variant en aquest lot.

### Estat actual de DEP-UC030-02/03

La política històrica ja té una correcció **en branca #1316**, blob
`b2018b9f5f453109405ab05e78a206de11633f45`; la composició #1392 té el blob
`919ba04c14fca3a7b9cdd34d21148964e9d0d942`. La correcció continua absent de main.
El diagnòstic #924/#922 també ha avançat, però reconeix el certificat UC031,
no el justificant UC030. No s'ha de descriure com a funcionalitat totalment
absent ni donar per resolta la seva composició amb la revisió UC030.

### Configuració del paquet posterior

El manifest compartit `sif/config/pay-domain-deployment.json` de main i la
variant #1392 no enumeren els sis fitxers runtime nous de la revisió UC030.
L'inventari concret consta a `publication-followup.json` de les evidències.
S'han d'incorporar al front propietari quan es compongui el paquet revisat;
no es genera ni es declara complet un paquet de desplegament en aquesta tasca.
Les fonts i dependències són a les carpetes canòniques de la candidata.

La configuració de rols, HMAC, gates, certificats i dades reals continua
pendent del pas d'entorn autoritzat. Cap comprovació local activa una regla
operativa ni atorga autorització de merge.
