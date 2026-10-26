# Matriu per mètode: origen, destí, SHA, integració i defectes

## Actualització del circuit comú UC-074 — 26/10/2026

Els SHA originals i per mètode de les taules següents es conserven: no s’ha editat cap monòlit. Els hashes exactes de les peces noves i portades són a `uc074-circuit-fonts-20261026.json`. [Contracte, proves i límits](uc074-implementacio-circuit-comu-20261026.md).

| Mètode original | Destinació actual | Integració en branca / defectes |
| --- | --- | --- |
| `anularFactura()` | Tombstone 410; efectes legítims a UC-074 → UC-005/075/076 | Writer fiscal antic retirat; no es restaura. Anul·lació de registre i rectificació són resultats diferenciats. |
| `modalAnularFactura_Factures()` | `factura-tractament.php`, `InvoiceFiscalCase*`, `sifCasFiscal.php`, `FiscalCorrectionCase*` | Consulta, causa/fets, proposta, confirmació expressa i resultat recuperable implementats. Rols reals i hosting per verificar; sense fonts comercials suficients/UC externs pendents, REVIEW_REQUIRED explícit. |
| `guardarDadesFactura_Factures()` | Tombstone 410; correccions de contingut via proposta/confirmació UC-074/005 | No hi ha actualització directa del snapshot emès. Reparat el snapshot de l’aprovació alternativa i la lectura de no efecte. |
| `confirmaBaixa_modalDonarBaixa()` | Consumidor futur UC-027/072 del mateix contracte | Fora d’aquest front; auditada, sense restaurar SQL fiscal, Moodle o notificacions antigues. |
| `realitzarCanviCurs_modalCanviCurs()` | Consumidor futur UC-026/071 del mateix contracte; economia UC-006 | Fora d’aquest front; proves autoritatives d’origen/destí i tota l’operació acadèmica pertanyen al seu UC. |

La connexió d’un executor no equival a certificar íntegrament el seu UC. La revisió interna d’UC-005/075/076 queda en l’ordre indicat per la responsable. UC-001 ordinària només es pot executar quan el productor aporta una font/payload complets, mai per clonar una factura revisada; UC-004/008/081 conserven el seu estat extern.

## Matriu històrica i identitat completa de fonts

Tall base `175bb506144a2b13223f310a83e5a79e8eb4536f`. SHA-1 Git = hash del blob complet (proveniència); SHA-256 = bytes exactes del mètode entre modificador/function i clau final. Cap hash prova desplegament o correcció fiscal. Les línies apunten als fitxers del tall, no a fitxers copiats.

**Abast vigent (26/10/2026):** segons [DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01](../../../00-control/01-governanca/DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01.md), `confirmaBaixa_modalDonarBaixa` i `realitzarCanviCurs_modalCanviCurs` es conserven auditats però queden **fora de l’abast actiu d’implementació**. Els seus pendents es resolen als UC-027/072 i UC-026/071 (economia UC-006), sense condicionar el tancament d’aquest front.

## Integració actualitzada després dels lots 1–6 (25/10/2026)

La matriu de quinze implementacions següent conserva l’evidència del tall base. Els SHA dels monòlits continuen vigents perquè no s’han editat. Aquesta taula actualitza exclusivament la destinació i l’estat del front; [lot 6 i límits de verificació](implementacio-lot6.md), [hashes actuals de peces consumidores](implementacio-lot6-fonts.json) i [procedència documental del lot 5](implementacio-lot5-fonts.json).

| Mètode d’origen | Destinació actual / estat en branca | Retirada/adaptació i defectes pendents |
| --- | --- | --- |
| `anularFactura()` | Tombstone 410 de classe/endpoints preservat; cap writer nou. | **RETIRAR el codi mort** al front UC-001. El comportament fiscal mutable no es recupera; cada causa correspon al servei propietari. |
| `modalAnularFactura_Factures()` | Nova pàgina `intranet/factura-tractament.php` i lector `InvoiceTreatmentReview`: consulta, context, última classificació, família, documents i estats independents de cobrament/AEAT, més fets locals. Detall validat pel propietari UUID. No és una còpia ni substitució directa del modal monolític. | **ADAPTACIÓ PARCIAL**. Proposta/confirmació bloquejades fins al contracte UC-074 i permisos reals. Accés des de Consulta; cap activació del canal. |
| `guardarDadesFactura_Factures()` | Tombstone 410 preservat; consulta del snapshot emès disponible a la pantalla nova. | **RETIRAR el writer fiscal antic**; correccions via UC-074/005/#880. L’edició directa no es recupera. |
| `confirmaBaixa_modalDonarBaixa()` | Sense canvis en aquest front; serveis UC-027/072 i adaptació de canal parcial del tall base. | **ADAPTAR** amb #905/#908/#1313; evidència autoritativa, caller, recuperació Moodle/notificacions i proves d’entorn pendents. |
| `realitzarCanviCurs_modalCanviCurs()` | Sense canvis en aquest front; staging canònic i serveis CourseChange* existents. | **ADAPTAR** al front UC-026/071, amb economia UC-006: caller, atribució dels fons, fases i recuperació acadèmica/comunicacions. No es recuperen escriptures directes fiscals/econòmiques. |

