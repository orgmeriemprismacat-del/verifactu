# UC-091 — Integració del circuit comercial i bancari amb proves natives

Data: 27/10/2026. Candidata: PR #1364, branca `integration/uc091-sif-hardening-uc118-20261027`.

## Estat i abast exacte

**DESENVOLUPAMENT COMPLET EN CANDIDATA del circuit ordinari UC-091 descrit a continuació.** La declaració es refereix a la implementació del codi i al cablejat dels seus consumidors; **no** significa validació integrada completa, fusió a `main`, aprovació fiscal, activació o desplegament. Proves natives selectives: **171 casos PHP + 43 casos Node, 0 errors**. Suite completa del repositori, MySQL8 real, HTTP i hosting: **PENDENTS**.

L'abast és el grup WEB d'un únic curs/edició, entre 3 i 500 participants, amb oferta comercial acceptada i conservada al journal UC-091, un receptor fiscal per cobrament i fraccions successives sobre el saldo SIF. Es mantenen les decisions de fraccionament i les fronteres UC-088/UC-107/UC-118 existents. No s'ha aprovat cap regla nova ni una precedència de tarifes `CURS/MES`: les dades ambigües continuen rebutjades. Pactes excepcionals d'Intranet, canvi de membres després del cobrament, multireceptor i reconstrucció automàtica d'ofertes històriques no s'incorporen silenciosament a aquest circuit.

**SUPERADES PER aquesta continuació:** les afirmacions històriques que UC-091 només disposava de classes pures no connectades a UC-016, que no es transportava `payment.paid_before`, o que la nova integració només tenia comprovacions de text. Es preserva l'històric d'evidències i no s'atribueixen PASS antics als SHA nous.

## Procedència i preservació de fronts

- PR #1364 abans del canvi: `fcc69c7e0185f66875a79bfdc8b77d8a61212a62`.
- Base WEB UC-118 preservada: `8ad37e6e294126876b9a737428d325653d5b95b7` de #1328. Es conserven els helpers nous d'edició, clau, SMTP, confirmació V1, single-flight i els canvis UC-087/107; cap fitxer funcional WEB es reemplaça en aquest increment.
- Integració UC-016 recuperada selectivament: `3634b9ee42d1c1f75a7198656d843b4af9247d3e`, branca `integration/uc091-uc016-locked-preflight-20261027`. No s'ha fet merge massiu d'aquesta branca ni modificat #1099.
- `main` observat: `d2c434cc0ec07d2364f9ee13970753c4da95522b`; no modificat. La reconciliació de la candidata amb el `main` que es vulgui fusionar és una revisió posterior, no implícita en aquest tall.
- Governança: `AGENTS.md`, protocol de decisions i registre vigents consultats. Són correccions tècniques de les regles existents, no una autorització per cobrar, modificar preus o desplegar.

## Recorregut implementat

1. **WEB:** es reutilitza el recorregut UC-118/091 del pare: resum anterior al POST, confirmació vinculada a la sessió, HMAC, empremtes comercial i d'alta diferents, tarifa revalidada, matrícules i quota inicial dins el mateix COMMIT WEB. No s'accepta una quota JSON del navegador a SIF.
2. **Lectura comercial:** el productor real `RedsysGroupPaymentIntentService::create()` obre o comprova una transacció WEB de lectura RR. `previewAndBuild()` recupera la quota autoritativa, comprova els participants i construeix el payload amb `LegacyGroupInvoicePayloadBuilder`. **Abans** de l'escriptura provisional SIF, `assertCommercialMatches()` verifica imports, quantitat, aliases de base i relacions exactes. Aquesta fase no inventa un saldo pagat ni una autorització bancària.
3. **Stage SIF reversible:** el mateix productor prepara l'operació dins una transacció SIF encara no confirmada. Si la transacció pertany a un caller, s'utilitza un savepoint propi; un error no deixa l'stage UC-091 disponible per a un COMMIT accidental de l'operació exterior.
4. **Cobertura bloquejada:** el productor existent crida `SharedInstallmentCommercialCoverageRepository::lockForNewInvoice()`. Només el `paid_before` retornat pel graf fiscal SIF bloquejat arriba a la verificació final. La projecció `PAGAMENT` de WEB es contrasta, però no es converteix en font autoritativa del saldo.
5. **Barrera final:** `Uc091GroupLockedPreIntentBoundary::verify()` torna a llegir la quota acceptada dins la mateixa transacció WEB, reconstrueix el payload fiscal i el compara també amb el que s'ha preparat realment. Es vinculen operació, IDPAG, receptor, totals, participants i saldo. `payment.paid_before`, `total` i `pending_before` es conserven canònicament; un alias preexistent contradictori causa rebuig.
6. **Ordre bancària:** `GroupIntentSnapshotValidator` valida el contracte fraccionat UC-091 abans de reutilitzar o generar `DS_ORDER`. Es conserva el contracte numèric històric per als callers antics, però un snapshot amb evidència UC-091 no pot degradar-se a aquell contracte eliminant el marcador d'esdeveniment.
7. **Confirmació i recuperació:** BEGIN, COMMIT, rollback, savepoint i lectura de les cinc fonts d'evidència bancària es comproven. Un error PDO no significa «no cobrat». Si es perd l'ACK d'un COMMIT que sí s'ha produït, la repetició compatible recupera la mateixa ordre; no genera una segona ordre. El callback i la liquidació real continuen pertanyent al worker SIF existent, no a un nou emissor UC-091.

