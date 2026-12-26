<?php
require_once dirname(__DIR__).'/app/TransitionalLegacyWriterGuard.php';
require_once dirname(__DIR__).'/app/IntranetLegacyDatabaseConfig.php';
require_once dirname(__DIR__).'/app/IntranetMysqliConnection.php';
/**
* @class ConnexioWeb
* @brief Contó tota la informació relacionada amb la connexió a la base de dades Intranet
*/
class ConnexioWeb {
   public $servidor; /**< string Nom de la maquina on es troba la BD, generalment es localhost */
   public $nomBD; /**< string Nom de la BD  */
   public $nomUsuari; /**< string Nom del usuari autoritzat a entrar a la BD  */
   public $port;
   public $password; /**< string Contrasenyaa de l'usuari */
   public $numRows; /**< string Numero files de la consulta */

   public $connexio; /**< string La connexio a la base de dades. Ex: $connexio = mysqli_connect('localhost',$usuari,$pw,$bbdd);  */
   public $sentencia; /**< string La consultat a la base de dades. Ex: $result_dates = mysqli_query ($connexio, "SELECT XXX");  */

   private static function assertLegacyAvailable()
   {
      if (TransitionalLegacyWriterGuard::requested()) {
         throw new RuntimeException('Legacy IDPAG connector unavailable under the shared writer fence',503);
      }
   }

   /*********************************** FUNCIONS CONSTRUCTORS /***********************************/
   /*
   * @brief Constructor de la classe
   * @return Connexió de la base de dades.
   */
   public function __construct()
   {
      self::assertLegacyAvailable();
      ['host'=>$servidor,'name'=>$bbdd,'user'=>$usuari,'password'=>$pw,'port'=>$port] = IntranetLegacyDatabaseConfig::read('WEB');
      $this->port = $port;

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
      self::assertLegacyAvailable();
      /* Obrim la connexió */
      $this->desconectarBD();
      $this->connexio = IntranetMysqliConnection::open($this->servidor, $this->nomUsuari, $this->password, $this->nomBD, $this->port, 'utf8');
   }

   /*
   * @brief Fer una consulta a la base de dades
   * @param $sentenciaSQL Consulta SQL que es vol fer a la base de dades.
   * @return Realitza la consulta a la base de dades.
   */
   function consultarBD($sentenciaSQL)
   {
      self::assertLegacyAvailable();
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
      self::assertLegacyAvailable();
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
   * Reserva independent de transaccions de la inscripcio (connexio dedicada).
   * WEB i INTRANET comparteixen l'UNICA taula WEB idpag_sequence.
   */
   function reserveIdPag($timeoutSeconds = 10)
   {
      self::assertLegacyAvailable();
      $db = IntranetMysqliConnection::open($this->servidor, $this->nomUsuari, $this->password, $this->nomBD, $this->port, 'utf8mb4');
      $lockHeld = false;
      try {
         $lockName = 'prisma_inscripcions_idpag_allocator';
         $stmt = $db->prepare('SELECT GET_LOCK(?, ?)');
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
         $lockHeld = true;
         // Autocommit per defecte: l'increment persisteix abans dels altres INSERT.
         if (!$db->query(
            'UPDATE idpag_sequence SET LAST_IDPAG = LAST_INSERT_ID(LAST_IDPAG + 1) WHERE ID = 1'
         ) || $db->affected_rows !== 1) {
            throw new Exception('Falta idpag_sequence o no s\'ha pogut reservar IDPAG');
         }
         $result = $db->query('SELECT LAST_INSERT_ID() AS idpag');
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
         if ($lockHeld) {
            // El tancament de la connexio tambe allibera locks de sessio.
            $unlock = $db->prepare('SELECT RELEASE_LOCK(?)');
            if ($unlock) {
               try {
                  $unlock->bind_param('s', $lockName);
                  $unlock->execute();
               } finally {
                  $unlock->close();
               }
            }
         }
         $db->close();
      }
   }

   /** Compatibilitat amb Intranet.php antic: la reserva ja s'ha alliberat. */
   function releaseIdPag()
   {
      // NO-OP: cap lock d'IDPAG no queda a la connexio de negoci.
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
      if ($this->sentencia) { $statement = $this->sentencia; $this->sentencia = null; $statement->close(); }
   }

   /*
   * @brief Desconnexió de la base de dades
   * @return Es desconnecta la connexió a la BD.
   */
   function desconectarBD()
   {
      $this->releaseIdPag();
      $this->sentencia = null;
      if ($this->connexio) { $connection = $this->connexio; $this->connexio = null; $connection->close(); }
   }
}
?>
