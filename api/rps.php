<?php
// api/rps.php

require_once 'database.php';

class RPS {
    private $db;
    
    public function __construct() {
        $this->db = new Database();
    }
    
    /**
     * Busca todos os RPS pendentes de transmissão
     */
    public function getPendentes($limite = 50, $offset = 0, $dataInicio = null, $dataFim = null) {
        try {
            // Garante que o limite e offset são inteiros
            $limite = (int)$limite;
            $offset = (int)$offset;

            // Usa ROW_NUMBER() para compatibilidade com SQL Server 2005+
            // (OFFSET/FETCH só funciona em SQL Server 2012+)
            $inicio = $offset + 1;
            $fim = $offset + $limite;

            // Monta condição WHERE com filtros de data
            $whereConditions = "(Situacao = 'N' OR Situacao IS NULL)";
            $params = array();

            if ($dataInicio) {
                // Converte para formato YYYY-MM-DD 00:00:00 compatível com SQL Server antigo
                $dataInicioFormatada = date('Y-m-d', strtotime($dataInicio)) . ' 00:00:00';
                $whereConditions .= " AND CONVERT(VARCHAR(10), Data, 120) >= CONVERT(VARCHAR(10), ?, 120)";
                $params[] = $dataInicioFormatada;
            }

            if ($dataFim) {
                // Converte para formato YYYY-MM-DD 23:59:59 para incluir o dia inteiro
                $dataFimFormatada = date('Y-m-d', strtotime($dataFim)) . ' 23:59:59';
                $whereConditions .= " AND CONVERT(VARCHAR(10), Data, 120) <= CONVERT(VARCHAR(10), ?, 120)";
                $params[] = $dataFimFormatada;
            }

            $sql = "SELECT * FROM (
                        SELECT
                            ROW_NUMBER() OVER (ORDER BY Numero DESC) AS RowNum,
                            Numero,
                            Serie,
                            Data,
                            CodigoAtividade,
                            TipoRecolhimento,
                            Descricao,
                            Valor,
                            Aliquota,
                            Imposto,
                            P_Pis,
                            V_Pis,
                            P_Confins,
                            V_Confins,
                            P_INSS,
                            V_INSS,
                            P_IR,
                            V_IR,
                            P_CSLL,
                            V_CSLL,
                            Lote,
                            NumeroNFe,
                            Verificacao,
                            DataEnvio,
                            Situacao,
                            M_Cancelamento
                        FROM dbo.RPS
                        WHERE {$whereConditions}
                    ) AS RPS_Paginado
                    WHERE RowNum BETWEEN {$inicio} AND {$fim}
                    ORDER BY Numero DESC";

            $stmt = $this->db->query($sql, $params);
            $results = $this->db->fetchAll($stmt);

            $filtroLog = $dataInicio || $dataFim
                ? " com filtro de data (" . ($dataInicio ?: 'início') . " até " . ($dataFim ?: 'hoje') . ")"
                : "";
            logMessage("Buscados " . count($results) . " RPS pendentes (offset: {$offset}, limite: {$limite}){$filtroLog}");

            return $results;

        } catch (Exception $e) {
            logMessage("Erro ao buscar RPS pendentes: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Conta total de RPS pendentes
     */
    public function contarPendentes($dataInicio = null, $dataFim = null) {
        try {
            $whereConditions = "(Situacao = 'N' OR Situacao IS NULL)";
            $params = array();

            if ($dataInicio) {
                // Converte para formato YYYY-MM-DD 00:00:00 compatível com SQL Server antigo
                $dataInicioFormatada = date('Y-m-d', strtotime($dataInicio)) . ' 00:00:00';
                $whereConditions .= " AND CONVERT(VARCHAR(10), Data, 120) >= CONVERT(VARCHAR(10), ?, 120)";
                $params[] = $dataInicioFormatada;
            }

            if ($dataFim) {
                // Converte para formato YYYY-MM-DD 23:59:59 para incluir o dia inteiro
                $dataFimFormatada = date('Y-m-d', strtotime($dataFim)) . ' 23:59:59';
                $whereConditions .= " AND CONVERT(VARCHAR(10), Data, 120) <= CONVERT(VARCHAR(10), ?, 120)";
                $params[] = $dataFimFormatada;
            }

            $sql = "SELECT COUNT(*) as total
                    FROM dbo.RPS
                    WHERE {$whereConditions}";

            $stmt = $this->db->query($sql, $params);
            $result = $this->db->fetchOne($stmt);

            $total = $result['total'] ?? 0;
            logMessage("Total de RPS pendentes: {$total}");

            return $total;

        } catch (Exception $e) {
            logMessage("Erro ao contar RPS pendentes: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * Busca RPS por número
     */
    public function getByNumero($numero, $serie = 'NF') {
        try {
            $sql = "SELECT * FROM dbo.RPS 
                    WHERE Numero = ? AND Serie = ?";
            
            $stmt = $this->db->query($sql, array($numero, $serie));
            $result = $this->db->fetchOne($stmt);
            
            if ($result) {
                logMessage("RPS #{$numero} encontrado");
            }
            
            return $result;
            
        } catch (Exception $e) {
            logMessage("Erro ao buscar RPS #{$numero}: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * Atualiza RPS com dados da NFS-e gerada
     */
    public function atualizarRpsComNfse($numeroRps, $serieRps, $numeroNfse, $codigoVerificacao, $dataEmissao) {
        try {
            $sql = "UPDATE dbo.RPS
                    SET NumeroNFe = ?,
                        Verificacao = ?,
                        DataEnvio = ?,
                        Situacao = 'S'
                    WHERE Numero = ? AND Serie = ?";
            
            // Formata data para SQL Server (Y-m-d H:i:s)
            // A data vem do XML geralmente como YYYY-MM-DDTHH:MM:SS
            $dataSql = date('Y-m-d H:i:s', strtotime($dataEmissao));

            $params = array(
                $numeroNfse,
                $codigoVerificacao,
                $dataSql,
                $numeroRps,
                $serieRps
            );
            
            $this->db->query($sql, $params);
            logMessage("RPS {$numeroRps}/{$serieRps} atualizado com NFS-e {$numeroNfse}");
            
            return true;
        } catch (Exception $e) {
            logMessage("Erro ao atualizar RPS {$numeroRps}: " . $e->getMessage(), 'ERROR');
            // Não lança exceção para não interromper o fluxo principal
            return false;
        }
    }
    
    /**
     * Atualiza situação do RPS após transmissão
     */
    public function atualizarSituacao($numero, $serie, $situacao, $numeroNFe = null, $verificacao = null, $dataEnvio = null) {
        try {
            $sql = "UPDATE dbo.RPS
                    SET Situacao = ?,
                        NumeroNFe = ?,
                        Verificacao = ?,
                        DataEnvio = ?
                    WHERE Numero = ? AND Serie = ?";

            // Formata data para SQL Server (ISO 8601: YYYY-MM-DDTHH:MM:SS)
            $dataFormatada = $dataEnvio;
            if (!$dataFormatada) {
                $dataFormatada = date('Y-m-d\TH:i:s');
            } elseif (!strpos($dataFormatada, 'T')) {
                // Converte Y-m-d H:i:s para Y-m-d\TH:i:s
                $dataFormatada = str_replace(' ', 'T', $dataFormatada);
            }

            $params = array(
                $situacao,
                $numeroNFe,
                $verificacao,
                $dataFormatada,
                $numero,
                $serie
            );

            $this->db->query($sql, $params);

            logMessage("RPS #{$numero} atualizado - Situação: {$situacao}");

            return true;

        } catch (Exception $e) {
            logMessage("Erro ao atualizar RPS #{$numero}: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * Busca estatísticas dos RPS
     */
    public function getEstatisticas() {
        try {
            $sql = "SELECT 
                        COUNT(*) as total,
                        SUM(CASE WHEN Situacao = 'N' OR Situacao IS NULL THEN 1 ELSE 0 END) as pendentes,
                        SUM(CASE WHEN Situacao = 'S' THEN 1 ELSE 0 END) as transmitidos,
                        SUM(CASE WHEN M_Cancelamento IS NOT NULL THEN 1 ELSE 0 END) as cancelados,
                        SUM(Valor) as valor_total,
                        SUM(Imposto) as imposto_total
                    FROM dbo.RPS";
            
            $stmt = $this->db->query($sql);
            $result = $this->db->fetchOne($stmt);
            
            return $result;
            
        } catch (Exception $e) {
            logMessage("Erro ao buscar estatísticas: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
}

// Endpoint da API - só executa se for chamado diretamente
if (basename($_SERVER['SCRIPT_FILENAME']) === 'rps.php' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $rps = new RPS();
        $action = $_GET['action'] ?? 'pendentes';

        switch ($action) {
            case 'pendentes':
                $limite = $_GET['limite'] ?? 50;
                $offset = $_GET['offset'] ?? 0;
                $dataInicio = $_GET['data_inicio'] ?? null;
                $dataFim = $_GET['data_fim'] ?? null;
                $data = $rps->getPendentes($limite, $offset, $dataInicio, $dataFim);
                $total = $rps->contarPendentes($dataInicio, $dataFim);
                jsonResponse([
                    'success' => true,
                    'data' => $data,
                    'pagination' => [
                        'total' => $total,
                        'limite' => (int)$limite,
                        'offset' => (int)$offset,
                        'total_paginas' => ceil($total / $limite)
                    ]
                ]);
                break;

            case 'buscar':
                $numero = $_GET['numero'] ?? null;
                $serie = $_GET['serie'] ?? 'NF';
                if (!$numero) {
                    jsonResponse(['success' => false, 'message' => 'Número do RPS não informado'], 400);
                }
                $data = $rps->getByNumero($numero, $serie);
                jsonResponse(['success' => true, 'data' => $data]);
                break;

            case 'estatisticas':
                $data = $rps->getEstatisticas();
                jsonResponse(['success' => true, 'data' => $data]);
                break;

            default:
                jsonResponse(['success' => false, 'message' => 'Ação inválida'], 400);
        }

    } catch (Exception $e) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
    }
}
?>