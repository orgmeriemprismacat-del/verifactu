# UC-014 — Ordres Redsys successives i saldo SIF

## Regles aplicades

- Una inscripció ID_INSC/IDPAG admet diverses ordres DS_ORDER, amb UUID_INTENT i EXPECTED_AMOUNT independent a cada cobrament.
- Cada DS_ORDER manté idempotència pròpia. Una segona ordre només pot sorgir després que el pagament previ hagi estat confirmat al SIF i atribuït a la inscripció per enrollment_fund_movement.
- Un bloqueig transaccional per ID_INSC evita la creació concurrent d'intents incompatibles.
- Els imports són cèntims enters; discrepàncies entre el ledger del SIF i inscripcions.PAGAMENT bloquegen el checkout.
- Un callback validat però sense registre econòmic consolidat no demostra cobrament. No s'emet una altra ordre fins la conciliació.
- Moviments de devolució, transferència i reversió queden en estat de revisió, sense tractar-los erròniament com a saldo disponible.

## Important: historials anteriors al SIF

En execució normal, si hi ha imports antics que només consten al sistema legacy, l'endpoint bloqueja la primera intenció amb 409. Cal migrar-los com a payment_transaction amb IDPAG coherent i atribuir-los a enrollment_fund_movement amb ID_INSC_DESTI correcte abans de cobrar res més. CourseLegacyPaymentSyncService suma els moviments confirmats amb IDPAG; un moviment sense aquest camp faria perdre l'acumulat a la projecció web. L'opció interna permitUnmigratedLegacyOpening només existeix per reproduir fixtures històriques en proves; NO s'habilita a l'endpoint de producció. Els cobraments nous només avancen el saldo després de constar com a confirmats i atribuïts al SIF.

## Abast pendent

- Alumne PrisMa: falta repartir correctament el descompte fiscal per quota i adaptar l'operació comercial única actual. El guard existent es conserva.
- USOC: falta decidir el model de quotes, amb imports de l'alumne i l'entitat. El guard existent es conserva.
- Factura abans del pagament: vincular les quotes a la mateixa obligació fiscal sense crear factures incompatibles.
- Canvi de curs, devolucions i abonaments: conciliació explícita obligatòria.

## Verificació abans de producció

- Proves d'integració amb dos intents i imports diferents.
- Reintent idempotent i petició conflicting.
- Projecció legacy avançada sense ingrés SIF: denegació.
- Càrrec SIF sense atribució a inscripció: denegació.
- Doble petició concurrent: ordre única o conflicte.
- Duplicació i retard de callbacks, reversions, històric migrat i imports decimals.
- Executar primer a sif_test i després preproducció amb dades controlades.

