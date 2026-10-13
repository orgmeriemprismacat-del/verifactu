# Matriu reconciliada de les 142 UC

Tall: `5c9a822f812c1920b8d4e8e03aac16d19d013d76`. Fitxa = històrica; dossier = nombre de fitxers en la carpeta exacta; decisions = blocs amb menció literal UC (no nombre de decisions aprovades); fonts i tests = rutes referenciades presents al tall, no execució ni cobertura. PR = consultades expressament, no historial complet de PR. **Cap fila certifica implementació completa ni desplegament.**

| UC | Denominació | Fitxa | Dossier | Blocs decisió | Fonts | Tests referenciats | PR fusionades al tall | PR obertes consultades |
|---|---|---|---:|---:|---:|---:|---|---|
| UC-001 | Emetre o reutilitzar factura | Sí | 21 | 2 | 48 | 24 | — | — |
| UC-002 | Registrar pagament sobre factura | Sí | 13 | 8 | 39 | 18 | #657 | #543, #608 |
| UC-003 | Processar cobrament Redsys asíncron | Sí | 8 | 2 | 22 | 4 | — | — |
| UC-004 | Emetre factura abans de cobrar | Sí | 5 | 4 | 39 | 11 | — | #703, #696, #558 |
| UC-005 | Crear rectificativa | Sí | 15 | 7 | 48 | 15 | — | #608, #541 |
| UC-006 | Registrar devolució, saldo o compensació | Sí | 14 | 19 | 31 | 12 | #670, #757, #711, #742, #754 | #747, #543, #608, #541, #475 |
| UC-007 | Consultar factura, estat i document | Sí | 4 | 1 | 27 | 4 | — | #645, #558 |
| UC-008 | Gestionar incidència | Sí | 10 | 0 | 47 | 20 | #758 | — |
| UC-009 | Remetre registre a AEAT | Sí | 12 | 6 | 34 | 16 | — | #331, #541 |
| UC-010 | Gestionar configuració i versió | Sí | 10 | 1 | 21 | 6 | #760 | #320, #597 |
| UC-011 | Importar factura històrica | Sí | 3 | 0 | 12 | 0 | — | #474, #558 |
| UC-012 | Gestionar el cicle de morositat i reclamació | Sí | 11 | 7 | 25 | 11 | — | #393 |
| UC-013 | Orquestrar la doble facturació USOC | Sí | 7 | 1 | 32 | 10 | — | #223, #608 |
| UC-014 | Comprar curs normal per Redsys | Sí | 14 | 22 | 47 | 11 | #743, #756, #655 | #697, #753, #767, #761 |
| UC-014a | Comprar taller | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-014b | Comprar jornada | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-015 | Comprar pack | Sí | 5 | 6 | 18 | 5 | #757, #763 | — |
| UC-016 | Facturar grup | Sí | 7 | 5 | 32 | 8 | — | #234 |
| UC-016a | Afegir participant després d'emetre | Sí | 0 | 0 | 2 | 0 | — | #234 |
| UC-016b | Treure participant després d'emetre | Sí | 0 | 0 | 2 | 0 | #764 | #234 |
| UC-017 | Comprar regal | Sí | 0 | 0 | 7 | 1 | — | #761 |
| UC-018 | Bescanviar regal | Sí | 0 | 1 | 2 | 0 | — | — |
| UC-018a | Gestionar regal caducat o duplicat | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-019 | Validar afiliació USOC | Sí | 0 | 0 | 4 | 0 | — | #759, #637 |
| UC-019a | Facturar part de l'alumne USOC | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-019b | Facturar diferència a USOC | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-020 | Aplicar Alumne PrisMa | Sí | 8 | 6 | 24 | 2 | — | #637 |
| UC-020a | Validar Carnet Jove | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-020b | Aplicar descompte sensible | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-020c | Aplicar promoció temporal | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-020d | Aplicar codi promocional | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-021 | Empresa/responsable paga inscripcions | Sí | 0 | 7 | 6 | 0 | — | — |
| UC-022 | Registrar transferència | Sí | 0 | 0 | 4 | 0 | — | — |
| UC-023 | Registrar fracció | Sí | 9 | 15 | 14 | 7 | #655, #670 | — |
| UC-024 | Registrar cobrament de reclamació | Sí | 0 | 0 | 3 | 0 | — | #393 |
| UC-025 | Analitzar fitxer TPV | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-025a | Comprovar IDPAG duplicats | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-026 | Canviar de curs | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-027 | Donar de baixa | Sí | 4 | 0 | 10 | 4 | — | #234 |
| UC-028 | Registrar devolució | Sí | 0 | 1 | 2 | 0 | — | — |
| UC-029 | Crear saldo | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-029a | Aplicar compensació | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-030 | Anul·lar registre improcedent | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-031 | Subsanar registre | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-032 | Marcar o desmarcar factura electrònica | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-033 | Desactivar URL de pagament | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-034 | Consultar dashboard | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-035 | Consultar registre, cadena i estat AEAT | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-036 | Generar/consultar PDF, QR o XML | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-037 | Exportar període fiscal | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-038 | Configurar SIF i certificat | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-039 | Executar proves i go/no-go | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-040 | Fer backup i restauració | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-041 | Crear o editar entitat/responsable | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-042 | Consultar/modificar alumne | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-043 | Gestionar notificacions i recordatoris | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-044 | Consultar i mantenir `fact_rels` i origen legacy | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-045 | Activar auditor temporal | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-046 | Activar versió i declaració responsable | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-047 | Sincronitzar l'estat mínim cap al llegat després del commit SIF | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-048 | Crear o consultar una proforma no fiscal | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-049 | Enviar factura, document o avis per correu | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-050 | Crear, consultar, desactivar o caducar un enllaç de pagament | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-051 | Tractar callback Redsys denegat, tardà, duplicat o contradictori | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-052 | Operar la cua Redsys | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-053 | Detectar i resoldre divergències SIF-llegat | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-054 | Operar la cua fiscal i tractar la resposta AEAT | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-055 | Generar, reintentar i custodiar documents fiscals | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-056 | Cercar i assignar un cobrament | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-057 | Mantenir i optimitzar la BD SIF | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-058 | Gestionar l'outbox de notificacions | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-059 | Concedir, caducar i revocar accés auditor | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-060 | Monitorar salut, cues, documents, backups i versió activa | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-061 | Consultar un import pendent i obtenir un enllaç de pagament | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-062 | Iniciar factura o cobrament des de la intranet | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-063 | Crear la intenció Redsys des de l'ecommerce | Sí | 7 | 0 | 20 | 5 | — | — |
| UC-064 | Reconciliar la candidata amb el codi actual | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-065 | Presentar una factura o rebut de col·laborador | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-066 | Consultar i gestionar cobraments d'un col·laborador | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-067 | Externalitzar i rotar secrets de pagament | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-068 | Retirar callbacks i escriptures fiscals llegades | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-069 | Confirmar i congelar dades fiscals | Sí | 0 | 0 | 2 | 0 | — | #501 |
| UC-070 | Modificar dades mestres després d'emetre | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-071 | Registrar un canvi de curs complet | Sí | 0 | 0 | 4 | 0 | — | #475 |
| UC-072 | Registrar baixa i decisió econòmica | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-073 | Documentar un ajust, descompte o despesa | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-074 | Classificar una correcció fiscal | Sí | 0 | 7 | 3 | 0 | #764 | #234, #608, #541 |
| UC-075 | Crear un registre d'anul·lació | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-076 | Crear un registre de subsanació | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-077 | Operar enviament AEAT, retry i dead-letter | Sí | 0 | 1 | 2 | 0 | — | — |
| UC-078 | Generar i custodiar PDF, QR i XML | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-079 | Enviar una comunicació fiscal auditable | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-080 | Servir i registrar accés a document fiscal | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-081 | Gestionar el cicle complet d'una incidència | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-082 | Reconciliar SIF amb la BD llegada | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-083 | Registrar i activar versió i declaració | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-084 | Crear un paquet fiscal d'auditoria | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-085 | Executar backup, restauració i reconciliació | Sí | 0 | 0 | 2 | 0 | — | #320 |
| UC-086 | Auditar qualsevol acció sobre un pagament | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-087 | Validar receptor estranger o amb dades fiscals incompletes | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-088 | Decidir agrupació i línies d'una factura multiconcepte | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-089 | Canviar concepte després del cobrament o emissió | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-090 | Resoldre un descompte validat després de la compra | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-091 | Aplicar descompte de grup per trams | Sí | 0 | 0 | 2 | 0 | — | #234 |
| UC-092 | Registrar venda manual des d'intranet o telèfon | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-093 | Canviar el receptor fiscal sol·licitat després d'una compra particular | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-094 | Ajustar manualment l'import a pagar amb justificació | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-095 | Gestionar estat acadèmic amb deute pendent | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-096 | Concedir una pròrroga de pagament fins a la segona setmana | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-097 | Consultar històric barrejat Associació/SL | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-098 | Classificar el circuit fiscal de botiga de llibres/SL | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-099 | Limitar la intranet de tutors a un circuit no fiscal | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-100 | Registrar una operació informativa o no facturable | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-101 | Operar domini, TLS i separació d'entorns de `pay.prisma.cat` | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-102 | Autoritzar l'accés de l'alumne sense rol d'intranet | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-103 | Delegar anul·lació o canvi de pagament web al SIF | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-104 | Gestionar un excés de cobrament | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-105 | Reassignar o repartir un pagament | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-106 | Crear una reserva o inscripció abans del pagament | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-107 | Detectar una inscripció duplicada i evitar efectes econòmics dobles | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-108 | Registrar un tastet o repte gratuït com a operació no facturable | Sí | 18 | 10 | 29 | 14 | — | — |
| UC-109 | Registrar una inscripció a curs subvencionat sense cobrament individual | Sí | 0 | 0 | 2 | 0 | — | — |
| UC-110 | Gestionar el descompte d'amics amb dues inscripcions i un pagador | Sí | 0 | 1 | 2 | 0 | — | — |
| UC-111 | Validar docent novell i generar un dret de descompte futur | Sí | 10 | 0 | 118 | 29 | #762 | #390 |
| UC-112 | Congelar preu, descompte, places i classificació fiscal abans del TPV | Sí | 0 | 0 | 2 | 0 | — | #501 |
| UC-113 | Importar o crear inscripcions manualment o en lot sense inventar cobrament | Sí | 0 | 0 | 1 | 0 | — | — |
| UC-114 | Versionar canvis de producte o edició amb operacions obertes | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-115 | Reservar i alliberar places amb aforament, caducitat i concurrència | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-116 | Custodiar i revisar evidències sensibles de descompte | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-117 | Gestionar el cicle de vida d'un codi promocional o dret futur | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-118 | Gestionar un grup abans d'emetre o cobrar | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-119 | Gestionar el cicle complet d'un regal o codi de bescanvi | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-120 | Tramitar una sol·licitud de canvi de dades personals i la seva propagació | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-121 | Repreuar o renovar una reserva caducada abans del pagament | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-122 | Gestionar la composició d'un pack i la indisponibilitat d'un component | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-123 | Generar i lliurar una factura electrònica en format i canal acordats | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-124 | Reconciliar accés acadèmic i certificat amb baixa, deute i pagador de grup | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-125 | Gestionar consentiment de comunicacions separat de la inscripció | Sí | 0 | 8 | 3 | 0 | — | — |
| UC-126 | Resoldre identitat i dades de contacte en conflicte entre sistemes | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-127 | Canviar l'estat d'una edició i resoldre totes les operacions afectades | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-128 | Validar i normalitzar adreça, codi postal i població abans de congelar dades fiscals | Sí | 0 | 0 | 3 | 0 | — | — |
| UC-129 | Reconciliar inscripcions, usuaris, cursos i matrícules entre Prisma i Moodle | Sí | 0 | 0 | 3 | 0 | — | — |

El dossier compartit UC-015-016 s'indexa addicionalment a les dues UC al JSON. Variants amb sufix mantenen identitat pròpia encara que comparteixin implementació. Les relacions semàntiques i l'estat de cada prova s'han de completar en la revisió individual.
