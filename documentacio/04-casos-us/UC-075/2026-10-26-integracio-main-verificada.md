# UC075 — Integració efectiva a main verificada

**IMPLEMENTACIÓ INTEGRADA A MAIN.** [PR#1332](https://github.com/orgmeriemprismacat-del/verifactu/pull/1332)
fusionada amb commit `c9c055b642502ceab7777dc7256348061e807a30`, head
`ac732830f48b24f04998842b5e7638e1eba2d8fd`. El front UC076 ja havia fet la
fusió compartida quan aquesta revisió ha reconsultat GitHub. No es fa una segona
fusió del codi. Autorització UC075 «fes» i abast del rebut a
[DEC-UC075-INTEGRACIO-MAIN-2026-10-26-02](../../../00-control/01-governanca/DEC-UC075-INTEGRACIO-MAIN-2026-10-26-02.md).

Main verificat `9755203d58a6b87092844288e8d2b1c0d07a75b4`, després d'UC087.
La candidata UC075 `2ad35a6dd94f307cb67fa7060c026b0f552cf28d` és ancestre de
main;14/14 fitxers crítics UC075/comuns són byte-exactes entre candidata,
merge i main actual. Es mantenen writer/aprovació/context de cas, API,
recuperació/audit i workflow/config/UI. Cap canvi d'aplicació en aquest rebut.

**SUPERADA PARCIALMENT PER aquest rebut** la fotografia «candidata/no main»
del [dossier d'implementació](2026-10-26-finalitzacio-implementacio.md).
El recorregut i la procedència169 es conserven, sense promocionar documents
històrics en bloc. Cap fitxer d'aquest recorregut queda pendent de promoció.
Les PR font obertes són procedència; no s'han de fusionar de nou sense reconciliar.

Consulta/causa/confirmació → aprovació UC074 → writer únic → registre/control/
cadena/cua/auditoria → consulta/recuperació conserven el contracte provat.
La font ALTA immutable i el predecessor es preserven després d'un rebuig;
UNKNOWN no crea una nova referència ni reenvia SOAP. Resultat fiscal, cua i
acceptació AEAT són estats separats. No s'afegeixen PDF, correus, devolucions
o baixes per inferència. Els altres fronts integrats es conserven.

**PASS recuperats del main actual:**6 runners, UC075 recovery36, UI/serveis14,
readback26, UC074 font36, executor39 i UC075 cas comú18. Serveis reals amb
models PDO/SQLite en memòria i transports sintètics. Flags d'aprovació/
execució/UI OFF i allowlists buides. Les96 proves del lliurament anterior
continuen fixades al seu codi729; no són96 execucions noves sobre main9755.

El comprovador canònic de main9755 reproduïa FAIL pel pin del manifest PAY:
el manifest havia avançat amb UC087 i el ledger conservava la fotografia
anterior. Es refresquen només hashes/comptadors del ledger existent contra els
bytes actuals, inclòs el registre documental. El segon control reproduïa el
recompte privat antic83: s'han revalidat les sis dependències UC087 integrades
i el comprovador fixa exactament89, amb comprovació explícita de cadascuna.
SUPERADA PARCIALMENT la previsió de comprovador intacte: només canvia aquest
recompte i s'afegeixen presències obligatòries; tots els guards previs es
conserven. Loader, manifest de desplegament i fonts d'aplicació intactes.

[SHA i comparació](../../05-proves-i-evidencies/UC-075/2026-10-26-main-integracio/verification.json)
· [Proves independents i ordres](../../05-proves-i-evidencies/UC-075/2026-10-26-main-integracio/independent-tests.json)
· [Sis dependències privades revalidades](../../05-proves-i-evidencies/UC-075/2026-10-26-main-integracio/private-dependencies-revalidation.json)
· [Comprovador final](../../05-proves-i-evidencies/UC-075/2026-10-26-main-integracio/provenance.log).
Fusió compartida i rebut UC076: [DEC-UC076-FUSIO](../../../00-control/01-governanca/DEC-UC076-FUSIO-2026-10-26-02.md)
i [verificació d'aquell front](../../05-proves-i-evidencies/UC-076/2026-10-26-main-closure/main-integration-verified.json).

CI remota continua sense PASS acreditat; el front de fusió observa42FAILURE,
sense execució acreditada. No rerun manual ni gate global executat.

**Pendents:** configuració/aprovacions efectives de causes, política, rols,
orígens, pins i credencials; validació fiscal; MySQL/locks/concurrència/
durabilitat/esquema instal·lat; sessió/RBAC/hosting i HMAC/TLS entre servidors;
AEAT TEST/certificat/PDF/QR/SMTP/E2E i global#1309 segons els ajornaments.
Cap prova d'entorn en aquest rebut. Flags OFF, NO DESPLEGAT, cap FTP, migració
o enviament. Implementació integrada i posada en servei són estats diferents.
