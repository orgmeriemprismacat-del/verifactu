# UC-075 — Candidata conjunta sobre main, 26/10/2026

**SUPERADA PARCIALMENT PER la [continuació sobre main `46da43261`](2026-10-26-finalitzacio-implementacio.md)**
la fotografia de composició i els pendents de codi d'aquest document. Main ja
inclou #1297 i el circuit comú UC-074; la nova composició preserva les seves
millores i revalida la frontera UC-075. Els SHA i PASS següents pertanyen als
seus talls històrics, sense atribuir-los al nou arbre.

**SUPERADA PER `DEC-UC054-RETRY-CONFIRMACIO-2026-10-26-01`** la condició
històrica de ratificació de `PROP-UC054-QUEUE-HEAD-2026-10-18-01` de sota.
S'aplica la [regla integrada de tres intents totals i incidència/revisió](../UC-054/2026-10-26-regla-vigent-reintents.md),
sense reintent automàtic amb resultat remot incert. No es torna a demanar
aquesta decisió ni s'alteren capçal/llindars. La restricció de merge d'aquest
lot, flags OFF i verificacions d'entorn ajornades continuen vigents.

## Històric de les primeres composicions

**Actualització vigent:** la [mateixa candidata #1332 es reconcilia amb main
`33f16191f`](../UC-076/07-reconciliacio-main-33f-2026-10-26.md), on #1297 ja és
integrada. La confirmació UC-054 de main supera el bloqueig d'implementació que
s'atribuïa a la proposta d'alertes; se'n preserva l'històric de sota. No hi ha
merge d'aquest front ni activació de cap circuit.

**Fotografia històrica `fff23b69d13cfc0bbbf27d2b228605492c64052f`. SUPERADA
PARCIALMENT PER** l'[actualització UC-076 de la mateixa candidata #1332](../UC-076/06-integracio-candidata-2026-10-26.md):
incorpora #1316 `2ee8926` i #1297 `1701621`, afegeix les cinc fonts UC-076
al manifest i revalida el checkout conjunt. La menció de «UC-076 sense font 503»
de sota només descriu aquest tall anterior. Es preserven les prohibicions i la
ratificació UC-054 pendent; no s'ha fet merge ni activació.

**Preparada per revisió. No fusionada ni activada.** La responsable ha indicat
«fes» després del lliurament d'implementació. Aquesta passada concreta la
integració de fonts; l'autorització explícita del merge a main es demana sobre
els SHA finals, segons la restricció inicial de la mateixa tasca.

| Font fixada | SHA |
| --- | --- |
| main | `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` |
| #1316 · UC-074/075 | `74c68f2ac2fe41f70fd0d4446c9455f7d9e5469f` |
| #1297 · dependències AEAT | `4271969d83e6fa1f475a0d3ba25d32f34f935bda` |

La branca `integration/uc075-main-candidate-20261026` parteix directament del
main anterior. És una consolidació de les implementacions propietàries, sense
crear un segon motor o desenvolupar sobre les seves branques. No s'han
fusionat les PR font ni canviat els seus heads. Les fonts i els seus histories
es conserven; les dues PR no s'han de fusionar a més de la candidata conjunta
sense reconciliar-les, perquè la candidata ja conté el seu recorregut.

## Preservació i resolucions

S'han contrastat 234 paths font. Onze són fonts UC-130 idèntiques als tres SHA
i ja queden a main: no es tornen a promocionar ni desenvolupar.

- **Manifest PAY:** unió de totes les entrades, sense duplicats: **1.091 SIF /
  128 WEB / 678 WEB-runtime**. Són les 1.071 SIF de main més 15 UC-075 i 5 AEAT,
  inclosa `AeatQueueIdInput` de l'últim #1297. No es perd cap dependència de main.
- **Lifecycle:** el blob #1316 conserva el `SET time_zone='+02:00'` de #1297 i
  hi afegeix només la capacitat de test UC-075; no es tria una versió que elimini
  la correcció de l'altre front.
- **Registre de decisions:** es conserva tot el contingut de main i s'hi
  insereix només el bloc UC-075 de #1316. Copiar-ne el blob antic complet hauria
  eliminat 109 línies de decisions UC-130/115; aquesta regressió s'ha evitat.
- **Dades fiscals WEB:** es conserva `web/inc/FiscalRecipientIdentification.php`
  de main. Només se n'actualitza el pin documental antic de #1297; no es
  reverteix una millora canònica per fer coincidir un hash vell.
- **Procedència UC-009:** es repinen tres auxiliars adaptats (manifest PAY,
  helper WEB preservat i lifecycle). Els 73 pins font i 107 auxiliars continuen
  verificables; la fotografia anterior del release es conserva al mateix JSON.
  Els guards del checker no s'han relaxat ni reimplementat.
