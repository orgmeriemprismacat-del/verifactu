# UC-020b — Reauditoria: consumidor HMAC, consentiment i cobertura offline

**Data:** 18/10/2026. **Abast:** només UC-020b (documentals 5–8) i les seves dependències estrictes WEB, INTRANET, UC-116 i SIF. **Conclusió:** implementació parcial a la PR #973, **NO integrada a main / NO-GO d'activació**. No s'ha executat merge, FTP, desplegament, SQL, flags, SMTP ni cap pagament.

## 1. SHA, documents i decisions consultats

- Repositori: orgmeriemprismacat-del/verifactu. main a l'entrada de l'auditoria: 8d22428c69ede6741a7ce582ea337619f1e5ade6; altres lectures de main: 2d96380637cbbe4161d45033ea33ce8bbbc0ec27 i 6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6. **main evoluciona en altres fronts**.
- Branca propietària: audit/uc020b-sensitive-invoice-projection-20261016, PR #973. HEAD abans: f249fd39daf6a86f793c6e2a2f50b1403cfb077a. Commits nous: df1e4482ca4de5de87552c6503e1086f84961c9b (guards) i b3e20d074f987cca95220ffa7afba7918a336552 (suite/CI).
- AGENTS.md; 00-control/01-governanca/registre-decisions.md, PROTOCOL-DECISIONS-2026-10-11.md i DECISIONS-FRACCIONAMENT-2026-10-11.md; README generals i de SIF/WEB/INTRANET. Documents històrics de documentacio-pendent-validacio/06-fitxes-funcionals/uc-020b.md i 07-uml-integrat/uc-020b-aplicar-descompte-sensible.md. Dossiers propis 31, 42, 43 i 44.
- DEC-UC020-FALLBACK-2026-10-16-01 acorda que, després de denegació definitiva, es revalida Alumne PrisMa i, si no és aplicable, la tarifa ordinària; **error, prova pendent o desconeixement no són denegació**. El valor documental 5/6/7/8 no és autorització de dret o preu per si sol. Motiu personal/prova restringits; text públic genèric només si autoritzat.

## 2. Traça executiva i recuperació

1. La WEB selecciona TIPUS 5–8 i deriva, en la branca #973, a requestSensitiveDiscountPendingEnrollment.php i UC020bPendingEnrollmentWriter.php. La matrícula queda provisional sense IDPAG ni cobrament. WEB havia de fallar tancat si no hi ha catàleg i estructura transaccional preparats; el flux normal de checkout no és un bypass.
2. La petició signada de stage-pending.php vincula WEB↔SIF i el cas documental. La custòdia UC-116 separa el fitxer privat, metadades, hash, lectura i revisió. La UI de Secretaria validar-descomptes-sensibles.php serveix sol·licitud, prova, consulta i decisió manual, no el cobrament.
3. El projecte de preu és a intranet/ajax/alumnes/projectSensitiveDiscountPrice.php → SifInternalUC020bProjectionClient.php → sif/public/api/discount-sensitive/projection.php. HMAC obliga actor/rol de sessió, URI exacta, timestamp i nonce. El backend aplica grants UC020B_* per expedient i acció, sense heretar permisos UC116.
4. SensitiveDiscountProjectionPreflight reconstrueix una oferta autoritativa des de SIF + WEB i el proveïdor privat; les fases del Coordinator són inspecció sense efecte, prepare, acknowledge de reconfirmació, CAS WEB, finalització SIF i eventual outbox neutre post-DONE. Els writers rellegeixen locks, autorització, preu i payment fence.
5. Si el commit WEB és incert, el reintent és reconcile, que comprova rebut i reprèn finalització sense segona CAS. reconcile-notification no repeteix el preu després de DONE. Els errors HTTP comercials es neutralitzen i payment_enabled continua false en aquest circuit.
6. **Límit funcional real:** la pantalla actual de Secretaria no invoca projectSensitiveDiscountPrice.php, ni existeix flux UI de QUOTE_PREVIEW → consentiment lligat a import/revisió → confirmació. El proveïdor privat de set closures, els grants nous per INSCRIPCIO i el procés de concessió, els textos, la retenció i la política fiscal tampoc no estan aprovats/configurats. Els endpoints DEV continuen inhabilitats per defecte. No s'han inventat rols, consentiments ni imports.

