# UC-090 — Circuit documental autenticat i concessió comercial atòmica

**27/10/2026 · PR #1295 (DRAFT / NO-GO global).** Aquest dossier documenta codi real només a la branca. No s'ha desplegat a DEV, fusionat a main ni aplicat SQL.

## Recorregut disponible en codi

1. La sol·licitud postcobrament queda identificada per un REQUEST_ID immutable i un CHARGE confirmat al SIF.
2. Una persona amb grant per expedient `UC090_AUTHORIZE_PRICE` pot previsualitzar l'F1 original i autoritzar un nou preu net en cèntims exactes, sempre que la norma explícita permeti l'acumulació en el recorregut F1 simple.
3. L'endpoint intern HMAC `/api/late-discount/proof.php` accepta un document PDF/PNG/JPEG de fins a 2 MiB. El document es transmet en JSON signat, es crea en un fitxer temporal privat a PAY i passa pel servei canònic `DiscountEvidencePrivateStorage`. La taula de pujada passa de PREPARED a READY amb la mateixa idempotència per UUID.
4. El grant `UC090_ATTACH_PROOF` permet vincular només la pujada READY al mateix expedient; no concedeix elegibilitat. `UC090_REVIEW_PROOF` permet consultar-ne el SHA/MIME/mida, descarregar la còpia privada i registrar tres afirmacions humanes després d'haver rebut aquell hash en la sessió autenticada d'Intranet (caducitat 30 minuts). La revisió s'ancora al preu i a la norma ja autoritzats.
5. El factory `LateDiscountPostpaymentTrustedPreparationFactory::withStoredHumanReview()` utilitza les decisions de preu i revisió **ja persistides**, sense reutilitzar la decisió prepagament d'UC116 ni acceptar un booleà HTTP com a prova.
6. `LateDiscountPostpaymentDocumentaryGrantPreflight` consulta les fonts sota lock i retorna preu abans/després i reducció candidata en cèntims, **sense escriure** ni donar dret financer.
7. El `approve.php` intern signat accepta `reviewed-preview` i `prepare-and-approve`. En confirmar, `LateDiscountPostpaymentCommercialGrantApplication` obre una única transacció, prepara preu i prova congelats, registra la concessió comercial i cobertura SIF N:M i el vincle 1:1 amb la petició. Un ACK incert exigeix conciliació; el resultat és `COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW`, mai una rectificativa, ordre bancària o saldo.

## Fronteres de seguretat

- Sense camps de document, actor, IBAN, número de factura ni imports en els missatges d'aprovació comercial: només IDs de cas i concessió. El preu explícit només existeix al canal **separat** d'autorització del preu, revalidat pel SIF.
- Sessió + CSRF + rol d'Intranet, HMAC intern, permisos revocables per REQUEST_ID al SIF i fitxer privat físic. Els permisos per pujar/vincular, revisar, autoritzar preu i concedir comercialment tenen codis diferents; no hi ha drets implícits per ser Secretaria.
- El client Intranet no envia cap pathname ni nom original del fitxer a PAY; les respostes de revisió són genèriques. Els bytes només es retornen per l'acció de descàrrega autoritzada, amb resposta `no-store` i comprovació de SHA i MIME a Intranet.
- El contracte actual exigeix que el preu autoritzat i la revisió final corresponen al **mateix actor autoritzat**; no se n'ha deduït un model de delegació entre diversos responsables. Si cal separar persones, serà necessària traçabilitat comercial addicional.
- Tots els endpoints nous queden desactivats per defecte i exigeixen `SIF_ENV=development`.

## Configuració DEV a validar, no activada

- PAY-DEV: `SIF_UC090_PRICE_DEV_ENABLED`, `SIF_UC090_PROOF_DEV_ENABLED`, `SIF_UC090_APPROVAL_DEV_ENABLED`, amb `SIF_UC090_PRICE_ALLOWED_ROLES`, `SIF_UC090_PROOF_ATTACH_ROLES`, `SIF_UC090_PROOF_REVIEW_ROLES`, `SIF_UC090_APPROVAL_ROLES` i custòdia privada UC116 configurada fora del DocumentRoot.
- Intranet-DEV: els tres flags equivalents, `SIF_UC090_PRICE_SECRETARY_ROLES`, `SIF_UC090_PROOF_SECRETARY_ROLES`, `SIF_UC090_APPROVAL_SECRETARY_ROLES`; clau interna HMAC per PAY-DEV i configuració de sessió correcta.
- SIF DEV: migracions UC090 prèvies més `2026_10_27_000099_uc090_postpayment_private_proof.sql`; cal examinar FKs, charset i motor MySQL 8 abans d'aplicar-les. Les taules són addicions amb permisos de DB limitats; no hi ha seeds d'actors, regles o documents.
- No hi ha encara ruta de menú integrada d'Intranet ni worker específic de retenció, purga i reconciliació de pujada si el fitxer privat sobreviu sense confirmació DB. Aquests punts continuen pendents.

## Proves locals i límits

L'últim tall local, PHP 8.4.24 i Node 22, supera **26 runners PHP (489 comprovacions / 0 errors)**. La selecció recent directament relacionada amb el canal i la concessió consta de 33 PASS del cicle documental, 9 del factory de revisió, 24 del contracte HTTP, 15 de la signatura HMAC, 10 de la sessió de lliurament, 17 del preflight i 17 del coordinador transaccional: **125 comprovacions / 0 errors**. Totes les fonts i tests nous publicats es contrasten amb el seu `git hash-object` de GitHub. Les 26 suites locals contenen dobles PDO i algunes variants locals de dependències anteriors: **489 PASS no són 489 proves E2E ni una suite completa certificada del HEAD del GitHub**.

**No executat:** MySQL 8 real, DDL, concurrència, HTTP/HMAC/CSRF al hosting, moviment de fitxer entre els dos servidors, reintents després de caiguda real, client/pagador, AEAT o banc. PHP i JavaScript nous han passat checks de sintaxi localment.

## Bloquejos globals vigents

Aquest increment resol un recorregut comercial **limitat a una F1 original aïllada i una norma expressament acumulable**. Encara falta l'evidència històrica per normes no acumulables, factures N:M/PACK/GRUP, atribució de lots i pagador legítim, conciliació de deute i superàvit real, classificació/correcció UC074/UC005, elecció autenticada del pagador, devolució o saldo canònic, outbox/notificacions i recuperació integral. Tot allò que només sigui a PR, inclòs aquest codi, no es considera integrat a `main`.

**No s'han aplicat DDL, desplegat res ni efectuat transferències, crèdits, reembossaments, AEAT, Redsys o correus.**