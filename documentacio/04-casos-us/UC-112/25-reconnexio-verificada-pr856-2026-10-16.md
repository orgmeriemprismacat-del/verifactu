# UC-112 · Reconnexió de recuperació verificada a #856

Main revisat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; head propietari abans del delta `87fd02d5ba85e4db67459a2e6a4fd2c4fe4347a8`. Motor, decisió i evidència canònics del delta a #1001, commit `1f995b6f321189390873ebb1ee5067b5b740403a`: [dossier 24](https://github.com/orgmeriemprismacat-del/verifactu/blob/1f995b6f321189390873ebb1ee5067b5b740403a/documentacio/04-casos-us/UC-112/24-recuperacio-grup-pack-2026-10-16.md).

Defecte comprovat estàticament: el lookup PACK fraccionat tenia un SELECT propi que recuperava també la fila CANCELLED després de retirar-la, bloquejant el nou checkout. Correcció en aquest front propietari, sense servei competidor a #1001. El SELECT propi es reemplaça pel repositori compartit, amb SOURCE_TYPE PACK, packId, IDPAG i FOR UPDATE preservats. Es conserva el guard fiscal multireceptor, consentiment, saldo i UTC.

`RedsysPaymentIntentRepository.php` és **el mateix contingut exacte de #1001**: no és una segona implementació. L'exclusió requereix CANCELLED i ledger concordant en identitat/hash. Sense la taula de retirada, lookup conservador original; la correcció no activa ni aplica cap schema. Aquesta branca continua depenent del motor/CLI/migració preparada de #1001; afegir només el hook no proporciona recuperació operativa.

**PASS PHP 8.3.6** sobre aquest candidat complet: lint i 8 PACK proves del mètode de reús en UTC/Europe-Madrid/Asia-Tokyo, dobles PDO/Reflection. Els tests no executen el checkout públic, el planner fiscal plural ni MySQL. El motor/repositori #1001 passen 136 casos × 3 zones = 408 execucions offline; la connexió d'aquest hunk és revisió estàtica, no E2E.

**NO EXECUTAT:** DDL/MySQL, concurrrència amb callback, CLI --apply/banc real, nou checkout HTTP, worker/outbox/PDF/SMTP/AEAT i hosting. Proves d'entorn ajornades a final de desenvolupament. #962 continua propietària del contracte del bridge. Els NO-GO i dependències F-01/multireceptor anteriors continuen vigents; no autoritzar-ne el runtime a partir d'UC-112.

DOCUMENTAT/IMPLEMENTAT en branca; no integrat a main. Cap merge, DDL, flags, FTP o desplegament. **SUPERADA PER** aquesta nota únicament la manca del hook de recuperació en aquest servei.


## Continuació UC-112 · caducitat PACK explícita

Codi al mateix front propietari #856: commit `9806bd00c89daee16fe8961ea2b2a7a5a0c50281`, blob `RedsysPackPaymentIntentService.php@032160e1de57d9eff53d5ffea4982df84228082c`. Distingir `EXPIRES_AT = NULL` històric del valor explicitament buit/malformat o camp absent; aquests valors no poden reobrir un checkout, retornen 409. Es preserva la relectura amb filtre bancàriament verificat, IDPAG, FOR UPDATE i les guardes fiscals F-01 de #856.

Regressions afegides al test de propietari `Uc112PackIntentReuseExpiryTest.php@c1ebd4e9d4275c6f697094296e6e68e298070814` (10 mètodes en total), inclosos camps absents, blancs i dates envoltades d'espais. **30/30 PASS PHP 8.4.24** en tres zones horàries executant l'extracte exacte del control temporal PACK, amb `php -l` PASS; **no** és la classe completa, ni test de MySQL/Redsys. Sense canviar decisions de receptors fiscals, flags, DDL, merge o desplegament; les proves finals d'entorn continuen diferides.

## Tancament addicional DS_ORDER PACK — 16/10/2026

**SUPERADA PER aquest tall** la versió de blob PACK 032160e i el test c1ebd4e de l'addenda anterior: el servei és `RedsysPackPaymentIntentService.php@032574ecf55c74b2710b76d1ba38ab136421bcb4`, commit `ae555a238c6ef7c9a5ae88c66ee2ccde138c2f57`. El reús exigeix que DS_ORDER congelat sigui un literal bancari de 4–12 caràcters alfanumèrics amb quatre dígits inicials, i deixa d'aplicar trim a una identitat signada. Conservar el filtre durable opt-in amb IDPAG i FOR UPDATE. El test de la mateixa branca `Uc112PackIntentReuseExpiryTest.php@88ceeaba37ab31a0ffd35c0a37e73889f9a81e09` té 11 mètodes, amb ordres nul·les/blanques/padded i format invàlid.

Proves locals dels fragments extrets: 60 PASS GRUP/PACK de dates i 60 PASS GRUP/PACK d'ordres, repetits en tres zones; **no** són execució de les classes completes ni MySQL. F-01 fiscal multireceptor conserva els seus pendents i NO-GO. No merge/flags/DDL/FTP/deploy.
