# UC-116 · Activitats per pàgina i apartat — ACTUAL main / FINAL objectiu

**26/10/2026 · SUPERADA PER [DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03](../../00-control/01-governanca/DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03.md)** qualsevol transició dels diagrames anteriors que exigeixi acceptar una nova oferta, mantingui un hold indefinit o deixi el venciment sense resoldre a final de mes. La correcció de #1317 és en branca, no integrada a main. El recorregut vigent acordat és:

```mermaid
flowchart LR
    Alta["Inscripció amb IDPAG"] --> Pendent["Justificant i revisió manual"]
    Pendent --> Resultat["Aprovat o denegat amb explicació"]
    Resultat --> Projeccio["Tarifa corresponent: documental, AP o ordinària"]
    Projeccio --> Traça["Rebut WEB i finalització SIF"]
    Traça --> Checkout["Checkout ordinari autoritzat"]
    Resultat --> Termini["Tres mesos: mateix dia o últim del mes"]
    Termini --> Eliminar["Eliminació física amb traça, sempre"]
```

No hi ha una nova acceptació de l’alumne entre resultat i projecció. Si vol deixar el curs, es tramita la baixa habitual. La responsable concedeix i revoca els permisos. La resta del document conserva la fotografia dels SHA antics; no acredita la regla nova ni el desplegament. [Fitxa reconciliada](../06-fitxes-funcionals/uc-116.md) · [Evidència de la correcció](../04-casos-us/UC-020b/64-validacio-sense-reacceptacio-idpag-retencio-2026-10-26.md).

> **Actualització d'estat 20/10/2026:** [revalidació de rutes i dependències](../04-casos-us/UC-116/23-revalidacio-documental-main-gates-2026-10-20.md). P04 consulta segura acotada ja és a main via #1122, però el modal general/editor continua fora de main (#1130/#1167); ACTUAL no vol dir PROD.

**Revisió:** 17/10/2026 · **baseline `main@f76463b7fedddbd566518c9fcb2b9967f3ba12f6`**.  
**ACTUAL MAIN** = recorregut que es pot inferir del codi **integrat**, no funcionament comprovat en producció. **FINAL** = condicions perquè el recorregut sigui desplegable/validable; pot incloure decisions i proves encara pendents. **LEGACY SETEMBRE** = fotografia conservada [aquí](../../documentacio-pendent-validacio/07-uml-integrat/uc-116-activitats-pagines-justificants-actual-final.md), basada en `main@e71958b3026549bde09fb4b25f2ec3ba370937ec`.

[Fitxa funcional vigent](../06-fitxes-funcionals/uc-116.md) · [UML classes, seqüències, estats i dades](uc-116-custodiar-evidencies-descompte.md) · [dossier UC-116](../04-casos-us/UC-116/README.md).

## P01 · WEB pàgina de descomptes (cinc apartats)

**Apartats informatius:** Alumne PrisMa, Carnet Jove, socials, USOC, grups/centres. **Només** els descomptes socials/documentals aplicables a curs normal que el codi classifica com a `TIPUS_DESC=5..8` entren al circuit de justificants UC-116. P01 informa; no desa, valida ni cobra.

### P01 ACTUAL MAIN

```mermaid
flowchart TD
 A["Visitar pàgina descomptes"] --> B["Render PaginaDescomptes"]
 B --> C{"Quin apartat?"}
 C -->|Alumne PrisMa| D["Informar tarifes i elegibilitat"]
 C -->|Carnet Jove| E["Informar marca i recàlcul"]
 C -->|Socials| F["Informar necessitat de prova i revisió"]
 C -->|USOC| G["Informar verificació d'afiliació externa"]
 C -->|Grups| H["Informar trams i ruta grupal"]
 D --> I["Enllaçar a inscripció"]
 E --> I
 F --> I
 G --> I
 H --> I
```

### P01 FINAL

