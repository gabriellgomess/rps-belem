<?php
// api/xml-generator.php

require_once 'config.php';

class XMLGenerator {
    
    private $versao = '2.03';
    
    /**
     * Gera XML de Lote de RPS (para envio assíncrono)
     */
    public function gerarLoteRPS($rpsArray, $numeroLote, $prestador) {
        return $this->gerarLoteRPSInterno($rpsArray, $numeroLote, $prestador, false);
    }
    
    /**
     * Gera XML de Lote de RPS (para envio síncrono)
     */
    public function gerarLoteRPSSincrono($rpsArray, $numeroLote, $prestador) {
        return $this->gerarLoteRPSInterno($rpsArray, $numeroLote, $prestador, true);
    }
    
    /**
     * Gera XML de Lote de RPS (método interno)
     */
    private function gerarLoteRPSInterno($rpsArray, $numeroLote, $prestador, $sincrono = false) {
        try {
            $xml = new DOMDocument('1.0', 'UTF-8');
            $xml->formatOutput = true;
            
            // Define o elemento raiz baseado no tipo de envio
            if ($sincrono) {
                // Para síncrono: EnviarLoteRpsSincronoEnvio (sem namespace)
                $enviarLoteRpsEnvio = $xml->createElement('EnviarLoteRpsSincronoEnvio');
            } else {
                // Para assíncrono: EnviarLoteRpsEnvio (sem namespace)
                $enviarLoteRpsEnvio = $xml->createElement('EnviarLoteRpsEnvio');
            }
            $xml->appendChild($enviarLoteRpsEnvio);
            
            // LoteRps - Id será usado na assinatura
            $loteRps = $xml->createElement('LoteRps');
            $loteRps->setAttribute('Id', 'lote' . $numeroLote);
            $loteRps->setAttribute('versao', $this->versao);
            $enviarLoteRpsEnvio->appendChild($loteRps);
            
            // NumeroLote
            $loteRps->appendChild($xml->createElement('NumeroLote', $numeroLote));
            
            // CpfCnpj diretamente no LoteRps (conforme modelo)
            $cpfCnpj = $xml->createElement('CpfCnpj');
            $cpfCnpj->appendChild($xml->createElement('Cnpj', $prestador['cnpj']));
            $loteRps->appendChild($cpfCnpj);
            
            // InscricaoMunicipal diretamente no LoteRps (se informada)
            if (!empty($prestador['inscricao_municipal'])) {
                $loteRps->appendChild($xml->createElement('InscricaoMunicipal', $prestador['inscricao_municipal']));
            }
            
            // QuantidadeRps
            $loteRps->appendChild($xml->createElement('QuantidadeRps', count($rpsArray)));
            
            // ListaRps
            $listaRps = $xml->createElement('ListaRps');
            $loteRps->appendChild($listaRps);
            
            // Adiciona cada RPS
            foreach ($rpsArray as $rpsData) {
                $rps = $this->gerarRPS($xml, $rpsData, $prestador);
                $listaRps->appendChild($rps);
            }
            
            $xmlString = $xml->saveXML();
            
            // Salva XML no disco
            $filename = 'lote_' . $numeroLote . '_' . date('YmdHis') . '.xml';
            $filepath = XML_PATH . $filename;
            file_put_contents($filepath, $xmlString);
            
            logMessage("XML Lote #{$numeroLote} gerado: {$filename}");
            
            return [
                'xml' => $xmlString,
                'filename' => $filename,
                'filepath' => $filepath
            ];
            
        } catch (Exception $e) {
            logMessage("Erro ao gerar XML Lote: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * Gera RPS individual dentro do XML
     */
    private function gerarRPS($xml, $rpsData, $prestador) {
        // Rps (DeclaracaoPrestacaoServico)
        $rps = $xml->createElement('Rps');

        // InfDeclaracaoPrestacaoServico - Com Id vazio conforme modelo
        $infDeclaracao = $xml->createElement('InfDeclaracaoPrestacaoServico');
        $infDeclaracao->setAttribute('Id', '');
        $rps->appendChild($infDeclaracao);

        // Rps (Info do RPS) - Com Id vazio conforme modelo
        $rpsInfo = $xml->createElement('Rps');
        $rpsInfo->setAttribute('Id', '');
        $infDeclaracao->appendChild($rpsInfo);

        // IdentificacaoRps
        $identificacaoRps = $xml->createElement('IdentificacaoRps');
        $identificacaoRps->appendChild($xml->createElement('Numero', $rpsData['Numero']));
        $identificacaoRps->appendChild($xml->createElement('Serie', $rpsData['Serie']));
        
        // Mapeia TipoRecolhimento para Tipo RPS válido (1, 2 ou 3)
        // 1 = Recibo, 2 = Nota Fiscal Conjugada, 3 = Cupom
        $tipoRps = $rpsData['TipoRecolhimento'] ?? '1';
        // Se vier como 'A' ou outro valor inválido, converte para '1'
        if (!in_array($tipoRps, ['1', '2', '3'])) {
            $tipoRps = '1'; // Valor padrão: Recibo
        }
        $identificacaoRps->appendChild($xml->createElement('Tipo', $tipoRps));
        $rpsInfo->appendChild($identificacaoRps);
        
        // DataEmissao (usa data do RPS se disponível, senão usa data atual)
        $dataEmissao = date('Y-m-d');
        if (!empty($rpsData['Data'])) {
            if (is_object($rpsData['Data']) && method_exists($rpsData['Data'], 'format')) {
                $dataEmissao = $rpsData['Data']->format('Y-m-d');
            } elseif (is_string($rpsData['Data'])) {
                $dataEmissao = date('Y-m-d', strtotime($rpsData['Data']));
            }
        }
        $rpsInfo->appendChild($xml->createElement('DataEmissao', $dataEmissao));

        // Status
        $rpsInfo->appendChild($xml->createElement('Status', '1')); // 1 = Normal

        // Competencia (mesma data da emissão)
        $infDeclaracao->appendChild($xml->createElement('Competencia', $dataEmissao));
        
        // Servico
        $servico = $this->gerarServico($xml, $rpsData);
        $infDeclaracao->appendChild($servico);
        
        // Prestador
        $prestadorElement = $this->gerarPrestador($xml, $prestador);
        $infDeclaracao->appendChild($prestadorElement);
        
        // Tomador (se houver)
        if (!empty($rpsData['tomador'])) {
            $tomador = $this->gerarTomador($xml, $rpsData['tomador']);
            $infDeclaracao->appendChild($tomador);
        }
        
        // OptanteSimplesNacional
        $infDeclaracao->appendChild($xml->createElement('OptanteSimplesNacional', $prestador['optante_simples'] ?? '2'));

        // IncentivoFiscal
        $infDeclaracao->appendChild($xml->createElement('IncentivoFiscal', $prestador['incentivo_fiscal'] ?? '2'));

        // RegimeEspecialTributacao (se for Simples Nacional)
        if (isset($prestador['regime_especial']) && !empty($prestador['regime_especial'])) {
            $infDeclaracao->appendChild($xml->createElement('RegimeEspecialTributacao', $prestador['regime_especial']));
        }
        
        return $rps;
    }
    
    /**
     * Gera elemento Servico
     */
    private function gerarServico($xml, $rpsData) {
        $servico = $xml->createElement('Servico');

        // Valores
        $valores = $xml->createElement('Valores');
        $valores->appendChild($xml->createElement('ValorServicos', number_format($rpsData['Valor'], 2, '.', '')));

        if (!empty($rpsData['V_Pis']) && $rpsData['V_Pis'] > 0) {
            $valores->appendChild($xml->createElement('ValorPis', number_format($rpsData['V_Pis'], 2, '.', '')));
        }
        if (!empty($rpsData['V_Confins']) && $rpsData['V_Confins'] > 0) {
            $valores->appendChild($xml->createElement('ValorCofins', number_format($rpsData['V_Confins'], 2, '.', '')));
        }
        if (!empty($rpsData['V_INSS']) && $rpsData['V_INSS'] > 0) {
            $valores->appendChild($xml->createElement('ValorInss', number_format($rpsData['V_INSS'], 2, '.', '')));
        }
        if (!empty($rpsData['V_IR']) && $rpsData['V_IR'] > 0) {
            $valores->appendChild($xml->createElement('ValorIr', number_format($rpsData['V_IR'], 2, '.', '')));
        }
        if (!empty($rpsData['V_CSLL']) && $rpsData['V_CSLL'] > 0) {
            $valores->appendChild($xml->createElement('ValorCsll', number_format($rpsData['V_CSLL'], 2, '.', '')));
        }

        $servico->appendChild($valores);

        // IssRetido
        $servico->appendChild($xml->createElement('IssRetido', '2')); // 2 = Não retido

        // ItemListaServico (obrigatório - formato: 01.01, 02.03, etc)
        // Extrair dos primeiros 5 dígitos do CNAE
        $itemLista = !empty($rpsData['ItemListaServico'])
            ? $rpsData['ItemListaServico']
            : '01.01'; // Valor padrão se não informado
        $servico->appendChild($xml->createElement('ItemListaServico', $itemLista));

        // CodigoCnae (9 dígitos conforme modelo oficial)
        $codigoCnae = $rpsData['CodigoAtividade'] ?? '';
        // Remove formatação
        $codigoCnae = preg_replace('/\D/', '', $codigoCnae);
        // Completa com zeros à direita se necessário (mínimo 9 dígitos)
        if (!empty($codigoCnae) && strlen($codigoCnae) < 9) {
            $codigoCnae = str_pad($codigoCnae, 9, '0', STR_PAD_RIGHT);
        }
        if (empty($codigoCnae)) {
            $codigoCnae = '000000000'; // Valor padrão se não informado (9 zeros)
        }
        $servico->appendChild($xml->createElement('CodigoCnae', $codigoCnae));

        // Discriminacao
        $discriminacao = htmlspecialchars($rpsData['Descricao'], ENT_XML1, 'UTF-8');
        $servico->appendChild($xml->createElement('Discriminacao', $discriminacao));

        // CodigoMunicipio (Belém = 1501402)
        $servico->appendChild($xml->createElement('CodigoMunicipio', '1501402'));

        // ExigibilidadeISS
        $servico->appendChild($xml->createElement('ExigibilidadeISS', '1')); // 1 = Exigível

        // MunicipioIncidencia (obrigatório - Belém = 1501402)
        $servico->appendChild($xml->createElement('MunicipioIncidencia', '1501402'));

        return $servico;
    }
    
    /**
     * Gera elemento Prestador
     */
    private function gerarPrestador($xml, $prestador) {
        $prestadorElement = $xml->createElement('Prestador');
        
        $cpfCnpj = $xml->createElement('CpfCnpj');
        $cpfCnpj->appendChild($xml->createElement('Cnpj', $prestador['cnpj']));
        $prestadorElement->appendChild($cpfCnpj);
        
        if (!empty($prestador['inscricao_municipal'])) {
            $prestadorElement->appendChild($xml->createElement('InscricaoMunicipal', $prestador['inscricao_municipal']));
        }
        
        return $prestadorElement;
    }
    
    /**
     * Gera elemento Tomador
     */
    private function gerarTomador($xml, $tomador) {
        $tomadorElement = $xml->createElement('Tomador');
        
        $identificacao = $xml->createElement('IdentificacaoTomador');
        
        $cpfCnpj = $xml->createElement('CpfCnpj');
        if (strlen($tomador['cpf_cnpj']) == 11) {
            $cpfCnpj->appendChild($xml->createElement('Cpf', $tomador['cpf_cnpj']));
        } else {
            $cpfCnpj->appendChild($xml->createElement('Cnpj', $tomador['cpf_cnpj']));
        }
        $identificacao->appendChild($cpfCnpj);
        
        $tomadorElement->appendChild($identificacao);
        
        if (!empty($tomador['razao_social'])) {
            $tomadorElement->appendChild($xml->createElement('RazaoSocial', $tomador['razao_social']));
        }
        
        // Endereço (se houver)
        if (!empty($tomador['endereco'])) {
            $endereco = $this->gerarEndereco($xml, $tomador['endereco']);
            $tomadorElement->appendChild($endereco);
        }
        
        return $tomadorElement;
    }
    
    /**
     * Gera elemento Endereco
     */
    private function gerarEndereco($xml, $enderecoData) {
        $endereco = $xml->createElement('Endereco');
        
        if (!empty($enderecoData['logradouro'])) {
            $endereco->appendChild($xml->createElement('Endereco', $enderecoData['logradouro']));
        }
        if (!empty($enderecoData['numero'])) {
            $endereco->appendChild($xml->createElement('Numero', $enderecoData['numero']));
        }
        if (!empty($enderecoData['bairro'])) {
            $endereco->appendChild($xml->createElement('Bairro', $enderecoData['bairro']));
        }
        if (!empty($enderecoData['codigo_municipio'])) {
            $endereco->appendChild($xml->createElement('CodigoMunicipio', $enderecoData['codigo_municipio']));
        }
        if (!empty($enderecoData['uf'])) {
            $endereco->appendChild($xml->createElement('Uf', $enderecoData['uf']));
        }
        if (!empty($enderecoData['cep'])) {
            $endereco->appendChild($xml->createElement('Cep', $enderecoData['cep']));
        }
        
        return $endereco;
    }

    /**
     * Gera XML de Cancelamento de NFS-e
     */
    public function gerarCancelamentoNfse($numeroNfse, $codigoCancelamento, $prestador) {
        try {
            $xml = new DOMDocument('1.0', 'UTF-8');
            $xml->formatOutput = true;

            // CancelarNfseEnvio
            $cancelarEnvio = $xml->createElement('CancelarNfseEnvio');
            $xml->appendChild($cancelarEnvio);

            // Pedido
            $pedido = $xml->createElement('Pedido');
            $cancelarEnvio->appendChild($pedido);

            // InfPedidoCancelamento
            $infPedido = $xml->createElement('InfPedidoCancelamento');
            $id = 'cancelamento_' . $numeroNfse;
            $infPedido->setAttribute('Id', $id);
            $pedido->appendChild($infPedido);

            // IdentificacaoNfse
            $identificacao = $xml->createElement('IdentificacaoNfse');
            $identificacao->appendChild($xml->createElement('Numero', $numeroNfse));
            
            $cpfCnpj = $xml->createElement('CpfCnpj');
            $cpfCnpj->appendChild($xml->createElement('Cnpj', $prestador['cnpj']));
            $identificacao->appendChild($cpfCnpj);

            if (!empty($prestador['inscricao_municipal'])) {
                $identificacao->appendChild($xml->createElement('InscricaoMunicipal', $prestador['inscricao_municipal']));
            }

            // CodigoMunicipio (Belém = 1501402)
            $identificacao->appendChild($xml->createElement('CodigoMunicipio', '1501402'));

            $infPedido->appendChild($identificacao);

            // CodigoCancelamento
            // 1 - Erro na emissão
            // 2 - Serviço não prestado
            // 3 - Duplicidade da nota
            // 4 - Outros
            $infPedido->appendChild($xml->createElement('CodigoCancelamento', $codigoCancelamento));

            return $xml->saveXML();

        } catch (Exception $e) {
            logMessage("Erro ao gerar XML de Cancelamento: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Gera XML de Geração de NFS-e (Avulsa)
     */
    public function gerarNfse($rpsData, $prestador) {
        try {
            $xml = new DOMDocument('1.0', 'UTF-8');
            $xml->formatOutput = true;

            // GerarNfseEnvio
            $gerarNfseEnvio = $xml->createElement('GerarNfseEnvio');
            $xml->appendChild($gerarNfseEnvio);

            // Gera o RPS usando o método existente
            // O método gerarRPS retorna um elemento <Rps>
            $rps = $this->gerarRPS($xml, $rpsData, $prestador);
            $gerarNfseEnvio->appendChild($rps);

            return $xml->saveXML();

        } catch (Exception $e) {
            logMessage("Erro ao gerar XML de NFS-e Avulsa: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
}

// Endpoint da API - só executa se for chamado diretamente
if (basename($_SERVER['SCRIPT_FILENAME']) === 'xml-generator.php' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $input = json_decode(file_get_contents('php://input'), true);

        if (!isset($input['action'])) {
             // Comportamento padrão para manter compatibilidade (gerar lote)
            if (!isset($input['rps_array']) || !isset($input['numero_lote']) || !isset($input['prestador'])) {
                jsonResponse(['success' => false, 'message' => 'Parâmetros inválidos'], 400);
            }

            $generator = new XMLGenerator();

            $resultado = $generator->gerarLoteRPS(
                $input['rps_array'],
                $input['numero_lote'],
                $input['prestador']
            );

            jsonResponse(['success' => true, 'data' => $resultado]);
        } else {
            $generator = new XMLGenerator();
            
            switch ($input['action']) {
                case 'gerar_lote':
                    $resultado = $generator->gerarLoteRPS(
                        $input['rps_array'],
                        $input['numero_lote'],
                        $input['prestador']
                    );
                    jsonResponse(['success' => true, 'data' => $resultado]);
                    break;
                    
                case 'gerar_cancelamento':
                    $resultado = $generator->gerarCancelamentoNfse(
                        $input['numero_nfse'],
                        $input['codigo_cancelamento'],
                        $input['prestador']
                    );
                    // Retorna o XML como string para ser assinado
                    jsonResponse(['success' => true, 'xml' => $resultado]);
                    break;

                case 'gerar_nfse':
                    $resultado = $generator->gerarNfse(
                        $input['rps_data'],
                        $input['prestador']
                    );
                    jsonResponse(['success' => true, 'xml' => $resultado]);
                    break;
                    
                default:
                    jsonResponse(['success' => false, 'message' => 'Ação inválida'], 400);
            }
        }

    } catch (Exception $e) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
    }
}
?>