### Seqüència de fronteres (codi en branca, no pas E2E verificat)

~~~mermaid
sequenceDiagram
    participant W as WEB pendent
    participant S as SIF / UC-116
    participant I as Secretaria
    participant P as API HMAC UC-020b
    W->>S: Stage signat, sense IDPAG
    S-->>I: Expedient + evidència privada
    I->>S: Revisió APPROVED/REJECTED
    Note over I,P: Falta wiring UI i emissor consentiment autoritzat
    I->>P: Inspect/preparació, acció i actor signats
    P->>S: Verifica grant i oferta servidor
    S-->>P: QUOTE_PREVIEW, sense efecte
    I->>P: Reconfirmació expressa (pendent política)
    P->>W: CAS de preu amb payment fence
    P->>S: Finalització amb rebut verificat
    alt Commit incert
      I->>P: reconcile, mateix request_id
      P->>S: Verificar rebut i completar sense duplicar WEB
    end
~~~

## 3. Comparació amb codi-drive i original

Contrastat contra ubicacions reals codi-drive/web-actual/, codi-drive/intranet-actual/ i original/, sense editar aquests orígens. A continuació SHA Git de blobs: les diferències **no** impliquen automàticament un defecte.

| Fitxer canònic | main | PR #973 (abans dels dos commits nous) | codi-drive | original | Estat |
| --- | --- | --- | --- | --- | --- |
| WEB ajax/enviarInscripcio.php | 1268f890a101 | d005e4c82834 | 8bbb14c764ca | 2c730d9193ff | Adaptat a #973, pendent integració |
| WEB js1619773569/mostrarInscripcions.min.js | 3307e2969fad | 6dd9aad1ec33 | b425a4bf8b80 | 73368bf3e290 | Adaptat a #973; preservar UC107 i UC020c/d |
| WEB ajax/calcularPreu.php | 52702a7beecc | 52702a7beecc | fd75ef966e3e | 8f532306a16c | Ja consolidat a main, no copiar legacy |
| INTRANET js/alumnes-validar-descomptes.js | 42e4823e544 | 42e4823e544 | dce06c04c5cb | 4788bb36937e | Ja consolidat en el recorregut canònic |
| INTRANET ajax/alumnes/sendMsgValidatCurosDescomptes.php | dc336e976dd7 | dc336e976dd7 | a8ff0df3782e | 69258e6048 | Substituït per rutes segures; no és executor documental 5–8 |
| SIF public/api/discount-sensitive/projection.php i serveis | No hi són | Implementats | Cap adaptador equivalent segur | Rutina antiga barrejada | Pendent promoció selectiva |
| INTRANET projectSensitiveDiscountPrice.php / client / gate | No hi són | Implementats | Cap equivalent segur | Rutina antiga barrejada | Pendent promoció i UI comercial |

La validació original de Secretaria (Intranet::sendMsgValidatCurosDescomptes) barrejaven aprovació, recalculació, missatgeria i pagament; s'han separat deliberadament. UC-020c/d i UC-116 tenen fronts propietaris: no reconstruir workers o fitxers compartits per duplicat. L'existència de UC-116 a main no fa vàlid el seu worker UC116_DOC/NON_BILLABLE, que exigeix IDPAG, per a l'operació provisional UC-020b SOURCE_TYPE=INSCRIPCIO.

## 4. Correccions publicades ara

