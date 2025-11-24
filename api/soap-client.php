<?php
// api/soap-client.php

require_once 'config.php';

// Verifica se a extensão SOAP está habilitada
if (!extension_loaded('soap')) {
    die('Erro: Extensão SOAP não está habilitada. Ative no php.ini removendo o ; de ;extension=soap');
}

class NfseSOAPClient
{

    private $wsdl;
    private $options;
    private $client;

    public function __construct()
    {
        // Define URL baseado no ambiente (sem WSDL - usar modo non-WSDL)
        $this->wsdl = (NFSE_AMBIENTE === 'producao')
            ? NFSE_URL_PRODUCAO
            : NFSE_URL_HOMOLOGACAO;

        // Opções do SoapClient (modo non-WSDL)
        $this->options = array(
            'soap_version' => SOAP_1_1,
            'encoding' => 'UTF-8',
            'trace' => true,
            'exceptions' => true,
            'cache_wsdl' => WSDL_CACHE_NONE,
            'connection_timeout' => 60,
            'location' => $this->wsdl,
            'uri' => 'http://schemas.xmlsoap.org/soap/envelope/',
            'style' => SOAP_DOCUMENT,
            'use' => SOAP_LITERAL,
            'stream_context' => stream_context_create([
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true,
                    'crypto_method' => STREAM_CRYPTO_METHOD_TLS_CLIENT
                ],
                'http' => [
                    'timeout' => 60,
                    'user_agent' => 'PHP SOAP Client'
                ]
            ])
        );

