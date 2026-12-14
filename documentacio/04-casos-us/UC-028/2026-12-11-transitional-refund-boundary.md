# UC-028 · Fase transitòria · tall 11/12/2026

Referències: #1396 (QA d'entorn), #2177 (acord funcional), #2178 (reserva i devolucions pendents).

## Abast d'aquesta candidata

- Reutilitza el workflow de registre extern verificat de #1390.
- Nova restricció optativa, **OFF** per defecte: només nous REFUND amb prova liquidada Redsys o transferència i sense consum directe o intermedi de credit_balance ni compensació. No és un interruptor d'activació.
- Revalida la restricció en preview i confirm per a casos nous; no bloqueja la recuperació de moviments prèviament confirmats. Conserva evidència, titularitat, idempotència, journal, locks i origen canònic.
- No emet rectificatives ni executa cap devolució bancària. El codi existent registra fiscal_impact=NONE.
- Els orígens sense CHARGE/factura/lot SIF verificable continuen en revisió; no sintetitzar diners a partir de PAGAMENT.
- No s'ha modificat la política fiscal existent, ni flags efectius, ni s'ha desplegat.

## Pendents abans d'ús DEV

1. #2178: reservar l'import contra traspassos i altres retorns en transacció SIF; vincular la decisió/evidència al pendent i al seu origen. Confirmar REFUND i actualitzar pendent parcial/total dins la mateixa frontera; conservar cas en REVIEW si resultat incert.
2. Projectar PAGAMENT de WEB postcommit amb UUID_PAYMENT i journal idempotent; no restar per segona vegada amb ACK perdut. Conciliar errors i no repetir devolució.
3. Interfície Gestió contextual: mostrar inscripció/cobrament, import reservat, canal, data, referència i justificant privat verificat; no demanar referències tècniques si ja les proporciona el pendent. No substituir l'autoritat independent per dades de formulari.
4. Històrics sense lots canònics, titularitat compartida i traspàs indirecte (dependència #903): revisar/conciliar abans de mutar. No obviar la cobertura fiscal ni crear una segona R.
5. Validació PHP 8.5, MySQL real, dos operadors, reserva concurrent, Redsys manual verificat, transferència, recuperació i notificació postcommit. Proves noves de PDO simulat incorporades però no executades en aquest tall. No executar Actions ni desplegar.

**NO-GO operatiu** fins completar els punts anteriors; no autoritza activació ni tancament de #1396.

## Increment: contracte de projecció WEB

- `verifiedTransitionalProjectionPlan(caseId)` és un lector intern SIF dins transacció, que verifica journal COMPLETED, pagament confirmat, claims i procedència; rebutja crèdit directe/intermedi i compensació. Agrupa REFUND_EXIT per inscripció en cèntims i retorna UUID_PAYMENT + UUID_MOVEMENT ordenats per a recuperació determinista. No usa totals de factura com a import per inscripció.
- No està exposat a HTTP i no escriu PAGAMENT, ni crea un segon journal o reserva. El projector de #2177/#2178 haurà de provar la vinculació del pendent autoritzat i el consum únic durable per UUID_PAYMENT/inscripció, inclòs ACK perdut. Un cas COMPLETED preexistent no implica autorització per a la projecció transitòria; no aplicar històrics sense conciliació.
- Afegida regressió de relectura, prohibició de previsualitzacions i distribució en dues inscripcions. No executada. Continua NO-GO.

## 13/12 — Frontera amb FAC044 (#2181@007ee044)

- UC028 transitori exigeix decision_ref FAC044:<UUID>, accés can_manage, cas autoritzat/en tramitació/parcial i reserva suficient. Adquireix els mateixos locks per matrícula en ordre ascendent abans dels locks de fonts. Valida els lots exactes seleccionats (inclòs total agregat) en preview i confirm; incorpora versió i reserva al hash de proposta. Verifica procedència CONSUMES efectivament escrita contra selecció i reserva abans del commit. Un rebut preexistent sense journal COMPLETED queda en revisió; els COMPLETED continuen recuperables.
- Reutilitza les taules candidates de #2181, no crea schema ni un segon expedient. Si no existeixen les taules o la selecció FIFO no coincideix amb reserva, NO-GO. La reserva no es redueix en aquesta branca; la conciliació de #2181 segueix sent l'autoritat. Pendent validar l'ordre de locks conjunt i adaptar el selector a lots reservats quan FIFO no coincideixi; no activar abans d'assegurar conciliació i projecte WEB.
- Proves simulades de cas sense vincle, no autoritzat, lots insuficients i canvi de versió preparades, no executades. Cap activació ni retorn extern.

- Increment següent: selecció FIFO restringida als lots i imports reservats, sense llegir lots aliens per a l'atribució. El writer revalida la selecció aprovada per tram, i el guard comprova les arestes persistides. Si els lots reservats no cobreixen el retorn o no es poden provar, rollback/REVIEW. Regressió de lot reservat no FIFO preparada. La limitació FIFO del paràgraf anterior queda substituïda per aquest increment; compatibilitat de consumidors indirectes i QA encara pendents.

- Finestra postcommit: si el journal ja té COMPLETED per FAC044 però #2181 encara no ha vinculat el settlement, cap nou REFUND d'aquest expedient pot consumir la mateixa reserva. Reconsulta/recupera l'original, sense tornar a operar al banc. El lector `verifiedSettledTransitionalProjectionPlan()` és el contracte estricte proposat per al projector compartit #1986: exigeix el settlement únic amb mateix cas, UUID_PAYMENT i cèntims; no substitueix `verifiedTransitionalProjectionPlan()` previ al vincle de #2181. No aplica cap delta a WEB ni introdueix un journal paral·lel. El projector compartit haurà de garantir valor absolut o ACK durable a WEB i coherència amb altres escriptors. Regressions preparades per retorn no vinculat, vincle exacte i import incoherent; pendents de PHP/MySQL.

- Contracte contextual per #2181: acció privada `preview_pending_refund` al workflow/endpoint signat UC028. Inputs únics `pending_case_id` i `source_sha256` del justificant; deriva la referència FAC044 i localitza una única atestació importada amb èxit al journal d'ingrés, revalida el document privat i la reserva. No autoritza diners per una dada del navegador. La previsualització no registra el retorn; confirmació i recuperació existents. No modifica el formulari de #2181, no incorpora una nova ingesta/signatura ni presumeix autenticitat d'un fitxer només pel hash. Si no hi ha atestació o n'hi ha diverses, revisió. Regressió preparada, no executada. Cal acordar el productor d'atestacions operatiu, especialment hosting sense CLI; connectar el frontend al contracte amb permisos existents.

## 13/12 — Decisions aprovades i frontera de comunicació

- Gestió acredita retorn efectiu amb justificant i confirmació expressa de l'actor autenticat. Es manté l'atestació privada verificada, reserva exacta i confirmació del hash; l'alta/atestació operativa encara és pendent. No s'accepta un simple fitxer o estat pendent com a prova.
- Exclusivament avisos interns: FAC044 (#2181@e6b5db39) ja encola resguard de Gestió i safata interna en la transacció de conciliació parcial/total, i és propietari dels avisos d'incidència. UC028 retorna INTERNAL_HANDOFF (no significa enviat ni conciliat) i no encola el beneficiari, ni en confirmació/replay ni en recuperació explícita. El compositor existent revalida el mateix guard abans de transportar antics avisos. El vincle FAC044 manté la restricció encara que canviï el flag. La funcionalitat definitiva no vinculada a FAC044 es conserva fora del mode transitori.
- Històrics: conciliar el cobrament original acreditat amb #1986, sense CHARGE fictici. Si no hi ha origen canònic verificable, revisió sense mutació. Afegida regressió d'absència de CHARGE i regressió del handoff/replay/canvi de mode. Proves preparades, no executades; pendent productor d'evidència, conciliació històrica compartida, integració i QA. No merge ni desplegament.

## 13/12 — Ingestió privada candidata sense CLI (hosting FTP)

- L'adaptador `POST /api/payments/refund-evidence-import.php` accepta exclusivament `{ "evidence_id": "<SHA-256 canònic de l'atestació signada>" }`, amb HMAC existent, actor exacte autoritzat i rol d'escriptura. Només DEV/TEST en mode transitori, amb dos gates d'importació OFF per defecte. No és un endpoint de pujada pública ni un signador.
- Gestió/operador autoritzat pot preparar una parella `<id>.json` i `<id>.source` en staging privat via FTP, mode 0600, separat de custòdia. L'atestador autoritzat continua signant fora de PAY; cal proveir el procediment i la clau pública. No s'infereix liquidació d'un PDF ni d'un hash. La verificació de l'envelope, bytes, origen i exclusió de credit/compensació precedeix la publicació. El servei d'ingrés comparteix amb CLI el mateix import immutable i esdeveniment REFUND_EVIDENCE_IMPORTED; no crea diners. Reintent amb nova petició HMAC i mateix id després d'ACK incert. Mantenir staging fins confirmació i gestionar-lo fora del web.
- No s'ha modificat FAC044 ni el motor compartit. Pendent client servidor autoritzat, procediment real d'atestació de Gestió, provisionament de staging, proves HTTP/MySQL/PHP 8.5 i connexió conjunta. Cap flag, desplegament o migració executada.

- Tancada la via alternativa de `preview_refund` directe: tant el preview com el confirm de nous retorns transitoris exigeixen un únic esdeveniment REFUND_EVIDENCE_IMPORTED SUCCEEDED per digest i entorn, amb identitat exacta de l'atestació. Un fitxer privat sense ACK d'importació, o dues atestacions del mateix justificant, no autoritzen diners. La recuperació d'un COMPLETED no repeteix REFUND ni exigeix reimportació. Regressió preparada (sense import, identitat diferent i ambigüitat entre preview/confirm). PHP/MySQL/HTTP encara NO EXECUTAT.

- Un FAC044 nou o previsualitzat no pot confirmar-se amb la restricció transitòria OFF. La recuperació d'un COMPLETED continua fora d'aquesta barrera (sense nova mutació). Afegida regressió del canvi de mode entre preview/confirm. Proves preparades, no executades.

## 14/12 — Connexió amb FAC044 i serialització del justificant

- Contrast #2181@b1fdb86b: client servidor importStagedEvidence comprova exactament HTTP 200, VERIFIED_PRIVATE_SOURCE, evidence_id i creates_payment=false; previsualització contextual per digest i confirmació amb INTERNAL_HANDOFF coincideixen. No cal un segon client ni un segon gestor. Alinear INTRA_REFUND_INTAKE_ACTOR_DEV amb SIF_REFUND_EVIDENCE_HTTP_IMPORT_ACTOR i rol d'escriptura quan es provisioni (OFF ara).
- CLI i HTTP comparteixen el mateix lock per entorn+SHA-256 dels bytes, adquirit abans del BEGIN i mantingut fins després del COMMIT. Preview/confirm de nous retorns transitoris comparteixen aquest lock sota el lock preexistent del cas. Reimportació transitòria idèntica revalida custòdia sense segon event REFUND_EVIDENCE_IMPORTED; una altra atestació del mateix justificant es rebutja abans de publicar fitxers. Ambigüitat prèvia queda en REVIEW. Cap taula nova ni mutació econòmica en ingesta; recuperació COMPLETED no torna a gastar. Proves PDO simulades afegides per reimportació, atestació diferent i contenció. No acrediten concurrència MySQL real.
- #2182@2ce3d1d9 no publica encara conciliació històrica ni projector WEB. Es mantenen dependències sense duplicar-les. No activar ni desplegar.

- Ajust de compatibilitat MySQL: nom del lock inferior a 64 caràcters, i rol efectiu de l'importador al journal. El bloqueig d'un segon retorn parcial requereix settlement previ amb expedient FAC044, UUID_PAYMENT i cèntims exactes; una fila amb identificadors/import incoherents no allibera l'autorització. Proves de regressió preparades per ACK perdut de l'importació, conciliació anterior incorrecta i dos retorns parcials amb replay sense nou REFUND. La prova simula la conciliació de FAC044, no l'executa ni modifica la seva propietat.

### Evidència de revisió 14/12

- PHP CLI 8.4.24: `php -l` de RefundRegistrationReceiptClaim.php PASS, blob contrastat `99b39eab47f1d4d4a47ef9d5449cab68a6790a7c` (git hash-object idèntic). 17/17 comprovacions aïllades amb substituts SQL/PDO: nom determinista i <=64, separació d'entorn/digest, validació, contenció, release, prohibició de BEGIN previ, import absent/únic/ambigu. No és una execució de la suite del repositori ni de MySQL.
- Revisió de #2181@c6aef55d: els contractes de justificants/importació de b1fdb86b es mantenen; les novetats de resum alumne i excedents pertanyen a FAC044 i no es dupliquen. #2182@2ce3d1d9 segueix pendent d'històrics i projector. Les tres PR continuen DRAFT; no s'han fusionat.
- QA conjunta encara necessària: dos processos (import CLI/HTTP amb mateix digest, signatures diferents; confirmació amb lock ocupat i alliberament; ACK perdut de commit; retorns parcials consecutius amb settlement exacte); comprovar REQUESTED/terminal, només un import immutable i cap duplicat REFUND, i cap notificació al beneficiari. No utilitzar justificants reals ni activar SMTP/banc/AEAT durant QA. Proveir fonts i clau pública de Gestió fora de PAY; cap clau privada al servidor. Controls OFF i NO GO.

## 14/12 — Contracte amb projector #1986 disponible

- Contrast #2182@938596dd: TransitionalEnrollmentPaymentProjection::prepareRefund i recover consumeixen verifiedSettledTransitionalProjectionPlan; el projector és propietari de manifest, CAS, intent, ACK i actualització WEB. UC028 afegeix un productor candidat de baseline pre-REFUND: captura opcional per injecció exclusiva de servidor, reutilitza lockedIndividual, assertNoPending i assertBaselineLedger de #2182, exigeix transaccions separades i fence de tots els canals. Persisteix el mapa exacte ID/IDPAG/cèntims dins del mateix snapshot COMPLETED i commit del REFUND. No accepta imports del navegador, no captura després del registre i no inventa imports històrics.
- verifiedSettledTransitionalProjectionBaseline revalida journal, settlement i efectes i retorna només el baseline original. prepareSettledTransitionalProjection pren FLOW abans del journal, consumeix exclusivament aquesta prova i delega a prepareRefund de #2182; no escriu WEB ni crea un segon intent. COMPLETED antics sense baseline segueixen consultables però no poden projectar-se reconstruint l'import. Sense wiring de runtime: falta l'orquestrador que mantingui fence pre-REFUND fins al settlement/intenció durable i impedeixi que altres writers consumeixin durant aquest interval. No es pot activar per la sola presència de les classes. Cal revisar també ordre de locks CURS/FLOW/WEB i la discrepància de TIPUS_INSC I (lockedIndividual l'admet, recover de projector encara no). Es manté #2182 propietari de la correcció.
- Regressió preparada de normalització i de COMPLETED sense baseline; pendent execució conjunta de captura, persistència/rollback, preparació, recuperació i concurrència. Històrics, cobertura fiscal i fonts de Gestió continuen pendents. Cap flag, merge, migració o desplegament.

### Validació i coordinació 14/12

- PHP CLI 8.4.24: 14/14 comprovacions de normalització executades amb còpia exacta del fitxer `RefundRegistrationProjectionBaseline.php` blob `ef46723bab2a4b0440136d0e2ccc16fa16531a9d` i la versió inicial de `refund-projection-baseline-no-db.php` blob `1f3002b4ffb6a9f3a1ea3f789228d0f7cc5fa45a` de cca49dae; `git hash-object` coincident, lint dels dos fitxers PASS. Autoload mínim local amb el mètode cents original extret, no suite completa. Sense execució de capture, PDO/MySQL o projector real. Afegida regressió simulada de lectura de journal i mode explícit `--shared` per contrastar contracte pur amb checkout conjunt; encara pendent d'execució. 
- Coordinació #2182: `prepareRefund` i `recover` han de revalidar el baseline de `verifiedSettledTransitionalProjectionBaseline` (no confiar en baseline de caller/manifest sense comparar); `webRow` ha d'acceptar I de manera coherent amb lockedIndividual, i el fence compartit ha de cobrir també REFUND amb baseline pendent de settlement/intenció/ACK. Coordinació #2181: orquestració FAC044 conserva conciliació; si la preparació d'intenció falla després de COMMIT REFUND, recuperar pel mateix case_id, sense repetir REFUND ni crear settlement alternatiu. Cap canvi a les altres branques. NO GO fins proves reals.

- Actualització de QA: `--shared` PASS amb PHP CLI 8.4.24 sobre còpia exacta del test blob `ab96c3a310d46e0f5b6d5b9542b87ab7f488cc36` i la classe baseline ja contrastada. Blocs purs de `TransitionalEnrollmentPaymentProjection` de #2182@938596dd verificats FNV-1a 5276/2821359391 i 348/3303880627; plan, normalizeStored i disposition. Lint PASS del test i del bloc aïllat. 14 comprovacions base + contracte compartit (imports absoluts, manifest estable, APPLY/ALREADY_APPLIED/REVIEW). No checkout combinat complet ni proves de capture/settlement/prepareRefund/recover amb BD real; regressió PDO del journal encara no executada. Controls OFF.

### Coordinació actualitzada durant el mateix increment

- #2182@03b50b01 ja aporta `capturePreEffectBaseline` i unifica el marcador individual I a `webRow`. El productor UC028 delega ara la lectura sencera a aquest mètode (InnoDB, locks, pendents, identitat i ledger) i revalida la mateixa prova després del fence. Eliminada la lectura duplicada de WEB; dependència explícita sense fallback. La incompatibilitat I indicada abans queda resolta en aquesta branca compartida; manca QA conjunta i fence del gap REFUND/settlement/intenció. No s'ha fusionat cap branca.
