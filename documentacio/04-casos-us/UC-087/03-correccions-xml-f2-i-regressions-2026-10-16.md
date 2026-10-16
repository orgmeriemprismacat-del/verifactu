# UC-087 · Correccions XML/F2 i regressions executades

**16/10/2026 · IMPLEMENTACIÓ PARCIAL EN #942 / NO-GO d'entorn.** Continuació demanada per Meriem («continuem fins a accabar d'implementar el cas d'ús»). S'han corregit dos defectes reproduïts del codi propi; no s'ha interpretat aquesta instrucció com a aprovació fiscal o permís de merge/desplegament.

## Fonts i propietat

Main revisat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Pare candidat: `b34cae5f7c7940c5bff24b8cacc34dc359067acb`. Reconsultats AGENTS, protocol, registre i PR #942/#945/#944/#880. Els tres dossiers anteriors i la decisió funcional es conserven.

- #945 OPEN a `93825297c8bb1ababdb9eeb76475d4f3467f8468`: encara declara pendent la captura i transmissió d'id_type/id_country abans de Redsys. No tocar CourseBillingConfirmation, CourseBillingConfirmationPolicy ni els seus formularis.
- #944 OPEN a `4dfbfd507fd0c6f677f90fe08dfa7440c27d1886`: confirmació fiscal d'operador, encara amb wiring signat pendent. No és una validació internacional executable universal.
- #880 OPEN a `bbceb557cb9e16bd15a85731f5d789eb27d10fbc`: toca ManualRectificationPayloadBuilder. El defecte de pèrdua de classificació del dossier 02 continua obert; no es crea un builder competidor.

## Defectes reproduïts i codi corregit

### UC087-F2-01 · La nova classificació es filtrava a F2

Tot i excloure F2 al validador i al registre i ometre Destinatarios en el XML, FiscalMapper cridava incondicionalment el classificador del receptor. Una F2 amb NIF de nou caràcters i domicili FR, sense id_type, passava abans de #942 però ara produïa 422.

FiscalMapper::billing rep un indicador explícit. Per a F2 conserva **exactament els controls anteriors** de nom i forma del NIF, sense afegir la classificació per domicili/document; continua sense emetre Destinatarios. F1 i rectificatives mantenen el classificador nou. No es crea una nova política de simplificades ni s'habilita R2/R5/F3.

Prova: nou cas sobre el mapper pare falla amb «UC087 recipient identification type must be confirmed». Després del canvi, F2 passa el mapper i l'XSD; un NIF de forma incorrecta continua rebutjat.

### UC087-XML-01 · Document invàlid en XML acceptat abans d'emetre

FiscalRecipientIdentificationBoundary acceptava un IDOtro amb U+FFFE/U+FFFF perquè només excloïa controls ASCII i comprovava longitud UTF-8. Aquest text no és representable en XML 1.0: el rebuig arribava al codec en lloc de la primera frontera.

El guard ara verifica UTF-8 i el repertori de caràcters XML abans de retornar la identificació. Preserva els controls ASCII previs, majúscules de NIF, puntuació/majúscules de passaport i els tipus/països ja suportats. No afegeix una regla d'elegibilitat documental.

Prova: el runner nou sobre el guard pare accepta indegudament U+FFFE i falla. Després del canvi, U+FFFE, U+FFFF i UTF-8 malformat retornen 422 al mapper i a cadascuna de les tres barreres reals, abans de PDO. No n'hi ha prou que el flag IDOtro sigui OFF: les dades XML invàlides es rebutgen per si mateixes.

## Regles i rutes preservades

El recorregut del dossier 02 es manté: PAY → API HMAC → intenció immutable → builder → InvoicePayloadValidator → FiscalSnapshotFactory → RegistrationSnapshot → FiscalMapper → RecordFactory/XmlCodec. Els canvis d'aquest lot només afecten els dos components propis anteriors i les proves.

Continuen separats domicili fiscal, país emissor del document, participant, pagador i receptor. ES preseleccionat és vàlid; FR + NIF espanyol només s'accepta com a NIF quan s'ha classificat explícitament. No es dedueix règim IVA del país o del document. No canvien imports, numeració, hash, tipus rectificativa, estats de pagament, notificacions ni snapshot existent.

