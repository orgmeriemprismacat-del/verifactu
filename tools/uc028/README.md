# UC-028 · Productor independent d’atestacions de devolució

**VIGÈNCIA — SUPERADA PER [dossier 07](../../documentacio/04-casos-us/UC-028/07-tancament-desenvolupament-2026-10-28.md):** el hunk de 14 línies és ara a #903@431315be15166b26a5ce45d2da0bcd52f6679f11 i a la release UC028. No copiar el fitxer antic de la PR #903; els manifests i assajos anteriors es conserven com a històric.

Aquest directori conté una eina **offline del responsable independent de conciliació**. Construeix el document que consumeix el circuit UC028 de PAY a partir dels fets i de la prova privada que aquest responsable ja ha comprovat. La signatura identifica l’autoritat de la clau configurada; l’eina no consulta un banc, no executa devolucions i no determina la veracitat d’un extracte o la titularitat d’un compte.

**No desplegar aquest directori a PAY, WEB o Intranet.** El manifest `intranet/config/refund-registration-deployment.json` l’exclou del runtime. La clau privada ha de romandre en un entorn i compte d’execució independents, que PAY no pugui llegir. Aquest repositori no conté claus operatives ni les genera. La provisió d’autoritats/claus, els fets bancaris reals i la transferència privada de documents són preparació d’entorn posterior, sense activació autoritzada per aquest canvi.

## Dependències i separació

Executar amb PHP CLI, `sodium`, `mbstring` i el checkout revisat d’aquesta PR. L’eina reutilitza únicament l’autoload, l’excepció, el verificador UC028 i els controls de fitxers privats del codi canònic. **No carrega `config/sif.php`, no obre PDO i no fa peticions de xarxa.**

El format resultant és `UC028-EXTERNAL-REFUND-v1`, amb domini criptogràfic `UC028\0EXTERNAL_REFUND\0`. Reutilitza `RefundRegistrationEvidenceVerifier::signingMessage()` i `canonicalJson()`, inclosa l’ordenació de claus d’objectes i la preservació de l’ordre de les llistes. El mateix verificador del receptor comprova el document complet abans de publicar-lo.

## Configuració privada del signador

Cal una política JSON, un mapa de claus públiques aprovat i una clau privada en fitxers **0600**, sense symlinks i fora de DocumentRoot i dels arbres PAY/canals. La carpeta ha d’existir i no ser modificable pel grup o altres usuaris. La configuració efectiva no forma part del repositori ni del navegador.

Exemple de l’estructura de la política, amb referències de mostra que s’han de substituir mitjançant el procés privat d’autorització:

```json
{
  "version": "UC028-INDEPENDENT-ATTESTOR-v1",
  "environment": "development",
  "key_id": "approved-reconciliation-key",
  "verified_by": "approved-independent-operator",
  "authority_ref": "PRIVATE-AUTHORITY:REFERENCE",
  "trusted_keys_file": "/private/independent/trusted-public-keys.json",
  "private_key_file": "/private/independent/signing-key.hex"
}
```

El mapa de claus públiques usa el mateix contracte que el receptor PAY: objecte indexat per `key_id`; cada entrada té `public_key_hex`, `environment`, `methods` i `providers`. El signador ha de constar-hi, l’ambient ha de coincidir i el mètode/proveïdor s’han d’haver autoritzat expressament. La clau privada és una clau secreta Ed25519 de 64 bytes codificada en **128 caràcters hexadecimals**, amb salt de línia final opcional. La seva clau pública derivada ha de coincidir amb l’entrada aprovada.

No afegir la clau privada al JSON, als arguments literals, a variables del navegador o a PAY. `verified_by`, `key_id` i `environment` es deriven de la política privada, no dels fets d’entrada. `authority_ref` conserva la referència de provisió del signador a la política; no substitueix la comprovació independent del retorn ni crea cap autorització automàtica.

## Fets i prova privada

El JSON de fets admet exactament aquests camps:

| Camp | Origen i significat |
|---|---|
| `external_refund_id`, `provider`, `method`, `reference`, `bank` | Identitat estable del retorn bancari ja executat i el seu canal real. Conservar-los en els reintents. |
| `status`, `amount`, `currency`, `settled_at` | `SETTLED`, euros positius amb dos decimals textuals, `EUR` i data real `Y-m-d H:i:s` en `Europe/Madrid`. |
| `beneficiary` | Objecte amb `type`, `ref`, `name` i `destination_sha256`, corresponent a la destinació acreditada independentment. |
| `allocations` | Entre 1 i 50 trams amb factura, inscripció, import, cobraments originals, titularitat, proves de titularitat/consentiment i `uuid_credit` o `null`, segons el contracte UC028. |
| `notification` | `null` o contacte acreditat amb `email` i `evidence_ref`. |

