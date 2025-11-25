/**
 * API Client - Cliente para comunicação com backend PHP
 * NFS-e Belém/PA
 */

class APIClient {
    constructor(baseURL = 'api/') {
        this.baseURL = baseURL;
        this.headers = {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        };
    }

    /**
     * Método genérico para requisições HTTP
     */
    async request(endpoint, options = {}) {
        const url = this.baseURL + endpoint;

        try {
            const config = {
                method: options.method || 'GET',
                headers: { ...this.headers, ...options.headers },
                ...options
            };

            // Adiciona body se existir
            if (options.body) {
                config.body = JSON.stringify(options.body);
            }

            const response = await fetch(url, config);

            // Tenta fazer parse do JSON
            let data;
            const contentType = response.headers.get('content-type');

            if (contentType && contentType.includes('application/json')) {
                data = await response.json();
            } else {
                const text = await response.text();
                console.warn('Resposta não é JSON:', text);
                data = { success: false, message: 'Resposta inválida do servidor' };
            }

            // Se resposta não for OK, lança erro
            if (!response.ok) {
                throw new Error(data.message || `HTTP Error: ${response.status}`);
            }

            return data;

        } catch (error) {
            console.error('Erro na requisição:', error);
            throw error;
        }
    }

    /**
     * Método GET
     */
    async get(endpoint, params = {}) {
        const queryString = new URLSearchParams(params).toString();
        const url = queryString ? `${endpoint}?${queryString}` : endpoint;

        return this.request(url, { method: 'GET' });
    }

    /**
     * Método POST
     */
    async post(endpoint, body = {}) {
        return this.request(endpoint, {
            method: 'POST',
            body: body
        });
    }

    /**
     * Método PUT
     */
    async put(endpoint, body = {}) {
        return this.request(endpoint, {
            method: 'PUT',
            body: body
        });
    }

    /**
     * Método DELETE
     */
    async delete(endpoint) {
        return this.request(endpoint, { method: 'DELETE' });
    }

    // ===================================
    // ENDPOINTS ESPECÍFICOS - RPS
    // ===================================

    /**
     * Busca RPS pendentes com paginação e filtros de data
     */
    async getRpsPendentes(limite = 50, offset = 0, dataInicio = null, dataFim = null) {
        const params = { action: 'pendentes', limite, offset };
        if (dataInicio) params.data_inicio = dataInicio;
        if (dataFim) params.data_fim = dataFim;
        return this.get('rps.php', params);
    }

    /**
     * Busca RPS por número
     */
    async getRpsByNumero(numero, serie = 'NF') {
        return this.get('rps.php', { action: 'buscar', numero, serie });
    }

    /**
     * Busca estatísticas dos RPS
     */
    async getEstatisticas() {
        return this.get('rps.php', { action: 'estatisticas' });
    }

    // ===================================
    // ENDPOINTS ESPECÍFICOS - CERTIFICADO
    // ===================================

    /**
     * Verifica certificado digital
     */
    async verificarCertificado() {
        return this.get('signature.php', { action: 'verificar' });
    }

    /**
     * Obtém informações do certificado
     */
    async getInfoCertificado() {
        return this.get('signature.php');
    }

    // ===================================
    // ENDPOINTS ESPECÍFICOS - TRANSMISSÃO
    // ===================================

    /**
     * Processa e transmite lote de RPS
     */
    async processarLote(prestador, limite = 50, sincrono = false) {
        return this.post('process-nfse.php', {
            action: 'processar_lote',
            prestador: prestador,
            limite: limite,
            sincrono: sincrono
        });
    }

    /**
     * Consulta lote por protocolo
     */
    async consultarLote(protocolo, prestador) {
        return this.post('process-nfse.php', {
            action: 'consultar_lote',
            protocolo: protocolo,
            prestador: prestador
        });
    }

    // ===================================
    // ENDPOINTS ESPECÍFICOS - SOAP
    // ===================================

    /**
     * Envia lote de RPS (assíncrono)
     */
    async enviarLote(xmlAssinado) {
        return this.post('soap-client.php', {
            action: 'enviar_lote',
            xml: xmlAssinado
        });
    }

