# UC-1764 — Confirmació de la inscripció sense segon codi: cinc circuits

Estat: **PR #1961 FUSIONADA A `main` AMB FLAGS OFF / NO-GO D'ACTIVACIÓ** (23/11/2026). La fusió del repositori no acredita desplegament ni execució de migracions o compres reals; verificar-ho a l'entorn abans d'activar.

Branca: `feat/fresh-confirmation-group-taller-gift-20261123`

## Criteri funcional acordat

- **Només la inscripció acabada de completar** dóna una autorització breu de sessió per continuar des de la **pàgina de confirmació de la inscripció** sense introduir un segon codi.
- **CURS, PACK, GRUP, TALLER i REGAL** són els cinc circuits afectats.
- **TASTETS queda fora**: no es paga. No afegir codi ni passarel·la.
- En tornar més tard pels **enllaços de pagament** de correu, la identitat s'ha de verificar amb codi d'accés del correu. La simple possessió d'un enllaç no és prova d'identitat.
- No tocar les pàgines posteriors a la resposta de Redsys, la numeració fiscal, els hashes SIF, l'AEAT ni les factures.

## Estat d'implementació al codi

| Circuit | Confirmació WEB→PAY | Codi al pagament posterior | Observació |
|---|---|---|---|
| CURS | Ja integrat a main | Ja existia | No modificar |
| PACK | Ja integrat a main | Ja existia | No modificar |
| GRUP | Preparat en aquesta branca | Ja existia | Confirmació acadèmica GC2 separada |
| TALLER | Preparat en aquesta branca | Extensió de servei prevista en aquesta branca | Circuits de pagament llegats; revisar camps / imports |
| REGAL | Preparat en aquesta branca | Extensió de servei prevista en aquesta branca | No exposar codi de regal ni destinatari fiscal abans de verificar |
| TASTETS | Exclòs | No aplica | Sense pagament |

Els tickets d'inici són HMAC-SHA256 amb nonce i expiració curtíssima; es transmeten de WEB a PAY per POST, no per localStorage/sessionStorage/URL de pagament. PAY comprova la sessió host-only HttpOnly, matrícula/receptor, fiscalitat i revocacions. Els POST de TALLER i REGAL tenen validació al servidor; JS no és autoritat d'accés.

## Activació (NO FER ENCARA)

1. Aplicar **només a sif_dev** i registrar a l'inventari de migracions `2026_11_23_0001851_workshop_gift_payment_access_code.sql` després de comprovar les migracions prèvies 1764/1765/1850. Comprovar constraints MySQL8 i esquema físic.
2. Revisar els secrets i perfils SMTP d'entorn DEV: el secret de ticket WEB/PAY ha de coincidir i els missatges de codi s'han d'enviar exclusivament a la safata de proves configurada.
3. Flags exclusius DEV, tots inicialment **0**:
   - `SIF_FRESH_CONFIRMATION_SESSION_ENABLED`
   - `SIF_PAYMENT_TALLER_ACCESS_CODE_ENABLED`
   - `SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED`
   El codi d'accés pare `SIF_PAYMENT_ACCESS_OTP_ENABLED` i els flags PACK/GRUP existents també han d'estar correctament configurats.
4. Les 25 còpies privades dels fitxers WEB afectats s'han reconciliat a la branca i els seus SHA-256 consten al `release-manifest.json`. Les 4 còpies amb diferències històriques han preservat aquests canvis. **Abans del desplegament**, reconstruir el checkout privat amb el generador canònic de PAY, validar la integritat de tot el manifest (no només les 25 entrades) i contrastar l'inventari FTP.
5. Executar `php -l` de tots els PHP afectats, el test de contracte estàtic, MySQL8, navegadors, correu de prova, Redsys TEST i el recorregut fiscal. No afirmar desplegament correcte només per validació sintàctica JavaScript.

## QA d'acceptació imprescindible