Cada tram conté els camps requerits `uuid_factura`, `source_enrollment_id`, `amount`, `origin_payment_uuids`, `owner_type`, `owner_ref`, `ownership_basis`, `ownership_evidence_ref`, `consent_evidence_ref` i `uuid_credit`. Els imports han de quadrar amb el total. La referència fiscal o l’alumne no es converteixen en titulars bancaris per defecte; les terceres persones i cessions necessiten el consentiment acreditat que exigeix el verificador.

Opcionalment, un tram pot afegir `credit_ownership_bindings` per identificar explícitament el dret sobre crèdits intermedis ja aplicats: llista d’1 a 50 objectes amb els sis camps exactes `uuid_credit`, `owner_type`, `owner_ref`, `ownership_basis`, `ownership_evidence_ref` i `consent_evidence_ref`, màxim 100 entrades per document. No s’hi pot repetir una UUID dins del tram ni el seu `uuid_credit` directe. El titular signat coincideix amb el del tram; DIRECT exigeix el beneficiari correcte i THIRD_PARTY/ASSIGNMENT el consentiment propi del crèdit. L’atestador comprova el dret sobre aquella UUID concreta; un extracte de la devolució no ho prova tot sol. El lector no infereix propietat del NIF fiscal ni transforma BILLING_PARTY en PERSON/ENTITY. [Contracte i exemple](../../documentacio/04-casos-us/UC-028/05-font-acreditada-i-operacio-2026-10-28.md).

L’eina preserva aquest camp i el signa com la resta de l’assignació; la comprovació canònica del receptor s’executa abans de publicar-lo. Ometre’l manté les atestacions existents sense afegir camps ni canviar hashes. Un crèdit intermedi legacy sense el dret explícit continuarà rebutjat pel lector, encara que els imports quadrin.

L’eina deriva `source_evidence_sha256` dels bytes del document privat, fixa `verified_at` amb el moment de la comprovació/signatura i rebutja cronologia inconsistent, valors monetaris numèrics, camps addicionals o contractes incomplets. La signatura cobreix totes les dades. Cap camp `bank_verified=true`, actor del navegador o booleà de confirmació concedeix autoritat.

El document de prova ha d’identificar el retorn assentat i custodiar-se pel responsable independent. Un hash només vincula bytes: no certifica per si sol que el banc hagi executat l’operació. Abans de signar, el responsable verifica el retorn, la destinació, els titulars, l’import, la distribució i les referències de consentiment/autoritat aplicables.

## Ordres

Publicar una atestació en una carpeta privada independent:

```bash
php tools/uc028/attest-refund-evidence.php --attest \
  --config=/private/independent/policy.json \
  --payload=/private/independent/refund-facts.json \
  --source=/private/independent/source-document \
  --output=/private/independent/refund-attestation.json
```

Comprovar una atestació existent i la font, **sense llegir ni necessitar el fitxer de clau privada**:

```bash
php tools/uc028/attest-refund-evidence.php --check \
  --config=/private/independent/policy.json \
  --document=/private/independent/refund-attestation.json \
  --source=/private/independent/source-document
```

Les sortides només contenen estat, identificador opac d’evidència i indicadors de publicació/reutilització; no retornen la signatura, el document, les dades bancàries, el titular o la clau. Exit `0`: operació acreditada; `1`: validació/custòdia/signatura rebutjada; `2`: arguments invàlids.

La publicació usa un fitxer privat temporal i un enllaç exclusiu dins de la mateixa carpeta: mai sobreescriu la destinació. Un reintent amb la mateixa política, fets, font i **mateix output** recupera els bytes originals, inclosos la signatura i `verified_at`. Si els fets o la prova canvien, retorna conflicte. Després d’un ACK perdut, repetir el mateix output; no generar una nova identitat de retorn ni un segon document per evitar el conflicte.

## Entrada posterior a PAY

