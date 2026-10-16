# UC-128 · Dades postals del receptor fiscal abans de congelar factura

**Estat a 16/10/2026:** **PARCIAL / NO-GO**. La UC no està acabada ni desplegada. La normalització automàtica país–CP–població queda per a una fase posterior; no és per si mateixa un requisit per continuar desenvolupant WEB → PAY → SIF.

## Regla aprovada i estat tècnic

- [DEC-UC128-MINIM-2026-10-16-01](../../../00-control/01-governanca/DEC-UC128-MINIM-2026-10-16-01.md): prioritzar receptor fiscal real, dades necessàries confirmades, snapshot preemissió i immutabilitat posterior. No deduir CP/província/població d'un altre subjecte ni validar geografia sense font.
- [Auditoria inicial 01](01-auditoria-limit-postal-2026-10-16.md): fotografia històrica que queda **SUPERADA PARCIALMENT per** la revisió posterior, sense eliminar-la.
- **[Revalidació vigent 02](02-coordinacio-uc087-csp-2026-10-16.md):** solapament amb #942, revisió de #944, bug de CSP corregit, rebase sense merge i estats exactes.
- [Evidència històrica i limitacions](../../05-proves-i-evidencies/UC-128/2026-10-16-validacio-minima-pay-sif.md): els antics 41 PASS de PHP corresponien a un HEAD anterior de #945, **no** al HEAD actual.

## Fronteres i propietaris — no duplicar canvis

| Frontera | Estat verificat | Propietari / dependència |
| --- | --- | --- |
| UI de confirmació fiscal CURS, GRUP, PACK, REGAL | 4 pàgines actualitzades a #945: etiqueta de província ES i CSP sense JS inline; 4/4 PASS estàtic als blobs de la branca | PR #945 (sense merge) |
| Normalització mínima de `billing` signat | Guard de província ES afegit a PAY i SIF en #945; encara no integrat a main | PR #945; #942 ha retirat explícitament aquests dos fitxers del seu delta |
| Receptor estranger / tipus d'ID per AEAT | Classificació internacional pendent; #942 només prepara un guard temporal, sense suport funcional complet | PR #942 + decisió fiscal pendent |
| Confirmació operador INTRANET UC-004 | PR #944 pot admetre `province=null` per ES en preview; cal correcció autoritzada i nova acceptació | PR #944 (UC-069), comentari amb regressions |
| Reutilització de `DS_ORDER`, congelació i reintents | No reescriure snapshot acceptat; compatibilitat de dades antigues encara pendent de verificació | UC-112 / PR #935 i serveis REDSYS propietaris |
| Canvi posterior a una factura emesa | Mai UPDATE de `BILLING_*` ni reemissió silenciosa de PDF; classificar i rectificar si pertoca | UC-120, UC-074, UC-005 |
| Normalitzador postal avançat `CP↔població` | **Ajornat explícitament**; `poblacions_validar` només recull candidats | UC-128 fase posterior |

## Proves d'aquest HEAD i pendents

- **PASS (estàtic sobre GitHub):** 4/4 pàgines PAY preserven POST, CSRF, nonce, país/província, política compartida i CSP.
- **PASS (sintaxi exacta):** `node --check` del test `web/tests/uc128_billing_forms_csp_test.cjs`, SHA de blob Git comprovat.
- **PREPARAT / PENDENT DE REEXECUTAR contra aquest nou HEAD:** contractes PHP UC-128 PAY (9 vectors) i SIF (11 vectors), ara amb el guard reintroduït en #945. No confondre'ls amb 41 PASS històrics.
- **CI REMOTA:** s'han observat jobs `failure` amb **0 passos**; no proven regressió del codi ni un PASS.
- **NO EXECUTAT:** run Node complet contra checkout, PHP contractual, BD, navegador/CSP host, SMTP, Redsys, AEAT, PDF/QR, concurrència i E2E d'entorns ajornats.

**Addenda posterior:** #942 ha retirat els validadors PAY/SIF del seu delta i declara que són propietat de #945. El guard UC-128 de província ES s'ha incorporat de nou a #945 sense tocar la política AEAT de #942. La revalidació 02 descriu un tall anterior i queda **SUPERADA PARCIALMENT PER aquesta addenda** en l'assignació de propietaris. No atribuir els antics 41 PASS a aquest nou HEAD fins a reexecutar.

**Consolidació:** base de #945 revalidada contra `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` amb rebase, cap fusió a main; històric preservat a `backup/uc128-pr945-pre-rebase-20261016`.

No s'ha autoritzat cap merge, desplegament, migració, FTP ni activació.