```mermaid
flowchart TD
 A["Consulta informació"] --> B["Categoria/producte/edició"]
 B --> C{"Política de prova documental aplicable?"}
 C -->|Sí 5-8| D["Explicar prova mínima i revisió manual"]
 D --> E["Enllaçar a inscripció, sense fitxer públic"]
 C -->|No| F["No sol·licitar dada sensible"]
 F --> E
 E --> G["UI i missatges comprovats en DEV/PRE"]
```

**GAP:** definir el document admissible i vigència per categoria en política formal; validar missatges i llenguatge de privadesa. P01 no prova que una prova s'hagi custodiat.

## P02-A · WEB formulari d'inscripció: selecció de descompte i fitxer

**Entrades:** persona, curs/edició, categoria documental `TIPUS_DESC`, fitxer, token/capability V2 quan pertoca. Els preus, la identitat, els descomptes combinables i el dret s'han de recomputar en servidor per les UC propietàries.

### P02-A ACTUAL MAIN

```mermaid
flowchart TD
 A["Emplenar formulari de curs"] --> B["Seleccionar TIPUS_DESC"]
 B --> C{"Tipus 5-8?"}
 C -->|No| Z["Continuar flux comercial propietari"]
 C -->|Sí| D["Exigir File al navegador"]
 D --> E{"Mida/allowlist MIME client vàlids?"}
 E -->|No| F["Mostrar error abans d'alta"]
 E -->|Sí| G["Preparar confirmació UC107 V2"]
 G --> H["Registrar matrícula amb confirmació COMMITTED"]
 H --> I["Passar a P02-B"]
```

### P02-A FINAL

```mermaid
flowchart TD
 A["Tria i prova mínima per la regla"] --> B["Consentiment/identitat i validadors UI"]
 B --> C{"Fitxer absent o invàlid?"}
 C -->|Sí| D["No iniciar alta documental; informar"]
 C -->|No| E["Server revalida tipus/preu i dret"]
 E --> F{"Precondicions d'alta?"}
 F -->|No| G["Incidència segura sense cobrament"]
 F -->|Sí| H["UC107 V2 COMMITTED amb vincle únic"]
 H --> I["P02-B upload segur posterior"]
```

**GAP:** el tipus MIME del navegador és preflight de UX; `finfo` al backend és autoritat. No promoure un `File` a evidència custodiada simplement per haver estat seleccionat.

## P02-B · Confirmació de matrícula i enviament privat de la prova

**Canals:** `web/js1619773569/mostrarInscripcions.min.js`, `web/ajax/uc116-submeter-justificant.php`, `sif/public/api/discount-evidence/enrollment.php`. `web/ajax/enviarImatgeCarnetInscripcio.php` queda tombstone 503: no usar carpeta `/ajax/carnets/`.

### P02-B ACTUAL MAIN

```mermaid
flowchart TD
 A["Matrícula COMMITTED / requestToken V2"] --> B["POST upload WEB mateix ID_INSC/IDPAG"]
 B --> C{"PHP: token, categoria, no factura/pagament, MIME real, fins 2 MiB?"}
 C -->|No| X["Error segur; matrícula continua existent"]
 C -->|Sí| D["WEB envia a SIF amb HMAC"]
 D --> E{"SIF: vincle, InnoDB, storage privat i grants?"}
 E -->|No| X
 E -->|Sí| F["Custòdia hash/bytes + expedient pendent"]
 F --> G["Bloqueig de checkout fins decisió vàlida"]
```

### P02-B FINAL

```mermaid
flowchart TD
 A["Pujada després de COMMITTED"] --> B["Comprovar credencial/nonce/bytes/canal"]
 B --> C{"Error, duplicat incompatible o storage no verificat?"}
 C -->|Sí| D["Traça recuperable + cap custòdia declarada"]
 D --> E["Recuperar amb la mateixa matrícula i token autoritzat"]
 C -->|No| F["Escriure bytes privats, checksum i registre coherent"]
 F --> G["No mostrar URL/nom/hash del justificant"]
 G --> H["E2E amb permisos físics, HMAC, DB real i reintents"]
```