Només l’**atestació signada i la prova original** es poden traslladar pel canal privat aprovat. La clau privada no viatja. PAY comprova de nou autoritat, ambient, mètode/proveïdor, signatura, hashes i esquema mitjançant `sif/scripts/import-refund-evidence.php --check|--import`. L’importador no crea cap pagament. El registre econòmic exigeix després la previsualització, revalidació de fons/procedència, confirmació i recuperació UC028.

Els comandaments anteriors documenten el contracte; no s’han executat amb documents, claus o retorns reals. Cap DDL, desplegament, FTP, flag, ordre bancària ni correu forma part de l’eina.

## Proves reproduïbles

```bash
php -l tools/uc028/attest-refund-evidence.php
php tools/uc028/tests/test-independent-attestor.php
```

Les proves natives i de subprocessos CLI generen claus **efímeres de fixture**, fets i documents sintètics en un directori temporal 0700. Comproven compatibilitat amb el verificador receptor real, autoritat/ambient/mètode/proveïdor, correspondència de claus, permisos, symlinks, custòdia fora de PAY, immutabilitat i absència de material privat a stdout/stderr. No utilitzen BD o xarxa i no qualifiquen l’operador, el banc o l’entorn real.

## Reproducció de la dependència compartida #903

La prova següent és una evidència de bloqueig del consumidor compartit, separada de les proves del productor:

```bash
php tools/uc028/tests/reproduce-shared-consumer-dependency.php
php tools/uc028/tests/reproduce-shared-consumer-dependency.php /private/review/EnrollmentFundMovementRepository-at-owner-head.php
```

Executa la classe real del repositori contra un PDO amb SQL simulat i llista estricta de consultes, sense connexió de BD. La fixture conté 100,00 € d’origen, un REFUND previ de 10,00 € amb procedència existent i una petició posterior de crèdit de 90,00 €. El control amb origen `EXTERNAL_ALLOCATION` ha de passar; el cas amb origen `INTERNAL_TRANSFER` reprodueix el conflicte del consumidor compartit. La fixture és un REFUND ja persistit; no simula la validació externa prèvia ni el journal UC028 complet. El guard compartit revisat no consulta cap d’aquests dos elements abans de rebutjar la font indirecta. Aquesta prova no afirma haver executat una devolució bancària ni tot el workflow UC028.

Exit `1` amb `FAIL_REPRODUCED_OWNER_CHANGE_REQUIRED` significa **defecte reproduït**, no PASS funcional. Exit `2` indica que la reproducció és invàlida. Exit `0` indica que el bloqueig no s’ha reproduït i exigeix revisar el nou comportament. Ambdós escenaris fan rollback, comproven la restauració de la fixture i registren zero commits econòmics.

Tall comprovat: main `ebc252d5fbe687741405b14262c1feddb821b272`, blob `2f11eb5ad5c4a9cbc4e9aa67749afb0614e7a3d5`; owner #903 head `34b1f6907ce37698620e2a2b7a8b9590fe3537fe`, blob `dba44f416f728ae7948878738a4a38b66056f0d8`. La PR owner continua oberta i el seu canvi no està integrat. No modificar el ledger compartit des d’aquest lot sense coordinar-ne la propietat.

### Proposta concreta per revisar amb l’owner

`owner-handoff-903.patch` és un **adjunt documental no aplicat**, construït contra el blob de #903 anterior. No constitueix una implementació integrada, una autorització d’aplicació ni una resolució del bloqueig. El fitxer productiu `EnrollmentFundMovementRepository.php` d’aquest lot continua intacte.

La proposta limita el canvi al consumidor amb procedència ja existent: només si el consumidor és REFUND i la seva font requereix procedència indirecta, delega en `RefundRegistrationMonetaryLineage::assertCompletedRefund(PDO, movementUuid)`. Aquesta API nova de UC028 exigeix cas `COMPLETED`, integritat del journal i hash de l’evidència, identitat del cas/actor/ambient, metadades del rebut, totes les assignacions i tots els efectes/procedències del pla. Una classe absent o un retorn `false` conserva el rebuig estricte anterior; un cas inconsistent continua donant error. No amplia l’assignador FIFO, no reconeix un prefix o booleà com a autoritat i no autoritza un consumidor nou o un cas `PREVIEWED`.

