# DEC-INTRA-FAC044-NATIVE-PRODUCERS-2026-12-26-01 · v1.0

**ACORDADA expressament per Meriem, 26/12/2026**: «acaba d'implementar tots els productors automàtics pendents, inclosos PACK, GRUP, USOC i REGAL, i prepara el cron del consumidor. integra-ho amb el main, mantenint el mode transitori i sense activar cap flag».

Continuïtat de [DEC-INTRA-FAC044-AUTOMATIC-INTAKE-2026-12-26-01](DEC-INTRA-FAC044-AUTOMATIC-INTAKE-2026-12-26-01.md). No canvia cap decisió fiscal, de titularitat, de retenció ni de retorn. No es pot convertir un callback repetit o un excés encara no comptabilitzat en una reserva fictícia.

## Implementat i verificat en codi

- UC090 individual: selector keyset de grants amb vincle immutable d'intake i sense un origen directe ja ocupat. Es revalida el preu efectiu WEB, grant i cobertura, CHARGE confirmada, lots i titularitat independent; només un pagament/una línia, sense traspassos, reserves o titularitat incerta. No s'accepten USOC/REGAL/PACK/GRUP a l'adaptador individual. Identitat de petició/cas determinista, intent DECIDE_LATER, sense retorn ni factura. Exportació privada per lots de proves NO SIGNADES.
- Cada propietari independent REQUEST i OWNERSHIP pot reproduir l'expedient des del grant UC090 i signar automàticament **només** si les dues proves es reprodueixen byte a byte amb el cens de grants aprovat privadament i la seva pròpia clau. No s'introdueix cap clau al runtime PAY, ni es confon el cens amb l'ACL vigent. El compte tècnic té manage=true, decide=false; cal almenys un altre actor decidor aprovat. Publicació i token del consumidor continuen canònics.
- Cron privat INTRA `scripts/cron/devolucions-incorporar-peticions.php`: DEV únicament, gates existents, lock exclusiu no bloquejant, reús del motor existent; no noves variables flag, comptes, permisos o tasques. Sense gates respon DISABLED.
- PACK/GRUP/USOC/REGAL: confirmada la connexió ja existent de CUR010 amb els seus receptors especialistes. PACK/GRUP separen titulars; USOC quota alumne/entitat; REGAL en ENTITLEMENT_REVIEW sense diners del beneficiari. Es conserven els propietaris i els seus locks i no es duplica l'alta. Prova especialista PASS. No equival a productors de cobraments duplicats o reduccions fora de CUR010.
- Canvi ordinari amb excedent: receptor de reserva previ al traspàs present. La continuïtat del propietari UC071 segueix en PR oberta (#2221 i reconciliació correctiva); no s'integra ni s'assumeix la seva completitud.

## Pendent de codi i operació, NO GO
- RedsysCourseSettlementHandler rebutja l'excés abans de crear el CHARGE i la seva atribució. No existeix un lot a reservar per FAC044 en aquest camí. Cal el propietari de conciliació real del cobrament rebut sense assignació, amb prova bancària i política d'aplicació fiscal, i el fet comercial immutable que distingeix duplicat real de quota legítima (DS_ORDER repetit no és un pagament nou).
- Reducció/excés/duplicat de famílies fora de CUR010: falta el contracte natiu de disposició per titular i lot en PACK/GRUP/USOC i del dret/pagador original en REGAL. No usar el lector individual ni garantir retorn monetari al beneficiari. Les reduccions UC090 amb més d'un pagador, factura o reserva també continuen en review; no s'allibera la reserva UC090.
- Aprovisionar, de forma expressa i privada, dos propietaris de claus/rosters independents, compte tècnic i permisos vigents. Automatitzar transport entre propietaris i publicador amb compare-and-set existent, renovar dins 15 minuts i programar cron INTRA (proposta cada minut); no s'ha programat ni activat en aquest increment. Cap flag, DDL, pagament, rectificativa o retorn real.
- QA MySQL/HTTP/Comvive i fonts comercials reals pendent. PENDENT VALIDACIÓ FISCAL en els supòsits de cobrament encara no assignat.

[Runbook](../../documentacio/07-operacio-i-desplegaments/FAC044-PRODUCTORS-CRON-DEV-2026-12-26.md).
