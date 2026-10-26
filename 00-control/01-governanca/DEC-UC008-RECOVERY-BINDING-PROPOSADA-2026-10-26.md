# DEC-UC008-RECOVERY-BINDING-2026-10-26 — Ordre i journal amb contingut provat

**Estat: ACORDADA per a implementació i proves locals. Sense activació operativa.**
Aprovació expressa de la responsable, 26/10/2026: «si m'agrada aquesta comprovacio»,
després de l'explicació del cas de connexió tallada en resoldre i de la pregunta
sobre desenvolupar/provar el comportament només en local. Aquesta aprovació
cobreix la comprovació de resultat i el bloqueig conservador; no és una
aprovació de retenció productiva, DDL del hosting, merge o desplegament.
Autoritat: responsable del projecte. Encàrrec que origina
la preparació, no l'aprovació: «continua», 26/10/2026.

Amplia com a proposta la
[DEC PREPSUBMIT de #1176](https://github.com/orgmeriemprismacat-del/verifactu/blob/b800b8a87c509746fe318acf0a0afb2cfc44588c/00-control/01-governanca/DEC-UC008-DURABLE-PREPSUBMIT-PENDENT-2026-10-21.md),
que diu literalment «PENDENT DE DECISIÓ. NO APROVADA. NO ACTIVAR».
No la substitueix ni n'aprova el DDL. Governança: DEC-GOV-2026-10-11-01.

## Decisió funcional aprovada per al prototip local

Després d'una resposta perduda, conservar una identificació mínima de l'ordre
al servidor i bloquejar noves mutacions del gestor mentre hi hagi una ordre
incerta. Confirmar-la només si el journal acredita **el mateix actor, acció,
clau, correlació i contingut original**. Si no es pot demostrar, mostrar
revisió necessària, sense reintent automàtic ni clau nova.

La resposta expressa autoritza desenvolupar i provar el contracte en
local amb dades/BD sintètiques, mantenint-lo desactivat fora de les proves.
No autoritza activar flags operatives, DDL del hosting, merge, FTP o deploy.

## Contracte del prototip local implementat

1. **Identitat i contingut.** Una versió explícita `UC008_REQUEST_V1` defineix
   una representació canònica de la petició material validada: actor autenticat,
   acció, incidència (nullable abans d'OPEN), idempotència, correlació i camps
   de l'ordre. L'ordre dels camps JSON no altera el hash; canviar una nota,
   evidència, destinatari d'assignació o criteri sí que l'altera. Tipus i camps
   admesos es validen al servidor. No es fa equivaler aquest hash al PAYLOAD_HASH
   de lifecycle, que inclou context derivat i té una finalitat diferent.
2. **Dades mínimes.** La reserva duradora conté identificadors, versió, digest,
   estat i timestamps. No hi duplica notes, evidències, tokens CSRF, cookies o
   secrets. El journal conserva el contingut de l'acció segons el contracte actual.
3. **Una transacció.** Claim de dispatch, mutació de capçalera, append immutable
   amb binding de petició i finalització de reserva comparteixen PDO/transacció
   InnoDB. El claim separat del prototip #1176 no és suficient. Cap resposta
   favorable abans del commit; rollback conjunt si hi ha qualsevol fallada.
4. **Compatibilitat.** Afegir binding/versionat de forma additiva. Files antigues
   sense prova nova queden llegibles però no acrediten el contingut d'una reserva
   nova. Sense rehash, reescriptura de journal o backfill inferit.
5. **Recuperació.** Consulta autenticada i read-only, associada a l'actor. Coincidència
   exacta i commit provat: rebut de l'acció i consulta de l'estat actual. Una acció
   històrica registrada no implica que la incidència continuï resolta avui.
   Absència, hash divergent, error de lectura o prova legacy: REVIEW_REQUIRED,
   retry_authorized=false. Cap hash tècnic o clau interna a la UI.
6. **OPEN també cobert.** La reserva d'una alta no pressuposa incident_id existent;
   la transacció vincula el UUID/ID creat i el journal OPEN abans de completar-la.
   No activar les altres accions deixant l'obertura fora de la mateixa garantia.
7. **Revisió manual acotada.** En el prototip només es podrà cancel·lar una reserva
   que el servidor acrediti com mai reclamada, amb compare-and-set, permís gestor
   i motiu auditat. Una reserva reclamada o amb resultat no provat no tindrà
   alliberament forçat, caducitat automàtica ni reintent amb clau nova.
8. **Retenció.** Sense purga automàtica en el prototip local. La retenció/purga i
   el procediment operatiu de revisió s'han d'aprovar abans d'una activació real;
   aquesta proposta no fixa un termini productiu ni una autorització fiscal.

S'ha escrit una migració additiva nova i s'ha aplicat exclusivament a MySQL sintètic local. En particular, el
INCIDENT_ID NOT NULL i el claim separat de la proposta antiga no es copien
com si ja cobrissin OPEN o la transacció conjunta.

## Alternatives

- **Recomanada:** aprovar aquest contracte per implementar-lo i provar-lo localment,
  amb activació operativa ajornada.
- **Mantenir revisió manual:** no afegir recuperació automàtica ni reserva nova;
  una resposta incerta continua essent un bloqueig d'acceptació operativa.
- **Ajornar el front:** conservar el codi acotat de #1336 per revisió i centrar la
  continuació en l'accés a DEV/PRE, sense declarar UC008 acabada.

## Acceptació abans de proposar activació

Provar amb dues connexions i processos independents: un únic dispatch; mateix
hash reutilitzat; contingut divergent 409; caiguda abans/després de claim,
journal i commit; cancel·lació contra dispatch; OPEN sense ID previ; reobertura
posterior; actor diferent/rol revocat; col·lacions; absència de prova legacy.
La clau és provar el resultat transaccional, no cercar només fragments de codi.

DOCUMENTAT=contracte funcional acordat per a desenvolupament local.
IMPLEMENTAT/PROVAT: prototip local amb 22 proves MySQL i 10 HTTP de recuperació PASS; vegeu el dossier 29.
DESPLEGAT=no. Les continuacions genèriques anteriors no són la font d'aprovació;
la font és la resposta expressa citada a la capçalera.

## Precisió d'implementació conservadora

Es pot conservar una marca d'intent mínima abans de la transacció de negoci;
no és un claim ni un rebut. Només serveix per impedir cancel·lacions o intents
nous quan un procés ha pogut començar. El claim real, mutació, binding append-only
i finalització continuen essent una transacció. Si aquesta transacció falla,
la marca impedeix afirmar que mai s'ha intentat i manté revisió obligatòria.
No s'afegeix una via d'alliberament forçat.

[Prova MySQL, fonts i límits](../../documentacio/04-casos-us/UC-008/28-revisio-recuperacio-i-decisio-2026-10-26.md).


[Implementació, proves i límits del contracte local](../../documentacio/04-casos-us/UC-008/29-comprovacio-atomica-aprovada-2026-10-26.md).
SUPERADA per aquest increment la manca de binding/transacció del prototip
antiquat de #1176 en l'abast local; la seva activació i DDL operativa no queden
aprovades. La branca font antiga es conserva sense modificar.


### Ampliació d'abast: integració de codi inactiu

La instrucció posterior «revisa i fusiona la pr doncs» autoritza la fusió de
#1336 després de revisió. SUPERADA la limitació anterior de no merge només
per aquesta PR; es mantenen tots els límits operatius i de desplegament.
Traça: DEC-UC008-INTEGRACIO-INACTIVA-2026-10-26 al registre canònic.
