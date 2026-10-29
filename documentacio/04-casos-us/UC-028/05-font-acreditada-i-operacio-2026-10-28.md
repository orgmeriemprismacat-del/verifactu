# UC-028 — Font acreditada, rutes i operació recuperable

Contracte de la candidata [#1390](https://github.com/orgmeriemprismacat-del/verifactu/pull/1390), sobre
`main@ebc252d5fbe687741405b14262c1feddb821b272`.
Aplica [EXEC-UC028-DESENVOLUPAMENT-2026-10-28-02](../../../00-control/01-governanca/EXEC-UC028-DESENVOLUPAMENT-2026-10-28-02.md).
Les ordres següents documenten l'operació futura; **no s'han executat contra
cap entorn, banc, contacte o credencial real**.

## 1. Frontera de confiança i productor

El retorn es produeix fora del SIF. Una font independent autoritzada comprova
la sortida, l'import, la destinació i el dret del beneficiari, conserva el
justificant i produeix una atestació. El [paquet offline UC-028](../../../tools/uc028/README.md)
permet preparar/comprovar/signar aquest document en un procés separat. No és
un endpoint del PAY ni d'Intranet; queda exclòs del manifest de desplegament.

La signatura Ed25519 identifica l'atestador autoritzat. **No és una signatura
bancària inferida ni una resposta inventada de Redsys.** La configuració de
la font ha de correspondre a qui ha comprovat les dades externes i pot
acreditar-les. Tenir l'eina, una referència de text o `ESTAT=CONFIRMED` al SIF
no prova que el banc hagi executat un retorn. No hi ha un connector que ordeni
diners ni un checkbox que converteixi la petició de l'operador en prova.

La clau privada només és al procés independent. PAY conserva la clau pública,
limitada a un `key_id`, entorn, mètodes i proveïdors concrets. La identitat de
l'operador que confirma a Intranet procedeix de sessió/ACL i HMAC; és diferent
de la identitat de l'atestador. Cap d'aquestes identitats prova per si sola
que el receptor fiscal sigui titular dels diners.

## 2. Document signat i identitat immutable

Versió exacta: `UC028-EXTERNAL-REFUND-v1`. Els objectes tenen camps tancats; es
rebutgen camps desconeguts, camps requerits absents i valors aproximats. L'única
extensió opcional de cada tram és `credit_ownership_bindings`, descrita més
avall; no s'afegeix als documents antics ni en canvia la identitat. Format principal:

| Camp | Contracte |
| --- | --- |
| `version`, `key_id`, `environment` | Versió exacta, identificador de clau autoritzada i `development`, `test`, `preproduction` o `production`. |
| `external_refund_id` | Identitat real i estable de la **sortida**, màxim 80 caràcters; no és el DS_ORDER d'un cobrament. |
| `provider`, `method`, `bank`, `reference` | Font autoritzada; `REDSYS`, `TRANSFERENCIA` o `MANUAL`; identitat de banc/compte i referència comprovades. |
| `status`, `currency`, `amount` | `SETTLED`, `EUR`, decimal positiu exacte amb dos decimals, com `"40.00"`; no float, exponent ni arrodoniment. |
| `settled_at`, `verified_at`, `verified_by` | Dates exactes `Y-m-d H:i:s`, Europe/Madrid; no futur fora del marge tècnic de 300 s i verificació no anterior a la liquidació. Atestador identificat. |
| `source_evidence_sha256` | SHA-256 hexadecimal dels bytes exactes del justificant privat, no només d'un nom o URL. |
| `beneficiary` | Objecte tancat `{type,ref,name,destination_sha256}`; tipus `PERSON`/`ENTITY`, referència de titular i empremta de destinació comprovada. |
| `allocations` | Llista d'1 a 50 trams; suma exacta igual a `amount`. |
| `notification` | `null` o `{email,evidence_ref}` verificat; no es dedueix del destinatari fiscal. |
| `signature` | Signatura Ed25519 detached, Base64; 64 bytes després de descodificar. |

Cada tram conté aquests camps requerits:

```json
{
  "uuid_factura": "11111111-1111-4111-8111-111111111111",
  "source_enrollment_id": 28,
  "amount": "40.00",
  "origin_payment_uuids": ["22222222-2222-4222-8222-222222222222"],
  "owner_type": "PERSON",
  "owner_ref": "PERSON-EXAMPLE-1",
  "ownership_basis": "DIRECT",
  "ownership_evidence_ref": "OWNER:EXAMPLE-1",
  "consent_evidence_ref": null,
  "uuid_credit": null
}
```

L'exemple és sintètic i no és una atestació importable. Els UUID són exactes;
`source_enrollment_id` és enter positiu JSON, no string/float. Els orígens
identifiquen els CHARGE monetaris arrel; no n'hi pot haver de repetits. Un
traspàs o una compensació necessita la cadena completa de procedència del SIF
fins a aquests cobraments, amb els scopes de factura de cada salt.

`DIRECT` exigeix coincidència entre titular i beneficiari. `THIRD_PARTY` i
`ASSIGNMENT` exigeixen referència signada de consentiment/representació. Una
signatura vàlida amb un altre titular, consentiment absent, origen aliè o cadena
incompleta es rebutja. `uuid_credit` identifica un dret monetari existent a
consumir; no converteix un bo promocional en diners.

### Drets sobre crèdits intermedis ja aplicats

Quan `uuid_credit` és `null`, el retorn consumeix fons de la inscripció actual.
Si la procedència d'aquests fons passa per un crèdit antic `BILLING_PARTY`,
el receptor fiscal d'aquell crèdit no n'acredita el titular econòmic. Per aquest
cas, el tram pot afegir la llista signada `credit_ownership_bindings`:

```json
{
  "credit_ownership_bindings": [
    {
      "uuid_credit": "55555555-5555-4555-8555-555555555555",
      "owner_type": "PERSON",
      "owner_ref": "PERSON-EXAMPLE-1",
      "ownership_basis": "DIRECT",
      "ownership_evidence_ref": "RIGHT-OVER-EXACT-CREDIT:EXAMPLE-1",
      "consent_evidence_ref": null
    }
  ]
}
```

És un fragment sintètic, no una atestació importable. Cada entrada té exactament
aquests sis camps i acredita el **dret sobre la UUID de crèdit concreta**.
L'atestador ha de comprovar aquest dret, a més del retorn bancari; un extracte
que només acredita la sortida no substitueix la prova de titularitat del saldo.
El titular de cada entrada ha de coincidir amb el titular econòmic del tram.
`DIRECT` exigeix el mateix beneficiari; `THIRD_PARTY`/`ASSIGNMENT` exigeixen el
consentiment propi del crèdit intermedi, sense reutilitzar-lo implícitament del
tram actual.

La llista, si existeix, conté entre 1 i 50 entrades, amb un màxim de 100 per
document; no admet UUID repetides dins del tram ni repetir-hi el seu
`uuid_credit` directe, que ja queda acreditat pels camps requerits. Ometre
el camp conserva el contracte i els hashes de les atestacions anteriors.
Modificar una UUID o una prova exigeix una nova signatura i identitat d'evidència.

El lector només utilitza un dret quan la procedència monetària arriba a aquella
UUID exacta i el productor canònic es pot reconciliar. No crea ni aplica un
saldo per aparèixer en aquesta llista. `BILLING_PARTY` es conserva al registre
original: la seva referència es contrasta amb el snapshot del productor per
integritat, però no es compara ni es converteix en la identitat del titular.
Els vincles de factura del canvi de curs es comproven separadament; no proven
la propietat dels diners. Vegeu el [dossier de procedència](06-procedencia-monetaria-2026-10-28.md).

Missatge signat, en bytes:

```text
UC028\0EXTERNAL_REFUND\0 + canonicalJson(document sense signature)
```

Els dos `\0` representen bytes NUL, no dues seqüències de text. La
canonicalització ordena recursivament només les claus d'objectes, conserva
l'ordre de les llistes i usa JSON sense escapar Unicode o barres. La identitat
d'evidència és `sha256(canonicalJson(document complet, inclosa signature))`.
`RefundRegistrationEvidenceVerifier` publica les funcions corresponents.

## 3. Custòdia i importació privada

El directori de custòdia ha d'existir fora del DocumentRoot. No admet symlinks,
àlies de ruta, directoris públics ni escriptura de grup/altres; els fitxers han
de ser privats, regulars i mode 0600. En PAY és vàlid un `htdocs/private/`
germà de `htdocs/public/`; el nom `htdocs` per si sol no el fa públic.

Cada evidència són dos fitxers immutables:

- `{evidence_id}.json`: atestació canònica, màxim 128 KiB.
- `{evidence_id}.source`: bytes del justificant, màxim 4 MiB.

La lectura torna a comprovar identitat, signatura, política de clau, hash del
justificant, dates i forma en cada preview/confirmació/encolament. Revocar una
clau o perdre el justificant no es resol amb un booleà del navegador.

```sh
php sif/scripts/import-refund-evidence.php --check /private/attestation.json /private/source-document
php sif/scripts/import-refund-evidence.php --import /private/attestation.json /private/source-document
```

`--check` no accedeix a BD ni crea pagament. `--import` exigeix gate i actor de
procés configurats, registra REQUESTED/terminal RECONCILE i un event
`REFUND_EVIDENCE_IMPORTED` amb hashes, sense copiar el justificant als logs.
La font s'escriu abans de publicar l'envelope, amb creació exclusiva i
verificació de l'escriptura. Repetir els mateixos bytes és idempotent;
substituir-ne el contingut és conflicte.

Filesystem i BD no comparteixen transacció. Si l'auditoria falla després de
custodiar els fitxers, poden quedar immutables encara que la comanda no acrediti
èxit: es repeteix **el mateix document**, no se'n fabrica una identitat nova.
Aquesta importació no registra cap REFUND ni moviment de fons.

## 4. Rutes de l'operador i contractes d'acció

| Ruta | Funció i frontera |
| --- | --- |
| Intranet `/alumnes-devolucio-sif.php` | Entrada directa GET sense dades a query; sessió/ACL vigents abans de mostrar la pàgina. |
| Intranet `/ajax/alumnes/sifRefundRegistration.php` | POST mateix origen, CSRF i actor reconstruït al servidor. |
| PAY `/api/payments/refund-registration.php` | POST amb HMAC del camí exacte; màxim 128 KiB; configura el workflow i no publica metadades internes d'auditoria. |
| PAY `sif/scripts/import-refund-evidence.php` | Comprovació/importació privada, fora de DocumentRoot. |
| PAY `sif/scripts/run-refund-notifications.php` | Consumidor privat de comunicació, dry-run per defecte. |

El client UC-028 és independent de `SifInternalApiClient`, preservant els fronts
que ja el modifiquen. El manifest additiu enumera les dependències reals de
sessió, permisos, transport i runtime; no s'ha promocionat un fragment que
necessiti `codi-drive/` ocult a producció.

| Acció POST | Únics camps funcionals del navegador |
| --- | --- |
| `preview_refund` | `evidence_id`, `reason_code`, `reason`, `decision_ref`. |
| `confirm_refund` | `case_id`, `preview_hash`. |
| `refund_status` | `case_id`. |
| `queue_refund_notice` | `case_id`. |

Cada objecte inclou també `action`. No s'accepten import, destinatari, titular,
compte, provider_verified, UUID de cobrament o clau econòmica aportats pel
navegador. La referència de decisió és privada, sense URL ni seqüències de
travessia. La identitat de cas depèn de l'entorn, mètode, banc i identificador
de sortida acreditats, i no d'una nova clau inventada després d'un timeout.

## 5. Seqüència i recuperació

1. Amb la prova custodiada, l'operador introdueix la seva referència opaca,
   motiu i decisió. El servidor acredita la font, rellegeix/bloqueja els orígens
   i persisteix el preview amb hash, actor, ambient i caducitat de 1.800 s.
2. La pantalla mostra l'import, mètode/data, titular acreditat, referències
   emmascarades i tots els trams, inclòs el saldo quan hi participa.
3. La confirmació explícita envia cas/hash. El servidor verifica de nou prova,
   propietat, termini i procedència; qualsevol canvi exigeix un nou preview.
4. El commit confirma conjuntament REFUND, assignacions, procedència/consums,
   cas, event operatiu i terminal auditat. Només després intenta encolar la
   comunicació en una transacció i request nous.
5. Després d'un error o ACK perdut es consulta **el mateix cas**. La recàrrega
   no repeteix confirmació, banc ni correu. `COMPLETED` conserva UUID_PAYMENT;
   la pantalla no interpreta una resposta buida o contradictòria com a èxit.

| Situació | Resposta i continuació |
| --- | --- |
| Import, firma, clau, font, titular o pla incoherents | Rebuig auditat; zero nou efecte econòmic. |
| Cas en curs per una altra petició | Conflicte de lock; consultar el cas original. |
| Preview caducat o fons canviats | 409; rellegir i preparar una nova proposta abans de confirmar. |
| Error de qualsevol tram, procedència, crèdit o terminal | Rollback de tota la confirmació. REQUESTED queda com a traça; FAILED/REJECTED quan és possible persistir-lo. |
| Commit amb resposta incerta | No afirmar fracàs definitiu ni generar una altra identitat. Consulta/reconciliació del cas original. |
| Cas complet però prova actual inaccessible/revocada | Es conserva èxit financer verificat i UUID; `UNAVAILABLE`/`REVIEW`, destinació no revalidada i accions noves bloquejades. |
| Font CourseChange/Cancellation alterada després del commit | Conflicte de verificació dels bindings immutables; cas COMPLETED i UUID durables preservats, sense nou retorn ni enviament. Reconciliar la font i recuperar el mateix cas. |
| Contacte absent o error d'outbox | Finances COMPLETED; comunicació CONTACT_REQUIRED/PENDING i recuperació només d'aquesta fase. |
| Error de transport o acceptació amb ACK perdut | Revisió del mateix intent SMTP; mai reenviament automàtic. Vegeu dossier 04. |

El cas queda vinculat a l'operador i entorn que l'ha obert. Un rol de lectura
habilita la consulta dels seus casos; no permet assumir el cas d'un altre
operador. La recuperació administrativa de REQUESTED orfes segueix UC-086,
sense simular un terminal financer absent.

## 6. Configuració inerta i validació posterior

Plantilles canòniques:

- `sif/config/refund-registration.runtime.example.ini`.
- `sif/config/refund-notification-contacts.example.json`.
- `intranet/config/refund-registration.runtime.example.ini`.
- `intranet/config/refund-registration-deployment.json`.

Els flags nous es publiquen a `0`, els rols i rutes privades buits; no s'ha
escrit cap secret ni configuració efectiva. Habilitar el workflow, importar
fonts i enviar SMTP són gates separats. HMAC i credencials de BD provenen del
loader privat canònic existent.

El mapa privat de claus és un objecte indexat per `key_id`, amb
`public_key_hex`, `environment`, `methods` i `providers`. No conté claus
privades. Una configuració malformada falla tancada **dins del gateway** perquè
el rebuig de l'operador conservi traça; no es converteix en una font de confiança
buida o permissiva.

No s'introdueix DDL: es reutilitzen les taules canòniques de factures,
pagaments/assignacions/claims, fons/procedència, crèdits, auditoria, events i
outbox. La composició de release ha d'unir l'allowlist PAY existent amb l'overlay
UC-028; copiar només els fitxers nous no crea un runtime complet.

Els lectors CourseChange/Cancellation consulten també els casos, revisions,
moviments, events i classificacions fiscals existents dels productors, amb
locks en la mateixa transacció. El manifest additiu declara les taules i les
dependències canòniques; no introdueix escriptures ni backfills als productors.
La classificació fiscal i el dret signat sobre el crèdit són comprovacions
diferents: cap NIF, etiqueta BILLING_PARTY o similitud d'import n'és substitut.

Provisionament, dades sintètiques, permisos SQL, dues connexions, HMAC entre
hosts, entorn real i SMTP QA romanen a [#1396](https://github.com/orgmeriemprismacat-del/verifactu/issues/1396).
La seva execució posterior no canvia el significat de les proves locals ni
autoritza per si sola merge, desplegament o activació.