**GAP:** comprovar configuració d'host, pas WEB-DEV → PAY-DEV, InnoDB de `inscripcions`, scripts desplegats i gestió de reintents/observabilitat en DEV/PRE. Un `COMMITTED` seguit de fallada d'upload **no s'ha de repetir com a alta nova**.

## P03-A · Intranet Validar descomptes: lectura privada del justificant

**Rols:** lectura de bytes i decisió per Secretaria amb `UC116SecretaryAccess` i grants per expedient/acció. Altres rols no obtenen aquesta lectura només perquè poden veure metadades comercials.

### P03-A ACTUAL MAIN

```mermaid
flowchart TD
 A["Secretaria entra a Validar descomptes"] --> B["Revalidar sessió/rol, CSRF, flags DEV"]
 B --> C{"Permís READ per expedient?"}
 C -->|No| X["Denegar sense ruta privada ni bytes"]
 C -->|Sí| D["Consultar expedient a SIF via manage"]
 D --> E["Recuperar bytes de storage privat amb traça"]
 E --> F["Visualització només al personal autoritzat"]
```

### P03-A FINAL

```mermaid
flowchart TD
 A["Personal autenticat accedeix a cas"] --> B["Verificar rol, finalitat, READ, expedient, versió"]
 B --> C{"ACL / integritat / ubicació segura?"}
 C -->|No| D["Denegar i auditar incidència"]
 C -->|Sí| E["Servir només contingut privat necessari"]
 E --> F["Comprovar cache, URL, fugues, revocació i auditories"]
```

**GAP:** proves amb comptes de Secretaria, sessions, permisos físics, cache/no-store i revocació; no exposar dades sensibles per logs, SMTP o HTML públic.

## P03-B · Intranet Validar descomptes: decisió i efecte comercial

### P03-B ACTUAL MAIN

```mermaid
flowchart TD
 A["Secretaria veu prova validada d'un expedient"] --> B{"Permís DECIDE i estat revisable?"}
 B -->|No| X["Fail-closed"]
 B -->|Sí| C{"Decisió manual"}
 C -->|Aprovar| D["Guardar decisió i treball de projecció"]
 C -->|Denegar| E["Guardar denegació i treball de projecció"]
 D --> F{"Projecció WEB confirmada?"}
 E --> F
 F -->|No| G["PENDING_PROJECTION / no cobrar"]
 F -->|Aprovada| H["Estat aplicat, subjecte a guard checkout"]
 F -->|Denegada| I["AWAITING_RECONFIRMATION"]
 I --> J["Proposar AP acreditat o tarifa ordinària"]
 J --> K["Esperar acceptació expressa mateixa matrícula"]
 K --> L["Guard checkout torna a verificar procedència"]
```

### P03-B FINAL

```mermaid
flowchart TD
 A["Actor amb DECIDE sobre prova íntegra"] --> B["Decisió immutable/auditada amb control de concurrència"]
 B --> C{"Resultat"}
 C -->|Aprovat| D["Projectar aprovació i preu coherent"]
 C -->|Denegat| E["Projectar nova oferta sense càrrec"]
 E --> F["Confirmar identitat V2 + consentiment + tarifa recomputada"]
 D --> G["Revalidar bloqueig de cobrament"]
 F --> G
 C -->|Error o sense resolució| H["Incidència durable i pagament bloquejat"]
 G --> I{"Verificació SIF satisfactòria?"}
 I -->|No| H
 I -->|Sí| J["Continuar UC de pagament, no emetre per validar prova"]
```

**GAP:** E2E d'aprovació/denegació, replays concurrents i recuperació de projector; sense autoritzar pagament pel sol `VALID_DESC` ni equiparar `REJECTED` a error tècnic. La comunicació arriba després de la projecció coherent, sense revelar la categoria.