**SIF_UC087_IDOTRO_ISSUANCE_ENABLED mantingut OFF en entorns.** El mapper pur pot representar IDOtro per provar XML; això no autoritza l'emissió. El runner del guard modifica el flag només al procés sintètic i el restaura en finally. La seva prova de tornar a OFF és un control del gate, no un replay real d'una factura ja emesa.

## Consolidació i workflow

- Correccions a FiscalMapper i FiscalRecipientIdentificationBoundary sobre els seus blobs de #942, preservant el càlcul monetari de main.
- Runners propis ampliats: variants 02..06, UTF-8/puntuació amb roundtrip XML, F2, R1/R3/R4 en I/S i rebuig precoç de caràcters XML invàlids.
- Workflow UC087 declara mbstring, afegeix paths dels recursos/codec i executa les sis proves existents AeatCentralFiscalMapperTest. No confondre configuració amb execució acreditada de CI.
- Registre reconciliat **documentalment**: contingut íntegre del main revisat més l'entrada pròpia UC-087 i aquesta actualització tècnica. No s'ha fet Git merge/rebase ni s'han copiat decisions no integrades d'altres fronts.
- Nou README com a índex vigent; dossiers històrics preservats.

## Evidència executada

PHP **8.3.6** amb extensions **reals** mbstring i DOM carregades localment per CLI, sense shims. Fonts selectives, no checkout complet; recursos AEAT íntegres i manifest verificats pel codec real.

| Suite | PASS |
|---|---:|
| Guard pur amb SifException real | 25 |
| Paritat contra CountryType2 de l'XSD íntegre | 9 |
| Validador F1/R1/R3/R4, congelació i registre abans de PDO | 45 |
| Mapper, XML/XSD i variants | 29 |
| Regressions existents AeatCentralFiscalMapperTest | 6 |
| **Total** | **114** |

**108 casos focals + 6 regressions existents**, 0 fallades positives. Cinc PHP modificats amb lint PASS; workflow YAML parsejat PASS. Dos controls negatius contra els blobs pare reprodueixen les dues fallades abans de corregir-les.

Les sis variants R1/R3/R4 I/S proven la representació d'un **snapshot ja classificat**, no el builder legacy que perd id_type/id_country. El PDF/QR no s'ha generat. Les dades E1 i els documents de les fixtures són sintètics; no aproven el tractament fiscal de cap operació.

[Log i hashes exactes de fonts provades](../../05-proves-i-evidencies/UC-087/2026-10-16-xml-f2-114-pass.json).

**SUPERADA PARCIALMENT PER aquest dossier** la limitació del dossier 02 i del contracte 01 que deixava mapper/XML bloquejats per manca d'extensions. L'XML/XSD ja s'ha executat localment. Això no supera els pendents funcionals ni les proves d'entorn.

## Condicions pendents per declarar UC-087 implementada completa

1. Captura condicional del document/país emissor, preservació en confirmació signada i preflight abans de cobrar (#945). Actualment el front continua pendent; aquest lot no el substitueix.
2. Recuperació de la identificació autoritativa immutable a les rectificatives (#880), confirmació/perfil versionat i transport d'operador (#944 i el seu front de client). No reconstruir el tipus a partir del país.
3. Concretar la política documental/fiscal per als casos reals, la verificació de NIF i la captura condicional. La decisió DEC-UC087-DADES-FACTURACIO només està ACORDADA PARCIALMENT; no aprova una matriu 02..06 o un nou camp visible universal.
4. Reconciliació/integració de candidates i comprovació dels altres callers, amb autorització de merge separada.

**Ajornat / NO EXECUTAT:** MySQL, concurrència/rollback real, HTTP/sessió/HMAC/CSRF, Redsys i conciliació econòmica, PDF/QR, SMTP, enviament AEAT, hosting i DEV/PRE/PROD. Cap migració, FTP, desplegament, dada real ni flag activat.

**UC-087 continua PARCIAL.** La frontera pròpia millora i passa XML/XSD; el recorregut de captura, emissió i recuperació complet encara no està implementat conjuntament.