    /**
     * Envia lote de RPS (síncrono)
     */
    async enviarLoteSincrono(xmlAssinado) {
        return this.post('soap-client.php', {
            action: 'enviar_lote_sincrono',
            xml: xmlAssinado
        });
    }

    /**
     * Consulta lote via SOAP
     */
    async consultarLoteSoap(protocolo, cnpj, inscricaoMunicipal = '') {
        return this.post('soap-client.php', {
            action: 'consultar_lote',
            protocolo: protocolo,
            cnpj: cnpj,
            inscricao_municipal: inscricaoMunicipal
        });
    }

    /**
     * Consulta NFS-e por RPS via SOAP
     */
    async consultarNfsePorRps(numeroRps, serieRps, tipo, cnpj, inscricaoMunicipal = '') {
        return this.post('soap-client.php', {
            action: 'consultar_nfse_rps',
            numero_rps: numeroRps,
            serie_rps: serieRps,
            tipo: tipo,
            cnpj: cnpj,
            inscricao_municipal: inscricaoMunicipal
        });
    }

    /**
     * Cancela NFS-e
     */
    async cancelarNfse(xmlCancelamento) {
        return this.post('soap-client.php', {
            action: 'cancelar_nfse',
            xml: xmlCancelamento
        });
    }

    /**
     * Gera NFS-e (Avulsa)
     */
    async gerarNfse(xmlAssinado) {
        return this.post('soap-client.php', {
            action: 'gerar_nfse',
            xml: xmlAssinado
        });
    }

    /**
     * Consulta NFS-e por Faixa
     */
    async consultarNfseFaixa(numeroInicial, numeroFinal, pagina, cnpj, inscricaoMunicipal) {
        return this.post('soap-client.php', {
            action: 'consultar_nfse_faixa',
            numero_inicial: numeroInicial,
            numero_final: numeroFinal,
            pagina: pagina,
            cnpj: cnpj,
            inscricao_municipal: inscricaoMunicipal
        });
    }

    /**
     * Lista métodos disponíveis no webservice
     */
    async listarMetodos() {
        return this.get('soap-client.php');
    }

    // ===================================
    // ENDPOINTS - EMPRESA
    // ===================================

    /**
     * Busca dados da empresa
     */
    async buscarEmpresa() {
        return this.get('empresa.php');
    }

    // ===================================
    // ENDPOINTS ESPECÍFICOS - XML
    // ===================================

    /**
     * Gera XML de lote
     */
    async gerarXmlLote(rpsArray, numeroLote, prestador) {
        return this.post('xml-generator.php', {
            action: 'gerar_lote', // Explicit action
            rps_array: rpsArray,
            numero_lote: numeroLote,
            prestador: prestador
        });
    }

    /**
     * Gera XML de cancelamento
     */
    async gerarXmlCancelamento(numeroNfse, codigoCancelamento, prestador) {
        return this.post('xml-generator.php', {
            action: 'gerar_cancelamento',
            numero_nfse: numeroNfse,
            codigo_cancelamento: codigoCancelamento,
            prestador: prestador
        });
    }

    /**
     * Gera XML de NFS-e Avulsa
     */
    async gerarXmlNfse(rpsData, prestador) {
        return this.post('xml-generator.php', {
            action: 'gerar_nfse',
            rps_data: rpsData,
            prestador: prestador
        });
    }

    /**
     * Assina XML
     */
    async assinarXml(xml, tipo = 'lote') {
        return this.post('signature.php', {
            action: 'assinar',
            xml: xml,
            tipo: tipo
        });
    }
}

// ===================================
// UTILIDADES
// ===================================

/**
 * Formata CNPJ
 */
function formatarCNPJ(cnpj) {
    if (!cnpj) return '';

    cnpj = cnpj.replace(/\D/g, '');

    if (cnpj.length === 14) {
        return cnpj.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');
    }

    return cnpj;
}

/**
 * Remove formatação de CNPJ/CPF
 */
