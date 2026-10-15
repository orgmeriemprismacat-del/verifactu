# UC-001 · Consolidació del client documental intern (15/10/2026)

**Abast exclusiu:** client de descàrrega INTRANET → SIF i dues regressions. **UC-001 OBERTA / NO-GO.** No es fusiona cap PR, no es desplega, no es toquen BD, flags, pins ni secrets.

## Tall i decisions

- Main de lectura: \`e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7\` (15/10/2026).
- Blob base \`intranet/SifInternalDocumentClient.php\`: \`158a525e19fb07b83a2688da61a0808025e58712\`, encara sense els ajustos.
- Blob candidat: \`319f0d4235afb3638ecffacb35dd73e966627150\`, idèntic byte a byte al candidat offline contrastat en la represa anterior.
- Procedència: \`codi-drive/intranet-actual/SifInternalDocumentClient.php\` (referència); **no es copia en bloc**. Es preserven HMAC, \`Uc001ReadChannelGate\`, límits d'entorn, \`CURLOPT_FOLLOWLOCATION=false\` i fallback stream.
- \`original/\` i \`codi-drive/\` intactes.
- Contracte existent: \`DEC-GOV-2026-10-11-01\`, \`AGENTS.md\`, \`registre-decisions.md\`, dossier UC-001 (documents 00/32/34). **Cap decisió fiscal nova**.

## Defectes i correccions

1. **IPv6 en TEST.** \`Uc001ReadChannelGate\` accepta el host \`[::1]\` quan el destí és HTTP TEST, la flag de HTTP local és \`1\` i la ruta és de consulta documental. El constructor del client el rebutjava perquè comparava \`::1\`. S'alinea el mateix host sense ampliar HTTPS/hosts de DEV ni permetre HTTP en PRE/PROD.
2. **Memòria de cURL.** Abans \`CURLOPT_RETURNTRANSFER\` acumulava tot el document i aplicava 20 MiB només després. Ara un \`CURLOPT_WRITEFUNCTION\` talla abans de superar el pressupost. No lliura bytes parcials, no segueix redireccions i no reintenta automàticament. El fallback amb streams conserva la lectura limitada a 20 MiB + 1 byte.

## Recorregut, errors i persistència

\`POST intranet/ajax/alumnes/sifDocument.php\` → sessió/permís d'UC-007 → mateix origen i gate SIF → \`SifInternalDocumentClient::download\` (HMAC, timestamp, request-id i actor) → \`POST /api/documents/download.php\` al SIF → control d'accés a factura i document custodiat → bytes verificats → resposta adjunta al navegador.

La descàrrega **no genera ni modifica** \`factura\`, \`payment_transaction\`, \`factura_documents\` o \`fiscal_queue\`. Si falla el transport, el límit, la integritat, els permisos o l'entorn: error, cap PDF parcial i cap reemissió. El worker de PDF, el correu i AEAT són dependències separades. Aquesta revisió no acredita les seves execucions.

## Cobertura i altres fronts

| Peça | Estat verificat | Acció |
| --- | --- | --- |
| \`intranet/SifInternalDocumentClient.php\` | **ADAPTAT en aquesta branca** | Enduriment acotat del client ja canònic |
| \`intranet/Uc001ReadChannelGate.php\`, \`ajax/alumnes/sifDocument.php\` | **Ja consolidats per al contracte inspeccionat** | No duplicar ni activar |
| \`sif/src/Service/InternalInvoiceIssuePayloadPolicy.php\` | **Pendent a #879** | Defecte de rectificatives a la ruta genèrica; no crear implementació competidora |
| \`intranet/ajax/alumnes/sifFactures.php\`, \`PrivateDocumentStore.php\` | **Pendents a #876** | No tocar les seves regressions |
| \`sif/src/Repository/InvoiceRepository.php\` i writer WEB | **Pendent a #838** | No confondre històric migrat amb sincronització de noves factures |
| \`intranet/Intranet.php\` | **Integrat a main** (#886) | No restaurar còpies antigues |
| \`intranet/js/general.js\` | **Pendent de promoció adaptada** | L'origen té URLs fixes de PROD, AJAX de menú i rol i dependències absents |
| \`ajax/alumnes/mostraModalConsultaInformacio_Factures.php\` i \`mostraModalPrevFactura_Factures.php\` | **Pendent de promoció adaptada** | Origen utilitza guard de mutació per a lectura i classes/connexions encara no integrades |
| \`ajax/alumnes/descarregaFactura.php\` | **Substitució per definir** | El legacy genera PDF nou amb Dompdf. No recuperar com a via d'emissió |
| \`intranet/Uc001InvoicePageCutoverGate.php\` | **Conservat, NO-GO** | Les 4 absències del gate entre 42 dependències continuen bloquejant la pàgina |

La política fiscal de #879, el read-path de #876 i les relacions WEB de #838 continuen **fora de main en PR draft** al tall. No es pretén un release de la pantalla afegint fitxers ficticis que passin superficialment el gate.

## Proves i límits

- **EXECUTAT localment en aquesta represa:** reproducció offline del paquet anterior que conté el **mateix blob PHP exactament**: 19 casos de constructor/destí, 14 de cURL fals i 6 dels tombstones 410: **39 PASS**; lint de les fonts del paquet i sintaxi Bash. La reproducció no consulta Internet, MySQL ni SIF HTTP.
- **Afegit a aquesta branca:** \`test-uc001-document-targets.php\` (12 casos) i \`test-uc001-document-curl-budget.php\` (4 casos amb cURL simulat, executar amb \`php -n\`). Aquests tests no es compten com a executats fins a reproduir-los sobre el checkout complet.
- **NO EXECUTAT:** suite UC-001 integral i MySQL; HTTP real, navegador, rol revocat, document de 20 MiB real, PDF/QR immutable, SMTP, AEAT, concur­rència i E2E DEV/PRE.

Ordres en checkout complet:
\`\`\`bash
php -l intranet/SifInternalDocumentClient.php
php -l intranet/tests/test-uc001-document-targets.php
php -l intranet/tests/test-uc001-document-curl-budget.php
php intranet/tests/test-uc001-document-targets.php
php -n intranet/tests/test-uc001-document-curl-budget.php
# Completa: bash intranet/tests/run-uc001-boundary.sh
\`\`\`

**Criteri de tancament:** conciliar aquesta PR amb main vigent, executar les regressions, revalidar #879 sense duplicitat, revisar dependències reals de la pantalla i provar el transport/auth/document en entorn segregat. **No hi ha GO de PRE/PROD**.
