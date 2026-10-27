# EXEC-UC087-COMPLETITUD-2026-10-26-03

26/10/2026. Continuació de l’encàrrec UC087 a la mateixa PR #1307.

La responsable indica literalment «continua fins a acabar amb la implementació del cas». S’apliquen les decisions vigents de captura acadèmica sense revisió física, immutabilitat dels snapshots i seguretat UC107. Aquest registre concreta correccions de codi dins d’aquelles regles; no aprova una nova identitat acadèmica, política fiscal o operació d’entorn.

Baseline publicat: `c91fef506b725860b8b4028f873b96d4307f7851`. Main reconsultat: `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`, incorporat només a la branca amb `d0dec28b609b96c6238a5abbb82f17e1244ec92e`. Es preserven els fronts UC013/044/074/077/086 i la retirada del carregador USOC obsolet. Les seves autoritzacions i proves natives no s’estenen a UC087.

Correccions demostrables que es preparen:

- USOC: el document acadèmic d’un participant immutable es compara exactament; es conserva la comparació fiscal del PAYER, la normalització d’entrada i les claus originals.
- Reads UC087/107: no acceptar metadata o rebuts incomplets per EOF prematur o amb error; SQL, fingerprints, tokens i locks inalterats.
- GRUP: un participant només s’incorpora a l’estat local després de la resposta positiva exacta del servidor; els rebutjos no poden satisfer el mínim del formulari.
- PAY/CURS: acceptar també NIE amb prefix Z amb la mateixa comprovació de format i checksum ja aprovada.
- Canvi de curs USOC integrat a main: conservar tipus i país emissor en la còpia acadèmica i en el replay; cap canvi d’identitat, tarifa, elegibilitat o política Moodle.

La lectura econòmica d’alumne també presenta un defecte de dades: agrupa matrícules per DNI sense detectar classificacions conegudes contradictòries. S’hi prepara un rebuig preventiu abans d’agregar factures/crèdits, sense particionar identitats, canviar ACL, retornar dades addicionals o alterar la base històrica de consulta. Es conserva la compatibilitat de l’esquema antic i de classificacions íntegrament absents; una classificació parcial o contradicció explícita no acredita una mateixa persona. El contracte de crèdits sense metadades pròpies continua al seu front.

Qualsevol altra incompatibilitat descoberta s’ha de demostrar i contrastar amb el front propietari abans d’editar. Els contractes fiscals PACK/GRUP #1006/#856, les decisions d’identitat #1314/UC106 i les funcionalitats aparcades no s’absorbeixen. Els heads propietaris continuen #1006 `216f17599a2671ea12de5660270723475bafe95d`, #856 `724f0f3c309756a14766cc084fdffc1be5190ce6`, #1096 `bb888f1ad602427516e4ec8df9f362eab66903e2` i #976 `cc78ab8038091a57aabd55bfd0ee62a2570aa3f6`.

No s’executen PHP/Node natius, lints, SQL/MySQL, HTTP/navegador, SMTP, Redsys/AEAT/PDF, DDL, builder, FTP, desplegament o merge a main. IDOtro continua OFF. Les proves de font, models i V8 aïllat s’identificaran com a tals; runners natius només preparats. Implementació, verificació i pendents es fixaran al dossier següent amb SHA i fonts exactes.

Execució documentada al [dossier 39](../../documentacio/04-casos-us/UC-087/39-complecio-academica-i-revalidacio-2026-10-26.md), codi `0d2bd14f55ce41bb13cef3fee513f8c5d5fd2172`. Sis lots implementats; 18 suites V8 i 31 tests Python de font/model, sense execució nativa o d’entorn. Revisions independents de servidor, navegador i còpia/handoff acceptades; fronts i decisions pendents conservats.
