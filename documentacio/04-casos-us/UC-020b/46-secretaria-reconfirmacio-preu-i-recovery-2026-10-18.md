# UC-020b · Secretaria: projecció, reconfirmació i recuperació comercial

**Data:** 18/10/2026. **PR propietària:** #973, \`audit/uc020b-sensitive-invoice-projection-20261016\`. **Estat:** IMPLEMENTAT EN BRANCA per a la UI i el transport; **NO-GO d'activació, no integrat a main**. La branca és compartida amb altres fronts; cap modificació a \`original/\` o \`codi-drive/\`.

## Governança i SHAs

- \`main\` comprovat a l'inici: \`6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6\`. SHA de la branca anterior al canvi: \`20c513e72b0e860b56362ae4b495b9c149298338\`.
- Codi i proves de la UI publicats al commit \`177e56f0e98335039cde8410995ec925a32a832e\`.
- S'han rellegit \`AGENTS.md\`, el registre/protocol de decisions, \`DECISIONS-FRACCIONAMENT-2026-10-11.md\`, fitxa i UML històrics UC-020b, els dossiers 31/42/43/44/45 i els serveis que executen preflight, autorització, journal, reconfirmació, CAS WEB, finalització SIF i notificació.
- **SUPERADA PARCIALMENT PER aquest canvi:** la frase dels dossiers 44/45 que declarava la *pantalla de Secretaria no connectada a la projecció de preu*. La nova UI està connectada al controlador HTTP existent de la mateixa PR, **però NO està autoritzada ni activa en entorn**. Es preserva l'històric i no s'atribueix a \`main\`.

## Canvis propis i classificació

| Fitxer canònic de la PR | Estat | Evidència |
| --- | --- | --- |
| \`intranet/validar-descomptes-sensibles.php\` | **Adaptat**: panell nou després de la decisió documental; conserva UI de custòdia i CSRF | blob \`3c8a6c2060992807ed129456e4815c40f6b3329d\` |
| \`intranet/js/uc020b-price-projection.js\` | **Nou, pendent de promoció a main**; màquina d'estats de les sis accions i retry | blob \`4a7a52d3ce7c9300be93cf36d0b9e128626f6f5b\` |
| \`intranet/tests/uc020b-price-projection-ui.test.cjs\` | **Nou**; executa el JS real amb DOM sintètic, cap xarxa | blob \`5b31b41431251e7fa82ab694a888af769624945a\` |
| \`intranet/tests/uc020b-secretaria-page-static.php\` | **Adaptat**: proves de panell, nonce i habilitació inicial negativa | blob \`27bffa808d4957f0177a24f4f4bdd9f292060cdc\` |
| \`.github/workflows/uc020b-offline-no-db.yml\` | **Adaptat**: nou JS i test Node, trigger per la ruta | blob \`65ebbeedbf6ced7bf4d9e523adc53327a1fc2acf\` |
| \`intranet/ajax/alumnes/projectSensitiveDiscountPrice.php\` | **Ja implementat en aquesta branca**, reutilitzat sense alterar | blob \`8666adc170546ed8789430fd007a34dc4e59d16a\` |
| \`intranet/SifInternalUC020bProjectionClient.php\`, \`UC020bSecretaryProjectionGate.php\` | **Ja implementats en aquesta branca**, reutilitzats, no duplicats | blobs \`32a91a5a687561145ff3ae3084038778e70ae509\` / \`476b51884ad136fbbc94b3bad42fa938a1b2747d\` |
| \`sif/public/api/discount-sensitive/projection.php\` i serveis de domini | **Pendent de promoció des de #973**; cap canvi d'aquesta fase | endpoint blob \`f6f34fd22d4a687cbe60080246a578e7943abe13\` |

El contrast exacte \`main\`/\`codi-drive/web-actual\`/\`codi-drive/intranet-actual\`/\`original\` dels fitxers de WEB i INTRANET és al dossier 45. Les diferències de main respecte al llegat no són errors per definició; no s'ha restaurat \`Intranet::sendMsgValidatCurosDescomptes\`, cap upload públic ni cap escriptura fiscal retirada.

## Recorregut real i límits

1. **Documentació:** WEB deixa la matrícula sensible TIPUS 5–8 en estat pendent sense IDPAG ni cobrament. Secretaria obté l'expedient amb identificador, revisa el document privat UC-116 i confirma el resultat documental. La revisió documental i la conformitat comercial són **dues accions diferents**.
2. **Oferta:** el nou botó \`Consultar tarifa autoritativa\` invoca \`projectSensitiveDiscountPrice.php\` per POST same-origin, sessió/CSRF, actor i rol actuals. Aquest endpoint signa PAY amb HMAC; les claus HMAC mai passen al navegador. L'acció \`inspect\` ha de tornar \`QUOTE_PREVIEW\`, import net amb 2 decimals i revisió de la tarifa, amb \`payment_enabled=false\`. El JavaScript només presenta camps permesos com a text.
3. **Journal:** la mateixa petició estable \`request_id\` es reutilitza per \`prepare\`; mai no es genera un nou ID per un reintent incert. La resposta \`WAITING_RECONFIRMATION\` no modifica WEB.
4. **Consentiment:** la UI **NO emet tokens**, no signa consentiment ni concedeix permisos a l'operador. Només pot enviar una prova opaca procedent d'un emissor **extern i prèviament aprovat**, amb comprovació explícita de l'import/revisió; el \`verify_consent\` privat del SIF ha de validar-la contra actor, revisió, quantitat, vigència i petició. Sense aquesta política i el seu emissor **no hi ha dret de continuar**. El camp és de tipus password, sense persistència al navegador.
5. **Commit:** només després de \`READY_FOR_WEB\` verificat apareix \`Aplicar preu revisat sense cobrar\`. El servidor rellegeix dades i controls; el navegador no envia import, categoria documental, document o motiu.
6. **Recuperació:** si \`complete\` retorna resposta incerta, **es bloqueja repetir complete** i el reintent usa \`reconcile\` amb el **mateix** \`request_id\`, que verifica el rebut WEB i finalitza SIF sense segona CAS. També es pot reconstruir l'acció de recovery després de recarregar introduint l'ID existent d'un expedient al SIF. Cap error 409/503 s'interpreta com a èxit.
7. **Notificació:** només post-\`DONE\` es presenta l'acció separada de \`reconcile-notification\`. L'outbox no ha estat connectat pel factory per a aquesta operació, per la qual cosa el servidor continuarà denegant-la fins que hi hagi política i composició aprovades. Cap resposta de pantalla declara SMTP enviat.

**Cap pas** emet factura, allibera per si sol el payment fence, activa checkout, aplica migracions o fa una devolució. L'actor té el dret del cas **només** si SIF verifica \`UC020B_*\`; el rol de documentació d'UC-116 no el substitueix. El preu AP/ordinari després d'una denegació definitiva està regit per \`DEC-UC020-FALLBACK-2026-10-16-01\`. En error tècnic o revisió encara pendent, falla tancat.

## Errors i proteccions verificados per test sintètic

- Sense \`QUOTE_PREVIEW\` no hi ha \`prepare\`; sense journal i prova aprovada no hi ha \`acknowledge\`; sense \`READY_FOR_WEB\` no hi ha \`complete\`.
- Una resposta d'un altre UUID o una fase inesperada no activa el següent botó.
- La mutació de l'expedient invalida l'oferta local; els identificadors no es canvien després de vincular una acció. Després d'un resultat incert només es permet el retry de la mateixa acció, amb l'excepció \`complete\` → \`reconcile\`.
- CSRF i els quatre camps estrictes es transporten per POST; \`proof\` només a \`acknowledge\`. Sense \`localStorage\`, \`sessionStorage\`, inserció \`innerHTML\`, dades sensibles en URL, ni correu/pagament.
- Import i revisió són només vista de la resposta ja filtrada; el servidor torna a verificar preu, autorització, ledgers, consentiment i payment fence en cada fase.

## Proves i verificació

**PASS natiu en Node.js v22.16.0**, amb els **blobs idèntics a GitHub** de JS i runner: \`node --check\` dels dos fitxers i \`node intranet/tests/uc020b-price-projection-ui.test.cjs\` → **24 PASS / 0 FAIL**. Cap HTTP o dada real. **PASS estàtic posterior a publicació: 11/11** invariants de DOM, nonce, bloc inicial, rutes, retry, integració CI i SHA de fitxer.

**NO EXECUTAT:** runner PHP de la pàgina actualitzat, suite agregada de 38 runners PHP, lints de PHP de la pàgina publicada, HTTP/HMAC real, PHP session/CSRF, MySQL/InnoDB de dues sessions, migracions/DDL, UC-116 MIME/hash real, Redsys, SMTP, PDFs, AEAT, E2E DEV/PRE. Les accions CI amb \`failure\` i \`steps=[]\` **no** s'atribueixen automàticament al codi.

L'evidència versionada del tall és [proves sintètiques UI 18/10](../../05-proves-i-evidencies/UC-020b/2026-10-18-ui-projeccio-comercial-offline.json).

## NO-GO vigent i dependències

- **PENDENT DECISIÓ / PRIVACITAT:** elegibilitat i proves documentals 5–8; permisos i revocació \`UC020B_*\`, text públic genèric aprovat, custòdia/retenció/accés a evidències; compatibilitat de promocions.
- **PENDENT IMPLEMENTACIÓ AUTORITZADA:** set closures privades \`authorize_case\`, \`no_economic_effects\`, \`resolve_quote\`, \`verify_fresh_quote\`, \`verify_consent\`, \`payment_fence\`, \`resolve_fresh_proposal\`; emissor legítim de prova opaca, concessió de grants i outbox neutre en factory.
- **PENDENT VALIDACIÓ FISCAL:** qualsevol canvi posterior a una factura o a un cobrament emès; no editar assentaments fiscals immutables.
- **PENDENT ENTORN:** \`web_dev\` físic InnoDB, migracions aprovades, secrets configurats fora Git, HMAC/roles/grants, preflight/schema, persistència i E2E. Les flags WEB/INTRANET/SIF continuen OFF.

L'actualització de la UI **no equival a una activació** i no autoritza merge, desplegament, FTP ni migració sense ordre explícita.