# UC-090 — Circuit fiscal canònic amb pantalla i recuperació d'ACK

**27/10/2026 · PR #1295 · implementació en branca, NO-GO global.** Base revisada `204d92607eef5809d92f6a47a42ea81b3e8e417d`; main contrastat `e9ef6ea38dc612a1b32ca40f6874dce5f9c0579c`. Aquest tall no fusiona main, no aplica DDL i no activa cap servei.

## Abast implementat

Es connecta el recorregut de codi **concessió UC-090 existent → aprovació humana UC-074 existent → previsualització UC-005 → confirmació canònica → consulta/reconciliació del resultat**. Abast comercial: una F1 original i una línia fiscal de la matrícula; no substitueix el futur pla multifactura, repartiments entre pagadors o el preu complet d'un curs amb factures parcials.

La regla funcional continua essent DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01. No s'aproven noves regles de retroactivitat, acumulació, IVA o repartiment econòmic. La tria de R1/R3/R4 i DIFERENCIES/SUBSTITUCIO pertany a l'aprovació humana canònica UC-074 i la seva política vigent, no al nou formulari. **PENDENT VALIDACIÓ FISCAL per a l'ús operatiu.**

## Connexions reals, no callbacks pendents de productor

`LateDiscountRecordedFiscalSource` localitza l'intake existent, obté el mutex canònic de matrícula i rellegeix la petició immutable, el permís viu per expedient i la concessió vinculada. Rebutja cobertura SIF modificada encara que el reader retorni un estat de revisió en lloc d'una excepció. Per confirmar exigeix el preu F1 original i l'import de concessió consistents.

A continuació consulta `sif_audit_event`: l'esdeveniment ha de ser `FISCAL_CORRECTION_CLASSIFIED`, `SUCCEEDED`, de la mateixa FACTURA i entorn, amb actor humà i l'evidència jurídica/comercial que desa `FiscalCorrectionApprovalService`. La correcció subministrada es contrasta amb el seu fingerprint original. El `FiscalCorrectionDecisionResolver` estricte torna a verificar política, font fiscal ALTA i classificació. No s'accepta una classificació inventada al navegador ni un camp `verified=true`.

`LateDiscountFiscalRectificationHandoff` reutilitza `RectificationCommandService`. Contrasta que **l'efecte fiscal negatiu coincideixi exactament amb la reducció comercial en cèntims**, també abans de confirmar. El fingerprint de pantalla lliga factura, concessió, aprovació fiscal i preview canònic; no és sols un hash del formulari. Es conserva l'ID de la petició HMAC autenticada.

`LateDiscountFiscalRuntime` compon les dependències reals ja existents: repositoris SIF, resolver UC-074, builder/issuer UC-005, `InvoiceService`, mapper AEAT i auditoria. No hi ha cap nou writer de factura, cua AEAT, saldo, pagament o SMTP. Els jobs PDF continuen a l'emissor canònic; no s'afegeix una segona encolada XML/QR.

## Defecte transversal corregit

`FiscalCorrectionDecisionGuard::assertRectification()` descartava `source_fingerprint` i `correction_fingerprint` en normalitzar la classificació. El resolver estricte havia llegit aquests camps de l'aprovació real, però `RectificationCommandService` els perdia abans de la comprovació d'origen sota lock al commit. S'han preservat amb validació estricta de format, sense autenticar-los en aquest guard ni inventar-los quan falten als callers històrics.

El blob anterior `eb0a8d4bcd903fd083ee40d2448e52e4b661eef2` era compartit pel tall de branca, main revisat i el cap revisat d'UC-074/#1296 (`a24b5ab08cc64c89bc14f33b40e940237d82a584`). El canvi és localitzat i té regressió; cal conciliar-lo amb el front propietari abans de fusionar. No s'ha importat ni donat per integrada aquella PR.

## Confirmació i resposta perduda

`LateDiscountFiscalWorkflow` serialitza una concessió/factura amb `GET_LOCK` i comprova primer si ja existeix l'ACK canònic. La confirmació es delega a UC-005 amb la protecció contra originals ja rectificats. Després es rellegeixen l'auditoria de confirmació, la relació original→rectificativa, les dues factures i els registres ALTA. El resultat ha de tenir la mateixa classificació i reducció que la concessió.

La consulta de recuperació utilitza la vinculació històrica immutable i el permís viu, sense exigir que una F1 legítimament rectificada continuï en estat ISSUED ni que la cobertura anterior a la rectificació encara sigui idèntica. **No refresca ni substitueix la cobertura congelada.**

