# FAC044 · Preparació dels productors UC090 i cron consumidor (DEV)

**No desplegat, no activat.** Gates existents es deixen com estan. Només directoris privats, fora del DocumentRoot, i comptes tècnics explícitament autoritzats. No guardar mai proves/rosters amb identificadors personals en logs de Comvive ni enviar-les al navegador.

## Productor real UC090
Els selectors llegeixen `uc090_postpayment_commercial_approval` i `uc090_grant_intake_link`, no generen concessions ni modifiquen WEB. La font ha d'estar efectivament aplicada al preu i la cobertura ha de seguir vigent.

- `php scripts/publish-fac044-intake.php list-native-reductions [after]`: selectors privats amb cursor.
- `php scripts/publish-fac044-intake.php prepare-native-reductions [after] < roster.json > private-drafts.json`: exportació privada per pàgina de fins a 100 candidats, amb `next_after` i recompte review. Sortida 1 si hi ha casos en review; preservar les proves vàlides i atendre el recompte. No és un cron de log públic.
- `php scripts/publish-fac044-intake.php prepare-native-reduction < entrada.json`: entrada `approval_id` i `grants`, per recuperació d'un candidat.
- Els dos propietaris tenen cadascun `native-reduction-grants.json` a la seva custòdia privada `FAC044_SOURCE_ISSUER_PRIVATE_DIR`, amb **el mateix cens explícit aprovat**, compte svc-fac044-intake manage=true/decide=false, i un o més deciders reals. No es proporciona una llista fictícia. `issue-fac044-source.php --native-reduction` rep la parella exacta a stdin i emet la mateixa parella signada únicament per la seva clau REQUEST o OWNERSHIP. Cap procés té les dues claus. La reconstrucció nativa exacta és obligatòria.
- El transport privat del document de l'exportador a cadascun dels signants i al publicador s'ha de provisionar; el publicador existent `publish <request-uuid> - [previous-sha256]` només accepta totes dues signatures, amb CAS de renovació. No sobreescriure retirades, no canviar el UUID quan el cobrament ja té expedient. Vigència 15 minuts. No desplegar scripts de claus a PAY.

## Consumidor INTRA a Comvive
- Pujar amb les seves dependències el fitxer privat `htdocs/scripts/cron/devolucions-incorporar-peticions.php` al **hosting INTRA DEV**, no al public ni al PAY; motor `htdocs/scripts/sync-pending-refund-intake.php`. El directori privat ha d'existir amb permisos restringits per al lock estable.
- Quan hi hagi autorització de desplegament i activació: seleccionar el fitxer de cron a Comvive cada minut (proposta), única tasca d'aquesta cua. El cron usa exactament el compte tècnic svc-fac044-intake i --apply, els tres gates INTRA ja existents, els gates SIF, HMAC, owner i comprovació live de l'ACL de cada petició. Si el gate no és 1, retorna DISABLED. Si ja s'executa, ALREADY_RUNNING. Cap alta de cron ara.
- Abans de programar, amb gates i compte autoritzats per Meriem, la comprovació és el motor sense --apply. Les sortides operatives són comptadors sense dades personals: eligible, incorporated, existing; REVIEW_REQUIRED és no-zero i exigeix recuperar l'original, mai recrear-lo amb un altre identificador.
- Proves pendents al hosting: entorn físic, proves reals de signatures, ACL revocada, idempotència, expiració, CAS, absència de retorn/factura i traça de lot. No confondre una reserva DECISION_REQUIRED amb un retorn bancari.

## Límits
Els productors d'excessos/duplicats encara no comptabilitzats i els casos especialistes fora de CUR010 **no** s'han connectat. UC090 automàtic només en àmbit de rebut/línia individual provada. PACK/GRUP/USOC/REGAL d'anul·lació massiva fan servir el handoff natiu existent; no es modifica. Vegeu [decisió](../../00-control/01-governanca/DEC-INTRA-FAC044-NATIVE-PRODUCERS-2026-12-26-01.md).
