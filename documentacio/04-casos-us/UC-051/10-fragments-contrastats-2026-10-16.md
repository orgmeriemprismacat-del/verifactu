# UC-051 · Fragments funcionals contrastats

**Tractar callback Redsys denegat, tardà, duplicat o contradictori** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-051.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El callback classifica la primera autorització d'intenció no PENDING o caducada com REVIEW i obre incidència sense encuar; el duplicat consulta el job existent sense recrear-lo; només autorització nova vigent encua, i denegació queda ERROR.

**Límit de la lectura:** Denegat, duplicat, contradictori i tardà són classificacions diferents. La signatura vàlida no autoritza ignorar import, divisa, terminal o snapshot ni implica rebuig automàtic de tot callback tardà.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC51-RUL-001] [CODI_CONTRASTAT_ACOTAT] La resposta 0–99 és VALIDATED si supera els controls d’intenció. Venciment nul no declara termini; format de data invàlid o venciment <= now és caducat per la primera autorització. No implica rebutjar/destruir l’evidència de diners rebuts. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC51-OUT-001] [CODI_CONTRASTAT_ACOTAT] El callback retorna ok, duplicate, ds_order, status, queue_status i uuid_job. No retorna aquí factura ni CHARGE; REVIEW, ERROR i feina encuada són resultats diferents. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC51-FLOW-001] [CODI_PARCIAL] El callback classifica la primera autorització d'intenció no PENDING o caducada com REVIEW i obre incidència sense encuar; el duplicat consulta el job existent sense recrear-lo; només autorització nova vigent encua, i denegació queda ERROR. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC51-ALT-001] [CODI_CONTRASTAT_ACOTAT] La primera autorització amb intenció no PENDING o EXPIRES_AT vençut passa a REVIEW amb incidència, sense job nou. El duplicat coherent consulta el job existent i no el recrea si falta; el denegat es conserva ERROR. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC51-NOT-001] [CODI_CONTRASTAT_ACOTAT] El servei inspeccionat registra notificació bancària, eventual incidència i job segons branca; no s’ha acreditat enviament de correu dins el callback. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/RedsysCallbackService.php | SHA-256-LF: 407c4a79973a258078fdf2fc6913b6016415424d02218ce528c2fbea2910e003 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/RedsysNotificationRepository.php | SHA-256-LF: c8f17ff2070c4456cb7aa40f14a73c227c8ff645cded0e2d3b7b3f431a088cfb | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/src/Repository/RedsysCallbackQueueRepository.php | SHA-256-LF: 90241f62cf3384b1d95fc92cf7d4b3c59ca67a43c1ef52672cf083d0a8d78699 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-02 · Callback tardà i límit temporal

**Comportament i límit:** La primera autorització d’intenció caducada/no PENDING va a REVIEW i incidència; el duplicat busca el job existent i no el recrea. El callback caduca amb <= ara (UTC); l’enllaç compara < accessedAt.

**Aplicació al dossier:** Fer servir el flux actual de callback; l’associació automàtica autorització→cua només és vàlida per a autorització nova vigent.

## UML

Classes, seqüència i activitats del fragment DESENVOLUPAT es consulten en peces locals amb SVG i font editable: [classes](04-classes-fragment-desenvolupat.md), [seqüència](05-sequencia-fragment-desenvolupat.md) i [activitats](06-activitats-fragment-desenvolupat.md). FINAL i la resta de l’abast continuen pendents.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-051.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [RedsysCallbackService.php](../../../sif/src/Service/RedsysCallbackService.php#L11) | `407c4a79973a258078fdf2fc6913b6016415424d02218ce528c2fbea2910e003` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

**DECISIO EXISTENT / PROVES PENDENTS** · El tractament de la primera autorització caducada (REVIEW/incidència sense job automàtic) ja està acordat al contracte de callbacks caducats, SRC-950. No reobrir-lo com a pregunta genèrica. Completar proves de duplicat sense job, contradicció, segon exacte del venciment i quarantena/recuperació del caller; reconciliar les PR obertes abans de tancar el cas.

- **TP-02 · IMPLEMENTACIO_I_PROVES; NO_REOBRIR_DECISIO_CALLBACK:** Aplicar DEC de callbacks caducats ja registrada. Afegir prova del segon exacte, zona horària i replay; documentar/resoldre la divergència amb l’enllaç abans d’afirmar una caducitat comuna.

### Implementació i verificació

**Criteri específic pendent:** Provar duplicat equivalent i contrari i callback posterior al venciment, preservant el rebut real per reconciliació.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-051.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
