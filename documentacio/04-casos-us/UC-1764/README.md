# UC-1764 · Cas d'ús transversal: accés al pagament mitjançant codi temporal

> **02/01/2027 · PROD transitori:** les invitacions ct3 i gt3 són permanents i autenticades amb secrets de producte existents, sense activar cutover/OTP; PAY conserva OTP on el gate ja ho exigeix, valida producte i estat abans del codi i manté CBC. [Decisió i límits](../../../00-control/01-governanca/DEC-PAY-INVITACIONS-PERMANENTS-TRANSITORI-PROD-2027-01-02-01.md).

> **ACTUALITZACIÓ D'ESTAT · 16/11/2026:** la implementació del codi temporal **ja està fusionada a `main`** (#1768) juntament amb #1777 (Redsys), #1781 (JS) i #1782 (diagnòstic 503). Les expressions «en branca/no fusionada» del tall inicial de 14/11 són **històriques i superades pel que fa a la integració**, però no equivalen a desplegament ni a E2E. [Revalidació 16/11, esquema i auditoria](03-revalidacio-main-esquema-i-auditoria-2026-11-16.md). Una proposta posterior amplia l'auditoria d'errors, encara sense prova MySQL/SMTP real.


**Revisió:** 14/11/2026. **Estat:** criteri funcional acordat; codi i migració en branca `feat/payment-access-otp-uc1764-20261114`, no fusionats a `main`. La responsable informa que ha creat les tres taules a la BD; s'ha de contrastar físicament. **NO-GO d'activació fins a proves.**

Aquesta fitxa és el punt d'entrada canònic del nou **control d'accés a la compra CURS**, complementari de [UC-014](../UC-014/01-fitxa-funcional-vigent-2026-10-17.md), i no substitueix la cadena bancària/fiscal. L'[annex UML de dades, activitats i seqüència](../UC-014/21-uml-acces-codi-temporal-2026-11-14.md) i el [diccionari SIF](../../05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) són les fonts dels detalls del model.

## A. Actors, problemes i resultats

| Actor | Què pot fer | Què **no** acredita |
| --- | --- | --- |
| Alumne / comprador amb URL de pagament | Veure informació no fiscal i quantitats, sol·licitar/verificar codi, després confirmar fiscalitat i pagar | No aporta prova de titularitat del NIF, identitat bancària ni pagament confirmat |
| Persona/centre pagador autoritzat | Rebre el codi de la matrícula i validar l'accés; introduir la **seva** fiscalitat quan correspongui | El correu verificat no converteix el seu nom en receptor fiscal sense revisió |
| Secretaria autoritzada (Intranet) | Consultar/establir/revocar contacte alternatiu amb motiu i consultar historial | No canvia `WEB.inscripcions.CORREU`, no crea factures ni cobraments |
| PAY / SIF | Revalidar token, matrícula, contacte, sessió, revocació i estat de challenge | No confia en nom/NIF/import dels formularis com a dades autoritatives |
| SMTP | Acceptar la petició d'enviament del codi | No acredita recepció ni lectura del missatge |

**Motiu del canvi:** no emmascarar nom, DNI i dades fiscals completes amb asteriscs quan necessiten confirmar-se abans d'emetre la factura, però evitar exposar-les a qui només disposa de l'enllaç.

## B. Contracte de pantalla i experiència

