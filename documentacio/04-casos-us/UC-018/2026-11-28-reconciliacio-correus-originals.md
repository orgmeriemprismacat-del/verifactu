# UC-018 · Conciliació dels correus originals (28/11/2026)

Seguiment #2025, #2036 i #722. Decisió ja aprovada [DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01](../../../00-control/01-governanca/DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01.md): adreces internes @formacio, transport WEB.params i sis correus originals. La correcció no crea una política comercial nova.

- Els quatre destinataris interns divergents del SIF ara coincideixen amb WEB/PAY. Gmail i alumne no canvien.
- El claim signat incorpora codi de missatge i SHA-256 del destinatari que rebrà el mateix MailSMTPComvive. Es comproven sota el lock de la fila abans de passar de PENDING a SENDING; no es desa el correu en clar. Els controls de redirecció QA del transport continuen independents.
- Es conserven UUID, claus idempotents, textos, remitents, sis notificacions, credencials i consum original. Les files històriques amb hash antic es reutilitzen amb la seva identitat immutable, però un PENDING divergent no s'envia; revisió manual sense reescriptura ni segon outbox. SENT no es reenvia. No migrar automàticament.
- Actualització coordinada WEB/PAY i SIF necessària: el claim antic sense metadades es rebutja. No desplegar parcialment.
- Proves: regressió d'integració ampliada (sis hashes, replay, bloqueig de destinatari històric); comprovació estructural dels sis factories i dels dos hashes previs del manifest. PHP/MySQL/HTTP/SMTP no executats.
- La correcció no acredita que el contingut complet del formulari reenviat coincideixi amb la matrícula persistent; revisió d'escapament, dades server-side i error SMTP després de consum continuen pendents a #2036/#722.
- UC-017: plantilla OK i targeta privada ja candidates a #2032; KO #2035, reserva i còpia gestió no resolts per aquesta PR. Cap merge, FTP, flag, DDL, SMTP real o desplegament.

DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVES NATIVES PENDENTS / NO VERIFICAT / NO DESPLEGAT.

## Segon tall: comanda i resultat postconsum

- UC-017: comprovació de l'enllaç original de comanda: `PrismaPayUrls::url('/regal/pagament/')` + GiftLegacyLinkToken v2 amb propòsit payment. Es conserva la plantilla de comprador i la referència REGAL-id del cutover. S'afegeix la indicació de codi temporal només si els flags OTP vigents i l'entorn ho permeten. Gestió rep resum propi de comanda sense enllaç ni credencial, mateix destinatari i outbox. No es canvien els comptes bancaris, descomptes ni termini comercial; resta validar el circuit de transferència i recepció del correu.
- El claim signat dels dos correus de comanda també exigeix codi de missatge i hash del mateix destinatari usat a SMTP. Reutilitza el guard sota lock del primer tall. No es crea cap notificació nova ni es modifica la clau idempotent.
- UC-018: un error de claim o SMTP després del consum confirmat no provoca per si sol un error de matrícula. Es conserva la resposta amb token existent, s'anota identificador de matrícula i comptador (sense dades de destinatari ni secrets), i el registre d'outbox segueix pendent de conciliació; SENDING no es reintenta a cegues. No es neutralitzen altres errors de negoci, generació de token o operacions auxiliars. Falta acreditar aquests casos.
- Proves estructurals de paritat WEB/PAY i de separació/claim de comanda: 10/10 comprovacions V8 PASS. Regressió preparada al test GiftReservationNotificationBoundaryTest; PHP natiu/MySQL8/HTTP/SMTP no executats.
- Coordinació: #2032 ha incorporat també el correu KO (#2035), amb gates i #2038 pendent; la present PR modifica RegalCurs.php i manifest, que se solapen amb #2026/#2032 i altres PR. Reconciliació selectiva obligatòria abans de merge, amb preservació de tots els deltes. Actualització simultània dels endpoints/clients WEB/PAY/SIF. No es toca el transport ni s'autoritza cap enviament real.
