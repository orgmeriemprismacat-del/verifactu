# UC071 — revisió i conciliació de main, 27/12/2026

Candidata de partida PR #2221: `af1e2c2869a2a9b920347a53e52d4a932d27df15`.
Base revisada: `68a8496e77a0d002a09298cf4149070bf22df2c3` (inclou #2404 i les dues incorporacions posteriors).
La primera comparació amb `03dedf3c22a646fd48c89383645020248d166943` donava 31 commits de main i 10 fitxers comuns. No es duplica cap PR ja incorporada.

## Verificació dels pendents anteriors

| Àmbit | Main | Integració UC071 |
|---|---|---|
| Modal V9 i confirmació | CSS actualitzat; main encara deshabilita explícitament el botó | Candidata: comanda duradora, estat i diagnòstic; sense activació |
| Factures ja emeses | Handoff multifactura amb registre nadiu, mapa per lot i segell de tots els documents | Es preserva l'àmbit canònic; separat del circuit signat de despeses |
| Emissió nativa de rectificatives/F1 | Productor UC071 PREPARED/READY, casos UC074 i emissió propietària | Existeix a main però requereix pla fiscal independent i pont de preparació/recuperació amb el lease i el diari UC071. No s'ha convertit automàticament en una confirmació |
| Despeses acumulades i excedents | Productor exigeix preu de curs sense despeses i reserva buida | Via manual prèvia desglossada es conserva; pendent combinar plans natius multiàmbit amb despeses, devolució i fraccions |
| PAY després de canvi | Nou graf de custòdia retornada | Es conserva el paràmetre posicional de custòdia, es passa IDPAG per nom i es rebutja barrejar proves de custòdia i UC071. El lector UC071 de cobertura continua limitat al seu segell/àmbit autoritzat; la nova prova nativa multiàmbit requereix connexió explícita per al cobrament posterior |
| Lectura Consulta alumne | Evolució V12 i funcionalitat independent de wallet en main | Es preserva el codi independent ja integrat; el canvi de curs no l'invoca ni crea saldos disponibles/moneder |
| Configuració real | Cap prova DEV física aportada | Proveïdors/credencials/leases privats, migració additiva del registre fiscal i signatura real encara no verificats |

## Defecte de composició corregit

La fase pre-fiscal de main llegia l'original abans que el NEW de la candidata adquirís el lease compartit i executés el CAS autocommit del diari. El lector original de la candidata bloqueja la fila WEB de la sol·licitud durant aquesta lectura i podia impedir el CAS de la connexió independent, inclús en operacions ordinàries. NEW resolt segueix directament l'ordre lease → CAS → lectura sota bloqueig; el pla d'emissió nativa no s'executa en aquest punt sense el pont autoritzat. En recuperació es conserva la relectura dels checkpoints del productor. No s'elimina el productor ja integrat a main.

## Proves i restriccions

Node: regressions de càlcul V9, revisió/diagnòstic, wiring CUR010 i de factura, perfils d'escriptor i compatibilitat de la conciliació. Sense PHP CLI/MySQL/HTTP/QA visual en aquest entorn. Cap flag, desplegament, migració, grant, correu ni moviment real. PR draft, NO GO abans de completar els pendents.

## Segon avanç de main: 8779a93375e889ffd1c3b75a4e6e52a2ba956c91

Main ha incorporat `TransitionalCourseChangeApprovedRuntime` (tres signatures RSA independents, prova de canal i ACL), CLI `process-transitional-course-change.php`, preparació V2 i revisió del productor entre efectes. Aquest és un runtime privat real en codi, no una implementació fictícia de proveïdors. S'ha conciliat V2 amb V1 manual i V1 impagat, sense acceptar una combinació de plans ni despeses no previstes.

**Encara no és el circuit complet:** l'entrada CLI de main invoca l'owner sense el lease/approval/CAS de NEW i la recuperació sense el lease requerit per la candidata. El lector/paquet signat natiu tampoc no és publicat automàticament des de la preparació de Secretaria; les seves proves no equivalen a missatges ni evidències reals. Cal un adaptador propietari de runtime que preservi el checkpoint fiscal independent (sense marcar un intent econòmic massa aviat), la recuperació, el lease i el CAS. No s'ha suprimit l'owner natiu ni s'ha habilitat una via de bypass per al CLI. La PR no és apta per merge operatiu fins a completar aquesta composició. Manté la separació amb la prova manual de despeses i el cobrament posterior.

Última conciliació de la revisió: `675adbbd84400eaf9198a5b1814f04038e2cf0bf`. Els tres commits posteriors incorporen, entre altres, nous controls de retirada/reintent USOC a PAY i rectificatives especialistes. Els dos fitxers comuns (inventari i intent Redsys CURS) es concilien sense conflicte de contingut, conservant els controls de main i l'IDPAG explícit UC071. No equivalen a completar el pont de la confirmació.
