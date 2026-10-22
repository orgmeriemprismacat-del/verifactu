# DEC-PASSAR-PAGAMENTS-2026-10-23-01 — Origen, referència i receptor fiscal a «Passar pagaments»

**Estat de la decisió:** **ACORDADA EXPRESSAMENT** per la responsable, 23/10/2026, en la revisió de la pantalla «Passar pagaments». **Àmbit:** intranet d'alumnes/pagaments, circuit de comprovació humana bancària, UC-002/UC-023, consulta d'entitats (UC-041), confirmació fiscal UC-069/UC-087/UC-112 i diagnòstic TPV UC-025. **Traçabilitat d'implementació pendent:** [issue #1233](https://github.com/orgmeriemprismacat-del/verifactu/issues/1233). **Documentat en branca**, no es considera integrat a `main` fins a la fusió expressa de la PR documental.

**Nota de procedència:** decisió directament comunicada per la responsable: afegir comprovació humana explícita; triar TPV/BBVA/Caixa; camp compartit «Número de comanda / Referència» amb botó d'ajuda segons origen que indiqui on trobar la dada; poder indicar un receptor fiscal diferent del client original i seleccionar entitats guardades per emplenar-ne les dades automàticament. La proposta de passos concrets i guardes de seguretat que s'indica més avall és **DISSENY A VALIDAR QUAN S'IMPLEMENTI**, no una nova obligació comercial/fiscal atribuïda a la responsable.

## 1. Context funcional actual, sense inventar una integració bancària

Les transferències i registres manuals es **comproven directament als bancs**. L'«Analitzador TPV» s'utilitza per detectar cobraments que manquen o que no s'han processat, i «Passar pagaments» és l'eina actual de la intranet per registrar transferències i gestionar aquests pendents.

El formulari **llegat original** passa `pagament`, `dataPag`, `banc`, `obs`, `numFact`, `id` i `tipus` per una crida GET. No s'hi ha identificat un input independent de *referència de transferència*; `numFact` és la factura, **no** un identificador acreditat del moviment bancari. Al SIF, `payment_transaction.REFERENCIA_BANCARIA` i `DS_ORDER` ja són camps diferents. El formulari SIF **staged** de `intranet/js/alumnes-pagaments.js` recull `bank` i `reference`, però `intranet/alumnes-pagaments.php` i `intranet/ajax/alumnes/efectuarPagament.php` tenen un 503 inicial a `main`.

La consulta de les **entitats guardades** ja té un origen de dades conegut: `intranet.entitats` (`ID`, `RAO`, `CIF`, `ADRECA`, `CP`, `POBLACIO`) i `entitats_resp` (responsables/vigència). `intranet/ajax/alumnes/sifFacturaAbansPagarEntitats.php` ofereix un lector candidat autenticat per ID però **actualment conserva 503 inicial**. El repositori `sif/src/Repository/InvoiceBeforePaymentBillingPartyRepository.php` ja en llegeix el perfil; **no** omple automàticament la província i usa `ES` com a país predeterminat, que s'ha de confirmar.

## 2. Decisions aprovades per a la pantalla

### A. Origen del cobrament abans de la referència

1. La persona que registra un cobrament selecciona primer **TPV**, **BBVA** o **Caixa**. Cal reutilitzar els bancs/opcions existents i preservar la correspondència amb les identitats del SIF; no afegir una llista de bancs nova ni un flux d'open banking com a requisit.
2. Un sol control visual s'anomena **«Número de comanda / Referència»**. La **descripció, placeholder, ajuda i validació** canvien segons l'origen:
   - **TPV:** `Número de comanda (DS_ORDER)`. Ha de ser l'**identificador real de la comanda TPV**, no el número de factura ni un valor inventat. El valor es compara amb el callback, la intenció, el job i els cobraments SIF abans de considerar qualsevol registre nou.
   - **BBVA / Caixa:** `Referència de la transferència` (o identificador del moviment bancari quan el banc el subministra). No convertir automàticament un concepte lliure de transferència o `IDPAG` en un identificador únic. Si el banc no mostra una referència fiable, el cas requereix revisió/control d'identitat del moviment, no fabricar una `DS_ORDER`.
