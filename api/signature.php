<?php
// api/signature.php

require_once 'config.php';
require_once __DIR__ . '/libs/xmlseclibs/xmlseclibs.php';

use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

class XMLSignature {
    
    private $certPath;
    private $certPassword;
    
    public function __construct() {
        $this->certPath = CERT_PATH . CERT_FILE;
        $this->certPassword = CERT_PASSWORD;
        
        if (!file_exists($this->certPath)) {
            throw new Exception("Certificado digital não encontrado em: {$this->certPath}");
        }
    }
    
    /**
     * Assina XML completo (Lote de RPS)
     */
    public function assinarLoteRPS($xmlString) {
        try {
            logMessage("Iniciando assinatura do Lote RPS");

            $dom = new DOMDocument('1.0', 'UTF-8');
            // preserveWhiteSpace deve ser true para manter a estrutura exata do XML
            // formatOutput deve ser false para não alterar espaços em branco que podem afetar a assinatura
            $dom->preserveWhiteSpace = true;
            $dom->formatOutput = false;
            $dom->loadXML($xmlString, LIBXML_NOBLANKS);

            // Assinar apenas o LoteRps (conforme modelo oficial)
            // Não assina InfDeclaracaoPrestacaoServico individualmente
            $loteRpsNode = $dom->getElementsByTagName('LoteRps')->item(0);
            if ($loteRpsNode) {
                $this->assinarNode($dom, $loteRpsNode, 'LoteRps');
            }
            
            $xmlAssinado = $dom->saveXML();
            
            logMessage("XML assinado com sucesso");
            
            return $xmlAssinado;
            
        } catch (Exception $e) {
            logMessage("Erro ao assinar XML: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * Assina um nó específico do XML
     */
    private function assinarNode($dom, $node, $tagName) {
        try {
            // Obtém o ID do nó
            $id = $node->getAttribute('Id');
            if (empty($id)) {
                throw new Exception("Nó {$tagName} sem atributo Id");
            }

            // Cria objeto de assinatura SEM prefixo (alguns sistemas não aceitam ds:)
            // Passa string vazia para usar BASE_TEMPLATE sem prefixo
            $objDSig = new XMLSecurityDSig('');
            // Usa C14N conforme modelo oficial (não EXC_C14N)
            $objDSig->setCanonicalMethod(XMLSecurityDSig::C14N);
            
            // Registra o namespace do Id para busca correta
            $objDSig->idKeys[] = 'Id';
            $objDSig->idNS[] = '';

            // Adiciona referência ao nó com transformações C14N
            // A referência deve apontar para o ID do elemento LoteRps
            $objDSig->addReference(
                $node,
                XMLSecurityDSig::SHA1,
                array(
                    'http://www.w3.org/2000/09/xmldsig#enveloped-signature',
                    XMLSecurityDSig::C14N
                ),
                array('id_name' => 'Id', 'overwrite' => false, 'force_uri' => true)
            );
            
            // Carrega certificado
            $objKey = new XMLSecurityKey(XMLSecurityKey::RSA_SHA1, array('type' => 'private'));
            
            // Lê o certificado .pfx
            $certContent = file_get_contents($this->certPath);
            $certs = array();
            
            if (!openssl_pkcs12_read($certContent, $certs, $this->certPassword)) {
                throw new Exception("Erro ao ler certificado. Senha incorreta ou arquivo corrompido.");
            }
            
            $objKey->loadKey($certs['pkey']);
            
            // Assina ANTES de inserir no XML
            $objDSig->sign($objKey);
            
            // Adiciona certificado público
            $objDSig->add509Cert($certs['cert']);

            // Insere a assinatura
            // Se o nó tem parent que é um elemento, insere no parent
            // Se o nó é raiz (parent é DOMDocument), insere no próprio nó
            $parent = $node->parentNode;
            if ($parent instanceof DOMDocument) {
                // Nó é raiz - insere assinatura dentro dele mesmo
                $objDSig->appendSignature($node);
            } else {
                // Nó tem parent - insere assinatura no parent
                $objDSig->appendSignature($parent);
            }
            
            logMessage("Nó {$tagName} (Id: {$id}) assinado");
            
        } catch (Exception $e) {
            logMessage("Erro ao assinar nó {$tagName}: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * Assina um nó específico do XML com URI vazia (para consultas)
     * Conforme documentação oficial: <Reference URI="">
     *
     * Esta implementação calcula a assinatura DIRETAMENTE com URI vazio
     * para evitar invalidar a assinatura.
     */
    private function assinarNodeComURIVazia($dom, $node, $tagName) {
        try {
            // Obtém o ID do nó (se houver, para log)
            $id = $node->getAttribute('Id');

            // REMOVE COMPLETAMENTE o atributo Id antes de assinar
            // Isso força a biblioteca a usar URI vazio
            if ($id) {
                $node->removeAttribute('Id');
            }

            // Cria objeto de assinatura SEM prefixo
            $objDSig = new XMLSecurityDSig('');
            // Usa C14N conforme modelo oficial
            $objDSig->setCanonicalMethod(XMLSecurityDSig::C14N);

            // Adiciona referência ao nó SEM URI (não registra idKeys/idNS)
            $objDSig->addReference(
                $node,
                XMLSecurityDSig::SHA1,
                array(
                    'http://www.w3.org/2000/09/xmldsig#enveloped-signature',
                    XMLSecurityDSig::C14N
                )
                // NÃO passa o terceiro argumento (options) para forçar URI vazio
            );

            // Carrega certificado
            $objKey = new XMLSecurityKey(XMLSecurityKey::RSA_SHA1, array('type' => 'private'));

            // Lê o certificado .pfx
            $certContent = file_get_contents($this->certPath);
            $certs = array();

            if (!openssl_pkcs12_read($certContent, $certs, $this->certPassword)) {
                throw new Exception("Erro ao ler certificado. Senha incorreta ou arquivo corrompido.");
            }

            $objKey->loadKey($certs['pkey']);

            // Assina ANTES de inserir no XML
            $objDSig->sign($objKey);

            // Adiciona certificado público
            $objDSig->add509Cert($certs['cert']);

            // Insere a assinatura dentro do próprio nó
            $objDSig->appendSignature($node);

            // Restaura o atributo Id APÓS a assinatura (se tinha)
            if ($id) {
                $node->setAttribute('Id', $id);
            }

            logMessage("Nó {$tagName} (Id: {$id}) assinado com URI vazia");

        } catch (Exception $e) {
            logMessage("Erro ao assinar nó {$tagName}: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Assina XML de Consulta (ConsultarLoteRpsEnvio)
     * Usa URI="" conforme documentação oficial
     */
    public function assinarConsulta($xmlString) {
        try {
            logMessage("Iniciando assinatura de Consulta de Lote");

            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->preserveWhiteSpace = true;
            $dom->formatOutput = false;
            $dom->loadXML($xmlString, LIBXML_NOBLANKS);

            // Assinar ConsultarLoteRpsEnvio com URI vazia
            $consultaNode = $dom->getElementsByTagName('ConsultarLoteRpsEnvio')->item(0);
            if ($consultaNode) {
                $this->assinarNodeComURIVazia($dom, $consultaNode, 'ConsultarLoteRpsEnvio');
            }

            $xmlAssinado = $dom->saveXML();

            logMessage("XML de Consulta assinado com sucesso");

            return $xmlAssinado;

        } catch (Exception $e) {
            logMessage("Erro ao assinar Consulta: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Assina XML de Cancelamento
     */
    public function assinarCancelamento($xmlString) {
        try {
            logMessage("Iniciando assinatura de Cancelamento");

            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            $dom->loadXML($xmlString);

            // Assinar InfPedidoCancelamento
            $infPedidoNode = $dom->getElementsByTagName('InfPedidoCancelamento')->item(0);
            if ($infPedidoNode) {
                $this->assinarNode($dom, $infPedidoNode, 'InfPedidoCancelamento');
            }

            $xmlAssinado = $dom->saveXML();

            logMessage("XML de Cancelamento assinado com sucesso");

            return $xmlAssinado;

        } catch (Exception $e) {
            logMessage("Erro ao assinar Cancelamento: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }

    /**
     * Assina XML de Geração de NFS-e (Avulsa)
     */
    public function assinarGerarNfse($xmlString) {
        try {
            logMessage("Iniciando assinatura de GerarNfse");

            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->preserveWhiteSpace = true;
            $dom->formatOutput = false;
            $dom->loadXML($xmlString, LIBXML_NOBLANKS);

            // Assinar InfDeclaracaoPrestacaoServico
            // Nota: Em GerarNfseEnvio, o elemento a ser assinado é o InfDeclaracaoPrestacaoServico
            $infDeclaracaoNode = $dom->getElementsByTagName('InfDeclaracaoPrestacaoServico')->item(0);
            
            if ($infDeclaracaoNode) {
                $this->assinarNode($dom, $infDeclaracaoNode, 'InfDeclaracaoPrestacaoServico');
            } else {
                throw new Exception("Elemento InfDeclaracaoPrestacaoServico não encontrado para assinatura");
            }

            $xmlAssinado = $dom->saveXML();

            logMessage("XML de GerarNfse assinado com sucesso");

            return $xmlAssinado;

        } catch (Exception $e) {
            logMessage("Erro ao assinar GerarNfse: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * Verifica se o certificado é válido
     */
    public function verificarCertificado() {
        try {
            if (!file_exists($this->certPath)) {
                return [
                    'valido' => false,
                    'mensagem' => 'Arquivo de certificado não encontrado'
                ];
            }
            
            $certContent = file_get_contents($this->certPath);
            $certs = array();
            
            if (!openssl_pkcs12_read($certContent, $certs, $this->certPassword)) {
                return [
                    'valido' => false,
                    'mensagem' => 'Senha do certificado incorreta ou arquivo corrompido'
                ];
            }
            
            $certInfo = openssl_x509_parse($certs['cert']);
            
            $dataValidade = date('d/m/Y H:i:s', $certInfo['validTo_time_t']);
            $valido = time() < $certInfo['validTo_time_t'];
            
            return [
                'valido' => $valido,
                'mensagem' => $valido ? 'Certificado válido' : 'Certificado vencido',
                'titular' => $certInfo['subject']['CN'] ?? 'N/A',
                'cnpj' => $certInfo['subject']['serialNumber'] ?? 'N/A',
                'validade' => $dataValidade,
                'dias_restantes' => ceil(($certInfo['validTo_time_t'] - time()) / 86400)
            ];
            
        } catch (Exception $e) {
            return [
                'valido' => false,
                'mensagem' => 'Erro ao verificar certificado: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Extrai informações do certificado
     */
    public function getInfoCertificado() {
        return $this->verificarCertificado();
    }
}

// Endpoint da API - só executa se for chamado diretamente
if (basename($_SERVER['SCRIPT_FILENAME']) === 'signature.php') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $action = $_GET['action'] ?? 'assinar';
            $signature = new XMLSignature();

            if ($action === 'assinar') {
                $input = json_decode(file_get_contents('php://input'), true);
                $xmlString = $input['xml'] ?? '';
                $tipo = $input['tipo'] ?? 'lote'; // 'lote', 'cancelamento' ou 'gerar_nfse'

                if (empty($xmlString)) {
                    jsonResponse(['success' => false, 'message' => 'XML não informado'], 400);
                }

                if ($tipo === 'cancelamento') {
                    $xmlAssinado = $signature->assinarCancelamento($xmlString);
                } elseif ($tipo === 'gerar_nfse') {
                    $xmlAssinado = $signature->assinarGerarNfse($xmlString);
                } else {
                    $xmlAssinado = $signature->assinarLoteRPS($xmlString);
                }

                jsonResponse(['success' => true, 'xml' => $xmlAssinado]);

            } elseif ($action === 'verificar') {
                $info = $signature->verificarCertificado();
                jsonResponse(['success' => true, 'data' => $info]);
            }

        } catch (Exception $e) {
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        try {
            $signature = new XMLSignature();
            $info = $signature->getInfoCertificado();
            jsonResponse(['success' => true, 'data' => $info]);

        } catch (Exception $e) {
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
}
?>