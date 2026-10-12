# UC-001 · Represa: context recuperat i dependències transitives

**12/10/2026. RECUPERACIÓ DE CONTEXT; canvi de codi bloquejat per concurrència no descartada. UC-001 NO TANCADA.** S'aplica la instrucció expressa: «Si no pots descartar concurrència, continua només la recuperació de context i registra el bloqueig».

El servei `list_threads` s'ha intentat dues vegades i no ha retornat dins les esperes de cada intent; les cel·les d'orquestració s'han aturat. No s'ha interpretat aquesta absència de resposta com absència d'altres auditors. S'ha demanat a la responsable si hi ha una altra execució UC-001; fins a tenir evidència suficient, cap nova reserva activa ni canvi a UC, serveis, handlers o regles. Es conserva el lot anterior.

## Estat Git real recuperat

- Branca actual i remota `local/uc001-pantalla-autenticacio`: `332de31c752bc2f469f6beeac1041774a977c7b8`, commit «auditoria uc-001», 12/10/2026 a les 20:53:22 Europe/Madrid. Els canvis de la passada anterior **ja estan comesos i sincronitzats amb aquesta branca remota**, per una acció posterior a aquella passada. Aquesta represa no ha fet commit/push ni ha modificat GitHub.
- Base comuna amb main: `b70bad733553e75cd5426c71c8853b09d164412d`. Tall inicial `origin/main`: `c71bf635cb541924741f9a912099692a89e1c92c`, divergència 1/198 incloent història de branques integrades. Durant la recuperació la ref accessible torna a avançar a `b74071358ce9fb8c2bc08f7474b71a70208a79eb`, divergència final 1/208. Aquestes quantitats no són deltes nous d'UC-001.
- La comparació correcta és **a tres vies**: la diferència HEAD→main que mostra absents els fitxers nous d'UC-001 no prova que main els hagi eliminat; simplement el commit `332de31c7` encara no hi és integrat. No recuperar-los copiant-los de nou ni fusionar tot un candidat antic.
- `main` integra #747 (PAY/deute després de baixa) i #774 (control de flux AEAT). El client compartit `intranet/SifInternalApiClient.php` guanya 143 línies amb quatre operacions administratives. La branca UC-001 aporta el delta de dues línies que impedeix redireccions al fallback HTTP. La reconciliació futura ha de conservar **ambdós** deltes; no sobreescriure el client amb una versió completa antiga. Cap merge local realitzat en aquesta represa.
- El tall final integra també #776 (outbox atòmic PACK). Canvia `InvoiceService.php`, notificació/worker i proves: cal preservar el callback transaccional i el nou outbox en la futura reconciliació. Les 121 proves del lot anterior **no qualifiquen automàticament aquest main nou**; no s'han executat sobre `b74071358`.
- Cerca GitHub per `head:local/uc001-pantalla-autenticacio`: el connector no ha retornat PR; no s'ha creat cap PR. #770 continua essent el lot anterior ja integrat. #645 i #501 continuen obertes/draft amb els mateixos heads; #575 ja fusionada, no duplicar-ne el guard mysqli.

L'[inventari datat](29-inventari-context-transitiu-2026-10-12.json) registra SHA, refs i límits. La integritat dels 37 fitxers i 11 evidències del [manifest anterior](27-manifest-canal-local-2026-10-12.json) continua coincidint amb els bytes actuals del commit `332de31c7`. **No s'han reexecutat les 121/48 proves verdes:** no hi ha un nou diferencial de codi provat en aquesta passada.

## Troballa: 10/38 fitxers absents no descriu tot el canal

El diagnòstic estàtic existent s'ha tornat a executar en mode readonly: `NO_GO_INCOMPLETE_PAGE`, 10/38 absents i tres pins de seguretat no aportats. A més, les fonts de referència dels fitxers absents requereixen altres peces que el gate no compta. No es modifica el gate fins a descartar concurrència.

| Fitxer pendent | Dependències realment localitzades | Mancança o risc concret |
|---|---|---|
| `js/general.js` | Set endpoints AJAX de sidebar/usuari/menú/estat/rols | URLs i redireccions fixes a `intranet.prisma.cat`; capacitats d'edició calculades al JS no substitueixen permisos servidor |
| `ajax/mostrarMain.php` | `Intranet`, `Date`, `apartats`, bootstrap/models/error helper | Unserialize sense allowlist; ruta aportada pel client, breadcrumb HTML i recorregut de pares sense límit explícit; dispatch general de pàgines |
| `Intranet.php` | Include `IntranetProva.php`; constructor amb mapes SELECT i UPDATE/INSERT; objecte Usuari | No promoure els aproximadament 39.000 línies ni deserialitzar un objecte complet per obtenir només lectura |
| `inc/missatgesError.php` | Imatge i contacte a `www.prisma.cat` | Error HTML directe, codi sense escapat explícit i recursos fora del mateix entorn |
| `consultaUsuarisFacturaRelacionada.php` | `buscarUsuaris_Factures` i deu claus SQL del constructor | Criteris i sortides tipats/limitats a adaptar; moltes consultes amb `num_rows()` incompatible amb mysqli real |
| `mostrarTaulaUsuaris2.php` | `mostrarTaulaUsuaris2_Alumnes`, lookup personal/empresa | N+1 per DNI/CIF, volum i ordenació/escaping; `num_rows()`; preservar llistes d'empresa sense matrícula personal |
| `mostrarTotesFacturesUsuari_Factures.php` | `Date`, relacions d'inscripció/factures i tres plantilles de modal | Torna a injectar el modal d'anul·lació legacy que el JS staged ha retirat; no copiar HTML antic íntegre |
| `mostraModalConsultaInformacio_Factures.php` | `Date`, `ConnexioMoodle`, `ConnexioMoodleAntic`, guard SIF i mètode concret | Includes anteriors a l'autorització; comprovacions mysqli i errors interns; connectors Moodle absents |
| `mostraModalPrevFactura_Factures.php` | `Date`, guard SIF, model de preview i generador HTML | `num_rows()` i contracte d'identificador; preview/consulta no poden reactivar writes de generació |
| `descarregaFactura.php` | Dompdf extern, context/guard i `generaFactura` | Autoload relatiu abans de validar mètode/sessió; PDF temporal i límits; el generador pot fer UPDATE si `marcaGenerada=true` |

