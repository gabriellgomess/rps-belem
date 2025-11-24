<?php
// api/config.php

// Configurações do Banco de Dados SQL Server
define('DB_SERVER', '192.168.0.101'); // Nome do servidor
define('DB_INSTANCE', 'SQLEXPRESS');   // Instância
define('DB_DATABASE', 'Prive'); // Nome do banco

// Escolha o tipo de autenticação:
// true = Windows Authentication (usa credenciais do Windows, não precisa senha)
// false = SQL Server Authentication (precisa de usuário e senha)
define('DB_USE_WINDOWS_AUTH', false);

// Credenciais SQL Server (usado apenas se DB_USE_WINDOWS_AUTH = false)
define('DB_USERNAME', 'sa'); // Usuário
define('DB_PASSWORD', 'sql'); // Senha

// Configurações da API Cloud
define('API_CLOUD_URL', 'https://seu-dominio.com/api');
define('API_CLOUD_TOKEN', 'seu_token_api_aqui');

// Configurações NFS-e Belém
define('NFSE_AMBIENTE', 'producao'); // 'homologacao' ou 'producao'
define('NFSE_URL_HOMOLOGACAO', 'https://sefin-hml.belem.pa.gov.br/notafiscal-abrasfv203-ws/NotaFiscalSoap');
define('NFSE_URL_PRODUCAO', 'https://notafiscal.belem.pa.gov.br/notafiscal-abrasfv203-ws/NotaFiscalSoap');

// Configurações de Certificado Digital
define('CERT_PATH', __DIR__ . '/../certificates/');
define('CERT_FILE', 'certificado.pfx'); // Nome do arquivo .pfx
define('CERT_PASSWORD', '123456'); // Senha do certificado

// Configurações de Pastas
define('XML_PATH', __DIR__ . '/../xml/');
define('LOG_PATH', __DIR__ . '/../logs/');

// Configurações Gerais
define('TIMEZONE', 'America/Belem');
date_default_timezone_set(TIMEZONE);

// Headers CORS (para permitir requisições AJAX)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

// Função auxiliar para logs
function logMessage($message, $type = 'INFO') {
    $logFile = LOG_PATH . date('Y-m-d') . '.log';
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] [$type] $message" . PHP_EOL;
    file_put_contents($logFile, $logEntry, FILE_APPEND);
}

// Função para retornar JSON
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}
?>