Quan es recupera un ACK existent, el reintent compara els dos fingerprints i retorna el resultat sense cridar de nou l'emissor. Si el commit o la resposta no es poden acreditar, es demana consultar l'estat; no es declara rollback ni es reemet automàticament. `FISCAL_NOT_RECORDED` és una observació dels registres consultats, no una prova universal que mai s'hagi produït una escriptura. AEAT PENDING no es mostra com ACCEPTED.

## Superfície HTTP i Secretaria

- PAY: `sif/public/api/late-discount/fiscal.php`, POST HMAC, accions `preview`, `confirm`, `status`, parser estricte `LateDiscountFiscalHttpPolicy`, doble ACL (fiscal i expedient UC-090), només DEV i `DATABASE() = sif_dev`.
- Intranet: `uc090-correccio-fiscal.php`, AJAX i JS dedicats, amb sessió real, rol fiscal independent, CSRF específic i confirmació explícita. El preview mostrat queda desat a la sessió durant un màxim de 30 minuts. Canviar dades o rebre una resposta tardana invalida la confirmació.
- Client `SifInternalLateDiscountFiscalClient`: host fix PAY-DEV, TLS verificat, redirects prohibits, HMAC sobre actor/rols/path/body, transport nonce nou per petició i sense retries automàtics.
- La pantalla comercial existent enllaça la pantalla fiscal. No és un menú nou independent amb un actor simulat. La correcció JSON introduïda ha de ser exactament la que ja va aprovar UC-074; un canvi de JSON necessita nova aprovació, no una casella de formulari.
- `sif/config/uc090-fiscal.env.example` només documenta la configuració, amb `SIF_UC090_FISCAL_DEV_ENABLED=0`; no s'ha carregat ni aplicat. L'endpoint també exigeix les activacions i rols canònics UC-005/074.

## Proves executades i límits

PHP CLI 8.4.24, Node 22.16.0. Set runners: preservació de fingerprints **30**, handoff fiscal **46**, font+orquestració+recuperació **95**, contracte HTTP **59**, client HMAC **29**, HTTP loopback desactivat **30**, sessió/CSRF/flags **17**. **306 PASS / 0 FAIL**, sense stderr en l'últim lot. **19/19 lints PHP del delta + 3/3 dependències exactes**, check JS correcte.

Les tres classes de coordinació fiscal reals s'executen conjuntament en el runner de 95 afirmacions, però els repositoris, PDO i el comandament UC-005 són dobles deterministes: no s'ha emès una factura real ni provat SQL/locks MySQL. El servidor HTTP PHP local prova mètodes, flags OFF i barrera de producció, no un flux HMAC autenticat amb DB. La composició completa del runtime s'ha contrastat estàticament amb els fonts canònics; no s'ha executat tot el graf nadiu de dependències.

**Limitació explícita:** el contenidor no té mbstring. Les 30 afirmacions del guard compartit s'han executat amb un substitut local de `mb_strlen` basat en `iconv_strlen`, sobre fixtures ASCII. Aquest substitut no es versiona ni es desplega; no acredita mbstring natiu. Els altres sis runners no el necessiten. Tampoc hi ha driver PDO MySQL, servidor MySQL ni curl natiu per a una comunicació real.

[Manifest exacte de proves i blobs](../../05-proves-i-evidencies/UC-090/2026-10-27-fiscal-workflow-local.json). Els 21 fitxers de codi/config/tests locals es van contrastar per hash-object Git: reconstruir l'arbre GitHub amb els seus SHA retorna el mateix arbre de codi `a09156e1766d60cffb72dd431edfc4470b5fa957`. El README anterior es preserva íntegrament a `README-historic-2026-10-27.md`.

## Què no tanca aquest increment

No resol P0-B (tots els productors WEB/PAY), P0-C (dret liquidable després de la rectificació, fraccions/N:M, lots i pagador efectiu) ni P0-E (elecció autenticada real, executors de saldo/devolució i dispatcher). El tram fiscal nou és el cas F1 simple: no es presenta com a cobertura fiscal multifactura/compartida. Les fonts de notificació i consentiment que només existeixen com a closures continuen pendents de connexió.

Per tant **UC-090 global no està en DESENVOLUPAMENT COMPLET**. Aquest és un increment de codi connectat i provat en els límits anteriors, no un GO, una revisió fiscal aprovada o una autorització de merge/deploy. No s'han aplicat migracions, activat flags, enviat missatges, sol·licituds AEAT o bancàries, ni creat diners/saldo.
