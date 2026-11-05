# Estàndard transversal de noms i custòdia d'evidències SIF PrisMa

**Estat:** convenció documental acordada pel requeriment de 05/11/2026, presentada en PR; **cap captura ni execució nova acredita cap prova.** Referència de codi per a la proposta: `main@50c3232bc9549354f4876b1a3b463d798ab55b80`. En aplicar-la cal fixar la versió **realment desplegada**, independent del main.
**Decisió registrada:** [DEC-EVID-SIF-2026-11-05-01](../../../00-control/01-governanca/DEC-EVID-SIF-2026-11-05-01.md).
**Fonts:** [classificació documental](../../00-governanca-documental/README.md), [matriu històrica 142 UC](../../06-compliment-aeat/matriu-transversal-142-uc-impacte-fiscal-2026-10-10.md) i [PR #1571, guia d'acceptació PACK](https://github.com/orgmeriemprismacat-del/verifactu/pull/1571).

## Què conté aquest estàndard
| Fitxer | Usos |
|---|---|
| [llistat-noms-captures-png.md](llistat-noms-captures-png.md) | **Llista llegible per secretaria amb els 54 noms PNG i 14 noms específics PACK** |
| [cataleg-global-evidencies.csv](cataleg-global-evidencies.csv) | **106 evidències reutilitzables** amb codi estable i el **nom concret del fitxer** derivat de l'ID_PROVA: 54 PNG i 52 exportacions/logs/PDF/XML |
| [matriu-escenaris-operatius.csv](matriu-escenaris-operatius.csv) | **50 escenaris de prova**, cadascun amb captures recomanades, registres associats, UC i prioritat/condicionalitat; cap escenari és un PASS |
| [matriu-uc-cobertura-evidencies.csv](matriu-uc-cobertura-evidencies.csv) | **142 files del catàleg històric + UC-130** mapejades a paquets, **no** pantalles concretes verificades de les 143 variants |
| [UC015-noms-evidencies.csv](UC015-noms-evidencies.csv) | **39 noms específics** per als E01–E14, T01–T11, F01–F14 ja definits a la PR #1571; no es renumeren |
| [plantilla-manifest-execucio.csv](plantilla-manifest-execucio.csv) | Índex per registre amb hash de l'original, hash del fitxer anonimitzat, hora, autor i versions |
| [plantilla-acta-execucio.md](plantilla-acta-execucio.md) | Veredicte limitat a una execució i al seu cas; incidents i signatures |

**No cal obtenir les 106 evidències en cada prova:** seleccioneu els codis aplicables a l'escenari i afegiu els de la UC concreta. Les 142 UC són un *cens inicial històric*, no una afirmació d'execució ni una matriu exacta de totes les pantalles. Les UC noves, variants posteriors o casos aparcats es complementen en una nova entrada/PR sense canviar els codis existents.

## 1. Identificador immutable de prova
Una execució té un ID_PROVA, sense dades personals ni bancàries:

`SIF_<ENTORN>_<UC>_<CAS>_<AAAAMMDD>_<NN>`

- ENTORN: `DEV`, `TEST`, `PRE` o `PROD` **només si la prova està autoritzada**.
- UC: `UC014`, `UC015`, `UC016`, `UC074`, `UC130`, etc.; useu `GLOBAL` per a controls de release.
- CAS: codi curt en majúscules, xifres i guions baixos; ex. `PACK_INTEGRE`, `CURS_FRACCIO`, `RECTIFICATIVA_I`, `AEAT_REINTENT`.
- AAAAMMDD: data local en què comença la prova, sense punts; NN: ordre de prova del dia (01, 02...), mai es reutilitza després d'un KO. Diferents reintents de la **mateixa operació** mantenen ID_PROVA, però s'anoten com a pas/versionat de fitxer.
- Exemple: `SIF_DEV_UC015_PACK_INTEGRE_20261105_01`. Es correspon amb la referència antiga abreujada `PACK-20261105-01`; **no canvia el número IDPAG**, ni aquest ID s'ha d'introduir al sistema.

## 2. Nom exacte del fitxer

`{ID_PROVA}__{CODI}__{slug}__v01__anon.{ext}`

- CODI: ús d'un codi del CSV global (`WEB01`, `PAY09`, `FIS05`, etc.) **o** d'una UC amb codis locals heretats (`E01`, `T07`, `F10` per a UC-015). L'ID_PROVA evita col·lisions entre UCs.
- slug: utilitzeu exactament el camp `nom_curt` (global) o `slug` (UC015). Només caràcters ASCII, minúscules i guions. No incloeu noms, DNI, UUID, DS_ORDER, codi de factura ni tokens al nom.
- `v01` per la primera versió. Si una pantalla necessita dues imatges, `__v01_p01__anon.png` i `__v01_p02__anon.png`. Si es refà, `v02`; **no sobreescriure evidències ja registrades**.
- `__anon`: còpia redactada destinada al repositori. L'original privat del mateix acte pot acabar en `__orig`, però **mai** es puja a GitHub. No usar `__anon` en documents `.md` purament de plantilla, com E14; el CSV específic ja ho indica.
- Exemples d'imatges que es podran penjar a GitHub després de l'execució:
  - `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E01__fitxa-pack__v01__anon.png`
  - `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E07__confirmar-dades-facturacio-formulari__v01__anon.png`
  - `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E11__estat-rebut-sif__v01__anon.png`
  - `SIF_DEV_UC014_CURS_INTEGRE_20261105_01__FIS05__encadenament-predecessor__v01__anon.json`

## 3. Com ho farà secretaria (sense coneixements informàtics)
1. Rebre de la persona responsable **un únic ID_PROVA**, la URL concreta del producte, les dades fictícies d'inscripció i el llistat de captures a fer (filtre CSV per escenari).
2. Obrir la pàgina autoritzada, comprovar que és `DEV` o `TEST` i fer **Windows + Maj + S**. Capturar la pantalla i el seu resultat (preferentment una vista on es vegi el text significatiu i el títol; mai dades bancàries).
3. A `Explorador de fitxers`, desar-la com el **nom exacte** del CSV de la prova amb `__anon.png`, després d'ocultar dades personals. Si hi ha dues pantalles, usar `p01`/`p02`, sense canviar el codi.
4. Anotar l'hora, text visible, resultat de la comprovació, i si ha fallat o quedat pendent. **No concloure PASS per un retorn de Redsys**, només quan informàtica revisi el SIF.
5. Si hi ha error, captura de la incidència i **aturar** la seqüència: no provar una segona compra o cobrament a cegues. Els estats pendents o REVIEW requereixen consulta.
6. Lliurar les imatges sanejades i l'acta a la persona responsable; aquesta registrarà SHA-256 i els originals privats (si cal) al manifest.

## 4. Com ho farà informàtica
1. Assegurar l'abast del cas i els flags/versions efectivament **desplegats** WEB/PAY/SIF. Una PR o una suite offline no és un desplegament.
2. Seleccionar `CSV`, `JSON`, `TXT`, `XML` o `PDF` segons l'evidència real: **un pantallazo de phpMyAdmin no és substitut de l'exportació estructurada necessària per demostrar hash, encadenament, callback, transaccions o estat AEAT**. Sempre usar consultes de només lectura per a comprovació; faults/concurrència en fixture autoritzada.
3. Comparar la correlació de la mateixa operació (IDPAG, intenció, DS_ORDER, UUID_PAYMENT, assignacions, factura, registre fiscal, PDF/QR, cua/resposta AEAT quan pertoqui) sense confondre `RH1` WEB amb la huella fiscal.
4. Completar el manifest per **cada fitxer**, amb data-hora ISO, versió efectiva, expectativa, resultat, hashes originals i anonimitzats, responsable i incidència relacionada.
5. Tancar l'acta només quan cada evidència exigible tingui **PASS**, `N_A` justificat o un bloqueig explícit; no sobreescriure resultats antics després de desplegar una versió nova.

## 5. On desar les imatges
- **Al repositori (només evidència anonimitzada apta per compartir internament):**
  `documentacio/05-proves-i-evidencies/execucions/{ID_PROVA}/{ID_PROVA}__{CODI}__{slug}__v01__anon.png`
  i `manifest-execucio.csv`, `acta.md` dins la mateixa carpeta.
- **En custòdia privada, fora de Git:** originals amb dades personals, captures completes de banc, XML/CSV fiscals no sanejats, certificats, justificants de fons, PDF fiscals i logs bruts. El manifest al repo pot contenir **només una referència opaca** i hashes, no una URL pública ni credencials.
- Les versions anonimitzades d'un `XML` o `PDF` poden ser exemplars de revisió, **no prova d'identitat amb el fitxer fiscal original**; la comparació de hashes i custòdia prové de l'original privat.
- Sense dades reals o captures encara efectuades, **no crear fitxers simulats** per omplir carpetes. Git no desa carpetes buides. Penjar només després d'executar i sanejar les proves.

## 6. Estats i criteri d'acreditació
`NO_EXECUTAT` (valor inicial), `PENDENT` (espera condició), `BLOQUEJAT` (accés/infraestructura), `KO` (resultat incorrecte), `PASS` (prova executada i contrastada), `N_A` (no aplicable amb justificació). No es poden substituir valors de proves antigues després de canvis de versió, cal un ID_PROVA nou.

Tres nivells, explícitament separats:
1. **Funcional:** persona realitza el circuit i registra captures WEB/PAY/INTRANET.
2. **Integració SIF:** registres econòmics i fiscals coherents, idempotència, logs de worker i document.
3. **Compliment de versió:** controls transversals, modalitat aplicable VERI*FACTU/NO VERI*FACTU, huella/encadenament, AEAT, documents, declaració responsable **per versió** i validesa normativa. Una UC amb PASS no converteix tot el producte en `SIF acreditat`.

## 7. Compatibilitat i creixement
- **No renumerar** E01–E14, T01–T11, F01–F14 de UC-015; el catàleg [UC015](UC015-noms-evidencies.csv) assigna exactament un nom per a cada codi, amb exemples. Si un pas té 2 captures usar `p01/p02`.
- Per a CURS, GRUP, USOC, rectificatives i altres UC useu codis `WEB`, `PAY`, `SIF`, `FIS`, `AEAT`, `DOC`, `REC`, `SEG`, `CFG` de [catàleg](cataleg-global-evidencies.csv); no assignar codis E01 d'una altra UC sense definir-ne el significat local.
- La [matriu de 50 escenaris](matriu-escenaris-operatius.csv) indica els punts d'entrada recomanats; és condicional a l'abast real. El [mapatge de 142 UC + UC130](matriu-uc-cobertura-evidencies.csv) és deliberadament **provisional per paquets**, ja que el catàleg històric no defineix totes les pantalles vigents. Per a una nova UC, obrir una fila específica i revisar el codi/desplegament abans d'afirmar noms de pantalles exactes.
- Per a una execució concreta de UC-015, també s'ha de completar el seu [annex fiscal F01–F14](https://github.com/orgmeriemprismacat-del/verifactu/pull/1571/files), que és part de la PR #1571 pendent d'integració.

**Cap dels fitxers d'aquest estàndard indica que una prova s'hagi executat.** L'objectiu és que totes les evidències futures puguin buscar-se i contrastar-se pel mateix codi i ID_PROVA.
