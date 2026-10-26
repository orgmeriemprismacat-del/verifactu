# UC-130 — Consentiment inicial i consum de la versió comercial

> **Actualització posterior del 25/10:** [reparació PAY i bootstrap complet](21-reparacio-pay-i-bootstrap-complet-2026-10-25.md). SUPERADA PARCIALMENT la manca de fonts, la migració exclosa i la manca de prova HTTP PAY local; es conserven les fotografies anteriors i el paquet WEB complet resta pendent de la decisió UC115.

Estat: implementació en branca, proves locals identificades més avall. Hosting no verificat i cap desplegament. El paquet Intranet és a #1315; l'extensió del servei econòmic es revisa en una PR acompanyant basada en el HEAD de #976, sense substituir el seu desenvolupament ni importar-lo en bloc a main.

## Problema i comportament

Una preparació comercial i un ACK manual no creaven cap intent nou. A més, obtenir el receptor només d'un intent preexistent impedia preparar el primer pagament d'un grup nou. La continuació incorpora confirmació fiscal expressa, persistida pel servei propietari SIF, abans de preparar el primer handoff. S'aplica la política existent `CourseBillingConfirmationPolicy`; no es dedueix el destinatari del CIF de l'empresa ni es renova el consentiment antic canviant-ne la data.

La Intranet recull destinatari fiscal i pagador declarat per al subconjunt seleccionat. El servidor torna a consultar l'empresa, versió efectiva, membres, imports i identificadors originals. El consentiment queda vinculat al hash de tot el grup, al subconjunt, a l'actor, a la petició i al terminal. Caduca als 1.800 segons i el replay conserva la data original. Cada pagament manté un únic destinatari; destinatari i pagador són dades separades.

El consumidor llegeix el handoff persistit i les fonts WEB sota locks. Passa una prova construïda al servidor al servei canònic `RedsysCoursePaymentIntentService`. Un preu comercial de 75,01 € amb `A_PAGAR` històric de 80,00 € arriba a la instantània immutable de l'owner com a 75,01 €; el camp històric WEB no es modifica. Cada matrícula conserva el seu IDPAG i obté un intent CURS amb la mateixa política de saldo, ordre, reús, fiscalitat i callback de l'owner. No s'introdueix un emissor fiscal ni un writer de CHARGE alternatiu.

La lectura i la projecció WEB de pagaments UC130 utilitzen el contracte congelat i l'atribució exacta dels fons, conservant les fronteres dels descomptes especialitzats. Un IDPAG compartit requereix prova completa d'atribució; un moviment desconegut queda en revisió. Els pactes comercials no es presenten com un descompte fiscal especialitzat ni eliminen snapshots de descompte preexistents.

## Fronteres i recuperació

- La sessió Secretaria/Gestió i el CSRF/origen es mantenen. Confirmar fiscalitat i consumir el handoff exigeix també els permisos actuals de lectura **i edició** de `/alumnes/pagaments/`, rellegits amb els rols actuals de l'usuari a MySQL. El navegador no aporta actor, permisos, recipient binding, hash, timestamp ni signatura de confiança.
- El runtime requereix PDO SIF de l'owner separat del lector comercial. El lector conserva la protecció de permisos de fiscal DML; no s'amplien els seus grants per crear intents. Cap secret apareix al paquet o al navegador.
- `uc130_owner_checkout_request` registra l'operació, actor, hash i resultat. Un mutex de connexió sincronitza consulta/reintent amb l'operació en curs. El consumidor canònic recupera les ordres persistides després d'un resultat incert. Si només s'ha creat part dels intents, no es declara rollback distribuït ni èxit del grup complet.
- La Intranet verifica cada intent real de SIF contra la línia comercial i la metadata completa del handoff. Replay i consulta rellegeixen la prova actual; un intent alterat no conserva la qualificació verificada. Els tokens d'accés PAY no substitueixen aquests controls.
- Crear un intent o mostrar el formulari Redsys no acredita un cobrament. El callback canònic continua sent l'únic que confirma el pagament. El primer cobrament confirmat bloqueja l'editor comercial; la consulta i el cobrament legítim del pendent es mantenen en el circuit econòmic.

## Composició privada

El fitxer privat indicat per `PRISMA_UC130_RUNTIME_FILE` pot afegir `owner_checkout` amb `autoload` del SIF revisat, `service` com a instància canònica de `RedsysCoursePaymentIntentService`, `sif` com a PDO econòmic independent, `grant_secret` de com a mínim 32 bytes i `terminal` i `pay_base_url` de l’entorn. El lector i l’owner han de tenir el mateix `@@server_uuid`; compartir només el nom de l’esquema no acredita el mateix SIF. El PDO econòmic ha de seleccionar el mateix esquema SIF autoritzat per l'entorn. El fitxer i l'autoload han de quedar fora del DocumentRoot Intranet. La configuració efectiva i les credencials es preparen al hosting en una actuació autoritzada separada; no formen part d'aquest repositori.

