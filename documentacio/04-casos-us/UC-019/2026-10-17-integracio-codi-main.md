# UC-019 / UC-019a / UC-019b — integració de codi a main (17/10/2026)

**Tall verificat:** `main@7c26dde0f0887350b9d6a53cdb06354c2c826316`. **Estat:** codi de les PR nuclears INTEGRAT, proves d'entorn i operació encara **NO-GO**. Autorització explícita de fusionar branques de codi, **no** de desplegar, aplicar migracions, enviar correus, activar flags o iniciar cobraments.

## PR i SHA realment fusionats

| Font | Commit de fusió | Abast de codi |
| --- | --- | --- |
| #1025 | `44a360f1af8f18d5d172bd16ed2f71b35241851b` | lector tarifa USOC per curs/edició, identitat d'expedient i guardrails UC-019b, proves i diagnosi |
| #991 | `8825ebab843c7654ab0d828e71b6fa09087d6c74` | identitat exacta del snapshot de la intenció |
| #1033 | `d62aa464a578a53a29b91347f5f04a01dcc250b2` | hash de termes i vincle exacte amb factura de l'alumne |
| #1036 | `31f60eeddc10f329ec202f0b7886756b0f8bc14f` | precisió monetària del constructor fiscal i worker Redsys |
| #867 | `63fdb279998ba77472bb9bfb89163456830f4c7d` | entrada exacta d'entitat i idempotència en expedient de dues potes |
| #1004 | `252cb7514c709f800c64b14638e5df1cfabff8e3` | secretaria USOC, journal, CAS WEB, cua, notificacions, token usoc2, oferta de denegació; gates DEV OFF |
| #1057 (font parcial #968) | `7c26dde0f0887350b9d6a53cdb06354c2c826316` | impedeix crear intencions USOC mitjançant l'API Redsys genèrica; la resta d'UC-051 continua fora d'aquest lot |

Les PR 991/1033/1036/867 es van reconciliar sobre main preservant blobs exactes i arxivant els HEAD antics. A #1004, 45 fitxers originals es van preservar literalment, el registre de decisions es va adaptar additivament, el selector PAY va combinar UC-106 v1/legacy amb usoc2 i es va conservar el test UC-106 vigent a main. La documentació i les decisions versionades continuen en les carpetes de la UC; `original/` i `codi-drive/` intactes. Cap branca s'ha confós amb un desplegament.

## Recorregut tècnic integrat, no activat

- **Afiliació ordinària:** WEB registra AFFILIATE_DISCOUNT, secretaria acredita afiliació (`TIPUS_DESC=4`, `VALID_DESC=1`) i PAY llegeix tarifa del curs/edició. L'alumne deu el net complet; USOC no és pagador.
- **Curs finançat:** WEB conserva quote de conveni amb `base - discount = 10.00 + entity_amount`. Redsys només cobra la part de l'alumne; el SIF emet la factura corresponent. La factura a l'entitat es crea separadament sense registrar-ne un cobrament fictici; posterior pagament real i conciliació són operacions independents.
- **Secretaria i denegació:** cua/intranet amb sessió/rol/CSRF → SIF HMAC → journal REQUESTED → WEB CAS en InnoDB → SIF COMMITTED → outbox. Un reintent conserva el requestId; un SMTP ambigu no s'envia de nou automàticament. Una denegació crea una oferta AP/ordinària amb traça sense considerar USOC pagadora; el lliurament de token és accés precheckout, no permís de cobrament.
- **Barrera de bypass:** la ruta genèrica `/api/redsys/intents/create.php` rebutja font USOC i altres circuits específics; cal passar pel preflight d'origen.
- **Recuperació:** inconsistència d'identitat, curs, estat, pagadors, diners o quote caducada/revocada → fail-closed i incidència. Cap reescriptura de factures emeses ni nou DS_ORDER sense conciliació.

## Verificació postmerge i gates

**PASS estàtic realitzat en aquest torn:** 18/18 comprovacions d'identitat de blobs canònics, integritat del selector UC106, decisions i dependències declarades. L'inventari del manifest PAY-DEV sobre el mateix main troba **701 runtime SIF** i **0 sense declarar**. La tarifa WEB USOC i els nous serveis/worker de secretaria també figuren al manifest.

**Històric de proves:** les PR d'origen aportaven regressions PHP/Node amb dobles PDO, fixtures sintètiques i lints amb SHA fixats. Aquests PASS són **evidència de l'origin**, no execució repetida en aquesta consolidació. **GitHub Actions** al head 7c26dde0f0887350b9d6a53cdb06354c2c826316: sis workflows `completed/failure`; dos jobs mostrejats (runs `38982915751`, `38982915846`) reporten `steps=[]`. No es pot atribuir FAIL a una asserció concreta ni declarar CI verda. No s'ha executat MySQL de dues sessions, WEB/INTRA/PAY HTTP/rol/CSRF/HMAC, SMTP real, Redsys sandbox, fiscalitat/PDF/AEAT ni E2E DEV/PRE/PROD.

## Pendents de codi i decisions abans de GO

1. [#1058](https://github.com/orgmeriemprismacat-del/verifactu/issues/1058): preu original/net de l'afiliació ordinària no congelat en un snapshot d'alta inequívoc; la tarifa actual pot haver canviat.
2. La mateixa issue documenta el bloqueig d'una oferta AP després de denegar USOC: `UsocSecretaryLegacyWriter` desa `TIPUS_DESC=1, VALID_DESC=2`, però el checkout AP de `RedsysCoursePaymentIntentService` exigeix `VALID_DESC=1`. **No** acceptar `VALID_DESC=2` indiscriminadament: cal lector fiable de l'oferta immutable i regressió de cobrament.
3. Integrar només deltes addicionals quan siguin vigents: #906/#907 són antics adaptadors de la pantalla genèrica i han de contrastar-se amb la pantalla dedicada de #1004; no restaurar una segona via legacy. #963 tracta fallback CJ/novell, #996 documents 5–8, #978 promocions temporals, i la resta de #968 callbacks UC-051; **no** declarar-les absorbides per aquesta UC.
4. Quan hi hagi autorització expressa separada: verificar esquema i grants WEB/SIF, aplicar migracions en ordre i entorn correcte, configurar secrets HMAC/SMTP i flags DEV, provar corredors Redsys/retries, dues factures i recuperació d'errors. **Sense cap d'aquestes accions en el merge de codi.**

**Veredicte:** codi dels fronts nuclears de UC-019 INTEGRAT A MAIN; **UC-019 funcional/operativa encara PARCIAL, NO-GO de desplegament i activació**. No inferir compleció per un SHA, un document o una classe.