El stage provisional abans de disposar del saldo bloquejat no és un efecte comercial confirmat: no hi ha COMMIT ni DS_ORDER abans de superar la barrera final. No es declara atomicitat distribuïda entre WEB i SIF. Un caller que és propietari de la transacció SIF continua havent de confirmar-la abans de donar la resposta externa.

## Errors reals reproduïts i corregits

Les primeres execucions natives van donar 49/80 en la suite de dues fases i 18/36 en la del productor real. Es van reproduir fraccions legítimes rebutjades perquè faltava `paid_before`, payloads comercials inconsistents acceptats, BEGIN/COMMIT falsos no verificats i lectures bancàries fallides tractades com a absència d'evidència. Les mateixes regressions, ampliades amb el constructor fiscal real i el validador de fraccions, ara passen.

Exemple provat: 3 matrícules de brut 120,00 EUR amb descompte 20,00 EUR cadascuna: brut total 360,00; descompte 60,00; obligació 300,00. Una fracció de 75,00 no reemplaça l'obligació comercial. També es proven fraccions posteriors, últim cèntim, edició `B2`, desviacions de preu, membres, identificadors, hashes, saldo i relacions.

## Proves executades, no inferides

| Runner | Resultat | Què executa realment | Què és sintètic |
| --- | --- | --- | --- |
| `run-uc091-two-phase-integration-fake-pdo.php` | 80/80 | Sis components UC-091 | PDO i builder fiscal |
| `run-uc091-real-intent-transaction-fake-pdo.php` | 36/36 | Productor complet d'intencions, UC-091 i validador GRUP | PDO, ledger, col·laboradors fiscals, generador i persistència d'intencions |
| `run-uc091-real-builder-bank-boundary-pure.php` | 55/55 | Builder fiscal real, DecimalAmount, FiscalYearResolver, UC-091 i validador GRUP | PDO |
| `uc091_runtime_manifest_pure.cjs` | 18/18 | Extensió de l'inventari | Inventari de prova |
| `uc091_real_package_builder_pure.cjs` | 25/25 | Constructor de paquets existent i extensió | Arbre temporal de fitxers de prova; retirat al final |

PHP 8.4.24 i Node 22.16.0. `node scripts/uc091-sif-native-gate.cjs --integration-core`: **26/26 tasques**, inclosos 16 lints PHP, 5 comprovacions de sintaxi Node i els cinc runners anteriors. La sintaxi del gate conjunt WEB també s'ha comprovat separadament. Els SHA dels fitxers executats consten a `documentacio/05-proves-i-evidencies/UC-091/2026-10-27-uc091-native-integration.json`.

**Límit explícit:** el checkout local és selectiu. `--integration-core` no és una manera de donar per superat el gate complet. El gate SIF sense aquest argument exigeix l'inventari efectiu i la resta de regressions, i falla tancat quan falten. El gate complet UC-118/UC-091 no s'ha executat en aquest tall.

## Inventari, configuració i operació

`sif/config/uc091-runtime-manifest.cjs` declara 13 dependències revisades i amplia, sense mutar ni substituir, el JSON compartit `pay-domain-deployment.json`. El **constructor de paquets existent** i el gate SIF consumeixen aquesta mateixa extensió. Es preserven les incorporacions WEB de l'altre front i es rebutgen duplicats, fitxers absents o runtime no revisat. La prova del constructor genera només un arbre temporal sintètic, no un paquet validat del repositori complet ni cap enviament FTP.

`SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED` continua absent/OFF per defecte. La branca manté la restricció explícita DEV/TEST i exigeix el mode compartit autoritzat; PRE/PROD es rebutgen quan es pretén activar aquesta candidata. Cap configuració efectiva s'ha canviat. Exemple documental de valor segur: `SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED=0` al fitxer privat carregat per SIF. L'usuari de WEB, la migració UC-091, els grants i la clau HMAC han de validar-se separadament abans d'una prova d'entorn.

## Validació pendent abans d'integrar o activar

El desenvolupament de codi d'aquest recorregut no substitueix: regressió completa del checkout reconciliat; MySQL8 real amb dues sessions, locks/phantoms/savepoints i resultats de COMMIT incert; dades i àmbits `CURS/MES`; permisos i HMAC; HTTP/CSRF/sessió/recuperació; liquidació del worker amb SIF real; sandbox Redsys, SMTP i comprovació de hosting. Tampoc autoritza ampliar receptors, modificar regles comercials o reprocessar grups històrics sense oferta acreditada.

**Estats separats:** codi del circuit ordinari implementat a candidata; proves natives selectives superades; validació integrada i fiscal pendent; no fusionat a main; no desplegat; flags no activats. **NO-GO de release** fins a superar els controls d'entorn i la revisió de la candidata completa.