function limparCNPJ(cnpj) {
    if (!cnpj) return '';
    return cnpj.replace(/\D/g, '');
}

/**
 * Formata valor monetário
 */
function formatarMoeda(valor) {
    if (valor === null || valor === undefined) return 'R$ 0,00';

    const numero = parseFloat(valor);

    if (isNaN(numero)) return 'R$ 0,00';

    return numero.toLocaleString('pt-BR', {
        style: 'currency',
        currency: 'BRL'
    });
}

/**
 * Formata data
 */
function formatarData(data) {
    if (!data) return '';

    const d = new Date(data);

    if (isNaN(d.getTime())) return '';

    return d.toLocaleDateString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

/**
 * Exibe notificação toast
 */
function showToast(message, type = 'info', duration = 5000) {
    // Remove toast anterior se existir
    const existingToast = document.querySelector('.toast-notification');
    if (existingToast) {
        existingToast.remove();
    }

    // Define cores por tipo
    const colors = {
        success: 'bg-green-500',
        error: 'bg-red-500',
        warning: 'bg-yellow-500',
        info: 'bg-blue-500'
    };

    const icons = {
        success: 'fa-check-circle',
        error: 'fa-exclamation-circle',
        warning: 'fa-exclamation-triangle',
        info: 'fa-info-circle'
    };

    // Cria elemento toast
    const toast = document.createElement('div');
    toast.className = `toast-notification fixed top-4 right-4 ${colors[type]} text-white px-6 py-4 rounded-lg shadow-lg flex items-center space-x-3 z-50 animate-slide-in`;
    toast.innerHTML = `
        <i class="fas ${icons[type]} text-xl"></i>
        <span class="font-semibold">${message}</span>
        <button onclick="this.parentElement.remove()" class="ml-4 text-white hover:text-gray-200">
            <i class="fas fa-times"></i>
        </button>
    `;

    document.body.appendChild(toast);

    // Remove automaticamente após duração
    if (duration > 0) {
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(100%)';
            setTimeout(() => toast.remove(), 300);
        }, duration);
    }
}

/**
 * Exibe/esconde modal de loading
 */
function toggleLoading(show, message = 'Processando...') {
    const modal = document.getElementById('modal-loading');
    const messageEl = document.getElementById('loading-message');

    if (!modal) return;

    if (show) {
        messageEl.textContent = message;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    } else {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

/**
 * Valida CNPJ
 */
function validarCNPJ(cnpj) {
    cnpj = limparCNPJ(cnpj);

    if (cnpj.length !== 14) return false;

    // Elimina CNPJs invalidos conhecidos
    if (/^(\d)\1+$/.test(cnpj)) return false;

    // Valida DVs
    let tamanho = cnpj.length - 2;
    let numeros = cnpj.substring(0, tamanho);
    const digitos = cnpj.substring(tamanho);
    let soma = 0;
    let pos = tamanho - 7;

    for (let i = tamanho; i >= 1; i--) {
        soma += numeros.charAt(tamanho - i) * pos--;
        if (pos < 2) pos = 9;
    }

    let resultado = soma % 11 < 2 ? 0 : 11 - soma % 11;
    if (resultado != digitos.charAt(0)) return false;

    tamanho = tamanho + 1;
    numeros = cnpj.substring(0, tamanho);
    soma = 0;
    pos = tamanho - 7;

    for (let i = tamanho; i >= 1; i--) {
        soma += numeros.charAt(tamanho - i) * pos--;
        if (pos < 2) pos = 9;
    }

    resultado = soma % 11 < 2 ? 0 : 11 - soma % 11;
    if (resultado != digitos.charAt(1)) return false;

    return true;
}

/**
 * Adiciona CSS para animação de slide-in do toast
 */
const style = document.createElement('style');
style.textContent = `
    @keyframes slide-in {
        from {
            opacity: 0;
            transform: translateX(100%);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }
    .animate-slide-in {
        animation: slide-in 0.3s ease-out;
    }
`;
document.head.appendChild(style);
