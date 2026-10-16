# UC-078 · Implementació PDF amb QR i consolidació de runtime — 16/10/2026

**Baseline:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
**Codi candidat provat:** `7002f2f7186c913923bdc3745f7d0f1f37144295`, PR #928.
**Estat:** implementació pròpia PDF/QR completada a candidata; integració de dependències, validació operativa i tancament global UC **pendents**. No main ni desplegament.

## Decisió aprovada en aquesta continuació

Meriem ha seleccionat explícitament **PDF amb QR** per al destinatari.
[DEC-UC078-FORMATS-2026-10-16-01](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md), registrada també a l'índex canònic en aquesta branca.
L'XML continua sent el dels registres comunicats a AEAT. Factura XML de destinatari i PNG QR separat no són requisits de tancament de l'abast aprovat.
**SUPERADA PER aquesta decisió** la seva classificació com a decisió bloquejant als dossiers anteriors. No s'esborren jobs o artefactes històrics, ni s'habiliten renderers multiformat.

## Canvis executables i procedència

### Límit privat abans de SQL: #977 → #928

La política de #977 es porta al constructor de **PrivateDocumentWriter existent**, amb tercer argument opcional `?string $publicRoot = null`. El worker operatiu li passa sempre el seu `sif/public` físic i construeix el writer **abans** de `ConnectionFactory::make`, renderer o claim.
El guard resol rutes, exigeix arrels existents, rebutja el directori HTTP mateix, descendents i symlinks resolts cap a HTTP; l'arrel privada continua havent de ser writable.

El tercer argument preserva els callers existents de dos arguments; no acredita que qualsevol altre caller extern al worker tingui aquesta frontera. El verificador de runtime conserva el seu gate propi. La custòdia física/aliases/ACL continua sent una prova d'entorn.

| Font #977, HEAD preservat 95d75fc0500f3bdedf90ee048643c9a2aee6e828 | Destí consolidat a #928 |
| --- | --- |
| PrivateDocumentRootGuard.php | ADAPTAT al constructor de PrivateDocumentWriter; no s'afegeix classe desplegable nova |
| run-document-worker.php | ADAPTAT: construcció anticipada de storage + publicRoot; mateix filtre PDF i model de retries |
| run-uc078-worker-root-boundary-pure.php | ADAPTAT: els 8 contractes d'origen es conserven; afegida arrencada CLI real amb config sintètica i fàbrica SQL sentinel |
| Evidència worker-root-boundary de #977 | HISTÒRICA preservada a la branca font; substituïda com a estat actual per aquest dossier/evidència |

La #977 queda coberta per aquesta candidata i es pot tancar **sense merge**, conservant la branca i el HEAD. No es manté un segon canvi de worker candidat en paral·lel.

**Bloqueig del manifest resolt a la candidata:** els tres fitxers de runtime modificats (writer, renderer, worker) ja figuren a `sifFiles` de main. No cal distribuir PrivateDocumentRootGuard com a classe nova. Comprovació dels tres paths: **3/3 PASS**.
No es modifica `sif/config/pay-domain-deployment.json`, portat per #976/#967, ni s'absorbeixen els seus canvis.
**SUPERADA PER aquesta consolidació** la necessitat d'afegir la classe nova #977 al manifest per a #928. El guard separat només existeix a la branca font històrica.

### PDF truncat rebutjat abans de custòdia

**UC078-PDF-EOF-01, defecte reproduït:** VerifactuFiscalPdfRenderer acceptava un motor que retornés `%PDF-1.4` o un objecte truncat sense `%%EOF`. El processor podia rebre aquests bytes no buits com una renderització correcta; aquesta passada no afirma haver executat el registre SQL del cas.

El renderer exigeix ara tant `%PDF-` com `%%EOF`, igual que la comprovació mínima ja existent en recuperació de bytes publicats.
Error 409 abans de retornar el document al processor; no crea ni modifica una factura.
Això és recognoscibilitat mínima, **no** parser PDF, validació fiscal o prova òptica del QR.

La regressió cobreix buit, HTML d'error, només capçalera, cos truncat i només EOF; el cas positiu conserva els bytes exactes.
Les sis fixtures de motor nominals existents incorporen el marcador EOF; es mantenen totes les assertions fiscals, rectificatives i de QR.