L'extensió requereix la candidata SIF `uc130_billing_consent_mysql8.sql` i la candidata INTRA `uc130_owner_checkout_mysql8.sql`, a més de les candidates anteriors. No executar-les per l'existència d'aquest dossier. El [dossier 18](18-hosting-package-preflight-2026-10-25.md) documenta manifest, generador de paquet i preflight sense execució del PHP privat.

La ruta PAY `/uc130-checkout.php` utilitza el fitxer privat `SIF_UC130_RUNTIME_FILE`, que retorna `commercial_db` i `grant_secret`, i les credencials natives del SIF i SDK privat `SIF_PAY_WEB_ROOT`. La [plantilla PAY](../../../intranet/uc130/pay-runtime.example.php) no activa res. El navegador PAY nou és DEV; no s’inventa un origen WEB TEST ni un retorn TEST inexistent.

El requestId de consum queda congelat dins de cada intent (`uc130_checkout`), inclòs el hash dels imports proposats. Una fracció nova requereix requestId nou i `FRACCIONAT` habilitat a la font; no es modifica aquest flag. Després d’una preparació múltiple, la pantalla deriva les fraccions següents a una selecció individual amb pendent i consentiment vigent. Una selecció nova que inclogui una matrícula completament liquidada es rebutja abans de crear cap intent nou.

La prova actual del rebut ha de conservar el hash immutable original i l’import sol·licitat: un pagador modificat o un canvi coordinat de l’import SIF i del snapshot retorna revisió. La capacitat PAY també congela l’ordre, terminal i termes bancaris. La lectura dels rols rellegeix `usuaris.ROLS`, no només els noms de rol de la sessió antiga.

El consumidor admet imports positius i manté els owners dels descomptes especialitzats: IDPAG original absent/zero, línia gratuïta seleccionada, `TIPUS_DESC != 0` o promoció congelada requereixen el seu circuit/revisió. Els controls de curs/aula/company i baixa es tornen a validar; la situació acadèmica arxivada no elimina un deute congelat legítim.

Els quatre entrypoints legacy de creació CURS/GRUP/PACK queden protegits a la PR de l’owner: amb UC130 actiu, el guard verifica les adscripcions comercials i manté els locks WEB de l’IDPAG durant l’operació. Si la matrícula pertany a UC130, el checkout antic es rebutja abans de staging/intents i deriva al contracte verificat. El guard comparteix `SIF_UC130_RUNTIME_FILE`; no requereix una segona configuració efectiva. No s’ha activat cap flag.

## Evidència i límits

Proves locals executades PHP 8.4.27/MySQL 8.4.13/Chromium: **43 HTTP integrat**, **64 HTTP/auth**, **5 composició d’autoritat**, **61 UI owner**, **58 bridge real en cadascuna de dues variants**, **72 fence/admissió**, **51 snapshot**, **41 handoff**, **63 preflight**, **23 tests de paquet**. Al companion: **15 casos owner real**, **5 casos de fraccions**, **18 fiscals purs**, **41 consentiment**, **20 formulari V2 offline**, **24 guard legacy/concurrència**. Regresions de pantalla 35+34 i projecció històrica 15 PASS. Lint dels 40 PHP canviats PASS. Els recomptes tenen abasts diferents i no són una certificació global. [JSON amb abast, límits i hashes](../../05-proves-i-evidencies/UC-130/2026-10-25-owner-consent-checkout-package.json).

Les proves d'aquest increment s'anoten amb el resultat exacte a l'evidència del 25/10 i al resum de les dues PR. Les xifres del dossier 16 són històriques del seu commit. La suite nova ha de provar el consentiment sense intent previ, el flux real Intranet→owner amb preu diferent de WEB, replay, permisos revocats, versió canviada, IDPAG compartit, resultat parcial i absència de CHARGE/factura abans del callback.

El release complet del HEAD owner també té 100 dependències declarades absents (69 SIF, 4 WEB, 27 WEB-runtime). El builder canònic s’ha intentat localment i retorna error; no s’ha declarat un paquet PAY complet ni se n’han importat en bloc els altres fronts. L’artefacte de #1315 és un paquet de revisió del mòdul amb el delta de dependències explícit.

El bootstrap complet de migracions del HEAD base de #976 presenta una incompatibilitat de col·lació a la FK de `2026_10_14_000001_add_web_invoice_relation_outbox.sql`. Les fixtures locals del consumidor exclouen expressament aquesta migració aliena al flux exercitat; no són una certificació del bootstrap ni de tot el release PAY. No es modifica aquesta DDL fora del seu owner.

Sense proves de banc real, SMTP, AEAT, credencials o connexions entre servidors de hosting. Les 17 proves UC107 ajornades es mantenen ajornades. El protocol global de triggers del dossier 16 segueix pendent de revisió tècnica, inclosos permisos i càrrega. Correccions comercials postcobrament continuen pendents de validació fiscal. Cap merge, DDL/grants operatius, activació de flags, FTP o deploy.
