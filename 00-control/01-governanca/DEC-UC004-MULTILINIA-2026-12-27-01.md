# DEC-UC004-MULTILINIA-2026-12-27-01 · Model de línies lliures i descomptes de factura abans de pagar

**ACORDADA expressament per Meriem el 27/12/2026:** a UC004, la primera línia conté el curs, detall automàtic «Realitzat per: Anna Garcia, Pol Fernandez i Marta López.» ampliable, import calculat de les matrícules i descompte de grup editable; es poden afegir línies lliures. Caselles Emesa abans de pagar (obligatòria) i Factura electrònica, observacions per defecte «Factura abans de realitzar pagament». Mateix curs i edició per a les matrícules, sense convocatòria a la factura. Vincle individual immutable. Integració a main en mode transitori, cap flag activat.

**SUPERADA PARCIALMENT PER aquesta decisió** la limitació a una única línia per document de DEC-UC004-LINIA-AGRUPADA-2026-12-25-01 i DEC-UC004-LINIA-ESBORRANY-AUTORITZACIO-2026-12-27-01: la línia del curs segueix agrupada. Es preserva l'històric, el receptor fiscal, l'ACL i l'acceptació explícita. No s'autoritza cap escriptura nova pel fet d'aprovar el model.

## Model implementat en aquest increment

- INTRANET pas 3: primera línia de curs amb import inicial, descompte de grup editable i import net; fins a 29 línies lliures amb concepte, detalls, import inicial, descompte, classificació IVA explícita i total per línia. L'import general inclou IVA; càlcul informatiu local en cèntims, dades de curs conservades quan una línia és incompleta. Els canvis invaliden l'acceptació anterior. Es manté el shell comú, E_FACT, EMESA_ABANS_COBRAMENT, observacions i contacte temporal per factura.
- V7 signat HMAC (UC004_MULTILINE_V1) quan hi ha descompte addicional o línies lliures. Sense canvis econòmics, es conserva V5/V6 i la seva identitat i circuit. PAY rellegeix A_PAGAR (que ja incorpora descomptes comercials previs); no permet declarar curs, participant ni preu original. Descompte addicional repartit proporcionalment sobre els imports actuals amb restes majors i desempat per ID, sense decimals de coma flotant, sense capacitats negatives o nul·les. No alterar A_PAGAR des de preview. Línies lliures sense origen acadèmic; receptor fiscal titular del seu saldo; IVA E1/4/10/21 com a declaració explícita, no exempció per defecte. **PENDENT VALIDACIÓ FISCAL** de la qualificació de cada línia lliure i de la representació del descompte en emissió/document fiscal.
- El context de preview congela els imports bruts/descomptes/nets de cada matrícula i els imports/ordre/entitat de les línies lliures. El fingerprint cobreix declaració, imports, detalls, relacions i titularitat. La revalidació central reconstrueix del manifest; rebutja discrepàncies. Les línies, base, descompte, quota IVA i total passen el validador fiscal i FiscalMapper en les proves locals. Sense cap alta/seqüència/registre/pagament. La confirmació no pot transformar unilateralment una línia lliure en una matrícula.
- **Límit explícit:** UC004_ISSUE_MULTILINE_SETTLEMENT_BLOCKED és una barrera de codi (no flag). La previsualització V7 es pot consultar, però no s'emet ni s'enregistra cap nova factura V7 fins que els propietaris econòmics i de rectificació estiguin connectats. El circuit V5/V6 continua igual, subjecte a les portes existents.

## Pendents de codi, no només de proves

1. Propietari de saldo comercial: una reducció addicional no és un romanent per facturar. A_PAGAR, reserves, operacions, ACK i projecció WEB han de distingir brut, descompte ja existent, descompte nou congelat i net de cada matrícula, també en PACK/GRUP/USOC i terminals de cobrament. Vincular escriptures i eventual outbox amb bloqueig/idempotència, no reescriure matrícula des de preview.
2. Propietari de cobrament per línia lliure de l'entitat: payment_allocation identifica factura, no partida; enrollment_fund_movement només identifica matrícula. Cal una atribució durable i conciliable de cada arrel de cobrament, sense inventar lot acadèmic, i conservar separació de saldos, cobraments parcials, transferència conjunta, Redsys, romanents i devolucions. Les consultes actuals GroupedUc004Coverage, OrderedEnrollmentPaymentPlan, InvoicePaymentLinkScope, OrdinaryEnrollmentPaymentProjection i terminals exigeixen que la suma de capacitats de matrícula coincideixi amb el total fiscal; aquesta invariant no val quan hi ha línies de l'entitat.
3. Rectificatives per diferències i substitució: propietari de la cadena per membre i línia independent, tipus IVA/base/quota de la línia original acreditats, descompte congelat, límit acumulat, assignació/net per arrel i retorn només de fons atribuïts. Connectar Baixes/Gestió de devolucions i conservar línies lliures alienes a la baixa. Validar documents, correu i PDF, i evitar dividir automàticament el descompte del curs de manera que contradigui la línia agrupada. Retirar la barrera només quan aquests circuits hagin estat implementats en la mateixa release.

