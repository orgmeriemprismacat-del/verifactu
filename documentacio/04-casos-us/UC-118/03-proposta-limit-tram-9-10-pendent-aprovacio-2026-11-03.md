# UC-118 · Proposta comercial pendent: límit de 9 / 10 participants

**Estat:** PENDENT DE DECISIÓ. **Data:** 03/11/2026.
**Aplicació:** cap SQL executat, cap canvi de preus, cap FTP ni codi de runtime modificat.

## Evidència directa de WEB-DEV (comunicada per la responsable)

El 03/11/2026, phpMyAdmin sobre `web_dev` retorna:
- `informacio.CODI_CURS=DOL`, `ESTAT=1`.
- Edició `DOL / ANY=2026 / MES=11 / HORES=40 / ID_PREU=4`.
- `preu.IMPORT=90`, vigent.
- `descomptes_grup.ID=4`: `TOTS/TOTS`, `3–4`, `77.00`.
- `descomptes_grup.ID=5`: `TOTS/TOTS`, `5–9`, `76.00`.
- `descomptes_grup.ID=17`: `TOTS/TOTS`, `9–NULL`, `70.00`, `DATAI=2023-05-23 13:42:00`.
- Mateix participant **9** elegible simultàniament per 76 i 70 euros; UC118 i UC091 rebutgen l'ambigüitat correctament.

La revisió de `original/web/DescompteGrup.php` mostra que el front inicial escrivia els intervals oberts com `>MIN`, mentre que el lector de la inscripció comprovava `participants >= MIN`. Amb aquestes dades l'original mostrava visualment **«5–9 persones» i «>9 persones»**. Són evidències contradictòries entre UI i condició de càlcul, però la UI és una pista forta que el negoci volia 70 euros *a partir de 10*.

## Proposta (requereix confirmació comercial expressa)

Conservar:
- 3–4 participants = **77 €/alumne**.
- 5–9 participants = **76 €/alumne**.
- **10 o més** participants = **70 €/alumne**.

Per això, **després d'aprovació**, proposar una sola correcció de dades a `web_dev.descomptes_grup`:
`ID=17, ID_PREU=4, NUM_ALUMN_MIN: 9 → 10`, sense modificar import ni períodes de vigència.

**Important:** `CURS=TOTS, MES=TOTS` i `ID_PREU=4` és reutilitzable. Primer cal executar el SELECT de `curs WHERE ID_PREU=4` i comprovar l'efecte sobre tots els cursos de la mateixa categoria. No es pot etiquetar com a correcció exclusiva de DOL. A més, cal revisar el motor InnoDB/MyISAM i fer còpia/exportació prèvia de la fila.

## SQL protegit, NO executable directament

`web/database/proposals/UC118-PENDENT-APROVACIO-LIMIT-9-A-10-WEB-DEV-2026-11-03.sql` incorpora només preflight i postcheck **actius**. L'`UPDATE` està comentat perquè la seva execució requereix la confirmació de la responsable. Després de validació cal efectuar-lo amb comprovació d'igualtat exacta sobre `ID`, `ID_PREU`, `CURS/MES`, `PREU`, `DATAI`, `DATAF` i `DATABASE()='web_dev'`; exigir `ROW_COUNT()=1`.

## Etiquetes UI i validació després del canvi

Amb mínim intern inclusiu 10, el renderer actual `web/app/DescompteGrup.php` mostraria incorrectament **«>10»**; la mateixa inconsistència existeix a les taules generals. Cal corregir les dues representacions de límit obert `>MIN` cap a `>(MIN - 1)` per conservar l'estètica i la lectura original **«>9»** sense canviar el valor backend. Abans de producció cal comprovar que la versió de codi s'ha desplegat conjuntament amb la correcció de dades.

Casos de test exigits (sense crear cap ordre de pagament):
- Grup de **4**: 77€ per persona.
- Grup de **5** o **9**: 76€ per persona.
- Grup de **10** o més: 70€ per persona.
- Un grup de **2**: no admès.
- Amb `9+10` solapats o cap tram aplicable: sempre denegació.
- Validar UI i lectura autoritativa de `Uc118GroupCurrentPriceGuard` i `Uc091GroupTierQuotePolicy` amb el mateix import i identitat de la regla.
- Verificar que el `ID_PREU=4` i els cursos que el comparteixen no introdueixen cap tarifa inesperada.

**No modificar la interpretació global de minims oberts del SIF ni inventar una preferència de tram.** L'únic canvi proposat afecta una fila concreta de WEB-DEV, condicionat a aprovació i contrast.

## Governança

El protocol `AGENTS.md` i `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md` exigeix registrar amb ID una aprovació comercial abans de l'execució o de la promoció a `main`. La present fitxa NO és un acord i no supera `DEC-UC118-INTEGRACIO-MAIN-2026-10-27-02`. Una aprovació expressa hauria d'establir si el nombre exacte **9** paga 76 o 70 euros, documentar l'abast d'ID_PREU=4 i validar la paritat del checkout.

**PENDENT:** decisió comercial, proves de dades reals als altres cursos de la categoria, correcció de l'etiqueta, QA MySQL/HTTP/FTP.