Els set endpoints de `general.js` són `mostrarSideBar.php`, `mostrarSideBarUser.php`, `mostrarSideBarMenu.php`, `actualitzarDesplegableMenu.php`, `consultaMenuLateralDesplegat.php`, `consultaRolsEdicio.php` i `consultaRolsUsuari.php`; **tots absents al canal actual**. Hi ha també `Date.php`, els dos connectors Moodle, `IntranetProva.php` i l'autoload Dompdf; són requisits de les fonts candidates, no una instrucció de copiar-los ni una conclusió que tots siguin necessaris en un adaptador restringit nou.

El mapa declarat a continuació és extracció de tokens i lectura estàtica, **no una auditoria semàntica exhaustiva ni una prova de flux**. Les consultes indirectes del constructor poden escriure encara que el cos del mètode no contingui literalment UPDATE.

## Perímetre selectiu delimitat

S'han localitzat 15 mètodes de la referència amb línies i hash de cos al JSON d'evidència. Deu entrades arrel resolen cinc helpers addicionals:

| Mètode arrel | Línia de referència | Destí/prova que falta |
|---|---:|---|
| `__mostrarPage_Alumnes_ConsultaFactura` | 14574 | Formulari/IDs i helper d'input amb escapat; render en navegador |
| `buscarUsuaris_Factures` | 14616 | SELECT preparat i límits/paginació; DNI, correu, número i relació; cas empresa |
| `mostrarTaulaUsuaris2_Alumnes` | 5871 | Classificar candidats sense pèrdua; ordenar i limitar sense N+1 il·limitat |
| `mostrarTotesFacturesUsuari_Factures` | 14901 | Llista sense anul·lació llegada; paritat i avisos SIF/legacy |
| `modalConsultaInformacio_Factures` | 15217 | Projecció autoritzada, escaping i dades acadèmiques sense connexions sobreres |
| `modalPrevisualitzaFactura_Factures` | 15730 | Preview sense writes i amb error/absència explícits |
| `generaFactura` | 10122 | Separar render de `updGeneratFactura`; custòdia, mida/hash i permisos |
| `consultaRolsEdiicio` | 1333 | Rol actual per ruta exacta; cap autorització basada només en resposta JS |
| `consultaRolsUsuari` | 1356 | Rols revalidats, projecció mínima i sense exposar credencial |
| `actualitzarDesplegable_MenuLateral` | 1284 | Writer MENU_EXT separat del connector SELECT; retirar echoes de SQL/usuari i exigir POST/origen/CSRF si es conserva |

Hi ha sis arrels amb `->num_rows()`; és una mancança concreta del codi candidat, encara no corregida. `generaFactura` referencia `updGeneratFactura`; l'endpoint candidat passa false, però el valor per defecte del generador és true. `actualitzarDesplegable_MenuLateral` referencia `updMenuExt` i imprimeix SQL/usuari. Per tant, cap dels dos es pot qualificar globalment de servei readonly.

**Següent lot proposat, encara no implementat:** separar formulari i render de consulta dels writers de `Intranet`; incorporar només les consultes revisades i handlers que els consumeixen amb el context modern ja provat. Adaptar l'estructura de pantalla i menú amb URLs del mateix origen. Aquesta és una proposta tècnica pendent de reconciliació amb els contractes existents; no una nova decisió funcional/fiscal aprovada.

## Quatre perspectives i estats d'aquesta passada

| Perspectiva | Estat |
|---|---|
| ORIGINAL | Preservat; comparació per blobs amb fonts de referència identificades al manifest |
| ACTUAL PRODUCCIÓ | PENDENT: no s'ha obtingut nou accés, manifest físic ni event real; [procediment readonly anterior](25-fiscalitat-i-traça-produccio-2026-10-12.md) |
| DESENVOLUPAT | Lot `332de31c7` a branca remota, sense PR identificada; recursos de pantalla encara parcials; main nou pendent de reconciliar |
| FINAL acordat | Decisions existents sense canvi; completar permisos/canal/dependències i provar abans de tancar; pins, fiscalitat, AEAT i hosting continuen pendents |

DOCUMENTAT: recuperació, troballes i inventari locals. IMPLEMENTAT en aquesta passada: cap codi d'aplicació. PROVAT: cap nova suite funcional; només diagnòstic readonly existent i comprovació de hashes. VERIFICAT: refs, bytes i dependències descrites, amb límits. DESPLEGAT: no acreditat. PENDENT: concurrència; després, reconciliació main i lot selectiu de pantalla. Cap fusió, DDL, secrets, dades personals ni modificacions de servidors.
