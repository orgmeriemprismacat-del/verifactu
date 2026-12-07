# DEC-UC118-PRESENTACIO-INTERVAL-OBERT-2026-11-03-01

**Estat:** ACORDADA expressament (03/11/2026).  
**Responsable:** responsable del projecte PrisMa.  
**Abast:** només presentació HTML dels trams de descompte per grup a WEB (UC-118).  
**Entorns:** codi aplicable als canals WEB; desplegament exclusiu a WEB-DEV fins a verificació.

## Origen de l'aprovació

Després del diagnòstic de la tarifa de grup del curs `DOL`, la responsable
indica que la darrera fila de la taula s'ha de mostrar com **«≥ 10»**.
A continuació confirma: **«llavors aplica-ho en el php perque ja ho he canviat
a la BD»**. Aquesta aprovació autoritza l'adaptació de la presentació, no una
nova escriptura sobre la base de dades.

L'operadora comunica que ja ha modificat la BD. **El resultat de l'UPDATE
a `web_dev` no ha estat verificat independentment** per aquesta PR.

## Problema concret

L'HTML del codi original mostrava els intervals oberts com `>NUM_ALUMN_MIN`,
mentre que `Uc118GroupCurrentPriceGuard` i els altres lectors consideren
`NUM_ALUMN_MIN` **inclusiu**. Quan es fixa el mínim en 10, anunciar
`>10` és incorrecte: un grup de 10 participants ja té dret al tram.

Dades facilitades abans de la correcció (03/11/2026):
- Curs DOL / edició 11/2026 / `ID_PREU=4`, preu base vigent 90 €.
- Tram 3–4: 77 €; tram 5–9: 76 €; tercer tram amb mínim 9: 70 €.
- La responsable comunica posteriorment haver corregit el mínim del tercer
  tram a la BD, segons la proposta que establia `NUM_ALUMN_MIN=10`.
  Sense una nova consulta SQL, aquesta dada és **declarada, no comprovada**.

## Regla exacta aprovada

- Per a un tram **sense límit superior** (`NUM_ALUMN_MAX IS NULL` després
  de la normalització comercial), mostrar **«≥ N persones»**, on `N`
  és exactament `NUM_ALUMN_MIN`. En HTML, es pot usar `&ge;`.
- Per a un tram tancat, conservar **«N–M persones»** sense modificar
  els extrems ni el preu.
- Aplicar el mateix criteri a la **taula general de grups** i al
  **formulari del curs seleccionat**, sense excepcions per ID_PREU.
- La pantalla de DOL hauria de mostrar 3–4 a 77 €, 5–9 a 76 € i
  **≥ 10 a 70 €**, sempre que la dada efectiva de `web_dev` ja sigui 10.
- No fer cap canvi al càlcul, imports, consulta de tarifes, snapshots,
  `Uc118GroupCurrentPriceGuard`, `Uc091GroupTierQuotePolicy`, PAY/SIF,
  impostos, DDL, flags, SMTP ni cap pagament.

## Alternatives descartades

- `> N`: informació errònia perquè exclou el valor N que accepta el backend.
- Mostrar `> (N - 1)`: matemàticament equivalent en nombres enters,
  però menys llegible i no coincideix amb la petició explícita «≥ 10».
- Ajustar les tarifes, eliminar el control de solapament o fer fallback
  quan `ID_PREU` és ambigu: no autoritzat; també trencaria la
  traçabilitat i podria alterar imports de cobrament.

## Implementació, traça i estats

Codi: `web/app/DescompteGrup.php`; únic fitxer PHP a traslladar via FTP
a `htdocs/app/DescompteGrup.php`.

Contracte de regressió: `web/tests/uc118_group_open_tier_labels_contract.cjs`,
que comprova que els dos renderitzats usen `&ge; N` i que es mantenen
els guards inclusius i el rebuig de solapaments.

**DOCUMENTAT:** aquesta decisió i el registre canònic.  
**IMPLEMENTAT:** en PR de codi; estat a confirmar al merge real.  
**PROVAT:** validació de font/contracte; cap prova amb MySQL real acreditada.  
**VERIFICAT EN HOSTING:** NO.  
**DESPLEGAT:** NO per aquesta revisió; la responsable ha de pujar el PHP per FTP.

Cal comprovar amb el PHP actual i `web_dev` que el tram `ID=17`
ja té `NUM_ALUMN_MIN=10`, que no hi ha solapaments a `ID_PREU=4`
ni a altres tarifes afectades, i que tant la taula general com la
del curs mostren **«≥ 10 persones»**. Després, les proves de preu
i checkout UC-118/UC-091 continuen condicionades als gates d'entorn.

**No supera** `DEC-UC118-INTEGRACIO-MAIN-2026-10-27-02`: se'n preserva
la prohibició d'escollir automàticament entre trams ambigus.