## P04 · Consulta alumne i històrics (vista read-only addicional)

**Àmbit de la decisió del 17/10:** Gestió/Facturació/Secretaria consulten metadades del descompte a Consulta alumne; el llistat de Validació de descomptes inclou també històrics 5–8. Aquest apartat és una vista de consulta, no P03-B.

### P04 ACTUAL MAIN

```mermaid
flowchart TD
 A["Obrir consulta individual / històric"] --> B["Sessió revalidada i mapatge rols.ID/ROL"]
 B --> C{"Secretaria/Gestió/Facturació?"}
 C -->|No| X["Denegar dades sensibles"]
 C -->|Sí| D["SELECT metadades inscripcions WEB"]
 D --> E{"Expedient UC116_DOC present?"}
 E -->|Sí| F["Mostrar estat de descompte i font identificada"]
 E -->|No| G["Mostrar únicament TIPUS_DESC/VALID_DESC històrics"]
 F --> H["Mai servir bytes, URLs ni hash"]
 G --> H
```

### P04 FINAL

```mermaid
flowchart TD
 A["Consulta per rol autoritzat"] --> B["Lectura parametritzada per matrícula/històric"]
 B --> C["Separar WEB històric de decisió SIF verificada"]
 C --> D["Mostrar només camps mínims sense dades personals extres"]
 D --> E["Provar cerca/modal/editor general amb el seu front propietari"]
 E --> F["Cap dret implícit a pagar o decidir"]
```

**GAP d'Intranet:** la consulta UC116 per ID funciona a nivell de codi. La pàgina general encara referència `js/general_v5.js`, `js/alumnes-mostrar-alumne.js` i `ajax/alumnes/mostraModalConsultaInformacio.php` absents del canal canònic en el tall comprovat. Els seus propietaris han de resoldre cercador/modal/editor global; no copiar el JS antic ni reactivar mutadors GET.

## Matriu de pàgines i evidències

| Pantalla/apartat | Entrada / consumidor | Persistència / dependència | Regla UC116 |
| --- | --- | --- | --- |
| P01 informació | `web/PaginaDescomptes.php` | Cap mutació documental | No demanar prova a tothom |
| P02-A seleccionar | JS formulari WEB i alta UC107 | WEB `inscripcions` | Tipus 5–8, preflight, preu backend |
| P02-B confirmar/upload | WEB PHP → SIF HMAC | SIF `discount_validation`/`discount_evidence` | COMMITTED primer, custòdia privada i no cobrar pendent |
| P03-A lectura | Intranet → `manage.php` | Grants/bytes SIF | READ diferent de DECIDE i CONSULTA |
| P03-B decisió | Secretaria → SIF → WEB | Decisió/treball/projecció/acceptació | Aplicar sense mutar factura, consentiment i guard |
| P04 consulta | `UC116DiscountSummaryReader` | WEB `TIPUS_DESC/VALID_DESC` | Històrics visibles, no `UC116_DOC` fictici |
| Operació | Notificacions/purga/journals SIF | Outbox, retenció, holds | No SMTP a cegues; dry-run i purga física comprovada |

## Validació pendent (no s'executa en aquesta revisió documental)

Proves PHP/JS, HMAC real, MySQL i InnoDB, ACL/grants, navegador/modal, projector i `Redsys`, intents concurrents, SMTP/ambigüitat, política de retenció final de mes, inspecció de storage, restauració, E2E DEV/PRE i verificació de desplegament. **NO-GO** fins a evidència i activació expressa. Aquestes proves no es poden declarar superades pels diagrames.

**Traça històrica:** els P01–P03 de setembre descriuen el flux llegat de fitxer públic i Intranet monolítica. El seu diagnòstic de risc és útil, però la ruta HTTP pública, la manca de storage SIF i el «codi absent» estan **SUPERATS a nivell de codi `main`** per #1117–#1119; no s'han considerat desplegats.
