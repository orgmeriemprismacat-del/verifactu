# UC-002 — Bloqueig de comanda en reobrir el workspace (20/10/2026)

**Branca propietària:** [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903). Revisats `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, AGENTS, registre de decisions, DEC-IDEMP, DEC-FRAC, dossier i PR dependents. **NO-GO, sense merge ni activació.** No introdueix una decisió fiscal nova.

## Problema reproduït per inspecció del consumidor

La primera resposta d'un POST manual pot ser desconeguda encara que el SIF hagi fet COMMIT. El formulari existent ja feia `sifUc002HoldUnknownPayment()`, però `renderWorkspace()` creava un nou `command_id` amb `sifUuidV4()` sempre que es reobria la mateixa factura. Això permetia intentar una segona ordre mentre l'anterior continuava en curs o pendent de conciliació. Que `PaymentRepository` sigui idempotent per rebut no autoritza el frontend a perdre la identitat de comanda ni a generar una nova referència.

## Implementació selectiva

Només el JS canònic `intranet/js/alumnes-pagaments.js`: registre efímer en memòria per UUID de factura, amb `{command, state}`:
- Just **abans** del POST s'anota `IN_FLIGHT`, i es rebutja qualsevol altra comanda de la mateixa factura en la mateixa pàgina.
- Reobrir una factura que tingui una comanda pendent conserva el `command_id` i deshabilita la nova interfície. Per `UNKNOWN`, manté el missatge de conciliació i no permet cap altre CHARGE.
- Només una resposta explícita sense mutació o un ACK tipificat confirmat allibera exactament la mateixa comanda; una petició fallida no ambigua també allibera la reserva provisional. Ni errors ambigus, ni una comanda d'una altra factura poden netejar-la.
- Les rutes i controls SIF no canvien. L'autoritat real per reintents, identitat externa, saldo i assignació continua al backend SIF.

**Límit important:** aquest bloqueig és **per pàgina/pestanya i desapareix en recarregar-la**. És defensa addicional de la UI, no conciliació durable entre pestanyes, dispositius ni sessions. El SIF continua obligat a deduplicar i verificar rebuts i saldos; qualsevol intent de reintent amb resultat ambigu ha d'usar la identitat original després d'una consulta autoritativa. No s'afegeix `localStorage`, `sessionStorage` ni un compte amb credencials o dades bancàries.

## Fitxers i evidència

- Adaptat: `intranet/js/alumnes-pagaments.js` (mateixa PR #903).
- Nou: `intranet/tests/uc002-inflight-reopen.test.cjs` (helpers purs executats amb Node vm i comprovació de cablejat en el JS real).
- Adaptats: `intranet/tests/run-uc002-tombstones.sh`, `documentacio/04-casos-us/UC-002/README.md` i aquest dossier.
- Cap canvi a `original/`, `codi-drive/`, #929 (fraccions/emissor), #1167/#1130 (modal), #969 (SMTP) o #946 (journal); barreres 503/410 intactes.

**Prova versionada:** 30 comprovacions pures/estàtiques executades en V8 aïllat sobre el blob exacte publicat (amb substituts de `fs/path/vm`, no Node natiu); amb Node sobre la font exacta, incloent dues factures, segona comanda, reobertura, alliberament només per id, i ubicació del bloqueig abans del POST. **No atribuir PASS** sense executar el test sobre el HEAD publicat; `node --check`/execució local i CI són evidències separades. No MySQL/HTTP HMAC/navegador real, inter-tab, SMTP/AEAT, flags, migracions, entorns ni desplegament.

```bash
node --check intranet/js/alumnes-pagaments.js
node intranet/tests/uc002-inflight-reopen.test.cjs
bash intranet/tests/run-uc002-tombstones.sh
```

La prova d'entorn real ha de verificar que un pagament confirmat abans d'un timeout no es pot tornar a registrar amb una altra clau, inclosa la reobertura de la pantalla i una sessió separada. Fins llavors, **PARCIAL / NO-GO**.