Cap fila significa integració operativa completa, desplegament o proves amb dades de PrisMa. La matriu original de SQL/regles/dependències continua aplicant-se a les mancances de baixa i canvi de curs.

## Identitat dels tres fitxers

| Origen | SHA-1 blob Git | SHA-256 fitxer |
| --- | --- | --- |
| `original/intranet/Intranet.php` | `2aa4eeb9ced56f196c6119463623752e74c73356` | `99c08b27a1ea1a44c58106e477cf8035cfca5f34bd3e20d27910d80857c99096` |
| `codi-drive/intranet-actual/Intranet.php` | `1c264f683a9030c3e9954e0dd69dd6b42aeeef17` | `68174809c8e5b01888325401cc1e3804ae44ac365e30cfa5481bedc76111e99c` |
| `intranet/Intranet.php` | `0d6b91ef0951d6eb0a6877965343b5a526ac960f` | `d43de5edcf1ed147e699adc249c251a1cff6885bb7bc1c516f32691daf3c9f84` |

## Matriu de les quinze implementacions llegides

O/D/C tenen el mateix nom de mètode; el destí és una distribució de responsabilitats, no una còpia del mètode a SIF. Les tres còpies d’anul·lació/edició/modal O→D són idèntiques a nivell de mètode.

| Mètode i origen (línies) | SHA-256 mètode | Comportament original / diferència | Destí / substitut canònic | Estat d’integració / acció | Defectes |
| --- | --- | --- | --- | --- | --- |
| `anularFactura` — [original/intranet/Intranet.php:14949–15211](../../../original/intranet/Intranet.php#L14949) | `c74f131bee5e0e79831ca48c1a01b0aeee5ea5d030b36ae9586c05a983abdae9` | Insereix R negativa; resta pagaments i anota original | UC-001 retirada; UC-074 decisió → UC-005 rectificació; refund/crèdit separats | RETIRAR writer; C ja 410 | R local sense lock, fiscal immutable violada, fons restats sense banc |
| `anularFactura` — [codi-drive/intranet-actual/Intranet.php:15462–15724](../../../codi-drive/intranet-actual/Intranet.php#L15462) | `c74f131bee5e0e79831ca48c1a01b0aeee5ea5d030b36ae9586c05a983abdae9` | Igual a O | UC-001 retirada; UC-074 decisió → UC-005 rectificació; refund/crèdit separats | RETIRAR writer; C ja 410 | R local sense lock, fiscal immutable violada, fons restats sense banc |
| `anularFactura` — [intranet/Intranet.php:15466–15731](../../../intranet/Intranet.php#L15466) | `203886549e5834d05aec68648710b7dc05f82d0ef20aef02a92a0f0f85f219b7` | Throw 410 inicial; resta inabastable | UC-001 retirada; UC-074 decisió → UC-005 rectificació; refund/crèdit separats | RETIRAR writer; C ja 410 | R local sense lock, fiscal immutable violada, fons restats sense banc |
| `modalAnularFactura_Factures` — [original/intranet/Intranet.php:14855–14937](../../../original/intranet/Intranet.php#L14855) | `dbfba62a5dedfcfb19fd277825df00835a991da4d441ac59f7502081fbaa1d2e` | Consulta i HTML amb import de retorn preomplert | UC-007 consulta → pantalla consumidora UC-074/UC-005/075/076 | ADAPTAR; C encara modal antic | Import facturat confós amb retornable; causa/aprovació absents |
| `modalAnularFactura_Factures` — [codi-drive/intranet-actual/Intranet.php:15368–15450](../../../codi-drive/intranet-actual/Intranet.php#L15368) | `dbfba62a5dedfcfb19fd277825df00835a991da4d441ac59f7502081fbaa1d2e` | Igual a O | UC-007 consulta → pantalla consumidora UC-074/UC-005/075/076 | ADAPTAR; C encara modal antic | Import facturat confós amb retornable; causa/aprovació absents |
| `modalAnularFactura_Factures` — [intranet/Intranet.php:15372–15454](../../../intranet/Intranet.php#L15372) | `2ba33b2e3a2b56db031ffd53a62ab76e9fd71f096f98836795f062dfb3695e43` | Modal antic viu; connector Legacy | UC-007 consulta → pantalla consumidora UC-074/UC-005/075/076 | ADAPTAR; C encara modal antic | Import facturat confós amb retornable; causa/aprovació absents |
| `guardarDadesFactura_Factures` — [original/intranet/Intranet.php:14829–14849](../../../original/intranet/Intranet.php#L14829) | `ef3fa59619920d4de9c916caee62d8fc89cc4dec8b93968ed4810349226530f2` | UPDATE identitat/conceptes/vincle/observacions | UC-007 consulta; UC-074 decisió → UC-005/076 segons tractament | RETIRAR writer; C ja 410 | UPDATE directe de dades emeses, OK no comprovat |
| `guardarDadesFactura_Factures` — [codi-drive/intranet-actual/Intranet.php:15342–15362](../../../codi-drive/intranet-actual/Intranet.php#L15342) | `ef3fa59619920d4de9c916caee62d8fc89cc4dec8b93968ed4810349226530f2` | Igual a O | UC-007 consulta; UC-074 decisió → UC-005/076 segons tractament | RETIRAR writer; C ja 410 | UPDATE directe de dades emeses, OK no comprovat |
| `guardarDadesFactura_Factures` — [intranet/Intranet.php:15343–15366](../../../intranet/Intranet.php#L15343) | `d09b72a3180869e46a463af6ffda114e0c30b4e634cc074276a0ad018d30c8bf` | Throw 410 inicial; resta inabastable | UC-007 consulta; UC-074 decisió → UC-005/076 segons tractament | RETIRAR writer; C ja 410 | UPDATE directe de dades emeses, OK no comprovat |
| `confirmaBaixa_modalDonarBaixa` — [original/intranet/Intranet.php:9179–9473](../../../original/intranet/Intranet.php#L9179) | `37445f6177c142b317012cb9e5a8683104f9329861536c508b3e4b99c224d243` | Baixa Moodle/WEB, promoció històrica i correus; no fiscal ni refund | EnrollmentCancellation* + aplicaBaixaAcademicaSif; UC-027/072 | ADAPTAR caller; canal C incomplet | Moodle/SMTP parcials; ni decisió fiscal ni saldo comptable al flux antic |
| `confirmaBaixa_modalDonarBaixa` — [codi-drive/intranet-actual/Intranet.php:9629–9923](../../../codi-drive/intranet-actual/Intranet.php#L9629) | `7ba26ea8fdc4bfa8ab41747b3a0b5154a011db3f9d8a26872522f0d10a260a30` | Afegeix params Consultes/remitent i dominis | EnrollmentCancellation* + aplicaBaixaAcademicaSif; UC-027/072 | ADAPTAR caller; canal C incomplet | Moodle/SMTP parcials; ni decisió fiscal ni saldo comptable al flux antic |
| `confirmaBaixa_modalDonarBaixa` — [intranet/Intranet.php:9624–9918](../../../intranet/Intranet.php#L9624) | `06989ecfc4a880f580cc365dd85d0f3af131bc3c6f32228658dd0c6b3f64dc0b` | Algoritme antic conserva efectes; connector Legacy | EnrollmentCancellation* + aplicaBaixaAcademicaSif; UC-027/072 | ADAPTAR caller; canal C incomplet | Moodle/SMTP parcials; ni decisió fiscal ni saldo comptable al flux antic |
| `realitzarCanviCurs_modalCanviCurs` — [original/intranet/Intranet.php:8513–9082](../../../original/intranet/Intranet.php#L8513) | `aea320741bd939e62d056611d755a135cd0ab1575956fb81d4508f2ecb34e5f5` | Crea destí amb pagaments, origen C/PAGAMENT=0, retira Moodle i notifica | CourseChange* + projectarEconomiaCanviCursSif/finalitzarCanviCursSif; UC-026/071 + economia UC-006 | ADAPTAR caller; staging C parcial | Imports del client; motiu perdut; schema OBS/INSCRIT a contrastar |
| `realitzarCanviCurs_modalCanviCurs` — [codi-drive/intranet-actual/Intranet.php:8521–9107](../../../codi-drive/intranet-actual/Intranet.php#L8521) | `0ea125cc4725445c83aaf3e734ab813b4ce3fba989f72cb4c6b5080b1e249dd5` | Flags managed/prepareOnly, reserva IDPAG i retorn ID; staging parcial | CourseChange* + projectarEconomiaCanviCursSif/finalitzarCanviCursSif; UC-026/071 + economia UC-006 | ADAPTAR caller; staging C parcial | Imports del client; motiu perdut; schema OBS/INSCRIT a contrastar |
| `realitzarCanviCurs_modalCanviCurs` — [intranet/Intranet.php:8521–9102](../../../intranet/Intranet.php#L8521) | `11ae462502ec386bb6e78185b398705ae0fa2928e7a54a69f155a09535c10cd6` | Staging parcial; allocator IDPAG persistent; caller AJAX absent | CourseChange* + projectarEconomiaCanviCursSif/finalitzarCanviCursSif; UC-026/071 + economia UC-006 | ADAPTAR caller; staging C parcial | Imports del client; motiu perdut; schema OBS/INSCRIT a contrastar |

## Existència i identitat de peces relacionades

`PRESENT` indica fitxer local al tall, no integració executada. `ABSENT` és comprovació explícita del camí, no resultat d’una lectura truncada. La presència a D i absència a C no autoritza promoció en bloc.

| Ruta | Estat | SHA-1 blob | SHA-256 |
| --- | --- | --- | --- |
| `original/intranet/alumnes-factura.php` | PRESENT | `ce505f9bf1e61ae46cac804a5a69fdbe8d18e5c9` | `7e17db3661692efb245d6b730fea3dc79e01866c298191106ed433190b299e78` |
| `original/intranet/alumnes-mostrar-alumne.php` | PRESENT | `dd97d9047081f26ce9765fc7250a6a9ff6b92b4b` | `fc8d6673b3269ed55922b2661ef3061c40e7895963f27a5d9e43dddaa209481d` |
| `original/intranet/js/alumnes-factura.js` | PRESENT | `4bbe64ccd7434c8aa907d04cb26c8a096be58422` | `e463c1edaa17b1b8b90421fd3e0682e34bf073e0a2fe58e73210448f21fe2ba9` |
| `original/intranet/js/alumnes-mostrar-alumne.js` | PRESENT | `4f1a8d0b39a7b9be28d895a2dc49ef708d77a0e5` | `02f8e845d6a8e0e843cc4dafd5b99328202a44b9db547a203f7317945b65085d` |
| `original/intranet/js/alumnes-canvi-curs-sif.js` | ABSENT | `—` | `—` |
| `original/intranet/js/alumnes-baixa-sif.js` | ABSENT | `—` | `—` |
| `original/intranet/ajax/alumnes/anularFactura_Factures.php` | PRESENT | `3b619093356a8de0f20f68bd71b4d93fb5ae20f9` | `df6f8fc71b87fec856b33561c45bcf385f18b04652c6b0bf172d12079fe19dea` |
| `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php` | PRESENT | `bf502220098c3f5151bc28c80b36c27ec0dc77b2` | `7fbd26023ec2eee682d568a58340624f879e62399f6bba8359b49733c8e1f6d5` |
| `original/intranet/ajax/alumnes/mostrarModalAnulaFactura_Factures.php` | PRESENT | `35ff5fb35083f8820a8f79ce26e9beb5b1309876` | `66a6de66475347a9cc0e5b572f8cafdc03fe927f48eee7a3a8792e04f04aedd7` |
| `original/intranet/ajax/alumnes/confirmacioBaixa_DonarBaixa.php` | PRESENT | `d1d6e2c7dcb756f376599d837e2e9f2d79b33fb2` | `41548cc2841a42c7aecad63228d8cd9cb69e12283aa7bb8ea7b663621cc32349` |
| `original/intranet/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php` | ABSENT | `—` | `—` |
| `original/intranet/ajax/alumnes/sifBaixa.php` | ABSENT | `—` | `—` |
| `original/intranet/ajax/alumnes/realitzarCanviCurs_CanviCurs.php` | PRESENT | `8c597b8472d55f4d365616691df91f634ce9447a` | `992b7b3aa1b36fb660c66cc85f2d91cb3fd1970e8cce668034d35f4b0130c222` |
| `original/intranet/ajax/alumnes/sifCanviCursPreview.php` | ABSENT | `—` | `—` |
| `original/intranet/MailSMTPComvive.php` | PRESENT | `7caeb11c24e32fa79492c9e124318de4d8f3ead0` | `27f16200c09ff5ae8c4262c16a12c97b2cc257cd78d9bd6e2a8a27ccb33959f2` |
| `original/intranet/Date.php` | PRESENT | `567fc49567a90297169cca4cc81d81625e3833ca` | `859b0e0b77b12043efcbe0693da41662f6beca3b91adec7c67e398693f18dae3` |
| `original/intranet/Text.php` | PRESENT | `5ce3ca65ed0e33cfecd63e642a27108e4cd86734` | `6446bba3a9ffa5b70a48241315bcff71a674268b9e5142f5851c6d9240c04dde` |
| `original/intranet/Template.php` | PRESENT | `d808303992d2ce84977463ed4575b82623406f88` | `274a904039057dcde710f3c90a78df17d71498a1e5453fc188e659752239ba89` |
| `codi-drive/intranet-actual/alumnes-factura.php` | PRESENT | `46c272b09ac4a0cd288e5c31d1dcf4ae208fa4cc` | `1a99069193ba3f3762940d9289fa5f95ef2c81b1452457d582ebf2f9297f84e8` |
| `codi-drive/intranet-actual/alumnes-mostrar-alumne.php` | PRESENT | `83d6165b3e0fb243e475cbf5663b0dd6cc316e69` | `da436b5a26853b06670dff11b141d2cdb427658e3f0271966ffe87008b5a4be1` |
| `codi-drive/intranet-actual/js/alumnes-factura.js` | PRESENT | `967395873d063b2b6564c331878c4b9e6a7a02bf` | `d7819992ca533c080ae9a9eb37f3f7a1966f5ee7fbbae35f2a7ff1476d90b5ff` |
| `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` | PRESENT | `e2c11a4db8b19b3783ac859a46fabe1ea91dec95` | `61292cf392ae4278c7f09e9ebb05c6e02ac20734b8fb0e4c391472aa4e161ca9` |
| `codi-drive/intranet-actual/js/alumnes-canvi-curs-sif.js` | PRESENT | `c3549ab4262395b801cc4c04f16023514c938b78` | `786bed6391f4fa01f11553b4e6a453086d52beb33f037970ad14f7495e11f7e0` |
| `codi-drive/intranet-actual/js/alumnes-baixa-sif.js` | PRESENT | `a5af63bcdb88b6258ba4155538b817dc8b30599a` | `4cdd75911f81d813cdfc6ae7b4624bba1cdbf53c285207aa20c6b9e56eca905d` |
| `codi-drive/intranet-actual/ajax/alumnes/anularFactura_Factures.php` | PRESENT | `3b9828ad37771a1b465dd14e0188f2107472ddeb` | `ea9c9c7706480468b66988f742e1a8bd96812bd7659b1e5da053abf09a6ad253` |
| `codi-drive/intranet-actual/ajax/alumnes/guardarDadesFactura_Factures.php` | PRESENT | `9c460c5f50cc575f85dbb93b0a492a7ce01bf812` | `c83bbdfc040d65377d3d18549f680b7f4b2cb0652e042fcda2a50e8b7f1c0217` |
| `codi-drive/intranet-actual/ajax/alumnes/mostrarModalAnulaFactura_Factures.php` | PRESENT | `b4e57599e88a35bd8734a3466e98b55d6967fa27` | `35a94b8078a54146c0be846e5fa96f942c172ee4f1dc936f53acc2d11f50297d` |
| `codi-drive/intranet-actual/ajax/alumnes/confirmacioBaixa_DonarBaixa.php` | PRESENT | `ef942ef6242bce005dbf6d222b8a7288bb24a70f` | `eba87339ff0783bb6d9e7238553d84e8fb85d775cf89553b9bed14fec096b74a` |
| `codi-drive/intranet-actual/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php` | PRESENT | `ac48cd23ed0a8f4ed95a74a064d4650c6c3abf9a` | `3391db4d84c5f7d4f67478ace821e0d85bb5850467d9da83425d7e953acbbf6f` |
| `codi-drive/intranet-actual/ajax/alumnes/sifBaixa.php` | PRESENT | `1bcca5256482c501106c5d4cd7c158955a11ce40` | `8e3bea97d953e407f9eeb5547d5595d9b7adcc7ed6356f15beddb0fb2d0fccde` |
| `codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php` | PRESENT | `9230ed71caee0e2a307fa32394cc0c250dede2c6` | `82d4f59374c9e4aba93012e552df3d2e7858f1af97233a065c8855a2e79bd56c` |
| `codi-drive/intranet-actual/ajax/alumnes/sifCanviCursPreview.php` | PRESENT | `00fffd9b116996d6e422c39e776d28e926a216fb` | `0a3a643c2ee35747ce97d1f795306aa9b906d67a25094882387ce44d260bb272` |
| `codi-drive/intranet-actual/MailSMTPComvive.php` | PRESENT | `d21b85ae7b96a945ef534573ba8cf1b87ebf1c76` | `0053fc1f8e9da56142e76901e4864f4d43a5a8bcdb45855e0ddf59b7e89ecd1c` |
| `codi-drive/intranet-actual/Date.php` | PRESENT | `567fc49567a90297169cca4cc81d81625e3833ca` | `859b0e0b77b12043efcbe0693da41662f6beca3b91adec7c67e398693f18dae3` |
| `codi-drive/intranet-actual/Text.php` | PRESENT | `5ce3ca65ed0e33cfecd63e642a27108e4cd86734` | `6446bba3a9ffa5b70a48241315bcff71a674268b9e5142f5851c6d9240c04dde` |
| `codi-drive/intranet-actual/Template.php` | PRESENT | `381fbd3dbe87a3c1e7d4668691b756b53abb24d5` | `08216a55893825e1ff9ea91e27c37c0c0b83097c56aada255360f0f8c51ca4a6` |
| `intranet/alumnes-factura.php` | PRESENT | `d05d8dd086913b6547384f1a1b6441b380c58b8d` | `69cad71546e28ca76d25f33bf443fbe9a45efff0af082b48ba9ffe9a53e6b2d1` |
| `intranet/alumnes-mostrar-alumne.php` | PRESENT | `2fe8679ca7f4d6915afaa184eade7eb9c3a02026` | `dbae56b5a9e76974d89bfbf871818455656115a20e475f795e10fb99cf562fbb` |
| `intranet/js/alumnes-factura.js` | PRESENT | `80f805aecb14823ff73788acb8626c626d9ab8ec` | `d2061c6dcbb28afb8bcc797bdf324dfcdd89729a6e29bd4b15a8e5179181a0b8` |
| `intranet/js/alumnes-mostrar-alumne.js` | ABSENT | `—` | `—` |
| `intranet/js/alumnes-canvi-curs-sif.js` | ABSENT | `—` | `—` |
| `intranet/js/alumnes-baixa-sif.js` | ABSENT | `—` | `—` |
| `intranet/ajax/alumnes/anularFactura_Factures.php` | PRESENT | `291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6` | `a9046b67eff0ae6a9003844555e0bfa49661b7f87244cc7adf932ad169a2e81c` |
| `intranet/ajax/alumnes/guardarDadesFactura_Factures.php` | PRESENT | `20548601e3e226e056567daea0d6f6125ac2d7e2` | `7292e80fd453084e06a1c455036411eac466a9ae5bb7369b65d803585fcd999b` |
| `intranet/ajax/alumnes/mostrarModalAnulaFactura_Factures.php` | ABSENT | `—` | `—` |
| `intranet/ajax/alumnes/confirmacioBaixa_DonarBaixa.php` | ABSENT | `—` | `—` |
| `intranet/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php` | ABSENT | `—` | `—` |
| `intranet/ajax/alumnes/sifBaixa.php` | ABSENT | `—` | `—` |
| `intranet/ajax/alumnes/realitzarCanviCurs_CanviCurs.php` | ABSENT | `—` | `—` |
| `intranet/ajax/alumnes/sifCanviCursPreview.php` | ABSENT | `—` | `—` |
| `intranet/MailSMTPComvive.php` | ABSENT | `—` | `—` |
| `intranet/Date.php` | PRESENT | `567fc49567a90297169cca4cc81d81625e3833ca` | `859b0e0b77b12043efcbe0693da41662f6beca3b91adec7c67e398693f18dae3` |
| `intranet/Text.php` | PRESENT | `5ce3ca65ed0e33cfecd63e642a27108e4cd86734` | `6446bba3a9ffa5b70a48241315bcff71a674268b9e5142f5851c6d9240c04dde` |
| `intranet/Template.php` | ABSENT | `—` | `—` |
| `intranet/IntranetProva.php` | PRESENT | `b4ef5815568c754365ebe2ce5692c61686e15dad` | `3b58fdb3e999a58e9d7a199c1613b8bace56de5669a2710beaedf2fa14c3c7ec` |
| `intranet/LegacyConnexioWeb.php` | PRESENT | `d5a49a608c97309aa89b36c9129a0d2355f90b25` | `31d168a474f71daf121ccaed86e49ab9a19c76d3ad9657615c0d3c46969adb82` |
| `original/intranet/ConnexioWeb.php` | PRESENT | `62b53e6c00cef453daacee36ad28129ca2bc0eb9` | `540c645e32f5e6141c384696471165082aa9ea8abeeab2e491b6118169d65777` |
| `intranet/SifRectificationAccess.php` | PRESENT | `cf6b4c0f5849d7009f7935a0b345680249dd8ce9` | `78037b83dbbaed02180131ef042d13393ba5e16ec176f599f4a6135e3baa16a5` |
| `intranet/SifAuthenticatedActor.php` | PRESENT | `74f5970bf8bb12ff68cf00cce93b71d19b10f4b7` | `8026603c6480f17221c274d00e1502c39409a49e0b36d10335de0d7cec4f4ee6` |
| `intranet/LegacyInvoiceMutationAuthorization.php` | PRESENT | `214e56495463059d426261cc20d1877fa2601944` | `4d52c2c44c2463d79ad1514beaf7de2a5a3201c49547348572ae2398eb6d2537` |
| `intranet/LegacyInvoiceReadContext.php` | PRESENT | `d9454dffa94b5344d2380c75c4357a61f579d755` | `56cc2046404b250f6a159e40220f6aeee605d248afb988fc2150f3d13a8247fd` |
| `intranet/SifInternalApiClient.php` | PRESENT | `8cee8301b4868fb784841c2ded4149ff37be9a30` | `7530f6b7e70ca90a3a1e9587b69cfa49e046e4cb4025366b51acef1ffdb3660d` |
| `intranet/ajax/alumnes/sifRectificarFactura.php` | PRESENT | `28e95b284d4a40dbc6f2f74425572ab4c9ce5854` | `4673df723a143bd256e05e8273876074295875c39842c1208fecad1a38aafbee` |
| `sif/public/api/factures/classify-correction.php` | PRESENT | `4cbe6479d36c63261ddfc2b5cdee63dd1d220202` | `10f02f4b5fa132ef918c5777776fb0942e4fa591fa05fc3bc3162c7f6a1895ca` |
| `sif/public/api/factures/rectify.php` | PRESENT | `b1da29a85317e28891f01279e8ebe7eb61064209` | `1e7cf1b8776217cf6b84be212647a8fb3dc3cb95ebe0081370aae899b55a0c3d` |
| `sif/public/api/enrollment-cancellations/manage.php` | PRESENT | `25bea9dd6b9e82e9da9c105e0222afe498317a8c` | `dd4c693c22c27c339946d218b161c7e48e289535d0d14b1c4408c6955e48fde9` |
| `sif/public/api/course-changes/manage.php` | PRESENT | `dbec7adcddbca19dde2f986c7840f5c86f892542` | `9ca79a74727005878eadfe35a4254c539faa5a8d5d5f284fcdec34f786b3441a` |
| `sif/src/Service/FiscalCorrectionClassifier.php` | PRESENT | `361a5c17df62575ea628edc23cb969613bdddd01` | `b3093a4dbca0b05ac4d388e787b2d2100c105e5a6a27ee54fc128dd8fbb64143` |
| `sif/src/Service/ManualRectificationService.php` | PRESENT | `f920994c7667b7fd1c650a4d71ba9a6f62ab080e` | `182233be4575174e2a87f21203ddf20f98f81fc4a3df5888868ce4e907f9ae1d` |
| `sif/src/Service/RectificationCommandService.php` | PRESENT | `8c0e3436c567e9cf4c304d0ac6b9dc424120a0ce` | `9ed20aebe72a538e9303ae73fa008bb6131a2cd7de6c7d1f1036a4649910a003` |
| `sif/src/Service/ManualRectificationPayloadBuilder.php` | PRESENT | `f8e4ca27f4505986587ab8a4737076a78d2622fc` | `1505fbf489f280f991026151b98f49eb4b5c3c9775d3198f86133d204aa281c8` |
| `sif/src/Service/ManualRefundService.php` | PRESENT | `cf41203e3c743cd48adc18751a881773d35ed986` | `3844c7a1af959068ddbab2cb2bd252d68d1f3ea87b206db71fde7f3175b811e4` |
| `sif/src/Service/ManualRefundActionService.php` | PRESENT | `4e8d5c1c97996810a8f257576c445823ce902fde` | `54a7c819221da64a48f6804956b6f61e6a8f50e2ce0568055190961d06556e49` |
| `sif/src/Service/CreditBalanceService.php` | PRESENT | `1ecee2381a277307e67265f84d7dd4f9a9698fbd` | `d6fc007f6f3d24e55c8df68a0106d1b81e89b0f1a36b548cf3c562787ce321db` |
| `sif/src/Service/EnrollmentCancellationSnapshotService.php` | PRESENT | `0f7e4bc4d1dac89eb49b478a2039da8260f68293` | `891e179fdde886f6bd17e120161c9023ead16776505c5a29e04706298f62d3c8` |
| `sif/src/Service/EnrollmentCancellationPreviewService.php` | PRESENT | `062e76e4fe4ffcae5a526b10f63812dff277e8dc` | `3797b3b3de551acbf88437a99106a16ed7db298b79df0cab67f4aaa5909bf081` |
| `sif/src/Service/EnrollmentCancellationDecisionValidator.php` | PRESENT | `b01c79beee50f56b9ecc347253a5c6a76e990a9d` | `88ba50cc12f74887f2ab4feb8a6315e30acb70bafea7323ccb76de799ead8b4a` |
| `sif/src/Service/EnrollmentCancellationExecutionService.php` | PRESENT | `f70d431148f03aec5ea97231431de3e955e8bb34` | `c0961258979c681df21d2648cb95579371c017642e271a28475095c4683cf33f` |
| `sif/src/Service/EnrollmentCancellationFinalizeService.php` | PRESENT | `84f34b8f39bddf486ab45ee4577dbc07af1d1a82` | `e91b2d7d18f3c4ae6b04424cd0a45deb35c63f1a005e24dd1730a85214960ffa` |
| `sif/src/Service/CancellationRectificationEvidenceGuard.php` | PRESENT | `7515820aa03d9f11b883606b58aadce3880e2a33` | `bd7898aa5a003d90c4817815aafbf58d8660fdc12d2de9ac15e23091b7a28a5f` |
| `sif/src/Service/CancellationNoFiscalEffectEvidenceGuard.php` | PRESENT | `3e5dadf4fe423c83144ac937e61478dffe765913` | `46c8640dabb2562e8d77026a2c9718a80147609270e2e3f8ff4dd18f4472a4ee` |
| `sif/src/Service/CourseChangePreviewService.php` | PRESENT | `dc152cf02c0b3d2718b699e7b8ba54a95036060e` | `018ad9ccccca24e3a38b6a2178a696797de2612e2e8ffa24da0f0369f8b9186d` |
| `sif/src/Service/CourseChangeImpactClassifier.php` | PRESENT | `e52114a6c64b20e34d8bcff033cd03654785bcd2` | `285d3c0567692482b47a18fd2ecb2333b10a13abe4dbe1f6aaa87e848f0360b1` |
| `sif/src/Service/CourseChangeCommandService.php` | PRESENT | `8242e00d6cd571a65f29f186a047aa13b37e7923` | `7f33351cf26a384b0a69808a0b02a418ac7943e0cacc1788e122c926c0ce6f3f` |
| `sif/src/Service/CourseChangeEconomicPlanner.php` | PRESENT | `f8a952102398703cda74492ed2f240c2bfdabce9` | `27aa860bb97e750882687e100615d666b3990715e413b960c6522060925cd0eb` |
| `sif/src/Service/CourseChangeEconomicExecutionService.php` | PRESENT | `20c920879653da7abd1eb36ebb72358988fb884e` | `c8d7efc3b8649ac4a9a791ace5353b4e98fa47f0f26276c0471d925b64a08f36` |
| `sif/src/Service/CourseChangeFundReconciliationService.php` | PRESENT | `cb49146ae9a2d4f019035e2af7af7e30fcdda82e` | `d78defca6ba3cd6fe995e6b8443e46c88fc78d3d79b419a84dcc716c0c8f51df` |
| `sif/src/Service/CourseChangeTargetInvoiceBindingService.php` | PRESENT | `0c42333abb3164221cb38aee957b09fa2c6aa617` | `e58490a6abf3dc6f3e2951c17bdddd35e1902eef175f5e9609c098f73aa67e3a` |
| `sif/src/Service/FiscalRecordService.php` | PRESENT | `778295d0b32c02666cd3ad89e0dde9622376093f` | `95202b3a94c8de77287240e6ebb99f1aae5ef699a361e18f182cbe58ee1f24a4` |
