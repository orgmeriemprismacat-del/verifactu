# Consulta alumne V12 · disponibilitat de família comercial (27/12/2026)

Continuació de #2405. Mode transitori, cap flag activat, cap canvi d'esquema ni escriptura de diners.

- La matrícula i DNI es comproven abans de descobrir la família comercial. Es bloquegen els FLOW dels membres en ordre abans de rellegir WEB; si la família canvia, no hi ha càlcul.
- PACK i GRUP: mateix lector especialitzat de titularitat del rebut físic que CUR010/FAC044, amb saldo del membre seleccionat i lots directes acreditats. No s'utilitza l'import global del rebut ni d'IDPAG.
- USOC ENTITY_FINANCING: import contractual STUDENT_AMOUNT i factura d'alumne acreditats, no factura o diners d'entitat. AFFILIATE_DISCOUNT manté adaptador individual.
- Obligació activa/retenció aprovada del proveïdor existent, conciliació de ledger i WEB i reserves FAC044 amb ACL exacta. Import sense prova és desconegut, no zero. Els traspassos entrants no acreditats pel lector especialista no es presenten com a disponibles.
- REGAL: prova d'entitlement consumit, no saldo monetari del beneficiari, ni exposició de dades del comprador; cap import inferit.
- Manifest PAY DEV: inclou noves classes wallet i classes de suport FAC044 que no figuraven a la llista.

## Validació

PHP WASM lint dels quatre fitxers PHP de runtime; resum wallet 43 assercions, 10 assercions SQLite del resum d'expedients, Node 34/34 suites disponibles. Aquestes proves no substitueixen MySQL8, els locks reals, les proves SIF/PAY/WEB, ni la comparació visual dels cinc HTML en DEV desplegat.

## Límits explícits

No s'ha habilitat una nova via de moviment de diners. El traspàs sense expedient FAC044 compatible, els grafs d'entrades compartides que no es puguin atribuir al membre i els casos que requereixin una decisió fiscal no provisionada continuen bloquejats. No inferir titularitat, no crear expedients ficticis, no moure diners ni activar flags per superar-ho.
