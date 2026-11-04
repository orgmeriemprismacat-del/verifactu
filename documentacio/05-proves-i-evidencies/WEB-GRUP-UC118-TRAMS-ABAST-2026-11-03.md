# WEB-DEV / UC-118 · Diagnòstic del missatge de tarifa no inequívoca

**Data:** 03/11/2026. **URL:** `/descompte-curs-grup/acompanyar-infants-adolescents-perdues-dol`. **Canvis en dades:** CAP.

## Evidència del problema

La responsable informa del missatge «No es pot verificar una tarifa vigent i inequívoca del grup. Cal revisar els preus migrats.»

A `main`, aquest missatge correspon a `UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS`. La comprovació és:

- `DescompteGrup::mostraFormulariInscripcionsGrup()` recupera les files vigents de `descomptes_grup` mitjançant `ID_PREU`, sense filtrar `CURS` ni `MES`.
- `Uc118GroupCurrentPriceGuard::normalizeActiveTiers()` rebutja una llista buida i també dos intervals de participants actius solapats (amb extrems inclusius i `NUM_ALUMN_MAX=0/NULL` com a interval obert).
- L'error pot ser **una absència de dades**, **un solapament real**, o **un solapament entre regles d'abasts diferents** que el pas 2 encara no separa. El text no prova quin és el cas.
- L'edició exacta i el nombre de participants es trien després del pas 2; sense aquestes dades el navegador no pot seleccionar un preu final segur.

**Norma vigent:** `DEC-UC118-INTEGRACIO-MAIN-2026-10-27-02` i la política UC-091. Davant ambigüitat aplicable no s'inventa una prioritat `TOTS`/específica, ni s'activa la compra. Els readers posteriors `Uc118GroupCurrentPriceGuard::loadCurrent()` i `Uc091GroupTierQuotePolicy` han de continuar alineats amb qualsevol futura correcció; arreglar només la pantalla inicial no certifica el checkout.

## Diagnòstic de només lectura

Executar a phpMyAdmin sobre **web_dev**, mai a la BD fiscal PAY/SIF, el fitxer:

`web/database/diagnostics/uc118_tarifes_curs_dol_scope_readonly_2026_11_03.sql`.

Consta exclusivament de sentències `SELECT` i `WITH ... SELECT`, sense escriptures. Les consultes retornen:

1. BD seleccionada, data i hora del servidor.
2. Relació `amigable → informacio` i `CODI_CURS` real de l'enllaç.
3. Edició candidata amb `ID_PREU`, estat i preu base.
4. Tots els trams vigents de l'ID, amb marca d'abast aplicable o aliè.
5. Parelles d'intervals solapats, amb una primera classificació segons `CURS/MES`.

**Limitació:** el CTE que reconstrueix la selecció del pas 2 reprodueix la branca de **CODI_CURS no numèric**. Si la consulta de l'apartat 1 retornés un codi purament numèric, el PHP segueix la branca alternativa per hores i cal reproduir-la separadament. La consulta és un diagnòstic, no prova funcional del navegador.

## Com interpretar els resultats

| Evidència SQL | Acció correcta |
| --- | --- |
| Edició candidata absent | Verificar codi, finestra de matriculació, `PUBLIC` i dates; no inventar curs |
| Edició present, 0 trams vigents | Comprovar històric i migració de `descomptes_grup` des de la BD WEB d'origen, amb reconciliació versionada |
| Trams vigents però tots d'abast aliè | Revisar correspondència `CURS/MES/ID_PREU` i el contracte comercial abans de canviar el lector |
| Trams que se solapen amb **dos aplicables** | Ambigüitat comercial real: no seleccionar preu automàtic, validar solapament i vigències |
| Solapament que només implica abasts diferents | Possible defecte del lector de pas 2; ajustar tota la cadena UC-118/UC-091 de manera coherent, amb proves d'edició i participants |
| Sense solapaments i amb trams aplicables | Verificar la consulta exacta/codi de l'edició seleccionada, la vigència i que el desplegament FTP coincideix amb `main` |

Els solapaments d'abast marcats com a «dos aplicables» poden afectar només alguns nombres de participants; la cotització definitiva requereix l'edició i el recompte real. La mateixa descripció de `CURS/MES` a la BD legacy no equival a una autorització de precedència.

## Estat verificat

- **Lectura de font GitHub:** confirmada per al formulari, el normalitzador i els guards comercials.
- **SQL:** preparat, **no executat** a `web_dev`.
- **Canvis de codi i preus:** cap. No és correcte fusionar una correcció que decideixi precedències sense l'evidència d'abasts.
- **E2E WEB/PAY/SIF, FTP i activació:** no verificats, continuen fora d'abast.

La continuació depèn dels resultats concrets del diagnòstic SQL o del log privat del servidor. No cal compartir dades personals ni credencials.