**Validació històrica executada de la proposta contra el head owner:** revisió estàtica independent; comprovació sintàctica PHP de la còpia temporal; control directe i rebuig històric sense cas UC028 acreditat; **52 PASS / 0 FAIL** en l’assaig temporal següent. Inclou 42 regressions existents, el workflow real transfer100 → REFUND10 amb journal `COMPLETED` → sortida `CREDIT_CREATE`90 i replay, un REFUND des de crèdit monetari aplicat i vuit rebutjos sense nou commit: cas absent, `PREVIEWED`, hash de cas, hash d’evidència, pla alterat, procedència parcial, actor i rebut divergents. La fixture de transferència passa pel verificador Ed25519 real amb clau efímera. El registre de crèdit usa un `credit_balance` sintètic `ACTIVE`, com exigeix el contracte previ del writer compartit; no prova tot el procés de creació de crèdits.

```bash
php tools/uc028/tests/test-owner-handoff-903.php /private/review/EnrollmentFundMovementRepository-owner-candidate.php
```

El fitxer de candidat és una còpia temporal fora del repositori del blob #903, amb únicament el hunk documental. En aquell tall, l’assaig exigeix el blob resultant `f67067b419d7d3e52c92fa1db4ef21e0fc91d295`; no aplica el patch. La versió actual del runner també admet la candidata reconciliada sobre main documentada a continuació. Reutilitza les fixtures del runner UC028, el workflow, gateway, journal, repositoris i procedència reals, amb PDO de SQL simulat i notificació sintètica. Les dues regressions que afirmen expressament el bloqueig de **main sense adaptar** se substitueixen en aquest assaig pels casos positius del candidat; es continuen executant al runner principal sobre main.

**Continua NO EXECUTAT:** aplicar/publicar la proposta a la branca propietària, integrar-la a main, prova amb MySQL/concurrència i entorn operatiu. L’owner ha de reconciliar el seu head amb main i el lot UC028 i revalidar el candidat final abans d’acceptar-lo. Les proves de la còpia temporal no resolen la dependència publicada ni autoritzen activació. La reproducció anterior conserva la fixture històrica sense journal UC028 complet i segueix rebutjant-la fins i tot amb l’adaptació.


### Continuació reconciliada amb main i lectors de productors

**SUPERADA PARCIALMENT PER aquest apartat** la proposta com a punt de partida
únic sobre #903. Aquell head és anterior al filtre de scope integrat a main:
no se n'ha de copiar el fitxer sencer. `owner-handoff-903-main.patch` conté el
mateix hunk de 14 línies sobre el blob main
`2f11eb5ad5c4a9cbc4e9aa67749afb0614e7a3d5`, conservant les millores actuals.
La còpia temporal resultant té blob
`20ba6e18edf8d7678cae4e45aa379731df1dba90`. Cap dels dos adjunts s'ha aplicat
al codi canònic ni a la branca propietària.

```sh
php tools/uc028/tests/test-owner-handoff-903.php /private/review/EnrollmentFundMovementRepository-main-candidate.php
```

El runner comprova el blob exacte abans d'executar el repositori. La continuació
usa també els lectors CourseChange/Cancellation i les empremtes immutables
fixades al cas. El recompte final i les versions executades figuren a
l'[índex d'evidència](../../documentacio/05-proves-i-evidencies/UC-028/2026-10-28-development/README.md)
i al [dossier 06](../../documentacio/04-casos-us/UC-028/06-procedencia-monetaria-2026-10-28.md).
Les proves del candidat no substitueixen el bloqueig funcional del main intacte.

Hi ha una limitació prèvia i diferent del repositori main: `CREDIT_CREATE` amb
scope de factura rebutja un traspàs ordinari sense `DESTINATION_UUID_FACTURA`
encara que no hi hagi cap REFUND. Aquest control crea el traspàs amb el mètode
econòmic canònic i reprodueix el 409, amb rollback i cap commit addicional:

```sh
php tools/uc028/tests/reproduce-unscoped-course-credit-dependency.php sif/src/Repository/EnrollmentFundMovementRepository.php
```

El runner retorna 0 quan ha reproduït exactament la limitació esperada; això
és **PASS de la reproducció, FAIL de capacitat funcional** del consumidor.
No acredita un crèdit posterior reeixit. Només accepta el blob main indicat;
la versió més antiga de #903 no té el mateix filtre. El hunk de REFUND no
pretén corregir aquest contracte d'altres consumidors. La dependència continua
separada a #739/#927 i no es presenta com un error introduït per UC028.
