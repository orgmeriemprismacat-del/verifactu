# #2023 — Candidata d'editor d'identitat acadèmica a INTRA DEV

**Estat: previsualització IMPLEMENTADA EN BRANCA / NO PROVADA / NO DESPLEGADA. Desament i auditoria durable NO IMPLEMENTATS.** Base: #1956 a `970a388283a1f7f3be168612889704bcf5f033c7`. Depèn de reconciliar #2099 amb main, #1764 i #1314. No GO. La petició de continuar implementant no autoritza DDL ni activar l'editor. DEC-INTRA-DEV-CONSULTA-ALUMNE-DETALL-2026-11-20-01 i DEC-PAY-ACCESS-OTP-2026-11-14-01; proposta DEC-PROP-INTRA-IDENTITAT-PAY-2026-11-28-01 encara pendent de concreció tècnica.

## Codi candidat

- Botó separat «Revisar DNI i correu» a fitxa general (darrera matrícula amb desempat ID) i modal (matrícula exacta), disponible només amb el flag candidat INTRA_ACADEMIC_IDENTITY_PREVIEW_ENABLED=1 en DEV; no s'ha activat. No integra DNI/CORREU al writer genèric.
- POST identity_fields i identity_preview, READ+WRITE, CSRF, mateix origen, identificador i DNI, petició estricta. Retorn JSON sense cache. Motius obligatoris per revisar, no persistits. La previsualització consulta web_dev, valida capacitat física DNI/CORREU i exigeix les columnes documentals de UC087. Tipus i país de la fila són de lectura; si no consten, no s'inventa classificació i no es pot previsualitzar un canvi de número. Correu compartit no significa duplicitat.
- Validador candidat amb control DNI/NIE, preservació de barra i format documental estranger, límit real i correu vàlid. No es modifica el tipus/país; el catàleg complet de països i la reutilització del contracte canònic UC087 s'han de reconciliar abans d'autoritzar escriptura. No acredita autenticitat.
- Conflictes de número destí, altres matrícules agrupades pel DNI actual, tipus no individual i IDPAG compartit/inconsistent. La coincidència de número entre documents de diferents països o tipus es manté com a conflicte (#1314), mai fusió automàtica. No es retorna informació d'altres persones. És un diagnòstic de WEB, no prova que no existeixin altres relacions SIF.
- La previsualització comprova valors previs exactes i actualitat de la fitxa; descarta respostes obsoletes en navegar, tancar o canviar de matrícula. **No és una comprovació atòmica de desament.** Retorna sempre can_save=false; no existeix identity_save ni una ruta alternativa. Les dades personals habituals conserven el seu flux.
- Proves pures preparades (18 comprovacions), contractes estàtics adaptats i preflight actualitzat; no executats PHP/JS/Actions/HTTP/MySQL.

## Protocol de desament i auditoria proposat (pendent d'implementar)

1. Operació durable a PAY/SIF amb UUID, ID matrícula i abast obtingut del servidor, actor autenticat, motiu sota ACL, revisió esperada i HMAC dels valors antics/nous (secret separat de logs). Registre append-only d'esdeveniments: REQUESTED, BLOCKED, WEB_APPLIED, RECONCILED, CONFLICT, UNCERTAIN. Correlació idempotent i historial privat; no guardar OTP, tokens, document ni correu en logs. Si cal custòdia de snapshots recuperables, acordar xifrat/retenció i permisos. No anunciar un canvi complet fins confirmació.
2. Adquirir bloqueig sobre l'abast i crear registre durable abans de l'escriptura. PAY ha de comprovar bloqueig/revisió en els punts de consulta fiscal i creació d'intents; conservar callbacks legítims. Revisar els intents pendents i coordinar pagador alternatiu, PACK/GRUP, altres canals. No usar REVOKE genèric per canviar el correu acadèmic. El guard candidat #2099 no implementa per si sol la saga ni protegeix accions que ja han passat el guard.
3. Validar de nou identitat exacta, tipus/país, última matrícula si general, revisió i absència de conflictes amb writers concurrents; obtenir prova del motor, locks i índexs. UPDATE d'una fila amb condicions de concurrència; no fer UPDATE de totes les matrícules. El trigger proposat #2099 incrementaria la revisió també amb un writer legacy; no resol DELETE+INSERT/REPLACE/restauració ni la identitat estable. Si no es pot garantir la condició de col·lisió sota el motor i els writers reals, rebutjar.
4. Si WEB és MyISAM, no presentar una transacció SIF+WEB com a atòmica. Si falla la resposta després de l'UPDATE, mantenir el bloqueig, llegir revisió i comparar amb l'intent durable, registrar resultat o UNCERTAIN i recuperar sense repetir efectes. No desbloquejar per timeout. Ni UPDATE fiscal, ni reassignació de saldos/promocions, ni canvi de USUARI, ni correus a tercers automàtics. Acordar tractament de l'històric, notes, certificats, notificacions i identificació de persona.
5. Només després de la conciliació, invalidar reptes/grants afectats i permetre nova verificació. Recarregar fitxa pel nou DNI vinculat a l'ID, no per una resposta AJAX antiga. No revertir el guard o reiniciar revisions mentre existeixin sessions antigues.

Aquest protocol és una proposta d'implementació, no una decisió fiscal ni un model SQL desplegable. L'auditoria durable i la mutació real requereixen encara contracte coordinat i implementació. L'issue #2023 ha de continuar obert.

## QA pendent

Històrics sense classificació, tipus/país coincidents amb número igual, DNI/NIE checksum, caràcters i capacitat real, correu compartit, ID de matrícula obsolet, permisos READ/WRITE/CSRF, canvi d'alumne amb AJAX en vol, PACK/GRUP, REGAL, pagador tercer, intents en curs, factura emesa, A→B→A, DDL, concurrència real de writers, fallada inter-BD, auditoria i recuperació. No activar ni desplegar fins acceptació.


## Confirmació del motor de les taules — 29/11/2026

La responsable del projecte confirma expressament el 29/11/2026: «totes les taules son innodb». Per tant, les referències anteriors a MyISAM descriuen únicament l'esquema històric i no el motor de les taules actuals. Es retira la migració de motor com a possible prerequisit de #2023; es manté InnoDB com a base del disseny i la comprovació defensiva a runtime. La confirmació de la responsable no equival a una inspecció SQL executada en aquesta sessió.

Es poden emprar transaccions locals, SELECT FOR UPDATE i rollback a WEB i SIF, amb connexions i límits transaccionals explícits. Això no converteix les dues connexions/BD en una transacció distribuïda: es manté el journal durable, la idempotència, la verificació de revisió i el bloqueig fins a reconciliació. No cal cap ALTER ENGINE. Continuen pendents el coordinador, els guards de relacions/intents, la conciliació terminal i QA. No s'autoritza cap DDL, flag ni desplegament amb aquesta confirmació.
