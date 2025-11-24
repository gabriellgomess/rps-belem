<?php
// api/database.php

require_once 'config.php';

class Database {
    private $conn;
    
    public function __construct() {
        $this->connect();
    }
    
    private function connect() {
        try {
            // 🔴 AQUI: usar servidor + instância, igual no teste que funciona
            $serverName = DB_SERVER;
            $database   = DB_DATABASE;

            // Opções base (iguais ao script de teste)
            $baseOptions = [
                "Database" => $database,
                "CharacterSet" => "UTF-8",
                "Encrypt" => false,
                "TrustServerCertificate" => true,
            ];

            // Configura autenticação baseado na configuração
            if (defined('DB_USE_WINDOWS_AUTH') && DB_USE_WINDOWS_AUTH === true) {
                // Autenticação do Windows
                $connectionInfo = $baseOptions;
                logMessage("Conectando com Windows Authentication");
            } else {
                // Autenticação SQL Server
                $username = DB_USERNAME;
                $password = DB_PASSWORD;

                $connectionInfo = $baseOptions + [
                    "UID" => $username,
                    "PWD" => $password,
                ];

                logMessage("Conectando com SQL Server Authentication (user: {$username})");
            }

            $this->conn = sqlsrv_connect($serverName, $connectionInfo);

            if (!$this->conn) {
                $errors = sqlsrv_errors();
                logMessage("Erro ao conectar no banco: " . print_r($errors, true), 'ERROR');
                throw new Exception("Erro ao conectar no banco de dados");
            }

            logMessage("Conexão com banco estabelecida com sucesso ({$serverName} / {$database})");

        } catch (Exception $e) {
            logMessage("Exceção ao conectar: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    public function getConnection() {
        return $this->conn;
    }
    
    public function query($sql, $params = array()) {
        try {
            $stmt = sqlsrv_query($this->conn, $sql, $params);

            if ($stmt === false) {
                $errors = sqlsrv_errors();
                logMessage("Erro na query: " . print_r($errors, true), 'ERROR');
                logMessage("SQL: {$sql}", 'ERROR');
                logMessage("Params: " . print_r($params, true), 'ERROR');

                $errorMsg = "Erro ao executar query";
                if (!empty($errors)) {
                    $errorDetails = [];
                    foreach ($errors as $error) {
                        $errorDetails[] = "[{$error['code']}] {$error['message']}";
                    }
                    $errorMsg .= ": " . implode("; ", $errorDetails);
                }

                throw new Exception($errorMsg);
            }

            return $stmt;

        } catch (Exception $e) {
            logMessage("Exceção na query: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    public function fetchAll($stmt) {
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        return $results;
    }
    
    public function fetchOne($stmt) {
        return sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
    }
    
    public function __destruct() {
        if ($this->conn) {
            sqlsrv_close($this->conn);
        }
    }
}
