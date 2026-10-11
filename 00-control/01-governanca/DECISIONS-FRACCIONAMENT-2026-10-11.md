# Decisions aprovades — pagaments fraccionats i cobertura fiscal

**Data:** 2026-10-11  
**Tipus:** consolidació de decisions funcionals expressament comunicades per la responsable del projecte.  
**Estat:** ACORDADES com a regles de negoci; integració i qualificació fiscal **NO-GO** fins a comprovacions requerides.  
**Font de consolidació:** instruccions de la responsable en converses del 2026-10-11 i contrast amb les PR [#622](https://github.com/orgmeriemprismacat-del/verifactu/pull/622) i [#631](https://github.com/orgmeriemprismacat-del/verifactu/pull/631). Aquest document és el registre durable: no depèn de la memòria del xat.

## Regles funcionals aprovades

### DEC-FRAC-2026-10-11-01 — Cobrament i factura sense doble cobertura

Un cobrament **realment confirmat** genera una nova factura per la part que **encara no està coberta per una factura vàlidament emesa**, quan correspon emetre-la legalment. Les factures de fraccions anteriors no bloquegen la següent factura: dues fraccions de 50 i 40 EUR poden donar lloc a factures independents de 50 i 40 EUR. Si hi ha factura prèvia emesa per la totalitat (per exemple, factura manual d'empresa abans de pagar), cada cobrament posterior s'assigna a la factura existent sense emetre'n una altra. Una inscripció pot tenir múltiples factures i pagaments.

Una factura prèvia només parcialment pendent admet imputació del rebut fins al saldo no cobrat; el romanent realment cobrat i no cobert exigeix una decisió d'emissió sense duplicar imports. Contrastos d'exemple: factura 50 EUR amb 20 cobrats, rebut nou 50 EUR → 30 a factura existent i 20 de nova cobertura, **sempre subjecte a elegibilitat fiscal i conciliació completa**.

### DEC-FRAC-2026-10-11-02 — El temps acadèmic no crea diners ni factures fictícies

Es permet fraccionar **abans i després** de començar el curs. Els cobraments previs es classifiquen com a anticipaments quan escau; els posteriors, com a fraccions ordinàries. La data d'inici o finalització acadèmica **no genera per si sola** un cobrament, ni una nova factura per la part impagada. La resta pendent es manté com a deute reclamable, amb venciments i morositat separats. Les excepcions d'obligació d'expedir factura abans del cobrament requereixen anàlisi fiscal per tipus de destinatari i fet imposable.

### DEC-FRAC-2026-10-11-03 — Preu original, descomptes i import final

Les factures han de reflectir el **preu original** en una línia i els **descomptes aplicats** en línia o línies diferenciades. El preu final de la inscripció i l'import concret de cada fracció no són el mateix. El descompte comercial s'ha de repartir sense aplicar-lo íntegrament a cada fracció i sense perdre ni duplicar cèntims. Les regles exactes de repartiment i la seva implementació s'han de contrastar amb la PR #622; no inferir-ne proves E2E.

Descomptes ordinaris identificats: Alumne PrisMa/exalumne, Carnet Jove, afiliació USOC, família nombrosa, família monoparental, discapacitat, violència de gènere i altres descomptes aprovats del catàleg. Els codis promocionals poden ser únics o acumulatius segons les seves condicions; no pressuposar que sempre s'acumulen.

### DEC-FRAC-2026-10-11-04 — Curs personalitzat USOC ≠ descompte d'afiliació

En el curs personalitzat facturat amb intervenció d'USOC, **l'alumne abona 10 EUR i USOC la resta**: són dues fonts de pagament que s'han de traçar per separat. **Això NO és** el descompte ordinari per afiliació USOC, que redueix el preu comercial com els altres descomptes. El disseny fiscal concret de receptors, factures, títols de cobrament i assignació entre les dues parts necessita revisió per cas abans de donar-lo per resolt.

### DEC-FRAC-2026-10-11-05 — Traçabilitat de fons, baixes i rectificacions

Cada pagament conserva la identitat i procedència, i la seva assignació a factura, línia, inscripció i pagador quan pertoqui. Les devolucions, compensacions, canvis de curs, baixes i rectificatives han de preservar les relacions originals, incloses factures compartides entre inscripcions. **Devolució econòmica i rectificativa fiscal són operacions diferents**: cap de les dues s'ha de suposar automàticament a partir de l'altra. No imputar tota una factura multiinscripció a una única inscripció.

### DEC-FRAC-2026-10-11-06 — Exempció i excepcions legals

Quan la formació està realment exempta d'IVA sota l'**article 20.Uno.9 de la Llei 37/1992**, la factura ha d'indicar-ne l'exempció. No confondre la no-repercussió d'IVA amb la inexistència de requisits de facturació. Les circumstàncies legals que exigeixin facturació prèvia, rectificació o tractament especial prevalen i exigeixen validació fiscal específica. Aquesta decisió comercial **no constitueix un dictamen tributari**.

## Estat tècnic i pendents

- **Documentat:** aquestes regles de negoci queden recollides aquí i al registre canònic.
- **Implementat:** diverses peces en PR #622, #631 i PR relacionades, però això **no acredita integració** en `main`.
- **Provat/verificat/desplegat:** **NO ACREDITAT** el circuit complet E2E, MySQL, Redsys, AEAT i PRE per totes les variants.
- **Pendents explícits:** multiple `DS_ORDER` per inscripció; worker i assignació mixta; pack/grup; factura de múltiples inscripcions; fraccions posteriors; historial i migracions; devolucions/compensacions; cases d'USOC; qualificació de facturació anticipada i final; proves fiscals, seguretat i idempotència.

## Fonts versionades i PR

- Contracte extens desenvolupat a **PR #622**, fitxer `documentacio/01-arquitectura-i-context/DECISIO-FACTURACIO-FRACCIONADA-SIF-2026-10-11.md`. **Encara no és a `main` a la data d'aquest registre.** Abans de fusionar #622, reconciliar-lo amb aquest resum i eliminar contradiccions.
- PR #631: worker Redsys i factures de fraccions; interdependència amb #622. Cap de les dues PR es considera GO per la mera aprovació d'aquesta decisió.
- Casos d'ús afectats: UC-014, UC-020, UC-023, UC-012 i fluxos de packs, grups, USOC, factures manuals, canvis/baixes/rectificatives.
- Aplicar el [protocol de decisions](PROTOCOL-DECISIONS-2026-10-11.md) i exigir-ne els vincles a les PR corresponents.
