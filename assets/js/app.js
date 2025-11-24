/**
 * APP.JS - Lógica Principal da Aplicação
 * NFS-e Belém/PA - Sistema de Gestão
 */

// ===================================
// VARIÁVEIS GLOBAIS
// ===================================

const api = new APIClient();
let rpsSelecionados = [];
let dadosEmpresa = {
    nome: 'Empresa Exemplo LTDA',
    cnpj: '00000000000000',
    inscricao_municipal: ''
};

// Variáveis de paginação
let paginacaoAtual = {
    pagina: 1,
    itensPorPagina: 50,
    totalItens: 0,
    totalPaginas: 1
};

// ===================================
// INICIALIZAÇÃO
// ===================================

document.addEventListener('DOMContentLoaded', function () {
    console.log('Sistema NFS-e Belém iniciado');

    // Carrega dados iniciais
    carregarDadosIniciais();

    // Configura eventos
    configurarEventos();

    // Adiciona log inicial
    adicionarLog('Sistema inicializado com sucesso');
});

/**
 * Carrega dados iniciais da aplicação
 */
async function carregarDadosIniciais() {
    try {
        // Carrega dados da empresa
        await carregarDadosEmpresa();

        // Carrega informações do certificado
        await carregarInfoCertificado();

        // Carrega estatísticas
        await atualizarDashboard();

        // Carrega RPS pendentes
        await carregarRpsPendentes();

        // Carrega últimas atividades
        await carregarUltimasAtividades();

    } catch (error) {
        console.error('Erro ao carregar dados iniciais:', error);
        adicionarLog('Erro ao carregar dados iniciais: ' + error.message, 'ERROR');
    }
}

/**
 * Configura eventos dos elementos
 */
function configurarEventos() {
    // Máscara de CNPJ
    const cnpjInputs = document.querySelectorAll('input[type="text"][id*="cnpj"]');
    cnpjInputs.forEach(input => {
        input.addEventListener('input', function (e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length <= 14) {
                e.target.value = formatarCNPJ(value);
            }
        });
    });
}

// ===================================
// GESTÃO DE ABAS
// ===================================

/**
 * Troca entre abas
 */
function trocarAba(nomeAba) {
    // Remove classe active de todos os botões
    const botoes = document.querySelectorAll('.tab-btn');
    botoes.forEach(btn => btn.classList.remove('active'));

    // Esconde todos os conteúdos
    const conteudos = document.querySelectorAll('.tab-content');
    conteudos.forEach(content => content.classList.add('hidden'));

    // Ativa aba selecionada
    const botaoAtivo = Array.from(botoes).find(btn =>
        btn.getAttribute('onclick').includes(nomeAba)
    );
    if (botaoAtivo) {
        botaoAtivo.classList.add('active');
    }

    // Mostra conteúdo da aba
    const conteudoAba = document.getElementById('aba-' + nomeAba);
    if (conteudoAba) {
        conteudoAba.classList.remove('hidden');
    }

    // Carrega dados específicos da aba
    switch (nomeAba) {
        case 'dashboard':
            atualizarDashboard();
            break;
        case 'rps':
            carregarRpsPendentes();
            break;
        case 'historico':
            carregarHistorico();
            break;
        case 'configuracoes':
            carregarInfoCertificado();
            break;
    }

    adicionarLog(`Aba "${nomeAba}" acessada`);
}

// ===================================
// DASHBOARD
// ===================================

/**
 * Atualiza dados do dashboard
 */
async function atualizarDashboard() {
    try {
        adicionarLog('Atualizando dashboard...');
        toggleLoading(true, 'Carregando estatísticas...');

        const response = await api.getEstatisticas();

        if (response.success) {
            const stats = response.data;

            // Atualiza cards de estatísticas
            document.getElementById('stat-total').textContent = stats.total || 0;
            document.getElementById('stat-pendentes').textContent = stats.pendentes || 0;
            document.getElementById('stat-transmitidos').textContent = stats.transmitidos || 0;
            document.getElementById('stat-valor').textContent = formatarMoeda(stats.valor_total || 0);

            adicionarLog('Dashboard atualizado com sucesso');
        } else {
            throw new Error(response.message || 'Erro ao carregar estatísticas');
        }

    } catch (error) {
        console.error('Erro ao atualizar dashboard:', error);
        showToast('Erro ao carregar estatísticas: ' + error.message, 'error');
        adicionarLog('Erro ao atualizar dashboard: ' + error.message, 'ERROR');
    } finally {
        toggleLoading(false);
    }
}

/**
 * Carrega dados da empresa do banco
 */
async function carregarDadosEmpresa() {
    try {
        const response = await api.buscarEmpresa();
        console.log('Resposta buscarEmpresa:', response);

        if (response.success && response.empresa) {
            // Atualiza objeto global
            dadosEmpresa = {
                nome: response.empresa.razao_social || response.empresa.fantasia,
                cnpj: response.empresa.cnpj,
                inscricao_municipal: response.empresa.inscricao_municipal || ''
            };

            // Preenche campos do formulário de transmissão
            const cnpjField = document.getElementById('prestador-cnpj');
            const imField = document.getElementById('prestador-im');

            if (cnpjField && dadosEmpresa.cnpj) {
                cnpjField.value = formatarCNPJ(dadosEmpresa.cnpj);
            }

            if (imField && dadosEmpresa.inscricao_municipal) {
                imField.value = dadosEmpresa.inscricao_municipal;
            }

            console.log('Dados da empresa carregados:', dadosEmpresa);
            adicionarLog(`Empresa carregada: ${dadosEmpresa.nome} (CNPJ: ${dadosEmpresa.cnpj})`);
        } else {
            console.warn('Resposta de empresa sem dados:', response);
            adicionarLog('Aviso: Dados da empresa não retornados pela API', 'WARNING');
        }
    } catch (error) {
        console.error('Erro ao carregar dados da empresa:', error);
        adicionarLog('Erro ao carregar dados da empresa: ' + error.message, 'WARNING');
    }
}

/**
 * Carrega últimas atividades
 */
async function carregarUltimasAtividades() {
    const container = document.getElementById('ultimas-atividades');

    if (!container) return;

    try {
        // Por enquanto, mostra mensagem estática
        // Futuramente pode ser integrado com tabela de logs do banco
        container.innerHTML = `
            <div class="flex items-center space-x-3 p-3 bg-gray-50 rounded-lg">
                <i class="fas fa-info-circle text-blue-500"></i>
                <div>
                    <p class="text-sm font-semibold text-gray-700">Sistema iniciado</p>
                    <p class="text-xs text-gray-500">${formatarData(new Date())}</p>
                </div>
            </div>
            <div class="flex items-center space-x-3 p-3 bg-gray-50 rounded-lg">
                <i class="fas fa-check-circle text-green-500"></i>
                <div>
                    <p class="text-sm font-semibold text-gray-700">Aguardando transmissões</p>
                    <p class="text-xs text-gray-500">Nenhuma atividade recente</p>
                </div>
            </div>
        `;

    } catch (error) {
        console.error('Erro ao carregar atividades:', error);
        container.innerHTML = `
            <p class="text-gray-500 text-center py-4">
                <i class="fas fa-exclamation-triangle mr-2"></i>
                Erro ao carregar atividades
            </p>
        `;
    }
}

// ===================================
// RPS PENDENTES
// ===================================

/**
 * Carrega lista de RPS pendentes com paginação
 */