## Recorregut i recuperació conservats

InvoiceService → job PDF dins la transacció fiscal → worker amb arrel privada validada abans de SQL → snapshot ALTA verificat → renderer PDF/QR → reconeixement mínim de sortida → hard link immutable → hash/metadades READY + job COMPLETED en transacció.
Un error de render queda al circuit RETRY/ERROR/incidència del processor; mai no reemet factura. Un fitxer publicat es recupera amb els seus bytes originals, sense sobreescriptura. El constructor nou no mou ni crea l'arrel privada.

Descàrrega via HMAC/abast/autorització per objecte i hash, i notificacions per consumidor separat: fronteres preservades, amb correccions propietat de #876/#921/#923.
Original i codi-drive no es modifiquen; continua vigent el contrast selectiu de procedència del dossier 02, sense promoció de generadors legacy.

## Verificacions d'aquesta candidata

PHP **8.3.6 CLI Linux**, fonts selectives exactes amb hash Git verificat, sense MySQL ni configuració privada efectiva.

| Suite | Resultat executat |
| --- | --- |
| run-uc078-private-custody-pure.php | **6/6 PASS** |
| run-uc078-worker-root-boundary-pure.php | **9/9 PASS**; inclou tres arrencades del worker real amb config i fàbrica SQL sintètiques |
| run-uc078-renderer-pure.php | **7/7 mètodes PASS**; motors PDF/QR simulats, cap lectura òptica |
| Mateix runner renderer amb només renderer main | **6 PASS / 1 FAIL esperat**, exit 1 |
| Mateix runner root amb només worker main | **7 PASS / 2 FAIL esperats**, exit 1 |
| Cobertura manifest dels tres runtimes | **3/3 PASS**, sense generació de paquet |
| Lint de la mostra PHP combinada | **PASS**; nombre i hashes a l'evidència |

S'han executat també, **separadament i sense publicar-ne còpies**, les proves pures de les dependències:
- **#876@e5e60fccc4840f25534ad1611792f58926ed67d7:** lectura/proxy, **52/52 PASS**.
- **#921@bbaa761281914289d19f6434ff61c6eef3140190:** metadades **14/14 PASS** i cua **15/15 PASS**, PDO simulat. Aquest front ha avançat i conserva la propietat de DocumentRepository/DocumentJobRepository.
- **#923@f57e0258cd0561c76a97d839050dd877465fa3c2:** parser d'IDs **27/27 PASS**.

No són un E2E conjunt del processor/SQL/HTTP: són contractes independents sobre fonts exactes.
[Ordres, sortides, SHA i controls negatius](../../05-proves-i-evidencies/UC-078/2026-10-16-implementacio-pdf-qr.json).

## Integració i proves d'entorn pendents

1. **Candidata única pròpia:** #928; #977 coberta selectivament, branca preservada. Sense autorització de merge.
2. **Altres fronts:** #876/#921/#923 obertes, sense copiar ni modificar-ne els runtimes. Cal integració coordinada i prova conjunta; els seus PASS locals no equivalen a main.
3. **Runtime físic:** validar SIF_DOCUMENT_ROOT fora d'HTTP i aliases, permisos/ACL/hard links, motors i scheduler, rutes/metadades i disponibilitat documental.
4. **Proves finals:** MySQL, rollback real, leases/concurrència, HTTP/HMAC/ACL/revocació, PDF final custodiat i QR òptic independent, rectificatives/multipàgina, incidències i notificacions. NO EXECUTADES en aquest lot.
5. **Crash #696:** continua ajornat; DEV complet i TEST exclusiva autoritzada `sif_test_pdf_crash`, sense workers/AEAT. No es força cap emissió ni es llança suite destructiva.
6. **CI:** no s'hereten PASS de runs anteriors; els resultats locals no acrediten Actions. Revalidar el HEAD final.

**No queda pendent decidir un XML de destinatari per a aquest abast.** No es presenta com a feina feta una integració que encara no s'ha autoritzat.
Cap merge, desplegament, FTP, migració, accés BD operativa o flag persistent.
