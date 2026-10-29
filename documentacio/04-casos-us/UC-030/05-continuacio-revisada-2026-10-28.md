# UC-030 — Continuació revisada i tancament de desenvolupament

> **Tall històric. SUPERADA PARCIALMENT PER [la composició canònica](07-composicio-canonica-2026-10-28.md)**
> la selecció separada de cua, el diagnòstic físic i la restricció pròpia a
> predecessors ALTA/ANULACIO. La candidata final també admet SUBSANACIO segons
> UC075, preserva UC031 i té inventari/proves nous; la certificació canònica
> continua pendent d'integració expressament autoritzada.

> **Actualització posterior:** [descoberta operativa i fronts reconsultats](06-descoberta-i-revalidacio-fronts-2026-10-28.md).
> La qualificació d'entrada completa queda SUPERADA PARCIALMENT: faltava obtenir
> els identificadors dins del recorregut. El nou `discover` ho implementa.
> La propietat dels dos fitxers compartits també ha canviat després d'aquest
> tall; DEP-UC030-04 fixa una incompatibilitat de composició reproduïda.

## Estat i tall de codi

**DESENVOLUPAMENT COMPLET del recorregut UC-030 en la candidata #1391**, amb
proposta tècnica de continuació implementada, consumida i provada localment.
No significa integrada a main, ratificada per activar-la, verificada a l'entorn
ni desplegada. El contracte de continuació i els supòsits que ho requereixin
continuen pendents de ratificació operativa/validació fiscal.

