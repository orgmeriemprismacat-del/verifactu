# UC-003 · Fragments funcionals contrastats

**Processar cobrament Redsys asíncron** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-003.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El callback valida signatura i coherència amb intenció; persisteix notificació i només encua autorització nova vigent; el worker reclama job, comprova propietat, executa el processor i valida resultat abans de PROCESSED o deriva a RETRY/INCIDENT.

**Límit de la lectura:** Recepció de notificació, execució del worker i resultat econòmic són etapes diferents. Un callback rebut no acredita una factura ni una projecció acadèmica completades.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC03-FLOW-001] [CODI_PARCIAL] El callback valida signatura i coherència amb intenció; persisteix notificació i només encua autorització nova vigent; el worker reclama job, comprova propietat, executa el processor i valida resultat abans de PROCESSED o deriva a RETRY/INCIDENT. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/RedsysCallbackService.php | SHA-256-LF: 407c4a79973a258078fdf2fc6913b6016415424d02218ce528c2fbea2910e003 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/RedsysCallbackWorker.php | SHA-256-LF: ec445377b87d2d93bf2cc4291d3208313fbeb159ec3fd0f91ac3b7dd25eeec07 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/public/api/redsys/callback.php | SHA-256-LF: cca12b6ea59039970287c38c94e3dde68a61c4e36524244a16b862e0f341acf3 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-02 · Callback tardà i límit temporal

**Comportament i límit:** La primera autorització d’intenció caducada/no PENDING va a REVIEW i incidència; el duplicat busca el job existent i no el recrea. El callback caduca amb <= ara (UTC); l’enllaç compara < accessedAt.

**Aplicació al dossier:** Fer servir el flux actual de callback; l’associació automàtica autorització→cua només és vàlida per a autorització nova vigent.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-003.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [RedsysCallbackService.php](../../../sif/src/Service/RedsysCallbackService.php#L11) | `407c4a79973a258078fdf2fc6913b6016415424d02218ce528c2fbea2910e003` |
| [RedsysCallbackWorker.php](../../../sif/src/Service/RedsysCallbackWorker.php#L11) | `ec445377b87d2d93bf2cc4291d3208313fbeb159ec3fd0f91ac3b7dd25eeec07` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-02 · IMPLEMENTACIO_I_PROVES; NO_REOBRIR_DECISIO_CALLBACK:** Aplicar DEC de callbacks caducats ja registrada. Afegir prova del segon exacte, zona horària i replay; documentar/resoldre la divergència amb l’enllaç abans d’afirmar una caducitat comuna.

### Implementació i verificació

**Criteri específic pendent:** Repetir callback equivalent i recuperar un job interromput comprovant una sola materialització econòmica.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-003.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
