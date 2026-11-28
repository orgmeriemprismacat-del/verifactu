# UC-018 — alta provisional i recuperació

Seguiment #722 / #1916. Tall de codi: recuperació del POST exacte en la mateixa pàgina i guard SIF de candidats ambigus. No és autorització de desplegament.

## Estat persistent i frontera de confirmació

L'INSERT WEB és necessari perquè el SIF resolgui el titular i l'edició a partir d'una ID_INSC compromesa. No implica consum. No s'ha de canviar el significat de `regal.USAT` ni afegir un segon marcador lliure a OBSERVACIONS.

- PROVISIONAL: fila CURS REGAL amb codi coincident i USAT nul/zero; pot correspondre a SIF sense operació, RESERVED o CONSUMED amb reconciliació pendent. No inferir el resultat econòmic a partir del WEB.
- RECONCILED: USAT coincideix amb ID_INSC; en el flux SIF cal contrastar també el dret CONSUMED, la destinació i els moviments autoritatius. Els registres històrics no acreditats no es transformen automàticament.
- REVIEW: múltiples candidats, referència contradictòria, manca de proves, estat remot incert o edició no elegible. No esborrem matrícula, no alliberem regal ni inventem un pagament.
- L'outbox SMTP és un efecte separat. No enviar manualment a partir d'un error ambigu.

## Inventari WEB de candidats (només lectura, ús privat)

```sql
SELECT r.ID AS gift_id, COUNT(i.ID) AS candidates,
       CASE WHEN COUNT(i.ID) = 1 THEN MIN(i.ID) ELSE NULL END AS enrollment_id,
       CASE
         WHEN COUNT(i.ID) <> 1 THEN 'REVIEW'
         WHEN SUM(CASE WHEN i.A_PAGAR = 0
                      AND i.FACTURA_RELACIONADA <=> r.FACT_REL
                      AND i.OBSERVACIONS LIKE '%CURS REGAL%'
                      THEN 1 ELSE 0 END) <> 1 THEN 'REVIEW'
         ELSE 'PROVISIONAL_REQUIRES_SIF_CHECK'
       END AS status
FROM regal r
JOIN inscripcions i ON i.pag_observacions = r.CODI
WHERE (r.USAT IS NULL OR r.USAT = 0)
GROUP BY r.ID
ORDER BY r.ID;
```

La consulta no mostra codis, DNI, correus ni noms. No prova titularitat, vigència o consum. Contrastar cadascun dels candidats amb el SIF abans de qualsevol actuació. No executar updates ni backfill massiu.

## Recuperació

1. Amb la pàgina encara oberta, un resultat ambigu conserva el POST exacte en memòria. El botó original demana confirmació per recuperar la mateixa sol·licitud; no refà comprovacions acadèmiques prèvies, no usa camps editats i no crea una altra via d'escriptura. El servidor torna a validar el contracte.
2. En tancar/recarregar la pàgina no es conserva PII en localStorage, sessionStorage o URL. La recuperació operativa exigeix verificar titularitat i identificar la mateixa matrícula; no reobrir un regal usat a partir del codi sol. El servei HMAC existent `/api/gifts/redemption/redeem.php` permet repetir ID_INSC i codi ja acreditats des d'un client de confiança. Reutilitza stager, consum, reconciliació i outbox. No és un endpoint públic d'autoservei.
3. Per a una matrícula sense operació SIF, verificar elegibilitat i vigència abans d'autoritzar reexecució; per a un dret ja consumit, comprovar exactament la destinació original. Si l'estat no es pot acreditar, REVIEW i Secretaria.

## Pendents de tancament

