<?php
require_once __DIR__ . '/IntranetLegacyDatabaseConfig.php';
require_once __DIR__ . '/IntranetMysqliConnection.php';
/**
* @class ConnexioMoodle
* @brief Contó tota la informació relacionada amb la connexió a la base de dades Intranet
*/
class ConnexioMoodle {
   public $servidor; /**< string Nom de la maquina on es troba la BD, generalment es localhost */
   public $nomBD; /**< string Nom de la BD  */
   public $nomUsuari; /**< string Nom del usuari autoritzat a entrar a la BD  */
   public $port;
   public $password; /**< string Contrasenyaa de l'usuari */
   private bool $studentRead;
   public $numRows; /**< string Numero files de la consulta */

   public $connexio; /**< string La connexio a la base de dades. Ex: $connexio = mysqli_connect('localhost',$usuari,$pw,$bbdd);  */
   public $sentencia; /**< string La consultat a la base de dades. Ex: $result_dates = mysqli_query ($connexio, "SELECT XXX");  */

   /*********************************** FUNCIONS CONSTRUCTORS /***********************************/
   /*
   * @brief Constructor de la classe
   * @return Connexió de la base de dades.
   */
   public function __construct(bool $studentRead = false)
   {
      $this->studentRead=$studentRead;
      if ($studentRead) require_once __DIR__.'/IntranetConsultaInformacioFields.php';
      ['host'=>$servidor,'name'=>$bbdd,'user'=>$usuari,'password'=>$pw,'port'=>$port] = IntranetLegacyDatabaseConfig::read('MOODLE',$studentRead);
      $this->port=$port;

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
      $this->desconectarBD();
      $this->connexio = IntranetMysqliConnection::open($this->servidor, $this->nomUsuari, $this->password, $this->nomBD, $this->port, 'utf8mb4');
      if ($this->studentRead) {
         try { IntranetMysqliConnection::requireReadOnly($this->connexio,$this->nomBD); }
         catch (Throwable $error) {
            $this->desconectarBD();
            throw $error;
         }
      }

   }

   /*
   * @brief Fer una consulta a la base de dades
   * @param $sentenciaSQL Consulta SQL que es vol fer a la base de dades.
   * @return Realitza la consulta a la base de dades.
   */
   function consultarBD($sentenciaSQL)
   {
      if ($this->studentRead && !in_array($sentenciaSQL, [
         IntranetConsultaInformacioFields::MOODLE_COURSE_SQL,
         IntranetConsultaInformacioFields::MOODLE_USER_SQL,
         IntranetConsultaInformacioFields::MOODLE_MEMBERSHIP_SQL,
      ],true)) throw new RuntimeException('INTRA_MOODLE_STUDENT_READ_QUERY',403);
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
      if ($this->studentRead && !in_array($sentenciaSQL, [
         IntranetConsultaInformacioFields::MOODLE_COURSE_SQL,
         IntranetConsultaInformacioFields::MOODLE_USER_SQL,
         IntranetConsultaInformacioFields::MOODLE_MEMBERSHIP_SQL,
      ],true)) throw new RuntimeException('INTRA_MOODLE_STUDENT_READ_QUERY',403);
      $this->sentencia =$this->connexio->prepare($sentenciaSQL);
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

   /*
   * @brief Tanca la sessió de la base de dades
   * @return Tanca la sessió de la base de dades
   */
   function closeStmt()
   {
      if ($this->sentencia) {
         $statement = $this->sentencia;
         $this->sentencia = null;
         $statement->close();
      }
   }

   /*
   * @brief Desconnexió de la base de dades
   * @return Es desconnecta la connexió a la BD.
   */
   function desconectarBD()
   {
      $this->sentencia = null;
      if ($this->connexio) {
         $connection = $this->connexio;
         $this->connexio = null;
         $connection->close();
      }
   }
}
?>
