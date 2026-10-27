# UC-029 — revisió i integració autoritzada a main

Autorització expressa de la responsable: «si esta tot implementat, fusiona amb
el main». DEC-UC029-INTEGRACIO-MAIN-2026-10-27-03. Es revisa la implementació
descrita al dossier 02, no s’autoritza activació ni desplegament.

## Revisió inicial

- Baseline provat: `159745089`.
- Main remot consultat: `0250a89b0a23af2a9180bfdfd51030052afe4d4a`, vuit commits
  nous d’UC081 i UC088; cap commit local exclusiu abans del lot UC029.
- Cal conservar especialment PaymentRepository, manifest PAY, registre de
  decisions i documentació compartida. No substituir fitxers complets de main
  per la còpia antiga ni incorporar branques alienes al circuit.
- Abast completat: pantalla/API/CLI d’alta, prova comptable de titularitat,
  consentiment, dret econòmic resolt al servidor, transacció, reintent i revisió
  de saldos antics. Les situacions sense dret acreditat es rebutgen; no s’inventen
  titulars, estat fiscal o verificacions bancàries.
- Gates de creació i UI OFF, rols buits als exemples; cap activació autoritzada.

Les proves després de reconciliar i l’estat de la PR es consignen a continuació.
La fusió només s’executa sobre la candidata revisada amb SHA esperat i les
proteccions normals del repositori. Fallades de CI es descriuen separadament de
la bateria local; no es declara la suite global verda sense haver-la executat.
