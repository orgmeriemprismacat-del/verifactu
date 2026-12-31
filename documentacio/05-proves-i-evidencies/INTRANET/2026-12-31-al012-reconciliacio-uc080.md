# AL-012 · Revisió de Baixa de curs i PDF UC080 · 31/12/2026

Base 0064dee8. Mode transitori, sense activar flags ni canviar els serveis comuns.

## Què s’ha comprovat

Contrast amb Baixa-de-curs-v4 i codi-drive/intranet-actual/Intranet.php, confirmaBaixa_modalDonarBaixa. El motiu és obligatori. Si hi ha cobrament individual, el formulari permet conservar, retornar tot, retornar una part o deixar pendent la decisió. Conservar diners requereix documentar l’acord. Sense cobrament no es proposa cap retorn. Els casos especialitzats requereixen validar la titularitat. Un deute acreditat no es cancel·la des del formulari.

A diferència de la simulació V4, preparar la revisió no retira l’accés. Cal acreditar la reserva abans de confirmar la baixa acadèmica. El text del formulari ho explicita. La reserva a Gestió de devolucions no confirma un retorn bancari. Amb factura exclusiva de 180 EUR íntegrament cobrada, retorn de 60 EUR i conservació de 120 EUR, la rectificativa prevista és de −60 EUR si PAY admet l’operació. No extrapolar a una factura de 180 EUR amb només 60 EUR cobrats.

Proves locals PHP CLI WASM, SQLite de prova, jsdom i Chromium. 20 de 21 execucions PHP correctes, incloses 83 comprovacions de requisits fiscals, 12 de saldo, 17 de pas acadèmic, 42 del traspàs a devolucions, recuperació i comunicacions de prova. El test sif/tests/cancellation-2008-approval-producer.php falla exportant la clau efímera. Amb configuració OpenSSL explícita en còpia temporal el subprocés no proporciona JSON vàlid. Cal repetir-lo amb PHP natiu. Tres proves DOM i cancellation-v4-layout.cjs correctes amb Chromium local a 1280, 740, 390 i 320 px, formulari i revisió.

## PDF de DEV

Segons DEC-INTRA-FAC044-PERFIL-SESSIO-2026-12-28-01, només si UC080 ja està habilitat. Ús local en un directori privat fora del repositori, de carpetes sincronitzades i de qualsevol arrel web. Descarregar en binari els fitxers desplegats app/inc/comprovarSessio.php, app/SifInvoiceReadContext.php i private/config/runtime-secrets.ini conservant l’estructura. No compartir l’INI.

```sh
php intranet/cli/al012-uc080-dev.php --check /ruta/privada/copia-dev
php intranet/cli/al012-uc080-dev.php --prepare-dev /ruta/privada/copia-dev
```

PINS_OK no requereix canvis. PINS_PENDING (sortida 2) permet preparar runtime-secrets.ini.al012-candidate.ini al costat de la còpia. BLOCKED obliga a revisar el diagnòstic. El candidat conté secrets. Restringir l’accés amb permisos locals, també a Windows. Comparar-lo en privat, verificar que l’INI remot no ha canviat i aplicar únicament les dues claus aprovades a DEV. Eliminar les còpies en acabar. La CLI no veu les variables de FastCGI del servidor. Comprovar la ruta efectiva i INTRA_RUNTIME_READ_PIN_SHADOWED al registre del servidor si persisteix el bloqueig.

## Pendent de DEV

No s’ha aplicat l’INI ni verificat el PDF real. Cal validar les proves de cobrament i titularitat a PAY, permisos UC005/074, emissió SIF i saldo, reserva única a Gestió de devolucions, estat WEB, retirada Moodle, reintents i notificació a alumne segons preferència, avisos interns i tutoria quan correspongui. Cap baixa, correu real ni moviment econòmic efectuat en aquestes proves.
