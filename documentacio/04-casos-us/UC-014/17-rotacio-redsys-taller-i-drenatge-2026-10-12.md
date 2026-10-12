# UC-014 · Rotació clau Redsys i drenatge TALLER

**Estat:** pendent d'acció administrativa externa. El fet que GitHub sigui privat no converteix una clau històricament versionada en un secret revocat. **No publicar mai la clau antiga ni la nova** al repositori, correu, incidència o captura.

## Seqüència de canvi

1. Obtenir de l'operador Redsys / entitat adquirent el procediment autoritzat de rotació del comerç i terminal afectats, i les regles aplicables als callbacks V1 que ja estiguin en trànsit. Consultar les operacions pendents abans de revocar res.
2. Inventariar els entorns PAY: DEV, TEST, PRE i PROD, comprovar el comerç i terminal per entorn, les claus separades i la configuració privada que carrega cada procés PHP. No assumir que `REDSYS_MERCHANT_KEY` de WEB i `SIF_REDSYS_MERCHANT_KEY` de SIF tinguin la mateixa vida útil o que el certificat AEAT sigui una credencial Redsys.
3. Provisionar `SIF_TALLER_LEGACY_REVIEW_DIR` amb mode 0700, fora del DocumentRoot, i verificar en Redsys TEST que una notificació V1 signada queda en estat `REVIEW_REQUIRED` sense factura ni escrit automàtic. Revisar la possible manca de reintents: 503 no garanteix entrega infinita.
4. Conciliar els `DS_ORDER` històrics i els cobraments reals des de Redsys amb el registre de custòdia i el SIF/WEB: cap `IDPAG` d'URL és prova de la inscripció correcta. Revisar manualment callbacks repetits, tardans o contradictoris.
5. Coordinar amb l'administrador Redsys la revocació i emissió de la nova clau. Guardar-la **només al magatzem privat del hosting**, segons el runbook d'entorn, i assegurar que no queda en un commit/fitxer servit públicament.
6. Verificar Redsys TEST: signatura del formulari i del callback amb la clau vigent, denegacions amb clau incorrecta, ordre duplicada, import alterat, resultat denegat i callback tardà. No simular una transacció de producció sense autorització.
7. Activar un circuit TALLER de cobrament real només quan la #779 disposi d'intenció SIF persistent, factura/destinatari confirmat, protecció anti-replay, conciliació i validació E2E/FTP. Fins llavors TALLER és **NO-GO** de producció.

## Evidències exigides

Data de rotació i responsable autoritzat, identificador de comerç/terminal **sense secrets**, data de revocació, recompte d'ordres V1 pendents i resoltes, resultat de la prova de notificació signada en TEST, custòdia privada verificada, resultat de test PHP/MySQL/Redsys/PDF/QR/AEAT i autorització explícita del GO.

**No s'ha fet cap canvi al portal Redsys ni al servidor per aquest commit.** Les claus no es poden rotar des de la connexió GitHub i no hi ha accés administratiu Redsys disponible en aquesta sessió.
