<?php
// api/empresa.php
require_once 'config.php';
require_once 'database.php';

if (basename($_SERVER['SCRIPT_FILENAME']) === 'empresa.php' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $db = new Database();

        // Busca primeira empresa (assumindo que só há uma)
        $sql = "SELECT TOP 1
                    Cnpj as cnpj,
                    I_Municipal as inscricao_municipal,
                    Rasao_Social as razao_social,
                    Fantasia as fantasia
                FROM dbo.Empresa";

        $stmt = $db->query($sql);
        $empresa = $db->fetchOne($stmt);

        if ($empresa) {

            // Remove formatação do CNPJ (08.226.449/0001-84 -> 08226449000184)
            if (isset($empresa['cnpj'])) {
                $empresa['cnpj'] = preg_replace('/[^0-9]/', '', $empresa['cnpj']);
            }

            jsonResponse([
                'success' => true,
                'empresa' => $empresa
            ]);
        } else {
            jsonResponse([
                'success' => false,
                'message' => 'Nenhuma empresa cadastrada'
            ]);
        }

    } catch (Exception $e) {
        jsonResponse([
            'success' => false,
            'message' => 'Erro ao buscar empresa: ' . $e->getMessage()
        ]);
    }
}