- Cada circuit: inscripció nova→confirmació→botó de pagament→revisió fiscal (quan pertoqui)→Redsys TEST, **sense segon codi**.
- Cada circuit: enllaç de pagament original del correu, obert en un altre navegador: **exigeix codi**, i no mostra dades personals, fiscals ni codis de regal abans d'una autorització.
- Un URL de confirmació reenviat/reobert sense el POST inicial: **no salta el codi**.
- Ticket repetit, forjat, caducat, amb origen no permès, amb matrícula diferent, amb pagador canviat o pagament revocat: **403** i cap cobrament.
- Font diferent: un codi CURS no serveix per TALLER ni REGAL; cap ticket de GRUP serveix per una altra composició.
- REGAL: comprador, receptor fiscal, destinatari del regal i codi de regal correctament separats; no filtrar el codi de bescanvi.
- GRUP: responsable autoritzat i tots els membres dins l'IDPAG; revisar la maquetació de la pàgina de continuació per conservar l'estil PrisMa.
- TALLER: importar i document correcte per pagaments complets/fraccionats; sense saltar-se limitacions del backend.
- SIF: import, intenció de pagament, idempotència, notificacions, factura PDF/QR AEAT i workers sense regressions.
- TASTETS: cap modificació ni codi d'accés.

**Pendents de verificació real**: `php -l` i execució PHP, BD/migració, PAY-DEV, SMTP/Redsys, fiscalitat i desplegament FTP. L'autorització per fusionar el codi amb tots els flags nous desactivats no implica autorització d'activar-lo ni de desplegar-lo sense evidències.

## Evidència de revisió estàtica abans de la fusió

- Sintaxi JavaScript dels 10 scripts afectats: comprovada.
- 16 PHP crítics: comprovació lèxica d'equilibri de delimitadors i quotes sense anomalies; **no és `php -l`**.
- WEB→PAY: 25/25 còpies de fitxers incloses al manifest amb SHA-256 actualitzat.
- Quatre diferències històriques del checkout privat preservades, sense solapament amb el canvi.
- TASTETS: cap fitxer modificat.
- Flags nous `SIF_PAYMENT_TALLER_ACCESS_CODE_ENABLED` i `SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED` OFF per defecte.
- `SIF_FRESH_CONFIRMATION_SESSION_ENABLED` continua limitat a desenvolupament.
- Integració del codi ≠ funcionalitat activada ni validació E2E.

## Seguiment de seguretat després de la fusió — contactes autoritzats

La revisió estàtica posterior al merge ha detectat que `PaymentAccessOtpService::contact()` podia restablir el correu original de CURS/TALLER si una autorització de Secretaria havia estat **revocada** (cap fila ACTIVE). Per a REGAL el servei inicialment no consultava cap fila de `payment_access_contact`, malgrat que la migració 1851 admet aquest SOURCE_TYPE.

**Correcció implementada a la PR #1963**, branca `fix/uc1764-revoked-contact-fail-closed-20261123` (integració del codi amb flags OFF, activació pendent de QA):
- CURS/TALLER: mantenir el correu autoritzat quan hi ha exactament una autorització ACTIVE vàlida; si no hi ha cap ACTIVE però existeix qualsevol antecedent per al mateix SOURCE_TYPE/IDPAG, denegar el codi amb 403. Mai recuperar el correu acadèmic automàticament després de la revocació.
- REGAL: si existeix qualsevol historial de contacte per al regal, denegar temporalment amb 403. La taula de contacte només conté nom i correu, **no** documentació fiscal; no és segur reinterpretar-ne una autorització com un canvi de comprador fiscal. Cal dissenyar el procés de delegació abans d'habilitar-lo.
- La revalidació a `verify()` i `verifiedPayer()` torna a cridar `contact()` i revoca així la continuació d'un accés antic quan es detecta el canvi. La comprovació de contacte no garanteix evitar una cursa de revocació entre lectura i enviament SMTP; s'ha de cobrir amb QA/concurrència.