**Alternatives descartades:** emetre V7 i esperar una migració per arreglar el saldo; assignar l'import de les línies lliures a un alumne, barrejar descompte amb pagament o fer una segona factura encoberta; desactivar controls, activar flags o modificar factures ja emeses. Totes poden provocar desquadraments irreversibles o doble facturació.

## Evidència i estat

IMPLEMENTAT PARCIALMENT (UI, V7 autenticada, model i previsualització, barrera d'emissió i propietat congelada d'esborrany). PHP WASM: 22 comprovacions noves pures, cinc comprovacions d'integració SQLite de previsualització/confirmació bloquejada, regressions agrupada, contacte, preflight/recuperació, 77 frontera HTTP i autorització directes PASS. Node: 13 proves incloent 14 comprovacions inicials (fixtures offline); lint dels PHP i JS; manifest de PAY actualitzat. No és una prova amb dades reals, ni acreditació de cobrament o rectificació V7.

**NO GO per emissió V7.** MySQL8 real, HTTP amb sessió, visual DEV, PDF/SMTP, TPV, projeccions i rectificatives reals: NV. Cap migració executada, cap flag ni secret modificat, cap desplegament ni emissió real. No donar per implementada completament UC004 multilínia. FAC-009/FAC-037.

## Increment de liquidació — 27/12/2026

**ACORDAT per Meriem:** completar emissió, cobrament total/parcial,
rectificació per diferències/substitució i devolució de la factura multilínia,
respectant descomptes i línies lliures; mode transitori, cap flag activat.
**IMPLEMENTAT PARCIALMENT:** `Uc004MultilineEconomicPlan` deriva el mapa
econòmic per matrícula i línia independent del receptor des del manifest V7
real, conserva els cèntims i exposa la topologia a la previsualització PAY
sense mutar WEB/SIF. Una factura sense declaració econòmica nova segueix V5/V6.
El pla de treball distingeix saldo pendent i excés a retornar per titular;
les rectificacions redueixen la base neta i mantenen l'IVA per línia. El pla
proposa ordre de matrícula i després de línia per als rebuts globals; un
cobrament individual requereix el repartiment explícit autoritzat. No és una
nova autorització de negoci del cobrament. El retorn s'ha d'atribuir a la
mateixa arrel de cobrament, sense traspassar excessos a altres titulars.

`Uc004MultilineEconomicJournal` i la migració additiva
`2026_12_27_999006_uc004_multiline_economic.sql` aporten persistència
append-only, verificació de l'acceptació i ALTA originals, de les
relacions/matrícules, document rectificatiu i línies, rebut natiu i lots
de matrícula (proveniència exacta del refund directe), relectura i reintent
exactes dins la transacció propietària. **No és encara un terminal**:
no crea rebuts, no emet R, no autoritza devolucions, no inventa moviments
acadèmics; requereix un productor real de l'evidència. Els rebuts mixtos,
proveniència indirecta i atribucions externes no acreditades es rebutgen.

**PENDENT A NIVELL DE CODI:** producció atòmica de la prova fiscal de
rectificació V7 (inclosa base de substitució successiva), integració del
journal amb PaymentService/terminals Redsys i transferència, reconciliació
amb projecció comercial WEB quan s'edita el descompte, autorització
i prova del rebut arrel de la línia lliure de l'entitat des de Baixes i
Gestió de devolucions. Les diferències d'arrodoniment de quota IVA entre
bases successives requereixen comprovació del mapper fiscal, no ajustar
imports acceptats a posteriori. La barrera d'emissió V7 es manté
fins que aquests propietaris estan connectats; no significa que faltin
només proves. Sense canvis als flags, ACL, configuració/credencials,
numeració fiscal o terminal anterior.

**PROVAT LOCALMENT:** suite fiscal/econòmica sense BD, journal SQLite
aïllat (lectures, insercions, reintents, rebuig d'operacions orfes,
proveniència directa, rollback), preflight/recuperació SQLite, 9 tests Node
de pantalla/contracte. Lint PHP. **PENDENT:** execució SQL MySQL real,
concurrència, prova FTP/DEV/PRE, PDF, Redsys i AEAT; no desplegat, no GO.