- Inventariar i adaptar consumidors acadèmics WEB/INTRA/Moodle (llistats, exportacions, alta a Moodle, certificació i correus) perquè no tractin una alta provisional com una matrícula definitiva. No es pot declarar aquesta barrera completada només per distingir USAT.
- Recuperació privada des d'Intranet amb permís, titularitat i auditoria; no obrir accés per ID o codi sol. Coordinar #2042 per resguard amb token caducat.
- QA aparcat: error abans del commit, després del commit, després de RESERVE, després de CONSUME, després de CAS USAT, pèrdua del cos de resposta, doble pestanya, canvi de dades, candidats múltiples, regal caducat, SMTP ambigu, recàrrega i caducitat de token. Verificar WEB/PAY i MySQL8 en DEV/PRE. No modificar flags, DDL, producció ni GitHub Actions en aquest tall.


## Continuació 2026-11-28 — PR #2081

Implementació candidata, sense desplegament ni QA executada. La decisió d'autorització de rols i activació queda pendent; no s'han canviat les configuracions d'entorn.

### Reentrada segura
- ISSUED/ACTIVE: tornar a validar l'edició i la destinació abans del consum. RESERVED: exigir operació amb clau de bescanvi i origen INSCRIPCIO/id coincident. CONSUMED: reproducció de l'operació original, sense crear un segon moviment. Codi de regal inequívoc.
- Recuperador CLI existent: consulta per defecte; l'escriptura exigeix `--apply`, flag `SIF_GIFT_REDEMPTION_RECOVERY_CLI_ENABLED=1` i DEV/TEST/PRE. Canvi deliberat del contracte anterior: revisar qualsevol invocació operativa abans de desplegar. L'ACK comprova la reconciliació i els sis registres outbox; no envia SMTP.

