<?php

$recordatori = "<p>El proper [DIASETMANA_DATAI] <strong>entre les 9 i les 10 h</strong> activarem totes les seccions del curs.</p>";

if ( $cas1 == 1 ) {
   /* CASOS SDA I SUI */
   // El <strong>dimecres 4</strong> tindrem la primera sessió sincrona per Zoom
   $recordatori = "<p>El <strong>[DATA_SESSIO1] a les [HORA_SESSIO1]</strong> tindrem la primera sessió sincrona per Zoom.</p>";
}

$missatge = "<p>Bon dia,</p>
<p>Us recordem que, tot i que el curs <strong>[TITOL]</strong> començarà [DATAI],
<strong>ja podeu accedir a algunes seccions</strong> del Campus Virtual.</p>

<p style='font-size:18px; font-weight:bold;'>Què podeu fer mentre espereu l'inici del curs?</p>

<p style='font-size:16px; font-weight:bold;'>✅ Actualitzar les dades del vostre perfil</p>
<p>Per revisar i modificar les vostres dades (nom, imatge, correu electrònic, població...),
aneu a l’apartat «<strong>La meva intranet</strong>», que trobareu al final del bloc
«<strong>L’espai de l’usuari</strong>» dins de l’aula.</p>
<p class='d-flex justify-content-center'><img src='https://intranet.prisma.cat/img/comunicats/campus-aula-espai-usuari.png'
style='border: 1px solid #ccc; border-radius: 2px;' /></p>
<p style='font-size:16px; font-weight:bold;'>📸 Personalitzar el vostre perfil</p>
<p>Per afegir una fotografia que us identifiqui, cliqueu damunt la imatge de l’usuari.
Això ajuda a fer l’aula més propera.</p>
<p style='font-size:16px; font-weight:bold;'>ℹ️ Tingueu en compte que:</p>
<ul>
   <li>El <strong>nom i cognoms</strong> són visibles per a la resta de participants.</li>
   <li>Les altres dades del vostre perfil (adreça electrònica i cursos realitzats a PrisMa)
      només són visibles per vosaltres.</li>
</ul>

<p style='font-size:16px; font-weight:bold;'>🗨️ Participar en el fòrum de presentació</p>
<p>
   Ens agradaria conèixer-vos una mica millor!
   Podeu explicar qui sou i què espereu del curs.
   Trobareu aquest fòrum a l’<strong>Apartat General</strong>, l’únic mòdul que de moment està obert.
</p>

<p style='font-size:16px; font-weight:bold;'>🎓 Conèixer el funcionament del curs</p>
<p>Per entendre com ens mourem durant les properes setmanes, us recomanem que consulteu els <strong>bàners informatius</strong> que trobareu a l’esquerra de l’aula virtual.</p>
<a href='[FUNCIONAMENT]' target='_blank'
   class='d-flex justify-content-center align-items-center mx-auto px-3 py-2 my-2'
   style='cursor: pointer;border: 1px solid #ccc;border-radius: 5px;max-width: 195px;background: white;' >
   <img title='Com funciona el curs' alt='Com funciona el curs'
   src='https://campus.prisma.cat/documents/imatges/icones/menu-funcionament.svg'
   style='margin-right: 5px; width: 20px; vertical-align: middle;'>Funcionament
</a>
<a href='[FAQS]' target='_blank'
   class='d-flex justify-content-center align-items-center mx-auto px-3 py-2 my-2'
   style='cursor: pointer;border: 1px solid #ccc;border-radius: 5px;max-width: 195px;background: white;' >
   <img title='Preguntes freqüents' alt='Preguntes freqüents'
   src='https://campus.prisma.cat/documents/imatges/icones/menu-faqs.svg'
   style='margin-right: 5px; width: 20px; vertical-align: middle;'>Preguntes freqüents
</a>

<p style='font-size:18px; font-weight:bold;'>Accés al Campus Virtual</p>
<p>Podeu accedir-hi des del nostre lloc web:</p>
<p><img class='w-100' src='https://intranet.prisma.cat/img/comunicats/lloc-web.png'
style='border: 1px solid #ccc; border-radius: 5px; max-width: 1200px' /></p>
<p>Per entrar-hi, utilitzeu:</p>
   <ul>
      <li>
         <strong>Usuari</strong>: el vostre <strong>DNI/NIE</strong> sense lletra ni zeros inicials.
      </li>
      <li>
         <strong>Contrasenya</strong>: la que heu rebut per correu (si sou usuaris nous) o la que ja teníeu al campus.
      </li>
   </ul>
<p>🔐 <strong>Si teniu problemes per accedir-hi</strong>, podeu clicar a
«<a href='https://campus.prisma.cat/login/forgot_password.php' target='_blank' style='font-weight: bold; text-decoration: none;
color: ".$this->colors_destacats["msgDestacatCorreu1"]."'>Heu oblidat la contrasenya?</a>»
i introduir només el DNI sense la lletra.</p>
<p>🔔 Si ja no teniu accés al correu electrònic associat al vostre usuari del campus, contacteu amb nosaltres a
<a href='mailto:secretaria@prisma.cat' style='font-weight: bold; text-decoration: none;
color: ".$this->colors_destacats["msgDestacatCorreu1"]."'>secretaria@prisma.cat</a> i us ajudarem a recuperar-lo.</p>

<p style='font-size:18px; font-weight:bold;'>📅 Recordatori important!</p>
".$recordatori."
<p>Fins ben aviat!</p>
<p>Pablo Martori</p>
<p>Secretari Pedagògic</p>
";

?>
