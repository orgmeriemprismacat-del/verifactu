# UC-008 — Recuperació fail-closed d'una mutació amb resultat incert (18/10/2026)

**Estat:** implementació en candidata [#1176](https://github.com/orgmeriemprismacat-del/verifactu/pull/1176), sense merge a main, desplegament, FTP, DDL, DML, migracions o flags. **UC-008 NO-GO.** No s'ha aprovat cap nou tractament fiscal, cap nou esquema de BD ni cap estratègia global de recuperació.

> **SUPERADA PARCIALMENT per [dossier 18](18-recuperacio-autoritativa-clau-exacta-2026-10-18.md):** l'antiga verificació de `ACTION_TYPE + CORRELATION_ID` a `view` ja no és el contracte vigent de recuperació. El candidat integra una consulta read-only al journal amb la clau d'idempotència exacta i l'actor autenticat. Les limitacions de durabilitat entre sessions descrites aquí **continuen vigents**.
 
## 1. Defecte i frontera

Amb una resposta HTTP/JSON ambigua, la transacció del lifecycle UC-081 podia acabar correctament tot i que el navegador no veiés l'ACK. Generar una altra clau idempotent en un nou formulari, especialment després de recarregar el panell, podia enviar una nova acció. Una relectura del header o una resposta `view` sense coincidència del journal **no prova absència de commit ni que la petició original no estigui encara en curs**.

El panell existent #864 ja gestionava el missatge de resultat ambigu dins la mateixa pàgina. Aquesta adaptació a la branca integradora #1176 conserva el bloqueig després de recarregar **la mateixa pestanya i sessió SIF**, fins que es confirma la correlació exacta al journal. No implementa cap retry automàtic ni persistència de dades sensibles.

## 2. Contracte implementat

- `sif/public/sif/incidencies/index.php` emet `data-pending-scope`, identificador opac de 32 hex derivat per HMAC-SHA256 de l'actor/rols/instant i request de login, emprant l'ID privat de sessió PHP com a clau. **No** es transmet el PHP session ID, CSRF o secret de signatura al navegador.
- `sif/public/sif/incidencies/app.js` guarda a `sessionStorage` just abans del POST, amb clau namespaced pel scope, només `version`, `incident_id`, `action`, `correlation_id` i `idempotency_key`. Les notes, referències de prova, criteri de tancament, UUID fiscals, imports i payload original **mai no s'hi guarden**.
- Una escriptura al storage fallida o una relectura immediata incoherent impedeix enviar el POST. Un registre preexistent, malformat o un scope de sessió invàlid bloqueja noves mutacions. No es neteja cap registre per caducitat, absència al journal o canvi d'incidència.
- Després de reload, els GET de summary/list poden funcionar i la UI pot mostrar incidències; però les noves mutacions resten bloquejades. Es consulta `action=view` de l'expedient original i només s'allibera el bloqueig quan el journal retorna `ACTION_TYPE` i `CORRELATION_ID` iguals a la comanda pendent. No existeix un botó de «forçar desbloqueig» que permeti generar una clau nova.
- Quan hi ha ACK de mutació, el readback requereix `UUID_ACTION` **i**, si hi ha marcador pendent, el mateix tipus/correlació/incident. Errors de lectura `401/403/5xx` després de l'ACK no es classifiquen com a denegacions de l'escriptura.
- Un error de la **fase d'escriptura** amb estat `400/401/403/404/422` permet netejar la marca; `409`, fallada de transport, JSON invàlid o ACK incomplet deixen pendent. Després d'una operació confirmada, el marcador es retira només si el storage ho confirma.
- La sortida de sessió continua disponible amb advertiment explícit quan hi ha operació pendent: sortir **no cancel·la** la comanda ni en garanteix la recuperació en un altre login.

Les operacions continuen essent `ASSIGN`, `ADD_EVIDENCE`, `RESOLVE`, `DISMISS` i `REOPEN`. No es toca `IncidentLifecycleService`, `IncidentActionRepository`, la migració, ni cap builder o worker AEAT de #920. La protecció de concurrència/interbloqueig SQL és responsabilitat de MySQL i dels tests d'aquell front.

## 3. Procedència i matriu de fitxers

| Fitxer | Acció | Origen |
| --- | --- | --- |
| `sif/public/sif/incidencies/index.php` | Adaptat, només scope opac | Main canònic, no codi-drive |
| `sif/public/sif/incidencies/app.js` | Adaptat, pending guard + journal recovery | #864 ja composada a #1176 |
| `sif/tests/run-uc008-pending-recovery.cjs` | Nou, regressions de persistència i readback | Contracte implementat |
| `sif/tests/run-uc008-panel-mutations.cjs` | Adaptació del fixture, denegació vs ambigüitat | #864 en candidata |
| `sif/tests/run-uc008-journal-receipt.cjs` | Adaptació per a pending helper | #1176 |
| `.github/workflows/uc008-integrated-offline.yml` | Inclou lint i runner pending | #1176 |

`original/`, `codi-drive/` i les PR propietàries no s'han modificat. Les decisions canòniques de governança, registres append-only i idempotència existents es preserven. Aquest document és una especificació de la correcció acotada, **no una decisió nova aprovada sobre persistència a llarg termini**.

## 4. Proves d'aquesta continuació

- Font exacta de GitHub i 20 regressions del runner `run-uc008-pending-recovery.cjs`: **20 PASS / 0 FAIL en V8 amb mòduls `node:fs`, `node:path` i `node:assert/strict` simulats**, incloent absència de payload sensible, sessió diferent, pèrdua/corrupció de storage, correlació incorrecta, tipus erroni, journal absent, lectura fallida i recuperació correcta. No és una execució Node CLI nativa.
- Font exacta i 10 escenaris del runner `run-uc008-journal-receipt.cjs`: **10 PASS / 0 FAIL en V8 amb dependències simulades**, independent del test anterior. No prova HTTP, CSRF, navegador, sessions PHP ni MySQL.
- Sintaxi del JS productiu compilada en V8: PASS.
- `run-uc008-panel-mutations.cjs` conserva les proves dels errors de #864 i incorpora `sessionStorage` sintètic, correlació de journal i denegació de reintents sense ACK. **NO EXECUTAT** complet amb Node natiu; no se'n declara PASS.

## 5. Límit explícit: recuperació DURABLE encara pendent

**Aquest lot no resol la durabilitat entre pestanyes, dispositius ni sessions.** `sessionStorage` és local a la pestanya, pot quedar eliminat per l'usuari/navegador, i un login posterior genera un scope nou. Tampoc no ofereix un reintent de la comanda original amb el mateix *payload*: després d'un resultat incert, només permet consultar el journal i bloqueja les noves ordres si no troba correlació.

Per a un GO operatiu cal **PENDENT DE DECISIÓ** entre les alternatives següents, amb avaluació de permisos, caducitat, restauració, dades i concurrència:
1. Registre de comanda pendent immutable i actor-bound al SIF, amb recuperació per `correlation_id` / `idempotency_key`, abans d'enviar-la.
2. Recuperació administrativa obligatòria amb consulta autoritativa, custòdia de la comanda i resolució del risc d'un commit encara en curs.

No s'implementa un ledger de comandes, no es canvia BD, no s'inventa una regla de cancel·lació/retry ni es neteja un pending absent del journal. #1023 continua responsable del menú DEV, el productor PRE necessita lectura segura de `intra_pre`, #819 conserva els projectors i #920 els repositoris de lifecycle/journal.

**Pendent executar:** Node 22 natiu sobre el HEAD integrat, suite PHP/MySQL amb locks/rollback/replay, sessions reals incloent logout/relogin, multi-pestanya, navegador, HTTP/CSRF/HMAC, PRE E2E i proves diferides. Sense GO per prod o PRE.