3. El botó d'ajuda **«?»** (accessible amb teclat/lector de pantalla) explica **què s'ha d'introduir i on es pot trobar**:
   - **TPV:** número de comanda a la informació del cobrament del terminal/tauler TPV o al detall de l'operació; diferenciar de número de factura.
   - **BBVA:** entrar al compte bancari, consultar el moviment d'ingrés i obrir-ne el *detall/justificant* per localitzar la referència o identificador de l'operació.
   - **Caixa:** mateix recorregut conceptual pel moviment i el detall o justificant de la transferència.
   - **Disseny de l'ajuda a revisar amb la interfície real de cadascun dels dos bancs**: no afirmar noms exactes de botons, pantalles ni captures que no s'han comprovat. L'ajuda no pot mostrar un moviment ni revelar credencials/IBAN de clients.
4. El formulari visual pot compartir input, però **el payload/ledger no**: TPV conserva `ds_order`; transferència conserva `reference` i banc; ambdós també porten import exacte, data i context `ID_INSC/IDPAG`. La selecció TPV **no** és una autorització per crear un CHARGE manual sobre un cobrament Redsys ja registrat.

### B. Confirmació explícita de comprovació humana

5. Per a cobrament de **BBVA o Caixa**, incloure **casella desmarcada per defecte**, amb un missatge inequívoc semblant a:
   > «Confirmo que he consultat el banc seleccionat i he comprovat que aquest ingrés consta rebut, per l'import i la data indicats.»
6. La confirmació és **obligatòria** abans de registrar una transferència manual. El servidor obté **usuari, rol, instants, referència, banc, import, inscripció i abast** des de la sessió i dades verificades, i registra una **evidència auditable d'una verificació humana**, mai un certificat bancari. El valor de checkbox, per si mateix, **no** és font bancària independent. No acceptar `actor_id`, `verified_at` ni privilegis que el navegador atribueixi lliurement.
7. El circuit TPV usa la font de conciliació/callback corresponent i **no** substitueix una notificació signada amb la casella manual. Una fila analitzada del fitxer TPV no dona permís per repetir l'efecte econòmic; casos amb conflicte/duplicats → REVIEW.

### C. Receptor fiscal diferent del client original

8. A la **mateixa pantalla de Passar pagaments**, abans de qualsevol emissió de F1, permetre triar:
   - **«Mantenir les dades de facturació del client original»**.
   - **«Utilitzar altres dades de facturació»**. Aquesta opció mostra subopcions **«Seleccionar entitat guardada»** i **«Introduir dades de facturació»** (nous valors per a aquesta operació).
9. Si se selecciona una **entitat guardada**, cercar-la/seleccionar-la **per ID intern autoritzat**, emplenar automàticament **raó social, NIF/CIF, domicili, CP, població i dades que realment existeixin**, i mostrar-les totes per **revisar, completar i confirmar**; **no** copiar cegament el CIF històric ni deduir identitat fiscal del simple nom. Completar província, país i qualsevol camp legalment requerit que no consti a la fitxa. Països nous: Espanya per defecte però modificable segons la decisió UC-087, amb restriccions fiscals vigents.
10. La selecció d'entitat guardada **NO equival a confirmar-la fiscalment**. Cal previsualització i aprovació expressa del receptor **per aquell pagament i factura** per operador autoritzat, amb snapshot immutable (versió/hash, actor/rol, instant i abast). Revalidar l'ID i la versió des del servidor, sense fiar-se de l'objecte que retorna el navegador. **No modificar automàticament la fitxa de l'entitat ni la del client original.**
11. Si l'usuari introdueix **dades noves**, aquestes serveixen com a proposta fiscal per al cobrament concret. **No decidir en aquesta UC l'alta automàtica d'una nova entitat en el catàleg**: això pertany a UC-041 i requereix el seu flux d'alta, permisos, verificació i deduplicació.
12. Preservar la regla transversal **DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01**: cada CHARGE correspon a **un únic receptor fiscal**. Si un `IDPAG` agrupa compres de receptors diferents, els cobraments es divideixen segons el receptor; cap canvi del formulari permet barrejar destinataris en un mateix CHARGE.
13. Si **ja existeix factura emesa**, no canviar `factura.BILLING_*`, PDF o alta AEAT substituint el receptor a «Passar pagaments»: aplicar cobrament a la factura **existent i coherent** o derivar a la rectificació/correcció fiscal (UC-005/UC-074/UC-093), segons el cas. Les dades alternatives són per **nova emissió aprovada**, no correcció retroactiva.

## 3. Exemples d'acceptació per al futur cas d'ús

