<?php
/**
* @class ConnexioWeb
* @brief Contó tota la informació relacionada amb la connexió a la base de dades Intranet
*/
class ConnexioWeb {
   public $servidor; /**< string Nom de la maquina on es troba la BD, generalment es localhost */
   public $nomBD; /**< string Nom de la BD  */
   public $nomUsuari; /**< string Nom del usuari autoritzat a entrar a la BD  */
   public $password; /**< string Contrasenyaa de l'usuari */
   public $numRows; /**< string Numero files de la consulta */

   public $connexio; /**< string La connexio a la base de dades. Ex: $connexio = mysqli_connect('localhost',$usuari,$pw,$bbdd);  */
   public $sentencia; /**< string La consultat a la base de dades. Ex: $result_dates = mysqli_query ($connexio, "SELECT XXX");  */
   private $idpagLockHeld = false;

   /*********************************** FUNCIONS CONSTRUCTORS /***********************************/
   /*
   * @brief Constructor de la classe
   * @return Connexió de la base de dades.
   */
   public function __construct()
   {
      include('parametres-connexio-web.php'); //Fitxer que conté el user, password, server, dbname

      $this->servidor=$servidor;
      $this->nomBD=$bbdd;
      $this->nomUsuari=$usuari;
      $this->password=$pw;
      $this->numRows=0;
   }

   /*
   * @brief Connexió a la base de dades
   * @return S'ha connectat a la base de dades.
   */
   public function connectarBD()
   {
      /* Obrim la connexió */
      $this->connexio = new mysqli($this->servidor,$this->nomUsuari,$this->password, $this->nomBD);

      /* Comprovem la connexió */
      if (mysqli_connect_errno()) {
         throw new Exception("No es pot connectar: " . mysqli_connect_error());
      }

      $this->connexio->set_charset("utf8");
   }

   /*
   * @brief Fer una consulta a la base de dades
   * @param $sentenciaSQL Consulta SQL que es vol fer a la base de dades.
   * @return Realitza la consulta a la base de dades.
   */
   function consultarBD($sentenciaSQL)
   {
      $this->sentencia =$this->connexio->prepare($sentenciaSQL);
      return $this->sentencia;
   }

   /*
   * @brief Fer una consulta a la base de dades
   * @param $sentenciaSQL Consulta SQL que es vol fer a la base de dades.
   * @return Realitza la consulta a la base de dades.
   */
   function prepare($sentenciaSQL)
   {
      $this->sentencia = $this->connexio->prepare($sentenciaSQL);
      return $this->sentencia;
   }

   /*
   * @brief Torna el id de l'ultim registre inserit
   * @return Retorna el id de l'ultim registre inserit.
   */
   function lastInsertId()
   {
      return $this->connexio->insert_id;
   }

   /**
   * Reserva durable d'IDPAG a la mateixa BD WEB que utilitza l'allocator public.
   * Cal aplicar la migracio idpag_sequence ABANS de desplegar aquest fitxer.
   * El lock s'allibera abans de retornar, de manera que SMTP i INSERT no el retenen.
   */
   function reserveIdPag($timeoutSeconds = 10)
   {
      if (!isset($this->connexio) || !($this->connexio instanceof mysqli)) {
         throw new Exception('Cal connectar la BD WEB abans de reservar IDPAG');
      }
      // El comptador ha de confirmar la reserva independentment dels INSERT.
      if (!$this->connexio->get_autocommit()) {
         throw new Exception('Reserva IDPAG requereix autocommit WEB actiu');
      }
      $lockName = 'prisma_inscripcions_idpag_allocator';
      $stmt = $this->connexio->prepare('SELECT GET_LOCK(?, ?)');
      if (!$stmt) {
         throw new Exception('No es pot preparar el lock IDPAG');
      }
      try {
         $stmt->bind_param('si', $lockName, $timeoutSeconds);
         $stmt->execute();
         $stmt->bind_result($acquired);
         $stmt->fetch();
      } finally {
         $stmt->close();
      }
      if ((int) $acquired !== 1) {
         throw new Exception('No s\'ha pogut obtenir el lock IDPAG');
      }
      $this->idpagLockHeld = true;
      try {
         $sql = 'UPDATE idpag_sequence SET LAST_IDPAG = LAST_INSERT_ID(' .
            'GREATEST(LAST_IDPAG, (SELECT COALESCE(MAX(IDPAG), 0) FROM inscripcions)) + 1) ' .
            'WHERE ID = 1';
         if (!$this->connexio->query($sql) || $this->connexio->affected_rows !== 1) {
            throw new Exception('Falta idpag_sequence o no s\'ha pogut reservar IDPAG');
         }
         $result = $this->connexio->query('SELECT LAST_INSERT_ID() AS idpag');
         if (!$result) {
            throw new Exception('No es pot recuperar IDPAG reservat');
         }
         try {
            $row = $result->fetch_assoc();
         } finally {
            $result->free();
         }
         $nextIdPag = $row['idpag'] ?? null;
         if (!is_numeric($nextIdPag) || (int) $nextIdPag <= 0) {
            throw new Exception('IDPAG reservat no valid');
         }
         return (int) $nextIdPag;
      } finally {
         $this->releaseIdPag();
      }
   }

   /** Allibera el lock si aquesta connexio l'ha adquirit. */
   function releaseIdPag()
   {
      if (!$this->idpagLockHeld || !isset($this->connexio) || !($this->connexio instanceof mysqli)) {
         return;
      }
      $lockName = 'prisma_inscripcions_idpag_allocator';
      $stmt = $this->connexio->prepare('SELECT RELEASE_LOCK(?)');
      if ($stmt) {
         try {
            $stmt->bind_param('s', $lockName);
            $stmt->execute();
         } finally {
            $stmt->close();
         }
      }
      $this->idpagLockHeld = false;
   }

   /**
   * @brief Obté el nombre de files afectades en l'última operació MySQL
   * @return Un enter més gran que zero indica el nombre de files afectades o recuperades.
   * El zero indica que no hi ha registres en una actualització amb una sentència UPDATE,
   * que no hi ha files que compleixin la clàusula WHERE de la sentència o que cap
   * consulta ha estat executada encara. -1 indica que la consulta ha retornat un error.
   * Un enter més gran que zero indica el nombre de files afectades o recuperades.
   * El zero indica que no hi ha registres en una actualització amb una sentència UPDATE,
   * que no hi ha files que compleixin la clàusula WHERE de la sentència o que cap consulta
   * ha estat executada encara. -1 indica que la consulta ha retornat un error.
   */
   function affectedRows() {
       return $this->connexio->affected_rows;
   }

   /*
   * @brief Tanca la sessió de la base de dades
   * @return Tanca la sessió de la base de dades
   */
   function closeStmt()
   {
      $this->sentencia->close();
   }

   /*
   * @brief Desconnexió de la base de dades
   * @return Es desconnecta la connexió a la BD.
   */
   function desconectarBD()
   {
      $this->releaseIdPag();
      $this->connexio->close();
   }
}
?>