- **Original/codi-drive:** zero canvis. No s'incorporen secrets, dumps, dades
  reals o artefactes binaris a Git.

**SUPERADA PARCIALMENT PER aquesta candidata**, només quant a composició del
codi i dels manifests, la separació de fonts descrita als dossiers d'implementació
#1316 i #1297. No se'n superen les decisions fiscals, els límits d'entorn ni
els resultats històrics dels seus SHA.

## Recorregut i límits conservats

El [recorregut UC-075 implementat](2026-10-26-implementacio-recorregut.md) és
present juntament amb el seu consumidor AEAT: comanda preparada i aprovada,
executor auditat, registre/cadena/cua immutables, replay, recuperació d'anul·lació
rebutjada, worker serial, ledger/transport/evidència i reconciliació del resultat.
La selecció de factura, el handoff i la represa de sessió segueixen el mateix
contracte; no s'ha creat una via fiscal alternativa.

Es preserven el default-deny dels mutadors antics, l'anul·lació legacy 410,
UC-076 sense font autoritativa en 503, les dues entrades AEAT 503 incondicional
i la plantilla AEAT PROD enabled=0. UC-075 també continua OFF amb allowlists
buides. La proposta operativa UC-054 pendent no s'aprova amb aquesta integració.

## Verificacions executades

[Evidència conjunta](../../05-proves-i-evidencies/UC-075/2026-10-26-integracio-main.json)
i [matriu de fonts](2026-10-26-integracio-main-fonts.json), amb ordres, exits i
hashes. PHP 8.4.24 i Node 24.19.0, autoload real i sense shims de producció:

- **18 suites UC-075/UC-074/Intranet PASS**, inclosos productor → executor →
  replay, integritat, rollback modelitzat, permisos, represa i loopback sintètic.
- **11 runners AEAT allowlisted PASS**, inclosos queue-ID, guards de resposta,
  últim intent, origen, recuperació/retry-clock, constructor, bootstrap i política.
- Sintaxi de tots els PHP afectats i JS; verificació separada de pins i
  dependències físiques. Els comptadors exactes són a l'evidència; no se sumen
  assertions i mètodes com si fossin cobertura independent.
- Builder existent, només generació local: **2.705 fitxers**, sense dependències
  declarades absents, `readyToActivate=false`. Cap FTP o publicació del paquet.

**NO EXECUTAT / AJORNAT:** gate global UC-009 #1309, MySQL8, DDL/migracions,
locks/concurrència/COMMIT real, HTTP cap a SIF o AEAT reals, hosting/sessió/menú,
CSRF/RBAC reals, certificat/AEAT TEST, SMTP/PDF/QR d'entorn, PRE/PROD i E2E global.
La inspecció de pins és revisió estàtica; els PDO/DOM/transport doblats no
certifiquen infraestructura real.

## Condicions de la fusió i passos posteriors

**PENDENT DE RATIFICACIÓ:** `PROP-UC054-QUEUE-HEAD-2026-10-18-01`. El diagnòstic
implementat manté el llindar agregat de DEAD_LETTER i bloqueja sempre si aquest
estat és al capçal. No s'ha triat per la responsable si un DEAD_LETTER posterior
al capçal, per sota del llindar, ha d'invalidar també globalment el preflight.
El [dictamen UC-054](../UC-054/2026-10-26-dictamen-certificacio-global.md) de
#1297 conserva aquest bloqueig de decisió. S'ha de ratificar la regla exacta
abans de la fusió conjunta; ni «fes» ni una suite verda l'aproven implícitament.

El merge que es proposa és **només de codi i documentació**, amb gates OFF i
sense BD, flags, desplegament o enviaments. Abans de fer-lo, reconsultar main i els
heads font; qualsevol canvi nou s'ha de conciliar abans de reutilitzar aquest
resultat. Si s'autoritza, la candidata conjunta és la peça d'integració; no
fer també merge independent dels mateixos deltes #1316/#1297.

Continuen pendents aprovació/configuració real de causes i rols, versió de
política operativa i les proves d'entorn ajornades. El desenvolupament en
candidata, la integració efectiva a main, la verificació i el desplegament són
estats independents. No s'ha declarat UC-075 tancada per haver acabat el dossier.

L'actualització de #1297 des de `2fef362715a922a6a60c9c4dfd4c13c76376611e`
fins al SHA fixat a dalt només canvia documentació i el nom/contador de fonts
del checker. Els 29 runners s'han executat sobre el mateix runtime byte-idèntic;
el checker actualitzat s'ha parsejat i els **180/180 pins** s'han revalidat
estàticament. El gate global #1309 segueix sense executar-se.