        try {
            // Modo non-WSDL (null como primeiro parâmetro)
            $this->client = new SoapClient(null, $this->options);
            logMessage("Cliente SOAP inicializado (non-WSDL) - Ambiente: " . NFSE_AMBIENTE . " - URL: " . $this->wsdl);
        } catch (Exception $e) {
            logMessage("Erro ao inicializar SOAP Client: " . $e->getMessage(), 'ERROR');
            if (!ini_get('allow_url_fopen')) {
                logMessage("AVISO: allow_url_fopen está desabilitado no php.ini", 'ERROR');
            }
            if (!extension_loaded('openssl')) {
                logMessage("AVISO: extensão OpenSSL não está carregada", 'ERROR');
            }
            throw new Exception("Erro ao conectar ao webservice: " . $e->getMessage());
        }
    }

    /**
     * Envia Lote de RPS (Assíncrono)
     */
    public function recepcionarLoteRps($xmlAssinado)
    {
        try {
            logMessage("Enviando Lote RPS para prefeitura...");

            // Remove a declaração XML se existir
            $xmlAssinado = preg_replace('/<\?xml.*?\?>/', '', $xmlAssinado);
            $xmlAssinado = trim($xmlAssinado);

            // Monta envelope SOAP com wrapper da action (igual ao que funciona no log)
            $soapEnvelope = '<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="http://nfse.abrasf.org.br">
    <SOAP-ENV:Body>
        <ns1:RecepcionarLoteRps>
            ' . $xmlAssinado . '
        </ns1:RecepcionarLoteRps>
    </SOAP-ENV:Body>
</SOAP-ENV:Envelope>';

            // Envia via cURL (mais confiável que __doRequest em modo non-WSDL)
            $response = $this->enviarViaCurl($soapEnvelope, 'RecepcionarLoteRps');

            $this->logManualRequest('RecepcionarLoteRps', $soapEnvelope, $response);

            if (!$response) {
                throw new Exception("Resposta vazia do servidor");
            }

            $resultado = $this->processarRespostaXML($response);
            logMessage("Lote enviado - Protocolo: " . ($resultado['protocolo'] ?? 'N/A'));

            return $resultado;
        } catch (Exception $e) {
            logMessage("Erro ao enviar lote: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Envia Lote de RPS Síncrono
     */
    public function recepcionarLoteRpsSincrono($xmlAssinado)
    {
        try {
            logMessage("Enviando Lote RPS Síncrono para prefeitura...");

            // Remove a declaração XML se existir
            $xmlAssinado = preg_replace('/<\?xml.*?\?>/', '', $xmlAssinado);
            $xmlAssinado = trim($xmlAssinado);

            // Monta envelope SOAP com wrapper da action (igual ao que funciona no log)
            $soapEnvelope = '<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="http://nfse.abrasf.org.br">
    <SOAP-ENV:Body>
        <ns1:RecepcionarLoteRpsSincrono>
            ' . $xmlAssinado . '
        </ns1:RecepcionarLoteRpsSincrono>
    </SOAP-ENV:Body>
</SOAP-ENV:Envelope>';

            // Envia via cURL (mais confiável que __doRequest em modo non-WSDL)
            $response = $this->enviarViaCurl($soapEnvelope, 'RecepcionarLoteRpsSincrono');

            $this->logManualRequest('RecepcionarLoteRpsSincrono', $soapEnvelope, $response);

            if (!$response) {
                throw new Exception("Resposta vazia do servidor");
            }

            $resultado = $this->processarRespostaXML($response);
            logMessage("Lote síncrono processado - Protocolo: " . ($resultado['protocolo'] ?? 'N/A'));

            return $resultado;
        } catch (Exception $e) {
            logMessage("Erro ao enviar lote síncrono: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Consulta Lote RPS por Protocolo
     */
    public function consultarLoteRps($protocolo, $cnpj, $inscricaoMunicipal = '')
    {
        try {
            logMessage("Consultando Lote RPS - Protocolo: {$protocolo}");

            // Monta XML de consulta COM ID para poder assinar
            $xmlConsulta = $this->montarXmlConsultaLoteComId($protocolo, $cnpj, $inscricaoMunicipal);

            // Assina o XML de consulta MANUALMENTE (com URI vazio)
            require_once __DIR__ . '/signature-manual.php';
            $signer = new ManualXMLSignature();
            $xmlConsultaAssinado = $signer->assinarConsultaManual($xmlConsulta);

            // Remove declaração XML se existir
            $xmlConsultaAssinado = preg_replace('/<\?xml.*?\?>/', '', $xmlConsultaAssinado);
            $xmlConsultaAssinado = trim($xmlConsultaAssinado);

            // Monta envelope SOAP com wrapper da action
            $soapEnvelope = '<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="http://nfse.abrasf.org.br">
    <SOAP-ENV:Body>
        <ns1:ConsultarLoteRps>
            ' . $xmlConsultaAssinado . '
        </ns1:ConsultarLoteRps>
    </SOAP-ENV:Body>
</SOAP-ENV:Envelope>';

            // Envia via cURL
            $response = $this->enviarViaCurl($soapEnvelope, 'ConsultarLoteRps');

            $this->logManualRequest('ConsultarLoteRps', $soapEnvelope, $response);

            if (!$response) {
                throw new Exception("Resposta vazia do servidor");
            }

            $resultado = $this->processarRespostaXML($response);
            logMessage("Consulta lote concluída - Situação: " . ($resultado['situacao'] ?? 'N/A'));

            return $resultado;
        } catch (Exception $e) {
            logMessage("Erro ao consultar lote: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Consulta NFS-e por RPS
     */
    public function consultarNfsePorRps($numeroRps, $serieRps, $tipo, $cnpj, $inscricaoMunicipal = '')
    {
        try {
            logMessage("Consultando NFS-e por RPS: {$numeroRps}/{$serieRps}");

            // Monta XML de consulta
            $xmlConsulta = $this->montarXmlConsultaNfseRps($numeroRps, $serieRps, $tipo, $cnpj, $inscricaoMunicipal);

            // Remove declaração XML se existir
            $xmlConsulta = preg_replace('/<\?xml.*?\?>/', '', $xmlConsulta);
            $xmlConsulta = trim($xmlConsulta);

            // Monta envelope SOAP com wrapper da action
            $soapEnvelope = '<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="http://nfse.abrasf.org.br">
    <SOAP-ENV:Body>
        <ns1:ConsultarNfseRps>
            ' . $xmlConsulta . '
        </ns1:ConsultarNfseRps>
    </SOAP-ENV:Body>
</SOAP-ENV:Envelope>';

            // Envia via cURL
            $response = $this->enviarViaCurl($soapEnvelope, 'ConsultarNfseRps');

            $this->logManualRequest('ConsultarNfseRps', $soapEnvelope, $response);

            if (!$response) {
                throw new Exception("Resposta vazia do servidor");
            }

            $resultado = $this->processarRespostaXML($response);
            logMessage("Consulta NFS-e por RPS concluída");

            return $resultado;
        } catch (Exception $e) {
            logMessage("Erro ao consultar NFS-e por RPS: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Gerar NFS-e (Avulsa)
     */
    public function gerarNfse($xmlAssinado)
    {
        try {
            logMessage("Enviando pedido de Geração de NFS-e");

            // Remove a declaração XML se existir
            $xmlAssinado = preg_replace('/<\?xml.*?\?>/', '', $xmlAssinado);
            $xmlAssinado = trim($xmlAssinado);

            // Monta envelope SOAP
            $soapEnvelope = '<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="http://nfse.abrasf.org.br">
    <SOAP-ENV:Body>
        <ns1:GerarNfse>
            ' . $xmlAssinado . '
        </ns1:GerarNfse>
    </SOAP-ENV:Body>
</SOAP-ENV:Envelope>';

            // Envia via cURL
            $response = $this->enviarViaCurl($soapEnvelope, 'GerarNfse');

            $this->logManualRequest('GerarNfse', $soapEnvelope, $response);

            if (!$response) {
                throw new Exception("Resposta vazia do servidor");
            }

            $resultado = $this->processarRespostaXML($response);

            logMessage("Geração de NFS-e processada");

            return $resultado;
        } catch (Exception $e) {
            logMessage("Erro ao gerar NFS-e: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Cancelar NFS-e
     */
    public function cancelarNfse($xmlCancelamentoAssinado)
    {
        try {
            logMessage("Enviando pedido de cancelamento NFS-e");

            // Remove a declaração XML se existir
            $xmlCancelamentoAssinado = preg_replace('/<\?xml.*?\?>/', '', $xmlCancelamentoAssinado);
            $xmlCancelamentoAssinado = trim($xmlCancelamentoAssinado);

            // Monta envelope SOAP
            $soapEnvelope = '<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="http://nfse.abrasf.org.br">
    <SOAP-ENV:Body>
        <ns1:CancelarNfse>
            ' . $xmlCancelamentoAssinado . '
        </ns1:CancelarNfse>
    </SOAP-ENV:Body>
</SOAP-ENV:Envelope>';

            // Envia via cURL
            $response = $this->enviarViaCurl($soapEnvelope, 'CancelarNfse');

            $this->logManualRequest('CancelarNfse', $soapEnvelope, $response);

            if (!$response) {
                throw new Exception("Resposta vazia do servidor");
            }

            $resultado = $this->processarRespostaXML($response);

            logMessage("Cancelamento processado");

            return $resultado;
        } catch (Exception $e) {
            logMessage("Erro ao cancelar NFS-e: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Monta XML de consulta de lote COM ID para assinatura
     */
    private function montarXmlConsultaLoteComId($protocolo, $cnpj, $inscricaoMunicipal)
    {
        $xml = new DOMDocument('1.0', 'UTF-8');
        $xml->formatOutput = false;  // Importante: false para não adicionar espaços

        $consulta = $xml->createElement('ConsultarLoteRpsEnvio');
        // $consulta->setAttribute('xmlns', 'http://nfse.abrasf.org.br');
        // NÃO adiciona ID - vamos tentar assinar sem ID
        // $consulta->setAttribute('Id', 'consulta' . $protocolo);
        $xml->appendChild($consulta);

        $prestador = $xml->createElement('Prestador');
        $cpfCnpj = $xml->createElement('CpfCnpj');
        $cpfCnpj->appendChild($xml->createElement('Cnpj', $cnpj));
        $prestador->appendChild($cpfCnpj);

        if (!empty($inscricaoMunicipal)) {
            $prestador->appendChild($xml->createElement('InscricaoMunicipal', $inscricaoMunicipal));
        }

        $consulta->appendChild($prestador);
        $consulta->appendChild($xml->createElement('Protocolo', $protocolo));

        return $xml->saveXML();
    }

    /**
     * Monta XML de consulta de lote (versão antiga sem ID)
     */
    private function montarXmlConsultaLote($protocolo, $cnpj, $inscricaoMunicipal)
    {
        $xml = new DOMDocument('1.0', 'UTF-8');
        $xml->formatOutput = true;

        $consulta = $xml->createElement('ConsultarLoteRpsEnvio');
        $xml->appendChild($consulta);

        $prestador = $xml->createElement('Prestador');
        $cpfCnpj = $xml->createElement('CpfCnpj');
        $cpfCnpj->appendChild($xml->createElement('Cnpj', $cnpj));
        $prestador->appendChild($cpfCnpj);

        if (!empty($inscricaoMunicipal)) {
            $prestador->appendChild($xml->createElement('InscricaoMunicipal', $inscricaoMunicipal));
        }

        $consulta->appendChild($prestador);
        $consulta->appendChild($xml->createElement('Protocolo', $protocolo));

        return $xml->saveXML();
    }

    /**
     * Consultar NFS-e por Faixa
     */
    public function consultarNfseFaixa($numeroInicial, $numeroFinal, $pagina = 1, $cnpj, $inscricaoMunicipal)
    {
        try {
            logMessage("Consultando NFS-e por Faixa: {$numeroInicial} a {$numeroFinal}");

            $xmlConsulta = $this->montarXmlConsultaNfseFaixa($numeroInicial, $numeroFinal, $pagina, $cnpj, $inscricaoMunicipal);

            $soapEnvelope = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $soapEnvelope .= '<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="http://nfse.abrasf.org.br">' . "\n";
            $soapEnvelope .= '    <SOAP-ENV:Body>' . "\n";
            $soapEnvelope .= '        <ns1:ConsultarNfseFaixa>' . "\n";
            $soapEnvelope .= '            ' . $xmlConsulta . "\n";
            $soapEnvelope .= '        </ns1:ConsultarNfseFaixa>' . "\n";
            $soapEnvelope .= '    </SOAP-ENV:Body>' . "\n";
            $soapEnvelope .= '</SOAP-ENV:Envelope>';

            $response = $this->enviarViaCurl($soapEnvelope, 'ConsultarNfseFaixa');
            $this->logManualRequest('ConsultarNfseFaixa', $soapEnvelope, $response);

            if (!$response) {
                throw new Exception("Resposta vazia do servidor");
            }

            $resultado = $this->processarRespostaXML($response);
            return $resultado;
        } catch (Exception $e) {
            logMessage("Erro ao consultar NFS-e por Faixa: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Monta XML de consulta NFS-e por Faixa
     */
    private function montarXmlConsultaNfseFaixa($numeroInicial, $numeroFinal, $pagina, $cnpj, $inscricaoMunicipal)
    {
        $xml = new DOMDocument('1.0', 'UTF-8');
        $xml->formatOutput = true;

        $consulta = $xml->createElement('ConsultarNfseFaixaEnvio');
        $xml->appendChild($consulta);

        $prestador = $xml->createElement('Prestador');
        $cpfCnpj = $xml->createElement('CpfCnpj');
        $cpfCnpj->appendChild($xml->createElement('Cnpj', $cnpj));
        $prestador->appendChild($cpfCnpj);

        if (!empty($inscricaoMunicipal)) {
            $prestador->appendChild($xml->createElement('InscricaoMunicipal', $inscricaoMunicipal));
        }

        $consulta->appendChild($prestador);

        $faixa = $xml->createElement('Faixa');
        $faixa->appendChild($xml->createElement('NumeroNfseInicial', $numeroInicial));
        $faixa->appendChild($xml->createElement('NumeroNfseFinal', $numeroFinal));
        $consulta->appendChild($faixa);

        $consulta->appendChild($xml->createElement('Pagina', $pagina));

        return $xml->saveXML($xml->documentElement);
    }

    /**
     * Monta XML de consulta NFS-e por RPS
     */
    private function montarXmlConsultaNfseRps($numeroRps, $serieRps, $tipo, $cnpj, $inscricaoMunicipal)
    {
        $xml = new DOMDocument('1.0', 'UTF-8');
        $xml->formatOutput = true;

        $consulta = $xml->createElement('ConsultarNfseRpsEnvio');
        $xml->appendChild($consulta);

        $identificacaoRps = $xml->createElement('IdentificacaoRps');
        $identificacaoRps->appendChild($xml->createElement('Numero', $numeroRps));
        $identificacaoRps->appendChild($xml->createElement('Serie', $serieRps));
        $identificacaoRps->appendChild($xml->createElement('Tipo', $tipo));
        $consulta->appendChild($identificacaoRps);

        $prestador = $xml->createElement('Prestador');
        $cpfCnpj = $xml->createElement('CpfCnpj');
        $cpfCnpj->appendChild($xml->createElement('Cnpj', $cnpj));
        $prestador->appendChild($cpfCnpj);

        if (!empty($inscricaoMunicipal)) {
            $prestador->appendChild($xml->createElement('InscricaoMunicipal', $inscricaoMunicipal));
        }

        $consulta->appendChild($prestador);

        return $xml->saveXML();
    }

    /**
     * Processa resposta do webservice
     */
    private function processarResposta($response)
    {
        // Extrai dados da resposta
        $resultado = array();

        if (is_object($response)) {
            // A resposta SOAP vem como stdClass com as propriedades aninhadas
            // Ex: EnviarLoteRpsResposta->NumeroLote, Protocolo, etc.

            // Tenta acessar a propriedade principal (varia por método)
            $respostaData = null;
            if (isset($response->EnviarLoteRpsResposta)) {
                $respostaData = $response->EnviarLoteRpsResposta;
            } elseif (isset($response->ConsultarLoteRpsResposta)) {
                $respostaData = $response->ConsultarLoteRpsResposta;
            } elseif (isset($response->ConsultarNfseRpsResposta)) {
                $respostaData = $response->ConsultarNfseRpsResposta;
            } elseif (isset($response->CancelarNfseResposta)) {
                $respostaData = $response->CancelarNfseResposta;
            } elseif (isset($response->GerarNfseResposta)) {
                $respostaData = $response->GerarNfseResposta;
            } else {
                // Usa o objeto diretamente
                $respostaData = $response;
            }

            // Extrai campos comuns
            if (isset($respostaData->NumeroLote)) {
                $resultado['numero_lote'] = $respostaData->NumeroLote;
            }
            if (isset($respostaData->Protocolo)) {
                $resultado['protocolo'] = $respostaData->Protocolo;
            }
            if (isset($respostaData->DataRecebimento)) {
                $resultado['data_recebimento'] = $respostaData->DataRecebimento;
            }
            if (isset($respostaData->Situacao)) {
                $resultado['situacao'] = $respostaData->Situacao;
            }

            // Salva objeto serializado para debug
            $resultado['response_object'] = print_r($response, true);
        }

        // Salva resposta em arquivo para debug
        $filename = 'resposta_' . date('YmdHis') . '.txt';
        file_put_contents(XML_PATH . $filename, print_r($response, true));
        $resultado['arquivo'] = $filename;

        return $resultado;
    }

    /**
     * Envia requisição SOAP via cURL
     */
    private function enviarViaCurl($soapEnvelope, $soapAction)
    {
        $ch = curl_init($this->wsdl);

        // SEM SOAPAction! O log mostra que quando funcionou com SoapClient não tinha SOAPAction
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $soapEnvelope,
            CURLOPT_HTTPHEADER => [
                'Content-Type: text/xml; charset=utf-8',
                'Content-Length: ' . strlen($soapEnvelope)
            ],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_USERAGENT => 'PHP SOAP Client'
        ]);

        logMessage("Enviando via cURL (sem SOAPAction header)");

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            logMessage("Erro cURL: {$curlError}", 'ERROR');
            throw new Exception("Erro ao enviar requisição SOAP: {$curlError}");
        }

        logMessage("HTTP Code: {$httpCode}");

        // Mesmo com 500, muitos webservices de NFS-e retornam um SOAP Fault com a causa do erro.
        // Então só vamos barrar se não tiver resposta nenhuma.
        if ($httpCode === 0 || $response === '' || $response === false) {
            throw new Exception("Erro HTTP {$httpCode} ao enviar requisição SOAP (resposta vazia)");
        }

        // Loga a resposta completa para debug (mesmo em caso de erro HTTP 500)
        if ($httpCode !== 200) {
            logMessage("Response (HTTP {$httpCode}): {$response}");
        }

        return $response;
    }

    /**
     * Processa resposta XML do webservice
     */
    private function processarRespostaXML($xmlResponse)
    {
        $resultado = array();

        try {
            $dom = new DOMDocument();
            $dom->loadXML($xmlResponse);

            // Extrai Protocolo
            $protocolos = $dom->getElementsByTagName('Protocolo');
            if ($protocolos->length > 0) {
                $resultado['protocolo'] = $protocolos->item(0)->nodeValue;
            }

            // Extrai NumeroLote
            $numeroLote = $dom->getElementsByTagName('NumeroLote');
            if ($numeroLote->length > 0) {
                $resultado['numero_lote'] = $numeroLote->item(0)->nodeValue;
            }

            // Extrai DataRecebimento
            $dataRecebimento = $dom->getElementsByTagName('DataRecebimento');
            if ($dataRecebimento->length > 0) {
                $resultado['data_recebimento'] = $dataRecebimento->item(0)->nodeValue;
            }

            // Extrai Situacao (em consulta de lote)
            $situacao = $dom->getElementsByTagName('Situacao');
            if ($situacao->length > 0) {
                $resultado['situacao'] = $situacao->item(0)->nodeValue;
            }

            // Verifica se tem NFS-e na resposta
            $nfseNodes = $dom->getElementsByTagName('CompNfse');
            if ($nfseNodes->length > 0) {
                $resultado['tem_nfse'] = true;
                $resultado['nfse_count'] = $nfseNodes->length;
                $resultado['nfse_list'] = array();

                // Carrega classe RPS para atualização automática
                require_once __DIR__ . '/rps.php';
                $rpsRepo = new RPS();

                foreach ($nfseNodes as $node) {
                    $nfse = array();

                    // Extrai dados básicos da NFS-e
                    $infNfse = $node->getElementsByTagName('InfNfse')->item(0);
                    if ($infNfse) {
                        $nfse['numero'] = $infNfse->getElementsByTagName('Numero')->item(0)?->nodeValue;
                        $nfse['codigo_verificacao'] = $infNfse->getElementsByTagName('CodigoVerificacao')->item(0)?->nodeValue;
                        $nfse['data_emissao'] = $infNfse->getElementsByTagName('DataEmissao')->item(0)?->nodeValue;
                        $nfse['competencia'] = $infNfse->getElementsByTagName('Competencia')->item(0)?->nodeValue;

                        // Extrai IdentificacaoRps (para atualizar banco)
                        $rpsNode = $infNfse->getElementsByTagName('IdentificacaoRps')->item(0);
                        if ($rpsNode) {
                            $nfse['rps_numero'] = $rpsNode->getElementsByTagName('Numero')->item(0)?->nodeValue;
                            $nfse['rps_serie'] = $rpsNode->getElementsByTagName('Serie')->item(0)?->nodeValue;
                            $nfse['rps_tipo'] = $rpsNode->getElementsByTagName('Tipo')->item(0)?->nodeValue;

                            // Atualiza RPS no banco de dados automaticamente
                            if ($nfse['rps_numero'] && $nfse['rps_serie'] && $nfse['numero']) {
                                $rpsRepo->atualizarRpsComNfse(
                                    $nfse['rps_numero'],
                                    $nfse['rps_serie'],
                                    $nfse['numero'],
                                    $nfse['codigo_verificacao'] ?? '',
                                    $nfse['data_emissao'] ?? date('Y-m-d')
                                );
                            }
                        }

                        // Valores
                        $valores = $infNfse->getElementsByTagName('ValoresNfse')->item(0);
                        // Nota: A tag pode ser ValoresNfse ou apenas Valores dependendo da versão/método
                        if (!$valores) $valores = $infNfse->getElementsByTagName('Valores')->item(0);

                        if ($valores) {
                            $nfse['valor_servicos'] = $valores->getElementsByTagName('ValorServicos')->item(0)?->nodeValue;
                            $nfse['valor_iss'] = $valores->getElementsByTagName('ValorIss')->item(0)?->nodeValue;
                            $nfse['valor_liquido'] = $valores->getElementsByTagName('ValorLiquidoNfse')->item(0)?->nodeValue;
                        }

                        // Tomador
                        $tomador = $infNfse->getElementsByTagName('TomadorServico')->item(0); // Ou Tomador
                        if ($tomador) {
                            $razaoSocial = $tomador->getElementsByTagName('RazaoSocial')->item(0)?->nodeValue;
                            $nfse['tomador_nome'] = $razaoSocial;
                        }
                    }

                    $resultado['nfse_list'][] = $nfse;
                }
            }

            // Verifica confirmação de cancelamento
            $cancelamentoNodes = $dom->getElementsByTagName('Cancelamento');
            if ($cancelamentoNodes->length > 0) {
                $resultado['cancelamento_sucesso'] = true;
                $resultado['data_hora_cancelamento'] = $dom->getElementsByTagName('DataHora')->item(0)?->nodeValue;
            }

            // Verifica RetCancelamento (alguns webservices usam este)
            $retCancelamentoNodes = $dom->getElementsByTagName('RetCancelamento');
            if ($retCancelamentoNodes->length > 0) {
                $resultado['cancelamento_sucesso'] = true;
            }

            // Extrai mensagens de retorno (erros)
            $mensagensRetorno = $dom->getElementsByTagName('MensagemRetorno');
            if ($mensagensRetorno->length > 0) {
                $resultado['mensagens'] = array();
                foreach ($mensagensRetorno as $msg) {
                    $codigo = $msg->getElementsByTagName('Codigo')->item(0)?->nodeValue ?? '';
                    $mensagem = $msg->getElementsByTagName('Mensagem')->item(0)?->nodeValue ?? '';
                    $correcao = $msg->getElementsByTagName('Correcao')->item(0)?->nodeValue ?? '';
                    $resultado['mensagens'][] = array(
                        'codigo' => $codigo,
                        'mensagem' => $mensagem,
                        'correcao' => $correcao
                    );
                }
            }

            // Verifica erros SOAP (faultstring)
            $faults = $dom->getElementsByTagName('faultstring');
            if ($faults->length > 0) {
                throw new Exception($faults->item(0)->nodeValue);
            }

            // Extrai XML da NFS-e da string de resposta (que vem concatenada)
            // O webservice retorna o XML das notas concatenado na string de resposta
            // Precisamos extrair o conteúdo válido para salvar
            if (preg_match('/<CompNfse.*?<\/CompNfse>/s', $xmlResponse, $matches)) {
                $resultado['xml_resposta'] = $xmlResponse; // Mantém o original

                // Tenta formatar o XML extraído para ficar bonito
                try {
                    $domNfse = new DOMDocument();
                    $domNfse->preserveWhiteSpace = false;
                    $domNfse->formatOutput = true;
                    // Envolve em um elemento raiz para ser XML válido se tiver múltiplas notas
                    $domNfse->loadXML('<ListaNfse>' . $xmlResponse . '</ListaNfse>');
                    $resultado['xml_legivel'] = $domNfse->saveXML();
                } catch (Exception $e) {
                    // Se falhar, usa o original
                    $resultado['xml_legivel'] = $xmlResponse;
                }
            } elseif (preg_match('/<Cancelamento.*?<\/Cancelamento>/s', $xmlResponse, $matches)) {
                // Extrai XML de Cancelamento
                $resultado['xml_resposta'] = $xmlResponse;
                $resultado['xml_legivel'] = $xmlResponse;
            } else {
                $resultado['xml_resposta'] = $xmlResponse;
            }

            // Salva em arquivo
            $filename = 'resposta_' . date('YmdHis') . '.xml';
            file_put_contents(XML_PATH . $filename, $xmlResponse);
            $resultado['arquivo'] = $filename;
        } catch (Exception $e) {
            logMessage("Erro ao processar XML de resposta: " . $e->getMessage(), 'ERROR');
            throw $e;
        }

        return $resultado;
    }

    /**
     * Loga requisição manual SOAP
     */
    private function logManualRequest($metodo, $request, $response, $exception = null)
    {
        $logFile = LOG_PATH . 'soap_' . date('Y-m-d') . '.log';

        $logContent = "\n" . str_repeat('=', 80) . "\n";
        $logContent .= "SOAP Call (Manual): {$metodo} - " . date('Y-m-d H:i:s') . "\n";
        $logContent .= str_repeat('=', 80) . "\n\n";

        $logContent .= "REQUEST:\n" . $request . "\n\n";

        $logContent .= "RESPONSE:\n" . ($response ?: 'EMPTY') . "\n\n";

        if ($exception) {
            $logContent .= "EXCEPTION:\n" . $exception->getMessage() . "\n\n";
        }

        file_put_contents($logFile, $logContent, FILE_APPEND);
    }

    /**
     * Loga mensagens SOAP (request/response)
     */
    private function logSoapMessages($metodo, $exception = null)
    {
        $logFile = LOG_PATH . 'soap_' . date('Y-m-d') . '.log';

        $logContent = "\n" . str_repeat('=', 80) . "\n";
        $logContent .= "SOAP Call: {$metodo} - " . date('Y-m-d H:i:s') . "\n";
        $logContent .= str_repeat('=', 80) . "\n\n";

        $logContent .= "REQUEST:\n";
        $logContent .= $this->client->__getLastRequest() . "\n\n";

        $logContent .= "RESPONSE:\n";
        $logContent .= $this->client->__getLastResponse() . "\n\n";

        if ($exception) {
            $logContent .= "EXCEPTION:\n";
            $logContent .= $exception->getMessage() . "\n\n";
        }

        file_put_contents($logFile, $logContent, FILE_APPEND);
    }

    /**
     * Lista métodos disponíveis no webservice
     */
    public function listarMetodos()
    {
        return $this->client->__getFunctions();
    }
}

// Endpoint da API - só executa se for chamado diretamente
if (basename($_SERVER['SCRIPT_FILENAME']) === 'soap-client.php') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $input = json_decode(file_get_contents('php://input'), true);
            $action = $input['action'] ?? '';

            $soapClient = new NfseSOAPClient();

            switch ($action) {
                case 'enviar_lote':
                    $resultado = $soapClient->recepcionarLoteRps($input['xml']);
                    jsonResponse(['success' => true, 'data' => $resultado]);
                    break;

                case 'enviar_lote_sincrono':
                    $resultado = $soapClient->recepcionarLoteRpsSincrono($input['xml']);
                    jsonResponse(['success' => true, 'data' => $resultado]);
                    break;

                case 'consultar_lote':
                    $resultado = $soapClient->consultarLoteRps(
                        $input['protocolo'],
                        $input['cnpj'],
                        $input['inscricao_municipal'] ?? ''
                    );
                    jsonResponse(['success' => true, 'data' => $resultado]);
                    break;

                case 'consultar_nfse_rps':
                    $resultado = $soapClient->consultarNfsePorRps(
                        $input['numero_rps'],
                        $input['serie_rps'],
                        $input['tipo'],
                        $input['cnpj'],
                        $input['inscricao_municipal'] ?? ''
                    );
                    jsonResponse(['success' => true, 'data' => $resultado]);
                    break;

                case 'cancelar_nfse':
                    $resultado = $soapClient->cancelarNfse($input['xml']);
                    jsonResponse(['success' => true, 'data' => $resultado]);
                    break;

                case 'gerar_nfse':
                    $resultado = $soapClient->gerarNfse($input['xml']);
                    jsonResponse(['success' => true, 'data' => $resultado]);
                    break;

                case 'consultar_nfse_faixa':
                    $resultado = $soapClient->consultarNfseFaixa(
                        $input['numero_inicial'],
                        $input['numero_final'],
                        $input['pagina'] ?? 1,
                        $input['cnpj'],
                        $input['inscricao_municipal'] ?? ''
                    );
                    jsonResponse(['success' => true, 'data' => $resultado]);
                    break;

                default:
                    jsonResponse(['success' => false, 'message' => 'Ação inválida'], 400);
            }
        } catch (Exception $e) {
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        try {
            $soapClient = new NfseSOAPClient();
            $metodos = $soapClient->listarMetodos();
            jsonResponse(['success' => true, 'metodos' => $metodos]);
        } catch (Exception $e) {
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
}
