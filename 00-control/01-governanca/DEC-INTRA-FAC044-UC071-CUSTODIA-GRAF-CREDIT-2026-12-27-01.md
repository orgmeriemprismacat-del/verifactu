# DEC-INTRA-FAC044-UC071-CUSTODIA-GRAF-CREDIT-2026-12-27-01 — connexió UC071 i terminals monetaris històrics

- Data: 27/12/2026.
- Mandat de Meriem: acabar la implementació de Gestió de devolucions, inclosos REGAL, consums externs i productor fiscal automàtic UC071; integrar codi a main, mode transitori, cap flag activat.
- Seguiment de DEC-INTRA-FAC044-RESIDUAL-EXTERNAL-PRODUCER-2026-12-27-01 i del marc canònic de UC071/UC028/UC006. Cap canvi del criteri de negoci o de fiscalitat; no suplanta l'aprovació independent.
- Base revisada: `7e6cdaa1aadfc46ad676f6897581d1f604edf970`. Impacte: FAC-044, AL-011; lectura compartida FAC-017, FAC-002 i FAC-036.

## Implementació de codi

1. UC071: abans de PREPARED es comprova el productor natiu d'acreditació de cada arrel de cobrament (inclosa la font comptable quan procedeix) i l'obligació comercial actual del WEB. Entre cada efecte fiscal natiu es revalida el bloqueig PAY, les sessions i l'evidència independent dins les transaccions i els locks existents. No recurs a una aprovació calculada des del preview.
2. La preparació WEB V2 vincula explícitament la intenció RECTIFY_AND_REISSUE, l'abast de factura i la referència d'aprovació, abans que existeixin UUID de documents; conserva V1 per als plans ordinaris o amb efectes fiscals ja acreditats. El consumidor comprova els mateixos camps i el hash original del job. No s'activa cap matrícula de destí des de la preparació.
3. `TransitionalCourseChangeApprovedRuntime` connecta el lector privat, les fonts independents i l'ACL real de Consulta alumne a l'owner #2007. L'script `sif/scripts/process-transitional-course-change.php` ofereix fases explícites NEW, RECOVER de projecció, ACADEMIC i CLOSE_WEB; reutilitza ConnectionFactory i el writer natiu, no una API nova. El motiu de prova queda signat en pla original i cada UUID generat es vincula exclusivament a checkpoints reals.
4. El graf històric reconeix devolucions UC028 ja completades després de traspassos encadenats si tots els orígens de la porció consumida pertanyen inequívocament a la mateixa F1; la sortida externa no es resta una segona vegada del membre original. Les devolucions continuen exigint rebut i assignacions completes, propietari UC028 i IDPAG compatible.
5. Les sortides CREDIT_CREATE obren el lector natiu de backing UC006/UC028. Admet només crèdit monetari no legacy amb totes les arrels autoritzades pel graf observat, saldo ACTIVE/USED, aplicacions de compensació externes completes i terminals: identitat de rebut, totes les línies i assignacions, EUR, cronologia, absència de reversions/descendents orfes i conservació exacta original=disponible+aplicat. No s'utilitza el nou cobrament per tornar a gastar un crèdit o per reescriure moviments/factures. El saldo fiscal i el saldo net es mantenen separats en FAC044 custòdia, incloent la selecció multi-F1. Es conserva l'arrel fiscal immutable.
6. No es creen taules, flags, credencials, rutes HTTP ni nous escriptors de diners. El REGAL existent de la decisió anterior no es modifica; regressions locals executades.

## Contracte privat UC071 (no desplegat ni activat)

Només CLI DEV, amb la frontera transicional ja qualificada i AEAT/enviament fiscal QR OFF segons configuració. Es reutilitzen els tres certificats públics RSA diferents ja definits per a evidència independent: SIF_DEV_ENROLLMENT_APPROVAL_PUBLIC_KEY, SIF_DEV_ENROLLMENT_OBLIGATION_PUBLIC_KEY i SIF_DEV_ENROLLMENT_OWNERSHIP_PUBLIC_KEY. No es canvien valors. Cada signatura és RSA/SHA256 del domini UTF-8 `SIF/DEV/UC071/1/ROLE\\n` concatenat amb els bytes JSON originals, codificada base64. Les claus privades pertanyen exclusivament als propietaris independents.