- Client Intranet (blob 32a91a5a687561145ff3ae3084038778e70ae509) i aplicació SIF (blob e9283337ebf5e8cb13ff38e37494e1b772cbdb8d): la prova opaca de reconfirmació rebutja NUL, CR i LF, alineada amb el gate d'Intranet. No canvia imports, decisions o efectes econòmics.
- Test preexistent del backend SIF run-uc020b-projection-entry-boundary-fakepdo.php (blob 06c5e8d0f6e5fb605fc9815840685f019d98601c) incorpora tres regressions. Aquest runner complet **NO EXECUTAT aquí**.
- Nou runner intranet/tests/uc020b-projection-transport-pure.php, blob c69c541c6586d6ea10fb83b24c2c900fe813a43c. El manifest de sif/tests/run-uc020b-offline-suite.php (blob 0a77ea55d6c1e529cb1c4e10bff300bd8d3a320a) conté **38 entrades**, sense duplicats.
- El workflow .github/workflows/uc020b-offline-no-db.yml (blob 693a36803f7e2cdebfeb9d6deecdbc1fd48a30c9) incorpora l'endpoint, el client i el gate Intranet al gatell i al lint, absent en la versió anterior. No s'ha fet cap dispatch, ni activat connexions ni flags.

## 5. Proves: PASS / FAIL / NO EXECUTAT

- **PASS natiu (PHP 8.4.24, CLI): 14 PASS / 0 FAIL** sobre els blobs exactes client (32a91a5), gate (476b518) i runner (c69c541), comprovats amb git hash-object. Inclou activació denegada, HTTP/prod rebutjats, HMAC canònic, rols, camps, controls NUL/CR/LF, preu injectat i privacitat de la resposta. No obre sockets ni base de dades.
- **PASS natiu:** PHP lint de client, gate i runner, 3/3.
- **Revisió estàtica:** SHA dels fitxers canònics, fronteres de les rutes i adaptació del manifest/workflow. No certifica infraestructura o concurrència.
- **NO EXECUTAT:** suite completa de 38 runners, runner SIF amb tres regressions noves, lint complet de l'aplicació SIF/altres rutes, MySQL/HTTP/seguretat real, navegador, SMTP, Redsys, AEAT, factura/PDF/QR i E2E WEB→PAY→SIF.
- **CI no acreditada:** al HEAD anterior, run GitHub Actions 39069222386, job uc020b-no-db mostrava conclusion=failure amb steps=[]; no hi ha prova de passos PHP/Node completats ni FAIL atribuïble al codi. La CI posterior a aquesta PR s'ha de consultar per SHA quan tingui passos verificables.

## 6. Decisions i verificació ajornada

**Pendents de decisió funcional/privacitat:** condició i acreditació per categoria 5–8; què veu cadascun dels rols, concessió i revocació de UC020B_* per INSCRIPCIO; textos públics; custòdia i retenció; compatibilitat amb campanyes; emissor de consentiment autenticat que lligui actor, import, revisió i caducitat; outbox/plantilla neutral i política de comunicació; proveïdor privat de preus i elegibilitat AP. **Pendent validació fiscal:** tractament d'una correcció posterior a factura/cobrament emès, sense alterar la factura immutable.

**Configuració/dades/proves d'entorn:** verificar motor InnoDB real de WEB DEV, unicitat/locks, snapshots i staging físic SIF+WEB, grants/revocacions, secrets privats diferenciats, HMAC, sessions/CSRF, MIME/hash de la prova UC-116, preu de descomptes vigent, payment fence de tots els canals i recuperació després de COMMIT incert. DDL preparat **no executat**. Flags OFF. La campanya d'entorn es manté ajornada expressament fins al final del desenvolupament.

**SUPERADA PARCIALMENT** la frase del dossier 42/43 que deia que faltava completament el consumidor HTTP: ja existeix en la PR #973 (dossiers 44 i aquest 45), no a main. No queden superades la falta de reconfirmació comercial efectiva, la necessitat de decisions aprovades o les proves finals.