async function carregarRpsPendentes(pagina = 1) {
    const tbody = document.getElementById('tbody-rps');

    if (!tbody) return;

    try {
        adicionarLog('Carregando RPS pendentes...');
        toggleLoading(true, 'Carregando RPS...');

        // Limpa seleção ao carregar nova página
        rpsSelecionados = [];
        const selectAll = document.getElementById('select-all');
        if (selectAll) selectAll.checked = false;

        tbody.innerHTML = `
            <tr>
                <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                    <i class="fas fa-spinner fa-spin text-3xl mb-2"></i>
                    <p>Carregando RPS...</p>
                </td>
            </tr>
        `;

        // Calcula offset
        const offset = (pagina - 1) * paginacaoAtual.itensPorPagina;

        const response = await api.getRpsPendentes(paginacaoAtual.itensPorPagina, offset);

        if (response.success && response.data) {
            const rpsArray = response.data;
            const pagination = response.pagination;

            // Atualiza informações de paginação
            if (pagination) {
                paginacaoAtual.totalItens = pagination.total;
                paginacaoAtual.totalPaginas = pagination.total_paginas;
                paginacaoAtual.pagina = pagina;
                atualizarControlesPaginacao();
            }

            if (rpsArray.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-gray-500">
                            <i class="fas fa-inbox text-4xl mb-3 text-gray-300"></i>
                            <p class="font-semibold">Nenhum RPS pendente</p>
                            <p class="text-sm">Todos os RPS foram transmitidos</p>
                        </td>
                    </tr>
                `;
            } else {
                tbody.innerHTML = '';

                rpsArray.forEach(rps => {
                    // Formata a data
                    let dataFormatada = 'N/A';
                    if (rps.Data) {
                        try {
                            // Se vier como objeto DateTime do SQL Server
                            if (typeof rps.Data === 'object' && rps.Data.date) {
                                const data = new Date(rps.Data.date);
                                dataFormatada = data.toLocaleDateString('pt-BR');
                            }
                            // Se vier como string ISO
                            else if (typeof rps.Data === 'string') {
                                const data = new Date(rps.Data);
                                dataFormatada = data.toLocaleDateString('pt-BR');
                            }
                        } catch (e) {
                            dataFormatada = 'N/A';
                        }
                    }

                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-gray-50 transition duration-150';
                    tr.innerHTML = `
                        <td class="px-4 py-3">
                            <input type="checkbox" class="rps-checkbox" data-numero="${rps.Numero}" data-serie="${rps.Serie}" onchange="atualizarSelecao()">
                        </td>
                        <td class="px-4 py-3 font-semibold text-gray-800">${rps.Numero}</td>
                        <td class="px-4 py-3 text-gray-600">${rps.Serie || 'NF'}</td>
                        <td class="px-4 py-3 text-gray-600 text-sm whitespace-nowrap">${dataFormatada}</td>
                        <td class="px-4 py-3 text-gray-600 text-sm truncate" style="max-width: 200px;" title="${rps.Descricao || 'N/A'}">
                            ${rps.Descricao || 'N/A'}
                        </td>
                        <td class="px-4 py-3 font-semibold text-green-600">${formatarMoeda(rps.Valor)}</td>
                        <td class="px-4 py-3 text-gray-600">${formatarMoeda(rps.Imposto)}</td>
                        <td class="px-4 py-3">
                            <div class="flex space-x-2">
                                <button onclick="visualizarRps(${rps.Numero}, '${rps.Serie}')" class="text-blue-500 hover:text-blue-700" title="Visualizar">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </td>
                    `;
                    tbody.appendChild(tr);

                //     <button onclick="gerarNotaAvulsa(${rps.Numero}, '${rps.Serie}')" class="text-green-500 hover:text-green-700" title="Gerar Nota Avulsa">
                //     <i class="fas fa-magic"></i>
                // </button>
                });

                adicionarLog(`${rpsArray.length} RPS pendentes carregados (Página ${pagina}/${paginacaoAtual.totalPaginas})`);
            }
        } else {
            throw new Error(response.message || 'Erro ao carregar RPS');
        }

    } catch (error) {
        console.error('Erro ao carregar RPS:', error);
        tbody.innerHTML = `
           <tr>
                <td colspan="8" class="px-4 py-8 text-center text-red-500">
                    <i class="fas fa-exclamation-circle text-3xl mb-2"></i>
                    <p>Erro ao carregar RPS: ${error.message}</p>
                </td>
            </tr>
        `;
    } finally {
        toggleLoading(false);
    }
}

/**
 * Gera Nota Fiscal Avulsa a partir de um RPS
 */
async function gerarNotaAvulsa(numero, serie) {
    const result = await Swal.fire({
        title: 'Gerar Nota Avulsa',
        text: `Deseja gerar a NFS-e para o RPS ${numero}?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sim, gerar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#6b7280'
    });

    if (!result.isConfirmed) {
        return;
    }

    try {
        toggleLoading(true, 'Buscando dados do RPS...');
        
        // 1. Busca dados completos do RPS
        const rpsResponse = await api.getRpsByNumero(numero, serie);
        if (!rpsResponse.success || !rpsResponse.data) {
            throw new Error('RPS não encontrado');
        }
        
        const rpsCompleto = rpsResponse.data;
        
        // Mapeia dados para o formato esperado pelo XMLGenerator
        // (Adaptação necessária pois o banco retorna flat e o gerador espera aninhado)
        const rpsFormatado = mapearRpsParaXml(rpsCompleto);

        toggleLoading(true, 'Gerando XML...');
        adicionarLog(`Gerando XML para RPS ${numero}`);

        // 2. Gera XML
        const xmlResponse = await api.gerarXmlNfse(rpsFormatado, dadosEmpresa);
        
        if (!xmlResponse.success || !xmlResponse.xml) {
            throw new Error(xmlResponse.message || 'Erro ao gerar XML');
        }

        // 3. Assina XML
        toggleLoading(true, 'Assinando requisição...');
        const signResponse = await api.assinarXml(xmlResponse.xml, 'gerar_nfse');

        if (!signResponse.success || !signResponse.xml) {
            throw new Error(signResponse.message || 'Erro ao assinar XML');
        }

        // 4. Envia
        toggleLoading(true, 'Enviando para prefeitura...');
        const response = await api.gerarNfse(signResponse.xml);

        if (response.success) {
            mostrarResultadoConsulta(response.data, 'geracao');
            showToast('Nota Fiscal gerada com sucesso!', 'success');
            adicionarLog(`NFS-e gerada para RPS ${numero}`);
            // Atualiza lista
            carregarRpsPendentes(paginacaoAtual.pagina);
        } else {
            throw new Error(response.message || 'Erro ao gerar NFS-e');
        }

    } catch (error) {
        console.error('Erro ao gerar NFS-e:', error);
        showToast('Erro: ' + error.message, 'error');
        adicionarLog('Erro ao gerar NFS-e: ' + error.message, 'ERROR');
        
        // Mostra erro na tela de consulta para facilitar debug
        const container = document.getElementById('resultado-consulta');
        const conteudo = document.getElementById('consulta-conteudo');
        if (container && conteudo) {
            container.classList.remove('hidden');
            conteudo.innerHTML = `
                <div class="bg-red-50 border-l-4 border-red-500 p-4">
                    <p class="font-bold text-red-700">Erro na Geração:</p>
                    <p class="text-red-600">${error.message}</p>
                </div>
            `;
            // Troca para aba de consulta para ver o erro
            trocarAba('consultar');
        }
    } finally {
        toggleLoading(false);
    }
}

/**
 * Mapeia dados do banco para formato do XMLGenerator
 */
function mapearRpsParaXml(rps) {
    // Cria estrutura básica
    const dados = { ...rps };
    
    // Mapeia Tomador se houver campos
    // Tenta adivinhar nomes de colunas comuns
    if (rps.TomadorCpfCnpj || rps.TomadorCnpj || rps.TomadorCpf) {
        dados.tomador = {
            cpf_cnpj: rps.TomadorCpfCnpj || rps.TomadorCnpj || rps.TomadorCpf,
            razao_social: rps.TomadorRazaoSocial || rps.TomadorNome,
            inscricao_municipal: rps.TomadorInscricaoMunicipal,
            endereco: {
                logradouro: rps.TomadorLogradouro || rps.TomadorEndereco,
                numero: rps.TomadorNumero,
                bairro: rps.TomadorBairro,
                cep: rps.TomadorCep,
                codigo_municipio: rps.TomadorCodigoMunicipio || '1501402', // Default Belém
                uf: rps.TomadorUf || 'PA'
            }
        };
    }
    
    return dados;
}
/**
 * Atualiza os controles visuais de paginação
 */
function atualizarControlesPaginacao() {
    // Atualiza textos
    const paginaAtualEl = document.getElementById('pagina-atual');
    const totalPaginasEl = document.getElementById('total-paginas');
    const totalRpsEl = document.getElementById('total-rps-pendentes');

    if (paginaAtualEl) paginaAtualEl.textContent = paginacaoAtual.pagina;
    if (totalPaginasEl) totalPaginasEl.textContent = paginacaoAtual.totalPaginas;
    if (totalRpsEl) totalRpsEl.textContent = paginacaoAtual.totalItens;

    // Atualiza estado dos botões
    const btnAnterior = document.getElementById('btn-pagina-anterior');
    const btnProxima = document.getElementById('btn-proxima-pagina');

    if (btnAnterior) btnAnterior.disabled = paginacaoAtual.pagina <= 1;
    if (btnProxima) btnProxima.disabled = paginacaoAtual.pagina >= paginacaoAtual.totalPaginas;
}

/**
 * Vai para a página anterior
 */
function paginaAnterior() {
    if (paginacaoAtual.pagina > 1) {
        carregarRpsPendentes(paginacaoAtual.pagina - 1);
    }
}

/**
 * Vai para a próxima página
 */
function proximaPagina() {
    if (paginacaoAtual.pagina < paginacaoAtual.totalPaginas) {
        carregarRpsPendentes(paginacaoAtual.pagina + 1);
    }
}

/**
 * Muda a quantidade de itens por página
 */
function mudarItensPorPagina() {
    const select = document.getElementById('itens-por-pagina');
    if (select) {
        paginacaoAtual.itensPorPagina = parseInt(select.value);
        paginacaoAtual.pagina = 1; // Volta para primeira página
        carregarRpsPendentes(1);
    }
}

/**
 * Seleciona/deseleciona todos os RPS
 */
function selecionarTodos() {
    const selectAll = document.getElementById('select-all');
    const checkboxes = document.querySelectorAll('.rps-checkbox');

    checkboxes.forEach(checkbox => {
        checkbox.checked = selectAll.checked;
    });

    atualizarSelecao();
}

/**
 * Atualiza contador de RPS selecionados
 */
function atualizarSelecao() {
    const checkboxes = document.querySelectorAll('.rps-checkbox:checked');
    const contador = document.getElementById('rps-selecionados');

    rpsSelecionados = Array.from(checkboxes).map(cb => ({
        numero: cb.dataset.numero,
        serie: cb.dataset.serie
    }));

    if (contador) {
        contador.textContent = rpsSelecionados.length;
    }
}

/**
 * Visualiza detalhes de um RPS
 */
async function visualizarRps(numero, serie) {
    try {
        toggleLoading(true, 'Carregando RPS...');

        const response = await api.getRpsByNumero(numero, serie);

        if (response.success && response.data) {
            const rps = response.data;

            const detalhes = `
                <div class="space-y-2">
                    <h4 class="font-bold text-lg mb-3">RPS #${rps.Numero} - ${rps.Serie}</h4>
                    <p><strong>Descrição:</strong> ${rps.Descricao || 'N/A'}</p>
                    <p><strong>Valor:</strong> ${formatarMoeda(rps.Valor)}</p>
                    <p><strong>Alíquota:</strong> ${rps.Aliquota}%</p>
                    <p><strong>ISS:</strong> ${formatarMoeda(rps.Imposto)}</p>
                    <p><strong>Código Atividade:</strong> ${rps.CodigoAtividade || 'N/A'}</p>
                    <hr class="my-3">
                    <p><strong>PIS:</strong> ${formatarMoeda(rps.V_Pis || 0)}</p>
                    <p><strong>COFINS:</strong> ${formatarMoeda(rps.V_Confins || 0)}</p>
                    <p><strong>INSS:</strong> ${formatarMoeda(rps.V_INSS || 0)}</p>
                    <p><strong>IR:</strong> ${formatarMoeda(rps.V_IR || 0)}</p>
                    <p><strong>CSLL:</strong> ${formatarMoeda(rps.V_CSLL || 0)}</p>
                </div>
            `;

            // Mostra detalhes em modal SweetAlert2
            Swal.fire({
                title: `RPS #${rps.Numero} - ${rps.Serie}`,
                html: detalhes,
                icon: 'info',
                width: 600,
                confirmButtonText: 'Fechar',
                confirmButtonColor: '#3b82f6'
            });

        } else {
            throw new Error(response.message || 'RPS não encontrado');
        }

    } catch (error) {
        console.error('Erro ao visualizar RPS:', error);
        showToast('Erro ao carregar RPS: ' + error.message, 'error');
    } finally {
        toggleLoading(false);
    }
}

/**
 * Filtra RPS por número e série
 */
function filtrarRps() {
    const numero = document.getElementById('filtro-numero').value;
    const serie = document.getElementById('filtro-serie').value;

    const linhas = document.querySelectorAll('#tbody-rps tr');

    linhas.forEach(linha => {
        const numeroTd = linha.cells[1]?.textContent;
        const serieTd = linha.cells[2]?.textContent;

        const matchNumero = !numero || numeroTd?.includes(numero);
        const matchSerie = !serie || serieTd?.toLowerCase().includes(serie.toLowerCase());

        if (matchNumero && matchSerie) {
            linha.style.display = '';
        } else {
            linha.style.display = 'none';
        }
    });
}

// ===================================
// TRANSMISSÃO
// ===================================

/**
 * Transmite RPS selecionados
 */
async function transmitirSelecionados() {
    if (rpsSelecionados.length === 0) {
        showToast('Nenhum RPS selecionado', 'warning');
        return;
    }

    const result = await Swal.fire({
        title: 'Transmitir RPS',
        text: `Deseja transmitir ${rpsSelecionados.length} RPS selecionados?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sim, transmitir',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#6b7280'
    });

    if (!result.isConfirmed) {
        return;
    }

    // Preenche dados no formulário de transmissão e troca para aba
    document.getElementById('qtd-rps').value = rpsSelecionados.length;
    trocarAba('transmitir');

    showToast(`${rpsSelecionados.length} RPS prontos para transmissão`, 'info');
}

/**
 * Inicia processo de transmissão
 */
async function iniciarTransmissao() {
    try {
        // Validações
        const cnpj = limparCNPJ(document.getElementById('prestador-cnpj').value);
        const inscricaoMunicipal = document.getElementById('prestador-im').value;
        const qtdRps = parseInt(document.getElementById('qtd-rps').value);
        const modo = document.querySelector('input[name="modo"]:checked').value;

        if (!cnpj || !validarCNPJ(cnpj)) {
            showToast('CNPJ inválido', 'error');
            return;
        }

        if (qtdRps <= 0 || qtdRps > 50) {
            showToast('Quantidade de RPS deve ser entre 1 e 50', 'error');
            return;
        }

        const result = await Swal.fire({
            title: 'Confirmar Transmissão',
            html: `
                <div class="text-left">
                    <p><strong>Quantidade de RPS:</strong> ${qtdRps}</p>
                    <p><strong>Modo:</strong> ${modo === 'sincrono' ? 'Síncrono' : 'Assíncrono'}</p>
                    <p><strong>CNPJ:</strong> ${formatarCNPJ(cnpj)}</p>
                    ${inscricaoMunicipal ? `<p><strong>Inscrição Municipal:</strong> ${inscricaoMunicipal}</p>` : ''}
                </div>
            `,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: '<i class="fas fa-paper-plane mr-2"></i>Transmitir',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#10b981',
            cancelButtonColor: '#6b7280',
            width: 500
        });

        if (!result.isConfirmed) {
            return;
        }

        // Prepara dados do prestador
        const prestador = {
            cnpj: cnpj,
            inscricao_municipal: inscricaoMunicipal,
            optante_simples: '1',   // 1 = Sim (Optante pelo Simples Nacional)
            incentivo_fiscal: '2',  // 2 = Não
            regime_especial: '6'    // 6 = ME ou EPP do Simples Nacional
        };

        // Atualiza status
        const statusDiv = document.getElementById('status-transmissao');
        statusDiv.innerHTML = `
            <div class="flex items-center text-blue-600">
                <i class="fas fa-spinner fa-spin mr-2"></i>
                <span class="text-sm">Processando lote...</span>
            </div>
        `;

        adicionarLog(`Iniciando transmissão de ${qtdRps} RPS...`);
        toggleLoading(true, 'Processando e transmitindo lote...');

        // Chama API para processar lote
        const sincrono = modo === 'sincrono';
        const response = await api.processarLote(prestador, qtdRps, sincrono);

        if (response.success) {
            // Atualiza status
            statusDiv.innerHTML = `
                <div class="flex items-center text-green-600">
                    <i class="fas fa-check-circle mr-2"></i>
                    <span class="text-sm">Lote processado</span>
                </div>
                <div class="flex items-center text-blue-600 mt-2">
                    <i class="fas fa-paper-plane mr-2"></i>
                    <span class="text-sm">Transmitido para prefeitura</span>
                </div>
            `;

            // Mostra resultado
            const resultadoDiv = document.getElementById('resultado-transmissao');
            resultadoDiv.classList.remove('hidden');

            document.getElementById('resultado-protocolo').textContent = response.protocolo || 'N/A';
            document.getElementById('resultado-lote').textContent = response.numero_lote || 'N/A';
            document.getElementById('resultado-qtd').textContent = response.quantidade_rps || 0;

            // Alerta de sucesso com detalhes
            Swal.fire({
                title: 'Lote Transmitido com Sucesso!',
                html: `
                    <div class="text-left space-y-2">
                        <p><strong><i class="fas fa-hashtag mr-2"></i>Protocolo:</strong> ${response.protocolo || 'N/A'}</p>
                        <p><strong><i class="fas fa-layer-group mr-2"></i>Número do Lote:</strong> ${response.numero_lote || 'N/A'}</p>
                        <p><strong><i class="fas fa-file-invoice mr-2"></i>Quantidade de RPS:</strong> ${response.quantidade_rps || 0}</p>
                        ${response.resultado?.data_recebimento ? `<p><strong><i class="fas fa-clock mr-2"></i>Data de Recebimento:</strong> ${response.resultado.data_recebimento}</p>` : ''}
                    </div>
                    <div class="mt-4 p-3 bg-blue-50 rounded-lg">
                        <p class="text-sm text-blue-800">
                            <i class="fas fa-info-circle mr-2"></i>
                            ${modo === 'sincrono' ? 'As NFS-e foram processadas imediatamente' : 'Use o protocolo para consultar o processamento'}
                        </p>
                    </div>
                `,
                icon: 'success',
                confirmButtonText: 'Entendi',
                confirmButtonColor: '#10b981',
                width: 600
            });

            adicionarLog(`Lote transmitido - Protocolo: ${response.protocolo}`);

            // Atualiza dashboard
            setTimeout(() => {
                atualizarDashboard();
                carregarRpsPendentes();
            }, 2000);

        } else {
            throw new Error(response.message || 'Erro ao processar lote');
        }

    } catch (error) {
        console.error('Erro na transmissão:', error);

        const statusDiv = document.getElementById('status-transmissao');
        statusDiv.innerHTML = `
            <div class="flex items-center text-red-600">
                <i class="fas fa-exclamation-circle mr-2"></i>
                <span class="text-sm">Erro na transmissão</span>
            </div>
        `;

        // Alerta de erro detalhado
        Swal.fire({
            title: 'Erro na Transmissão',
            html: `
                <div class="text-left">
                    <p class="mb-3"><strong>Ocorreu um erro ao transmitir o lote:</strong></p>
                    <div class="p-3 bg-red-50 rounded-lg text-red-800 text-sm">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        ${error.message}
                    </div>
                    <p class="mt-3 text-sm text-gray-600">
                        Verifique os logs para mais detalhes ou tente novamente.
                    </p>
                </div>
            `,
            icon: 'error',
            confirmButtonText: 'Entendi',
            confirmButtonColor: '#ef4444'
        });

        adicionarLog('Erro na transmissão: ' + error.message, 'ERROR');

    } finally {
        toggleLoading(false);
    }
}

// ===================================
// CONSULTAS
// ===================================

/**
 * Consulta por protocolo
 */
async function consultarPorProtocolo() {
    const protocolo = document.getElementById('consulta-protocolo').value.trim();

    if (!protocolo) {
        showToast('Informe o protocolo', 'warning');
        return;
    }

    try {
        toggleLoading(true, 'Consultando protocolo...');
        adicionarLog(`Consultando protocolo: ${protocolo}`);

        // Obtém CNPJ do prestador
        const cnpj = limparCNPJ(document.getElementById('prestador-cnpj')?.value || dadosEmpresa.cnpj);
        const inscricaoMunicipal = document.getElementById('prestador-im')?.value || dadosEmpresa.inscricao_municipal;

        const prestador = {
            cnpj: cnpj,
            inscricao_municipal: inscricaoMunicipal
        };

        const response = await api.consultarLote(protocolo, prestador);

        if (response.success) {
            mostrarResultadoConsulta(response.data, 'protocolo');
            showToast('Consulta realizada com sucesso', 'success');
            adicionarLog('Consulta de protocolo realizada com sucesso');
        } else {
            throw new Error(response.message || 'Erro na consulta');
        }

    } catch (error) {
        console.error('Erro na consulta:', error);
        showToast('Erro na consulta: ' + error.message, 'error');
        adicionarLog('Erro na consulta: ' + error.message, 'ERROR');
    } finally {
        toggleLoading(false);
    }
}

/**
 * Consulta por RPS
 */
async function consultarPorRps() {
    const numero = document.getElementById('consulta-rps-numero').value.trim();
    const serie = document.getElementById('consulta-rps-serie').value.trim() || 'NF';

    if (!numero) {
        showToast('Informe o número do RPS', 'warning');
        return;
    }

    try {
        toggleLoading(true, 'Consultando RPS...');
        adicionarLog(`Consultando RPS: ${numero}/${serie}`);

        const response = await api.getRpsByNumero(numero, serie);

        if (response.success && response.data) {
            mostrarResultadoConsulta(response.data, 'rps');
            showToast('RPS encontrado', 'success');
            adicionarLog('Consulta de RPS realizada com sucesso');
        } else {
            throw new Error(response.message || 'RPS não encontrado');
        }

    } catch (error) {
        console.error('Erro na consulta:', error);
        showToast('Erro na consulta: ' + error.message, 'error');
        adicionarLog('Erro na consulta: ' + error.message, 'ERROR');
    } finally {
        toggleLoading(false);
    }
}

/**
 * Mostra resultado da consulta
 */
/**
 * Mostra resultado da consulta na tela
 */
function mostrarResultadoConsulta(data, tipo) {
    const container = document.getElementById('resultado-consulta');
    const conteudo = document.getElementById('consulta-conteudo');

    if (!container || !conteudo) return;

    container.classList.remove('hidden');
    conteudo.innerHTML = '';

    // Verifica se tem mensagens de erro
    if (data.mensagens && data.mensagens.length > 0) {
        const errosHtml = data.mensagens.map(msg => `
            <div class="bg-red-50 border-l-4 border-red-500 p-4 mb-2">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <i class="fas fa-exclamation-circle text-red-500"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm text-red-700 font-bold">
                            Código: ${msg.codigo}
                        </p>
                        <p class="text-sm text-red-700">
                            ${msg.mensagem}
                        </p>
                        ${msg.correcao ? `<p class="text-xs text-red-600 mt-1">Correção: ${msg.correcao}</p>` : ''}
                    </div>
                </div>
            </div>
        `).join('');

        conteudo.innerHTML = `
            <h4 class="font-bold text-red-600 mb-3">Erros Encontrados:</h4>
            ${errosHtml}
        `;
        return;
    }

    // Verifica se tem NFS-e
    if (data.tem_nfse || (data.xml_legivel && data.xml_legivel.includes('<CompNfse>'))) {
        try {
            // Parser do XML para extrair dados
            const parser = new DOMParser();
            // Usa o xml_legivel se disponível, senão tenta limpar o xml_resposta
            let xmlString = data.xml_legivel || data.xml_resposta;
            
            // Se não tiver raiz, adiciona para o parser não falhar
            if (!xmlString.includes('<ListaNfse>') && !xmlString.includes('<ConsultarLoteRpsResposta>')) {
                 xmlString = `<Root>${xmlString}</Root>`;
            }

            const xmlDoc = parser.parseFromString(xmlString, "text/xml");
            const notas = xmlDoc.getElementsByTagName("InfNfse");

            if (notas.length === 0) {
                conteudo.innerHTML = `
                    <div class="bg-yellow-50 border-l-4 border-yellow-500 p-4">
                        <p class="text-yellow-700">
                            <i class="fas fa-info-circle mr-2"></i>
                            Nenhuma nota fiscal encontrada no retorno, mas a situação indica sucesso.
                        </p>
                        <details class="mt-2">
                            <summary class="text-xs text-yellow-600 cursor-pointer">Ver XML Bruto</summary>
                            <pre class="text-xs bg-gray-100 p-2 mt-1 overflow-x-auto">${escapeHtml(data.xml_resposta)}</pre>
                        </details>
                    </div>
                `;
                return;
            }

            let notasHtml = '';
            
            Array.from(notas).forEach(nota => {
                const numero = nota.getElementsByTagName("Numero")[0]?.textContent || 'N/A';
                const codigo = nota.getElementsByTagName("CodigoVerificacao")[0]?.textContent || 'N/A';
                const dataEmissao = nota.getElementsByTagName("DataEmissao")[0]?.textContent || 'N/A';
                
                // RPS
                const rpsNode = nota.getElementsByTagName("IdentificacaoRps")[0];
                const rpsNumero = rpsNode?.getElementsByTagName("Numero")[0]?.textContent || 'N/A';
                const rpsSerie = rpsNode?.getElementsByTagName("Serie")[0]?.textContent || 'N/A';
                
                // Valores
                const servicoNode = nota.getElementsByTagName("Servico")[0];
                const valorServico = servicoNode?.getElementsByTagName("ValorServicos")[0]?.textContent || '0';
                
                // Tomador
                const tomadorNode = nota.getElementsByTagName("Tomador")[0];
                const razaoSocial = tomadorNode?.getElementsByTagName("RazaoSocial")[0]?.textContent || 'Consumidor Final';

                // Formata data
                let dataFormatada = dataEmissao;
                try {
                    const dateObj = new Date(dataEmissao);
                    if (!isNaN(dateObj)) {
                        dataFormatada = dateObj.toLocaleDateString('pt-BR') + ' ' + dateObj.toLocaleTimeString('pt-BR');
                    }
                } catch (e) {}

                notasHtml += `
                    <div class="bg-white border rounded-lg shadow-sm p-4 mb-4 hover:shadow-md transition duration-200">
                        <div class="flex justify-between items-start border-b pb-3 mb-3">
                            <div>
                                <h5 class="text-lg font-bold text-blue-800">
                                    <i class="fas fa-file-invoice mr-2"></i>
                                    NFS-e Nº ${numero}
                                </h5>
                                <p class="text-xs text-gray-500">Cód. Verificação: <span class="font-mono bg-gray-100 px-1 rounded">${codigo}</span></p>
                            </div>
                            <div class="text-right">
                                <span class="bg-green-100 text-green-800 text-xs font-semibold px-2.5 py-0.5 rounded">AUTORIZADA</span>
                                <p class="text-xs text-gray-500 mt-1">${dataFormatada}</p>
                            </div>
                        </div>
                        
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                            <div>
                                <p class="text-gray-500 text-xs uppercase">RPS Vinculado</p>
                                <p class="font-semibold text-gray-800">Nº ${rpsNumero} / Série ${rpsSerie}</p>
                            </div>
                            <div>
                                <p class="text-gray-500 text-xs uppercase">Tomador</p>
                                <p class="font-semibold text-gray-800 truncate" title="${razaoSocial}">${razaoSocial}</p>
                            </div>
                            <div>
                                <p class="text-gray-500 text-xs uppercase">Valor do Serviço</p>
                                <p class="font-bold text-green-600 text-lg">${formatarMoeda(valorServico)}</p>
                            </div>
                        </div>
                        
                        <div class="mt-4 flex justify-end space-x-2">
                            <a href="#" onclick="imprimirNota('${numero}', '${codigo}')" class="text-blue-600 hover:text-blue-800 text-sm font-semibold flex items-center">
                                <i class="fas fa-print mr-1"></i> Imprimir
                            </a>
                        </div>
                    </div>
                `;
            });

            conteudo.innerHTML = `
                <div class="flex items-center justify-between mb-4">
                    <h4 class="font-bold text-gray-700">
                        <i class="fas fa-check-circle text-green-500 mr-2"></i>
                        ${notas.length} Notas Fiscais Encontradas
                    </h4>
                    <span class="text-sm text-gray-500">Protocolo: ${data.protocolo || 'N/A'}</span>
                </div>
                <div class="space-y-4 max-h-96 overflow-y-auto pr-2">
                    ${notasHtml}
                </div>
            `;

        } catch (e) {
            console.error("Erro ao fazer parse do XML", e);
            conteudo.innerHTML = `
                <div class="bg-green-50 border-l-4 border-green-500 p-4">
                    <p class="text-green-700 font-bold">Processado com Sucesso!</p>
                    <p class="text-green-600">As notas foram geradas, mas não foi possível renderizar os detalhes visualmente.</p>
                    <details class="mt-2">
                        <summary class="text-xs text-green-600 cursor-pointer">Ver XML Bruto</summary>
                        <pre class="text-xs bg-gray-100 p-2 mt-1 overflow-x-auto">${escapeHtml(data.xml_resposta)}</pre>
                    </details>
                </div>
            `;
        }
        return;
    }

    // Caso padrão (sucesso mas sem notas explícitas ou situação de processamento)
    let mensagemSituacao = '';
    switch (data.situacao) {
        case '1': mensagemSituacao = 'Não Recebido'; break;
        case '2': mensagemSituacao = 'Não Processado'; break;
        case '3': mensagemSituacao = 'Processado com Erro'; break;
        case '4': mensagemSituacao = 'Processado com Sucesso'; break;
        default: mensagemSituacao = 'Situação Desconhecida (' + (data.situacao || 'N/A') + ')';
    }

    conteudo.innerHTML = `
        <div class="bg-blue-50 border-l-4 border-blue-500 p-4">
            <div class="flex">
                <div class="flex-shrink-0">
                    <i class="fas fa-info-circle text-blue-500"></i>
                </div>
                <div class="ml-3">
                    <p class="text-sm text-blue-700 font-bold">
                        Situação do Lote: ${mensagemSituacao}
                    </p>
                    <p class="text-sm text-blue-600 mt-1">
                        Protocolo: ${data.protocolo || 'N/A'}
                    </p>
                    ${data.data_recebimento ? `<p class="text-sm text-blue-600">Recebido em: ${data.data_recebimento}</p>` : ''}
                </div>
            </div>
        </div>
    `;
}

/**
 * Função auxiliar para escapar HTML
 */
function escapeHtml(text) {
    if (!text) return '';
    return text
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

/**
 * Simula impressão da nota
 */
function imprimirNota(numero, codigo) {
    // Aqui você poderia abrir uma nova janela com o PDF da nota
    // ou redirecionar para a URL de impressão da prefeitura
    const urlPrefeitura = `https://www.issdigitalbel.com.br/NotaFiscal/verificar_autenticidade.php?numero=${numero}&codigo=${codigo}`;
    
    Swal.fire({
        title: 'Impressão de Nota',
        text: 'Deseja abrir a visualização de impressão na prefeitura?',
        icon: 'info',
        showCancelButton: true,
        confirmButtonText: 'Sim, abrir',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            window.open(urlPrefeitura, '_blank');
        }
    });
}

// ===================================
// HISTÓRICO
// ===================================

/**
 * Carrega histórico de transmissões
 */
async function carregarHistorico() {
    const timeline = document.getElementById('historico-timeline');

    if (!timeline) return;

    try {
        // Por enquanto, mostra exemplo estático
        // Futuramente integrar com banco de dados
        timeline.innerHTML = `
            <div class="timeline-item success">
                <div class="bg-white border rounded-lg p-4">
                    <div class="flex justify-between items-start mb-2">
                        <h4 class="font-bold text-gray-800">Sistema Inicializado</h4>
                        <span class="text-xs text-gray-500">${formatarData(new Date())}</span>
                    </div>
                    <p class="text-sm text-gray-600">Sistema pronto para uso</p>
                </div>
            </div>
            <div class="timeline-item">
                <div class="bg-white border rounded-lg p-4">
                    <div class="flex justify-between items-start mb-2">
                        <h4 class="font-bold text-gray-800">Aguardando Transmissões</h4>
                        <span class="text-xs text-gray-500">-</span>
                    </div>
                    <p class="text-sm text-gray-600">Nenhuma transmissão realizada ainda</p>
                </div>
            </div>
        `;

    } catch (error) {
        console.error('Erro ao carregar histórico:', error);
        timeline.innerHTML = `
            <p class="text-gray-500 text-center py-8">
                <i class="fas fa-exclamation-triangle mr-2"></i>
                Erro ao carregar histórico
            </p>
        `;
    }
}

/**
 * Filtra histórico por data
 */
function filtrarHistorico() {
    const dataInicio = document.getElementById('data-inicio').value;
    const dataFim = document.getElementById('data-fim').value;

    showToast('Filtro aplicado', 'info');
    adicionarLog(`Histórico filtrado: ${dataInicio} a ${dataFim}`);

    // Implementar lógica de filtro
    carregarHistorico();
}

// ===================================
// CONFIGURAÇÕES
// ===================================

/**
 * Carrega informações do certificado
 */
async function carregarInfoCertificado() {
    try {
        const response = await api.getInfoCertificado();

        if (response.success && response.data) {
            const cert = response.data;

            // Atualiza informações no header
            if (cert.titular) {
                document.getElementById('empresa-nome').textContent = cert.titular;
            }

            if (cert.cnpj) {
                const cnpjFormatado = formatarCNPJ(cert.cnpj);
                document.getElementById('empresa-cnpj').textContent = 'CNPJ: ' + cnpjFormatado;
                dadosEmpresa.cnpj = limparCNPJ(cert.cnpj);
            }

            // Atualiza status do certificado
            const certStatus = document.getElementById('cert-status');
            if (certStatus) {
                if (cert.valido) {
                    certStatus.innerHTML = '<i class="fas fa-check-circle mr-1"></i>Válido';
                    certStatus.parentElement.classList.remove('bg-red-700');
                    certStatus.parentElement.classList.add('bg-green-600');
                } else {
                    certStatus.innerHTML = '<i class="fas fa-exclamation-triangle mr-1"></i>Inválido';
                    certStatus.parentElement.classList.remove('bg-green-600');
                    certStatus.parentElement.classList.add('bg-red-700');
                }
            }

            // Atualiza na aba de configurações
            const infoCertDiv = document.getElementById('info-certificado');
            if (infoCertDiv) {
                infoCertDiv.innerHTML = `
                    <div class="space-y-3">
                        <div>
                            <p class="text-sm text-gray-500">Titular</p>
                            <p class="font-semibold">${cert.titular || 'N/A'}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">CNPJ</p>
                            <p class="font-semibold">${formatarCNPJ(cert.cnpj) || 'N/A'}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Validade</p>
                            <p class="font-semibold ${cert.valido ? 'text-green-600' : 'text-red-600'}">
                                ${cert.validade || 'N/A'}
                                ${cert.dias_restantes ? `(${cert.dias_restantes} dias)` : ''}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Status</p>
                            <p class="font-semibold">
                                ${cert.valido ?
                        '<span class="badge badge-success">Válido</span>' :
                        '<span class="badge badge-error">Vencido</span>'}
                            </p>
                        </div>
                    </div>
                `;
            }

        }

    } catch (error) {
        console.error('Erro ao carregar certificado:', error);
        adicionarLog('Erro ao carregar certificado: ' + error.message, 'ERROR');
    }
}

/**
 * Verifica certificado digital
 */
async function verificarCertificado() {
    try {
        toggleLoading(true, 'Verificando certificado...');
        adicionarLog('Verificando certificado digital...');

        await carregarInfoCertificado();

        showToast('Certificado verificado', 'success');
        adicionarLog('Certificado verificado com sucesso');

    } catch (error) {
        console.error('Erro ao verificar certificado:', error);
        showToast('Erro ao verificar certificado: ' + error.message, 'error');
        adicionarLog('Erro ao verificar certificado: ' + error.message, 'ERROR');
    } finally {
        toggleLoading(false);
    }
}

/**
 * Salva configurações
 */
function salvarConfiguracoes() {
    const ambiente = document.getElementById('config-ambiente').value;
    const limite = document.getElementById('config-limite').value;

    // Aqui você pode salvar em localStorage ou enviar para o servidor
    localStorage.setItem('nfse_ambiente', ambiente);
    localStorage.setItem('nfse_limite', limite);

    showToast('Configurações salvas com sucesso', 'success');
    adicionarLog(`Configurações salvas - Ambiente: ${ambiente}, Limite: ${limite}`);
}

// ===================================
// LOGS DO SISTEMA
// ===================================

/**
 * Adiciona log no sistema
 */
function adicionarLog(mensagem, tipo = 'INFO') {
    const logsDiv = document.getElementById('logs-sistema');

    if (!logsDiv) return;

    const timestamp = new Date().toLocaleTimeString('pt-BR');
    const cores = {
        'INFO': 'text-green-400',
        'ERROR': 'text-red-400',
        'WARNING': 'text-yellow-400'
    };

    const cor = cores[tipo] || 'text-green-400';

    const logEntry = document.createElement('p');
    logEntry.className = cor;
    logEntry.textContent = `[${timestamp}] [${tipo}] ${mensagem}`;

    logsDiv.appendChild(logEntry);

    // Mantém apenas últimas 50 linhas
    while (logsDiv.children.length > 50) {
        logsDiv.removeChild(logsDiv.firstChild);
    }

    // Scroll para o final
    logsDiv.scrollTop = logsDiv.scrollHeight;
}

// ===================================
// INICIALIZAÇÃO AUTOMÁTICA
// ===================================

// Carrega configurações salvas
const ambienteSalvo = localStorage.getItem('nfse_ambiente');
const limiteSalvo = localStorage.getItem('nfse_limite');

if (ambienteSalvo) {
    setTimeout(() => {
        const select = document.getElementById('config-ambiente');
        if (select) select.value = ambienteSalvo;
    }, 100);
}

if (limiteSalvo) {
    setTimeout(() => {
        const input = document.getElementById('config-limite');
        if (input) input.value = limiteSalvo;
    }, 100);
}

// ===================================
// CONSULTAS
// ===================================

/**
 * Consulta lote por protocolo
 */
async function consultarPorProtocolo() {
    const protocolo = document.getElementById('consulta-protocolo').value;

    if (!protocolo) {
        showToast('Informe o número do protocolo', 'warning');
        return;
    }

    try {
        toggleLoading(true, 'Consultando protocolo...');
        adicionarLog(`Consultando protocolo ${protocolo}...`);

        let cnpjParaConsulta = dadosEmpresa.cnpj;
        
        console.log('DEBUG - Consultar Protocolo - Dados Empresa:', dadosEmpresa);
        console.log('DEBUG - CNPJ para consulta:', cnpjParaConsulta);

        // Limpa para verificação
        let cnpjNumerico = cnpjParaConsulta ? cnpjParaConsulta.replace(/\D/g, '') : '';
        let cnpjInvalido = !cnpjNumerico || cnpjNumerico === '00000000000000' || cnpjNumerico.length !== 14;

        // Se inválido, tenta buscar novamente do backend antes de pedir
        if (cnpjInvalido) {
            console.log('CNPJ inválido ou ausente, tentando buscar novamente...');
            try {
                const respEmpresa = await api.buscarEmpresa();
                if (respEmpresa.success && respEmpresa.empresa && respEmpresa.empresa.cnpj) {
                    // Atualiza global
                    dadosEmpresa = {
                        nome: respEmpresa.empresa.razao_social || respEmpresa.empresa.fantasia,
                        cnpj: respEmpresa.empresa.cnpj,
                        inscricao_municipal: respEmpresa.empresa.inscricao_municipal || ''
                    };
                    cnpjParaConsulta = dadosEmpresa.cnpj;
                    
                    // Recalcula validade
                    cnpjNumerico = cnpjParaConsulta ? cnpjParaConsulta.replace(/\D/g, '') : '';
                    if (cnpjNumerico && cnpjNumerico !== '00000000000000' && cnpjNumerico.length === 14) {
                        cnpjInvalido = false; // Agora é válido!
                        console.log('Dados recuperados com sucesso:', dadosEmpresa);
                        
                        // Atualiza campos na tela se existirem
                        const cnpjField = document.getElementById('prestador-cnpj');
                        if (cnpjField) cnpjField.value = formatarCNPJ(dadosEmpresa.cnpj);
                    }
                }
            } catch (e) {
                console.error('Erro ao tentar recuperar empresa:', e);
            }
        }

        // Se AINDA não tiver CNPJ válido, pede para o usuário
        if (cnpjInvalido) {
            toggleLoading(false); // Pausa loading para o prompt
            const { value: cnpjDigitado } = await Swal.fire({
                title: 'CNPJ da Empresa',
                text: 'Os dados da empresa não foram carregados automaticamente. Informe o CNPJ para continuar:',
                input: 'text',
                inputPlaceholder: '00.000.000/0000-00',
                showCancelButton: true,
                inputValidator: (value) => {
                    if (!value) {
                        return 'Você precisa informar o CNPJ!';
                    }
                }
            });

            if (cnpjDigitado) {
                cnpjParaConsulta = cnpjDigitado;
                // Salva temporariamente
                dadosEmpresa.cnpj = cnpjDigitado;
                toggleLoading(true, 'Consultando protocolo...'); // Retoma loading
            } else {
                return; // Cancelado pelo usuário
            }
        }

        // Remove formatação do CNPJ
        const cnpjLimpo = cnpjParaConsulta.replace(/\D/g, '');

        const response = await api.consultarLoteSoap(
            protocolo,
            cnpjLimpo,
            dadosEmpresa.inscricao_municipal || ''
        );

        if (response.success) {
            mostrarResultadoConsulta(response.data);
            adicionarLog(`Consulta do protocolo ${protocolo} realizada`);
        } else {
            throw new Error(response.message || 'Erro na consulta');
        }

    } catch (error) {
        console.error('Erro ao consultar protocolo:', error);
        showToast('Erro: ' + error.message, 'error');
        adicionarLog('Erro ao consultar protocolo: ' + error.message, 'ERROR');
    } finally {
        toggleLoading(false);
    }
}

/**
 * Consulta NFS-e por RPS
 */
async function consultarPorRps() {
    const numeroRps = document.getElementById('consulta-rps-numero').value;
    const serieRps = document.getElementById('consulta-rps-serie').value || 'NF';

    if (!numeroRps) {
        showToast('Informe o número do RPS', 'warning');
        return;
    }

    try {
        toggleLoading(true, 'Consultando RPS...');
        adicionarLog(`Consultando RPS ${numeroRps}/${serieRps}...`);

        let cnpjParaConsulta = dadosEmpresa.cnpj;
        
        console.log('DEBUG - Consultar RPS - Dados Empresa:', dadosEmpresa);
        console.log('DEBUG - CNPJ para consulta:', cnpjParaConsulta);

        // Limpa para verificação
        let cnpjNumerico = cnpjParaConsulta ? cnpjParaConsulta.replace(/\D/g, '') : '';
        let cnpjInvalido = !cnpjNumerico || cnpjNumerico === '00000000000000' || cnpjNumerico.length !== 14;

        // Se inválido, tenta buscar novamente do backend antes de pedir
        if (cnpjInvalido) {
            console.log('CNPJ inválido ou ausente, tentando buscar novamente...');
            try {
                const respEmpresa = await api.buscarEmpresa();
                if (respEmpresa.success && respEmpresa.empresa && respEmpresa.empresa.cnpj) {
                    dadosEmpresa = {
                        nome: respEmpresa.empresa.razao_social || respEmpresa.empresa.fantasia,
                        cnpj: respEmpresa.empresa.cnpj,
                        inscricao_municipal: respEmpresa.empresa.inscricao_municipal || ''
                    };
                    cnpjParaConsulta = dadosEmpresa.cnpj;
                    
                    // Recalcula validade
                    cnpjNumerico = cnpjParaConsulta ? cnpjParaConsulta.replace(/\D/g, '') : '';
                    if (cnpjNumerico && cnpjNumerico !== '00000000000000' && cnpjNumerico.length === 14) {
                        cnpjInvalido = false; // Agora é válido!
                        console.log('Dados recuperados com sucesso:', dadosEmpresa);
                    }
                }
            } catch (e) {
                console.error('Erro ao tentar recuperar empresa:', e);
            }
        }

        // Se AINDA não tiver CNPJ válido, pede para o usuário
        if (cnpjInvalido) {
            toggleLoading(false);
            const { value: cnpjDigitado } = await Swal.fire({
                title: 'CNPJ da Empresa',
                text: 'Os dados da empresa não foram carregados automaticamente. Informe o CNPJ para continuar:',
                input: 'text',
                inputPlaceholder: '00.000.000/0000-00',
                showCancelButton: true,
                inputValidator: (value) => {
                    if (!value) {
                        return 'Você precisa informar o CNPJ!';
                    }
                }
            });

            if (cnpjDigitado) {
                cnpjParaConsulta = cnpjDigitado;
                dadosEmpresa.cnpj = cnpjDigitado;
                toggleLoading(true, 'Consultando RPS...');
            } else {
                return;
            }
        }

        // Remove formatação do CNPJ
        const cnpjLimpo = cnpjParaConsulta.replace(/\D/g, '');

        const response = await api.consultarNfsePorRps(
            numeroRps,
            serieRps,
            1, // Tipo: 1 = RPS
            cnpjLimpo,
            dadosEmpresa.inscricao_municipal || ''
        );

        if (response.success) {
            mostrarResultadoConsulta(response.data);
            adicionarLog(`Consulta do RPS ${numeroRps}/${serieRps} realizada`);
        } else {
            throw new Error(response.message || 'Erro na consulta');
        }

    } catch (error) {
        console.error('Erro ao consultar RPS:', error);
        showToast('Erro: ' + error.message, 'error');
        adicionarLog('Erro ao consultar RPS: ' + error.message, 'ERROR');
    } finally {
        toggleLoading(false);
    }
}

/**
 * Mostra resultado da consulta (protocolo ou RPS)
 */
function mostrarResultadoConsulta(data) {
    const container = document.getElementById('resultado-consulta');
    const conteudo = document.getElementById('consulta-conteudo');

    if (!container || !conteudo) return;

    container.classList.remove('hidden');
    conteudo.innerHTML = '';

    // Verifica se há mensagens de erro
    if (data.mensagens && data.mensagens.length > 0) {
        const errosHtml = data.mensagens.map(msg => `
            <div class="bg-yellow-50 border-l-4 border-yellow-500 p-3 mb-2">
                <p class="text-sm font-bold text-yellow-700">Código: ${msg.codigo}</p>
                <p class="text-sm text-yellow-700">${msg.mensagem}</p>
                ${msg.correcao ? `<p class="text-xs text-yellow-600 mt-1">Correção: ${msg.correcao}</p>` : ''}
            </div>
        `).join('');

        conteudo.innerHTML = errosHtml;
        
        // Se não tem NFS-e, para por aqui
        if (!data.tem_nfse) return;
    }

    // Mostra informações do lote (se houver)
    if (data.protocolo || data.numero_lote) {
        let infoHtml = '<div class="bg-blue-50 border-l-4 border-blue-500 p-4 mb-4"><h5 class="font-bold text-blue-800 mb-2">Informações do Lote</h5><div class="text-sm space-y-1">';
        
        if (data.protocolo) infoHtml += `<p><strong>Protocolo:</strong> ${data.protocolo}</p>`;
        if (data.numero_lote) infoHtml += `<p><strong>Número do Lote:</strong> ${data.numero_lote}</p>`;
        if (data.data_recebimento) infoHtml += `<p><strong>Data Recebimento:</strong> ${data.data_recebimento}</p>`;
        if (data.situacao) {
            let sitDesc = data.situacao;
            if (sitDesc === '1') sitDesc = '1 - Não Recebido';
            else if (sitDesc === '2') sitDesc = '2 - Não Processado';
            else if (sitDesc === '3') sitDesc = '3 - Processado com Erro';
            else if (sitDesc === '4') sitDesc = '4 - Processado com Sucesso';
            infoHtml += `<p><strong>Situação:</strong> ${sitDesc}</p>`;
        }
        
        infoHtml += '</div></div>';
        conteudo.innerHTML += infoHtml;
    }

    // Mostra NFS-e (se houver)
    if (data.tem_nfse) {
        if (data.nfse_list && data.nfse_list.length > 0) {
            // Renderiza tabela
            let html = `
                <div class="mt-4">
                    <h5 class="font-bold text-lg text-gray-700 mb-2">
                        <i class="fas fa-check-circle text-green-500 mr-2"></i>
                        NFS-e Encontradas: ${data.nfse_count || data.nfse_list.length}
                    </h5>
                    <div class="overflow-x-auto">
                        <table class="min-w-full bg-white border border-gray-200 rounded-lg">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Número</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Emissão</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tomador</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Valor</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cód. Verificação</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
            `;

            data.nfse_list.forEach(nfse => {
                // Formata data
                let dataEmissao = nfse.data_emissao;
                try {
                    if (dataEmissao && dataEmissao.includes('T')) {
                        dataEmissao = new Date(dataEmissao).toLocaleString('pt-BR');
                    }
                } catch (e) {}

                // Formata valor
                const valor = nfse.valor_servicos || nfse.valor_liquido || '0';
                const valorFormatado = parseFloat(valor).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

                html += `
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 font-bold text-gray-800">${nfse.numero || '-'}</td>
                        <td class="px-4 py-2 text-gray-600">${dataEmissao || '-'}</td>
                        <td class="px-4 py-2 text-gray-600 truncate max-w-xs" title="${nfse.tomador_nome || ''}">${nfse.tomador_nome || 'N/A'}</td>
                        <td class="px-4 py-2 text-green-600 font-semibold">${valorFormatado}</td>
                        <td class="px-4 py-2 text-gray-500 font-mono text-xs">${nfse.codigo_verificacao || '-'}</td>
                        <td class="px-4 py-2">
                            ${nfse.numero && nfse.codigo_verificacao ? 
                                `<button onclick="imprimirNfse('${nfse.numero}', '${nfse.codigo_verificacao}')" class="text-blue-500 hover:text-blue-700" title="Imprimir"><i class="fas fa-print"></i></button>` : 
                                ''}
                        </td>
                    </tr>
                `;
            });

            html += `
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
            conteudo.innerHTML += html;
        }

        // Mostra XML em accordion
        if (data.xml_legivel) {
            const xmlHtml = `
                <div class="mt-4">
                    <details class="bg-gray-50 rounded border border-gray-200">
                        <summary class="p-3 cursor-pointer font-semibold text-gray-600 hover:bg-gray-100 text-sm">Ver XML Completo</summary>
                        <div class="p-3 border-t border-gray-200">
                            <pre class="text-xs overflow-x-auto whitespace-pre-wrap">${escapeHtml(data.xml_legivel)}</pre>
                        </div>
                    </details>
                </div>
            `;
            conteudo.innerHTML += xmlHtml;
        }
    } else if (!data.mensagens || data.mensagens.length === 0) {
        conteudo.innerHTML = `
            <div class="bg-gray-50 border-l-4 border-gray-400 p-4">
                <p class="text-gray-600">Nenhuma NFS-e encontrada para esta consulta.</p>
            </div>
        `;
    }
}

// ===================================
// GERENCIAMENTO DE NOTAS (CANCELAMENTO)
// ===================================

/**
 * Cancela NFS-e
 */
async function cancelarNfse() {
    const numeroNfse = document.getElementById('cancelar-numero-nfse').value;
    const codigoCancelamento = document.getElementById('cancelar-motivo').value;

    if (!numeroNfse) {
        showToast('Informe o número da NFS-e', 'warning');
        return;
    }

    const result = await Swal.fire({
        title: 'Cancelar NFS-e',
        text: `Tem certeza que deseja cancelar a NFS-e Nº ${numeroNfse}? Esta ação não pode ser desfeita.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sim, cancelar',
        cancelButtonText: 'Voltar',
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6'
    });

    if (!result.isConfirmed) {
        return;
    }

    try {
        toggleLoading(true, 'Gerando XML de cancelamento...');
        adicionarLog(`Iniciando cancelamento da NFS-e ${numeroNfse}`);

        // 1. Gera XML
        const xmlResponse = await api.gerarXmlCancelamento(numeroNfse, codigoCancelamento, dadosEmpresa);
        
        if (!xmlResponse.success || !xmlResponse.xml) {
            throw new Error(xmlResponse.message || 'Erro ao gerar XML de cancelamento');
        }

        // 2. Assina XML
        toggleLoading(true, 'Assinando requisição...');
        const signResponse = await api.assinarXml(xmlResponse.xml, 'cancelamento');

        if (!signResponse.success || !signResponse.xml) {
            throw new Error(signResponse.message || 'Erro ao assinar XML');
        }

        // 3. Envia Cancelamento
        toggleLoading(true, 'Enviando solicitação...');
        const response = await api.cancelarNfse(signResponse.xml);

        if (response.success && response.data) {
            mostrarResultadoCancelamento(response.data);
            showToast('Solicitação processada', 'info');
            adicionarLog('Solicitação de cancelamento enviada');
        } else {
            throw new Error(response.message || 'Erro ao enviar cancelamento');
        }

    } catch (error) {
        console.error('Erro no cancelamento:', error);
        showToast('Erro: ' + error.message, 'error');
        adicionarLog('Erro no cancelamento: ' + error.message, 'ERROR');
    } finally {
        toggleLoading(false);
    }
}

/**
 * Mostra resultado do cancelamento
 */
function mostrarResultadoCancelamento(data) {
    const container = document.getElementById('resultado-cancelamento');
    const conteudo = document.getElementById('cancelamento-conteudo');

    if (!container || !conteudo) return;

    container.classList.remove('hidden');
    conteudo.innerHTML = '';

    if (data.mensagens && data.mensagens.length > 0) {
        const errosHtml = data.mensagens.map(msg => `
            <div class="bg-red-50 border-l-4 border-red-500 p-4 mb-2">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <i class="fas fa-exclamation-circle text-red-500"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm text-red-700 font-bold">
                            Código: ${msg.codigo}
                        </p>
                        <p class="text-sm text-red-700">
                            ${msg.mensagem}
                        </p>
                        ${msg.correcao ? `<p class="text-xs text-red-600 mt-1">Correção: ${msg.correcao}</p>` : ''}
                    </div>
                </div>
            </div>
        `).join('');

        conteudo.innerHTML = `
            <h4 class="font-bold text-red-600 mb-3">Erros no Cancelamento:</h4>
            ${errosHtml}
        `;
    } else if (data.cancelamento_sucesso || (data.xml_legivel && data.xml_legivel.includes('Cancelamento'))) {
        const dataHora = data.data_hora_cancelamento || new Date().toLocaleString();
        conteudo.innerHTML = `
            <div class="text-center py-4">
                <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-green-100 mb-4">
                    <i class="fas fa-check text-3xl text-green-600"></i>
                </div>
                <h4 class="text-xl font-bold text-gray-800 mb-2">NFS-e Cancelada com Sucesso!</h4>
                <p class="text-gray-600 mb-4">O cancelamento foi processado pela prefeitura.</p>
                <div class="bg-gray-50 p-4 rounded text-left text-sm">
                    <p><strong>Data/Hora:</strong> ${dataHora}</p>
                    <p class="mt-2 text-xs text-gray-500">Consulte a nota novamente para confirmar o status atualizado.</p>
                </div>
            </div>
        `;
    } else {
        // Caso genérico
        conteudo.innerHTML = `
            <div class="bg-blue-50 border-l-4 border-blue-500 p-4">
                <p class="font-bold text-blue-700">Resposta do Servidor:</p>
                <pre class="text-xs mt-2 overflow-x-auto">${escapeHtml(data.xml_resposta || JSON.stringify(data, null, 2))}</pre>
            </div>
        `;
    }
}

/**
 * Consulta NFS-e por Faixa
 */
async function consultarNfseFaixa() {
    const inicio = document.getElementById('faixa-inicio').value;
    const fim = document.getElementById('faixa-fim').value;
    const pagina = document.getElementById('faixa-pagina').value || 1;

    if (!inicio || !fim) {
        showToast('Informe o número inicial e final', 'warning');
        return;
    }


    let cnpjParaConsulta = dadosEmpresa.cnpj;

    // Se não tiver CNPJ carregado, pede para o usuário
    if (!cnpjParaConsulta) {
        const { value: cnpjDigitado } = await Swal.fire({
            title: 'CNPJ da Empresa',
            text: 'Os dados da empresa não foram carregados automaticamente. Informe o CNPJ para continuar:',
            input: 'text',
            inputPlaceholder: '00.000.000/0000-00',
            showCancelButton: true,
            inputValidator: (value) => {
                if (!value) {
                    return 'Você precisa informar o CNPJ!';
                }
            }
        });

        if (cnpjDigitado) {
            cnpjParaConsulta = cnpjDigitado;
            // Salva temporariamente
            dadosEmpresa.cnpj = cnpjDigitado;
        } else {
            return; // Cancelado pelo usuário
        }
    }

    // Remove caracteres não numéricos do CNPJ
    const cnpjLimpo = cnpjParaConsulta.replace(/\D/g, '');


    try {
        toggleLoading(true, 'Consultando faixa de NFS-e...');
        
        // Limpa resultado anterior
        const container = document.getElementById('resultado-faixa');
        const conteudo = document.getElementById('faixa-conteudo');
        container.classList.add('hidden');
        conteudo.innerHTML = '';

        const response = await api.consultarNfseFaixa(
            inicio, 
            fim, 
            pagina, 
            cnpjLimpo, 
            dadosEmpresa.inscricao_municipal
        );

        container.classList.remove('hidden');

        if (response.success) {
            mostrarResultadoFaixa(response.data);
            adicionarLog(`Consulta de faixa ${inicio}-${fim} realizada com sucesso`);
        } else {
            throw new Error(response.message || 'Erro na consulta');
        }

    } catch (error) {
        console.error('Erro ao consultar faixa:', error);
        const container = document.getElementById('resultado-faixa');
        const conteudo = document.getElementById('faixa-conteudo');
        container.classList.remove('hidden');
        
        conteudo.innerHTML = `
            <div class="bg-red-50 border-l-4 border-red-500 p-4">
                <p class="font-bold text-red-700">Erro na Consulta:</p>
                <p class="text-red-600">${error.message}</p>
            </div>
        `;
        adicionarLog('Erro ao consultar faixa: ' + error.message, 'ERROR');
    } finally {
        toggleLoading(false);
    }
}

/**
 * Mostra resultado da consulta por faixa
 */
function mostrarResultadoFaixa(data) {
    const conteudo = document.getElementById('faixa-conteudo');
    
    if (data.mensagens && data.mensagens.length > 0) {
        let html = '<div class="bg-yellow-50 border-l-4 border-yellow-500 p-4 mb-4">';
        html += '<p class="font-bold text-yellow-700">Mensagens de Retorno:</p>';
        data.mensagens.forEach(msg => {
            html += `<p class="text-yellow-600"><strong>${msg.codigo}:</strong> ${msg.mensagem} ${msg.correcao ? '<br>Correção: ' + msg.correcao : ''}</p>`;
        });
        html += '</div>';
        conteudo.innerHTML = html;
        
        if (!data.tem_nfse) return;
    }

    if (data.tem_nfse && data.nfse_list && data.nfse_list.length > 0) {
        let html = `
            <div class="mb-3 flex justify-between items-center">
                <h5 class="font-bold text-lg text-gray-700">NFS-e Encontradas: ${data.nfse_count}</h5>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full bg-white border border-gray-200 rounded-lg">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Número</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Emissão</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tomador</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Valor</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cód. Verificação</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
        `;

        data.nfse_list.forEach(nfse => {
            // Formata data
            let dataEmissao = nfse.data_emissao;
            try {
                if (dataEmissao && dataEmissao.includes('T')) {
                    dataEmissao = new Date(dataEmissao).toLocaleString('pt-BR');
                }
            } catch (e) {}

            html += `
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-2 font-bold text-gray-800">${nfse.numero}</td>
                    <td class="px-4 py-2 text-gray-600">${dataEmissao}</td>
                    <td class="px-4 py-2 text-gray-600 truncate max-w-xs" title="${nfse.tomador_nome}">${nfse.tomador_nome || 'N/A'}</td>
                    <td class="px-4 py-2 text-green-600 font-semibold">${formatarMoeda(nfse.valor_servicos)}</td>
                    <td class="px-4 py-2 text-gray-500 font-mono text-xs">${nfse.codigo_verificacao}</td>
                    <td class="px-4 py-2">
                        <button onclick="imprimirNfse('${nfse.numero}', '${nfse.codigo_verificacao}')" class="text-blue-500 hover:text-blue-700" title="Imprimir">
                            <i class="fas fa-print"></i>
                        </button>
                    </td>
                </tr>
            `;
        });

        html += `
                    </tbody>
                </table>
            </div>
        `;
        
        // Se já tinha mensagens, anexa a tabela
        if (conteudo.innerHTML) {
            conteudo.innerHTML += html;
        } else {
            conteudo.innerHTML = html;
        }
    } else {
        conteudo.innerHTML = `
            <div class="bg-blue-50 border-l-4 border-blue-500 p-4">
                <p class="text-blue-700">Nenhuma NFS-e encontrada na faixa informada.</p>
            </div>
        `;
    }
}

/**
 * Simula impressão da NFS-e (pode ser implementado para abrir PDF real)
 */
function imprimirNfse(numero, codigo) {
    window.open(`https://nfse.belem.pa.gov.br/nfse/visualizar_nota.php?numero=${numero}&codigo=${codigo}`, '_blank');
}

console.log('App.js carregado com sucesso');
