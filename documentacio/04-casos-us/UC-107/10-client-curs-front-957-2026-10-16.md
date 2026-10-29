# UC-107 · Client CURS dins el front propietari #957

S'amplia el bundle de #957, sense una versió competidora a #990.
Es preserven els canvis de preview promocional privat de #957 i el delta
concurrent 17be72ff9d72e7105923cfa6703e4875b8740275 (no tocava aquest bundle).

El client d'alta deixa de consultar inscripcioDuplicada.php: el POST del writer
és autoritatiu per a duplicats i replay. Importa uc107-request.js de WEB del
mateix entorn i inclou una capacitat aleatòria estable per payload. Només POST;
errors de preparació o 409 no provoquen un reenviament automàtic. La pàgina
invalida la caché amb pay-4-uc107-capability.

Dependència obligatòria #990: mòdul del navegador, writer amb journal,
uc107_enrollment_receipt (SQL preparat, NO executat) i precheck retirat amb 410.
El preview de promoció conserva el seu contracte independent; aquesta ampliació
no el converteix en una prova d'identitat civil.

PASS sintaxi Node/PHP; regressions de replay, navegador, MySQL i entorn
NO EXECUTADES, ajornades al FINAL del desenvolupament. Reconciliar també
#963/#950 al bundle final. Sense merge/desplegament/migracions/flags.

