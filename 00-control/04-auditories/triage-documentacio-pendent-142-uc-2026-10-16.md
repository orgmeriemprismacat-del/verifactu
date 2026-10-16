# Triatge de documentació pendent contra el codi · 142 casos

**16/10/2026 · revisió transversal parcial.** L’inventari cobreix els 142 IDs, però no equival a una nova auditoria detallada de totes les pàgines ni de cada fletxa UML. Codi local: `5693958af0e6f79311f35b75797d9f0b5db231cd`, amb canvis documentals locals. No s’ha equiparat aquest tall a `main` remot o a producció.

## 1. Resultat i abast del traspàs

Cal traspassar **contractes i fragments contrastats**, mantenint la fitxa històrica i els requisits FINAL com a antecedents. Els 142 casos ja tenen dossier i referències; no cal copiar o moure les carpetes en bloc. Cap fitxa completa queda promocionada a validada només per aquest triatge.

| Grup | Casos | Acció |
| --- | ---: | --- |
| UC-069/087/128 | 3 | Dossier parcial ja contrastat i UML renderitzat; completar els límits documentats. |
| UC-033/034/046/050/051/058/074/083/119/121 | 10 | Tres fragments UML DESENVOLUPAT per cas ja al dossier (30 SVG); conservar-los, sense copiar tota la fitxa. |
| Altres amb mode previ CODI_PARCIAL | 83 | Consolidar el contracte local amb consumidor, permisos i proves abans de promoure més peces. |
| Mode previ DISSENY_PARCIAL | 46 | Reconciliar requisits i components parcials; aquesta etiqueta **no demostra absència de codi**. |

S’han llegit les 142 fitxes per inventariar-ne fonts i apartats de decisions, comprovat els hashes de les referències registrades i recontrastat la integritat dels **104 fitxers de codi** citats en la passada dels 139 casos: 104 sense canvis de contingut normalitzat LF. Això permet reutilitzar aquella observació parcial, no elevar-la a verificació funcional completa. Les 12 troballes següents aporten contrast selectiu addicional i punts de consolidació.

**Diferenciar què falta:** una decisió ja acordada però no implementada és feina de codi/proves; una pregunta genèrica antiga pot haver estat resolta; només els buits específics no resolts requereixen definició. UC-042 i UC-111/116 contenen decisions concretes que s’han de recuperar abans de preguntar de nou.

## 2. Troballes, fragments aprofitables i definicions

### TP-01 · Enllaç, revocació i reserva són contractes diferents

**Casos:** UC-033, UC-050, UC-121.

**Contrast:** PaymentLinkService valida contra NET_AMOUNT i genera un token nou a issue; resolve exigeix ACTIVE i operació pagable. revoke d’un REVOKED retorna reús sense comparar el nou motiu/actor/substitut. No calcula aquí el pendent agregat ni cobra.

**Traspàs proposat:** Conservar als dossiers els fragments DESENVOLUPAT ja exportats i les limitacions; cap trasllat íntegre de la fitxa com a validada.

**Què falta:** Especificar al contracte del caller el reintent d’emissió d’enllaç, el control del pendent i la substitució. UC121-DEC-001 continua pendent de tolerància i nova acceptació; és diferent del contracte de callback ja acordat.

**Tipus de feina:** `ESPECIFICACIO_I_DECISIO_EXISTENT_PENDENT`.