### Gestió privada
- Pantalla Gestió de regals DEV: consulta amb gift_id + enrollment_id; verificació manual de titularitat per l'operador autoritzat, confirmació explícita i reconsulta en cas de resposta ambigua. No és una acreditació automàtica de la identitat ni una recuperació pública.
- Ruta HMAC existent amb accions inspect_recovery / recover_redemption, grant dedicat INTRANET_GIFT_REDEMPTION_RECOVERY_GRANTED i auditoria REQUESTED/SUCCESS/REVIEW. Reutilitza el mateix orquestrador i els sis elements de notificació. No es revela el codi al navegador.
- Flags nous OFF per defecte: INTRA_GIFT_REDEMPTION_RECOVERY_ENABLED, SIF_GIFT_REDEMPTION_RECOVERY_ENABLED. Llistes explícites de rols numèrics: INTRA_GIFT_REDEMPTION_RECOVERY_ROLES i SIF_GIFT_REDEMPTION_RECOVERY_ROLES. Cal també permís d'escriptura de la ruta i les proteccions de sessió/CSRF existents. No s'han assignat rols ni modificat secrets. SIF restringit a DEV/PRE; interfície candidata només DEV, segons la frontera existent. La credencial HMAC compartida no es presenta com una segregació criptogràfica nova.
- Cap reenviament SMTP directe: la recuperació crea/reutilitza registres outbox, però cal acreditar la seva expedició amb el transport autoritzat UC-018. No reemet resguards amb token caducat (#2042).

### Barrera acadèmica parcial
- Els quatre SQL dels adaptadors modernitzats UC-106/107 (ExistingCoursePaymentAccess i Uc106VerifiedCampusAccess) exclouen els CURS REGAL sense correspondència exacta de CODI, USAT = ID_INSC, import zero i FACT_REL coherent. Miralls WEB/PAY i SHA256 del manifest actualitzats. No equival a consultar l'estat econòmic autoritatiu SIF a cada lectura; els històrics contradictoris requereixen revisió.
- Pendent adaptar els consumidors legacy, inclosos Intranet.php i IntranetProva.php: IniciPujadaInsc_vella, exPujadaAO, IniciPujarAO_vella, IniciPujarGTAF_vella, cnsInfoAlumnesCertif i variants, buscarInfoCert, updPujadaInsc, updPujadaAO i escriptures de certificació. Els mètodes pujar_Inscripcions i pujar_AO poden generar CSV després d'un UPDATE sense comprovar files afectades: el bloqueig ha d'impedir també l'exportació. Revisar llistats i correus acadèmics; preservar consulta administrativa per recuperació. Revisar sessions serialitzades i consultes dinàmiques. No s'han editat ni promocionat original/ ni codi-drive/.
- Aquesta continuació no tanca la barrera acadèmica global: cal inventariar les rutes realment desplegades de Moodle, exportació i certificació abans d'activar.

### Acceptació pendent (no executada)
- Permís de PDF sense permís de recuperació, ACL buida, CSRF absent, entorn no autoritzat, parella ID incorrecta, confirmació absent, doble clic, resultat incert i reconsulta.
- ISSUED/ACTIVE amb edició caducada; RESERVED amb operació diferent; CONSUMED amb USAT pendent o ja reconciliat; candidats ambigus i relació fiscal contradictòria. Comprovar que no apareix una segona factura, cobrament o moviment de consum.
- Matrícula ordinària inalterada; CURS REGAL provisional exclòs dels quatre accessos; reconciliat admès només amb correspondència coherent; WEB/PAY manifest i fixtures SQL.
- CLI sense --apply no modifica dades; --apply sense flag denegat; outbox de sis registres sense duplicació ni lliurament SMTP implícit.
- Revisió de regressions PHP/JS/MySQL8, fixtures, CI i QA DEV/PRE aparcades per instrucció de projecte. Sense DDL, activació de flags o merge.

## Incidència: Secretaria modifica la matrícula després d’un intent

Petició de correcció 28/11/2026. Complement de #2081, #722 i #2036. No relaxar el guard del writer públic: un POST antic divergent no pot actualitzar la matrícula, recuperar un token de lectura ni generar correus. No distingir públicament quins camps han canviat. El 409 és revisió, no motiu per crear una altra matrícula. Secretaria verifica titularitat a Intranet i torna a consultar la mateixa parella ID regal/ID matrícula; el SIF treballa amb dades compromeses actuals i manté els invariants econòmics.

La consulta privada genera un HMAC amb propòsit dedicat, vinculat a actor, rol, parella, dades personals/acadèmiques/econòmiques llegides i context SIF. Vigència tècnica de 600 s (proposta tècnica, no caducitat comercial). No inclou dades personals en clar, no es registra ni es desa al navegador. El recover exigeix el token i refà la consulta; una diferència, expiració o canvi d’actor retorna 409 abans d’invocar l’orquestrador i exigeix nova consulta i confirmació. El token no substitueix ACL, CSRF, HMAC intern ni confirmació. Sense secrets nous. El canvi de document, destí o vinculació econòmica que contradigui l’operació ja reservada/consumida continua en REVIEW; no reassignar el dret. Si el correu ha canviat i l’outbox original no concorda, no substituir destinatari ni reenviar automàticament; reconciliació #2036. 

Límits: la comprovació és optimista i no bloqueja escriptures legacy de Secretaria després de la relectura i durant l’orquestració entre dues BD; cal coordinar el mutex/versionat transversal de les escriptures administratives abans de declarar garantia global de concurrència. Coordinar també els camps UC087 quan s’integri la seva branca. Proves de recuperació amb nom/telèfon/correu/edició/DNI modificats, canvi d’estat SIF, expiració, actor diferent, mateixa versió, i no invocació d’orquestrador en conflicte: pendents d’execució. No s'han modificat DDL, flags, rols, SMTP, ni main.

### Bloqueig del reintent públic
Després d'un resultat ambigu i d'un 409/422 del mateix POST congelat, s'elimina el payload personal en memòria i es conserva únicament la barrera de revisió en la vista actual. El botó no reenvia ni torna a fer prechecks. Un 503/error de xarxa conserva la sol·licitud exacta, mentre que un 409 inicial manté el missatge genèric per no crear un oracle de matrícula. La recàrrega o una nova sessió no són una barrera persistent: el servidor segueix impedint la mutació/reutilització contradictòria. Miralls WEB/PAY idèntics i hash del manifest recalculat, sintaxi JS compilada amb V8; no QA de navegador ni PHP/MySQL executada. Cal reconciliar el cache-busting de l'asset amb les altres branques REGAL.
