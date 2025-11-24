<?php
// api/process-nfse.php

require_once 'config.php';
require_once 'rps.php';
require_once 'xml-generator.php';
require_once 'signature.php';
require_once 'soap-client.php';

class ProcessadorNFSe {
    
    private $rpsService;
    private $xmlGenerator;
    private $signature;
    private $soapClient;
    
    public function __construct() {
        $this->rpsService = new RPS();
        $this->xmlGenerator = new XMLGenerator();
        $this->signature = new XMLSignature();
        $this->soapClient = new NfseSOAPClient();
    }
    
    /**
     * Processa e envia lote de RPS
     */
    public function processarLote($prestador, $limite = 50, $sincrono = false) {
        try {
            logMessage("=== INICIANDO PROCESSAMENTO DE LOTE ===");
            
            // 1. Busca RPS pendentes
            logMessage("1. Buscando RPS pendentes (limite: {$limite})");
            $rpsPendentes = $this->rpsService->getPendentes($limite);
            
            if (empty($rpsPendentes)) {
                return [
                    'success' => false,
                    'message' => 'Nenhum RPS pendente encontrado'
                ];
            }
            
            logMessage("   Encontrados " . count($rpsPendentes) . " RPS pendentes");
            
            // 2. Gera número do lote
            $numeroLote = time();
            logMessage("2. Número do lote gerado: {$numeroLote}");
            
            // 3. Gera XML (usa método diferente para síncrono vs assíncrono)
            logMessage("3. Gerando XML do lote (Modo: " . ($sincrono ? 'SÍNCRONO' : 'ASSÍNCRONO') . ")");
            if ($sincrono) {
                $xmlResult = $this->xmlGenerator->gerarLoteRPSSincrono($rpsPendentes, $numeroLote, $prestador);
            } else {
                $xmlResult = $this->xmlGenerator->gerarLoteRPS($rpsPendentes, $numeroLote, $prestador);
            }
            logMessage("   XML gerado: {$xmlResult['filename']}");
            
            // 4. Assina XML
            logMessage("4. Assinando XML");
            $xmlAssinado = $this->signature->assinarLoteRPS($xmlResult['xml']);
            
            // Salva XML assinado
            $xmlAssinadoFile = str_replace('.xml', '_assinado.xml', $xmlResult['filename']);
            file_put_contents(XML_PATH . $xmlAssinadoFile, $xmlAssinado);
            logMessage("   XML assinado: {$xmlAssinadoFile}");
            
            // 5. Envia para prefeitura
            logMessage("5. Enviando para prefeitura (Modo: " . ($sincrono ? 'SÍNCRONO' : 'ASSÍNCRONO') . ")");
            
            if ($sincrono) {
                $resultado = $this->soapClient->recepcionarLoteRpsSincrono($xmlAssinado);
            } else {
                $resultado = $this->soapClient->recepcionarLoteRps($xmlAssinado);
            }
            
            logMessage("   Protocolo recebido: " . ($resultado['protocolo'] ?? 'N/A'));
            
            // 6. Atualiza situação dos RPS
            if (!empty($resultado['protocolo'])) {
                logMessage("6. Atualizando situação dos RPS");
                foreach ($rpsPendentes as $rps) {
                    $this->rpsService->atualizarSituacao(
                        $rps['Numero'],
                        $rps['Serie'],
                        'A', // Aguardando processamento
                        null,
                        null,
                        date('Y-m-d\TH:i:s')
                    );
                }
            }
            
            logMessage("=== PROCESSAMENTO CONCLUÍDO ===\n");
            
            return [
                'success' => true,
                'numero_lote' => $numeroLote,
                'quantidade_rps' => count($rpsPendentes),
                'protocolo' => $resultado['protocolo'] ?? null,
                'xml_arquivo' => $xmlAssinadoFile,
                'resultado' => $resultado
            ];
            
        } catch (Exception $e) {
            logMessage("ERRO no processamento: " . $e->getMessage(), 'ERROR');
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Consulta resultado de lote processado
     */
    public function consultarLote($protocolo, $prestador) {
        try {
            logMessage("Consultando lote - Protocolo: {$protocolo}");
            
            $resultado = $this->soapClient->consultarLoteRps(
                $protocolo,
                $prestador['cnpj'],
                $prestador['inscricao_municipal'] ?? ''
            );
            
            // Se processado com sucesso, atualiza RPS com números das NFS-e
            if (!empty($resultado['tem_nfse'])) {
                $this->atualizarRpsComNfse($resultado['xml_resposta']);
            }
            
            return [
                'success' => true,
                'data' => $resultado
            ];
            
        } catch (Exception $e) {
            logMessage("Erro ao consultar lote: " . $e->getMessage(), 'ERROR');
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Atualiza RPS com dados da NFS-e gerada
     */
    private function atualizarRpsComNfse($xmlResposta) {
        try {
            $dom = new DOMDocument();
            $dom->loadXML($xmlResposta);
            
            $nfseNodes = $dom->getElementsByTagName('CompNfse');
            
            foreach ($nfseNodes as $nfseNode) {
                // Extrai dados da NFS-e
                $numeroNfse = $nfseNode->getElementsByTagName('Numero')->item(0)->nodeValue ?? null;
                $codigoVerificacao = $nfseNode->getElementsByTagName('CodigoVerificacao')->item(0)->nodeValue ?? null;
                
                // Extrai dados do RPS
                $rpsNode = $nfseNode->getElementsByTagName('IdentificacaoRps')->item(0);
                if ($rpsNode) {
                    $numeroRps = $rpsNode->getElementsByTagName('Numero')->item(0)->nodeValue ?? null;
                    $serieRps = $rpsNode->getElementsByTagName('Serie')->item(0)->nodeValue ?? null;
                    
                    if ($numeroRps && $numeroNfse) {
                        $this->rpsService->atualizarSituacao(
                            $numeroRps,
                            $serieRps,
                            'T', // Transmitido
                            $numeroNfse,
                            $codigoVerificacao,
                            date('Y-m-d\TH:i:s')
                        );

                        logMessage("RPS #{$numeroRps} atualizado com NFS-e #{$numeroNfse}");
                    }
                }
            }
            
        } catch (Exception $e) {
            logMessage("Erro ao atualizar RPS com NFS-e: " . $e->getMessage(), 'ERROR');
        }
    }
}

// Endpoint da API
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $action = $input['action'] ?? '';
        
        $processador = new ProcessadorNFSe();
        
        switch ($action) {
            case 'processar_lote':
                $resultado = $processador->processarLote(
                    $input['prestador'],
                    $input['limite'] ?? 50,
                    $input['sincrono'] ?? false
                );
                jsonResponse($resultado);
                break;
                
            case 'consultar_lote':
                $resultado = $processador->consultarLote(
                    $input['protocolo'],
                    $input['prestador']
                );
                jsonResponse($resultado);
                break;
                
            default:
                jsonResponse(['success' => false, 'message' => 'Ação inválida'], 400);
        }
        
    } catch (Exception $e) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
    }
}
?>