# UC005-LINES-01 — correcció dins el propietari #880

26/10/2026. Continuació expressa «fes» de la responsable després de proposar resoldre els dos bloquejos als fronts propietaris. **No hi ha autorització de merge, desplegament, DDL, flags o proves d'entorn.** Cap política fiscal nova.

## Fonts i propietat

- Main remot revisat: `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
- Propietari #880, HEAD inicial `ce3f64160f71cb7ff30f89475e36744d76fcb600`, branca `fix/uc005-audit-exact-money-20261014`. El canvi es publica com a fill d'aquest HEAD, sense rebase ni import de branques. Worktree separat, sense modificar el front Intranet o #1322.
- Proxy inicial `28e95b284d4a40dbc6f2f74425572ab4c9ce5854`, igual al main revisat. Builder/NormalizedRectificationLinesBuilder/fingerprint i repositori original també coincideixen entre main i els HEAD #880/#1296. No cal copiar codi-drive/original ni restaurar writers antics.
- Regles existents: DEC-SIF-2026-10-12 (diners exactes), separació R/refund del 10/10 i contracte explícit de línies del builder canònic. No s'infereix fiscalitat d'un total ni s'habilita R2/R5/F3/IDOtro.

## Canvi i recorregut

`normalizeCorrection` conserva `operation_description` i `fiscal_lines`. Per a les línies: llista no buida d'1 a 100, claus de negoci explícites, camps obligatoris i tipus escalars, imports exactes. Es rebutgen camps natius AEAT, `quantity`, `source_id`, floats, subcèntims, exponencials, comes i representacions monetàries que el builder no admet. **Les representacions acceptades es conserven literalment** (`'-10'` no es converteix en `'-10.00'` dins una línia), perquè formen part del fingerprint aprovat.

No hi ha require cap al servidor PAY des d'Intranet. El SIF conserva l'autoritat per validar tipus R, original immutable, règims, qualificacions, sumes i totals. Passar el proxy no autoritza emissió.

Recorregut necessari: aprovació UC074 normalitzada → snapshot llegit i fingerprint validat → proxy de preview/confirm → resolver estricte → builder → emissió central. Si es modifica una línia, el fingerprint ha de deixar de validar. Errors estructurals del proxy són 422 sense signar la petició a SIF. Els imports de capçalera i la resta de guards/CSRF/rols no es relaxen.

## Dependència concreta, sense implementació competidora

La candidata **#1296** és propietària de la continuació UC074: allowlist del classificador, normalització compartida de les dues aprovacions, snapshot de la via alternativa i projecció de lectura. **A main continuen els defectes** fins a integració autoritzada dels deltes seleccionats. No s'han duplicat aquests PHP dins #880 ni s'ha importat #1296 en bloc.

La correcció documental PDF continua a **#1322**, independent d'aquest proxy. Quan es componguin les candidates, preservar InvoiceService i la seva única cua PDF, la font immutable i les millores de main. El fet que #880 segueixi oberta no implica que tot el seu codi antic continuï absent: hi ha promocions selectives prèvies a main.

## Proves executades

PHP 8.4.27 local, [logs](../../05-proves-i-evidencies/UC-005/2026-10-26-lines/):

- Nou runner `run-uc005-fiscal-lines-proxy-no-db.php`: sobre HEAD original **0 PASS / 44 FAIL**; correcció **44 PASS / 0 FAIL**. Executa els helpers exactes extrets del proxy, no sessió/HTTP.
- `run-uc005-money-boundaries-no-db.php`: **111 PASS** amb mbstring real.
- `run-uc087-rectification-identity-no-db.php`: **30 PASS**.
- Lint proxy/runner PASS; YAML parse i diff --check PASS. El workflow monetari existent incorpora el runner nou; no és una execució de CI acreditada.
- Traspàs coordinat amb #1296: resultat al dossier propietari UC074. Utilitza productor real/repositoris/builder amb FakePDO i lector real; el proxy segueix en mode helpers, sense HTTP ni MySQL.

**SUPERADA PARCIALMENT PER aquesta candidata** la troballa UC005-LINES-01 de #1322: el proxy ja té correcció publicada al seu front, però encara no integrada. No es revalida ni promociona documentació antiga en bloc.

## Límits i següent verificació

DOCUMENTAT/IMPLEMENTAT/PROVAT localment en branca; no main ni desplegament. NO EXECUTAT: full confirm, MySQL/locks/rollback real, sessió/CSRF/HMAC/HTTP, PDF final/AEAT/SMTP/banc/hosting. No s'executa `TestDatabase::fresh` perquè aplica migracions/truncats. Verificacions d'entorn i crash expressament ajornats continuen ajornats. Abans d'operar cal composició selectiva dels propietaris i prova conjunta autoritzada; cap flag/configuració efectiva modificats. **UC005 PARCIAL.**