Base immutable: `main@ebc252d5fbe687741405b14262c1feddb821b272`.
Primer lliurament d'auditoria: `c42e7caf2062e52264ba9f97218164fd2f3e8f7b`.
Continuació a la mateixa [PR #1391](https://github.com/orgmeriemprismacat-del/verifactu/pull/1391),
sense merge. L'evidència nova fixa els blobs de la candidata; els PASS/FAIL del
primer tall es conserven sense reinterpretar-los.

L'encàrrec exprés de completar la implementació queda registrat a
[DEC-UC030-CONTINUACIO-CAPCAL-2026-10-28-01](../../../00-control/01-governanca/DEC-UC030-CONTINUACIO-CAPCAL-2026-10-28-01.md).
És autorització de desenvolupament. La proposta inactiva no substitueix les
decisions operatives de main ni habilita una nova regla fiscal en un entorn.

## Problema resolt en la candidata

El primer tall reproduïa un successor ANULACIO/RECHAZO_PREVIO darrere d'un
capçal REJECTED/DEAD_LETTER sense cap operació de revisió que permetés continuar.
Ara existeix una revisió humana explícita i separada de crear/aprovar la
correcció. Es desa un justificant immutable, que el mateix worker i el claim
transaccional tornen a comprovar abans de continuar la cua.

**No es canvia el DEAD_LETTER original a SENT, no es reobre per a retry, no
s'envien de nou els seus bytes i no es modifica la seva resposta.** La revisió
habilita la continuació ordenada després d'un resultat conegut, només quan la
proposta està expressament configurada i hi ha evidència vàlida. Sense això,
el comportament de main continua intacte.

## Recorregut implementat

1. La classificació, aprovació i execució UC-074/075 existents creen una
   ANULACIO correctora amb RECHAZO_PREVIO. No s'ha canviat aquest writer.
2. L'operador entra a `intranet/uc030-revisio-capcal.php`. S'hi revaliden sessió,
   rol explícit de revisió i permís d'edició de factures. El formulari permet
   consultar el capçal, previsualitzar la prova i registrar la revisió.
3. `POST /ajax/alumnes/uc030-revisio-capcal.php` valida same-origin, CSRF i
   dades tipades; `Uc030RejectedHeadClient` signa la ruta fixa
   `POST /api/aeat/rejected-head-review.php` amb HMAC i nonce nou. El navegador
   no decideix actor, rols, entorn, URL de destí ni evidència fiscal.
4. L'API aplica el gate abans de connectar a BD; autentica la signatura amb el
   mecanisme canònic. El journal `internal_api_request` conserva l'antireplay.
   El servei autoritza el revisor abans de llegir dades fiscals.
5. `preview` retorna una empremta i una projecció acotada: factura, registres,
   ordre/hash, aprovació, execució, referència/hash d'evidència i entorns. No
   retorna XML, paths privats, resposta nativa ni narratives d'aprovació.
6. `confirm` exigeix la mateixa prova, motiu, UUIDv4 de comanda i confirmació
   humana explícita. Manté el mateix lock global que el worker fins al commit
   i afegeix un únic event `AEAT_REJECTED_HEAD_REVIEWED` a `sif_audit_event`.
7. `SerialWorker` i `FiscalQueueRepository::claimNext()` comparteixen
   `AeatEffectiveQueueHead`. Només avancen sobre un terminal amb justificant
   verificat; el següent element continua sotmès a FIFO, termini de retry,
   pressupost d'intents, claim i HOLD. La remissió segueix el processor canònic.

La ruta antiga `anularFactura` continua retirada. No es crea cap emissor
alternatiu, altra cua fiscal, taula nova, migració, factura R, PDF, QR, correu,
pagament o devolució per revisar el capçal.

## Prova exigida i persistència

`AeatRejectedHeadProof` verifica un capçal ALTA o ANULACIO amb resultat
REJECTED, cua DEAD_LETTER sense claim ni retry i últim intent terminal
inequívoc. Compara l'ancoratge de resposta, XML, hash, registre, cua, intent,
entorn i release històrica. Un desplegament posterior no canvia aquesta prova;
la release actual del transport continua regida pel worker existent.

El successor ha de ser posterior, de la mateixa factura, ANULACIO amb
RECHAZO_PREVIO, predecessor exacte, origen immutable vàlid, aprovació UC-074
recuperable i auditoria d'execució UC-075 coherent. En confirmar la revisió
exigeix PENDING/zero intents, registre PENDING i absència d'intents anteriors.
Després, el justificant no depèn de l'estat mutable del successor: conserva
validesa quan aquest progressa o torna a ser rebutjat. Un nou rebuig necessita
la seva pròpia correcció i revisió; no queda autoritzat pel justificant anterior.

El servei de revisió només afegeix l'event d'auditoria. Registres fiscals,
encadenament, cua terminal, ledger AEAT, incidències i HOLD es preserven.
`preview` i `status` són lectures funcionals; l'autenticació HTTP conserva
separadament el nonce com a la resta d'API interna.

La comanda és idempotent a tota la revisió UC030: reutilitzar-la en un altre
capçal o amb dades diferents provoca conflicte. La relectura comprova també
la forma i l'empremta interna del justificant, i no es limita al seu AFTER_HASH.
Una fallada SQL no es converteix en cua buida o justificant absent.

## Errors i recuperació del consumidor

| Situació | Resultat implementat i comprovat |
| --- | --- |
| Gates OFF o rols buits | Rebuig abans de connexió/lectura fiscal; configuració inactiva no altera el worker anterior. |
| Evidència, intent, predecessor o aprovació inconsistents | Conflicte, sense justificant ni transport. |
| Canvi després del preview | Empremta diferent: cap revisió sobre una prova caducada. |
| Mateixa comanda i mateixa petició | Mateix event; cap segon append ni treball fiscal. |
| Resposta de COMMIT perduda | Status o replay exacte recuperen l'event durador. |
| Alliberació del lock no confirmada | Error recuperable, amb justificant durador si el commit s'ha fet; no es declara èxit silenciós. |
| Error primari i fallada del cleanup | Es preserva l'error primari. |
| Timeout o recàrrega de la pàgina | Comanda desada abans d'HTTP; status abans de repetir; no es genera una altra identitat. |
| Status sense justificant després d'un timeout | Nova lectura de la mateixa prova abans de repetir exactament la comanda. |
| Storage corrupte/indisponible o resposta incoherent | Confirmació bloquejada; consulta d'estat disponible quan la identitat és recuperable. |
| PENDING/RETRY/PROCESSING/REVIEW anterior, altre DEAD_LETTER sense revisió o HOLD | Es conserva el bloqueig corresponent; cap salt ni reenviament. |

La projecció de pantalla diferencia `REVIEWED_FOR_CONTINUATION` d'acceptació
AEAT. Mostra capçal físic, capçal efectiu i HOLD com a observacions, sense
afirmar `ready_to_send` global.

## Matriu de tancament de desenvolupament

| Requisit UC030 | Codi consumidor/executor | Evidència local |
| --- | --- | --- |
| Proposta, aprovació i ANULACIO canònica | UC-074/075 de main, sense segon writer | Suites compartides i suite comuna SQLite executades. |
| Revisió explícita del terminal conegut | UI/AJAX/client nous i `AeatRejectedHeadReviewService` | Accés, contracte HTTP/HMAC local, confirmació i append-only. |
| Vincle immutable amb intent i correcció aprovada | `AeatRejectedHeadProof`, guards canònics | Casos ALTA i ANULACIO, corrupcions i comprovacions d'origen. |
| Represa ordenada i lliurament únic | Selector comú, repositori i `SerialWorker` | Worker real amb transport sintètic; predecessor preservat. |
| Errors, replay i resultat incert | Justificant, status i JS amb comanda persistent | COMMIT perdut, timeout, reload, races de clics i empremta caducada. |
| Incertesa/HOLD i altres capçals | Gates i FIFO originals conservats | Negatives sense transport. |
| Procedència i no competència | Només dos fitxers compartits sense PR propietària, més fitxers nous | Matriu de propietat de 198 PR obertes i manifest de canvis. |

La cobertura i els recomptes exactes són a les
[evidències de continuació](../../05-proves-i-evidencies/UC-030/2026-10-28/continuacio/README.md).
S'han corregit i provat els defectes reproduïts durant la revisió independent
del justificant, les fallades SQL, la identitat global, el cleanup i les
coercions de tipus del consumidor.

## Fronteres amb altres fronts

El tall comprova que `SerialWorker.php` i `FiscalQueueRepository.php` no eren
al diff de cap PR oberta. S'hi integra el selector comú; els altres fitxers
de runtime són nous. Es reutilitzen, sense editar-los, processor #922,
reconciliadors/guards #1026, auditoria #1363, writer/API #1316 i permisos/clients
existents. No s'ha afegit cap correcció competidora en aquests fitxers.

**DEP-UC030-03, diagnòstic transversal #924/#922:** les mètriques i el preflight
antic encara interpreten el capçal físic. El recompte DEAD_LETTER segueix
sent factual i pot mantenir un NO-GO global. L'etiqueta de capçal efectiu s'ha
d'alinear al front propietari. No és un gate consumit per `run-aeat-worker.php`
ni impedeix executar aquest recorregut UC030; el nou consumidor ho declara
expressament. No es dóna per completada tota la lectura UC054/077.

**DEP-UC030-02:** es manté la reconciliació del text transversal de 10/10 amb
el mapping REJECTED→DEAD_LETTER, al front #1316. La nova decisió i aquest
dossier documenten la vigència, sense sobreescriure el fitxer compartit.

## Configuració i verificació posteriors

| Configuració | Default / límit |
| --- | --- |
| `SIF_UC030_HEAD_REVIEW_ENABLED` | OFF; només `1` habilita la proposta al SIF/worker. |
| `SIF_UC030_HEAD_REVIEW_UI_ENABLED` | OFF; gate independent d'Intranet. |
| `SIF_UC030_HEAD_REVIEW_ROLES` | Buit; CSV de rols explícits, sense inferir administradors. |
| `SIF_UC030_HEAD_REVIEW_API_URL` | Opcional; ruta exacta de revisió. El client deriva la base de consulta si no es declara. |
| Identitat HMAC i `SIF_ENV` | Mecanisme existent; no secrets nous versionats ni canvis de destí implícits. |

El consumidor conserva la política de destí del patró canònic: DEV per HTTPS
a `pay-dev.prisma.cat`; loopback només en TEST explícit. Els rols, permisos,
certificats, modes i claus reals s'han de provisionar després, fora de Git.

Queden **NO EXECUTADES** la concurrència/locks MySQL reals, la sessió en hosting,
el navegador real, AEAT, custòdia privada real i desplegament. El client s'ha
provat per HTTP local amb transport streams; la branca cURL/TLS real no es
presenta com a executada. La validació d'entorn es manté ajornada expressament.
No s'ha fet merge, FTP, migració de BD ni activació operativa.

**SUPERADA PARCIALMENT PER aquesta continuació** la conclusió del primer tall
«manca implementació de represa» per a la candidata UC030. Els logs antics
continuen descrivint correctament el seu SHA. No queda superada la limitació
de main ni les dependències transversals, de ratificació o d'entorn anteriors.