| Cas | Acció | Resultat esperat |
|---|---|---|
| BBVA, transferència confirmada, F1 absent | Selecció BBVA + referència fiable + confirmació bancària + receptor fiscal confirmat | Evidència humana immutable; nova F1 i CHARGE/assignacions en transacció única només si no hi ha cobertura prèvia |
| Caixa, factura ja emesa | Caixa + referència + confirmació | Assignar CHARGE a factura existent; **no** emetre F1 nova |
| TPV, `DS_ORDER` ja registrat al SIF | Selecció TPV + número de comanda | Reutilitzar/conciliar pagament existent; **mai** CHARGE duplicat |
| TPV analitzada però callback ambigu | Selecció TPV + comanda | `REVIEW_REQUIRED`; no convertir diagnòstic en cobrament nou |
| Entitat existent amb CIF però manca província | Seleccionar entitat guardada | Autocompletar dades disponibles; demanar la província i confirmar el snapshot |
| Client original A, entitat B com a receptor | Seleccionar B | Només després de verificar drets i confirmar receptor de **la nova F1** |
| `IDPAG` amb receptors B i C | Dos pagaments separats | Una identitat fiscal per CHARGE; no combinar receptores |
| Receptor nou sobre F1 ja emesa a A | Canviar dades a formulari | Bloqueig/derivació a rectificació; **no** actualitzar factura A |
| Banc sense referència unívoca visible | Ajuda contextual | Revisió amb prova d'identitat del moviment; no introduir comanda fictícia |

## 4. Traçabilitat, alternatives i pendents

**Alternatives descartades per l'acord:** afegir una pantalla diferenciada com a requisit, exigir d'entrada una nova API bancària automàtica, obligar a reescriure manualment tots els camps d'una entitat ja registrada, fer que TPV i transferència usin indistintament `DS_ORDER`, actualitzar el receptor d'una factura immutable.

**Complements de disseny encara a validar (no aprovació funcional/fiscal addicional):** detall de la referència específica que mostra BBVA/Caixa i el cas sense referència unívoca; nom/identificador intern de cada compte si n'hi ha diversos; custòdia d'extracte/justificant amb hash i permisos; UI exacte, accessibilitat i captures de l'ajuda; control del banc que afirma haver revisat l'actor; representació/legitimitat fiscal de tercer pagador, IDOtro i països estrangers (**PENDENT VALIDACIÓ FISCAL**).

**Fonts inspeccionades a `main@cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`:**
- `original/intranet/js/alumnes-pagaments.js` blob `c878f6b65eb17ca00f98f2f298330cba91d908bb`.
- `intranet/js/alumnes-pagaments.js` blob `bb2e2f49dc56b0509e295abbed99abd3ab19f414`.
- `intranet/ajax/alumnes/efectuarPagament.php` blob `d79af654a4caccc6764b646f9cd3649641b5d4b8` (503 inicial).
- `intranet/ajax/alumnes/sifFacturaAbansPagarEntitats.php` blob `1d84ea01d017b5a8e6dad45bf8e2bb67b3349f56` (503 inicial).
- `sif/src/Repository/InvoiceBeforePaymentBillingPartyRepository.php` blob `7e04c44781b915cee32fb33edf99d5e2dba02ce7`.
- `00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md`; `DEC-UC069-CONFIRM-2026-10-16-01.md`; `DEC-UC087-DADES-FACTURACIO-2026-10-16.md`; `DECISIONS-FRACCIONAMENT-2026-10-11.md`; `AGENTS.md`.

**Relacions:** [#1233 — adaptació de Passar pagaments](https://github.com/orgmeriemprismacat-del/verifactu/issues/1233); [#916 — diagnòstic TPV](https://github.com/orgmeriemprismacat-del/verifactu/pull/916); [#929](https://github.com/orgmeriemprismacat-del/verifactu/pull/929) i [#1228](https://github.com/orgmeriemprismacat-del/verifactu/pull/1228) — primera F1 manual, font signada alternativa; [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) — consumidor SIF en branca; [#1139](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139) — l'UC-052 no és propietària de la integració Passar pagaments.

**Límit de lliurament d'aquesta decisió:** només DOCUMENTACIÓ EN BRANCA, **NO IMPLEMENTAT** el nou selector contextual/confirmació/entitats a la pantalla, proves NO EXECUTADES, cap merge/DDL/flags/dades reals/FTP/desplegament. Mantindre 503/410 fins a l'autorització expressa.