| Pantalla / superfície | Abans de validar codi | Després de validar codi |
| --- | --- | --- |
| **P-CUR-02 /pagament/HASH** | Títol, hores, dates, preu, pagat, pendent, condicions, import fraccionat editable quan es permet; **sense nom/DNI/correu acadèmic**, ni tan sols en inputs hidden | Pot passar a la confirmació fiscal |
| **Panell OTP en pagament** | Botó «Sol·licita codi d'accés»; després camp de 6 xifres i «Verifica el codi», missatges sense revelar correu o existència aliena | Marca verificació i habilita continuació, sempre comprovada de nou per PAY |
| **P-CUR-03a /confirmarFacturacioAuto/** | Accés directe **denegat pel router PAY**; no mostra dades de facturació | Mostra dades fiscals completes per revisar/editar/confirmar; validació de CSRF/token existent |
| **P-CUR-03b /efectPagAuto/** | Accés directe **denegat**, cap intenció Redsys creada | Continua amb la intenció i els imports revalidats pel SIF |
| **Retorn Redsys** | No depèn de l'OTP per a confirmar el cobrament | Ha de seguir diferenciant pendent, confirmat, rebutjat, revisió i incidència segons SIF |

**Pagament fraccionat:** l'import triat continua sent visible abans de demanar codi. El navegador només presenta un límit visual; el saldo pendent i l'import es tornen a calcular al servidor. Dues fraccions generen el circuit fiscal previst per UC-014/023, **sense** que la verificació OTP registri cap `payment_transaction` o `factura`.

## C. Política de contacte i dades

1. Sense contacte alternatiu `ACTIVE`: el backend llegeix nom i correu de la inscripció `WEB` **al servidor**, sense incloure'ls al primer HTML del checkout.
2. Amb contacte alternatiu `ACTIVE`: `payment_access_contact` substitueix **nom i correu per a l'enviament del codi**; aquesta autorització conserva operador, motiu i historial, i no modifica la fitxa acadèmica.
3. Cada sol·licitud crea un `payment_access_challenge` amb destinació **prevista** congelada a `RECIPIENT_EMAIL_SNAPSHOT` i destinació **SMTP efectiva** a `SMTP_DESTINATION_EMAIL` (pot ser el correu QA a DEV).
4. Un canvi de contacte revoca l'autorització anterior i invalida challenges vigents. La concessió de sessió es revalida contra el contacte actual en cada pas fiscal; el codi antic no obre el pagament.
5. El codi només autentica **l'accés al context de pagament**. Un centre pagador no reutilitza DNI/adreça fiscal de l'alumne: ha d'omplir i confirmar les seves dades fiscals sense inventar-ne el NIF.
6. No verificar identitat mitjançant Moodle. Tampoc és una consulta censal AEAT obligatòria en la compra.

## D. Fluxos alternatius i límits

- **Token HMAC invàlid, expirat o enllaç revocat:** denegació sense exposar dades ni crear intenció; la revocació es consulta quan el seu flag està activat.
- **IDPAG reutilitzat per més d'una inscripció:** bloqueig per ambigüitat; la candidata només accepta CURS individual i `IDPAG` únic.
- **Codi erroni:** increment de `FAILED_ATTEMPTS` i invalidació al cinquè error.
- **Codi caducat (10 minuts):** es rebutja; no hi ha estat `EXPIRED` a la BD, l'expiració és una comparació temporal.
- **Múltiples peticions:** 60 segons de separació, 4/h per matrícula, invalidació de challenges anteriors, `GET_LOCK` serialitza el canvi.
- **Correu incert:** `UNCERTAIN`, no interpretar `SENT` com a lliurat; no reintentar automàticament a cegues.
- **Flag desactivat:** s'ha de preservar el circuit actual sense OTP. Activar OTP exigeix el checkout SIF canònic, no la ruta Redsys legacy.
- **PACK/GRUP, REGAL i altres canals:** **no coberts** pel contracte funcional candidat. No inferir-ne compatibilitat per compartir `IDPAG` o pàgines.
- **Cookies:** la sessió OTP `PRISMA_PAY_ACCESS` és independent de les cookies de transport per vista `pay_access_<endpoint_hash>_<view>`; la PR #1765 neteja aquestes últimes en la lectura AJAX, sense noves URL ni cookie `PRISMA_PAY_BROWSER_ACCESS`. La integració conjunta a PAY-DEV continua pendent de validar. Verificar-les juntes abans d'activació.

## E. Dependències i traçabilitat

| Peça | Font canònica |
| --- | --- |
| Dades, FK, índexs, estat OTP | [Diccionari UC-1764](../../05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) |
| Cases/classes/ER/seqüències/activitats UML | [UML suplement UC-014](../UC-014/21-uml-acces-codi-temporal-2026-11-14.md) |
| Endpoints, auth i resposta | [Contracte HTTP WEB/PAY/SIF](../../03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md) |
| Gestió per Secretaria i historial | [UC-021: nota d'integració](../../07-uml-integrat/uc-021-empresa-responsable-paga-inscripcions.md) |
| Configuració, DDL, QA, FTP i restauració | [Runbook PAY DEV](../../07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md) |
| Matriu de proves i risc | [QA/acceptació UC-1764](02-matriu-proves-i-traçabilitat-2026-11-14.md) |
| Decisió aprovada i límits | [DEC-PAY-ACCESS-OTP-2026-11-14-01](../../../00-control/01-governanca/DEC-PAY-ACCESS-OTP-2026-11-14-01.md) |

**Separació d'estats:** DOCUMENTAT ara; IMPLEMENTAT només en branca candidata; PROVAT únicament si existeix evidència del test específic; DDL físic declarat creat per la responsable però no verificat aquí; DESPLEGAT/ACTIVAT no acreditat. No fer passar un diagrama PlantUML per prova HTTP ni un `CREATE TABLE IF NOT EXISTS` per una migració aplicada correctament.

**Complement 02/01/2027:** [DEC-PAY-OTP-MASCARA-TOTS-CIRCUITS-2027-01-02-01](../../../00-control/01-governanca/DEC-PAY-OTP-MASCARA-TOTS-CIRCUITS-2027-01-02-01.md). Sota el camp OTP, després d'acceptació SMTP, mostrar només la màscara del destinatari efectiu; es manté la resposta neutra per al pont CBC amb IV no autenticat, errors i enviaments no confirmats. No canvien els passos de pagament, els grants ni els gates.

**Complement 02/01/2027:** [DEC-PAY-OTP-CBC-EVIDENCIA-2027-01-02-01](../../../00-control/01-governanca/DEC-PAY-OTP-CBC-EVIDENCIA-2027-01-02-01.md) recupera la màscara també per a l'enllaç CBC original acreditat amb índex privat de només lectura; font exclusivament destinatari OTP vigent. Els CBC no acreditats i errors conserven resposta neutra. L'índex no habilita un grant ni modifica dades de matrícula.

**Seguiment 02/01/2027:** [Preflight abans de l'OTP i paritat de pàgines agrupades](../../../00-control/01-governanca/DEC-PAY-PREFLIGHT-PAGAMENT-PROD-2027-01-02-01.md). L'abast vigent determina disponibilitat, mai l'any. CBC no acreditat queda neutre; enllaços autenticats/CBС originals acreditats no mostren OTP si la matrícula no és admissible. Sense dades ni flags.
