# UC-003 — Dependències del paquet PAY, 16/10/2026

Continuació de l'encàrrec «continuem fins a acabar d'implementar el cas d'ús». **Main revalidat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; **#994 anterior a aquest increment:** `c29095f811817ed5921eeee211eb4f5f0a09a8c2`, OPEN/DRAFT, sense merge. El codi del nucli no ha canviat en aquesta passada: s'ha estès la revisió a la seva inclusió al paquet i als fronts que hi intervenen.

## Defecte concret de composició, no prova d'entorn

`sif/config/pay-domain-deployment.json`, blob `9a98b9ca1954be7e94ac27c76c20ec0620cd7940`, no declara aquests fitxers que sí existeixen al repositori:

| Ruta relativa a sif/ | Dependència i efecte |
| --- | --- |
| `src/Service/RedsysWorkerResultClassifier.php` | El CLI de main ja l'instancia i el worker de #994 també la necessita abans de markProcessed. Sense aquesta classe en un paquet incomplet no es pot completar el recorregut. |
| `src/Service/WebInvoiceRelationOutbox.php` | `InvoiceRepository` integrada la invoca quan `SIF_WEB_FACT_RELS_OUTBOX_ENABLED=1`. No s'ha activat aquest flag ni es considera obligatori activar-lo per al nucli. |
| `src/Service/WebInvoiceRelationWriter.php` | Consumidor de la projecció WEB–SIF integrada per #838; la seva distribució continua sent part de la composició de codi, no prova que el writer s'hagi configurat/executat. |

El builder canònic `sif/scripts/build-pay-dev-overlay.cjs`, blob `fbfd397803501acb3982136f81e038da160ca3cf`, compara **tots** els PHP de `src/`, les API i les migracions amb `sifFiles`. Si en falten, llança `FTP manifest missing SIF runtime` **abans de crear el directori de sortida**. Per tant, el comportament real actual és un bloqueig segur del paquet; no s'afirma que s'hagi generat o desplegat un paquet truncat. Aquesta passada no ha executat un build complet.

El contrast global de noms de l'arbre src de main troba nou PHP no declarats. Només els tres anteriors s'atribueixen a la frontera UC-003/projecció aquí: no es qualifiquen les altres UC ni es promet que afegir només aquests tres sigui suficient per a un build complet de tot PAY.

## Regla de no competència aplicada

El manifest ja és un fitxer modificat per #976 i #902; el builder el porta #860. Per la instrucció expressa del lot («si una correcció afecta fitxers que ja porta una altra PR, no creïs una implementació competidora»), **no s'ha editat cap d'aquests fitxers** des de #994. La dependència queda fixada amb ruta, defecte i prova executable. La documentació de dependència s'incorpora també a les descripcions dels fronts del manifest.

| Front i HEAD consultat | Blob de manifest | Resultat per als tres paths |
| --- | --- | --- |
| main `ac7ca979e6e9019bf425f60054038c9f60a8b6d4` | `9a98b9ca1954be7e94ac27c76c20ec0620cd7940` | FAIL, absents |
| #976 `80818ba7fbb5dbbacdeca8e2db72b7f795b9d79f` | `fddca6ce22f46de94861a63626bdbde157ec5d98` | FAIL, absents |
| #902 `7bd5c3344b1dd2eb8cb10776cbb77b44ed3b34e1` | `d12283e922fe62fdf132b44f3ccb473ee1bcfb17` | FAIL, absents |
| #860 `71a5cb452172f7114a2bb206f54ac22eac2a0c95` | `01d1f79611377c2732ccb18d6404e4e38eff2c3a` | FAIL, absents; tampoc cobreix aquesta actualització del manifest |

Reconsultats també #968 (quarantena/recuperació de journal), #1001 (recuperació d'intencions), #993 (retorn), #919 (preflight), #969 (notificació CURS) i #1004 (secretaria). Són fronts actius, no main. No s'han duplicat els seus canvis ni activat rutes pendents.

## Comprovació publicada

Nou `sif/tests/run-uc003-release-manifest-contract.php`: llegeix exclusivament el JSON, sense config SIF, autoload, xarxa, BD ni escriptures. Comprova una llista acotada de 23 paths del nucli i els dos paths de projecció; no és un escàner exhaustiu del release ni un builder.

```sh
php sif/tests/run-uc003-release-manifest-contract.php
# Actual main observat: exit 1; falta el classificador i els 2 paths de projecció.
```

Admet un JSON alternatiu com a primer argument per contrastar el manifest candidat del front responsable. **exit 0 només acredita que aquests paths estan declarats**, mai que la resta del paquet existeixi, que les classes hagin passat proves o que l'entorn estigui habilitat.

- **EXECUTAT / FAIL:** manifest exacte main i tres manifests de branca: mateixes omissions, exit 1.
- **CONTROL POSITIU SINTÈTIC / PASS:** còpia temporal del JSON de main amb només els tres paths afegits: exit 0. No és una correcció aplicada al repositori ni un paquet vàlid certificat.
- **PASS:** sintaxi PHP del nou runner. Els 109 PASS del worker i 68 lints de la passada anterior es conserven al seu SHA; no s'han reexecutat sense canvi de runtime ni se suma aquest nou FAIL a un total artificialment verd.
- **NO EXECUTAT:** builder complet, MySQL, concurrència, Redsys, SMTP/PDF/AEAT i hosting. Cap nou workflow automàtic s'ha afegit per ocultar o relaxar la dependència.

[Evidència JSON amb manifests, hashes, sortides i control sintètic](evidencia-release-closure-2026-10-16.json).

## Estat exacte i següent acció necessària

**Nucli funcional propi:** implementat en #994, no integrat a main. **Lliurament de codi PAY:** pendent real de manifest compartit, amb els propietaris anteriors; no és merament «falten proves». El front del manifest ha d'incorporar aquests paths juntament amb els altres del seu lot, preservar les entrades actuals i superar el contracte acotat i el builder complet sobre un checkout íntegre. No s'ha de desactivar el guard ni copiar fitxers fora del manifest per esquivar-lo.

**SUPERADA PARCIALMENT** qualsevol lectura de «nucli implementat» de l'addenda 18 que impliqui automàticament paquet componible. Es manté l'estat de la lògica del worker i s'afegeix aquest pendent d'integració. Ni integració a main ni desplegament estan autoritzats per aquesta documentació.

Sense merge, desplegament, FTP, migracions, generació de paquet operatiu ni activació de flags. El límit d'acció actual és el front actiu del manifest i l'autorització separada d'integració; no s'inventa funcionalitat nova per substituir aquests pendents.
