# UC-009 · Incidència de verificació GitHub Actions — 2026-10-08

## 1. Objectiu

Separar una regressió funcional del UC-009 d'una fallada d'arrencada de GitHub Actions.

## 2. Evidència comparativa

### Últim tall conegut amb execució normal

PR #192, HEAD `25fecae354b7f891a58d43a26bde87833e3282f5`.

Tots els workflows principals observats creen passos reals i acaben en SUCCESS:

- `SIF PHP MySQL tests`: 14 passos;
- `SIF checks`: 16 passos;
- `UC-009 AEAT audit`: 10 passos;
- `UC-004`, `UC-005`, `UC-006`, `UC-014`, `UC-015`, `UC-111`: execució normal.

Per UC-009, el job inclou:
1. Set up job;
2. Initialize containers;
3. checkout;
4. setup PHP;
5. preparar BD legacy;
6. lint;
7. suite focalitzada;
8. teardown.

### Primer tall observat amb fallada d'arrencada transversal

PR #194, HEAD `8379c72cd896522250edcad59375fbc7e5ca453f`.

Fallen simultàniament:
- `SIF PHP MySQL tests`;
- `SIF checks`;
- `Intranet AO batch checks`;
- `UC-004`;
- `UC-005`;
- `UC-006`;
- `UC-009 AEAT audit`;
- `UC-010`;
- `UC-014`;
- `UC-015`;
- `UC-111`.

En una mostra directa de jobs (`sif-tests`, `syntax-and-csv`, `uc009-aeat`, `php-and-sif-tests`, `uc111-tests`), GitHub retorna:

```text
status=completed
conclusion=failure
steps=null
```

Per tant, no existeix `Set up job`, no s'inicialitza MySQL, no s'executa checkout, no s'executa PHP i no s'executen tests.

## 3. Reproducció al PR #213

PR #213, branca `audit/uc-009-completar-pendents-2026-10-08`.

El workflow `UC-009 AEAT audit`:
- es crea correctament;
- job `uc009-aeat` queda en failure;
- `steps=null`;
- no hi ha logs de job disponibles;
- una reexecució manual dels failed jobs (attempt 2) reprodueix exactament el mateix patró.

El segon intent comença i finalitza en aproximadament cinc segons sense iniciar cap pas.

## 4. Diagnòstic auditable

**Confirmat:** la verificació no arriba al codi ni als tests del UC-009.

**Confirmat:** el patró és transversal a múltiples workflows independents.

**Confirmat:** el patró ja existeix al PR #194, anterior al PR #213.

**No confirmat:** la causa administrativa exacta (quota/minuts, billing, política Actions, runner allotjat o altra restricció de compte/repositori), perquè aquesta informació no està exposada per les APIs disponibles a l'auditoria.

No s'ha d'etiquetar aquest estat com a “tests UC-009 fallits”; l'estat correcte és:

`CI STARTUP FAILURE / TESTS NOT EXECUTED`.

## 5. Impacte sobre el tancament UC-009

El PR #213 pot quedar:
- **IMPLEMENTAT** pel que fa als canvis versionats;
- **REVISAT ESTÀTICAMENT** pel que fa a contractes i coherència documental;
- **NO VERIFICAT PEL HEAD** mentre GitHub Actions no arribi a executar els passos.

L'evidència verda històrica del PR #133 i PR #184 es conserva, però no es projecta automàticament sobre el HEAD actual.

## 6. Criteri de desbloqueig

Quan GitHub Actions torni a iniciar jobs, exigir en el HEAD vigent:
1. `UC-009 AEAT audit = SUCCESS`;
2. `SIF PHP MySQL tests = SUCCESS`;
3. `SIF checks = SUCCESS`;
4. `AeatReleaseGateTest` executat;
5. test de ledger TEST/PROD executat;
6. contract test de plantilles runtime executat.

Fins llavors, producció continua `NO-GO` i preproducció no es considera acreditada.