Directori privat `sif/private/uc071-approved/`, amb el nom SHA256 de l'operation_key i parella `.lock` estable + `.json` privada mode 0600. Qualsevol publicació/renovació/retirada s'ha de coordinar amb el mateix lock estable; no es pot reemplaçar el lock ni canviar el pla original després d'un checkpoint. Durant la invocació es manté el lock exclusiu i el hash del paquet; cada lector comprova l'expiració i l'ACL vigent. No es genera cap evidència fictícia. La font publicadora automàtica i el seu circuit d'autorització encara requereixen connexió amb la preparació nativa.

JSON exterior: tres entrades APPROVAL, OBLIGATION, OWNERSHIP, cadascuna amb `json` (cadena de bytes UTF-8) i `signature`. Cada document intern: `operation_key`, `approval_sha256` (digest canònic del pla original), `issued`, `expires` (Unix, finestra màxima de 900 s), `proof`. APPROVAL.proof és el pla original complet natiu sense event assignat. OBLIGATION.proof conté `protection_by_scope` (mapa hash del scope actual a prova real), `channel_new` i `channel_recovery` (proves independents dels set fets requerits per TransitionalCourseChangePaymentGate més evidence_ref). OWNERSHIP.proof conté `receipt_scope_hashes` i `accounting_scope_hashes` (llistes d'empremtes exactes de les proves canòniques read live). Les empremtes de scope s'obtenen amb `TransitionalCourseChangeApprovedRuntime::scopeHash`; no s'accepten titularitats per DNI/nom, un booleà genèric ni un event aportat pel client.

Invocacions explícites, no registrar com a cron automàtic sense el productor i l'autorització qualificats:
- `php sif/scripts/process-transitional-course-change.php --new OPERATION_KEY`
- `php sif/scripts/process-transitional-course-change.php --recover-projection OPERATION_KEY`
- `php sif/scripts/process-transitional-course-change.php --academic OPERATION_KEY`
- `php sif/scripts/process-transitional-course-change.php --close-web OPERATION_KEY`

NEW mai es reutilitza per recuperar un event monetari ja existent. Si PREPARED fiscal existeix però encara no existeix event monetari, reconciliar amb la mateixa clau i el mateix pla. RESUME/ACK Moodle i comunicacions segueixen propietaris existents, sense inventar un callback de finalització o enviar avisos.

## Alternatives descartades i límits

No donar via lliure a traspassos entre factures diferents, propietaris legacy de crèdit BILLING_PARTY sense binding independent, crèdits promocionals, compensacions entrants, consum ulterior de compensacions externes, cobraments retornats directament des de crèdit, reversions complexes o grafs amb arrels desconegudes. No aplicar un càlcul FIFO inventat ni modificar la titularitat per inferència. Els casos fora de l'abast segueixen REVIEW i no s'emeten documents ni es gasten diners per saltar-se aquests controls.
El runtime requereix un destí real ja en PAID_DESTINATION_STAGED. El productor que crea/stageja aquest destí i publica el paquet independent des de WEB/INTRA, i la composició Moodle/ACK final, encara no estan connectats automàticament; no es considera UC071 end-to-end acabat. No assegurar l'exclusió de la resta de canals a partir d'un camp del formulari.

## Evidència i estat

IMPLEMENTAT parcial en codi:
- PHP WASM 8.5.13 lint dels fitxers PHP nous/modificats.
- 9 scripts no-db PASS: manual-historical-consumption-graph, fac044-course-change-approved-runtime, fac044-course-change-fiscal-producer, fac044-course-change-fiscal-handoff, fac044-course-change-multi-fiscal-handoff, fac044-custody-prior-multi-scope, fac044-disposition, fac044-regal-principal-account, fac044-regal-principal. Inclou signatures RSA efímeres, manipulació/dominis/caducitat, V2, graf extern, crèdit i proves de conservació. Són proves locals, no diners ni evidència operativa.
- MySQL 8, WEB/INTRA/PAY, concurrència real, ACL i certificats de l'entorn, QA de Moodle, documents fiscals reals i validació fiscal: **NV**. Cap migració executada; cap flag activat, cap cron instal·lat, cap desplegament i cap operació econòmica executada.
- Integració de codi expressament autoritzada amb controls intactes; **NO GO operatiu**.

Manifest de codi PAY-DEV: incorporades també 76 rutes del circuit/dependències (classes ja presents i contrastades a main, les dues noves classes i l'script privat nou). La inclusió no desplega ni activa el runtime ni aplica la migració prèvia. No és una qualificació completa del paquet ni dels serveis externs.