**Proves obligatòries abans d'activar a DEV:**
1. CURS/TALLER sense historial: codi al correu original; amb autorització ACTIVE: codi només al correu autoritzat; revocada: 403, cap enviament i cap reutilització del grant anterior.
2. REGAL sense historial: comprador original; amb contacte ACTIVE o REVOKED: 403 i no enviar cap correu. El canvi de comprador fiscal continua **no implementat**.
3. Un codi enviat abans de la revocació no es pot verificar després; una sessió verificada tampoc pot crear un cobrament després de la revocació.
4. Executar `node web/tests/fresh_confirmation_session_contract_no_db.cjs` (només estàtic), `php -l`, proves MySQL8, SMTP QA, HTTP entre navegadors i Redsys TEST amb el desplegament privat verificat.

No autoritzar PRE/PROD, migracions ni activació a partir d'aquesta revisió estàtica.


## Guia d'activacio a DEV — variables i dependències (23/11/2026)

**No aplicat al runtime:** flags actuals OFF, sense migracions ni desplegament acreditat. La implementació de la sessió sense segon codi es limita a SIF_ENV=development. Mai usar secrets reals a Git, WEB públic o JS.

### Preflight obligatori abans de posar cap flag a 1

1. Validar el release complet WEB/PAY privat i els 963 SHA-256 del manifest, tenint en compte les quatre divergències històriques intencionades.
2. Verificar a sif_dev (sense reaplicar): 2026_11_14_0001764_payment_access_otp.sql, 2026_11_16_0001765_grouped_payment_access_otp.sql, 2026_11_17_0001850_fresh_confirmation_session.sql i 2026_11_23_0001851_workshop_gift_payment_access_code.sql, en aquest ordre. Comprovar CHECK/FK/indexos MySQL8 i payment_confirmation_session_redeem.
3. Validar el perfil SMTP vigent web_dev.params/autentificacioPagament i el destinatari QA. Al loader privat de PAY-DEV, definir SIF_DEV_SMTP_TEST_RECIPIENT habilita automàticament SIF_NOTIFICATION_SMTP_ENABLED=1: revisar també workers/cron de notificacions abans de configurar-lo.
4. Validar php -l, test de contracte Node, MySQL, HTTP en diversos navegadors, SMTP, Redsys TEST, fraccionats i integració fiscal. No autoritzar PRE/PROD.

### WEB-DEV — configuració del procés PHP

El fitxer de mostra web/app/inc/development-php-process.environment.example.txt no és auto-carregat. Cal configurar en privat al procés PHP de web-dev.prisma.cat:

~~~dotenv
SIF_ENV=development
SIF_FRESH_CONFIRMATION_SESSION_ENABLED=1
SIF_FRESH_CONFIRMATION_SESSION_SECRET=<nova-clau-aleatoria-minim-32-bytes-compartida-amb-PAY-DEV>
~~~

El secret anterior ha de ser exactament el mateix a WEB-DEV i PAY-DEV, però diferent del de TEST/PRE/PROD. No posar-lo a URL, JS ni storage del navegador. Els flags TALLER/REGAL de WEB només es poden canviar quan el seu circuit PAY està verificat.

### PAY-DEV — afegir a l'INI privat existent (mai substituir-lo)

Configuració objectiu **només després del preflight**, no és una ordre d'activació immediata:

~~~ini
SIF_ENV="development"
SIF_PAY_WEB_ROOT="/furanet/sites/pay-dev.prisma.cat/web/htdocs/private/checkout-release"
SIF_FRESH_CONFIRMATION_SESSION_ENABLED="1"
SIF_FRESH_CONFIRMATION_SESSION_SECRET="<mateixa-clau-privada-de-WEB-DEV>"
SIF_PAYMENT_ACCESS_OTP_ENABLED="1"
SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED="1"
SIF_PAYMENT_TALLER_ACCESS_CODE_ENABLED="1"
SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED="1"
SIF_PAYMENT_ACCESS_OTP_SECRET="<clau-independent-aleatoria-minim-32-caracters>"
SIF_DEV_SMTP_TEST_RECIPIENT="<bustia-qa-autoritzada>"
UC014_COURSE_CHECKOUT_HMAC_SECRET="<clau-vigent-CURS-minim-32-caracters>"
SIF_UC015_PACK_CHECKOUT_HMAC_SECRET="<clau-vigent-PACK-minim-32-caracters>"
SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET="<clau-vigent-GRUP-minim-32-caracters>"
SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET="<clau-vigent-REGAL-minim-32-caracters>"
SIF_GIFT_CHECKOUT_URL="https://pay-dev.prisma.cat/confirmarFacturacioRegal/"
~~~

Les claus HMAC de checkout han de ser les ja utilitzades pels emissors de tokens del mateix entorn. No rotar-les sense controlar tokens vigents. La clau OTP i la clau de sessió són **independents**.

### Condicions extra per circuit

- CURS: flag pare SIF_PAYMENT_ACCESS_OTP_ENABLED=1 i secret UC014_COURSE_CHECKOUT_HMAC_SECRET vigent.
- PACK: afegir SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1 i secret SIF_UC015_PACK_CHECKOUT_HMAC_SECRET; comprovar scope de múltiples matrícules.
- GRUP: requereix addicionalment SIF_REDSYS_GROUP_CUTOVER_ENABLED=1 **només quan el cutover SIF GRUP estigui verificat**; no és segur activar-lo per provar exclusivament el codi.
- TALLER: depèn del flag pare i de SIF_PAYMENT_TALLER_ACCESS_CODE_ENABLED=1; comprovar deute, import, fraccions i callback Redsys llegat.
- REGAL: requereix SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=1 i SIF_REDSYS_GIFT_CUTOVER_ENABLED=1, amb drenatge i SIF fiscal verificats. Si no, el guard bloqueja l'operació. NO activar el flag de REGAL abans de validar el cutover.
- Enllaços GP2 de PACK/GRUP: SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED i SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS tenen un procés separat d'aprovació; no són prerequisits genèrics del tiquet de confirmació.
- TASTETS: exclòs.

L'ordre de QA és CURS → PACK → GRUP → TALLER → REGAL; en cada circuit alta recent sense segon codi, correu en segon navegador amb codi, ticket caducat/repetit, canvi/revocació de pagador, import/fraccionat, factura/intent/callback sense duplicats. Els flags de producció romanen OFF i el merge a main no equival a desplegament ni acceptació funcional.

### Rollback

Davant fallada de sessió, tornar SIF_FRESH_CONFIRMATION_SESSION_ENABLED=0 **als dos processos** WEB/PAY; no reviure tokens ni saltar codi. Per a problemes d'OTP, desactivar el circuit concret només després de revisar que el seu checkout anterior és segur; especialment REGAL no pot tornar a un cobrament llegat si el cutover SIF està activat. No revertir migracions o intents monetaris a cegues.


## Backport DEV 08/12/2026 — activació per circuit (branca temporal, NO-GO)
Base de desplegament declarada: `93b51506de531369aac45a6854db7190a7832718` (19/11/2026). Backport de #1955, #1961, #1963 sense la resta de main. Verificar bytes FTP i BD abans de desplegar.

Nou `SIF_FRESH_CONFIRMATION_SESSION_SOURCES=CURS,PACK` (mateix valor WEB-DEV i PAY-DEV). Valor absent limita a CURS/PACK; buit o invàlid denega. Emissor i verificador comproven font; PAY exigeix també els flags OTP/cutover del circuit. Afegir GRUP només després de QA del cutover existent; TALLER/REGAL queden fora d'aquesta primera activació. El flag global continua OFF per defecte. No activar ni canviar flags de cutover com a part del hotfix. Revalidar manifest físic, proves PHP/Node, MySQL8, HTTP, SMTP i Redsys TEST. Cap autorització PRE/PROD.
