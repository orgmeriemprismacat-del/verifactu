# UC004 · Romanent substitutiu i quotes USOC a Baixes — 26/12/2026

Mode transitori DEV, flags intactes. Base main #2355.

## Romanent després de substitució

S'amplia la ruta seqüencial de #2353 per a un membre UC004 agrupat amb IDPAG propi i saldo fiscal original completament cobrat. Es reutilitza la prova del rebut signat, token tancat, cua processada i lots originals exactes. La cadena UC004 acreditada pot contenir diferències i una substitució terminal, però el membre no pot haver estat reduït en cap pas. El document efectiu és la rectificativa substitutiva; la vinculació de cobraments conserva l'arrel original. La continuïtat fiscal es revalida també dins l'emissió atòmica. No es recupera deute anul·lat. No es publica un enllaç nou sobre la substitutiva ni es permeten diners pendents, transferits o no atribuïts. Les altres topologies excloses per #2353 no canvien.

## Baixa individual USOC finançat

La consulta signada sota leases separa les quotes de l'alumne i de l'entitat amb el cas USOC, les seves factures, relacions i assignacions confirmades no compartides. La quota d'entitat no pot tenir cap moviment a la matrícula. El saldo de l'alumne concorda amb WEB, sense sumar-hi l'entitat. No es confonen imports comptabilitzats amb autorització de devolució; es mostren ambdós comptes com a consulta. Rectificacions, compensacions, devolucions o altres casos amb evidència ambigua exigeixen revisió. No es creen casos ni s'autoritza cap reserva.

## Pendent real

La creació automàtica de FAC044 després de baixa individual PACK/GRUP/USOC requereix executor individual, autorització i ACK individual persistent. El productor #2298 i receptor #2284 són exclusius de CUR010 i no s'utilitzen com a substitut. El cobrament de la quota d'entitat USOC no té lot a la matrícula; cal un propietari de devolució explícit sobre el compte de l'entitat, no crear-li un lot fictici.

## Evidència

Dues suites PHP WASM sense BD PASS (prova de romanent original i correcció/substitució, proves de límits de les quotes), lint dels fitxers PHP i node --check del JS PASS. MySQL8, HTTP, Redsys, concurrència, Moodle i projecció WEB real NV. No desplegament, migració o activació de flags. NO GO operatiu.