**Fonts:** [PaymentLinkService.php](../../sif/src/Service/PaymentLinkService.php#L26), [PaymentLinkService.php](../../sif/src/Service/PaymentLinkService.php#L125), [PaymentLinkService.php](../../sif/src/Service/PaymentLinkService.php#L217).

### TP-02 · Callback tardà i límit temporal

**Casos:** UC-003, UC-051, UC-121.

**Contrast:** La primera autorització d’intenció caducada/no PENDING va a REVIEW i incidència; el duplicat busca el job existent i no el recrea. El callback caduca amb <= ara (UTC); l’enllaç compara < accessedAt.

**Traspàs proposat:** Fer servir el flux actual de callback; l’associació automàtica autorització→cua només és vàlida per a autorització nova vigent.

**Què falta:** Aplicar DEC de callbacks caducats ja registrada. Afegir prova del segon exacte, zona horària i replay; documentar/resoldre la divergència amb l’enllaç abans d’afirmar una caducitat comuna.

**Tipus de feina:** `IMPLEMENTACIO_I_PROVES; NO_REOBRIR_DECISIO_CALLBACK`.

**Fonts:** [RedsysCallbackService.php](../../sif/src/Service/RedsysCallbackService.php#L30), [RedsysCallbackService.php](../../sif/src/Service/RedsysCallbackService.php#L178), [registre-decisions.md](../../00-control/01-governanca/registre-decisions.md#L1637).

### TP-03 · Permís de consulta i auditor temporal

**Casos:** UC-007, UC-045, UC-059, UC-102.

**Contrast:** query.php exigeix POST/HMAC i resol full_read_roles/minimal_read_roles; InvoiceQueryService aplica canView i project. Aquesta ruta no demostra per si sola concessió/caducitat/revocació d’un auditor temporal. Els noms personals de la taula antiga són responsabilitats, no permisos executables.

**Traspàs proposat:** Traspassar com a fragment el contracte de consulta autenticada i projecció; mantenir auditor temporal com a abast separat.

**Què falta:** Completar la matriu acció/recurs/camp/canal i acreditar configuració efectiva. Per auditor temporal: concretar concessor, durada, abast/exportació i revocació si no hi ha decisió específica més recent.

**Tipus de feina:** `ESPECIFICACIO_I_VERIFICACIO_DE_PERMISOS`.

**Fonts:** [query.php](../../sif/public/api/factures/query.php#L20), [query.php](../../sif/public/api/factures/query.php#L57), [InvoiceQueryService.php](../../sif/src/Service/InvoiceQueryService.php#L20), [33-casos-us-sif.md](../../documentacio-pendent-validacio/04-estat-final/33-casos-us-sif.md#L21).

### TP-04 · Petició de canvi no és canvi aplicat

**Casos:** UC-042, UC-120, UC-126.

**Contrast:** StudentProfileService autoritza vista/proposta i desa REQUESTED/propagation_status PENDING; compara subjecte, actor, changeset i correlació en reús. No aplica aquí canvis a WEB/Moodle ni fusiona persones.

**Traspàs proposat:** Reutilitzar el contracte REQUESTED i la decisió interna ja documentada d’UC-042. Corregit UC120-DEC-001 per no tornar a demanar un segon aprovador genèric.

**Què falta:** Completar permisos per camp/inscripció, writer, estat de propagació i recuperació; delimitar peticions d’altres canals. UC126-DEC-001 sobre identitat/fusions continua separat. L’absència de writer en aquesta classe no prova absència global.

**Tipus de feina:** `DECISIO_EXISTENT_REUTILITZADA; IMPLEMENTACIO_I_PENDENTS_ACOTATS`.

**Fonts:** [StudentProfileService.php](../../sif/src/Service/StudentProfileService.php#L34), [StudentProfileService.php](../../sif/src/Service/StudentProfileService.php#L55), [StudentProfileService.php](../../sif/src/Service/StudentProfileService.php#L114), [01-tancament-documental-pantalla-alumnes-consulta-modifica-2026-09-23.md](../../documentacio-pendent-validacio/07-uml-integrat/01-tancament-documental-pantalla-alumnes-consulta-modifica-2026-09-23.md#L245).

### TP-05 · Autenticació de la intenció no acredita totes les regles comercials

**Casos:** UC-014, UC-015, UC-017, UC-018, UC-019, UC-063.

**Contrast:** create.php autentica POST/HMAC i rol configurat, fixa created_by i només bifurca explícitament PACK cap al wrapper propi; els altres source_type entren al servei genèric.

**Traspàs proposat:** Documentar aquesta bifurcació i els guards efectius; mantenir contractes CURS/PACK/USOC/REGAL diferenciats.

**Què falta:** Traçar callers i wrappers per producte amb context congelat, preu, titular, flags i recuperació. Reconciliar les PR obertes abans de promoure el checkout complet.

**Tipus de feina:** `CONTRAST_DE_CALLERS_I_DEPENDENCIES`.

**Fonts:** [create.php](../../sif/public/api/redsys/intents/create.php#L19), [create.php](../../sif/public/api/redsys/intents/create.php#L53), [create.php](../../sif/public/api/redsys/intents/create.php#L73).

### TP-06 · Panell d’incidències: ruta i servei realment presents

**Casos:** UC-008, UC-081.

**Contrast:** actions.php exigeix POST, actor de sessió i CSRF abans de les accions; injecta read_roles/manage_roles. El servei comprova permisos de lectura/gestió segons acció. Resoldre una incidència no acredita reparar el recurs causant.

**Traspàs proposat:** Candidat concret: contracte del panell, accions i separació de permisos; referenciar codi existent en lloc d’una classe conceptual única.

**Què falta:** Verificar configuració de rols, peticions directes, CSRF invàlid i transicions/recuperació amb entorn sintètic. No afirmar desplegament des del codi.

**Tipus de feina:** `PROVES_I_CONFIGURACIO`.

**Fonts:** [actions.php](../../sif/public/sif/incidencies/actions.php#L14), [actions.php](../../sif/public/sif/incidencies/actions.php#L23), [IncidentLifecycleService.php](../../sif/src/Service/IncidentLifecycleService.php#L32).

### TP-07 · Outbox no garanteix reintent automàtic universal

**Casos:** UC-058.

**Contrast:** claim parteix de PENDING i venciment; SENT no es reenvia; SENDING ambigu i FAILED requereixen revisió. complete comprova el claim. El transport SMTP és una frontera separada.

**Traspàs proposat:** Conservar els tres fragments UML ja exportats i el contracte de claim/cancel/complete, amb estats ambigus visibles.

**Què falta:** Precisar el runbook de revisió/reconciliació i provar pèrdua de resposta SMTP; no dibuixar un bucle automàtic FAILED→PENDING que aquesta classe no fa.

**Tipus de feina:** `PROCEDIMENT_I_PROVES`.

**Fonts:** [NotificationOutboxDeliveryService.php](../../sif/src/Service/NotificationOutboxDeliveryService.php#L13), [NotificationOutboxDeliveryService.php](../../sif/src/Service/NotificationOutboxDeliveryService.php#L103), [NotificationOutboxDeliveryService.php](../../sif/src/Service/NotificationOutboxDeliveryService.php#L351).

### TP-08 · Activar versió no desplega fitxers

**Casos:** UC-010, UC-046, UC-083.

**Contrast:** SifVersionService té registre, preflight i activate amb comprovacions/replay i serialització; l’activació registra estat/journal, no copia el paquet al servidor.

**Traspàs proposat:** Conservar UML DESENVOLUPAT i separar tres proves: paquet desplegat, preflight i activació.

**Què falta:** Completar evidència del runtime, permisos i desplegament del candidat; no promoure com a executada la checklist d’operació.

**Tipus de feina:** `EVIDENCIA_D_ENTORN`.

**Fonts:** [SifVersionService.php](../../sif/src/Service/SifVersionService.php#L79), [SifVersionService.php](../../sif/src/Service/SifVersionService.php#L263), [SifVersionService.php](../../sif/src/Service/SifVersionService.php#L275).

### TP-09 · Correcció fiscal específica i receptor estranger

**Casos:** UC-005, UC-070, UC-074, UC-087, UC-093.

**Contrast:** Existeix approveRectification amb classificacions suportades i controls específics; no és absència universal de servei ni classificador fiscal universal. La revisió prèvia UC-087 identifica límits diferents entre checkout, validador i mapper.

**Traspàs proposat:** Traspassar només el contracte tècnic de correccions suportades; conservar les limitacions d’UC-087 en la seva fitxa ja revisada.

**Què falta:** Contrastar cada tipus de correcció i mapper amb el seu contracte i assessorament pendent. No convertir els valors implementats en nova aprovació fiscal.

**Tipus de feina:** `VALIDACIO_FISCAL_PENDENT_EN_L_ABAST_IDENTIFICAT`.

**Fonts:** [FiscalCorrectionClassifier.php](../../sif/src/Service/FiscalCorrectionClassifier.php#L58), [revalidacio-contingut-uc-069-087-128-2026-10-16.md](../../documentacio/00-governanca-documental/revalidacio-contingut-uc-069-087-128-2026-10-16.md#L9).

### TP-10 · Novells: custòdia existent i handler antic bloquejat

**Casos:** UC-111, UC-116.

**Contrast:** El handler antic de secretaria retorna 503 UC111_SECRETARY_CUTOVER_PENDING a l’inici, abans del codi posterior. Les classes de concessió/custòdia existents no fan que aquesta ruta estigui activa.

**Traspàs proposat:** Conservar bloqueig/error com a estat de la ruta i fragments de serveis com a contractes diferents. Reutilitzar DN-111 i DEC116 ja acordades; no reobrir criteri manual ni rols genèrics.

**Què falta:** Reconciliar ruta substitutiva, permís per expedient/bytes, custòdia i proves amb la PR d’UC-116. El règim fiscal i els punts específics de la matriu no ratificats continuen pendents.

**Tipus de feina:** `INTEGRACIO_I_PENDENTS_ESPECIFICS_EXISTENTS`.

**Fonts:** [sendMsgValidatProfessorNovell.php](../../intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php#L5), [NovicePromotionEvidenceService.php](../../sif/src/Service/NovicePromotionEvidenceService.php#L1), [uc-111.md](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-111.md#L1), [uc-116.md](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-116.md#L1).

### TP-11 · Bescanvi i reconciliació no són una única transacció distribuïda

**Casos:** UC-018, UC-119.

**Contrast:** GiftRedemptionOrchestrator separa context/bescanvi SIF i reconciliació llegada; hi ha connexions/fronteres diferents.

**Traspàs proposat:** Conservar seqüència amb commit SIF i reconciliació posterior; no copiar una garantia d’atomicitat entre sistemes.

**Què falta:** Provar fallada després de commit, recuperació i resultat coherent a canal; identificar consumidor i evidència de cada etapa.

**Tipus de feina:** `PROVES_DE_RECUPERACIO`.

**Fonts:** [GiftRedemptionOrchestrator.php](../../sif/src/Service/GiftRedemptionOrchestrator.php#L1).

### TP-12 · Alta, identitat, consentiment i campus no es poden tancar junts

**Casos:** UC-107, UC-108, UC-113, UC-125, UC-129.

**Contrast:** Les fitxes ja separen alta gratuïta, confirmació, matrícula, consentiment i reconciliació. InscripcioTastet només acredita una part de la superfície; una classe o una ordre Redsys no resol tots els duplicats.

**Traspàs proposat:** Reutilitzar DEC-108 vigents i els límits existents; mantenir UC-113 separat de pujada Moodle. La matriu no certifica totes les pàgines d’aquests casos.

**Què falta:** UC-107: reconciliar primer #983/#990 i decisions del seu dossier abans de tractar la pregunta antiga com a no resolta. UC-125/129: completar finalitat/versionat i autoritat per dada/recuperació segons les decisions pendents. Respectar l’exclusió de proves Moodle/correus del lot de pantalla UC-042.

**Tipus de feina:** `RECONCILIACIO_DE_DECISIONS_I_DEPENDENCIES`.

**Fonts:** [InscripcioTastet.php](../../web/InscripcioTastet.php#L3), [uc-107.md](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-107.md#L1), [uc-125.md](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-125.md#L1), [uc-129.md](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-129.md#L1), [01-tancament-documental-pantalla-alumnes-consulta-modifica-2026-09-23.md](../../documentacio-pendent-validacio/07-uml-integrat/01-tancament-documental-pantalla-alumnes-consulta-modifica-2026-09-23.md#L240).

## 3. Correcció aplicada i decisions que es conserven

Corregit **UC120-DEC-001**, amb el mateix ID i font afegida SRC-903: per a canvis habituals a la pantalla interna UC-042 no cal un segon aprovador intern. La pregunta pendent queda acotada a permisos efectius, altres canals i propagació/recuperació. La versió passa de 1.3 a 1.4. No s’ha afegit un nou estat d’aprovació ni un writer que el codi no contingui. [Fitxa corregida](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-120.md).

Es mantenen les regles DN-111/DEC116 i DEC-108 existents. Els punts fiscals pendents continuen identificats com a pendents; aquest informe no els resol. UC-107 té PR obertes recents i exigeix reconciliar-les abans de donar per vigent una pregunta antiga.

## 4. Ordre de consolidació proposat

1. Reutilitzar als dossiers els fragments ja contrastats i resoldre contradiccions entre fitxes, com UC-042/120. Corregir les referències a classes inexistents només quan hi ha substitut amb contracte comprovat.
2. Completar caller→endpoint→servei→repositori per cada pàgina i acció, amb rol/recurs/camp, errors i recuperació. Prioritzar pagaments, bytes sensibles i mutacions d’alumnes. Un control al navegador o codi després d’un return no acredita permís efectiu.
3. Reconciliar PR i decisions amb el SHA candidat; incorporar només fitxers/fragments comprovats amb les dependències. No promocionar codi a partir d’una coincidència nominal o d’un títol de PR.
4. Tancar definicions específiques (identitat, propagació, renovació, canal electrònic, consentiment i Moodle) recuperant primer les aprovacions existents. Convertir-les després en acceptació reproduïble i UML FINAL.
5. Promoure una peça documental completa només quan totes les seves afirmacions i els sis tipus UML estiguin revisats, o els NO_APLICA justificats. Registrar origen/destí, SHA, diferència, consumidor, proves i límit d’entorn segons el protocol UC.

**Destí:** el dossier `documentacio/04-casos-us/UC-XXX/` per contractes/fitxa/UML; arquitectura i contractes transversals a les seves carpetes vigents; decisions aprovades al registre canònic. Els originals romanen sota custòdia i l’enllaç del manifest es canvia només per la peça promocionada. Cap promoció completa executada en aquesta passada.

## 5. Matriu dels 142 casos

L’acció és triatge, no una etiqueta de completitud. «Disseny» és el mode acotat de la revisió anterior, amb components parcials possibles. El JSON adjunt conserva per UC: fonts/hashes, destí, flux de la passada anterior, components, decisió històrica literal, criteri pendent i troballes aplicables.

| Cas i destí existent | Fitxa pendent | Acció de traspàs | Contrast addicional |
| --- | --- | --- | --- |
| [UC-001 · Emetre o reutilitzar factura](../../documentacio/04-casos-us/UC-001/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-002 · Registrar pagament sobre factura](../../documentacio/04-casos-us/UC-002/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-002.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-003 · Processar cobrament Redsys asíncron](../../documentacio/04-casos-us/UC-003/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-003.md) | Consolidar contracte local parcial | TP-02 |
| [UC-004 · Emetre factura abans de cobrar](../../documentacio/04-casos-us/UC-004/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-004.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-005 · Crear rectificativa](../../documentacio/04-casos-us/UC-005/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-005.md) | Consolidar contracte local parcial | TP-09 |
| [UC-006 · Registrar devolució, saldo o compensació](../../documentacio/04-casos-us/UC-006/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-006.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-007 · Consultar factura, estat i document](../../documentacio/04-casos-us/UC-007/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-007.md) | Consolidar contracte local parcial | TP-03 |
| [UC-008 · Gestionar incidència](../../documentacio/04-casos-us/UC-008/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-008.md) | Consolidar contracte local parcial | TP-06 |
| [UC-009 · Remetre registre a AEAT](../../documentacio/04-casos-us/UC-009/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-009.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-010 · Gestionar configuració i versió](../../documentacio/04-casos-us/UC-010/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-010.md) | Consolidar contracte local parcial | TP-08 |
| [UC-011 · Importar factura històrica](../../documentacio/04-casos-us/UC-011/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-011.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-012 · Gestionar el cicle de morositat i reclamació](../../documentacio/04-casos-us/UC-012/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-012.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-013 · Orquestrar la doble facturació USOC](../../documentacio/04-casos-us/UC-013/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-013.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-014 · Comprar curs normal per Redsys](../../documentacio/04-casos-us/UC-014/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-014.md) | Consolidar contracte local parcial | TP-05 |
| [UC-014a · Comprar taller](../../documentacio/04-casos-us/UC-014a/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-014a.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-014b · Comprar jornada](../../documentacio/04-casos-us/UC-014b/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-014b.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-015 · Comprar pack](../../documentacio/04-casos-us/UC-015/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-015.md) | Consolidar contracte local parcial | TP-05 |
| [UC-016 · Facturar grup](../../documentacio/04-casos-us/UC-016/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-016a · Afegir participant després d'emetre](../../documentacio/04-casos-us/UC-016a/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016a.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-016b · Treure participant després d'emetre](../../documentacio/04-casos-us/UC-016b/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016b.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-017 · Comprar regal](../../documentacio/04-casos-us/UC-017/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-017.md) | Consolidar contracte local parcial | TP-05 |
| [UC-018 · Bescanviar regal](../../documentacio/04-casos-us/UC-018/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-018.md) | Consolidar contracte local parcial | TP-05, TP-11 |
| [UC-018a · Gestionar regal caducat o duplicat](../../documentacio/04-casos-us/UC-018a/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-018a.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-019 · Validar afiliació USOC](../../documentacio/04-casos-us/UC-019/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-019.md) | Consolidar contracte local parcial | TP-05 |
| [UC-019a · Facturar part de l'alumne USOC](../../documentacio/04-casos-us/UC-019a/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-019a.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-019b · Facturar diferència a USOC](../../documentacio/04-casos-us/UC-019b/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-019b.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-020 · Aplicar Alumne PrisMa](../../documentacio/04-casos-us/UC-020/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-020a · Validar Carnet Jove](../../documentacio/04-casos-us/UC-020a/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020a.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-020b · Aplicar descompte sensible](../../documentacio/04-casos-us/UC-020b/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020b.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-020c · Aplicar promoció temporal](../../documentacio/04-casos-us/UC-020c/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020c.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-020d · Aplicar codi promocional](../../documentacio/04-casos-us/UC-020d/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020d.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-021 · Empresa/responsable paga inscripcions](../../documentacio/04-casos-us/UC-021/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-021.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-022 · Registrar transferència](../../documentacio/04-casos-us/UC-022/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-022.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-023 · Registrar fracció](../../documentacio/04-casos-us/UC-023/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-024 · Registrar cobrament de reclamació](../../documentacio/04-casos-us/UC-024/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-024.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-025 · Analitzar fitxer TPV](../../documentacio/04-casos-us/UC-025/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-025.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-025a · Comprovar IDPAG duplicats](../../documentacio/04-casos-us/UC-025a/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-025a.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-026 · Canviar de curs](../../documentacio/04-casos-us/UC-026/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-026.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-027 · Donar de baixa](../../documentacio/04-casos-us/UC-027/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-027.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-028 · Registrar devolució](../../documentacio/04-casos-us/UC-028/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-028.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-029 · Crear saldo](../../documentacio/04-casos-us/UC-029/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-029.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-029a · Aplicar compensació](../../documentacio/04-casos-us/UC-029a/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-029a.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-030 · Anul·lar registre improcedent](../../documentacio/04-casos-us/UC-030/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-030.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-031 · Subsanar registre](../../documentacio/04-casos-us/UC-031/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-031.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-032 · Marcar o desmarcar factura electrònica](../../documentacio/04-casos-us/UC-032/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-032.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-033 · Desactivar URL de pagament](../../documentacio/04-casos-us/UC-033/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-033.md) | Fragments UML ja al dossier | TP-01 |
| [UC-034 · Consultar dashboard](../../documentacio/04-casos-us/UC-034/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-034.md) | Fragments UML ja al dossier | Només revisió parcial prèvia |
| [UC-035 · Consultar registre, cadena i estat AEAT](../../documentacio/04-casos-us/UC-035/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-035.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-036 · Generar/consultar PDF, QR o XML](../../documentacio/04-casos-us/UC-036/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-036.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-037 · Exportar període fiscal](../../documentacio/04-casos-us/UC-037/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-037.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-038 · Configurar SIF i certificat](../../documentacio/04-casos-us/UC-038/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-038.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-039 · Executar proves i go/no-go](../../documentacio/04-casos-us/UC-039/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-039.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-040 · Fer backup i restauració](../../documentacio/04-casos-us/UC-040/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-040.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-041 · Crear o editar entitat/responsable](../../documentacio/04-casos-us/UC-041/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-041.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-042 · Consultar/modificar alumne](../../documentacio/04-casos-us/UC-042/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-042.md) | Consolidar contracte local parcial | TP-04 |
| [UC-043 · Gestionar notificacions i recordatoris](../../documentacio/04-casos-us/UC-043/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-043.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-044 · Consultar i mantenir `fact_rels` i origen legacy](../../documentacio/04-casos-us/UC-044/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-044.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-045 · Activar auditor temporal](../../documentacio/04-casos-us/UC-045/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-045.md) | Requisits/disseny: reconciliar | TP-03 |
| [UC-046 · Activar versió i declaració responsable](../../documentacio/04-casos-us/UC-046/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-046.md) | Fragments UML ja al dossier | TP-08 |
| [UC-047 · Sincronitzar l'estat mínim cap al llegat després del commit SIF](../../documentacio/04-casos-us/UC-047/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-047.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-048 · Crear o consultar una proforma no fiscal](../../documentacio/04-casos-us/UC-048/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-048.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-049 · Enviar factura, document o avis per correu](../../documentacio/04-casos-us/UC-049/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-049.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-050 · Crear, consultar, desactivar o caducar un enllaç de pagament](../../documentacio/04-casos-us/UC-050/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-050.md) | Fragments UML ja al dossier | TP-01 |
| [UC-051 · Tractar callback Redsys denegat, tardà, duplicat o contradictori](../../documentacio/04-casos-us/UC-051/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-051.md) | Fragments UML ja al dossier | TP-02 |
| [UC-052 · Operar la cua Redsys](../../documentacio/04-casos-us/UC-052/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-052.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-053 · Detectar i resoldre divergències SIF-llegat](../../documentacio/04-casos-us/UC-053/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-053.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-054 · Operar la cua fiscal i tractar la resposta AEAT](../../documentacio/04-casos-us/UC-054/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-054.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-055 · Generar, reintentar i custodiar documents fiscals](../../documentacio/04-casos-us/UC-055/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-056 · Cercar i assignar un cobrament](../../documentacio/04-casos-us/UC-056/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-056.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-057 · Mantenir i optimitzar la BD SIF](../../documentacio/04-casos-us/UC-057/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-057.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-058 · Gestionar l'outbox de notificacions](../../documentacio/04-casos-us/UC-058/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-058.md) | Fragments UML ja al dossier | TP-07 |
| [UC-059 · Concedir, caducar i revocar accés auditor](../../documentacio/04-casos-us/UC-059/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-059.md) | Requisits/disseny: reconciliar | TP-03 |
| [UC-060 · Monitorar salut, cues, documents, backups i versió activa](../../documentacio/04-casos-us/UC-060/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-060.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-061 · Consultar un import pendent i obtenir un enllaç de pagament](../../documentacio/04-casos-us/UC-061/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-061.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-062 · Iniciar factura o cobrament des de la intranet](../../documentacio/04-casos-us/UC-062/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-062.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-063 · Crear la intenció Redsys des de l'ecommerce](../../documentacio/04-casos-us/UC-063/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-063.md) | Consolidar contracte local parcial | TP-05 |
| [UC-064 · Reconciliar la candidata amb el codi actual](../../documentacio/04-casos-us/UC-064/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-064.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-065 · Presentar una factura o rebut de col·laborador](../../documentacio/04-casos-us/UC-065/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-065.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-066 · Consultar i gestionar cobraments d'un col·laborador](../../documentacio/04-casos-us/UC-066/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-066.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-067 · Externalitzar i rotar secrets de pagament](../../documentacio/04-casos-us/UC-067/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-067.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-068 · Retirar callbacks i escriptures fiscals llegades](../../documentacio/04-casos-us/UC-068/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-068.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-069 · Confirmar i congelar dades fiscals](../../documentacio/04-casos-us/UC-069/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-069.md) | Dossier parcial ja contrastat | Només revisió parcial prèvia |
| [UC-070 · Modificar dades mestres després d'emetre](../../documentacio/04-casos-us/UC-070/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-070.md) | Requisits/disseny: reconciliar | TP-09 |
| [UC-071 · Registrar un canvi de curs complet](../../documentacio/04-casos-us/UC-071/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-071.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-072 · Registrar baixa i decisió econòmica](../../documentacio/04-casos-us/UC-072/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-072.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-073 · Documentar un ajust, descompte o despesa](../../documentacio/04-casos-us/UC-073/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-073.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-074 · Classificar una correcció fiscal](../../documentacio/04-casos-us/UC-074/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-074.md) | Fragments UML ja al dossier | TP-09 |
| [UC-075 · Crear un registre d'anul·lació](../../documentacio/04-casos-us/UC-075/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-075.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-076 · Crear un registre de subsanació](../../documentacio/04-casos-us/UC-076/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-076.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-077 · Operar enviament AEAT, retry i dead-letter](../../documentacio/04-casos-us/UC-077/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-077.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-078 · Generar i custodiar PDF, QR i XML](../../documentacio/04-casos-us/UC-078/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-078.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-079 · Enviar una comunicació fiscal auditable](../../documentacio/04-casos-us/UC-079/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-079.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-080 · Servir i registrar accés a document fiscal](../../documentacio/04-casos-us/UC-080/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-080.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-081 · Gestionar el cicle complet d'una incidència](../../documentacio/04-casos-us/UC-081/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-081.md) | Consolidar contracte local parcial | TP-06 |
| [UC-082 · Reconciliar SIF amb la BD llegada](../../documentacio/04-casos-us/UC-082/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-082.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-083 · Registrar i activar versió i declaració](../../documentacio/04-casos-us/UC-083/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-083.md) | Fragments UML ja al dossier | TP-08 |
| [UC-084 · Crear un paquet fiscal d'auditoria](../../documentacio/04-casos-us/UC-084/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-084.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-085 · Executar backup, restauració i reconciliació](../../documentacio/04-casos-us/UC-085/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-085.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-086 · Auditar qualsevol acció sobre un pagament](../../documentacio/04-casos-us/UC-086/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-086.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-087 · Validar receptor estranger o amb dades fiscals incompletes](../../documentacio/04-casos-us/UC-087/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-087.md) | Dossier parcial ja contrastat | TP-09 |
| [UC-088 · Decidir agrupació i línies d'una factura multiconcepte](../../documentacio/04-casos-us/UC-088/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-088.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-089 · Canviar concepte després del cobrament o emissió](../../documentacio/04-casos-us/UC-089/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-089.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-090 · Resoldre un descompte validat després de la compra](../../documentacio/04-casos-us/UC-090/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-090.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-091 · Aplicar descompte de grup per trams](../../documentacio/04-casos-us/UC-091/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-091.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-092 · Registrar venda manual des d'intranet o telèfon](../../documentacio/04-casos-us/UC-092/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-092.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-093 · Canviar el receptor fiscal sol·licitat després d'una compra particular](../../documentacio/04-casos-us/UC-093/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-093.md) | Requisits/disseny: reconciliar | TP-09 |
| [UC-094 · Ajustar manualment l'import a pagar amb justificació](../../documentacio/04-casos-us/UC-094/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-094.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-095 · Gestionar estat acadèmic amb deute pendent](../../documentacio/04-casos-us/UC-095/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-095.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-096 · Concedir una pròrroga de pagament fins a la segona setmana](../../documentacio/04-casos-us/UC-096/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-096.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-097 · Consultar històric barrejat Associació/SL](../../documentacio/04-casos-us/UC-097/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-097.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-098 · Classificar el circuit fiscal de botiga de llibres/SL](../../documentacio/04-casos-us/UC-098/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-098.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-099 · Limitar la intranet de tutors a un circuit no fiscal](../../documentacio/04-casos-us/UC-099/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-099.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-100 · Registrar una operació informativa o no facturable](../../documentacio/04-casos-us/UC-100/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-100.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-101 · Operar domini, TLS i separació d'entorns de `pay.prisma.cat`](../../documentacio/04-casos-us/UC-101/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-101.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-102 · Autoritzar l'accés de l'alumne sense rol d'intranet](../../documentacio/04-casos-us/UC-102/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-102.md) | Consolidar contracte local parcial | TP-03 |
| [UC-103 · Delegar anul·lació o canvi de pagament web al SIF](../../documentacio/04-casos-us/UC-103/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-103.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-104 · Gestionar un excés de cobrament](../../documentacio/04-casos-us/UC-104/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-104.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-105 · Reassignar o repartir un pagament](../../documentacio/04-casos-us/UC-105/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-105.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-106 · Crear una reserva o inscripció abans del pagament](../../documentacio/04-casos-us/UC-106/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-106.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-107 · Detectar una inscripció duplicada i evitar efectes econòmics dobles](../../documentacio/04-casos-us/UC-107/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-107.md) | Requisits/disseny: reconciliar | TP-12 |
| [UC-108 · Registrar un tastet o repte gratuït com a operació no facturable](../../documentacio/04-casos-us/UC-108/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-108.md) | Consolidar contracte local parcial | TP-12 |
| [UC-109 · Registrar una inscripció a curs subvencionat sense cobrament individual](../../documentacio/04-casos-us/UC-109/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-109.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-110 · Gestionar el descompte d'amics amb dues inscripcions i un pagador](../../documentacio/04-casos-us/UC-110/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-110.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-111 · Validar docent novell i generar un dret de descompte futur](../../documentacio/04-casos-us/UC-111/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-111.md) | Consolidar contracte local parcial | TP-10 |
| [UC-112 · Congelar preu, descompte, places i classificació fiscal abans del TPV](../../documentacio/04-casos-us/UC-112/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-112.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-113 · Importar o crear inscripcions manualment o en lot sense inventar cobrament](../../documentacio/04-casos-us/UC-113/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-113.md) | Requisits/disseny: reconciliar | TP-12 |
| [UC-114 · Versionar canvis de producte o edició amb operacions obertes](../../documentacio/04-casos-us/UC-114/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-114.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-115 · Reservar i alliberar places amb aforament, caducitat i concurrència](../../documentacio/04-casos-us/UC-115/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-115.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-116 · Custodiar i revisar evidències sensibles de descompte](../../documentacio/04-casos-us/UC-116/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-116.md) | Consolidar contracte local parcial | TP-10 |
| [UC-117 · Gestionar el cicle de vida d'un codi promocional o dret futur](../../documentacio/04-casos-us/UC-117/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-118 · Gestionar un grup abans d'emetre o cobrar](../../documentacio/04-casos-us/UC-118/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-118.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-119 · Gestionar el cicle complet d'un regal o codi de bescanvi](../../documentacio/04-casos-us/UC-119/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-119.md) | Fragments UML ja al dossier | TP-11 |
| [UC-120 · Tramitar una sol·licitud de canvi de dades personals i la seva propagació](../../documentacio/04-casos-us/UC-120/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-120.md) | Consolidar contracte local parcial | TP-04 |
| [UC-121 · Repreuar o renovar una reserva caducada abans del pagament](../../documentacio/04-casos-us/UC-121/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-121.md) | Fragments UML ja al dossier | TP-01, TP-02 |
| [UC-122 · Gestionar la composició d'un pack i la indisponibilitat d'un component](../../documentacio/04-casos-us/UC-122/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-122.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-123 · Generar i lliurar una factura electrònica en format i canal acordats](../../documentacio/04-casos-us/UC-123/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-123.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-124 · Reconciliar accés acadèmic i certificat amb baixa, deute i pagador de grup](../../documentacio/04-casos-us/UC-124/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-124.md) | Consolidar contracte local parcial | Només revisió parcial prèvia |
| [UC-125 · Gestionar consentiment de comunicacions separat de la inscripció](../../documentacio/04-casos-us/UC-125/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-125.md) | Requisits/disseny: reconciliar | TP-12 |
| [UC-126 · Resoldre identitat i dades de contacte en conflicte entre sistemes](../../documentacio/04-casos-us/UC-126/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-126.md) | Requisits/disseny: reconciliar | TP-04 |
| [UC-127 · Canviar l'estat d'una edició i resoldre totes les operacions afectades](../../documentacio/04-casos-us/UC-127/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-127.md) | Requisits/disseny: reconciliar | Només revisió parcial prèvia |
| [UC-128 · Validar i normalitzar adreça, codi postal i població abans de congelar dades fiscals](../../documentacio/04-casos-us/UC-128/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-128.md) | Dossier parcial ja contrastat | Només revisió parcial prèvia |
| [UC-129 · Reconciliar inscripcions, usuaris, cursos i matrícules entre Prisma i Moodle](../../documentacio/04-casos-us/UC-129/README.md) | [Fitxa](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-129.md) | Requisits/disseny: reconciliar | TP-12 |

## 6. Dependències i verificació

Consulta remota de PR **obertes** (16/10/2026), màxim 12 resultats ordenats per actualització, filtre UC-107/111/020, intents o UC-129. És una selecció incompleta de metadades; no s’han auditat els diffs, CI, integració o desplegament. No atribuir-ne el codi al tall local:

- [#967 · fix(UC-020d): revalidar titular i preu sota lock abans de CLAIM](https://github.com/orgmeriemprismacat-del/verifactu/pull/967).
- [#1000 · fix/test/docs(UC-020a): forçar validació CJ al POST amb pricing OFF (sobre #990)](https://github.com/orgmeriemprismacat-del/verifactu/pull/1000).
- [#978 · feat(UC-020c): snapshot temporal immutable WEB → PAY/SIF amb proves i gates tancats](https://github.com/orgmeriemprismacat-del/verifactu/pull/978).
- [#983 · docs(UC-107): rectificar estat després de #937/#900 i conservar proves finals diferides](https://github.com/orgmeriemprismacat-del/verifactu/pull/983).
- [#990 · feat(UC-107): altes sense duplicats, rebuts privats i coordinació PACK/GRUP](https://github.com/orgmeriemprismacat-del/verifactu/pull/990).
- [#930 · feat(UC-044): consulta i manteniment auditat del pont WEB amb recuperació](https://github.com/orgmeriemprismacat-del/verifactu/pull/930).
- [#954 · fix(UC-015): connectar invitacions gp2 al PAY privat amb cutover inactiu](https://github.com/orgmeriemprismacat-del/verifactu/pull/954).
- [#973 · fix(UC-020b): contenir alta sensible i protegir consulta fiscal FULL](https://github.com/orgmeriemprismacat-del/verifactu/pull/973).
- [#1004 · feat(UC-019): consolidar secretaria, comunicació i accés segur al checkout](https://github.com/orgmeriemprismacat-del/verifactu/pull/1004).
- [#927 · fix/docs(UC-086): acotar events i diagnosticar traces de pagament incompletes (NO-GO)](https://github.com/orgmeriemprismacat-del/verifactu/pull/927).
- [#1002 · fix(UC-016): validar SOURCE_ID incremental de GRUP al checkout WEB](https://github.com/orgmeriemprismacat-del/verifactu/pull/1002).
- [#958 · feat(UC-116): custòdia privada i estat READY idempotent (lot 2, NO-GO)](https://github.com/orgmeriemprismacat-del/verifactu/pull/958).

**Evidència:** [inventari, hashes, canvis i límits](triage-documentacio-pendent-142-uc-2026-10-16.json). Resultats documentals de verificació al JSON. Cap prova de negoci reexecutada; HTTP/MySQL, visualització detallada dels altres 129 casos i entorn continuen fora del que acredita aquest triatge. Les proves antigues es consulten a les evidències del seu tall.

**Governança:** [Protocol UC](../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Registre de decisions](../../00-control/01-governanca/registre-decisions.md). DOCUMENTAT parcial; verificació estàtica acotada; DESPLEGAT no acreditat. Canvis locals, sense push, merge, moviment massiu ni canvi de codi de negoci.
