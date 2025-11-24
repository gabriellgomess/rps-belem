<?php
// api/signature-manual.php
// Assinatura XML manual para consultas (URI vazio)

require_once 'config.php';

class ManualXMLSignature {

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
     * Assina XML de consulta COM URI vazio (manualmente)
     */
    public function assinarConsultaManual($xmlString) {
        try {
            logMessage("Iniciando assinatura manual de Consulta de Lote (URI vazio)");

            // Carrega o XML
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = false;
            $dom->loadXML($xmlString);

            $consultaNode = $dom->getElementsByTagName('ConsultarLoteRpsEnvio')->item(0);
            if (!$consultaNode) {
                throw new Exception("Elemento ConsultarLoteRpsEnvio não encontrado");
            }

            // 1. Canonicaliza o XML (C14N) para calcular o digest
            $canonicalXML = $consultaNode->C14N(false, false);

            // 2. Calcula SHA1 do XML canonicalizado
            $digestValue = base64_encode(sha1($canonicalXML, true));

            logMessage("DigestValue calculado: {$digestValue}");

            // 3. Monta o SignedInfo COM URI VAZIO
            $signedInfoXML = '<SignedInfo xmlns="http://www.w3.org/2000/09/xmldsig#">' .
                '<CanonicalizationMethod Algorithm="http://www.w3.org/TR/2001/REC-xml-c14n-20010315"/>' .
                '<SignatureMethod Algorithm="http://www.w3.org/2000/09/xmldsig#rsa-sha1"/>' .
                '<Reference URI="">' .  // URI VAZIO!
                    '<Transforms>' .
                        '<Transform Algorithm="http://www.w3.org/2000/09/xmldsig#enveloped-signature"/>' .
                        '<Transform Algorithm="http://www.w3.org/TR/2001/REC-xml-c14n-20010315"/>' .
                    '</Transforms>' .
                    '<DigestMethod Algorithm="http://www.w3.org/2000/09/xmldsig#sha1"/>' .
                    '<DigestValue>' . $digestValue . '</DigestValue>' .
                '</Reference>' .
            '</SignedInfo>';

            // 4. Canonicaliza o SignedInfo
            $signedInfoDom = new DOMDocument();
            $signedInfoDom->loadXML($signedInfoXML);
            $canonicalSignedInfo = $signedInfoDom->documentElement->C14N(false, false);

            logMessage("SignedInfo canonicalizado (primeiros 100 chars): " . substr($canonicalSignedInfo, 0, 100));

            // 5. Lê o certificado e assina
            $certContent = file_get_contents($this->certPath);
            $certs = array();

            if (!openssl_pkcs12_read($certContent, $certs, $this->certPassword)) {
                throw new Exception("Erro ao ler certificado. Senha incorreta ou arquivo corrompido.");
            }

            // 6. Assina o SignedInfo com RSA-SHA1
            $privateKey = openssl_pkey_get_private($certs['pkey']);
            if (!$privateKey) {
                throw new Exception("Erro ao carregar chave privada");
            }

            $signature = '';
            if (!openssl_sign($canonicalSignedInfo, $signature, $privateKey, OPENSSL_ALGO_SHA1)) {
                throw new Exception("Erro ao assinar dados");
            }

            $signatureValue = base64_encode($signature);

            logMessage("SignatureValue gerado (primeiros 50 chars): " . substr($signatureValue, 0, 50));

            // 7. Extrai certificado público (sem headers)
            $certData = $certs['cert'];
            $certLines = explode("\n", $certData);
            $certBase64 = '';
            foreach ($certLines as $line) {
                $line = trim($line);
                if ($line && $line !== '-----BEGIN CERTIFICATE-----' && $line !== '-----END CERTIFICATE-----') {
                    $certBase64 .= $line;
                }
            }

            // 8. Monta a assinatura completa
            $signatureXML = '<Signature xmlns="http://www.w3.org/2000/09/xmldsig#">' .
                $signedInfoXML .  // Já tem o namespace, mas vamos remover para não duplicar
                '<SignatureValue>' . $signatureValue . '</SignatureValue>' .
                '<KeyInfo>' .
                    '<X509Data>' .
                        '<X509Certificate>' . $certBase64 . '</X509Certificate>' .
                    '</X509Data>' .
                '</KeyInfo>' .
            '</Signature>';

            // Remove o xmlns do SignedInfo (já está no Signature)
            $signatureXML = str_replace('<SignedInfo xmlns="http://www.w3.org/2000/09/xmldsig#">', '<SignedInfo>', $signatureXML);

            // 9. Insere a assinatura no XML original
            $signatureDom = new DOMDocument();
            $signatureDom->loadXML($signatureXML);
            $signatureNode = $dom->importNode($signatureDom->documentElement, true);

            $consultaNode->appendChild($signatureNode);

            $xmlAssinado = $dom->saveXML();

            logMessage("XML de Consulta assinado manualmente com sucesso (URI vazio)");

            return $xmlAssinado;

        } catch (Exception $e) {
            logMessage("Erro ao assinar consulta manualmente: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
}
?>
